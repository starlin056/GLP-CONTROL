<?php

namespace App\Notifications;

use App\Models\Company;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LicenseRenewalBackupNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $archive
     */
    public function __construct(
        public Company $company,
        public array $archive,
        public string $reason,
        public bool $attachArchive,
        public ?string $signedDownloadUrl = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $companyName = $this->company->trade_name ?: $this->company->legal_name;
        $rnc = $this->company->tax_id ?: 'N/D';
        $fromLabel = $this->archive['from']->format('d/m/Y');
        $toLabel = $this->archive['to']->format('d/m/Y');
        $sizeMb = number_format(max(1, (int) ($this->archive['size_bytes'] ?? 0)) / (1024 * 1024), 2);
        $totalAmount = number_format((float) ($this->archive['total_amount'] ?? 0), 2);

        $mail = (new MailMessage)
            ->subject("📦 Respaldo Fiscal e-CF ({$companyName} · {$fromLabel} al {$toLabel}) · GLP Control")
            ->greeting("Hola, equipo de {$companyName}")
            ->line("Se ha generado su copia de seguridad contable de comprobantes fiscales ({$this->reason}).")
            ->line("• Empresa: {$companyName} (RNC: {$rnc})")
            ->line("• Período cubierto: {$fromLabel} al {$toLabel}")
            ->line("• Comprobantes emitidos: {$this->archive['total_invoices']} (Válidos: {$this->archive['valid_invoices']} · Anulados: {$this->archive['voided_invoices']})")
            ->line("• Monto neto acumulado: RD$ {$totalAmount}")
            ->line('• Organización interna del ZIP: Mes calendario (YYYY-MM_Mes) → Subcarpeta por tipo (E31, E32, E34, E45, Serie B) → PDF oficial + índices CSV.');

        foreach ((array) ($this->archive['by_month'] ?? []) as $monthData) {
            $typesLine = collect((array) ($monthData['by_type'] ?? []))
                ->map(fn (array $t): string => "{$t['type']}: {$t['count']}")
                ->implode(' | ');
            $monthTotal = number_format((float) ($monthData['total'] ?? 0), 2);
            $mail->line("  ▸ {$monthData['label']}: {$monthData['count']} comprobantes · RD$ {$monthTotal}".($typesLine !== '' ? " ({$typesLine})" : ''));
        }

        if ($this->attachArchive && ! empty($this->archive['full_path']) && file_exists($this->archive['full_path'])) {
            $mail->attach($this->archive['full_path'], [
                'as' => $this->archive['file_name'],
                'mime' => 'application/zip',
            ]);
            $mail->line("El archivo ZIP ({$sizeMb} MB) se encuentra adjunto directamente en este correo.");
        } elseif (! empty($this->signedDownloadUrl)) {
            $mail->action('Descargar Respaldo ZIP Seguro (Válido 7 días)', $this->signedDownloadUrl);
            $mail->line("Debido a que el respaldo supera los 15 MB ({$sizeMb} MB), puede descargarlo de forma segura durante los próximos 7 días desde el botón superior.");
        }

        return $mail->line('Conserve esta segunda copia junto a su contabilidad tributaria mensual.');
    }
}
