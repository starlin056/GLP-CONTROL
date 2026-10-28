<?php

namespace App\Http\Controllers;

use App\Models\BankTransferSubmission;
use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\CheckoutRegistrationGuard;
use App\Services\Payments\CheckoutNotificationService;
use App\Services\RncLookupService;
use App\Services\Payments\PaymentConfiguration;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SecureUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CheckoutController extends Controller
{
    public function create(CommercialPlan $commercialPlan, PaymentGatewayManager $gateways): View
    {
        abort_unless($commercialPlan->active, 404);

        return view('checkout.create', [
            'plan' => $commercialPlan,
            'paymentMethods' => $gateways->availability(),
        ]);
    }

    public function store(
        Request $request,
        CommercialPlan $commercialPlan,
        PaymentGatewayManager $gateways,
        CheckoutNotificationService $notifications,
        CheckoutRegistrationGuard $identity,
    ): RedirectResponse {
        abort_unless($commercialPlan->active, 404);
        $allowedMethods = collect($gateways->availability())->filter()->keys()->all();
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:40'],
            'company_legal_name' => ['required', 'string', 'max:180'],
            'company_trade_name' => ['nullable', 'string', 'max:180'],
            'company_tax_id' => ['required', 'string', 'max:30'],
            'station_name' => ['required', 'string', 'max:180'],
            'payment_method' => ['required', Rule::in($allowedMethods)],
            'terms' => ['accepted'],
        ]);
        $data['customer_email'] = strtolower(trim($data['customer_email']));
        $data = $identity->enforce($data);
        $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        $legalAcceptance = [
            'terms_version' => (string) config('legal.version'),
            'privacy_version' => (string) config('legal.version'),
            'security_policy_version' => (string) config('legal.version'),
            'accepted_at' => now()->toIso8601String(),
            'request_ip_hash' => $ipHash,
        ];

        $order = DB::transaction(function () use ($commercialPlan, $data, $ipHash, $legalAcceptance): CheckoutOrder {
            $emailOrders = CheckoutOrder::where('customer_email', $data['customer_email'])
                ->where('created_at', '>=', now()->subDay())
                ->whereIn('status', ['pending_payment', 'pending_review'])
                ->lockForUpdate()
                ->count();
            $ipOrders = CheckoutOrder::where('request_ip_hash', $ipHash)
                ->where('created_at', '>=', now()->subDay())
                ->whereIn('status', ['pending_payment', 'pending_review'])
                ->lockForUpdate()
                ->count();

            if ($emailOrders >= 3 || $ipOrders >= 10) {
                throw ValidationException::withMessages([
                    'customer_email' => 'Existen solicitudes pendientes recientes. Finalice o espere el vencimiento antes de crear otra.',
                ]);
            }

            $order = CheckoutOrder::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'public_token' => Str::random(64),
                'request_ip_hash' => $ipHash,
                'commercial_plan_id' => $commercialPlan->id,
                'station_code' => 'EST-01',
                'status' => 'pending_payment',
                'currency' => $commercialPlan->currency,
                'subtotal' => $commercialPlan->price,
                'tax' => 0,
                'total' => $commercialPlan->price,
                'plan_snapshot' => $commercialPlan->only([
                    'code', 'name', 'price', 'currency', 'billing_period_days',
                    'max_users', 'max_stations', 'features',
                ]),
                'expires_at' => now()->addHours(config('payments.order_expiration_hours')),
            ]);
            $eventPayload = [
                'method' => $data['payment_method'],
                'total' => $order->total,
                'legal_acceptance' => $legalAcceptance,
            ];
            PaymentEvent::create([
                'checkout_order_id' => $order->id,
                'provider' => $data['payment_method'],
                'provider_event_id' => 'order-created-'.$order->uuid,
                'event_type' => 'order.created',
                'status' => 'processed',
                'payload_hash' => hash('sha256', json_encode($eventPayload, JSON_THROW_ON_ERROR)),
                'payload' => $eventPayload,
                'processed_at' => now(),
            ]);

            return $order;
        }, 3);

        $notifications->send($order, 'order_created');
        $result = $gateways->gateway($data['payment_method'])->initiate($order);

        return redirect()->to($result['url']);
    }

    public function lookupRnc(Request $request, RncLookupService $lookup)
    {
        $data = $request->validate(['customer_tax_id' => ['required', 'string', 'max:30']]);
        $official = $lookup->consult($data['customer_tax_id']);

        return response()->json([
            'tax_id' => $official['tax_id'],
            'identification_type' => $official['identification_type'],
            'legal_name' => $official['legal_name'],
            'trade_name' => $official['trade_name'],
            'address' => $official['address'],
            'economic_activity' => $official['economic_activity'],
            'tax_status' => $official['tax_status'],
        ]);
    }

    public function show(Request $request, CheckoutOrder $checkoutOrder, PaymentConfiguration $configuration): View
    {
        $this->assertPublicAccess($request, $checkoutOrder);

        return view('checkout.show', [
            'order' => $checkoutOrder->load(['plan', 'payments.bankTransfer']),
            'bank' => $bank = $configuration->bankTransfer(),
            'bankConfigured' => filled($bank['bank_name'] ?? null) && filled($bank['account_number'] ?? null),
            'receiptPdfEnabled' => app(SecureUploadService::class)->pdfUploadsAllowed(),
        ]);
    }

    public function storeTransfer(
        Request $request,
        CheckoutOrder $checkoutOrder,
        CheckoutNotificationService $notifications,
        SecureUploadService $uploads,
    ): RedirectResponse {
        $this->assertPublicAccess($request, $checkoutOrder);
        abort_unless($checkoutOrder->payment_method === 'bank_transfer', 404);

        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_holder' => ['required', 'string', 'max:180'],
            'reference' => ['required', 'string', 'max:100'],
            'transferred_at' => ['required', 'date', 'before_or_equal:now'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'receipt' => [
                'required',
                'file',
                'mimes:'.($uploads->pdfUploadsAllowed() ? 'pdf,jpg,jpeg,png' : 'jpg,jpeg,png'),
                'max:5120',
            ],
        ]);

        $stored = $uploads->store(
            $request->file('receipt'),
            'payment-receipts',
            $uploads->pdfUploadsAllowed(),
        );
        try {
            DB::transaction(function () use ($checkoutOrder, $data, $stored): void {
                $order = CheckoutOrder::whereKey($checkoutOrder->id)->lockForUpdate()->firstOrFail();
                if ($order->expires_at->isPast()) {
                    throw ValidationException::withMessages(['order' => 'La orden venció. Seleccione nuevamente el plan.']);
                }
                if (in_array($order->status, ['paid', 'activated'], true)) {
                    throw ValidationException::withMessages(['order' => 'Esta orden ya fue pagada.']);
                }
                if ($order->bankTransfers()->where('status', 'pending')->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['order' => 'Ya existe un comprobante pendiente de revisión.']);
                }
                if (BankTransferSubmission::where('receipt_sha256', $stored['sha256'])
                    ->orWhere(fn ($query) => $query->where('bank_name', $data['bank_name'])->where('reference', $data['reference']))
                    ->lockForUpdate()
                    ->exists()) {
                    throw ValidationException::withMessages(['receipt' => 'Este comprobante o referencia ya fue registrado.']);
                }

                $totalBytes = (int) BankTransferSubmission::where('status', 'pending')->lockForUpdate()->sum('receipt_size_bytes');
                $emailBytes = (int) BankTransferSubmission::where('status', 'pending')
                    ->whereHas('order', fn ($query) => $query->where('customer_email', $order->customer_email))
                    ->lockForUpdate()
                    ->sum('receipt_size_bytes');
                if ($totalBytes + $stored['size'] > config('security.uploads.checkout_max_total_bytes')
                    || $emailBytes + $stored['size'] > config('security.uploads.checkout_max_email_bytes')) {
                    throw ValidationException::withMessages(['receipt' => 'Se alcanzó temporalmente la cuota de comprobantes pendientes.']);
                }

                $payment = Payment::create([
                    'checkout_order_id' => $order->id,
                    'provider' => 'bank_transfer',
                    'idempotency_key' => hash('sha256', $order->uuid.'|'.$stored['sha256']),
                    'status' => 'pending_review',
                    'amount' => $data['amount'],
                    'currency' => $order->currency,
                    'metadata' => ['reference' => $data['reference']],
                ]);
                BankTransferSubmission::create([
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
                $order->update(['status' => 'pending_review']);
                PaymentEvent::create([
                    'checkout_order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'provider' => 'bank_transfer',
                    'provider_event_id' => 'bank-submitted-'.$payment->id,
                    'event_type' => 'transfer.submitted',
                    'status' => 'processed',
                    'payload_hash' => hash('sha256', $stored['sha256'].'|'.$data['reference']),
                    'payload' => ['reference' => $data['reference'], 'amount' => $data['amount']],
                    'processed_at' => now(),
                ]);
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored['path']);
            throw $exception;
        }

        $freshOrder = $checkoutOrder->fresh();
        $notifications->send($freshOrder, 'transfer_received');

        $latestSubmission = $freshOrder->bankTransfers()->latest('id')->first();
        if ($latestSubmission) {
            $notifications->sendAdminRenewalAlert(
                $freshOrder,
                $latestSubmission,
                $freshOrder->company,
                $freshOrder->user
            );
        }

        return redirect()->route('checkout.show', [
            'checkoutOrder' => $checkoutOrder,
            'token' => $checkoutOrder->public_token,
        ])->with('status', 'Comprobante recibido. La orden quedó pendiente de revisión.');
    }

    private function assertPublicAccess(Request $request, CheckoutOrder $order): void
    {
        abort_unless($order->hasValidPublicToken($request->string('token')->toString()), 404);
    }
}
