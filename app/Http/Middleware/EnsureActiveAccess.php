<?php

namespace App\Http\Middleware;

use App\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccess
{
    public function __construct(private readonly LicenseService $licenses) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $this->licenses->userHasAccess($user)) return $next($request);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login')->withErrors(['email' => 'La cuenta, empresa o licencia no está activa. Contacte al administrador.']);
    }
}
