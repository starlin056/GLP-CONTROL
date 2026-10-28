<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->is_master) return redirect()->route('master.dashboard');
        abort_unless($user?->company_id && $user?->station_id, 403);
        $user->loadMissing('station');
        abort_unless($user->station && (int) $user->station->company_id === (int) $user->company_id, 403);
        return $next($request);
    }
}
