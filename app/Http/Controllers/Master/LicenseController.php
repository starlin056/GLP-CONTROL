<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\User;
use App\Services\AuditService;
use App\Services\FiscalBackupService;
use App\Services\LicenseService;
use App\Services\PlanChangeService;
use App\Services\UserProvisioningService;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LicenseController extends Controller
{
    public function index(Request $request, LicenseService $licenses)
    {
        $now = now();
        $query = License::with(['company.stations', 'commercialPlan.modules', 'assignments.user']);

        // Búsqueda rápida por nombre de licencia, razón social, nombre comercial o RNC
        if ($search = trim((string) $request->input('search', $request->input('q', '')))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('company', function ($cq) use ($search) {
                        $cq->where('legal_name', 'like', "%{$search}%")
                            ->orWhere('trade_name', 'like', "%{$search}%")
                            ->orWhere('tax_id', 'like', "%{$search}%");
                    });
            });
        }

        // Filtro por estado
        $status = $request->input('status', 'all');
        if ($status === 'active') {
            $query->where('status', 'active')->where('ends_at', '>=', $now);
        } elseif ($status === 'expiring_soon') {
            $query->where('status', 'active')->whereBetween('ends_at', [$now, $now->copy()->addDays(30)]);
        } elseif ($status === 'expired') {
            $query->where(function ($q) use ($now) {
                $q->where('status', 'expired')
                    ->orWhere('ends_at', '<', $now);
            });
        } elseif ($status === 'suspended') {
            $query->where('status', 'suspended');
        } elseif ($status === 'scheduled') {
            $query->where('status', 'scheduled');
        }

        $items = $query->orderBy('ends_at')->paginate(20)->withQueryString();

        // Estadísticas para las pestañas de filtrado rápido
        $stats = [
            'total' => License::count(),
            'active' => License::where('status', 'active')->where('ends_at', '>=', $now)->count(),
            'expiring_soon' => License::where('status', 'active')->whereBetween('ends_at', [$now, $now->copy()->addDays(30)])->count(),
            'expired' => License::where(function ($q) use ($now) {
                $q->where('status', 'expired')->orWhere('ends_at', '<', $now);
            })->count(),
            'suspended' => License::where('status', 'suspended')->count(),
        ];

        return view('master.licenses.index', [
            'licenses' => $items,
            'companies' => Company::orderBy('legal_name')->get(),
            'licenseService' => $licenses,
            'stats' => $stats,
            'currentStatus' => $status,
            'search' => $search,
            'plans' => CommercialPlan::query()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $this->validated($request);
        $selectedPlan = ! empty($data['commercial_plan_id']);
        $data = $this->applySelectedPlan($data);
        $data = $this->applyBillingCycle($request, $data);
        $data['created_by'] = $request->user()->id;
        if (! $selectedPlan) {
            $data['allow_overage'] = $request->boolean('allow_overage', true);
            $data['max_fiscal_invoices'] = (int) ($data['max_fiscal_invoices'] ?? 50);
            $data['hard_max_fiscal_invoices'] = ! empty($data['hard_max_fiscal_invoices']) ? (int) $data['hard_max_fiscal_invoices'] : null;
            $data['extra_fiscal_invoice_price'] = (float) ($data['extra_fiscal_invoice_price'] ?? 1.00);
        }
        $data['fiscal_cycle_starts_at'] = $data['starts_at'];
        $activeUsers = User::where('company_id', $data['company_id'])
            ->where('is_master', false)
            ->where('active', true)
            ->get();

        if ($activeUsers->count() > (int) $data['max_users']) {
            throw ValidationException::withMessages([
                'max_users' => "La empresa tiene {$activeUsers->count()} usuarios activos. La licencia debe cubrirlos.",
            ]);
        }

        $license = DB::transaction(function () use ($data, $activeUsers, $request): License {
            $license = License::create($data);

            foreach ($activeUsers as $user) {
                LicenseAssignment::create([
                    'license_id' => $license->id,
                    'user_id' => $user->id,
                    'status' => 'active',
                    'activated_at' => $license->starts_at,
                    'expires_at' => $license->ends_at,
                    'assigned_by' => $request->user()->id,
                ]);
            }

            return $license;
        });

        $audit->record($request, 'created', 'licenses', $license, ['company_id' => $license->company_id, 'max_users' => $license->max_users]);
        return back()->with('status', 'Licencia creada correctamente.');
    }

    public function update(Request $request, License $license, LicenseService $licenses, UserProvisioningService $provisioning, AuditService $audit)
    {
        $data = $this->validated($request, $license);
        unset($data['commercial_plan_id']);
        $cycle = (string) $request->input('billing_cycle', '');
        if (in_array($cycle, ['monthly', 'annual'], true)) {
            $window = $this->cycleWindow($cycle, $license->commercialPlan);
            $data['starts_at'] = $window['starts_at'];
            $data['ends_at'] = $window['ends_at'];
        }
        $data['allow_overage'] = $request->boolean('allow_overage');
        $data['max_fiscal_invoices'] = (int) ($data['max_fiscal_invoices'] ?? 50);
        $data['hard_max_fiscal_invoices'] = ! empty($data['hard_max_fiscal_invoices']) ? (int) $data['hard_max_fiscal_invoices'] : null;
        $data['extra_fiscal_invoice_price'] = (float) ($data['extra_fiscal_invoice_price'] ?? 1.00);
        if ((int) $data['company_id'] !== (int) $license->company_id) {
            throw ValidationException::withMessages(['company_id' => 'Una licencia no puede trasladarse a otra empresa.']);
        }
        $occupied = $licenses->occupiedSeats($license);
        if ((int) $data['max_users'] < $occupied) throw ValidationException::withMessages(['max_users' => "Hay {$occupied} asientos ocupados."]);

        $shouldResetCycle = $request->boolean('reset_fiscal_cycle') || ($license->status !== 'active' && $data['status'] === 'active');
        $previousCycleStart = $license->fiscal_cycle_starts_at ?? $license->starts_at;

        if ($shouldResetCycle) {
            $data['fiscal_cycle_starts_at'] = now();
        }

        DB::transaction(function () use ($license, $data, $provisioning, $shouldResetCycle, $previousCycleStart): void {
            $license->update($data);
            $license->assignments()->where('status', 'active')->update(['expires_at' => $license->ends_at, 'updated_at' => now()]);
            if (in_array($license->status, ['suspended', 'revoked', 'expired'], true)) {
                foreach ($license->assignments()->with('user')->where('status', 'active')->get() as $assignment) {
                    $provisioning->invalidateSessions($assignment->user);
                }
            }

            if ($shouldResetCycle && $license->company) {
                $this->scheduleRenewalFiscalBackup($license->company, $previousCycleStart, 'Actualización / Reactivación de Licencia');
            }
        });
        $audit->record($request, 'updated', 'licenses', $license, ['status' => $license->status, 'max_users' => $license->max_users]);
        return back()->with('status', 'Licencia actualizada correctamente.');
    }

    /**
     * Renovación rápida en 1 clic (+30 días, +90 días, +1 año o personalizado)
     */
    public function quickRenew(Request $request, License $license, AuditService $audit)
    {
        $validated = $request->validate([
            'extension' => ['required', 'string', 'in:monthly,30_days,90_days,180_days,1_year,custom'],
            'custom_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $daysToAdd = match ($validated['extension']) {
            'monthly' => CommercialPlan::daysForCycle('monthly', $license->commercialPlan),
            '30_days' => 30,
            '90_days' => 90,
            '180_days' => 180,
            '1_year' => 365,
            'custom' => (int) ($validated['custom_days'] ?? 30),
        };

        // Si la licencia aún está vigente, sumamos al vencimiento actual. Si ya venció, sumamos a partir de hoy.
        $baseDate = ($license->ends_at && $license->ends_at->isFuture()) ? $license->ends_at->copy() : now();
        $newEndsAt = $baseDate->copy()->addDays($daysToAdd);
        $previousCycleStart = $license->fiscal_cycle_starts_at ?? $license->starts_at;

        DB::transaction(function () use ($license, $newEndsAt, $previousCycleStart, $daysToAdd): void {
            $license->update([
                'ends_at' => $newEndsAt,
                'status' => 'active', // Reactivar automáticamente
                'fiscal_cycle_starts_at' => now(), // Reinicia ciclo fiscal en renovación
            ]);

            // Actualizar vigencia de las asignaciones de usuarios
            $license->assignments()->where('status', 'active')->update([
                'expires_at' => $newEndsAt,
                'updated_at' => now(),
            ]);

            if ($license->company) {
                $this->scheduleRenewalFiscalBackup(
                    $license->company,
                    $previousCycleStart,
                    "Renovación Rápida de Licencia (+{$daysToAdd} días)"
                );
            }
        });

        $companyName = $license->company->trade_name ?: $license->company->legal_name;
        $audit->record($request, 'renewed', 'licenses', $license, [
            'extension' => $validated['extension'],
            'days_added' => $daysToAdd,
            'new_ends_at' => $newEndsAt->toDateTimeString(),
            'company_id' => $license->company_id,
        ]);

        return back()->with('status', "Licencia de {$companyName} renovada con éxito por {$daysToAdd} días (Vigencia hasta: {$newEndsAt->format('d/m/Y')}).");
    }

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
                Log::warning('Error no bloqueante al enviar respaldo fiscal tras renovación de licencia.', [
                    'company_id' => $companyId,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * Alternar estado rápidamente entre Activa y Suspendida
     */
    public function toggleStatus(Request $request, License $license, UserProvisioningService $provisioning, AuditService $audit)
    {
        $newStatus = $license->status === 'active' ? 'suspended' : 'active';

        DB::transaction(function () use ($license, $newStatus, $provisioning): void {
            $license->update(['status' => $newStatus]);

            if ($newStatus === 'suspended') {
                foreach ($license->assignments()->with('user')->where('status', 'active')->get() as $assignment) {
                    $provisioning->invalidateSessions($assignment->user);
                }
            }
        });

        $companyName = $license->company->trade_name ?: $license->company->legal_name;
        $audit->record($request, 'status_toggled', 'licenses', $license, [
            'new_status' => $newStatus,
            'company_id' => $license->company_id,
        ]);

        $statusLabel = $newStatus === 'active' ? 'activada' : 'suspendida';
        return back()->with('status', "La licencia de {$companyName} fue {$statusLabel} exitosamente.");
    }

    public function changePlan(Request $request, License $license, PlanChangeService $changes)
    {
        $data = $request->validate([
            'commercial_plan_id' => ['required', 'exists:commercial_plans,id'],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
            'access_mode' => ['required', Rule::in(['keep', 'monthly', 'annual', 'trial'])],
            'trial_days' => ['required_if:access_mode,trial', 'nullable', 'integer', Rule::in([7, 14, 30, 60, 90])],
            'keep_user_ids' => ['nullable', 'array'],
            'keep_user_ids.*' => ['integer'],
            'keep_station_ids' => ['nullable', 'array'],
            'keep_station_ids.*' => ['integer'],
        ]);

        $plan = CommercialPlan::query()->findOrFail($data['commercial_plan_id']);
        $company = $license->company;
        $wasValid = $license->isCurrentlyActive();
        $originalEnds = $license->ends_at?->copy();

        if (! $wasValid) {
            $license->update([
                'status' => 'active',
                'starts_at' => now()->subMinute(),
                'ends_at' => now()->addDay(),
            ]);
        }

        $changes->apply(
            $request->user(),
            $company,
            $plan,
            $data['reason'],
            $data['keep_user_ids'] ?? [],
            $data['keep_station_ids'] ?? [],
        );

        $endsAt = $license->fresh()->ends_at;
        $resetsTerm = in_array($data['access_mode'], ['trial', 'monthly', 'annual'], true);
        $windowStart = now();
        if ($data['access_mode'] === 'trial') {
            $endsAt = $windowStart->copy()->addDays((int) $data['trial_days']);
        } elseif ($data['access_mode'] === 'monthly') {
            $window = $this->cycleWindow('monthly', $plan);
            $windowStart = $window['starts_at'];
            $endsAt = $window['ends_at'];
        } elseif ($data['access_mode'] === 'annual') {
            $window = $this->cycleWindow('annual', $plan);
            $windowStart = $window['starts_at'];
            $endsAt = $window['ends_at'];
        } elseif (! $wasValid) {
            $endsAt = $originalEnds && $originalEnds->isFuture() ? $originalEnds : now()->addDays(CommercialPlan::daysForCycle('monthly', $plan));
        }

        if ($resetsTerm || ! $wasValid) {
            DB::transaction(function () use ($license, $endsAt, $resetsTerm, $windowStart): void {
                $license->update([
                    'starts_at' => $resetsTerm ? $windowStart : $license->starts_at,
                    'ends_at' => $endsAt,
                    'status' => 'active',
                    'fiscal_cycle_starts_at' => $resetsTerm ? now() : $license->fiscal_cycle_starts_at,
                ]);
                $license->assignments()->where('status', 'active')->update([
                    'expires_at' => $endsAt,
                    'updated_at' => now(),
                ]);
                CompanySubscription::query()->where('company_id', $license->company_id)->update([
                    'starts_at' => $resetsTerm ? $windowStart : DB::raw('starts_at'),
                    'ends_at' => $endsAt,
                    'updated_at' => now(),
                ]);
            });
        }

        $companyName = $company->trade_name ?: $company->legal_name;
        $until = $endsAt?->format('d/m/Y');
        $message = match ($data['access_mode']) {
            'trial' => "{$companyName} tiene una prueba gratis de {$plan->name} hasta {$until}. No se generó cobro.",
            'monthly' => "{$companyName} quedó en cobro mensual de {$plan->name} hasta {$until}. No se generó cobro.",
            'annual' => "{$companyName} quedó en cobro anual de {$plan->name} hasta {$until}. No se generó cobro.",
            default => "{$companyName} ahora usa {$plan->name} hasta {$until}, sin cobro.",
        };

        return back()->with('status', $message);
    }

    private function validated(Request $request, ?License $license = null): array
    {
        return $request->validate([
            'company_id' => ['required', 'exists:companies,id'], 'name' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_fiscal_invoices' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'hard_max_fiscal_invoices' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'extra_fiscal_invoice_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'status' => ['required', Rule::in(['scheduled', 'active', 'suspended', 'expired', 'revoked'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'commercial_plan_id' => ['nullable', 'exists:commercial_plans,id'],
        ]);
    }

    private function applySelectedPlan(array $data): array
    {
        if (empty($data['commercial_plan_id'])) {
            return $data;
        }

        $plan = CommercialPlan::query()->findOrFail($data['commercial_plan_id']);
        $data['max_users'] = $plan->max_users;
        $data['max_stations'] = $plan->max_stations;
        $data['max_fiscal_invoices'] = $plan->max_fiscal_invoices;
        $data['hard_max_fiscal_invoices'] = $plan->hard_max_fiscal_invoices;
        $data['extra_fiscal_invoice_price'] = $plan->extra_fiscal_invoice_price;
        $data['allow_overage'] = $plan->allow_overage;

        return $data;
    }

    /** @return array{starts_at: \Illuminate\Support\Carbon, ends_at: \Illuminate\Support\Carbon} */
    private function cycleWindow(string $cycle, ?CommercialPlan $plan): array
    {
        $startsAt = now();

        return [
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(CommercialPlan::daysForCycle($cycle, $plan)),
        ];
    }

    private function applyBillingCycle(Request $request, array $data): array
    {
        $cycle = (string) $request->input('billing_cycle', '');
        if (! in_array($cycle, ['monthly', 'annual'], true)) {
            return $data;
        }

        $plan = ! empty($data['commercial_plan_id'])
            ? CommercialPlan::query()->find($data['commercial_plan_id'])
            : null;
        $data['ends_at'] = Carbon::parse($data['starts_at'])->addDays(CommercialPlan::daysForCycle($cycle, $plan));

        return $data;
    }
}
