<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailConfigurationCommandTest extends TestCase
{
    public function test_diagnostic_rejects_a_non_delivery_mailer(): void
    {
        config([
            'mail.default' => 'log',
            'mail.from.address' => 'hello@example.com',
        ]);

        $this->artisan('mail:diagnose')
            ->expectsOutputToContain('MAIL_MAILER=log no entrega mensajes')
            ->assertFailed();
    }

    public function test_diagnostic_can_send_when_smtp_configuration_is_complete(): void
    {
        config([
            'app.url' => 'https://glp.example.net',
            'mail.default' => 'smtp',
            'mail.from.address' => 'notificaciones@glp.example.net',
            'mail.from.name' => 'GLP Control',
            'mail.mailers.smtp.host' => 'smtp-relay.brevo.com',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'usuario-smtp',
            'mail.mailers.smtp.password' => 'clave-smtp',
        ]);

        Mail::shouldReceive('raw')
            ->once()
            ->withArgs(function (string $body, callable $callback): bool {
                $this->assertStringContainsString('prueba de entrega', $body);
                $this->assertIsCallable($callback);

                return true;
            });

        $this->artisan('mail:diagnose', [
            'recipient' => 'destino@example.net',
            '--send' => true,
        ])->assertSuccessful();
    }
}
