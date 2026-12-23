<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyMonthlyInvoiceRecipient;
use App\Models\MonthlyInvoiceDispatchLog;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Coordina el almacenamiento de correos destinatarios por empresa y el envío
 * automático mensual de facturas con archivos adjuntos todos los días 1 de cada mes
 * dentro de la ventana estricta de 01:00 AM a 05:00 AM (America/Santo_Domingo).
 */
class MonthlyInvoiceAutoSendService
{
    public const TIMEZONE = 'America/Santo_Domingo';
    public const DEFAULT_WINDOW_START = '01:00';
    public const DEFAULT_WINDOW_END = '05:00';
    public const MAX_ATTEMPTS_PER_MONTH = 3;
    public const MAX_SAVED_RECIPIENTS = 10;
    public const MONTHLY_SIGNED_LINK_DAYS = 15;

    public function __construct(
        private readonly InvoiceExportService $invoiceExports,
        private readonly FiscalBackupService $fiscalBackups,
    ) {}

    /**
     * Guarda/reactiva automáticamente los correos utilizados en un envío para reutilizarlos
     * todos los meses de manera automática el día 1.
     *
     * @param  array<int, string>  $emails
     * @return array<int, CompanyMonthlyInvoiceRecipient>
     */
    public function rememberRecipients(
        Company $company,
        array $emails,
        ?int $userId = null,
        string $source = 'manual_send',
        bool $markSentNow = false,
        ?string $label = null
    ): array {
        $saved = [];
        $seen = [];
        $now = now();

        // Si la empresa aún no tenía registros en la tabla pero sí tenía backup_email, preservarlo primero
        $hasExistingRows = CompanyMonthlyInvoiceRecipient::query()
            ->where('company_id', $company->id)
            ->exists();
        $backupEmail = mb_strtolower(trim((string) ($company->backup_email ?? '')), 'UTF-8');
        if (! $hasExistingRows && $backupEmail !== '' && filter_var($backupEmail, FILTER_VALIDATE_EMAIL)) {
            CompanyMonthlyInvoiceRecipient::firstOrCreate(
                ['company_id' => $company->id, 'email' => $backupEmail],
                [
                    'label' => 'Correo de respaldo principal',
                    'active' => true,
                    'source' => 'backup_migration',
                    'added_by' => null,
                    'last_sent_at' => null,
                ]
            );
        }

        foreach ($emails as $rawEmail) {
            $email = mb_strtolower(trim((string) $rawEmail), 'UTF-8');
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            if (isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;

            $existing = CompanyMonthlyInvoiceRecipient::query()
                ->where('company_id', $company->id)
                ->where('email', $email)
                ->first();

            if ($existing) {
                $updates = ['active' => true];
                if ($markSentNow) {
                    $updates['last_sent_at'] = $now;
                }
                if (filled($label) && blank($existing->label)) {
                    $updates['label'] = trim((string) $label);
                }
                $existing->forceFill($updates)->save();
                $saved[] = $existing;
            } else {
                $currentCount = CompanyMonthlyInvoiceRecipient::query()
                    ->where('company_id', $company->id)
                    ->count();
                if ($currentCount >= self::MAX_SAVED_RECIPIENTS) {
                    continue;
                }

                $saved[] = CompanyMonthlyInvoiceRecipient::create([
                    'company_id' => $company->id,
                    'email' => $email,
                    'label' => filled($label) ? trim((string) $label) : null,
                    'active' => true,
                    'source' => $source,
                    'added_by' => $userId,
                    'last_sent_at' => $markSentNow ? $now : null,
                ]);
            }
        }

        // Sincronizar backup_email si estaba vacío para compatibilidad con módulos previos
        if ($saved !== [] && blank($company->backup_email)) {
            $company->forceFill(['backup_email' => $saved[0]->email])->save();
        }

        return $saved;
    }

    /**
     * Resuelve los correos activos para el envío automático mensual de una empresa.
     * Si la empresa ya tiene registros en `company_monthly_invoice_recipients`, esa tabla
     * es la fuente oficial de verdad (respetando pausas/eliminaciones). Si nunca ha sido
     * poblada, usa el fallback heredado (`backup_email` / administradores).
     *
     * @return array<int, string>
     */
    public function resolveMonthlyRecipients(Company $company): array
    {
        $hasConfiguredTable = CompanyMonthlyInvoiceRecipient::query()
            ->where('company_id', $company->id)
            ->exists();

        if ($hasConfiguredTable) {
            return CompanyMonthlyInvoiceRecipient::query()
                ->where('company_id', $company->id)
                ->where('active', true)
                ->orderBy('id')
                ->pluck('email')
                ->map(static fn (mixed $e): string => mb_strtolower(trim((string) $e), 'UTF-8'))
                ->filter(static fn (string $e): bool => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) !== false)
                ->unique()
                ->values()
                ->all();
        }

        return array_values(array_unique(array_map(
            static fn (string $e): string => mb_strtolower(trim($e), 'UTF-8'),
            $this->fiscalBackups->resolveBackupRecipients($company)
        )));
    }

