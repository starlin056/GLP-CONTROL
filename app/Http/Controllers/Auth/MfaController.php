<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Security\MfaDeviceService;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class MfaController extends Controller
{
    public function __construct(
        private readonly MfaDeviceService $deviceService,
    ) {}

    public function setup(Request $request, Google2FA $google2fa)
    {
        $user = $request->user();
        abort_unless($user->requiresMfa(), 404);

        if ($user->hasConfirmedMfa()) {
            return redirect()->route('auth.mfa.challenge');
        }

        if (! $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => $google2fa->generateSecretKey()])->save();
        }

        $uri = $google2fa->getQRCodeUrl(config('app.name'), $user->email, $user->two_factor_secret);
        $qr = new QrCode(
            data: $uri,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 280,
            margin: 12,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        );

        return view('auth.mfa', [
            'mode' => 'setup',
            'secret' => $user->two_factor_secret,
            'qrDataUri' => (new PngWriter())->write($qr)->getDataUri(),
        ]);
    }

    public function confirm(Request $request, Google2FA $google2fa, AuditService $audit)
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
            'remember_device' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        abort_unless($user->requiresMfa() && $user->two_factor_secret && ! $user->hasConfirmedMfa(), 404);

        if (! $google2fa->verifyKey($user->two_factor_secret, $data['code'], 1)) {
            throw ValidationException::withMessages(['code' => 'El código de verificación no es válido.']);
        }

        $plainCodes = collect(range(1, 8))->map(fn (): string =>
            Str::upper(Str::random(5).'-'.Str::random(5))
        )->all();
        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn (string $code): string => $this->recoveryHash($code), $plainCodes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_timestep' => intdiv(now()->timestamp, 30),
        ])->save();

        $this->markVerified($request);
        $audit->record($request, 'mfa_enabled', 'auth');

        $deviceCookie = null;
        if ($request->boolean('remember_device', true)) {
            $deviceCookie = $this->deviceService->createTrustedDevice($request, $user);
        }

        $response = response()->view('auth.mfa', ['mode' => 'recovery', 'recoveryCodes' => $plainCodes]);
        if ($deviceCookie) {
            $response->withCookie($deviceCookie);
        }

        return $response;
    }

    public function challenge(Request $request)
    {
        $user = $request->user();
        abort_unless($user->requiresMfa(), 404);

        if (! $user->hasConfirmedMfa()) {
            return redirect()->route('auth.mfa.setup');
        }

        if ($this->deviceService->isDeviceTrusted($request, $user)) {
            $this->markVerified($request);

            return redirect()->intended($user->is_master ? route('master.dashboard') : route('dashboard'));
        }

        return view('auth.mfa', ['mode' => 'challenge']);
    }

    public function verify(Request $request, Google2FA $google2fa, AuditService $audit)
    {
        $data = $request->validate([
            'code' => ['nullable', 'digits:6', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'max:32', 'required_without:code'],
            'remember_device' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        abort_unless($user->requiresMfa() && $user->hasConfirmedMfa(), 404);

        $currentTimestep = intdiv(now()->timestamp, 30);
        $validTotp = filled($data['code'] ?? null)
            && $google2fa->verifyKey($user->two_factor_secret, $data['code'], 1)
            && User::whereKey($user->id)
                ->where(fn ($query) => $query->whereNull('two_factor_last_timestep')->orWhere('two_factor_last_timestep', '!=', $currentTimestep))
                ->update(['two_factor_last_timestep' => $currentTimestep]) === 1;

        if ($validTotp) {
            $this->markVerified($request);
            $audit->record($request, 'mfa_verified', 'auth');

            $deviceCookie = null;
            if ($request->boolean('remember_device')) {
                $deviceCookie = $this->deviceService->createTrustedDevice($request, $user);
                $audit->record($request, 'mfa_device_remembered', 'auth', null, [
                    'device_name' => Str::limit($request->userAgent() ?? '', 100),
                ]);
            }

            $redirect = redirect()->intended($user->is_master ? route('master.dashboard') : route('dashboard'));
            if ($deviceCookie) {
                $redirect->withCookie($deviceCookie);
            }

            if ($request->expectsJson()) {
                $jsonResponse = response()->json(['redirect' => $redirect->getTargetUrl()]);
                if ($deviceCookie) {
                    $jsonResponse->withCookie($deviceCookie);
                }

                return $jsonResponse;
            }

            return $redirect;
        }

        if (filled($data['recovery_code'] ?? null)) {
            $hash = $this->recoveryHash($data['recovery_code']);
            $codes = $user->two_factor_recovery_codes ?? [];
            $index = array_search($hash, $codes, true);

            if ($index !== false) {
                unset($codes[$index]);
                $user->forceFill([
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                    'two_factor_last_timestep' => null,
                ])->save();
                $this->deviceService->revokeAllDevices($user);
                $request->session()->forget(['auth.mfa_user_id', 'auth.mfa_verified_at']);
                $audit->record($request, 'mfa_recovery_used', 'auth', null, ['remaining_codes_before_reset' => count($codes)]);

                return redirect()->route('auth.mfa.setup')
                    ->with('warning', 'Código de recuperación aceptado. Configure nuevamente su autenticador.')
                    ->withCookie($this->deviceService->forgetCurrentDeviceCookie());
            }
        }

        $audit->record($request, 'mfa_failed', 'auth');
        throw ValidationException::withMessages(['code' => 'El código de verificación no es válido.']);
    }

    private function markVerified(Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put([
            'auth.mfa_user_id' => $request->user()->id,
            'auth.mfa_verified_at' => now()->timestamp,
        ]);
    }

    private function recoveryHash(string $code): string
    {
        $normalized = Str::upper(preg_replace('/[^A-Z0-9]/i', '', $code) ?? '');

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }
}
