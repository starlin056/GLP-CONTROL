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
        Gate::before(fn (User $user) => $user->is_master ? true : null);
        foreach (config('access.permissions', []) as $module => $actions) {
            foreach (array_keys($actions) as $action) {
                $ability = "$module.$action";
                Gate::define($ability, fn (User $user) => $user->hasPermission($ability));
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
            Limit::perMinute(10)->by('rnc-minute|'.($request->user()?->company_id ?? 'guest').'|'.$request->ip()),
            Limit::perDay(60)->by('rnc-day|'.($request->user()?->company_id ?? 'guest')),
        ]);
        View::composer('layouts.app', function ($view) {
            $view->with('currentStation', auth()->user()?->station);
        });
    }
}
