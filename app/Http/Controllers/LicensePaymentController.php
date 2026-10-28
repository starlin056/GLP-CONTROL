<?php

namespace App\Http\Controllers;

use App\Models\BankTransferSubmission;
use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\LicenseService;
use App\Services\Payments\CheckoutNotificationService;
use App\Services\Payments\PaymentConfiguration;
use App\Services\SecureUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class LicensePaymentController extends Controller
{
    public function __construct(
        private readonly PaymentConfiguration $configuration,
        private readonly SecureUploadService $uploads,
        private readonly LicenseService $licenseService,
        private readonly CheckoutNotificationService $notifications,
    ) {}

    /**
     * Muestra la pantalla "Pagar Licencia" para usuarios autenticados dentro del sistema.
     */
    public function showPay(Request $request): View
    {
        $user = $request->user();
        $company = $user->company;
        abort_unless($company, 404, 'La empresa asociada no fue encontrada.');

        $plan = $this->resolvePlan($company);
        $pricing = $this->calculatePlanPricing($plan, $company);
        $bank = $this->configuration->bankTransfer();
        $health = $this->licenseService->getCompanyLicenseHealth($company);

        $pendingOrder = CheckoutOrder::where('company_id', $company->id)
            ->whereIn('status', ['pending_review', 'pending_payment'])
            ->with(['bankTransfers' => fn ($q) => $q->latest('id')])
            ->latest('id')
            ->first();

        $payPal = app(\App\Services\Payments\PayPalApiClient::class);

        return view('license.pay', [
            'company' => $company,
            'user' => $user,
            'plan' => $plan,
            'pricing' => $pricing,
            'bank' => $bank,
            'health' => $health,
            'pendingOrder' => $pendingOrder,
            'isExpiredPortal' => false,
            'submitUrl' => route('license.pay.submit'),
            'payPalEnabled' => $payPal->available(),
            'payPalClientId' => $payPal->available() ? $payPal->clientId() : null,
            'payPalSandbox' => config('payments.paypal.mode') !== 'live',
            'payPalOrderUrl' => route('license.pay.paypal.order'),
            'payPalCaptureUrl' => route('license.pay.paypal.capture'),
        ]);
    }

    /**
     * Muestra la pantalla "Pagar Licencia / Renovar" para clientes con licencia vencida desde el Login.
     */
    public function showExpiredRenewal(Request $request, Company $company, User $user): View
    {
        abort_unless($request->hasValidSignature(), 403, 'El enlace de renovación ha expirado o no es válido. Intente iniciar sesión nuevamente.');
        abort_unless((int) $user->company_id === (int) $company->id, 403, 'El usuario no coincide con la empresa.');

        $plan = $this->resolvePlan($company);
        $pricing = $this->calculatePlanPricing($plan, $company);
        $bank = $this->configuration->bankTransfer();
        $health = $this->licenseService->getCompanyLicenseHealth($company);

        $pendingOrder = CheckoutOrder::where('company_id', $company->id)
            ->whereIn('status', ['pending_review', 'pending_payment'])
            ->with(['bankTransfers' => fn ($q) => $q->latest('id')])
            ->latest('id')
            ->first();

        $payPal = app(\App\Services\Payments\PayPalApiClient::class);

        return view('license.pay', [
            'company' => $company,
            'user' => $user,
            'plan' => $plan,
            'pricing' => $pricing,
            'bank' => $bank,
            'health' => $health,
            'pendingOrder' => $pendingOrder,
            'isExpiredPortal' => true,
            'submitUrl' => $request->fullUrl(),
            'payPalEnabled' => $payPal->available(),
            'payPalClientId' => $payPal->available() ? $payPal->clientId() : null,
            'payPalSandbox' => config('payments.paypal.mode') !== 'live',
            'payPalOrderUrl' => URL::signedRoute('license.renew.expired.paypal.order', ['company' => $company, 'user' => $user]),
            'payPalCaptureUrl' => URL::signedRoute('license.renew.expired.paypal.capture', ['company' => $company, 'user' => $user]),
        ]);
    }

    /**
     * Procesa el formulario de transferencia bancaria para la renovación de licencia.
     */
    public function processRenewalTransfer(Request $request, ?Company $company = null, ?User $user = null): RedirectResponse
    {
        if ($request->user()) {
            $targetUser = $request->user();
            $targetCompany = $targetUser->company;
        } else {
            abort_unless($request->hasValidSignature(), 403, 'Enlace no válido o expirado.');
            abort_unless($company && $user && (int) $user->company_id === (int) $company->id, 403);
            $targetUser = $user;
            $targetCompany = $company;
        }

        abort_unless($targetCompany, 404, 'Empresa no encontrada.');

        $data = $request->validate([
            'renewal_period' => ['required', 'in:1_month,1_year'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_holder' => ['required', 'string', 'max:180'],
            'reference' => ['required', 'string', 'max:100'],
            'transferred_at' => ['required', 'date', 'before_or_equal:now'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'receipt' => [
                'required',
                'file',
                'mimes:'.($this->uploads->pdfUploadsAllowed() ? 'pdf,jpg,jpeg,png' : 'jpg,jpeg,png'),
                'max:5120',
            ],
        ]);

        $plan = $this->resolvePlan($targetCompany);
        $pricing = $this->calculatePlanPricing($plan, $targetCompany);
        $selectedTier = ($data['renewal_period'] === '1_year') ? $pricing['yearly'] : $pricing['monthly'];

        // Validar que el monto transferido coincida con el total esperado (con tolerancia mínima a decimales)
        if (abs((float) $data['amount'] - (float) $selectedTier['total']) > 1.0) {
            throw ValidationException::withMessages([
                'amount' => 'El monto registrado (RD$ '.number_format((float) $data['amount'], 2).') no coincide con el total a pagar (RD$ '.number_format($selectedTier['total'], 2).').',
            ]);
        }

        $stored = $this->uploads->store(
            $request->file('receipt'),
            'payment-receipts',
            $this->uploads->pdfUploadsAllowed()
        );

        $createdOrder = null;
        $createdSubmission = null;

        try {
            DB::transaction(function () use ($targetCompany, $targetUser, $plan, $selectedTier, $pricing, $data, $stored, $request, &$createdOrder, &$createdSubmission): void {
                // Verificar si ya existe comprobante con el mismo hash o misma referencia bancaria
                if (BankTransferSubmission::where('receipt_sha256', $stored['sha256'])
                    ->orWhere(fn ($query) => $query->where('bank_name', $data['bank_name'])->where('reference', $data['reference']))
                    ->lockForUpdate()
                    ->exists()) {
                    throw ValidationException::withMessages(['receipt' => 'Este comprobante o número de referencia bancaria ya fue registrado.']);
                }

                $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));

                $station = $targetCompany->stations()->where('active', true)->first();

                $order = CheckoutOrder::create([
                    'uuid' => (string) Str::uuid(),
                    'public_token' => Str::random(64),
                    'request_ip_hash' => $ipHash,
                    'commercial_plan_id' => $plan->id,
                    'company_id' => $targetCompany->id,
                    'user_id' => $targetUser->id,
                    'customer_name' => $targetUser->name,
                    'customer_email' => strtolower($targetUser->email),
                    'customer_phone' => $targetCompany->phone ?: '829-943-7780',
                    'company_legal_name' => $targetCompany->legal_name,
                    'company_trade_name' => $targetCompany->trade_name,
                    'company_tax_id' => $targetCompany->tax_id,
                    'station_name' => $station?->name ?? 'Estación Principal',
                    'station_code' => $station?->code ?? 'EST-01',
                    'payment_method' => 'bank_transfer',
                    'order_type' => 'renewal',
                    'renewal_period' => $data['renewal_period'],
                    'status' => 'pending_review',
                    'currency' => $plan->currency ?? 'DOP',
                    'subtotal' => $selectedTier['subtotal'],
                    'tax' => 0.00,
                    'discount_amount' => $selectedTier['discount'],
                    'discount_percent' => $selectedTier['discount_percent'],
                    'days_to_add' => $selectedTier['days'],
                    'total' => $selectedTier['total'],
                    'fiscal_invoices_included' => $pricing['fiscal_included'],
                    'fiscal_invoices_used' => $pricing['fiscal_used'],
                    'fiscal_invoices_extra' => $pricing['fiscal_extra_count'],
                    'fiscal_extra_amount' => $pricing['fiscal_extra_amount'],
                    'plan_snapshot' => $plan->only([
                        'code', 'name', 'price', 'currency', 'billing_period_days',
                        'max_users', 'max_stations', 'max_fiscal_invoices', 'extra_fiscal_invoice_price', 'allow_overage', 'features',
                    ]),
                    'expires_at' => now()->addHours(72),
                    'notes' => "Renovación {$selectedTier['label']} solicitada por {$targetUser->name} ({$targetUser->email}). Total: RD$ ".number_format($selectedTier['total'], 2).($pricing['fiscal_extra_count'] > 0 ? " (Incluye {$pricing['fiscal_extra_count']} comprobantes fiscales extras por RD$ ".number_format($pricing['fiscal_extra_amount'], 2).")" : ''),
                ]);

                $payment = Payment::create([
                    'checkout_order_id' => $order->id,
                    'provider' => 'bank_transfer',
                    'idempotency_key' => hash('sha256', $order->uuid.'|'.$stored['sha256']),
                    'status' => 'pending_review',
                    'amount' => $data['amount'],
                    'currency' => $order->currency,
                    'metadata' => [
                        'reference' => $data['reference'],
                        'renewal_period' => $data['renewal_period'],
                        'discount_applied' => $selectedTier['discount'],
                    ],
                ]);

                $submission = BankTransferSubmission::create([
                    'checkout_order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'bank_name' => $data['bank_name'],
                    'account_holder' => $data['account_holder'],
                    'reference' => $data['reference'],
                    'transferred_at' => $data['transferred_at'],
                    'amount' => $data['amount'],
                    'receipt_path' => $stored['path'],
                    'receipt_sha256' => $stored['sha256'],
                    'receipt_size_bytes' => $stored['size'],
                    'receipt_mime_type' => $stored['mime'],
                    'scan_status' => $stored['scan_status'],
                    'status' => 'pending',
                ]);

                $createdOrder = $order;
                $createdSubmission = $submission;

                PaymentEvent::create([
                    'checkout_order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'provider' => 'bank_transfer',
                    'provider_event_id' => 'renewal-submitted-'.$payment->id,
                    'event_type' => 'renewal.transfer_submitted',
                    'status' => 'processed',
                    'payload_hash' => hash('sha256', $stored['sha256'].'|'.$data['reference']),
                    'payload' => [
                        'company_id' => $targetCompany->id,
                        'user_id' => $targetUser->id,
                        'period' => $data['renewal_period'],
                        'total' => $selectedTier['total'],
                        'reference' => $data['reference'],
                    ],
                    'processed_at' => now(),
                ]);
            }, 3);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored['path']);
            throw $e;
        }

        if ($createdOrder && $createdSubmission) {
            $this->notifications->sendAdminRenewalAlert(
                $createdOrder,
                $createdSubmission,
                $targetCompany,
                $targetUser
            );
            $this->notifications->send($createdOrder, 'transfer_received');
        }

        return back()->with('status', '¡Comprobante de transferencia enviado con éxito! Su pago por RD$ '.number_format($selectedTier['total'], 2).' ha sido registrado y está en revisión. Su licencia se reactivará o extenderá en cuanto sea validada por el administrador.');
    }

    /**
     * Calcula los montos de 1 mes vs 1 año con 10% de descuento más recargos de comprobantes excedentes.
     */
    private function calculatePlanPricing(CommercialPlan $plan, ?Company $company = null): array
    {
        $fiscalUsage = $company ? $this->licenseService->getFiscalInvoiceUsage($company) : null;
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

    /**
     * Resuelve el plan comercial asignado a la empresa.
     */
    private function resolvePlan(Company $company): CommercialPlan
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
