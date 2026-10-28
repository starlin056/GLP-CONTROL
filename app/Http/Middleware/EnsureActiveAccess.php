<?php

namespace App\Http\Middleware;

use App\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccess
{
    public function __construct(private readonly LicenseService $licenses) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $this->licenses->userHasAccess($user)) return $next($request);

        $licenseNotice = null;
        if ($user && $user->active && $user->company?->active) {
            $health = $this->licenses->getCompanyLicenseHealth($user->company);
            if ($health['is_expired']) {
                $renewalUrl = URL::temporarySignedRoute(
                    'license.renew.expired',
                    now()->addHours(6),
                    ['company' => $user->company_id, 'user' => $user->id]
                );
                $licenseNotice = [
                    'company_id' => $user->company_id,
                    'user_id' => $user->id,
                    'company_name' => $user->company->legal_name ?? $user->company->trade_name ?? 'Empresa',
                    'plan_name' => $health['plan_name'],
                    'ends_at' => $health['ends_at_formatted'],
                    'renewal_url' => $renewalUrl,
                    'message' => 'La cuenta está inactiva por licencia vencida. Para reactivar el servicio y continuar operando, por favor renueve su suscripción.',
                ];
            }
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirect = redirect()->route('login');
        if ($licenseNotice) {
            return $redirect->with('license_expired_notice', $licenseNotice)
                ->withErrors(['email' => 'La cuenta está inactiva por licencia.']);
        }

        return $redirect->withErrors(['email' => 'La cuenta, empresa o licencia no está activa. Contacte al administrador.']);
    }
}
