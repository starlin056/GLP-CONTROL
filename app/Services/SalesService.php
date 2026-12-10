<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\EcfDocument;
use App\Models\FiscalAuthorization;
use App\Models\Dispenser;
use App\Models\InventoryMovement;
use App\Models\Sale;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Jobs\SendEcfDocument;

class SalesService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly InvoiceService $invoiceService,
    ) {}

    public function create(User $user, array $data): Sale
    {
        return DB::transaction(function () use ($user, $data) {
            if (! empty($data['idempotency_key'])) {
                $existing = Sale::query()->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
                if ($existing) {
                    return $existing->fresh(['invoice', 'dispenser', 'operator', 'cashier', 'shift']);
                }
            }

            $shift = CashShift::whereKey($data['cash_shift_id'])->where('station_id', $user->station_id)->lockForUpdate()->firstOrFail();
            if ($shift->status !== 'open') {
                throw ValidationException::withMessages(['cash_shift_id' => 'Debe existir un turno abierto para registrar la venta.']);
            }
            if (($user->roleRelation?->slug ?? $user->role) === 'cashier' && $shift->opened_by !== $user->id) {
                abort(403, 'El cajero solo puede vender dentro de su propio turno.');
            }

            $station = Station::whereKey($user->station_id)->lockForUpdate()->firstOrFail();
            $price = (float) $station->sale_price_per_gallon;
            if ($price <= 0) {
                throw ValidationException::withMessages(['unit_price' => 'Configure primero el precio vigente por galón.']);
            }

            $dispenser = Dispenser::whereKey($data['dispenser_id'])->where('station_id', $station->id)->lockForUpdate()->firstOrFail();
            if ($dispenser->status !== 'available') {
                throw ValidationException::withMessages(['dispenser_id' => 'La manguera seleccionada no está disponible.']);
            }

            $tank = Tank::whereKey($dispenser->tank_id)->lockForUpdate()->firstOrFail();
            $operator = User::whereKey($data['operator_id'])
                ->where('station_id', $station->id)
                ->where('active', true)
                ->lockForUpdate()
                ->first();
            if (! $operator || ! $operator->can('sales.operate')) {
                throw ValidationException::withMessages(['operator_id' => 'El operador seleccionado no está autorizado.']);
            }
            if ($data['quantity_mode'] === 'amount') {
                $total = round((float) $data['sale_amount'], 2);
                $gallons = round($total / $price, 4);
            } else {
                $gallons = round((float) $data['gallons'], 4);
                $total = round($gallons * $price, 2);
            }
            if ($gallons <= 0 || $total <= 0) {
                throw ValidationException::withMessages(['gallons' => 'La venta debe ser mayor que cero.']);
            }

            $current = (float) $this->inventoryService->theoreticalGallons($tank);
            $available = max(0, $current - (float) $tank->minimum_reserve_gallons);
            if ($gallons > $available) {
                throw ValidationException::withMessages(['gallons' => 'La venta supera el inventario disponible respetando la reserva mínima. Disponible: '.number_format($available, 4).' galones.']);
            }

            $paymentMethod = $data['payment_method'];
            if ($paymentMethod === 'credit' && empty($data['customer_id'])) {
                throw ValidationException::withMessages(['customer_id' => 'Una venta a crédito requiere un cliente de la empresa.']);
            }
            $received = $paymentMethod === 'cash' ? round((float) ($data['amount_received'] ?? 0), 2) : $total;
            if ($paymentMethod === 'cash' && $received < $total) {
                throw ValidationException::withMessages(['amount_received' => 'El efectivo recibido no cubre el total de la venta.']);
            }

            $taxRate = (float) $station->sale_tax_rate;
            $subtotal = $taxRate > 0 ? round($total / (1 + ($taxRate / 100)), 2) : $total;
            $tax = round($total - $subtotal, 2);
            $cost = (float) $tank->average_cost_per_gallon;

            $sale = Sale::create([
                'station_id' => $station->id,
                'tank_id' => $tank->id,
                'cash_shift_id' => $shift->id,
                'dispenser_id' => $dispenser->id,
                'operator_id' => $operator->id,
                'cashier_id' => $user->id,
                'customer_id' => $data['customer_id'] ?? null,
                'sale_number' => 'TEMP-'.bin2hex(random_bytes(12)),
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'gallons' => $gallons,
                'unit_price' => $price,
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax' => $tax,
                'total' => $total,
                'cost_per_gallon' => $cost,
                'total_cost' => round($gallons * $cost, 2),
                'payment_method' => $paymentMethod,
                'payment_reference' => $data['payment_reference'] ?? null,
                'amount_received' => $received,
                'change_due' => round($received - $total, 2),
                'customer_name' => $data['customer_name'] ?: 'Consumidor final',
                'customer_tax_id' => $data['customer_tax_id'] ?? null,
                'customer_type' => $data['customer_type'] ?? 'consumer',
                'customer_tax_profile_id' => $data['customer_tax_profile_id'] ?? null,
                'customer_address' => $data['customer_address'] ?? null,
                'customer_trade_name' => $data['customer_trade_name'] ?? null,
                'customer_tax_status' => $data['customer_tax_status'] ?? null,
                'status' => 'completed',
                'sold_at' => now(),
            ]);
            $sale->update(['sale_number' => 'V-'.now()->format('Ymd').'-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT)]);
            \App\Models\SaleItem::create([
                'sale_id' => $sale->id,
                'item_type' => 'fuel',
                'description' => 'GLP',
                'quantity' => $gallons,
                'unit' => 'gal',
                'unit_price' => $price,
                'discount_amount' => 0,
                'tax_rate' => $taxRate,
                'tax_amount' => $tax,
                'line_total' => $total,
            ]);

            $invoice = $this->invoiceService->issue($user, [
                'document_type' => $data['document_type'],
                'issued_at' => $sale->sold_at,
                'customer_name' => $sale->customer_name,
                'customer_tax_id' => $sale->customer_tax_id,
                'customer_type' => $sale->customer_type,
                'customer_tax_profile_id' => $sale->customer_tax_profile_id,
                'customer_address' => $sale->customer_address,
                'customer_email' => filled($data['customer_email'] ?? null) ? trim((string) $data['customer_email']) : null,
                'customer_trade_name' => $sale->customer_trade_name,
                'customer_tax_status' => $sale->customer_tax_status,
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total' => $total,
                'currency' => 'DOP',
                'customer_id' => $data['customer_id'] ?? null,
                'payment_condition' => $paymentMethod === 'credit' ? 'credit' : 'cash',
                'additional_ecf_data' => array_filter(array_merge(
                    is_array($data['additional_ecf_data'] ?? null) ? $data['additional_ecf_data'] : [],
                    ! empty($data['foreign_tax_id']) ? ['foreign_id' => $data['foreign_tax_id']] : []
                )) ?: null,
                'items' => [[
                    'description' => 'GLP',
                    'quantity' => $gallons,
                    'unit_code' => '43',
                    'good_or_service' => 1,
                    'unit_price' => $price,
                    'tax_rate' => $taxRate,
                    'line_total' => $total,
                ]],
            ]);
            $sale->update(['invoice_id' => $invoice->id]);
            if ($paymentMethod === 'credit') {
                $customer = \App\Models\Customer::query()
                    ->whereKey($data['customer_id'])
                    ->where('company_id', $user->company_id)
                    ->first();
                if (! $customer) {
                    throw ValidationException::withMessages(['customer_id' => 'El cliente a crédito no pertenece a la empresa.']);
                }
                $days = (int) ($data['credit_days'] ?? $customer->creditTerms?->credit_days ?? 0);
                app(ReceivableService::class)->openForInvoice($invoice->fresh(), $customer, $days);
            }

            if ($invoice->isElectronic()) {
                $this->invoiceService->registerAndDispatchEcf($invoice, $sale->id, $shift->id, $user->id, true);
            }

            $invoiceId = $invoice->id;
            DB::afterCommit(static function () use ($invoiceId): void {
                app(CustomerInvoiceEmailService::class)->sendIfEnabled($invoiceId);
            });

            InventoryMovement::create([
                'station_id' => $station->id,
                'tank_id' => $tank->id,
                'user_id' => $user->id,
                'type' => 'sale',
                'quantity_gallons' => -$gallons,
                'unit_cost' => $cost,
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'idempotency_key' => 'sale:'.$sale->id,
                'observation' => 'Salida por venta '.$sale->sale_number.' en '.$dispenser->code,
            ]);
            if ($paymentMethod !== 'credit') {
                CashMovement::create([
                    'station_id' => $station->id,
                    'cash_shift_id' => $shift->id,
                    'user_id' => $user->id,
                    'type' => 'sale',
                    'direction' => 'in',
                    'payment_method' => $paymentMethod,
                    'payment_reference' => $sale->payment_reference,
                    'amount' => $total,
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'idempotency_key' => 'sale:'.$sale->id,
                    'description' => 'Cobro de venta '.$sale->sale_number,
                ]);
            }

            return $sale->fresh(['invoice', 'dispenser', 'operator', 'cashier', 'shift']);
        });
    }

    public function void(Sale $sale, User $user, string $reason): Sale
    {
        return DB::transaction(function () use ($sale, $user, $reason) {
            $sale = Sale::whereKey($sale->id)->where('station_id', $user->station_id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['void_reason' => 'La venta ya fue anulada.']);
            }
            $shift = CashShift::whereKey($sale->cash_shift_id)->lockForUpdate()->firstOrFail();
            if ($shift->status !== 'open') {
                throw ValidationException::withMessages(['void_reason' => 'No se puede anular una venta después de enviar el turno a cierre.']);
            }

            $tank = Tank::whereKey($sale->tank_id)->lockForUpdate()->firstOrFail();
            $result = (float) $this->inventoryService->theoreticalGallons($tank) + (float) $sale->gallons;
            if ($result > (float) $tank->operational_capacity_gallons) {
                throw ValidationException::withMessages(['void_reason' => 'La reversión superaría la capacidad operativa del tanque.']);
            }

            $sale->update(['status' => 'voided', 'voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason]);
            if ($sale->invoice) {
                $sale->invoice->update(['status' => 'voided', 'voided_at' => now(), 'void_reason' => $reason]);
                $sale->invoice->update(['verification_signature' => $this->invoiceService->signatureFor($sale->invoice->fresh())]);

                $origInvoice = $sale->invoice;
                if ($origInvoice->isElectronic() && $origInvoice->document_type !== 'E34') {
                    $hasE34Auth = FiscalAuthorization::where('company_id', $origInvoice->company_id)
                        ->where('document_type', 'E34')
                        ->where('active', true)
                        ->whereRaw('used_count < (authorized_to - authorized_from + 1)')
                        ->exists();

                    $origEcf = $origInvoice->ecfDocument;
                    $origEcfAccepted = $origEcf && in_array($origEcf->status, ['accepted', 'accepted_conditional', 'received'], true);

                    if ($hasE34Auth && $origEcfAccepted) {
                        $creditNote = $this->invoiceService->createCreditNote($origInvoice, $user, $reason);
                        if ($creditNote) {
                            $this->invoiceService->registerAndDispatchEcf($creditNote, $sale->id, $sale->cash_shift_id, $user->id, true);
                        }
                    }
                }
            }
            InventoryMovement::create([
                'station_id' => $sale->station_id,
                'tank_id' => $sale->tank_id,
                'user_id' => $user->id,
                'type' => 'sale_void',
                'quantity_gallons' => $sale->gallons,
                'unit_cost' => $sale->cost_per_gallon,
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'idempotency_key' => 'sale_void:'.$sale->id,
                'observation' => 'Reversión de '.$sale->sale_number.': '.$reason,
            ]);
            CashMovement::create([
                'station_id' => $sale->station_id,
                'cash_shift_id' => $sale->cash_shift_id,
                'user_id' => $user->id,
                'type' => 'sale_void',
                'direction' => 'out',
                'payment_method' => $sale->payment_method,
                'payment_reference' => $sale->payment_reference,
                'amount' => $sale->total,
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'idempotency_key' => 'sale_void:'.$sale->id,
                'description' => 'Reversión de venta '.$sale->sale_number,
            ]);

            return $sale->fresh(['invoice', 'voider']);
        });
    }
}
