<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\Payments\PaymentConfiguration;

class SecurityPreflight extends Command
{
    protected $signature = 'security:preflight {--production : Exige todos los controles de producción}';

    protected $description = 'Valida que la configuración crítica sea segura antes del despliegue';

    public function handle(): int
    {
        $production = (bool) $this->option('production');
        $failures = [];
        $warnings = [];
        $check = function (bool $condition, string $message) use (&$failures): void {
            if (! $condition) $failures[] = $message;
        };

        $key = (string) config('app.key');
        $auditKey = (string) config('security.audit.hmac_key');
        $dbPassword = (string) config('database.connections.'.config('database.default').'.password');
        $dbUser = strtolower((string) config('database.connections.'.config('database.default').'.username'));

        $check($key !== '' && ! str_contains($key, 'PEGAR_'), 'APP_KEY debe ser una clave real generada por Laravel.');
        $check(config('security.content_security_policy') === true, 'SECURITY_CSP_ENABLED debe estar activo.');
        $check(config('security.mfa.required') === true, 'SECURITY_MFA_REQUIRED debe estar activo.');
        $check(strlen($auditKey) >= 32 && ! str_contains($auditKey, 'GENERAR_'), 'SECURITY_AUDIT_HMAC_KEY debe contener un secreto aleatorio de al menos 32 caracteres.');
        $check(is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')), 'storage y bootstrap/cache deben permitir escritura a PHP.');
        foreach (['openssl', 'pdo_mysql', 'mbstring', 'fileinfo', 'gd'] as $extension) {
            $check(extension_loaded($extension), "La extensión PHP {$extension} debe estar instalada.");
        }

        if ($production) {
            $check(app()->environment('production'), 'APP_ENV debe ser production.');
            $check(config('app.debug') === false, 'APP_DEBUG debe ser false.');
            $check(str_starts_with((string) config('app.url'), 'https://'), 'APP_URL debe usar HTTPS.');
            $check(config('security.force_https') === true, 'SECURITY_FORCE_HTTPS debe estar activo.');
            $check(config('security.hsts') === true, 'SECURITY_HSTS_ENABLED debe estar activo.');
            $check(config('session.secure') === true, 'SESSION_SECURE_COOKIE debe estar activo.');
            $check(config('session.encrypt') === true, 'SESSION_ENCRYPT debe estar activo.');
            $check(config('session.http_only') === true, 'La cookie de sesión debe ser HttpOnly.');
            $check(in_array(config('session.same_site'), ['lax', 'strict'], true), 'SESSION_SAME_SITE debe ser lax o strict.');
            $check(config('security.passwords.check_compromised') === true, 'Debe activarse la comprobación de contraseñas comprometidas.');
            $scannerConfigured = filled(config('security.uploads.clamav_host'));
            $safeImageOnlyFallback = ! $scannerConfigured
                && config('security.uploads.scan_required') === false
                && config('security.uploads.pdf_requires_scanner') === true;
            $check(
                $scannerConfigured || $safeImageOnlyFallback,
                'Configure ClamAV o active el modo seguro de imágenes con PDF condicionado a escáner.',
            );
            if ($scannerConfigured) {
                $check($this->clamavResponds(), 'El servicio ClamAV configurado no respondió PONG.');
            } elseif ($safeImageOnlyFallback) {
                $warnings[] = 'ClamAV no está disponible: solo se permiten imágenes JPG/PNG normalizadas y los PDF quedan bloqueados.';
            }
            $check(! hash_equals($key, $auditKey), 'SECURITY_AUDIT_HMAC_KEY debe ser diferente de APP_KEY.');
            $check(config('app.timezone') === 'America/Santo_Domingo', 'APP_TIMEZONE debe ser America/Santo_Domingo.');
            $check($dbUser !== '' && $dbUser !== 'root', 'La base de datos debe usar un usuario dedicado, no root.');
            $check($dbPassword !== '' && ! str_contains($dbPassword, 'PEGAR_'), 'DB_PASSWORD debe estar configurada.');
            $check(config('mail.default') === 'smtp', 'MAIL_MAILER debe ser smtp en producción.');
        }

        try {
            DB::connection()->getPdo();
            if (Schema::hasTable('users')) {
                $demoCount = DB::table('users')
                    ->whereIn(DB::raw('LOWER(email)'), ['admin@empresa.com', 'master@glpcontrol.do'])
                    ->count();
                $check($demoCount === 0, 'Existen credenciales demo conocidas en la base de datos.');
            }
            $bank = app(PaymentConfiguration::class)->bankTransfer();
            if ($bank['enabled'] ?? false) {
                $check(filled($bank['bank_name'] ?? null) && filled($bank['account_holder'] ?? null)
                    && filled($bank['account_number'] ?? null),
                    'La transferencia bancaria está activa pero sus datos no están completos.');
            }
        } catch (\Throwable $exception) {
            $failures[] = 'No fue posible conectar con la base de datos: '.$exception->getMessage();
        }

        if (! config('security.audit.external_logging_required')) {
            $warnings[] = 'El registro externo/inmutable no está marcado como obligatorio; configure exportación remota cuando el plan de hosting lo permita.';
        }

        foreach ($warnings as $warning) $this->warn('ADVERTENCIA: '.$warning);
        foreach ($failures as $failure) $this->error('FALLO: '.$failure);

        if ($failures !== []) {
            $this->error('Resultado: NO APTO PARA PRODUCCIÓN.');

            return self::FAILURE;
        }

        $this->info('Resultado: controles de seguridad verificados.');

        return self::SUCCESS;
    }

    private function clamavResponds(): bool
    {
        $timeout = min(5, max(2, (int) config('security.uploads.scanner_timeout_seconds', 10)));
        $socket = @fsockopen(
            (string) config('security.uploads.clamav_host'),
            (int) config('security.uploads.clamav_port', 3310),
            $errorCode,
            $error,
            $timeout,
        );
        if (! is_resource($socket)) return false;

        stream_set_timeout($socket, $timeout);
        fwrite($socket, "zPING\0");
        $response = stream_get_contents($socket);
        fclose($socket);

        return is_string($response) && str_contains($response, 'PONG');
    }
}
