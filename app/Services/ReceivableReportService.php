<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Receivable;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;

class ReceivableReportService
{
    public function __construct(private readonly ReceivableService $receivables) {}

    public function statement(User $user, Customer $customer): array
    {
        abort_unless((int) $customer->company_id === (int) $user->company_id, 404);
        $rows = Receivable::query()
            ->where('company_id', $user->company_id)
            ->where('customer_id', $customer->id)
            ->with(['invoice.sale', 'movements', 'allocations.receipt'])
            ->orderBy('issued_at')
            ->get()
            ->map(fn (Receivable $receivable) => [
                'receivable' => $receivable,
                'invoice' => $receivable->invoice?->ncf,
                'sale_number' => $receivable->invoice?->sale?->sale_number,
                'issued_at' => $receivable->issued_at,
                'due_at' => $receivable->due_at,
                'original' => (string) $receivable->original_amount,
                'balance' => $this->receivables->balance($receivable),
                'status' => $receivable->status,
                'receipts' => $receivable->allocations
                    ->map(fn ($allocation) => $allocation->receipt?->number)
                    ->filter()
                    ->unique()
                    ->implode(', '),
            ]);

        return [
            'customer' => $customer,
            'rows' => $rows,
            'open_balance' => $this->receivables->openBalance($customer),
            'available_credit' => $this->receivables->availableCredit($customer),
        ];
    }

    public function portfolio(User $user, ?int $stationId = null): array
    {
        $query = Receivable::query()->where('company_id', $user->company_id)->with(['customer', 'movements', 'invoice.sale']);
        if ($stationId) {
            $query->where('station_id', $stationId);
        }
        $open = [];
        $overdue = [];
        $aging = ['0_30' => '0.00', '31_60' => '0.00', '61_90' => '0.00', '90_plus' => '0.00'];
        $byCustomer = [];
        foreach ($query->get() as $receivable) {
            $balance = $this->receivables->balance($receivable);
            if (Money::cmp($balance, '0.00') <= 0) {
                continue;
            }
            $row = ['receivable' => $receivable, 'balance' => $balance];
            $open[] = $row;
            $days = $receivable->due_at->isFuture() ? 0 : $receivable->due_at->diffInDays(now());
            if ($receivable->due_at->lt(now())) {
                $overdue[] = $row;
            }
            $bucket = $days <= 30 ? '0_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : '90_plus'));
            $aging[$bucket] = Money::add($aging[$bucket], $balance);
            $byCustomer[$receivable->customer_id] = Money::add($byCustomer[$receivable->customer_id] ?? '0.00', $balance);
        }
        arsort($byCustomer);
        $top = collect($byCustomer)->take(10)->map(function (string $balance, int $customerId) use ($user) {
            $customer = Customer::query()->where('company_id', $user->company_id)->find($customerId);

            return ['customer' => $customer?->legal_name, 'balance' => $balance];
        })->values()->all();

        return compact('open', 'overdue', 'aging', 'top');
    }

    public function collections(User $user, Carbon $from, Carbon $to, ?int $stationId = null): array
    {
        $receipts = CustomerReceipt::query()
            ->where('company_id', $user->company_id)
            ->where('status', 'posted')
            ->whereBetween('received_at', [$from, $to])
            ->when($stationId, fn ($query) => $query->where('station_id', $stationId))
            ->with(['customer', 'allocations.receivable.invoice.sale'])
            ->latest('received_at')
            ->get();
        $collected = '0.00';
        foreach ($receipts as $receipt) {
            $collected = Money::add($collected, Money::sub((string) $receipt->amount, (string) $receipt->unapplied_amount));
        }
        $charged = '0.00';
        Receivable::query()->where('company_id', $user->company_id)
            ->when($stationId, fn ($query) => $query->where('station_id', $stationId))
            ->whereBetween('issued_at', [$from, $to])
            ->pluck('original_amount')
            ->each(function ($amount) use (&$charged): void {
                $charged = Money::add($charged, (string) $amount);
            });
        $recovery = Money::cmp($charged, '0.00') === 0 ? '0.00' : Money::percent($collected, '100.00');

        return [
            'collected' => $collected,
            'charged' => $charged,
            'recovery_base' => $charged,
            'receipts' => $receipts,
            'recovery_ratio' => Money::cmp($charged, '0.00') === 0 ? '0.00' : $this->ratio($collected, $charged),
        ];
    }

    private function ratio(string $collected, string $charged): string
    {
        $minor = Money::of($collected) * 10000;
        $divisor = Money::of($charged);
        if ($divisor === 0) {
            return '0.00';
        }

        return Money::format(intdiv($minor + intdiv($divisor, 2), $divisor));
    }
}
