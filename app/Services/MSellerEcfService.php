<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MSellerEcfService
{
    public function enabled(): bool
    {
        return (bool) config('services.mseller.enabled', false);
    }

    public function validateDocument(array $document): array
    {
        return $this->sendDocument($document, true);
    }

    public function sendDocument(array $document, bool $validateOnly = false): array
    {
        $this->assertConfigured();
        $environment = config('services.mseller.environment', 'TesteCF');
        $url = rtrim(config('services.mseller.base_url'), '/').'/'.$environment.'/documentos-ecf'.($validateOnly ? '?validate=true' : '');
        $response = Http::acceptJson()
            ->asJson()
            ->timeout((int) config('services.mseller.timeout', 15))
            ->withHeaders($this->headers())
            ->post($url, $document);

        if ($response->status() === 429) {
            throw ValidationException::withMessages(['ecf' => 'MSeller alcanzó el límite de solicitudes. Espere antes de reintentar.']);
        }
        if ($response->failed()) {
            throw ValidationException::withMessages(['ecf' => 'MSeller rechazó la solicitud: '.str($response->json('message', 'respuesta no disponible'))->limit(500)]);
        }

        return (array) $response->json();
    }

    public function documentStatus(string $ecf): array
    {
        $this->assertConfigured();
        $environment = config('services.mseller.environment', 'TesteCF');
        $response = Http::acceptJson()
            ->timeout((int) config('services.mseller.timeout', 15))
            ->withHeaders($this->headers())
            ->get(rtrim(config('services.mseller.base_url'), '/').'/'.$environment.'/documentos-ecf', ['ecf' => $ecf]);

        if ($response->failed()) {
            throw ValidationException::withMessages(['ecf' => 'No fue posible consultar el estado del e-CF en MSeller.']);
        }

        return (array) $response->json();
    }

    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token(),
            'X-API-KEY' => (string) config('services.mseller.api_key'),
        ];
    }

    private function token(): string
    {
        $token = Cache::get('mseller:'.config('services.mseller.environment', 'TesteCF').':id-token');
        if (filled($token)) return $token;

        $environment = config('services.mseller.environment', 'TesteCF');
        $response = Http::acceptJson()
            ->asJson()
            ->timeout((int) config('services.mseller.timeout', 15))
            ->post(rtrim(config('services.mseller.base_url'), '/').'/'.$environment.'/customer/authentication', [
                'email' => config('services.mseller.email'),
                'password' => config('services.mseller.password'),
            ]);

        if ($response->failed() || blank($response->json('idToken'))) {
            throw ValidationException::withMessages(['ecf' => 'No fue posible autenticar GLP Control con MSeller.']);
        }

        $token = (string) $response->json('idToken');
        Cache::put('mseller:'.$environment.':id-token', $token, now()->addMinutes(45));

        return $token;
    }

    private function assertConfigured(): void
    {
        if (! $this->enabled() || blank(config('services.mseller.api_key')) || blank(config('services.mseller.email')) || blank(config('services.mseller.password'))) {
            throw ValidationException::withMessages(['ecf' => 'La integración MSeller no está configurada o permanece desactivada.']);
        }
    }
}
