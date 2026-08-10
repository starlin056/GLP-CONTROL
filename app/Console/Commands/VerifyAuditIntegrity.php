<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\AuditService;
use Illuminate\Console\Command;

class VerifyAuditIntegrity extends Command
{
    protected $signature = 'security:audit-verify';

    protected $description = 'Verifica la cadena HMAC de los eventos de auditoría';

    public function handle(AuditService $audit): int
    {
        $previousByCompany = [];
        $verified = 0;

        foreach (AuditLog::query()->orderByRaw('COALESCE(company_id, 0)')->orderBy('id')->cursor() as $record) {
            $chain = $record->company_id === null ? 'global' : 'company:'.$record->company_id;
            $expectedPrevious = $previousByCompany[$chain] ?? null;
            $payload = $record->only([
                'company_id', 'station_id', 'user_id', 'action', 'module', 'auditable_type',
                'auditable_id', 'metadata', 'ip_address', 'user_agent', 'previous_hash', 'created_at',
            ]);

            if (! hash_equals((string) ($expectedPrevious ?? ''), (string) ($record->previous_hash ?? ''))
                || ! hash_equals((string) $record->integrity_hash, $audit->calculateIntegrityHash($payload))) {
                $this->error("Cadena de auditoría inválida en el evento {$record->id} ({$chain}).");

                return self::FAILURE;
            }

            $previousByCompany[$chain] = $record->integrity_hash;
            $verified++;
        }

        $this->info("Cadena de auditoría válida: {$verified} evento(s).");

        return self::SUCCESS;
    }
}
