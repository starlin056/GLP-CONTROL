<?php

namespace App\Services\Payments;

use App\Models\CheckoutOrder;
use App\Models\Company;
use App\Models\License;
use App\Models\PaymentEvent;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use App\Services\FiscalBackupService;
use App\Services\LicenseService;
use App\Services\UserProvisioningService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

            $company = $this->resolveCompany($order);

            $station = $company->stations()->where('active', true)->orderBy('id')->first();
            $station ??= Station::create([
                'company_id' => $company->id,
                'code' => $order->station_code,
                'name' => $order->station_name,
                'timezone' => config('app.timezone'),
                'active' => true,
            ]);

            $daysToAdd = (int) ($order->days_to_add ?: (($order->renewal_period === '1_year') ? 365 : ($plan->billing_period_days ?: 30)));
            $existingLicense = $company->licenses()->latest('ends_at')->first();
            $isRenewal = ($order->order_type === 'renewal' || $existingLicense !== null);

            if ($isRenewal && $existingLicense) {
                $previousCycleStart = $existingLicense->fiscal_cycle_starts_at ?? $existingLicense->starts_at;
                $baseDate = ($existingLicense->ends_at && $existingLicense->ends_at->isFuture())
                    ? $existingLicense->ends_at->copy()
                    : now();
                $newEndsAt = $baseDate->copy()->addDays($daysToAdd);
                $this->assertRenewalCapacity($existingLicense, $plan);

                $existingLicense->update([
                    'ends_at' => $newEndsAt,
                    'status' => 'active',
                    'commercial_plan_id' => $plan->id,
                    'payment_id' => $payment->id,
                    'max_users' => $plan->max_users,
                    'max_stations' => $plan->max_stations,
                    'max_fiscal_invoices' => $plan->max_fiscal_invoices ?? 50,
                    'extra_fiscal_invoice_price' => $plan->extra_fiscal_invoice_price ?? 1.00,
                    'allow_overage' => $plan->allow_overage ?? true,
                    'fiscal_cycle_starts_at' => now(),
                    'notes' => trim(($existingLicense->notes ? $existingLicense->notes."\n" : '')."Renovada por {$daysToAdd} días (Orden {$order->uuid})"),
                ]);
                $license = $existingLicense;
                $license->assignments()->where('status', 'active')->update([
                    'expires_at' => $newEndsAt,
                    'updated_at' => now(),
                ]);

                $this->scheduleRenewalFiscalBackup(
                    $company,
                    $previousCycleStart,
                    "Renovación por Transferencia Bancaria (Orden {$order->uuid})"
                );
            } else {
                $license = License::create([
                    'company_id' => $company->id,
                    'commercial_plan_id' => $plan->id,
                    'checkout_order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'name' => 'Licencia '.$plan->name,
                    'starts_at' => now(),
                    'ends_at' => now()->addDays($daysToAdd),
                    'max_users' => $plan->max_users,
                    'max_stations' => $plan->max_stations,
                    'max_fiscal_invoices' => $plan->max_fiscal_invoices ?? 50,
                    'extra_fiscal_invoice_price' => $plan->extra_fiscal_invoice_price ?? 1.00,
                    'allow_overage' => $plan->allow_overage ?? true,
                    'fiscal_cycle_starts_at' => now(),
                    'status' => 'active',
                    'notes' => 'Activada desde la orden '.$order->uuid,
                    'created_by' => $master->id,
                ]);
            }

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
                $userUpdate = ['active' => true];
                if (! $user->station_id) {
                    $userUpdate['station_id'] = $station->id;
                }
                if (! $user->role_id) {
                    $userUpdate['role_id'] = $role->id;
                    $userUpdate['role'] = $role->slug;
                }
                $user->update($userUpdate);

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

    /** @return array{order:CheckoutOrder,user:User,temporary_password:?string,already_activated:bool} */
    public function activatePayPalCapture(CheckoutOrder $order, string $captureId, float $amount, string $currency, User $actor): array
    {
        return DB::transaction(function () use ($order, $captureId, $amount, $currency, $actor): array {
            $order = CheckoutOrder::with(['plan', 'payments'])
                ->lockForUpdate()->findOrFail($order->id);

            if ($order->status === 'activated' && $order->administrator) {
                return [
                    'order' => $order,
                    'user' => $order->administrator,
                    'temporary_password' => null,
                    'already_activated' => true,
                ];
            }

            if (PaymentEvent::where('provider', 'paypal')->where('provider_event_id', $captureId)->exists()) {
                throw ValidationException::withMessages(['payment' => 'Esta captura de PayPal ya fue procesada.']);
            }

            abort_unless($order->payment_method === 'paypal', 422, 'La orden no corresponde a PayPal.');

            $payment = $order->payments()->where('provider', 'paypal')->lockForUpdate()->latest('id')->first();
            if (! $payment) {
                throw ValidationException::withMessages(['payment' => 'No se encontró el pago PayPal de la orden.']);
            }

            if (abs((float) $amount - (float) $order->total) > 0.009) {
                throw ValidationException::withMessages(['payment' => 'El monto capturado no coincide con el total de la orden.']);
            }

            if (strtoupper($currency) !== strtoupper((string) $order->currency)) {
                throw ValidationException::withMessages(['payment' => 'La moneda capturada no coincide con la orden.']);
            }

            $plan = $order->plan;
            abort_unless($plan?->active, 422, 'El plan de esta orden ya no está activo.');

            $company = $this->resolveCompany($order);

            $station = $company->stations()->where('active', true)->orderBy('id')->first();
            $station ??= Station::create([
                'company_id' => $company->id,
                'code' => $order->station_code,
                'name' => $order->station_name,
                'timezone' => config('app.timezone'),
                'active' => true,
            ]);

            $daysToAdd = (int) ($order->days_to_add ?: (($order->renewal_period === '1_year') ? 365 : ($plan->billing_period_days ?: 30)));
            $existingLicense = $company->licenses()->latest('ends_at')->first();
            $isRenewal = ($order->order_type === 'renewal' || $existingLicense !== null);

            if ($isRenewal && $existingLicense) {
                $previousCycleStart = $existingLicense->fiscal_cycle_starts_at ?? $existingLicense->starts_at;
                $baseDate = ($existingLicense->ends_at && $existingLicense->ends_at->isFuture())
                    ? $existingLicense->ends_at->copy()
                    : now();
                $newEndsAt = $baseDate->copy()->addDays($daysToAdd);
                $this->assertRenewalCapacity($existingLicense, $plan);

                $existingLicense->update([
                    'ends_at' => $newEndsAt,
                    'status' => 'active',
                    'commercial_plan_id' => $plan->id,
                    'payment_id' => $payment->id,
                    'max_users' => $plan->max_users,
                    'max_stations' => $plan->max_stations,
                    'max_fiscal_invoices' => $plan->max_fiscal_invoices ?? 50,
                    'extra_fiscal_invoice_price' => $plan->extra_fiscal_invoice_price ?? 1.00,
                    'allow_overage' => $plan->allow_overage ?? true,
                    'fiscal_cycle_starts_at' => now(),
                    'notes' => trim(($existingLicense->notes ? $existingLicense->notes."\n" : '')."Renovada por PayPal {$daysToAdd} días (Orden {$order->uuid})"),
                ]);
                $license = $existingLicense;
                $license->assignments()->where('status', 'active')->update([
                    'expires_at' => $newEndsAt,
                    'updated_at' => now(),
                ]);

                $this->scheduleRenewalFiscalBackup(
                    $company,
                    $previousCycleStart,
                    "Renovación por PayPal (Orden {$order->uuid})"
                );
            } else {
                $license = License::create([
                    'company_id' => $company->id,
                    'commercial_plan_id' => $plan->id,
                    'checkout_order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'name' => 'Licencia '.$plan->name,
                    'starts_at' => now(),
                    'ends_at' => now()->addDays($daysToAdd),
                    'max_users' => $plan->max_users,
                    'max_stations' => $plan->max_stations,
                    'max_fiscal_invoices' => $plan->max_fiscal_invoices ?? 50,
                    'extra_fiscal_invoice_price' => $plan->extra_fiscal_invoice_price ?? 1.00,
                    'allow_overage' => $plan->allow_overage ?? true,
                    'fiscal_cycle_starts_at' => now(),
                    'status' => 'active',
                    'notes' => 'Activada con PayPal desde la orden '.$order->uuid,
                    'created_by' => $actor->id,
                ]);
            }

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
                $userUpdate = ['active' => true];
                if (! $user->station_id) {
                    $userUpdate['station_id'] = $station->id;
                }
                if (! $user->role_id) {
                    $userUpdate['role_id'] = $role->id;
                    $userUpdate['role'] = $role->slug;
                }
                $user->update($userUpdate);

                $this->licenses->assignSeat($user, $actor, $license);
            } else {
                [$user, $temporaryPassword] = $this->provisioning->create([
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                ], $company, $station, $role, $actor, $license);
            }

            $payment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'provider_transaction_id' => $captureId,
                'metadata' => array_merge($payment->metadata ?? [], ['capture_id' => $captureId]),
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
                'provider' => 'paypal',
                'provider_event_id' => $captureId,
                'event_type' => 'payment.capture.completed',
                'status' => 'processed',
                'payload_hash' => hash('sha256', $captureId.'|'.$order->uuid),
                'payload' => ['amount' => $amount, 'currency' => $currency, 'actor_id' => $actor->id],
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

    private function resolveCompany(CheckoutOrder $order): Company
    {
        if ($order->company_id) {
            $company = Company::whereKey($order->company_id)->lockForUpdate()->first();
            if (! $company) {
                throw ValidationException::withMessages(['company' => 'La empresa de la orden no existe.']);
            }
            if ($order->company_tax_id && $company->tax_id && $company->tax_id !== $order->company_tax_id) {
                throw ValidationException::withMessages(['company_tax_id' => 'El RNC no corresponde a la empresa de la orden.']);
            }
            if ($order->order_type === 'renewal' && ! $company->active) {
                $company->update(['active' => true]);
            }

            return $company;
        }

        if ($order->order_type === 'renewal') {
            throw ValidationException::withMessages(['company' => 'Una renovación debe estar vinculada a su empresa.']);
        }

        $taxId = trim((string) $order->company_tax_id);
        if ($taxId !== '' && Company::where('tax_id', $taxId)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages([
                'company_tax_id' => 'Ya existe una empresa registrada con ese RNC. Inicie sesión y renueve desde su licencia.',
            ]);
        }

        return Company::create([
            'legal_name' => $order->company_legal_name,
            'trade_name' => $order->company_trade_name,
            'tax_id' => $taxId !== '' ? $taxId : null,
            'phone' => $order->customer_phone,
            'email' => $order->customer_email,
            'active' => true,
        ]);
    }

    private function assertRenewalCapacity(License $license, \App\Models\CommercialPlan $plan): void
    {
        $occupied = $license->assignments()
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->count();
        if ($occupied > (int) $plan->max_users) {
            throw ValidationException::withMessages([
                'plan' => "La empresa tiene {$occupied} usuarios activos y el plan permite {$plan->max_users}. Reduzca los asientos antes de renovar.",
            ]);
        }

        $stations = $license->company?->stations()->where('active', true)->count() ?? 0;
        if ($stations > (int) $plan->max_stations) {
            throw ValidationException::withMessages([
                'plan' => "La empresa tiene {$stations} estaciones activas y el plan permite {$plan->max_stations}.",
            ]);
        }
    }

    /**
     * Dispara tras confirmar la transacción el envío del respaldo contable en ZIP al correo configurado.
     */
    private function scheduleRenewalFiscalBackup(Company $company, ?CarbonInterface $previousCycleStart, string $reason): void
    {
        $companyId = $company->id;
        $anchorIso = $previousCycleStart?->toIso8601String();

        DB::afterCommit(static function () use ($companyId, $anchorIso, $reason): void {
            try {
                $freshCompany = Company::find($companyId);
                if (! $freshCompany) {
                    return;
                }

                $service = app(FiscalBackupService::class);
                $range = $service->resolveRenewalPeriodRange($anchorIso ? Carbon::parse($anchorIso) : null);
                $service->sendPeriodBackup($freshCompany, $range['from'], $range['to'], $reason, true);
            } catch (\Throwable $e) {
                Log::warning('No se pudo enviar el respaldo fiscal automático tras renovación por pago.', [
                    'company_id' => $companyId,
                    'reason' => $reason,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
