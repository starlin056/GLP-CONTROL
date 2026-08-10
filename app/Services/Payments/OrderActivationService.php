<?php

namespace App\Services\Payments;

use App\Models\CheckoutOrder;
use App\Models\Company;
use App\Models\License;
use App\Models\PaymentEvent;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use App\Services\LicenseService;
use App\Services\UserProvisioningService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderActivationService
{
    public function __construct(
        private readonly UserProvisioningService $provisioning,
        private readonly LicenseService $licenses,
    ) {}

    /** @return array{order:CheckoutOrder,user:User,temporary_password:?string,already_activated:bool} */
    public function activateBankTransfer(CheckoutOrder $order, User $master): array
    {
        return DB::transaction(function () use ($order, $master): array {
            $order = CheckoutOrder::with(['plan', 'payments.bankTransfer'])
                ->lockForUpdate()->findOrFail($order->id);

            if ($order->status === 'activated' && $order->administrator) {
                return [
                    'order' => $order,
                    'user' => $order->administrator,
                    'temporary_password' => null,
                    'already_activated' => true,
                ];
            }

            $payment = $order->payments()->where('provider', 'bank_transfer')
                ->whereHas('bankTransfer', fn ($query) => $query->where('status', 'pending'))
                ->lockForUpdate()->latest('id')->first();

            if (! $payment || ! $payment->bankTransfer) {
                throw ValidationException::withMessages(['payment' => 'La orden no tiene una transferencia pendiente de revisión.']);
            }

            if (abs((float) $payment->amount - (float) $order->total) > 0.009) {
                throw ValidationException::withMessages([
                    'payment' => 'El monto transferido no coincide con el total de la orden.',
                ]);
            }

            $plan = $order->plan;
            abort_unless($plan?->active, 422, 'El plan de esta orden ya no está activo.');

            $company = $order->company;
            if (! $company && $order->company_tax_id) {
                $company = Company::where('tax_id', $order->company_tax_id)->lockForUpdate()->first();
            }
            $company ??= Company::create([
                'legal_name' => $order->company_legal_name,
                'trade_name' => $order->company_trade_name,
                'tax_id' => $order->company_tax_id,
                'phone' => $order->customer_phone,
                'email' => $order->customer_email,
                'active' => true,
            ]);
            if (! $company->active) {
                $company->update(['active' => true]);
            }

            $station = $company->stations()->where('active', true)->orderBy('id')->first();
            $station ??= Station::create([
                'company_id' => $company->id,
                'code' => $order->station_code,
                'name' => $order->station_name,
                'timezone' => config('app.timezone'),
                'active' => true,
            ]);

            $license = License::create([
                'company_id' => $company->id,
                'commercial_plan_id' => $plan->id,
                'checkout_order_id' => $order->id,
                'payment_id' => $payment->id,
                'name' => 'Licencia '.$plan->name,
                'starts_at' => now(),
                'ends_at' => now()->addDays($plan->billing_period_days),
                'max_users' => $plan->max_users,
                'max_stations' => $plan->max_stations,
                'status' => 'active',
                'notes' => 'Activada desde la orden '.$order->uuid,
                'created_by' => $master->id,
            ]);

            $role = Role::where('active', true)->whereIn('slug', ['admin', 'owner'])
                ->orderByRaw("CASE WHEN slug = 'admin' THEN 0 ELSE 1 END")->first();
            if (! $role) {
                throw ValidationException::withMessages(['role' => 'No existe un rol administrador activo para crear el acceso.']);
            }

            $user = User::where('email', strtolower($order->customer_email))->lockForUpdate()->first();
            $temporaryPassword = null;
            if ($user) {
                if ((int) $user->company_id !== (int) $company->id || $user->is_master) {
                    throw ValidationException::withMessages(['email' => 'El correo ya pertenece a otra cuenta del sistema.']);
                }
                $user->update([
                    'station_id' => $station->id,
                    'role_id' => $role->id,
                    'role' => $role->slug,
                    'active' => true,
                    'must_change_password' => true,
                ]);
                $this->licenses->assignSeat($user, $master, $license);
            } else {
                [$user, $temporaryPassword] = $this->provisioning->create([
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                ], $company, $station, $role, $master, $license);
            }

            $payment->update(['status' => 'paid', 'paid_at' => now()]);
            $payment->bankTransfer->update([
                'status' => 'approved',
                'reviewed_by' => $master->id,
                'reviewed_at' => now(),
            ]);
            $order->update([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'status' => 'activated',
                'paid_at' => now(),
                'activated_at' => now(),
            ]);

            PaymentEvent::create([
                'checkout_order_id' => $order->id,
                'payment_id' => $payment->id,
                'provider' => 'bank_transfer',
                'provider_event_id' => 'bank-approved-'.$payment->id,
                'event_type' => 'payment.approved',
                'status' => 'processed',
                'payload_hash' => hash('sha256', 'bank-approved-'.$payment->id),
                'payload' => ['reviewed_by' => $master->id],
                'processed_at' => now(),
            ]);

            return [
                'order' => $order->fresh(['plan', 'company', 'administrator']),
                'user' => $user,
                'temporary_password' => $temporaryPassword,
                'already_activated' => false,
            ];
        });
    }
}
