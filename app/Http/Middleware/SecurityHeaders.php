<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\View;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();
        $cspNonce = base64_encode(random_bytes(18));
        $request->attributes->set('request_id', $requestId);
        $request->attributes->set('csp_nonce', $cspNonce);
        View::share('cspNonce', $cspNonce);
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self)');
        $response->headers->remove('X-Powered-By');
        $response->headers->set('X-Request-ID', $requestId);

        if (config('security.content_security_policy')) {
            $originList = array_filter(
                config('security.payment_origins', []),
                fn (mixed $origin): bool => is_string($origin)
                    && preg_match('/\Ahttps:\/\/[a-z0-9.-]+(?::\d{1,5})?\z/i', $origin) === 1
            );
            if (config('payments.paypal.enabled')) {
                $originList = array_merge($originList, [
                    'https://www.paypal.com',
                    'https://www.sandbox.paypal.com',
                    'https://www.paypalobjects.com',
                    'https://api-m.sandbox.paypal.com',
                    'https://api-m.paypal.com',
                ]);
            }
            // Orígenes autorizados para Facturación Electrónica e-CF (MSeller y ZarelaFact) y asistente DGII
            $zarelaOrigins = [
                'https://ecf.mseller.app',
                'https://ecf.api.mseller.app',
                'https://zarelafact.com',
                'https://api.zarelafact.com',
                'https://testecf.zarelafact.com',
                'https://www.zarelafact.com',
            ];
            if ($zarelaBase = config('services.zarelafact.base_url')) {
                $parsed = parse_url($zarelaBase);
                if (! empty($parsed['scheme']) && ! empty($parsed['host'])) {
                    $zarelaOrigins[] = $parsed['scheme'].'://'.$parsed['host'];
                }
            }
            $originList = array_merge($originList, $zarelaOrigins);
            $origins = implode(' ', array_unique($originList));
            $paypalScripts = config('payments.paypal.enabled')
                ? ' https://www.paypal.com https://www.sandbox.paypal.com'
                : '';
            $frameSources = trim("'self' {$origins}");
            $formActions = trim("'self' {$origins}");
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'none'",
                "frame-src {$frameSources}",
                "form-action {$formActions}",
                "img-src 'self' data: https:",
                "font-src 'self' data:",
                "style-src 'self' 'nonce-{$cspNonce}'",
                "style-src-attr 'unsafe-inline'",
                "script-src 'self' 'nonce-{$cspNonce}'{$paypalScripts}",
                "script-src-attr 'none'",
                "worker-src 'self'",
                "manifest-src 'self'",
                "connect-src 'self' {$origins}",
            ]));
        }

        if ($request->isSecure() && app()->isProduction() && config('security.hsts')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
