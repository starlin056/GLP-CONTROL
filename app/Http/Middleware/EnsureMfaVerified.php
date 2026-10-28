<?php

namespace App\Http\Middleware;

use App\Services\Security\MfaDeviceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMfaVerified
{
    public function __construct(
        private readonly MfaDeviceService $deviceService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->requiresMfa()) {
            return $next($request);
        }

        if (! $user->hasConfirmedMfa()) {
            return redirect()->route('auth.mfa.setup')
                ->with('warning', 'Debe configurar la verificación en dos pasos para continuar.');
        }

        $verifiedUser = (int) $request->session()->get('auth.mfa_user_id');
        $verifiedAt = (int) $request->session()->get('auth.mfa_verified_at', 0);
        $lifetime = max(5, (int) config('security.mfa.session_lifetime_minutes', 30)) * 60;

        if ($verifiedUser !== (int) $user->id || $verifiedAt < now()->timestamp - $lifetime) {
            // Verificar si el dispositivo actual es de confianza
            if ($this->deviceService->isDeviceTrusted($request, $user)) {
                $request->session()->put([
                    'auth.mfa_user_id' => $user->id,
                    'auth.mfa_verified_at' => now()->timestamp,
                ]);

                return $next($request);
            }

            $request->session()->forget(['auth.mfa_user_id', 'auth.mfa_verified_at']);
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('auth.mfa.challenge');
        }

        return $next($request);
    }
}
