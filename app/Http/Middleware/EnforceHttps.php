<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction()
            && config('security.force_https')
            && ! $request->isSecure()
            && ! $request->is('up')) {
            return redirect()->secure($request->getRequestUri(), 308);
        }

        return $next($request);
    }
}
