<?php

namespace Tests\Feature;

use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Station;
use App\Models\User;
use App\Notifications\LicenseRenewalAdminNotification;
use App\Services\Payments\CheckoutNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LicenseRenewalEmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Company $company;
    private CommercialPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.mail.enabled' => true,
            'payments.admin_notification.enabled' => true,
            'payments.admin_notification.email' => 'starlin056@gmail.com',
            'payments.admin_notification.name' => 'Pedro Starlin Ureña Cruz',
            'security.uploads.pdf_requires_scanner' => false,
        ]);

        $this->company = Company::create([
            'legal_name' => 'Gas del Valle, SRL',
            'trade_name' => 'Valle GLP',
            'tax_id' => '131456789',
        ]);

        $station = Station::create([
            'company_id' => $this->company->id,
            'code' => 'VAL-01',
            'name' => 'Estación Valle',
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Juan Pérez',
            'email' => 'juan@valleglp.do',
            'password' => Hash::make('ClaveSegura-2026!'),
            'company_id' => $this->company->id,
            'station_id' => $station->id,
            'role' => 'admin',
            'active' => true,
            'must_change_password' => false,
        ]);

        $this->plan = CommercialPlan::where('code', 'esencial')->first() ?? CommercialPlan::first();

        License::where('company_id', $this->company->id)->update([
            'commercial_plan_id' => $this->plan->id,
            'name' => 'Plan Esencial Valle',
            'status' => 'active',
            'starts_at' => now()->subDays(25),
            'ends_at' => now()->addDays(5),
        ]);

        LicenseAssignment::where('user_id', $this->admin->id)->update([
            'expires_at' => now()->addDays(5),
        ]);
    }

    public function test_submitting_renewal_transfer_sends_email_to_starlin056_gmail(): void
    {
        Notification::fake();
        Storage::fake('local');

        $receipt = UploadedFile::fake()->image('comprobante-banco.png', 400, 300);

        // 1 Año con 10% de descuento
        $expectedTotal = round(($this->plan->price * 12) * 0.90, 2);

        $response = $this->actingAs($this->admin)
            ->post(route('license.pay.submit'), [
                'renewal_period' => '1_year',
                'bank_name' => 'Banco Popular Dominicano',
                'account_holder' => 'Juan Pérez',
                'reference' => 'BPD-98765432',
                'transferred_at' => now()->format('Y-m-d H:i:s'),
                'amount' => $expectedTotal,
                'receipt' => $receipt,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        // Verificar que se despachó la notificación on-demand a starlin056@gmail.com
        Notification::assertSentOnDemand(
            LicenseRenewalAdminNotification::class,
            function (LicenseRenewalAdminNotification $notification, array $channels, object $notifiable): bool {
                return in_array('mail', $channels, true)
                    && isset($notifiable->routes['mail'])
                    && (
                        $notifiable->routes['mail'] === 'starlin056@gmail.com'
                        || (is_array($notifiable->routes['mail']) && array_key_exists('starlin056@gmail.com', $notifiable->routes['mail']))
                    );
            }
        );
    }

    public function test_notification_mail_contains_all_transaction_details_and_action_button(): void
    {
        Storage::fake('local');
        $receipt = UploadedFile::fake()->image('recibo.png', 400, 300);

        $expectedTotal = round(($this->plan->price * 12) * 0.90, 2);

        $this->actingAs($this->admin)
            ->post(route('license.pay.submit'), [
                'renewal_period' => '1_year',
                'bank_name' => 'Banco Popular Dominicano',
                'account_holder' => 'Juan Pérez',
                'reference' => 'BPD-11223344',
                'transferred_at' => now()->format('Y-m-d H:i:s'),
                'amount' => $expectedTotal,
                'receipt' => $receipt,
            ]);

        $order = \App\Models\CheckoutOrder::where('company_id', $this->company->id)->latest('id')->first();
        $submission = $order->bankTransfers()->latest('id')->first();

        $notification = new LicenseRenewalAdminNotification($order, $submission, $this->company, $this->admin);
        $mail = $notification->toMail(new \stdClass());

        // Verificar Asunto
        $this->assertStringContainsString('Gas del Valle, SRL', $mail->subject);
        $this->assertStringContainsString(number_format($expectedTotal, 2), $mail->subject);

        // Verificar Saludo a Pedro Starlin
        $this->assertStringContainsString('Pedro Starlin', $mail->greeting);

        // Renderizar y verificar contenido
        $rendered = $mail->render();
        $this->assertStringContainsString('Gas del Valle, SRL', $rendered);
        $this->assertStringContainsString('131456789', $rendered);
        $this->assertStringContainsString('BPD-11223344', $rendered);
        $this->assertStringContainsString(number_format($expectedTotal, 2), $rendered);
        $this->assertStringContainsString('Banco Popular Dominicano', $rendered);
        $this->assertStringContainsString('Juan Pérez', $rendered);
        $this->assertStringContainsString('juan@valleglp.do', $rendered);
        $this->assertStringContainsString(route('master.payments.index'), $rendered);
    }

    public function test_custom_admin_email_configuration_is_honored(): void
    {
        Notification::fake();
        Storage::fake('local');

        config(['payments.admin_notification.email' => 'soporte-pedro@glpcontrol.do']);

        $receipt = UploadedFile::fake()->image('recibo2.png', 400, 300);
        $amount = (float) $this->plan->price;

        $this->actingAs($this->admin)
            ->post(route('license.pay.submit'), [
                'renewal_period' => '1_month',
                'bank_name' => 'Banco BHD',
                'account_holder' => 'Juan Pérez',
                'reference' => 'BHD-998877',
                'transferred_at' => now()->format('Y-m-d H:i:s'),
                'amount' => $amount,
                'receipt' => $receipt,
            ]);

        Notification::assertSentOnDemand(
            LicenseRenewalAdminNotification::class,
            function (LicenseRenewalAdminNotification $notification, array $channels, object $notifiable): bool {
                $routes = $notifiable->routes['mail'];
                return $routes === 'soporte-pedro@glpcontrol.do'
                    || (is_array($routes) && array_key_exists('soporte-pedro@glpcontrol.do', $routes));
            }
        );
    }
}