    /**
     * Devuelve el string prellenado para el campo de destinatarios en la UI.
     */
    public function defaultRecipientsInput(Company $company): string
    {
        $active = $this->resolveMonthlyRecipients($company);
        if ($active !== []) {
            return implode(', ', array_slice($active, 0, 5));
        }

        return (string) ($company->backup_email ?: $company->email ?: '');
    }

    /**
     * Valida que el instante indicado sea el día 1 del mes y esté dentro de la ventana horaria
     * configurada (por defecto 01:00 a 05:00 AM en America/Santo_Domingo).
     */
    public function isWithinDispatchWindow(
        ?CarbonInterface $moment = null,
        string $windowStart = self::DEFAULT_WINDOW_START,
        string $windowEnd = self::DEFAULT_WINDOW_END
    ): bool {
        $local = $moment
            ? Carbon::instance($moment)->copy()->timezone(self::TIMEZONE)
            : now(self::TIMEZONE);

        if ((int) $local->day !== 1) {
            return false;
        }

        return $this->isTimeInsideWindow($local, $windowStart, $windowEnd);
    }

    public function isTimeInsideWindow(
        CarbonInterface $localMoment,
        string $windowStart = self::DEFAULT_WINDOW_START,
        string $windowEnd = self::DEFAULT_WINDOW_END
    ): bool {
        $local = Carbon::instance($localMoment)->copy()->timezone(self::TIMEZONE);
        $currentMinutes = ((int) $local->hour * 60) + (int) $local->minute;

        $startMinutes = $this->parseHourMinutes($windowStart, 60);  // 01:00
        $endMinutes = $this->parseHourMinutes($windowEnd, 300);     // 05:00

        return $currentMinutes >= $startMinutes && $currentMinutes < $endMinutes;
    }

