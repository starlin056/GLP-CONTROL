<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerInvoiceMailNotification extends Notification
{
    public function __construct(
        public Invoice $invoice,
        public string $pdfBytes,
        public string $pdfFilename,
        public ?string $xmlBytes = null,
        public ?string $xmlFilename = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = $this->invoice->company;
        $companyName = $company?->trade_name ?: ($company?->legal_name ?: config('app.name', 'GLP Control'));
        $rnc = $company?->tax_id ?: 'N/D';
        $customerName = $this->invoice->customer_name ?: 'Cliente';
        $totalFormatted = number_format((float) $this->invoice->total, 2);
        $issuedLabel = $this->invoice->issued_at?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i');

        $mail = (new MailMessage)
            ->subject("Comprobante Fiscal {$this->invoice->ncf} · {$companyName}")
            ->greeting("Estimado/a {$customerName},")
            ->line("Adjunto encontrará su comprobante fiscal emitido por {$companyName} (RNC: {$rnc}).")
            ->line("• Comprobante (NCF / e-NCF): {$this->invoice->ncf}")
            ->line("• Tipo de documento: {$this->invoice->document_type}")
            ->line("• Fecha de emisión: {$issuedLabel}")
            ->line("• Monto total: RD$ {$totalFormatted}")
            ->attachData($this->pdfBytes, $this->pdfFilename, [
                'mime' => 'application/pdf',
            ]);

        if ($this->xmlBytes !== null && $this->xmlBytes !== '' && $this->xmlFilename) {
            $mail->attachData($this->xmlBytes, $this->xmlFilename, [
                'mime' => 'application/xml',
            ]);
            $mail->line('También incluimos el archivo XML firmado electrónicamente correspondiente.');
        }

        if ($this->invoice->public_token) {
            $mail->action('Verificar Comprobante en Línea', route('invoices.verify', $this->invoice));
        }

        return $mail->line('Gracias por su preferencia.');
    }
}
