<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);
        $expiresIn = (int) config(
            'auth.passwords.'.config('auth.defaults.passwords').'.expire',
            60
        );

        $data = [
            'appName' => (string) config('app.name', 'GLP Control'),
            'email' => (string) $notifiable->getEmailForPasswordReset(),
            'expiresIn' => $expiresIn,
            'resetUrl' => $url,
            'supportEmail' => (string) config('mail.from.address'),
            'userName' => trim((string) ($notifiable->name ?? '')),
        ];

        return (new MailMessage)
            ->subject('Restablece tu contraseña · GLP Control')
            ->view('emails.auth.reset-password', $data)
            ->text('emails.auth.reset-password-text', $data);
    }
}
