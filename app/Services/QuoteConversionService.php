<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuoteConversionService
{
    public function __construct(
        private readonly QuoteWorkflowService $workflow,
        private readonly SalesService $sales,
        private readonly InvoiceService $invoices,
        private readonly ReceivableService $receivables,
    ) {}

    public function convert(User $user, Quote $quote, array $data): Quote
    {
        return DB::transaction(function () use ($user, $quote, $data): Quote {
            $quote = Quote::query()->whereKey($quote->id)->lockForUpdate()->with('items')->firstOrFail();
            if ((int) $quote->company_id !== (int) $user->company_id || (int) $quote->station_id !== (int) $user->station_id) {
                abort(404);
            }
            if ($quote->status === 'converted' && $quote->invoice_id) {
                return $quote;
            }
            if ($quote->valid_until && $quote->valid_until->lt(today()) && $quote->status === 'approved') {
                $this->workflow->transition($user, $quote, 'expired', 'Venció antes de convertirse');
                throw ValidationException::withMessages(['quote' => 'La cotización está vencida.']);
            }
            if ($quote->status !== 'approved') {
                throw ValidationException::withMessages(['quote' => 'Solo una cotización aprobada puede convertirse.']);
            }

            $customer = $quote->customer_id
                ? Customer::query()->whereKey($quote->customer_id)->where('company_id', $user->company_id)->first()
                : null;
            if ($quote->payment_terms === 'credit' && (! $customer || $customer->blocked || ! $customer->active)) {
                throw ValidationException::withMessages(['customer_id' => 'El crédito requiere un cliente activo y no bloqueado.']);
            }

            $fuel = $quote->items->contains(fn ($item) => $item->item_type === 'fuel');
            $other = $quote->items->contains(fn ($item) => $item->item_type !== 'fuel');
            if ($fuel && $other) {
                throw ValidationException::withMessages(['items' => 'No se puede convertir una cotización mixta de GLP y servicios.']);
            }

            if ($fuel) {
                $item = $quote->items->first();
                $sale = $this->sales->create($user, [
                    'cash_shift_id' => $data['cash_shift_id'],
                    'dispenser_id' => $data['dispenser_id'],
                    'operator_id' => $data['operator_id'],
                    'quantity_mode' => 'gallons',
                    'gallons' => (string) $item->quantity,
                    'payment_method' => $quote->payment_terms === 'credit' ? 'credit' : ($data['payment_method'] ?? 'cash'),
                    'amount_received' => $data['amount_received'] ?? null,
                    'payment_reference' => 'Cotización '.$quote->number,
                    'document_type' => $data['document_type'],
                    'customer_name' => $customer?->legal_name ?? 'Consumidor final',
                    'customer_tax_id' => $customer?->tax_id,
                    'customer_type' => $customer ? 'corporate' : 'consumer',
                    'customer_tax_profile_id' => $customer?->customer_tax_profile_id,
                    'customer_address' => $customer?->address,
                    'customer_email' => filled($data['customer_email'] ?? null) ? trim((string) $data['customer_email']) : ($customer?->email ?: null),
                    'customer_trade_name' => $customer?->trade_name,
                    'customer_id' => $customer?->id,
                    'credit_days' => $quote->credit_days,
                    'idempotency_key' => 'quote:'.$quote->id,
                ]);
                $quote->update([
                    'status' => 'converted',
                    'sale_id' => $sale->id,
                    'invoice_id' => $sale->invoice_id,
                    'idempotency_key' => 'quote:'.$quote->id,
                ]);
            } else {
                $invoice = $this->issueCommercialInvoice($user, $quote, $customer, $data);
                if ($quote->payment_terms === 'credit') {
                    $this->receivables->openForInvoice($invoice, $customer, (int) $quote->credit_days);
                } elseif (($data['payment_method'] ?? 'cash') === 'cash') {
                    $this->collectCash($user, $invoice, (string) $quote->total, $quote->number);
                }
                $quote->update([
                    'status' => 'converted',
                    'invoice_id' => $invoice->id,
                    'idempotency_key' => 'quote:'.$quote->id,
                ]);
                $invoiceId = $invoice->id;
                DB::afterCommit(static function () use ($invoiceId): void {
                    app(CustomerInvoiceEmailService::class)->sendIfEnabled($invoiceId);
                });
            }

            $quote->histories()->create([
                'user_id' => $user->id,
                'from_status' => 'approved',
                'to_status' => 'converted',
                'note' => 'Convertida a factura',
                'created_at' => now(),
            ]);

            return $quote->fresh(['invoice', 'sale']);
        });
    }

    private function issueCommercialInvoice(User $user, Quote $quote, ?Customer $customer, array $data): Invoice
    {
        return $this->invoices->issue($user, [
            'document_type' => $data['document_type'],
            'issued_at' => now(),
            'customer_name' => $customer?->legal_name ?? 'Consumidor final',
            'customer_tax_id' => $customer?->tax_id,
            'customer_type' => $customer ? 'corporate' : 'consumer',
            'customer_tax_profile_id' => $customer?->customer_tax_profile_id,
            'customer_address' => $customer?->address,
            'customer_email' => filled($data['customer_email'] ?? null) ? trim((string) $data['customer_email']) : ($customer?->email ?: null),
            'customer_trade_name' => $customer?->trade_name,
            'customer_id' => $customer?->id,
            'subtotal' => $quote->subtotal,
            'tax' => $quote->tax_total,
            'total' => $quote->total,
            'currency' => 'DOP',
            'payment_condition' => $quote->payment_terms === 'credit' ? 'credit' : 'cash',
            'items' => $quote->items->map(fn ($item) => [
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'tax_rate' => $item->tax_rate,
                'line_total' => $item->line_total,
            ])->all(),
        ]);
    }

    private function collectCash(User $user, Invoice $invoice, string $amount, string $quoteNumber): void
    {
        $shift = CashShift::query()->where('station_id', $user->station_id)->where('status', 'open')->lockForUpdate()->first();
        if (! $shift) {
            throw ValidationException::withMessages(['cash_shift_id' => 'Se requiere un turno abierto para cobrar la factura en efectivo.']);
        }
        CashMovement::create([
            'station_id' => $user->station_id,
            'cash_shift_id' => $shift->id,
            'user_id' => $user->id,
            'type' => 'sale',
            'direction' => 'in',
            'payment_method' => 'cash',
            'amount' => $amount,
            'reference_type' => Invoice::class,
            'reference_id' => $invoice->id,
            'idempotency_key' => 'invoice:'.$invoice->id,
            'description' => 'Cobro de cotización '.$quoteNumber,
        ]);
    }
}
