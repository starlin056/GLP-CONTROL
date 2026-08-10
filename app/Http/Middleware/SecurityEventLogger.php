<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class SecurityEventLogger
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (in_array($response->getStatusCode(), [403, 419, 429], true)) {
            Log::channel(config('security.audit.log_channel'))->warning('security_http_event', [
                'request_id' => $request->attributes->get('request_id'),
                'status' => $response->getStatusCode(),
                'user_id' => $request->user()?->id,
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
        }

        return $response;
    }
}
