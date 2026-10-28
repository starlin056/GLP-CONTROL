<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CheckoutOrder;
use App\Models\PaymentEvent;
use App\Models\PaymentSetting;
use App\Services\AuditService;
use App\Services\Payments\CheckoutNotificationService;
use App\Services\Payments\FinancialIncidentService;
use App\Services\Payments\OrderActivationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function index(Request $request, CheckoutNotificationService $notifications)
    {
        $query = CheckoutOrder::with(['plan', 'company', 'payments.bankTransfer'])->latest();
        $query->when($request->filled('status'), fn ($builder) => $builder->where('status', $request->string('status')));
        $query->when($request->filled('method'), fn ($builder) => $builder->where('payment_method', $request->string('method')));

        return view('master.payments.index', [
            'orders' => $query->paginate(20)->withQueryString(),
            'stats' => [
                'pending_payment' => CheckoutOrder::where('status', 'pending_payment')->count(),
                'pending_review' => CheckoutOrder::where('status', 'pending_review')->count(),
                'activated' => CheckoutOrder::where('status', 'activated')->count(),
                'rejected' => CheckoutOrder::where('status', 'payment_rejected')->count(),
                'cancelled' => CheckoutOrder::where('status', 'cancelled')->count(),
                'incidents' => CheckoutOrder::whereIn('status', ['refunded', 'disputed', 'reversed'])->count(),
                'total_paid' => CheckoutOrder::where('status', 'activated')->sum('total'),
            ],
            'settings' => PaymentSetting::first(),
            'mailDiagnostics' => $notifications->diagnostics(),
        ]);
    }

    public function show(CheckoutOrder $checkoutOrder)
    {
        return view('master.payments.show', [
            'order' => $checkoutOrder->load([
                'plan', 'company', 'administrator', 'license',
                'payments.bankTransfer.reviewer', 'events',
            ]),
        ]);
    }

    public function receipt(CheckoutOrder $checkoutOrder, int $submission)
    {
        $transfer = $checkoutOrder->bankTransfers()->findOrFail($submission);
        abort_unless(Storage::disk('local')->exists($transfer->receipt_path), 404);

        $extension = match ($transfer->receipt_mime_type) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };

        return response()->download(Storage::disk('local')->path($transfer->receipt_path), 'comprobante-'.$checkoutOrder->uuid.'.'.$extension, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function approve(
        Request $request,
        CheckoutOrder $checkoutOrder,
        OrderActivationService $activation,
        CheckoutNotificationService $notifications,
        AuditService $audit,
    ) {
        $data = $request->validate([
            'admin_password' => ['required', 'string', 'max:255'],
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->confirmMaster($request, $data['admin_password']);
        $checkoutOrder->bankTransfers()->where('status', 'pending')->latest('id')->first()?->update([
            'review_notes' => $data['review_notes'] ?? null,
        ]);

        $result = $activation->activateBankTransfer($checkoutOrder, $request->user());
        $audit->record($request, 'approved', 'payments', $checkoutOrder, [
            'payment_method' => 'bank_transfer',
            'company_id' => $result['order']->company_id,
        ]);
        $mailSent = $notifications->send($result['order'], 'payment_approved');
        if ($mailSent) {
            Password::sendResetLink(['email' => $result['user']->email]);
        }

        return view('master.payments.activated', [
            ...$result,
            'mailSent' => $mailSent,
        ]);
    }

    public function reject(Request $request, CheckoutOrder $checkoutOrder, CheckoutNotificationService $notifications, AuditService $audit)
    {
        $data = $request->validate([
            'admin_password' => ['required', 'string', 'max:255'],
            'review_notes' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $this->confirmMaster($request, $data['admin_password']);

        DB::transaction(function () use ($checkoutOrder, $request, $data): void {
            $order = CheckoutOrder::lockForUpdate()->findOrFail($checkoutOrder->id);
            abort_if(in_array($order->status, ['paid', 'activated'], true), 422, 'Una orden activada no puede rechazarse.');
            $payment = $order->payments()->where('provider', 'bank_transfer')
                ->whereHas('bankTransfer', fn ($query) => $query->where('status', 'pending'))
                ->latest('id')->lockForUpdate()->firstOrFail();
            $payment->update(['status' => 'rejected']);
            $payment->bankTransfer->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_notes' => $data['review_notes'],
            ]);
            $order->update(['status' => 'payment_rejected']);
            PaymentEvent::create([
                'checkout_order_id' => $order->id,
                'payment_id' => $payment->id,
                'provider' => 'bank_transfer',
                'provider_event_id' => 'bank-rejected-'.$payment->id,
                'event_type' => 'payment.rejected',
                'status' => 'processed',
                'payload_hash' => hash('sha256', 'bank-rejected-'.$payment->id),
                'payload' => ['reviewed_by' => $request->user()->id, 'reason' => $data['review_notes']],
                'processed_at' => now(),
            ]);
        });

        $audit->record($request, 'rejected', 'payments', $checkoutOrder, ['reason' => $data['review_notes']]);
        $notifications->send($checkoutOrder->fresh(), 'payment_rejected');

        return redirect()->route('master.payments.show', $checkoutOrder)->with('status', 'Transferencia rechazada. El cliente puede enviar un nuevo comprobante.');
    }

    public function cancel(Request $request, CheckoutOrder $checkoutOrder, CheckoutNotificationService $notifications, AuditService $audit)
    {
        $data = $request->validate([
            'admin_password' => ['required', 'string', 'max:255'],
            'cancellation_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->confirmMaster($request, $data['admin_password']);

        $reason = trim((string) ($data['cancellation_reason'] ?? '')) ?: 'Cancelada por administración Master';

        DB::transaction(function () use ($checkoutOrder, $request, $reason): void {
            $order = CheckoutOrder::lockForUpdate()->findOrFail($checkoutOrder->id);
            abort_if(in_array($order->status, ['activated', 'paid'], true), 422, 'Una orden activada o pagada no puede cancelarse directamente.');
            abort_if($order->status === 'cancelled', 422, 'La orden ya está cancelada.');

            $previousStatus = $order->status;

            // Cancelar pagos pendientes o en proceso
            foreach ($order->payments()->whereIn('status', ['pending', 'processing'])->get() as $payment) {
                $payment->update(['status' => 'cancelled']);
            }

            // Cancelar transferencias bancarias pendientes
            foreach ($order->bankTransfers()->where('status', 'pending')->get() as $transfer) {
                $transfer->update([
                    'status' => 'cancelled',
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'review_notes' => $reason,
                ]);
            }

            $previousNotes = $order->notes ? $order->notes . "\n" : '';
            $order->update([
                'status' => 'cancelled',
                'notes' => $previousNotes . '[Cancelada ' . now()->format('d/m/Y H:i') . ' por ' . $request->user()->name . ']: ' . $reason,
            ]);

            PaymentEvent::create([
                'checkout_order_id' => $order->id,
                'provider' => $order->payment_method ?: 'system',
                'provider_event_id' => 'order-cancelled-' . $order->id . '-' . time(),
                'event_type' => 'order.cancelled',
                'status' => 'processed',
                'payload_hash' => hash('sha256', 'order-cancelled-' . $order->id),
                'payload' => [
                    'cancelled_by' => $request->user()->id,
                    'reason' => $reason,
                    'previous_status' => $previousStatus,
                ],
                'processed_at' => now(),
            ]);
        });

        $audit->record($request, 'cancelled', 'payments', $checkoutOrder, ['reason' => $reason]);
        $notifications->send($checkoutOrder->fresh(), 'order_cancelled');

        return redirect()->back()->with('status', 'Solicitud cancelada correctamente.');
    }

    public function issue(
        Request $request,
        CheckoutOrder $checkoutOrder,
        FinancialIncidentService $incidents,
        CheckoutNotificationService $notifications,
        AuditService $audit,
    ) {
        $data = $request->validate([
            'action' => ['required', 'in:refunded,chargeback,reversed'],
            'notes' => ['required', 'string', 'min:10', 'max:1000'],
            'admin_password' => ['required', 'string', 'max:255'],
        ]);
        $this->confirmMaster($request, $data['admin_password']);

        $result = $incidents->record(
            $checkoutOrder,
            $request->user(),
            $data['action'],
            $data['notes'],
        );
        $audit->record($request, $data['action'], 'payments', $checkoutOrder, [
            'payment_id' => $result['payment']->id,
            'license_id' => $result['license']?->id,
            'reason' => $data['notes'],
        ]);
        if (! $result['already_recorded']) {
            $notifications->send($result['order'], 'payment_'.$data['action']);
        }

        return redirect()->route('master.payments.show', $checkoutOrder)->with(
            'status',
            $result['already_recorded']
                ? 'La incidencia ya estaba registrada.'
                : 'Incidencia registrada y licencia suspendida sin eliminar los datos de la empresa.',
        );
    }
    public function create()
    {
        return view('master.payments.create', [
            'companies' => \App\Models\Company::orderBy('legal_name')->get(),
            'plans' => \App\Models\CommercialPlan::where('active', true)->orderBy('price')->get(),
        ]);
    }

    public function store(
        Request $request,
        OrderActivationService $activation,
        CheckoutNotificationService $notifications,
        AuditService $audit,
        \App\Services\SecureUploadService $uploads,
    ) {
        $data = $request->validate([
            'company_id' => ['required', 'exists:companies,id'],
            'commercial_plan_id' => ['required', 'exists:commercial_plans,id'],
            'amount_paid' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'reference' => ['nullable', 'string', 'max:255'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'admin_password' => ['required', 'string', 'max:255'],
            'billing_cycle' => ['nullable', 'in:monthly,annual'],
        ]);

        $this->confirmMaster($request, $data['admin_password']);

        $company = \App\Models\Company::findOrFail($data['company_id']);
        $plan = \App\Models\CommercialPlan::findOrFail($data['commercial_plan_id']);

        $admin = \App\Models\User::where('company_id', $company->id)->where('active', true)->where('is_master', false)->first();
        if (!$admin) {
            throw ValidationException::withMessages(['company_id' => 'La empresa no tiene ningún usuario administrador activo al cual vincular el pago.']);
        }

        $stored = $uploads->store($request->file('receipt'), 'payments/receipts');

        try {
        $checkoutOrder = DB::transaction(function () use ($data, $company, $plan, $admin, $stored, $request) {
            $cycle = ($data['billing_cycle'] ?? 'monthly') === 'annual' ? 'annual' : 'monthly';
            $daysToAdd = \App\Models\CommercialPlan::daysForCycle($cycle, $plan);
            $listPrice = $cycle === 'annual' ? $plan->listedAnnualPrice() : (float) $plan->price;
            $discount = max(0, $listPrice - $data['amount_paid']);

            $order = CheckoutOrder::create([
                'uuid' => \Illuminate\Support\Str::uuid()->toString(),
                'public_token' => \Illuminate\Support\Str::random(40),
                'request_ip_hash' => hash('sha256', $request->ip()),
                'commercial_plan_id' => $plan->id,
                'company_id' => $company->id,
                'user_id' => $admin->id,
                'customer_name' => $admin->name,
                'customer_email' => $admin->email,
                'company_legal_name' => $company->legal_name,
                'company_trade_name' => $company->trade_name,
                'company_tax_id' => $company->tax_id,
                'customer_phone' => $company->phone ?? '0000000000',
                'station_name' => $company->stations()->first()?->name ?? 'Sede Principal',
                'station_code' => $company->stations()->first()?->code ?? 'SUC-01',
                'payment_method' => 'bank_transfer',
                'order_type' => 'renewal',
                'renewal_period' => $cycle === 'annual' ? '1_year' : '1_month',
                'status' => 'pending_review',
                'currency' => 'DOP',
                'subtotal' => $listPrice,
                'tax' => 0,
                'discount_amount' => $discount,
                'discount_percent' => $listPrice > 0 ? ($discount / $listPrice * 100) : 0,
                'days_to_add' => $daysToAdd,
                'total' => $data['amount_paid'],
                'plan_snapshot' => $plan->toArray(),
                'expires_at' => now()->addDays(2),
                'notes' => 'Registro de pago manual: ' . ($data['notes'] ?? ''),
            ]);

            $payment = \App\Models\Payment::create([
                'checkout_order_id' => $order->id,
                'provider' => 'bank_transfer',
                'provider_transaction_id' => 'manual-'.\Illuminate\Support\Str::random(10),
                'idempotency_key' => hash('sha256', $order->uuid.'|'.$stored['sha256']),
                'status' => 'pending_review',
                'amount' => $data['amount_paid'],
                'currency' => 'DOP',
                'metadata' => ['manual' => true, 'registered_by' => $request->user()->id, 'reference' => $data['reference'] ?? null],
            ]);

            \App\Models\BankTransferSubmission::create([
                'checkout_order_id' => $order->id,
                'payment_id' => $payment->id,
                'bank_name' => 'Pago Manual Directo',
                'account_holder' => 'Master/Administrador',
                'reference' => $data['reference'] ?? 'S/R',
                'transferred_at' => now(),
                'amount' => $data['amount_paid'],
                'receipt_path' => $stored['path'],
                'receipt_sha256' => $stored['sha256'],
                'receipt_size_bytes' => $stored['size'],
                'receipt_mime_type' => $stored['mime'],
                'scan_status' => $stored['scan_status'],
                'status' => 'pending',
            ]);

            PaymentEvent::create([
                'checkout_order_id' => $order->id,
                'payment_id' => $payment->id,
                'provider' => 'bank_transfer',
                'provider_event_id' => 'bank-manual-'.$payment->id,
                'event_type' => 'transfer.manual_registered',
                'status' => 'processed',
                'payload_hash' => hash('sha256', $stored['sha256'].'|manual'),
                'payload' => ['registered_by' => $request->user()->id, 'amount' => $data['amount_paid']],
                'processed_at' => now(),
            ]);

            return $order;
        });
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($stored['path']);
            throw $exception;
        }

        $result = $activation->activateBankTransfer($checkoutOrder, $request->user());

        $audit->record($request, 'manual_payment', 'payments', $checkoutOrder, [
            'amount_paid' => $data['amount_paid'],
            'company_id' => $company->id,
        ]);

        try {
            $notifications->send($result['order'], 'payment_approved');
        } catch (\Throwable $exception) {
            report($exception);
        }

        return redirect()->route('master.payments.show', $checkoutOrder)->with('status', 'Pago manual registrado y aprobado correctamente.');
    }

    private function confirmMaster(Request $request, string $password): void
    {
        if (! Hash::check($password, $request->user()->password)) {
            throw ValidationException::withMessages(['admin_password' => 'La contraseña Master no es correcta.']);
        }
    }
}
