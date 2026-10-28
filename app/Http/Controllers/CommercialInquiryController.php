<?php

namespace App\Http\Controllers;

use App\Models\CommercialInquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CommercialInquiryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_name' => ['required', 'string', 'max:120'],
            'company_name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,40}$/'],
            'email' => ['required', 'email:filter', 'max:160'],
            'message' => ['nullable', 'string', 'max:1000'],
            'privacy' => ['accepted'],
            'website' => ['nullable', 'string', 'max:200'],
        ]);

        if (filled($data['website'] ?? null)) {
            return $this->accepted();
        }

        $email = strtolower(trim($data['email']));
        $duplicate = CommercialInquiry::query()
            ->where('email', $email)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();
        if ($duplicate) {
            return $this->accepted();
        }

        $inquiry = CommercialInquiry::create([
            'contact_name' => trim($data['contact_name']),
            'company_name' => trim($data['company_name']),
            'phone' => trim($data['phone']),
            'email' => $email,
            'message' => filled($data['message'] ?? null) ? trim($data['message']) : null,
            'ip_hash' => hash('sha256', (string) $request->ip()),
        ]);

        try {
            Mail::raw(
                "Solicitud de demostración GLP Control\n\n"
                ."Contacto: {$inquiry->contact_name}\n"
                ."Empresa: {$inquiry->company_name}\n"
                ."Teléfono: {$inquiry->phone}\n"
                ."Correo: {$inquiry->email}\n\n"
                .($inquiry->message ?: 'Sin mensaje adicional.'),
                function ($message) use ($inquiry): void {
                    $message->to(config('legal.contact_email'))
                        ->replyTo($inquiry->email, $inquiry->contact_name)
                        ->subject('Demostración GLP Control · '.$inquiry->company_name);
                }
            );
        } catch (\Throwable $exception) {
            Log::warning('No se pudo notificar la solicitud comercial.', [
                'inquiry_id' => $inquiry->id,
            ]);
        }

        return $this->accepted();
    }

    private function accepted(): RedirectResponse
    {
        return redirect()
            ->route('home')
            ->withFragment('demostracion')
            ->with('demo_status', 'Recibimos su solicitud de demostración. Le contactaremos por el correo o el teléfono indicados.');
    }
}
