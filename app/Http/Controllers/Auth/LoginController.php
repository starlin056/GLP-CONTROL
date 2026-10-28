<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Services\LicenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login', ['accessType' => 'tenant']);
    }

    public function createMaster()
    {
        return view('auth.login', ['accessType' => 'master']);
    }

    public function store(Request $request, AuditService $audit, LicenseService $licenses)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'access_type' => ['required', 'in:tenant,master'],
        ]);

        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password']], $request->boolean('remember'))) {
            $audit->record($request, 'login_failed', 'auth', null, [
                'email_hash' => hash('sha256', strtolower(trim($data['email']))),
            ]);

            return back()->withErrors(['email' => 'Las credenciales no son válidas.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $wrongAccessType = ($data['access_type'] === 'master' && ! $request->user()->is_master)
            || ($data['access_type'] === 'tenant' && $request->user()->is_master);

        if ($wrongAccessType) {
            $audit->record($request, 'login_wrong_portal', 'auth');
            $this->terminateSession($request);

            return back()->withErrors([
                'email' => $data['access_type'] === 'master'
                    ? 'Esta cuenta no pertenece al usuario Master.'
                    : 'La cuenta Master debe ingresar desde la opción Acceso Master.',
            ])->onlyInput('email');
        }

        if (! $licenses->userHasAccess($request->user())) {
            $user = $request->user();
            $audit->record($request, 'login_access_inactive', 'auth');

            $isLicenseExpired = false;
            $licenseNotice = null;
            if ($user && $user->active && $user->company?->active) {
                $health = $licenses->getCompanyLicenseHealth($user->company);
                if ($health['is_expired']) {
                    $isLicenseExpired = true;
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

            $this->terminateSession($request);

            if ($isLicenseExpired) {
                return back()->withInput(['email' => $data['email']])
                    ->with('license_expired_notice', $licenseNotice)
                    ->withErrors(['email' => 'La cuenta está inactiva por licencia.']);
            }

            return back()->withErrors([
                'email' => 'La cuenta, empresa o licencia no está activa. Contacte al administrador.',
            ])->onlyInput('email');
        }

        if ($request->user()->must_change_password
            && $request->user()->temporary_password_expires_at?->isPast()) {
            $audit->record($request, 'temporary_password_expired', 'auth');
            $this->terminateSession($request);

            return back()->withErrors([
                'email' => 'La contraseña temporal venció. Solicite una nueva al administrador.',
            ])->onlyInput('email');
        }

        $request->user()->update(['last_login_at' => now()]);
        $audit->record($request, 'login', 'auth');
        $request->session()->put('announce_system_updates', true);

        if ($request->user()->must_change_password) {
            return redirect()->route('password.force.edit');
        }

        return $request->user()->is_master
            ? redirect()->route('master.dashboard')
            : redirect()->intended('/dashboard');
    }

    public function destroy(Request $request, AuditService $audit)
    {
        $audit->record($request, 'logout', 'auth');
        $this->terminateSession($request);

        return redirect()->route('login');
    }

    private function terminateSession(Request $request): void
    {
        $request->session()->forget(['auth.mfa_user_id', 'auth.mfa_verified_at']);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
