<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Services\UserProvisioningService;
use App\Support\PasswordPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ForcedPasswordController extends Controller
{
    public function edit(Request $request)
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route($request->user()->is_master ? 'master.dashboard' : 'dashboard');
        }
        return view('auth.force-password');
    }

    public function update(Request $request, UserProvisioningService $provisioning, AuditService $audit)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => PasswordPolicy::rules(),
        ], [
            'password.not_regex' => 'La contraseña no puede contener espacios.',
            'password.max' => 'La contraseña no puede superar los 128 caracteres.',
        ]);
        $user = $request->user();
        $user->update([
            'password' => Hash::make($data['password']), 'must_change_password' => false,
            'password_changed_at' => now(), 'temporary_password_expires_at' => null,
            'remember_token' => Str::random(60),
        ]);
        $provisioning->invalidateSessions($user, $request->session()->getId());
        $audit->record($request, 'forced_password_changed', 'auth');
        return redirect()->route($user->is_master ? 'master.dashboard' : 'dashboard')->with('status', 'Contraseña actualizada correctamente.');
    }
}
