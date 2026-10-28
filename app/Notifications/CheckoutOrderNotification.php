<?php

namespace App\Notifications;

use App\Models\CheckoutOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CheckoutOrderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public CheckoutOrder $order, public string $event) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = match ($this->event) {
            'transfer_received' => ['Comprobante recibido', 'Recibimos su comprobante. La orden está pendiente de verificación administrativa.'],
            'payment_approved' => ['Pago aprobado', 'El pago fue aprobado y su licencia de GLP Control quedó activada.'],
            'payment_rejected' => ['Pago requiere corrección', 'No fue posible validar el comprobante. Revise las observaciones y envíe uno nuevo.'],
            'payment_refunded' => ['Reembolso registrado', 'Se registró el reembolso y la licencia quedó suspendida. Contacte a soporte si necesita una aclaración.'],
            'payment_chargeback' => ['Pago en disputa', 'Se registró un contracargo y la licencia quedó suspendida mientras se revisa el caso.'],
            'payment_reversed' => ['Pago reversado', 'El pago fue reversado y la licencia quedó suspendida.'],
            'order_cancelled' => ['Solicitud cancelada', 'Su solicitud de orden comercial ha sido cancelada por la administración. Puede realizar una nueva solicitud cuando lo desee.'],
            default => ['Orden creada', 'Su orden fue creada. Complete el método de pago seleccionado para continuar.'],
        };

        return (new MailMessage)
            ->subject($content[0].' · GLP Control')
            ->greeting('Hola, '.$this->order->customer_name)
            ->line($content[1])
            ->line('Orden: '.$this->order->uuid)
            ->line('Plan: '.$this->order->plan_snapshot['name'])
            ->line('Total: RD$ '.number_format((float) $this->order->total, 2))
            ->action('Consultar orden', route('checkout.show', [
                'checkoutOrder' => $this->order,
                'token' => $this->order->public_token,
            ]))
            ->line('No comparta el enlace de seguimiento de su orden.');
    }
}
