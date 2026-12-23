<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Garantizar que Vite localice manifest.json sin importar cómo se haya desplegado:
        if (! file_exists(public_path('build/manifest.json'))) {
            if (file_exists(public_path('manifest.json'))) {
                \Illuminate\Support\Facades\Vite::useBuildDirectory('');
            } elseif (file_exists(public_path('public/build/manifest.json'))) {
                \Illuminate\Support\Facades\Vite::useBuildDirectory('public/build');
            } elseif (file_exists(base_path('public/build/manifest.json'))) {
                \Illuminate\Support\Facades\Vite::useBuildDirectory('public/build');
            } elseif (file_exists(base_path('build/manifest.json'))) {
                \Illuminate\Support\Facades\Vite::useBuildDirectory('../build');
            }
        } elseif (file_exists(public_path('manifest.json'))) {
            // Si hay un manifest.json suelto en public_path más reciente que build/manifest.json
            if (filemtime(public_path('manifest.json')) > filemtime(public_path('build/manifest.json'))) {
                \Illuminate\Support\Facades\Vite::useBuildDirectory('');
            }
        }

        Gate::before(fn (User $user) => $user->is_master ? true : null);
        foreach (config('access.permissions', []) as $module => $actions) {
            foreach (array_keys($actions) as $action) {
                $ability = "$module.$action";
                Gate::define($ability, function (User $user) use ($ability) {
                    return $user->hasPermission($ability)
                        && app(\App\Services\EffectiveAccessService::class)->allowsPermission($user, $ability);
                });
            }
        }
        RateLimiter::for('login', function (Request $request) {
            $email = hash('sha256', strtolower(trim((string) $request->input('email'))));

            return [
                Limit::perMinute(5)->by('login-account|'.$email),
                Limit::perMinute(20)->by('login-ip|'.$request->ip()),
            ];
        });
        RateLimiter::for('mfa', fn (Request $request) => [
            Limit::perMinute(5)->by('mfa-user|'.($request->user()?->id ?? 'guest')),
            Limit::perMinute(15)->by('mfa-ip|'.$request->ip()),
        ]);
        RateLimiter::for('critical', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?? $request->ip()));
        RateLimiter::for('backup-batch', fn (Request $request) => Limit::perMinute(300)->by('backup-batch|'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('admin-authorization', fn (Request $request) => Limit::perMinute(5)->by('admin-authorization|'.($request->user()?->id ?? 'guest').'|'.$request->ip()));
        RateLimiter::for('public-verification', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('checkout', function (Request $request) {
            $email = hash('sha256', strtolower(trim((string) $request->input('customer_email', 'unknown'))));

            return [
                Limit::perHour(10)->by('checkout-account|'.$email),
                Limit::perHour(30)->by('checkout-ip|'.$request->ip()),
                Limit::perMinute(5)->by('checkout-burst|'.$request->ip()),
            ];
        });
        RateLimiter::for('payment-webhook', fn (Request $request) => Limit::perMinute(120)->by('payment-webhook|'.$request->ip()));
        RateLimiter::for('rnc-lookup', fn (Request $request) => [
            Limit::perMinute(10)->by('rnc-minute|'.($request->user()?->company_id ?? $request->ip())),
            Limit::perDay(60)->by('rnc-day|'.($request->user()?->company_id ?? $request->ip())),
        ]);
        RateLimiter::for('global-search', fn (Request $request) => Limit::perMinute(40)->by('global-search|'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('demo-request', fn (Request $request) => [
            Limit::perHour(5)->by('demo-request|'.$request->ip()),
            Limit::perMinute(2)->by('demo-request-burst|'.$request->ip()),
        ]);
        View::composer(['layouts.app', 'components.navbar'], function ($view) {
            $user = auth()->user();
            $view->with('currentStation', $user?->station);

            if ($user && ! $user->is_master && $user->company_id) {
                $cacheKey = '_license_health_company_'.(int) $user->company_id;
                $request = app()->bound('request') ? request() : null;
                if ($request && $request->attributes->has($cacheKey)) {
                    $licenseHealth = $request->attributes->get($cacheKey);
                } else {
                    $licenseHealth = app(\App\Services\LicenseService::class)->getCompanyLicenseHealth($user->company_id);
                    $request?->attributes->set($cacheKey, $licenseHealth);
                }
                $view->with('licenseHealth', $licenseHealth);
            } else {
                $view->with('licenseHealth', null);
            }
        });
    }
}
