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
                'pending_review' => CheckoutOrder::where('status', 'pending_review')->count(),
                'activated' => CheckoutOrder::where('status', 'activated')->count(),
                'rejected' => CheckoutOrder::where('status', 'payment_rejected')->count(),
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

    private function confirmMaster(Request $request, string $password): void
    {
        if (! Hash::check($password, $request->user()->password)) {
            throw ValidationException::withMessages(['admin_password' => 'La contraseña Master no es correcta.']);
        }
    }
}
