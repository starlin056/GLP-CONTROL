<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DiagnoseMail extends Command
{
    protected $signature = 'mail:diagnose
        {recipient? : Correo que recibirá la prueba}
        {--send : Envía un correo de prueba después de validar la configuración}';

    protected $description = 'Valida de forma segura la configuración de correo y puede enviar una prueba real.';

    public function handle(): int
    {
        $mailer = (string) config('mail.default');
        $mailerConfig = config("mail.mailers.{$mailer}");
        $fromAddress = trim((string) config('mail.from.address'));
        $appUrl = trim((string) config('app.url'));
        $appEnvironment = (string) app()->environment();

        $this->table(['Comprobación', 'Valor'], [
            ['Entorno', $appEnvironment],
            ['Mailer predeterminado', $mailer !== '' ? $mailer : '(vacío)'],
            ['Remitente', $fromAddress !== '' ? $fromAddress : '(vacío)'],
            ['Nombre del remitente', (string) config('mail.from.name')],
            ['URL de la aplicación', $appUrl !== '' ? $appUrl : '(vacía)'],
            ['Host SMTP', $mailer === 'smtp' ? (string) ($mailerConfig['host'] ?? '(vacío)') : 'No aplica'],
            ['Puerto SMTP', $mailer === 'smtp' ? (string) ($mailerConfig['port'] ?? '(vacío)') : 'No aplica'],
            ['Usuario SMTP', $mailer === 'smtp' ? $this->configuredLabel($mailerConfig['username'] ?? null) : 'No aplica'],
            ['Clave SMTP', $mailer === 'smtp' ? $this->configuredLabel($mailerConfig['password'] ?? null) : 'No aplica'],
        ]);

        $errors = [];
        $warnings = [];

        if (! is_array($mailerConfig)) {
            $errors[] = "El mailer [{$mailer}] no existe en config/mail.php.";
        }

        if (in_array($mailer, ['log', 'array'], true)) {
            $errors[] = "MAIL_MAILER={$mailer} no entrega mensajes a una bandeja de entrada.";
        }

        if (! filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'MAIL_FROM_ADDRESS debe contener un correo válido.';
        } elseif (str_ends_with(strtolower($fromAddress), '@example.com')) {
            $errors[] = 'MAIL_FROM_ADDRESS todavía usa el dominio de ejemplo.';
        }

        if ($mailer === 'smtp' && is_array($mailerConfig)) {
            $host = strtolower(trim((string) ($mailerConfig['host'] ?? '')));
            $port = $mailerConfig['port'] ?? null;

            if ($host === '' || in_array($host, ['127.0.0.1', 'localhost'], true)) {
                $errors[] = 'MAIL_HOST debe apuntar al servidor SMTP del proveedor.';
            }

            if (! filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]])) {
                $errors[] = 'MAIL_PORT debe ser un puerto TCP válido.';
            }

            if (! $this->hasValue($mailerConfig['username'] ?? null)) {
                $errors[] = 'MAIL_USERNAME no está configurado.';
            }

            if (! $this->hasValue($mailerConfig['password'] ?? null)) {
                $errors[] = 'MAIL_PASSWORD no está configurado.';
            }
        }

        $appHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));
        if ($appHost === '' || in_array($appHost, ['localhost', '127.0.0.1'], true)) {
            $warnings[] = 'APP_URL es local: el enlace de recuperación solo abrirá en este equipo.';
        }

        if ($appEnvironment === 'production' && parse_url($appUrl, PHP_URL_SCHEME) !== 'https') {
            $errors[] = 'En producción, APP_URL debe usar HTTPS.';
        }

        foreach ($warnings as $warning) {
            $this->warn($warning);
        }

        foreach ($errors as $error) {
            $this->error($error);
        }

        if ($errors !== []) {
            $this->newLine();
            $this->error('La configuración no está lista para entregar correos.');

            return self::FAILURE;
        }

        if (! $this->option('send')) {
            $this->info('La configuración mínima es válida. Use --send y un destinatario para probar la entrega.');

            return self::SUCCESS;
        }

        $recipient = strtolower(trim((string) $this->argument('recipient')));
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $this->error('Indique un destinatario válido junto con la opción --send.');

            return self::FAILURE;
        }

        try {
            Mail::raw(
                'Esta es una prueba de entrega de '.config('app.name').".\n\n".
                'Fecha: '.now()->toIso8601String()."\n".
                "URL configurada: {$appUrl}\n\n".
                'Si recibió este mensaje, Laravel logró entregarlo al proveedor SMTP.',
                function (Message $message) use ($recipient): void {
                    $message
                        ->to($recipient)
                        ->subject('Prueba de correo · '.config('app.name'));
                }
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->error('El proveedor rechazó o no completó el envío: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("El proveedor aceptó el correo de prueba para {$recipient}.");
        $this->line('Revise también Spam/No deseado. La aceptación SMTP no garantiza por sí sola la llegada a bandeja principal.');

        return self::SUCCESS;
    }

    private function hasValue(mixed $value): bool
    {
        $value = strtolower(trim((string) $value));

        return $value !== '' && $value !== 'null';
    }

    private function configuredLabel(mixed $value): string
    {
        return $this->hasValue($value) ? 'Configurado (oculto)' : 'No configurado';
    }
}
