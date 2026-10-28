<?php

namespace App\Services\Payments;

use App\Models\BankTransferSubmission;
use App\Models\CheckoutOrder;
use App\Models\Company;
use App\Models\User;
use App\Notifications\CheckoutOrderNotification;
use App\Notifications\LicenseRenewalAdminNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class CheckoutNotificationService
{
    /** @return array{ready: bool, enabled: bool, mailer: string, queue: string, message: string} */
    public function diagnostics(): array
    {
        $enabled = (bool) config('payments.mail.enabled');
        $mailer = (string) config('mail.default');
        $queue = (string) config('queue.default');
        $ready = $enabled && ! in_array($mailer, ['log', 'array'], true);

        $message = match (true) {
            ! $enabled => 'Las notificaciones comerciales están desactivadas por PAYMENT_MAIL_ENABLED.',
            in_array($mailer, ['log', 'array'], true) => 'El correo está configurado para registrar mensajes, no para entregarlos a clientes.',
            $queue !== 'sync' => 'El correo está habilitado. Mantenga activo queue:work para procesar los envíos pendientes.',
            default => 'El correo transaccional está habilitado para entrega inmediata.',
        };

        return compact('ready', 'enabled', 'mailer', 'queue', 'message');
    }

    public function send(CheckoutOrder $order, string $event): bool
    {
        if (! $this->diagnostics()['ready']) {
            return false;
        }

        try {
            Notification::route('mail', [$order->customer_email => $order->customer_name])
                ->notify(new CheckoutOrderNotification($order, $event));

            return true;
        } catch (Throwable $e) {
            Log::warning('Fallo al enviar notificación comercial al cliente: '.$e->getMessage(), [
                'order_uuid' => $order->uuid,
                'customer_email' => $order->customer_email,
            ]);

            return false;
        }
    }

    /**
     * Envía una alerta inmediata al administrador (starlin056@gmail.com) cuando
     * un cliente envía un comprobante de transferencia para renovación o suscripción.
     */
    public function sendAdminRenewalAlert(
        CheckoutOrder $order,
        BankTransferSubmission $submission,
        ?Company $company = null,
        ?User $user = null
    ): bool {
        $adminEnabled = (bool) config('payments.admin_notification.enabled', true);
        if (! $adminEnabled) {
            return false;
        }

        $adminEmail = (string) config('payments.admin_notification.email', 'starlin056@gmail.com');
        $adminName = (string) config('payments.admin_notification.name', 'Pedro Starlin Ureña Cruz');

        if (blank($adminEmail)) {
            return false;
        }

        try {
            Notification::route('mail', [$adminEmail => $adminName])
                ->notify(new LicenseRenewalAdminNotification($order, $submission, $company, $user));

            return true;
        } catch (Throwable $e) {
            Log::warning('Fallo al enviar notificación de renovación al administrador: '.$e->getMessage(), [
                'order_uuid' => $order->uuid,
                'admin_email' => $adminEmail,
            ]);

            return false;
        }
    }
}
