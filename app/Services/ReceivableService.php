<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Invoice;
use App\Models\ReceiptAllocation;
use App\Models\ReceiptReversal;
use App\Models\Receivable;
use App\Models\ReceivableMovement;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivableService
{
    public function __construct(private readonly AuditService $audit) {}

    public function openForInvoice(Invoice $invoice, Customer $customer, int $creditDays): Receivable
    {
        return DB::transaction(function () use ($invoice, $customer, $creditDays): Receivable {
            if ((int) $invoice->company_id !== (int) $customer->company_id) {
                abort(404);
            }
            $existing = Receivable::query()->where('invoice_id', $invoice->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            if ($customer->blocked || ! $customer->active) {
                throw ValidationException::withMessages(['customer_id' => 'El cliente está bloqueado o inactivo.']);
            }
            $terms = $customer->creditTerms;
            $limit = (string) ($terms->credit_limit ?? '0.00');
            if (Money::cmp($limit, '0.00') <= 0) {
                throw ValidationException::withMessages(['credit_limit' => 'El cliente no tiene crédito autorizado.']);
            }
            $open = $this->openBalance($customer);
            if (Money::cmp(Money::add($open, (string) $invoice->total), $limit) > 0) {
                throw ValidationException::withMessages(['credit_limit' => 'La factura supera el crédito disponible.']);
            }

            $issuedAt = $invoice->issued_at ?? now();
            $receivable = Receivable::create([
                'company_id' => $invoice->company_id,
                'station_id' => $invoice->station_id,
                'customer_id' => $customer->id,
                'invoice_id' => $invoice->id,
                'currency' => $invoice->currency ?: 'DOP',
                'original_amount' => $invoice->total,
                'issued_at' => $issuedAt,
                'due_at' => $issuedAt->copy()->addDays(max(0, $creditDays))->endOfDay(),
                'status' => 'open',
            ]);
            ReceivableMovement::create([
                'receivable_id' => $receivable->id,
                'type' => 'charge',
                'amount' => $invoice->total,
                'idempotency_key' => 'receivable:'.$invoice->id.':charge',
                'metadata' => ['invoice_id' => $invoice->id, 'event' => 'receivable.opened'],
                'created_at' => now(),
            ]);
            $this->audit->record(request(), 'receivable.opened', 'receivables', $receivable, [
                'target_company_id' => $receivable->company_id,
                'invoice_id' => $invoice->id,
                'amount' => (string) $invoice->total,
                'accounting_event' => 'receivable.opened',
            ]);

            return $receivable;
        });
    }

    public function collect(User $user, Customer $customer, string $amount, string $method, array $allocations, string $idempotencyKey, bool $allowAdvance = false, ?string $reference = null): CustomerReceipt
    {
        if (Money::cmp($amount, '0.00') <= 0) {
            throw ValidationException::withMessages(['amount' => 'El cobro debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($user, $customer, $amount, $method, $allocations, $idempotencyKey, $allowAdvance, $reference): CustomerReceipt {
            $existing = CustomerReceipt::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->company_id !== (int) $user->company_id) {
                    abort(404);
                }

                return $existing->load('allocations');
            }
            if ((int) $customer->company_id !== (int) $user->company_id) {
                abort(404);
            }

            $remaining = $amount;
            $applied = [];
            foreach ($allocations as $allocation) {
                $receivable = Receivable::query()->whereKey($allocation['receivable_id'])->lockForUpdate()->firstOrFail();
                if ((int) $receivable->company_id !== (int) $user->company_id || (int) $receivable->customer_id !== (int) $customer->id) {
                    throw ValidationException::withMessages(['allocations' => 'La cuenta no pertenece al cliente.']);
                }
                $slice = (string) $allocation['amount'];
                if (Money::cmp($slice, '0.00') <= 0) {
                    throw ValidationException::withMessages(['allocations' => 'La asignación debe ser mayor que cero.']);
                }
                $balance = $this->balance($receivable);
                if (Money::cmp($slice, $balance) > 0) {
                    throw ValidationException::withMessages(['allocations' => 'La asignación supera el saldo de la cuenta.']);
                }
                if (Money::cmp($slice, $remaining) > 0) {
                    throw ValidationException::withMessages(['allocations' => 'Las asignaciones superan el monto recibido.']);
                }
                $applied[] = [$receivable, $slice];
                $remaining = Money::sub($remaining, $slice);
            }
            if (Money::cmp($remaining, '0.00') > 0 && ! $allowAdvance) {
                throw ValidationException::withMessages(['amount' => 'El excedente requiere autorización explícita de anticipo.']);
            }

            $receipt = CustomerReceipt::create([
                'company_id' => $user->company_id,
                'station_id' => $user->station_id,
                'customer_id' => $customer->id,
                'received_by' => $user->id,
                'number' => 'TEMP-'.bin2hex(random_bytes(8)),
                'amount' => $amount,
                'unapplied_amount' => $remaining,
                'currency' => 'DOP',
                'payment_method' => $method,
                'reference' => $reference,
                'status' => 'posted',
                'received_at' => now(),
                'idempotency_key' => $idempotencyKey,
            ]);
            $receipt->update(['number' => 'RC-'.str_pad((string) $receipt->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($applied as [$receivable, $slice]) {
                $key = 'allocation:'.$idempotencyKey.':'.$receivable->id;
                ReceiptAllocation::create([
                    'customer_receipt_id' => $receipt->id,
                    'receivable_id' => $receivable->id,
                    'amount' => $slice,
                    'idempotency_key' => $key,
                ]);
                ReceivableMovement::create([
                    'receivable_id' => $receivable->id,
                    'type' => 'payment',
                    'amount' => Money::format(-Money::of($slice)),
                    'idempotency_key' => 'movement:'.$key,
                    'metadata' => ['receipt_id' => $receipt->id, 'event' => 'receipt.posted'],
                    'created_at' => now(),
                ]);
                $this->refreshStatus($receivable);
            }

            $this->recordCash($user, $receipt, 'in', 'receipt:'.$receipt->id);
            $this->audit->record(request(), 'receipt.posted', 'receivables', $receipt, [
                'target_company_id' => $receipt->company_id,
                'amount' => $amount,
                'unapplied_amount' => $remaining,
                'accounting_event' => 'receipt.posted',
            ]);

            return $receipt->load('allocations.receivable.invoice.sale');
        });
    }

    public function reverse(User $user, CustomerReceipt $receipt, string $reason): CustomerReceipt
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 8) {
            throw ValidationException::withMessages(['reason' => 'Indique el motivo de la reversión.']);
        }

        return DB::transaction(function () use ($user, $receipt, $reason): CustomerReceipt {
            $receipt = CustomerReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ((int) $receipt->company_id !== (int) $user->company_id) {
                abort(404);
            }
            if ($receipt->status !== 'posted' || $receipt->reversal()->exists()) {
                throw ValidationException::withMessages(['receipt' => 'El recibo ya fue reversado.']);
            }
            foreach ($receipt->allocations()->lockForUpdate()->get() as $allocation) {
                $receivable = Receivable::query()->whereKey($allocation->receivable_id)->lockForUpdate()->firstOrFail();
                ReceivableMovement::create([
                    'receivable_id' => $receivable->id,
                    'type' => 'reversal',
                    'amount' => $allocation->amount,
                    'idempotency_key' => 'reversal:'.$receipt->id.':'.$receivable->id,
                    'metadata' => ['receipt_id' => $receipt->id, 'event' => 'receipt.reversed'],
                    'created_at' => now(),
                ]);
                $this->refreshStatus($receivable);
            }
            ReceiptReversal::create([
                'customer_receipt_id' => $receipt->id,
                'reversed_by' => $user->id,
                'reason' => $reason,
                'created_at' => now(),
            ]);
            $receipt->update(['status' => 'reversed']);
            $this->recordCash($user, $receipt, 'out', 'receipt-reversal:'.$receipt->id);
            $this->audit->record(request(), 'receipt.reversed', 'receivables', $receipt, [
                'target_company_id' => $receipt->company_id,
                'reason' => $reason,
                'accounting_event' => 'receipt.reversed',
            ]);

            return $receipt->fresh('reversal');
        });
    }

    public function balance(Receivable $receivable): string
    {
        $minor = 0;
        foreach ($receivable->movements()->pluck('amount') as $amount) {
            $minor += Money::of((string) $amount);
        }

        return Money::format($minor);
    }

    public function openBalance(Customer $customer): string
    {
        $minor = 0;
        $receivables = Receivable::query()->where('customer_id', $customer->id)->where('company_id', $customer->company_id)->with('movements')->get();
        foreach ($receivables as $receivable) {
            foreach ($receivable->movements as $movement) {
                $minor += Money::of((string) $movement->amount);
            }
        }

        return Money::format($minor);
    }

    public function availableCredit(Customer $customer): string
    {
        $limit = (string) ($customer->creditTerms->credit_limit ?? '0.00');
        $available = Money::sub($limit, $this->openBalance($customer));

        return Money::cmp($available, '0.00') < 0 ? '0.00' : $available;
    }

    private function refreshStatus(Receivable $receivable): void
    {
        $balance = $this->balance($receivable->fresh('movements'));
        if (Money::cmp($balance, '0.00') <= 0) {
            $status = 'paid';
        } elseif ($receivable->due_at->lt(now())) {
            $status = 'overdue';
        } elseif (Money::cmp($balance, (string) $receivable->original_amount) < 0) {
            $status = 'partial';
        } else {
            $status = 'open';
        }
        $receivable->update(['status' => $status]);
    }

    private function recordCash(User $user, CustomerReceipt $receipt, string $direction, string $key): void
    {
        if (! in_array($receipt->payment_method, ['cash', 'card', 'transfer', 'bonogas', 'cheque'], true)) {
            return;
        }
        $shift = CashShift::query()->where('station_id', $user->station_id)->where('status', 'open')->first();
        if (! $shift) {
            return;
        }
        $documents = $receipt->allocations()
            ->with('receivable.invoice.sale')
            ->get()
            ->map(function (ReceiptAllocation $allocation): string {
                $invoice = $allocation->receivable?->invoice;
                $ncf = $invoice?->ncf ?: 'sin comprobante';
                $sale = $invoice?->sale?->sale_number;

                return $sale ? $ncf.' · '.$sale : $ncf;
            })
            ->unique()
            ->implode(', ');
        $description = ($direction === 'in' ? 'Cobro '.$receipt->number : 'Reversión '.$receipt->number)
            .' de factura a crédito '.$documents;

        CashMovement::create([
            'station_id' => $user->station_id,
            'cash_shift_id' => $shift->id,
            'user_id' => $user->id,
            'type' => 'customer_receipt',
            'direction' => $direction,
            'payment_method' => $receipt->payment_method,
            'payment_reference' => $receipt->reference,
            'amount' => $receipt->amount,
            'reference_type' => CustomerReceipt::class,
            'reference_id' => $receipt->id,
            'idempotency_key' => $key,
            'description' => mb_substr($description, 0, 255),
        ]);
    }
}
