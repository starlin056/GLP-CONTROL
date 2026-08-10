<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_registered_user_receives_a_password_reset_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use ($user): bool {
                $message = $notification->toMail($user);
                $html = $message->render();

                $this->assertSame('Restablece tu contraseña · GLP Control', $message->subject);
                $this->assertSame('emails.auth.reset-password', $message->view['html']);
                $this->assertSame('emails.auth.reset-password-text', $message->view['text']);
                $this->assertStringContainsString('GLP <span style="color:#34d399;">CONTROL</span>', $html);
                $this->assertStringContainsString('Restablecer mi contraseña', $html);
                $this->assertStringContainsString('/reset-password/', $html);
                $this->assertStringContainsString($user->email, $html);

                return true;
            }
        );
    }

    public function test_unknown_email_gets_the_same_generic_response_without_a_notification(): void
    {
        Notification::fake();

        $this->post(route('password.email'), ['email' => 'no-existe@example.net'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        Notification::assertNothingSent();
    }
}
