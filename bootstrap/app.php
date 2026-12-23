<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Console\Scheduling\Schedule;
use App\Http\Middleware\EnsureActiveAccess;
use App\Http\Middleware\EnsureMaster;
use App\Http\Middleware\EnsureMfaVerified;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureTenantUser;
use App\Http\Middleware\EnforceHttps;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SecurityEventLogger;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('maintenance:reminders')->hourly()->withoutOverlapping();
        $schedule->command('inventory:alerts')->hourly()->withoutOverlapping();
        $schedule->command('payments:expire-orders')->hourly()->withoutOverlapping();
        $schedule->command('ecf:sync-pending')->everyTenMinutes()->withoutOverlapping();
        $schedule->command('invoices:send-monthly-exports')
            ->cron('*/15 1-4 1 * *')
            ->timezone('America/Santo_Domingo')
            ->between('01:00', '04:55')
            ->withoutOverlapping(240);
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustHosts(at: function (): array {
            $host = parse_url((string) config('app.url'), PHP_URL_HOST);

            return $host ? ['^'.preg_quote($host, '/').'$'] : [];
        }, subdomains: false);

        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))
        )));
        if ($trustedProxies !== []) {
            $middleware->trustProxies(
                at: $trustedProxies,
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_HOST
                    | Request::HEADER_X_FORWARDED_PORT
                    | Request::HEADER_X_FORWARDED_PROTO
            );
        }

        $middleware->append(EnforceHttps::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(SecurityEventLogger::class);
        $middleware->validateCsrfTokens(except: [
            'webhooks/paypal',
            'webhooks/mseller/ecf',
        ]);
        $middleware->alias([
            'access.active' => EnsureActiveAccess::class,
            'master' => EnsureMaster::class,
            'mfa.verified' => EnsureMfaVerified::class,
            'password.changed' => EnsurePasswordChanged::class,
            'tenant' => EnsureTenantUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $exception): void {
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                && $exception->getStatusCode() < 500) {
                return;
            }

            \Illuminate\Support\Facades\Log::channel(config('security.audit.log_channel'))->error('security_exception', [
                'request_id' => request()?->attributes->get('request_id'),
                'user_id' => request()?->user()?->id,
                'exception' => $exception::class,
                'message_hash' => hash('sha256', $exception->getMessage()),
            ]);
        });
    })->create();