    /**
     * Ejecuta el envío mensual automático de una empresa para el mes calendario especificado.
     * Garantiza idempotencia por `(company_id, period_month)` y reintento exclusivo de
     * destinatarios fallidos dentro de la ventana 01:00–05:00 AM.
     *
     * @return array{
     *   status: string,
     *   sent: bool,
     *   skipped: bool,
     *   period_month: string,
     *   recipients: array<int, string>,
     *   delivered_recipients: array<int, string>,
     *   failed_recipients: array<int, string>,
     *   total_invoices: int,
     *   delivery_mode: ?string,
     *   message: string
     * }
     */
    public function dispatchCompanyForMonth(
        Company $company,
        CarbonInterface $monthAnchor,
        bool $force = false,
        bool $resend = false,
        bool $dryRun = false,
        ?CarbonInterface $now = null
    ): array {
        $anchor = Carbon::instance($monthAnchor)->copy()->timezone(self::TIMEZONE)->startOfMonth();
        $periodMonth = $anchor->format('Y-m');
        $monthNumber = (int) $anchor->format('n');
        $monthLabel = (FiscalBackupService::MONTH_NAMES_ES[$monthNumber] ?? $anchor->format('m')).' '.$anchor->format('Y');

        $windowStart = $this->sanitizeWindowTime($company->monthly_auto_send_window_start, self::DEFAULT_WINDOW_START);
        $windowEnd = $this->sanitizeWindowTime($company->monthly_auto_send_window_end, self::DEFAULT_WINDOW_END);
        $clock = $now ? Carbon::instance($now)->copy()->timezone(self::TIMEZONE) : now(self::TIMEZONE);

        if (! $company->monthly_auto_send_enabled && ! $force) {
            return $this->resultPayload('skipped_disabled', false, true, $periodMonth, [], [], [], 0, null, 'Envío automático mensual desactivado para la empresa.');
        }

        if (! $force && ! $this->isWithinDispatchWindow($clock, $windowStart, $windowEnd)) {
            return $this->resultPayload(
                'skipped_outside_window',
                false,
                true,
                $periodMonth,
                [],
                [],
                [],
                0,
                null,
                "Fuera de la ventana autorizada (día 1, {$windowStart}–{$windowEnd} ".self::TIMEZONE."). Hora actual: {$clock->format('Y-m-d H:i')}."
            );
        }

        $existingLog = MonthlyInvoiceDispatchLog::query()
            ->where('company_id', $company->id)
            ->where('period_month', $periodMonth)
            ->first();

        if ($existingLog && ! $resend) {
            if ($existingLog->status === MonthlyInvoiceDispatchLog::STATUS_SENT) {
                return $this->resultPayload(
                    'skipped_already_sent',
                    false,
                    true,
                    $periodMonth,
                    (array) ($existingLog->recipients_json ?? []),
                    (array) ($existingLog->delivered_recipients_json ?? []),
                    [],
                    (int) $existingLog->total_invoices,
                    $existingLog->delivery_mode,
                    "Ya fue enviado exitosamente el {$existingLog->sent_at?->timezone(self::TIMEZONE)->format('d/m/Y H:i')} (cero duplicados)."
                );
            }

            if ($existingLog->status === MonthlyInvoiceDispatchLog::STATUS_SKIPPED_EMPTY) {
                return $this->resultPayload(
                    'skipped_empty',
                    false,
                    true,
                    $periodMonth,
                    [],
                    [],
                    [],
                    0,
                    'skipped',
                    "Sin comprobantes emitidos para {$monthLabel} (verificado previamente)."
                );
            }

            if ((int) $existingLog->attempts >= self::MAX_ATTEMPTS_PER_MONTH && ! $force) {
                return $this->resultPayload(
                    'skipped_max_attempts',
                    false,
                    true,
                    $periodMonth,
                    (array) ($existingLog->recipients_json ?? []),
                    (array) ($existingLog->delivered_recipients_json ?? []),
                    (array) ($existingLog->failed_recipients_json ?? []),
                    (int) $existingLog->total_invoices,
                    $existingLog->delivery_mode,
                    'Alcanzó el máximo de '.self::MAX_ATTEMPTS_PER_MONTH.' intentos en la ventana mensual.'
                );
            }
        }

        $allRecipients = $this->resolveMonthlyRecipients($company);
        if ($allRecipients === []) {
            if (! $dryRun) {
                MonthlyInvoiceDispatchLog::updateOrCreate(
                    ['company_id' => $company->id, 'period_month' => $periodMonth],
                    [
                        'status' => MonthlyInvoiceDispatchLog::STATUS_SKIPPED_NO_RECIPIENTS,
                        'package' => $this->resolveCompanyPackage($company),
                        'delivery_mode' => 'skipped',
                        'recipients_json' => [],
                        'delivered_recipients_json' => [],
                        'failed_recipients_json' => [],
                        'error_message' => 'No hay correos guardados activos para el envío mensual.',
                        'started_at' => $clock,
                    ]
                );
            }

            return $this->resultPayload(
                MonthlyInvoiceDispatchLog::STATUS_SKIPPED_NO_RECIPIENTS,
                false,
                true,
                $periodMonth,
                [],
                [],
                [],
                0,
                'skipped',
                'No hay correos guardados activos para recibir el envío mensual.'
            );
        }

        $previouslyDelivered = (! $resend && $existingLog)
            ? array_values(array_unique(array_map(
                static fn (string $e): string => mb_strtolower(trim($e), 'UTF-8'),
                (array) ($existingLog->delivered_recipients_json ?? [])
            )))
            : [];

        $pendingRecipients = array_values(array_diff($allRecipients, $previouslyDelivered));
        if ($pendingRecipients === []) {
            if (! $dryRun && $existingLog) {
                $existingLog->forceFill([
                    'status' => MonthlyInvoiceDispatchLog::STATUS_SENT,
                    'failed_recipients_json' => [],
                    'sent_at' => $existingLog->sent_at ?? now(),
                ])->save();
            }

            return $this->resultPayload(
                'skipped_already_sent',
                false,
                true,
                $periodMonth,
                $allRecipients,
                $previouslyDelivered,
                [],
                (int) ($existingLog?->total_invoices ?? 0),
                $existingLog?->delivery_mode,
                'Todos los destinatarios activos ya recibieron el cierre de este mes.'
            );
        }

        $from = $anchor->copy()->startOfMonth()->startOfDay();
        $to = $anchor->copy()->endOfMonth()->endOfDay();
        $filters = $this->invoiceExports->normalizeFilters([
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
        ], $company);

        $invoiceCount = $this->invoiceExports->buildQuery($company, $filters, true)->count();
        $package = $this->resolveCompanyPackage($company);

        if ($invoiceCount === 0) {
            if (! $dryRun) {
                MonthlyInvoiceDispatchLog::updateOrCreate(
                    ['company_id' => $company->id, 'period_month' => $periodMonth],
                    [
                        'status' => MonthlyInvoiceDispatchLog::STATUS_SKIPPED_EMPTY,
                        'package' => $package,
                        'delivery_mode' => 'skipped',
                        'total_invoices' => 0,
                        'valid_invoices' => 0,
                        'voided_invoices' => 0,
                        'total_amount' => 0,
                        'recipients_json' => $allRecipients,
                        'delivered_recipients_json' => [],
                        'failed_recipients_json' => [],
                        'error_message' => null,
                        'started_at' => $clock,
                    ]
                );
            }

            return $this->resultPayload(
                MonthlyInvoiceDispatchLog::STATUS_SKIPPED_EMPTY,
                false,
                true,
                $periodMonth,
                $allRecipients,
                [],
                [],
                0,
                'skipped',
                "Sin facturas emitidas en {$monthLabel}; envío omitido."
            );
        }

        if ($dryRun) {
            return $this->resultPayload(
                'dry_run',
                false,
                false,
                $periodMonth,
                $pendingRecipients,
                [],
                [],
                $invoiceCount,
                null,
                "[SIMULACIÓN] Se enviarían {$invoiceCount} factura(s) de {$monthLabel} ({$package}) a: ".implode(', ', $pendingRecipients)
            );
        }

        $log = MonthlyInvoiceDispatchLog::updateOrCreate(
            ['company_id' => $company->id, 'period_month' => $periodMonth],
            [
                'status' => MonthlyInvoiceDispatchLog::STATUS_PROCESSING,
                'package' => $package,
                'recipients_json' => $allRecipients,
                'delivered_recipients_json' => $previouslyDelivered,
                'attempts' => ($existingLog ? (int) $existingLog->attempts : 0) + 1,
                'started_at' => $existingLog?->started_at ?? now(),
                'error_message' => null,
            ]
        );

        try {
            @set_time_limit(600);
            @ini_set('memory_limit', '512M');

            // Pre-renderizar PDFs faltantes en caché en lotes controlados si el paquete incluye ZIP
            if (in_array($package, ['zip_excel', 'all'], true)) {
                $afterId = 0;
                $safetyIterations = 0;
                do {
                    $chunk = $this->invoiceExports->preparePdfChunk($company, $filters, $afterId, 30, 12.0);
                    $afterId = (int) $chunk['last_id'];
                    $safetyIterations++;
                    if (class_exists(\Dompdf\Image\Cache::class)) {
                        \Dompdf\Image\Cache::clear();
                    }
                } while (! $chunk['done'] && $safetyIterations < 500);
            }

            // Re-verificar ventana antes de disparar SMTP si no es --force
            if (! $force && ! $this->isWithinDispatchWindow(now(self::TIMEZONE), $windowStart, $windowEnd)) {
                $log->forceFill([
                    'status' => $previouslyDelivered !== []
                        ? MonthlyInvoiceDispatchLog::STATUS_PARTIAL
                        : MonthlyInvoiceDispatchLog::STATUS_FAILED,
                    'failed_recipients_json' => $pendingRecipients,
                    'error_message' => "Ventana horaria {$windowStart}–{$windowEnd} finalizada antes de completar SMTP.",
                ])->save();

                return $this->resultPayload(
                    'stopped_window_ended',
                    false,
                    true,
                    $periodMonth,
                    $allRecipients,
                    $previouslyDelivered,
                    $pendingRecipients,
                    $invoiceCount,
                    null,
                    "Proceso detenido limpiamente al concluir la ventana {$windowStart}–{$windowEnd} AM."
                );
            }

            $note = filled($company->monthly_auto_send_note)
                ? trim((string) $company->monthly_auto_send_note)
                : "Envío automático mensual correspondiente al cierre de {$monthLabel}.";

            // Enviar en lotes de hasta 5 destinatarios (reutilizando los mismos archivos compilados)
            $batches = array_chunk($pendingRecipients, 5);
            $prebuilt = null;
            $newlyDelivered = [];
            $failedNow = [];
            $errorParts = [];
            $lastResult = null;
            $pauseSec = app()->runningUnitTests() ? 0 : 2;

            foreach ($batches as $batch) {
                $res = $this->invoiceExports->sendByEmail(
                    company: $company,
                    filters: $filters,
                    package: $package,
                    rawRecipients: implode(',', $batch),
                    includeSummaryCover: true,
                    senderNote: $note,
                    requestedByName: 'Envío Automático Mensual (01:00–05:00 AM)',
                    prebuiltFiles: $prebuilt,
                    signedLinkDays: self::MONTHLY_SIGNED_LINK_DAYS,
                    pauseSecondsBetweenRecipients: $pauseSec
                );

                $lastResult = $res;

                if ($prebuilt === null && ! empty($res['files'])) {
                    $prebuilt = ['excel' => null, 'zip' => null, 'pdf' => null];
                    foreach ($res['files'] as $f) {
                        if (isset($f['format'], $f['file_name']) && array_key_exists($f['format'], $prebuilt)) {
                            $prebuilt[$f['format']] = $f['file_name'];
                        }
                    }
                }

                foreach ((array) ($res['delivered_recipients'] ?? []) as $d) {
                    $newlyDelivered[] = mb_strtolower(trim((string) $d), 'UTF-8');
                }
                foreach ((array) ($res['failed_recipients'] ?? []) as $fEmail) {
                    $failedNow[] = mb_strtolower(trim((string) $fEmail), 'UTF-8');
                }
                if (! ($res['ok'] ?? false) && ! empty($res['message'])) {
                    $errorParts[] = (string) $res['message'];
                }
            }

            $allDelivered = array_values(array_unique(array_merge($previouslyDelivered, $newlyDelivered)));
            $failedUnique = array_values(array_unique(array_diff($failedNow, $allDelivered)));

            if ($newlyDelivered !== []) {
                CompanyMonthlyInvoiceRecipient::query()
                    ->where('company_id', $company->id)
                    ->whereIn('email', $newlyDelivered)
                    ->update(['last_sent_at' => now()]);
            }

            $finalStatus = match (true) {
                $failedUnique === [] => MonthlyInvoiceDispatchLog::STATUS_SENT,
                $allDelivered !== [] => MonthlyInvoiceDispatchLog::STATUS_PARTIAL,
                default => MonthlyInvoiceDispatchLog::STATUS_FAILED,
            };

            $log->forceFill([
                'status' => $finalStatus,
                'package' => $package,
                'delivery_mode' => $lastResult['delivery_mode'] ?? null,
                'total_invoices' => (int) ($lastResult['total_invoices'] ?? $invoiceCount),
                'valid_invoices' => (int) ($lastResult['valid_invoices'] ?? 0),
                'voided_invoices' => (int) ($lastResult['voided_invoices'] ?? 0),
                'total_amount' => (float) ($lastResult['total_amount'] ?? 0),
                'recipients_json' => $allRecipients,
                'delivered_recipients_json' => $allDelivered,
                'failed_recipients_json' => $failedUnique,
                'files_json' => $lastResult['files'] ?? [],
                'error_message' => $errorParts !== [] ? implode(' | ', $errorParts) : null,
                'sent_at' => $finalStatus === MonthlyInvoiceDispatchLog::STATUS_SENT ? now() : $log->sent_at,
            ])->save();

            $msg = $finalStatus === MonthlyInvoiceDispatchLog::STATUS_SENT
                ? sprintf(
                    'Enviado cierre %s (%d facturas · %s) a: %s.',
                    $monthLabel,
                    (int) ($lastResult['total_invoices'] ?? $invoiceCount),
                    (string) ($lastResult['delivery_mode'] ?? 'attachment'),
                    implode(', ', $allDelivered)
                )
                : sprintf(
                    'Estado %s para %s. Entregados: [%s] · Fallidos: [%s]. %s',
                    $finalStatus,
                    $monthLabel,
                    implode(', ', $allDelivered),
                    implode(', ', $failedUnique),
                    implode(' | ', $errorParts)
                );

            return $this->resultPayload(
                $finalStatus,
                $finalStatus === MonthlyInvoiceDispatchLog::STATUS_SENT,
                false,
                $periodMonth,
                $allRecipients,
                $allDelivered,
                $failedUnique,
                (int) ($lastResult['total_invoices'] ?? $invoiceCount),
                $lastResult['delivery_mode'] ?? null,
                $msg
            );
        } catch (\Throwable $e) {
            Log::error('Error en envío automático mensual de facturas.', [
                'company_id' => $company->id,
                'period_month' => $periodMonth,
                'error' => $e->getMessage(),
            ]);

            $log->forceFill([
                'status' => $previouslyDelivered !== []
                    ? MonthlyInvoiceDispatchLog::STATUS_PARTIAL
                    : MonthlyInvoiceDispatchLog::STATUS_FAILED,
                'failed_recipients_json' => $pendingRecipients,
                'error_message' => $e->getMessage(),
            ])->save();

            return $this->resultPayload(
                MonthlyInvoiceDispatchLog::STATUS_FAILED,
                false,
                false,
                $periodMonth,
                $allRecipients,
                $previouslyDelivered,
                $pendingRecipients,
                $invoiceCount,
                null,
                'Error procesando envío mensual: '.$e->getMessage()
            );
        }
    }

