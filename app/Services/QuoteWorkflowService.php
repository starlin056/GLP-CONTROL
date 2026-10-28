<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Quote;
use App\Models\QuoteStatusHistory;
use App\Models\Station;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuoteWorkflowService
{
    private const TRANSITIONS = [
        'draft' => ['issued', 'cancelled'],
        'issued' => ['sent', 'cancelled', 'expired'],
        'sent' => ['approved', 'rejected', 'cancelled', 'expired'],
        'approved' => ['converted', 'cancelled', 'expired'],
    ];

    public function __construct(private readonly PricingTaxService $pricing) {}

    public function create(User $user, array $data): Quote
    {
        return DB::transaction(function () use ($user, $data): Quote {
            $built = $this->buildLines($user, $data['items'] ?? []);
            $quote = Quote::create([
                'company_id' => $user->company_id,
                'station_id' => $user->station_id,
                'customer_id' => $data['customer_id'] ?? null,
                'created_by' => $user->id,
                'number' => $this->nextNumber((int) $user->company_id),
                'status' => 'draft',
                'valid_until' => $data['valid_until'] ?? null,
                'currency' => 'DOP',
                'payment_terms' => $data['payment_terms'] ?? 'cash',
                'credit_days' => (int) ($data['credit_days'] ?? 0),
                'notes' => $data['notes'] ?? null,
                'conditions' => $data['conditions'] ?? null,
                'subtotal' => $built['totals']['subtotal'],
                'discount_total' => $built['totals']['discount'],
                'tax_total' => $built['totals']['tax'],
                'total' => $built['totals']['total'],
            ]);
            $quote->items()->createMany($built['lines']);
            $this->history($quote, null, 'draft', $user, 'Cotización creada');

            return $quote->fresh('items');
        });
    }

    public function updateDraft(User $user, Quote $quote, array $data): Quote
    {
        return DB::transaction(function () use ($user, $quote, $data): Quote {
            $quote = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $this->assertCompany($user, $quote);
            if ($quote->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Solo un borrador puede editarse.']);
            }
            $built = $this->buildLines($user, $data['items'] ?? []);
            $quote->update([
                'customer_id' => $data['customer_id'] ?? null,
                'valid_until' => $data['valid_until'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? 'cash',
                'credit_days' => (int) ($data['credit_days'] ?? 0),
                'notes' => $data['notes'] ?? null,
                'conditions' => $data['conditions'] ?? null,
                'subtotal' => $built['totals']['subtotal'],
                'discount_total' => $built['totals']['discount'],
                'tax_total' => $built['totals']['tax'],
                'total' => $built['totals']['total'],
            ]);
            $quote->items()->delete();
            $quote->items()->createMany($built['lines']);

            return $quote->fresh('items');
        });
    }

    public function transition(User $user, Quote $quote, string $to, ?string $note = null): Quote
    {
        return DB::transaction(function () use ($user, $quote, $to, $note): Quote {
            $quote = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $this->assertCompany($user, $quote);
            $allowed = self::TRANSITIONS[$quote->status] ?? [];
            if (! in_array($to, $allowed, true)) {
                throw ValidationException::withMessages(['status' => "No se puede pasar de {$quote->status} a {$to}."]);
            }
            if ($to === 'issued' && ! $quote->valid_until) {
                throw ValidationException::withMessages(['valid_until' => 'Indique la vigencia antes de emitir.']);
            }
            if ($to === 'issued' && $quote->items()->doesntExist()) {
                throw ValidationException::withMessages(['items' => 'La cotización no tiene partidas.']);
            }
            $from = $quote->status;
            $quote->update([
                'status' => $to,
                'issued_on' => $to === 'issued' ? now()->toDateString() : $quote->issued_on,
            ]);
            $this->history($quote, $from, $to, $user, $note);

            return $quote->fresh();
        });
    }

    public function duplicate(User $user, Quote $quote): Quote
    {
        $this->assertCompany($user, $quote);

        return $this->create($user, [
            'customer_id' => $quote->customer_id,
            'valid_until' => now()->addDays(15)->toDateString(),
            'payment_terms' => $quote->payment_terms,
            'credit_days' => $quote->credit_days,
            'notes' => $quote->notes,
            'conditions' => $quote->conditions,
            'items' => $quote->items->map(fn ($item) => [
                'catalog_item_id' => $item->catalog_item_id,
                'item_type' => $item->item_type,
                'description' => $item->description,
                'quantity' => (string) $item->quantity,
                'unit' => $item->unit,
                'unit_price' => (string) $item->unit_price,
                'discount_amount' => (string) $item->discount_amount,
                'tax_rate' => (string) $item->tax_rate,
            ])->all(),
        ]);
    }

    public function expireDue(User $user): void
    {
        Quote::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', ['issued', 'sent', 'approved'])
            ->whereDate('valid_until', '<', today())
            ->orderBy('id')
            ->each(function (Quote $quote) use ($user): void {
                $this->transition($user, $quote, 'expired', 'Vigencia cumplida');
            });
    }

    private function buildLines(User $user, array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Agregue al menos una partida.']);
        }
        $types = [];
        $lines = [];
        $priced = [];
        foreach ($items as $item) {
            $catalog = null;
            if (! empty($item['catalog_item_id'])) {
                $catalog = CatalogItem::query()->whereKey($item['catalog_item_id'])->where('company_id', $user->company_id)->where('active', true)->first();
                if (! $catalog) {
                    throw ValidationException::withMessages(['items' => 'El producto del catálogo no pertenece a la empresa.']);
                }
            }
            $type = $item['item_type'] ?? $catalog?->item_type ?? 'service';
            if (! in_array($type, ['fuel', 'service', 'product'], true)) {
                throw ValidationException::withMessages(['items' => 'Tipo de partida no permitido.']);
            }
            $types[$type] = true;
            if ($type === 'fuel') {
                $station = Station::query()->whereKey($user->station_id)->first();
                $price = (string) ($station?->sale_price_per_gallon ?? '0');
                $taxRate = (string) ($station?->sale_tax_rate ?? '0');
                if (Money::cmp($price, '0', 4) <= 0) {
                    throw ValidationException::withMessages(['items' => 'Configure el precio de venta del gas propano antes de cotizar.']);
                }
                $gross = Money::mul($item['quantity'], $price);
                $discount = $this->discountFor($item, $gross);
                if (Money::cmp($discount, $gross) > 0) {
                    throw ValidationException::withMessages(['items' => 'El descuento no puede superar el importe de la partida.']);
                }
                $charged = Money::sub($gross, $discount);
                [$net, $tax] = $this->splitInclusive($charged, $taxRate);
                $pricedLine = ['net' => $net, 'tax' => $tax, 'total' => $charged];
                $lines[] = [
                    'catalog_item_id' => null,
                    'item_type' => 'fuel',
                    'description' => 'Gas propano',
                    'quantity' => $item['quantity'],
                    'unit' => 'gal',
                    'unit_price' => $price,
                    'discount_amount' => $discount,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $tax,
                    'line_total' => $charged,
                ];
            } else {
                $unitPrice = $item['unit_price'] ?? $catalog?->price ?? 0;
                $taxRate = $item['tax_rate'] ?? $catalog?->tax_rate ?? 0;
                $description = $item['description'] ?? $catalog?->name;
                if (blank($description)) {
                    throw ValidationException::withMessages(['items' => 'Indique la descripción de la partida.']);
                }
                $discount = $this->discountFor($item, Money::mul($item['quantity'], $unitPrice));
                $pricedLine = $this->pricing->line($item['quantity'], $unitPrice, $discount, $taxRate);
                $lines[] = [
                    'catalog_item_id' => $catalog?->id,
                    'item_type' => $type,
                    'description' => $description,
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? $catalog?->unit ?? 'unidad',
                    'unit_price' => $unitPrice,
                    'discount_amount' => $discount,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $pricedLine['tax'],
                    'line_total' => $pricedLine['total'],
                ];
            }
            $priced[] = $pricedLine + ['discount' => $lines[array_key_last($lines)]['discount_amount']];
        }
        if (isset($types['fuel']) && count($types) > 1) {
            throw ValidationException::withMessages(['items' => 'Una cotización no puede mezclar GLP con servicios o productos.']);
        }
        if (isset($types['fuel']) && count($lines) !== 1) {
            throw ValidationException::withMessages(['items' => 'La cotización de GLP admite una sola partida de combustible.']);
        }

        return ['lines' => $lines, 'totals' => $this->pricing->summarize($priced)];
    }

    private function discountFor(array $item, string $gross): string
    {
        if (isset($item['discount_percent']) && $item['discount_percent'] !== '' && $item['discount_percent'] !== null) {
            if (Money::cmp($item['discount_percent'], '0') < 0 || Money::cmp($item['discount_percent'], '100') > 0) {
                throw ValidationException::withMessages(['items' => 'El descuento debe estar entre 0% y 100%.']);
            }

            return Money::percent($gross, $item['discount_percent']);
        }

        return Money::format(Money::of($item['discount_amount'] ?? 0));
    }

    private function splitInclusive(string $charged, string $taxRate): array
    {
        if (Money::cmp($taxRate, '0') <= 0) {
            return [$charged, '0.00'];
        }

        $chargedMinor = Money::of($charged);
        $rateMinor = Money::of($taxRate);
        $base = 100 * 100;
        $divisor = $base + $rateMinor;
        $netMinor = intdiv($chargedMinor * $base + intdiv($divisor, 2), $divisor);
        $net = Money::format($netMinor);

        return [$net, Money::sub($charged, $net)];
    }

    private function nextNumber(int $companyId): string
    {
        $sequence = DB::table('quote_sequences')->where('company_id', $companyId)->lockForUpdate()->first();
        if (! $sequence) {
            DB::table('quote_sequences')->insert([
                'company_id' => $companyId, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $number = 1;
        } else {
            $number = (int) $sequence->last_number + 1;
            DB::table('quote_sequences')->where('company_id', $companyId)->update([
                'last_number' => $number, 'updated_at' => now(),
            ]);
        }

        return 'COT-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    private function history(Quote $quote, ?string $from, string $to, User $user, ?string $note): void
    {
        QuoteStatusHistory::create([
            'quote_id' => $quote->id,
            'user_id' => $user->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    private function assertCompany(User $user, Quote $quote): void
    {
        if ((int) $quote->company_id !== (int) $user->company_id) {
            abort(404);
        }
    }
}
