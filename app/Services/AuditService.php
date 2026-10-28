<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use DateTimeInterface;

class AuditService
{
    public function record(Request $request, string $action, string $module, $auditable = null, array $metadata = []): AuditLog
    {
        $user = $request->user();
        $payload = [
            'company_id' => $user?->company_id,
            'station_id' => $user?->station_id,
            'user_id' => $user?->id,
            'action' => $action,
            'module' => $module,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ];

        $record = DB::transaction(function () use ($payload): AuditLog {
            $previous = AuditLog::query()
                ->when($payload['company_id'], fn ($query, $companyId) => $query->where('company_id', $companyId), fn ($query) => $query->whereNull('company_id'))
                ->lockForUpdate()
                ->latest('id')
                ->first();
            $payload['previous_hash'] = $previous?->integrity_hash;
            $payload['integrity_hash'] = $this->calculateIntegrityHash($payload);
            $targetCompanyId = $metadata['target_company_id'] ?? null;
            if ($targetCompanyId) {
                $payload['target_company_id'] = (int) $targetCompanyId;
            }

            return AuditLog::create($payload);
        }, 3);

        Log::channel(config('security.audit.log_channel'))->info('security_audit', [
            'request_id' => $request->attributes->get('request_id'),
            'audit_id' => $record->id,
            'user_id' => $record->user_id,
            'company_id' => $record->company_id,
            'action' => $action,
            'module' => $module,
            'ip' => $record->ip_address,
            'integrity_hash' => $record->integrity_hash,
        ]);

        return $record;
    }

    public function calculateIntegrityHash(array $payload): string
    {
        unset($payload['id'], $payload['integrity_hash']);

        return hash_hmac(
            'sha256',
            json_encode($this->canonicalize($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            (string) config('security.audit.hmac_key'),
        );
    }

    private function canonicalize(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