    private function resolveCompanyPackage(Company $company): string
    {
        $pkg = (string) ($company->monthly_auto_send_package ?: 'zip_excel');

        return array_key_exists($pkg, InvoiceExportService::EMAIL_PACKAGES) ? $pkg : 'zip_excel';
    }

    private function sanitizeWindowTime(?string $value, string $fallback): string
    {
        $clean = trim((string) ($value ?? ''));

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $clean) ? $clean : $fallback;
    }

    private function parseHourMinutes(string $hhmm, int $fallbackMinutes): int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m)) {
            return $fallbackMinutes;
        }

        return ((int) $m[1] * 60) + (int) $m[2];
    }

    /**
     * @param  array<int, string>  $recipients
     * @param  array<int, string>  $delivered
     * @param  array<int, string>  $failed
     * @return array{
     *   status: string,
     *   sent: bool,
     *   skipped: bool,
     *   period_month: string,
     *   recipients: array<int, string>,
     *   delivered_recipients: array<int, string>,
     *   failed_recipients: array<int, string>,
     *   total_invoices: int,
     *   delivery_mode: ?string,
     *   message: string
     * }
     */
    private function resultPayload(
        string $status,
        bool $sent,
        bool $skipped,
        string $periodMonth,
        array $recipients,
        array $delivered,
        array $failed,
        int $totalInvoices,
        ?string $deliveryMode,
        string $message
    ): array {
        return [
            'status' => $status,
            'sent' => $sent,
            'skipped' => $skipped,
            'period_month' => $periodMonth,
            'recipients' => $recipients,
            'delivered_recipients' => $delivered,
            'failed_recipients' => $failed,
            'total_invoices' => $totalInvoices,
            'delivery_mode' => $deliveryMode,
            'message' => $message,
        ];
    }
}
