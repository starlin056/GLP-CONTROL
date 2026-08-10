<?php

namespace App\Services\Payments;

use App\Models\CheckoutOrder;
use App\Notifications\CheckoutOrderNotification;
use Illuminate\Support\Facades\Notification;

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

        Notification::route('mail', [$order->customer_email => $order->customer_name])
            ->notify(new CheckoutOrderNotification($order, $event));

        return true;
    }
}
