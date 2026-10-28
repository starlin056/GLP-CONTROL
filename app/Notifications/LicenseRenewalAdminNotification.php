<?php

namespace App\Notifications;

use App\Models\BankTransferSubmission;
use App\Models\CheckoutOrder;
use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

class LicenseRenewalAdminNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public CheckoutOrder $order,
        public BankTransferSubmission $submission,
        public ?Company $company = null,
        public ?User $user = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $companyName = $this->company?->legal_name ?? $this->order->company?->legal_name ?? 'Empresa no especificada';
        $companyRnc = $this->company?->tax_id ?? $this->order->company?->tax_id ?? 'N/D';
        $planName = $this->order->plan_snapshot['name'] ?? $this->order->plan?->name ?? 'Plan asignado';
        
        $periodLabel = match ($this->order->renewal_period) {
            '1_year' => '1 Año (con 10% de descuento)',
            '1_month' => '1 Mes (facturación regular)',
            default => $this->order->order_type === 'renewal' ? 'Renovación de Licencia' : 'Nueva Suscripción',
        };

        $amountFormatted = number_format((float) $this->submission->amount, 2);
        $transferredAtFormatted = $this->submission->transferred_at instanceof Carbon
            ? $this->submission->transferred_at->format('d/m/Y h:i A')
            : Carbon::parse($this->submission->transferred_at)->format('d/m/Y h:i A');

        $userName = $this->user?->name ?? $this->order->customer_name;
        $userEmail = $this->user?->email ?? $this->order->customer_email;

        $mail = (new MailMessage)
            ->subject("🚨 Solicitud de Renovación: {$companyName} (RD$ {$amountFormatted}) · GLP Control")
            ->greeting('Hola, Pedro Starlin')
            ->line('Se ha recibido una nueva solicitud de renovación de licencia con comprobante de transferencia bancaria.')
            ->line("• Empresa: {$companyName} (RNC: {$companyRnc})")
            ->line("• Plan: {$planName}")
            ->line("• Período: {$periodLabel}")
            ->line("• Monto a Verificar: RD$ {$amountFormatted}")
            ->line("• Banco Emisor: {$this->submission->bank_name}")
            ->line("• Titular Emisor: {$this->submission->account_holder}")
            ->line("• Referencia / Confirmación: {$this->submission->reference}")
            ->line("• Fecha y Hora: {$transferredAtFormatted}")
            ->line("• Solicitante: {$userName} ({$userEmail})")
            ->action('Revisar y Activar en Panel Master', route('master.payments.index'))
            ->line('Revise los datos y el comprobante adjunto para validar el depósito y extender la licencia del cliente.');

        if (! empty($this->submission->receipt_path) && Storage::disk('local')->exists($this->submission->receipt_path)) {
            $fullPath = Storage::disk('local')->path($this->submission->receipt_path);
            $extension = pathinfo($fullPath, PATHINFO_EXTENSION) ?: 'jpg';
            $mail->attach($fullPath, [
                'as' => 'comprobante-'.$this->submission->reference.'.'.$extension,
                'mime' => $this->submission->receipt_mime_type ?: 'application/octet-stream',
            ]);
        }

        return $mail;
    }
}
