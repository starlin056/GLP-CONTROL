<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_master) return redirect()->route('master.dashboard');
        abort_unless($request->user()?->company_id && $request->user()?->station_id, 403);
        return $next($request);
    }
}
