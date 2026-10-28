<?php

namespace App\Services\Payments;

use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LicenseRenewalCheckoutFactory
{
    /** @return array<string, mixed> */
    public function pricing(CommercialPlan $plan, ?Company $company = null): array
    {
        $fiscalUsage = $company ? app(\App\Services\LicenseService::class)->getFiscalInvoiceUsage($company) : null;
        $fiscalExtraAmount = $fiscalUsage ? (float) $fiscalUsage['extra_amount'] : 0.00;
        $fiscalExtraCount = $fiscalUsage ? (int) $fiscalUsage['extra'] : 0;
        $fiscalExtraPrice = $fiscalUsage ? (float) $fiscalUsage['extra_price'] : 1.00;
        $fiscalIncluded = $fiscalUsage ? (int) $fiscalUsage['included'] : (int) ($plan->max_fiscal_invoices ?? 50);
        $fiscalUsed = $fiscalUsage ? (int) $fiscalUsage['used'] : 0;

        $monthlyPrice = (float) $plan->price;
        $monthlyTotal = round($monthlyPrice + $fiscalExtraAmount, 2);

        if ($plan->annual_price !== null) {
            $yearlySubtotal = (float) $plan->annual_price;
            $yearlyDiscount = 0.00;
            $yearlyDiscountPercent = 0.00;
            $yearlyLabel = '1 Año (Precio anual del plan)';
        } else {
            $yearlySubtotal = $monthlyPrice * 12;
            $yearlyDiscount = round($yearlySubtotal * 0.10, 2);
            $yearlyDiscountPercent = 10.00;
            $yearlyLabel = '1 Año (Anual con 10% Descuento)';
        }
        $yearlyTotal = round($yearlySubtotal - $yearlyDiscount + $fiscalExtraAmount, 2);

        return [
            'fiscal_usage' => $fiscalUsage,
            'fiscal_extra_count' => $fiscalExtraCount,
            'fiscal_extra_price' => $fiscalExtraPrice,
            'fiscal_extra_amount' => $fiscalExtraAmount,
            'fiscal_included' => $fiscalIncluded,
            'fiscal_used' => $fiscalUsed,
            'monthly' => [
                'period' => '1_month',
                'label' => '1 Mes (Mensual)',
                'days' => $plan->billing_period_days ?: 30,
                'subtotal' => $monthlyPrice,
                'discount' => 0.00,
                'discount_percent' => 0.00,
                'fiscal_extra_amount' => $fiscalExtraAmount,
                'total' => $monthlyTotal,
            ],
            'yearly' => [
                'period' => '1_year',
                'label' => $yearlyLabel,
                'days' => 365,
                'subtotal' => $yearlySubtotal,
                'discount' => $yearlyDiscount,
                'discount_percent' => $yearlyDiscountPercent,
                'fiscal_extra_amount' => $fiscalExtraAmount,
                'total' => $yearlyTotal,
            ],
        ];
    }

    /** @return array{order: CheckoutOrder, payment: Payment, tier: array<string, mixed>} */
    public function createPayPalRenewalOrder(
        Company $company,
        User $user,
        CommercialPlan $plan,
        string $renewalPeriod,
        Request $request,
    ): array {
        $pricing = $this->pricing($plan, $company);
        $tier = ($renewalPeriod === '1_year') ? $pricing['yearly'] : $pricing['monthly'];
        $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        $station = $company->stations()->where('active', true)->first();

        $order = CheckoutOrder::create([
            'uuid' => (string) Str::uuid(),
            'public_token' => Str::random(64),
            'request_ip_hash' => $ipHash,
            'commercial_plan_id' => $plan->id,
            'company_id' => $company->id,
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'customer_email' => strtolower($user->email),
            'customer_phone' => $company->phone ?: '829-943-7780',
            'company_legal_name' => $company->legal_name,
            'company_trade_name' => $company->trade_name,
            'company_tax_id' => $company->tax_id,
            'station_name' => $station?->name ?? 'Estación Principal',
            'station_code' => $station?->code ?? 'EST-01',
            'payment_method' => 'paypal',
            'order_type' => 'renewal',
            'renewal_period' => $renewalPeriod,
            'status' => 'pending_payment',
            'currency' => $plan->currency ?? 'DOP',
            'subtotal' => $tier['subtotal'],
            'tax' => 0.00,
            'discount_amount' => $tier['discount'],
            'discount_percent' => $tier['discount_percent'],
            'days_to_add' => $tier['days'],
            'total' => $tier['total'],
            'fiscal_invoices_included' => $pricing['fiscal_included'],
            'fiscal_invoices_used' => $pricing['fiscal_used'],
            'fiscal_invoices_extra' => $pricing['fiscal_extra_count'],
            'fiscal_extra_amount' => $pricing['fiscal_extra_amount'],
            'plan_snapshot' => $plan->only([
                'code', 'name', 'price', 'currency', 'billing_period_days',
                'max_users', 'max_stations', 'max_fiscal_invoices', 'extra_fiscal_invoice_price', 'allow_overage', 'features',
            ]),
            'expires_at' => now()->addHours((int) config('payments.order_expiration_hours', 72)),
            'notes' => "Renovación PayPal {$tier['label']} solicitada por {$user->name} ({$user->email}).".($pricing['fiscal_extra_count'] > 0 ? " (Incluye {$pricing['fiscal_extra_count']} comprobantes fiscales extras por RD$ ".number_format($pricing['fiscal_extra_amount'], 2).")" : ''),
        ]);

        $payment = Payment::create([
            'checkout_order_id' => $order->id,
            'provider' => 'paypal',
            'provider_transaction_id' => null,
            'idempotency_key' => hash('sha256', $order->uuid.'|paypal|create'),
            'status' => 'pending',
            'amount' => $tier['total'],
            'currency' => $order->currency,
            'metadata' => ['renewal_period' => $renewalPeriod],
        ]);

        return ['order' => $order, 'payment' => $payment, 'tier' => $tier];
    }

    public function resolvePlan(Company $company): CommercialPlan
    {
        $license = $company->licenses()->latest('ends_at')->first();
        if ($license?->commercialPlan && $license->commercialPlan->active) {
            return $license->commercialPlan;
        }

        if ($license) {
            $plan = CommercialPlan::where('max_users', '>=', $license->max_users)
                ->where('active', true)
                ->orderBy('price')
                ->first();
            if ($plan) {
                return $plan;
            }
        }

        return CommercialPlan::where('active', true)->orderBy('price')->firstOrFail();
    }
}
