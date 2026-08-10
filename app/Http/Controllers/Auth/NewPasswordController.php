<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserProvisioningService;
use App\Support\PasswordPolicy;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class NewPasswordController extends Controller
{
    public function create(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->string('email')]);
    }

    public function store(Request $request, UserProvisioningService $provisioning)
    {
        $request->validate([
            'token' => ['required'], 'email' => ['required', 'email'],
            'password' => PasswordPolicy::rules(),
        ], [
            'password.not_regex' => 'La contraseña no puede contener espacios.',
            'password.max' => 'La contraseña no puede superar los 128 caracteres.',
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($provisioning): void {
                $user->forceFill([
                    'password' => Hash::make($password), 'must_change_password' => false,
                    'password_changed_at' => now(), 'temporary_password_expires_at' => null,
                    'remember_token' => Str::random(60),
                ])->save();
                $provisioning->invalidateSessions($user);
                event(new PasswordReset($user));
            });

        return $status === Password::PasswordReset
            ? redirect()->route('login')->with('status', 'Contraseña restablecida. Ya puede iniciar sesión.')
            : back()->withErrors(['email' => 'El enlace no es válido o ha vencido.']);
    }
}
