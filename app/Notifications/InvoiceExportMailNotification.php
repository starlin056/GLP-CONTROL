<?php

namespace App\Notifications;

use App\Models\Company;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceExportMailNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $summary
     * @param  array<int, array{
     *   format: string,
     *   label: string,
     *   file_name: string,
     *   full_path: string,
     *   mime: string,
     *   size_bytes: int,
     *   attached: bool,
     *   signed_url: string
     * }>  $artifacts
     */
    public function __construct(
        public Company $company,
        public string $periodLabel,
        public string $filtersLabel,
        public array $summary,
        public array $artifacts,
        public ?string $senderNote = null,
        public ?string $requestedByName = null,
        public int $signedLinkDays = 7,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = (string) config('app.name', 'GLP Control');
        $companyName = $this->company->trade_name ?: ($this->company->legal_name ?: $appName);
        $companyPhone = trim((string) ($this->company->phone ?? ''));
        $rnc = $this->company->tax_id ?: 'N/D';
        $supportEmail = (string) config('mail.from.address', 'info@peguerogas.com');
        $totalCount = (int) ($this->summary['total_count'] ?? 0);
        $validCount = (int) ($this->summary['valid_count'] ?? 0);
        $voidedCount = (int) ($this->summary['voided_count'] ?? 0);
        $netSubtotal = number_format((float) ($this->summary['net_subtotal'] ?? 0), 2);
        $netTax = number_format((float) ($this->summary['net_tax'] ?? 0), 2);
        $netTotal = number_format((float) ($this->summary['net_total'] ?? 0), 2);
        $netGallons = number_format((float) ($this->summary['net_gallons'] ?? 0), 2);
        $byType = array_values((array) ($this->summary['by_type'] ?? []));
        $senderNote = filled($this->senderNote) ? trim((string) $this->senderNote) : null;
        $requestedByName = filled($this->requestedByName) ? trim((string) $this->requestedByName) : null;

        $mail = (new MailMessage)
            ->subject("Paquete Contable · {$companyName} ({$this->periodLabel}) · GLP Control");

        $companyEmail = trim((string) ($this->company->email ?? ''));
        if ($companyEmail !== '' && filter_var($companyEmail, FILTER_VALIDATE_EMAIL) !== false && strcasecmp($companyEmail, $supportEmail) !== 0) {
            $mail->replyTo($companyEmail, $companyName);
        }

        $artifactsView = [];
        $hasLinkedFiles = false;

        foreach ($this->artifacts as $artifact) {
            $sizeFormatted = $this->formatBytes((int) ($artifact['size_bytes'] ?? 0));
            $isAttached = ($artifact['attached'] ?? false)
                && ! empty($artifact['full_path'])
                && file_exists($artifact['full_path']);

            if ($isAttached) {
                $mail->attach($artifact['full_path'], [
                    'as' => $artifact['file_name'],
                    'mime' => $artifact['mime'],
                ]);
            } elseif (! empty($artifact['signed_url'])) {
                $hasLinkedFiles = true;
            }

            $artifactsView[] = [
                'format' => (string) ($artifact['format'] ?? 'zip'),
                'label' => (string) ($artifact['label'] ?? 'Documento'),
                'file_name' => (string) ($artifact['file_name'] ?? ''),
                'size_formatted' => $sizeFormatted,
                'attached' => $isAttached,
                'signed_url' => (string) ($artifact['signed_url'] ?? ''),
            ];
        }

        return $mail->view(
            [
                'html' => 'emails.invoices.export-package',
                'text' => 'emails.invoices.export-package-text',
            ],
            [
                'appName' => $appName,
                'companyName' => $companyName,
                'companyPhone' => $companyPhone,
                'rnc' => $rnc,
                'periodLabel' => $this->periodLabel,
                'filtersLabel' => $this->filtersLabel,
                'generatedAt' => now()->format('d/m/Y H:i'),
                'senderNote' => $senderNote,
                'requestedByName' => $requestedByName,
                'supportEmail' => $supportEmail,
                'totalCount' => $totalCount,
                'validCount' => $validCount,
                'voidedCount' => $voidedCount,
                'netSubtotal' => $netSubtotal,
                'netTax' => $netTax,
                'netTotal' => $netTotal,
                'netGallons' => $netGallons,
                'byType' => $byType,
                'artifactsView' => $artifactsView,
                'hasLinkedFiles' => $hasLinkedFiles,
                'signedLinkDays' => max(1, $this->signedLinkDays),
            ]
        );
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        return number_format(max(1, $bytes) / 1024, 1).' KB';
    }
}
