<?php

namespace App\Services\Security;

use App\Models\User;
use App\Models\UserTrustedDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class MfaDeviceService
{
    public const COOKIE_NAME = 'glp_mfa_device';

    /**
     * Determina si el dispositivo actual es de confianza y no ha expirado para el usuario.
     */
    public function isDeviceTrusted(Request $request, User $user): bool
    {
        if (! config('security.mfa.device_remember_enabled', true)) {
            return false;
        }

        $token = $request->cookie(self::COOKIE_NAME);
        if (blank($token)) {
            return false;
        }

        $hash = hash('sha256', (string) $token);

        $device = UserTrustedDevice::where('user_id', $user->id)
            ->where('device_token_hash', $hash)
            ->where('expires_at', '>', now())
            ->first();

        if (! $device) {
            return false;
        }

        // Registrar último uso sin actualizar updated_at innecesariamente en cada petición
        if (! $device->last_used_at || $device->last_used_at->diffInMinutes(now()) >= 15) {
            $device->updateQuietly([
                'last_used_at' => now(),
                'ip_address' => $request->ip(),
            ]);
        }

        return true;
    }

    /**
     * Registra un nuevo dispositivo de confianza y genera la cookie segura para el navegador.
     */
    public function createTrustedDevice(Request $request, User $user): Cookie
    {
        $days = max(1, (int) config('security.mfa.device_remember_days', 30));
        $plainToken = Str::random(64);
        $tokenHash = hash('sha256', $plainToken);

        // Limpiar tokens vencidos anteriores de este usuario
        UserTrustedDevice::where('user_id', $user->id)
            ->where('expires_at', '<=', now())
            ->delete();

        UserTrustedDevice::create([
            'user_id' => $user->id,
            'device_token_hash' => $tokenHash,
            'device_name' => Str::limit($request->userAgent() ?? 'Navegador Web', 250),
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays($days),
        ]);

        return cookie(
            name: self::COOKIE_NAME,
            value: $plainToken,
            minutes: $days * 24 * 60,
            path: '/',
            domain: null,
            secure: config('session.secure', null),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    /**
     * Revoca todos los dispositivos de confianza para un usuario (ej. cambio de contraseña o reseteo 2FA).
     */
    public function revokeAllDevices(User $user): void
    {
        UserTrustedDevice::where('user_id', $user->id)->delete();
    }

    /**
     * Genera una cookie de olvido para el dispositivo actual.
     */
    public function forgetCurrentDeviceCookie(): Cookie
    {
        return cookie()->forget(self::COOKIE_NAME);
    }
}
