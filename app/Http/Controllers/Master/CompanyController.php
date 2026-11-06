<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\Invoice;
use App\Models\License;
use App\Models\Role;
use App\Services\AuditService;
use App\Services\EcfPayloadBuilder;
use App\Services\MSellerEcfService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index()
    {
        return view('master.companies.index', [
            'companies' => Company::withCount(['users', 'stations'])->with(['licenses' => fn ($query) => $query->latest()])->orderBy('legal_name')->paginate(20),
            'adminRoles' => Role::whereIn('slug', ['owner', 'admin'])->where('active', true)->orderBy('name')->get(),
            'plans' => CommercialPlan::query()->where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, UserProvisioningService $provisioning, AuditService $audit)
    {
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:180'], 'trade_name' => ['nullable', 'string', 'max:180'],
            'tax_id' => ['nullable', 'string', 'max:30', 'unique:companies,tax_id'],
            'station_name' => ['required', 'string', 'max:180'], 'station_code' => ['required', 'string', 'max:30'],
            'station_timezone' => ['required', 'timezone:all'],
            'license_name' => ['required', 'string', 'max:120'], 'starts_at' => ['required', 'date', 'before_or_equal:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'], 'max_users' => ['required', 'integer', 'min:1'],
            'commercial_plan_id' => ['nullable', 'exists:commercial_plans,id'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'annual'])],
            'admin_name' => ['required', 'string', 'max:120'], 'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_role_id' => ['required', 'exists:roles,id'],
        ]);

        [$company, $administrator, $temporaryPassword] = DB::transaction(function () use ($data, $request, $provisioning): array {
            $company = Company::create(['legal_name' => $data['legal_name'], 'trade_name' => $data['trade_name'] ?? null, 'tax_id' => $data['tax_id'] ?? null, 'active' => true]);
            $station = $company->stations()->create(['name' => $data['station_name'], 'code' => strtoupper($data['station_code']), 'timezone' => $data['station_timezone'], 'active' => true]);
            $plan = ! empty($data['commercial_plan_id']) ? CommercialPlan::query()->find($data['commercial_plan_id']) : null;
            $endsAt = $data['ends_at'];
            if (in_array($data['billing_cycle'] ?? '', ['monthly', 'annual'], true)) {
                $endsAt = Carbon::parse($data['starts_at'])->addDays(CommercialPlan::daysForCycle($data['billing_cycle'], $plan));
            }
            $license = License::create([
                'company_id' => $company->id,
                'commercial_plan_id' => $plan?->id,
                'name' => $data['license_name'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $endsAt,
                'max_users' => $plan?->max_users ?? $data['max_users'],
                'max_stations' => $plan?->max_stations ?? 1,
                'max_fiscal_invoices' => $plan?->max_fiscal_invoices ?? 50,
                'hard_max_fiscal_invoices' => $plan?->hard_max_fiscal_invoices,
                'extra_fiscal_invoice_price' => $plan?->extra_fiscal_invoice_price ?? 1,
                'allow_overage' => $plan?->allow_overage ?? true,
                'status' => 'active',
                'created_by' => $request->user()->id,
            ]);
            $role = Role::whereKey($data['admin_role_id'])->whereIn('slug', ['owner', 'admin'])->where('active', true)->firstOrFail();
            [$administrator, $temporaryPassword] = $provisioning->create(['name' => $data['admin_name'], 'email' => $data['admin_email']], $company, $station, $role, $request->user(), $license);
            return [$company, $administrator, $temporaryPassword];
        });

        $audit->record($request, 'company_provisioned', 'companies', $company, ['administrator_id' => $administrator->id]);
        return view('master.users.credential', ['user' => $administrator, 'temporaryPassword' => $temporaryPassword]);
    }

    public function toggle(Request $request, Company $company, UserProvisioningService $provisioning, AuditService $audit)
    {
        $company->update(['active' => ! $company->active]);
        if (! $company->active) {
            $company->users()->where('is_master', false)->each(fn ($user) => $provisioning->invalidateSessions($user));
        }
        $audit->record($request, $company->active ? 'activated' : 'deactivated', 'companies', $company);
        return back()->with('status', $company->active ? 'Empresa activada.' : 'Empresa suspendida.');
    }

    public function show(Company $company, \App\Services\LicenseService $licenses)
    {
        return view('master.companies.show', $this->showData($company, $licenses));
    }

    public function previewPlan(Request $request, Company $company, \App\Services\PlanChangeService $changes)
    {
        $data = $request->validate([
            'commercial_plan_id' => ['required', 'exists:commercial_plans,id'],
            'keep_user_ids' => ['nullable', 'array'],
            'keep_user_ids.*' => ['integer'],
            'keep_station_ids' => ['nullable', 'array'],
            'keep_station_ids.*' => ['integer'],
        ]);
        $plan = \App\Models\CommercialPlan::findOrFail($data['commercial_plan_id']);
        $preview = $changes->preview($company, $plan, $data['keep_user_ids'] ?? [], $data['keep_station_ids'] ?? []);

        return view('master.companies.show', array_merge($this->showData($company, app(\App\Services\LicenseService::class)), ['preview' => $preview]));
    }

    public function applyPlan(Request $request, Company $company, \App\Services\PlanChangeService $changes)
    {
        $data = $request->validate([
            'commercial_plan_id' => ['required', 'exists:commercial_plans,id'],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
            'keep_user_ids' => ['nullable', 'array'],
            'keep_user_ids.*' => ['integer'],
            'keep_station_ids' => ['nullable', 'array'],
            'keep_station_ids.*' => ['integer'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);
        $plan = \App\Models\CommercialPlan::findOrFail($data['commercial_plan_id']);
        $changes->apply($request->user(), $company, $plan, $data['reason'], $data['keep_user_ids'] ?? [], $data['keep_station_ids'] ?? [], $data['idempotency_key'] ?? null);

        return redirect()->route('master.companies.show', $company)->with('status', 'Plan aplicado sin efectos de cobro.');
    }

    public function overrideModule(Request $request, Company $company, AuditService $audit)
    {
        $data = $request->validate([
            'system_module_id' => ['required', 'exists:system_modules,id'],
            'effect' => ['required', 'in:grant,deny'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $module = \App\Models\SystemModule::findOrFail($data['system_module_id']);
        if ($module->is_required || $module->kind === 'technical') {
            return back()->withErrors(['system_module_id' => 'Los módulos técnicos obligatorios no admiten excepciones.']);
        }
        \App\Models\CompanyModuleOverride::updateOrCreate(
            ['company_id' => $company->id, 'system_module_id' => $module->id],
            ['effect' => $data['effect'], 'expires_at' => $data['expires_at'] ?? null, 'reason' => $data['reason'], 'created_by' => $request->user()->id]
        );
        $audit->record($request, 'module_override', 'licensing', $company, [
            'target_company_id' => $company->id,
            'module' => $module->key,
            'effect' => $data['effect'],
            'reason' => $data['reason'],
        ]);

        return back()->with('status', 'Excepción de módulo registrada.');
    }

    public function updateMseller(Request $request, Company $company, MSellerEcfService $mseller, AuditService $audit)
    {
        $data = $request->validate([
            'mseller_email' => ['nullable', 'email', 'max:255'],
            'mseller_password' => ['nullable', 'string', 'max:255'],
            'mseller_api_key_testecf' => ['nullable', 'string', 'max:255'],
            'mseller_api_key_certecf' => ['nullable', 'string', 'max:255'],
            'mseller_api_key_ecf' => ['nullable', 'string', 'max:255'],
            'mseller_webhook_secret' => ['nullable', 'string', 'max:255'],
            'mseller_environment' => ['required', 'in:TesteCF,CerteCF,eCF'],
            'ecf_certification_status' => ['required', 'in:not_started,pending,postulacion,set_pruebas,declaracion_jurada,certified,production'],
            'mseller_monthly_req_limit' => ['required', 'integer', 'min:100', 'max:1000000'],
        ]);

        $isCertified = in_array($data['ecf_certification_status'], ['certified', 'production'], true);
        $updates = [
            'mseller_email' => filled($data['mseller_email'] ?? null) ? trim((string) $data['mseller_email']) : $company->mseller_email,
            'mseller_environment' => $data['mseller_environment'],
            'ecf_certification_status' => $data['ecf_certification_status'],
            'electronic_issuer_since' => $isCertified ? ($company->electronic_issuer_since ?? today()) : null,
            'mseller_monthly_req_limit' => (int) $data['mseller_monthly_req_limit'],
        ];

        foreach (['mseller_password', 'mseller_api_key_testecf', 'mseller_api_key_certecf', 'mseller_api_key_ecf', 'mseller_webhook_secret'] as $secretField) {
            if (filled($data[$secretField] ?? null)) {
                $updates[$secretField] = trim((string) $data[$secretField]);
            }
        }

        if ($request->boolean('clear_mseller_credentials')) {
            $updates['mseller_email'] = null;
            $updates['mseller_password'] = null;
            $updates['mseller_api_key_testecf'] = null;
            $updates['mseller_api_key_certecf'] = null;
            $updates['mseller_api_key_ecf'] = null;
            $updates['mseller_webhook_secret'] = null;
        }

        $company->update($updates);
        $mseller->forgetCachedTokens($company);

        $audit->record($request, 'mseller_credentials_updated', 'companies', $company, [
            'mseller_environment' => $company->mseller_environment,
            'ecf_certification_status' => $company->ecf_certification_status,
            'mseller_monthly_req_limit' => $company->mseller_monthly_req_limit,
        ]);

        return redirect()
            ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
            ->with('status', 'Configuración multi-tenant MSeller e-CF actualizada y cifrada.');
    }

    public function testMseller(Request $request, Company $company, MSellerEcfService $mseller)
    {
        try {
            $result = $mseller->testConnection($company);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $result = ['ok' => false, 'message' => $e->validator->errors()->first() ?: $e->getMessage()];
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'message' => $e->getMessage()];
        }

        return $result['ok']
            ? redirect()->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])->with('status', $result['message'])
            : redirect()->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])->withErrors(['mseller' => $result['message']]);
    }

    public function testInvoice(Request $request, Company $company, MSellerEcfService $mseller, EcfPayloadBuilder $builder, AuditService $audit)
    {
        if (! $mseller->enabled($company) || ! $mseller->isConfigured($company)) {
            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->withErrors(['mseller' => 'Las credenciales de MSeller e-CF aún no están activas para esta empresa.']);
        }

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';
        if (! in_array(strlen($rnc), [9, 11], true)) {
            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->withErrors(['mseller' => 'Registre un RNC válido (9 u 11 dígitos) en Datos de la empresa antes de probar e-CF.']);
        }

        try {
            $sampleInvoice = new Invoice([
                'company_id' => $company->id,
                'document_type' => 'E32',
                'ncf' => 'E320000000001',
                'issued_at' => now(),
                'customer_name' => 'Consumidor Final Prueba',
                'customer_type' => 'consumer',
                'subtotal' => '137.30',
                'tax' => '0.00',
                'total' => '137.30',
                'payment_condition' => 'cash',
            ]);
            $sampleInvoice->setRelation('company', $company);
            $sampleInvoice->setRelation('items', collect());

            $sampleEcf = new EcfDocument([
                'company_id' => $company->id,
                'document_type' => 'E32',
                'encf' => 'E320000000001',
                'environment' => $company->activeMsellerEnvironment(),
            ]);
            $sampleEcf->setRelation('invoice', $sampleInvoice);
            $sampleEcf->setRelation('company', $company);

            $payload = $builder->build($sampleEcf);
            $validation = $mseller->validateDocument($payload, $company);

            $audit->record($request, 'master_mseller_test_invoice_validated', 'companies', $company, [
                'environment' => $company->activeMsellerEnvironment(),
            ]);

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->with('status', 'Esquema e-CF E32 validado exitosamente contra MSeller (' . $company->activeMsellerEnvironment() . ').');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = $e->validator->errors()->first() ?: $e->getMessage();

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->withErrors(['mseller' => $msg]);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'CERTIFICATE_NOT_CONFIGURED')) {
                $msg = 'Falta certificado digital (.p12): suba su certificado tributario directamente en su cuenta de MSeller o en el formulario de abajo.';
            }

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->withErrors(['mseller' => $msg]);
        }
    }

    public function uploadCertificate(Request $request, Company $company, MSellerEcfService $mseller, AuditService $audit)
    {
        $request->validate([
            'certificate_file' => ['required', 'file', 'max:10240'],
            'certificate_password' => ['required', 'string'],
        ], [
            'certificate_file.required' => 'Seleccione el archivo .p12 o .pfx de su certificado digital.',
            'certificate_password.required' => 'Introduzca la contraseña privada del certificado digital.',
        ]);

        try {
            $result = $mseller->uploadCertificate(
                $company,
                $request->file('certificate_file'),
                (string) $request->certificate_password
            );

            $audit->record($request, 'master_uploaded_certificate', 'companies', $company, [
                'subject' => $result['subject'],
                'expires_at' => $result['expires_at']->toDateString(),
                'fingerprint' => $result['fingerprint'],
            ]);

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->with('status', $result['message']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: $e->getMessage();

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->withErrors(['mseller' => $msg]);
        } catch (\Throwable $e) {
            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->withErrors(['mseller' => 'Error al instalar el certificado: '.$e->getMessage()]);
        }
    }

    private function showData(Company $company, \App\Services\LicenseService $licenses): array
    {
        $license = $licenses->activeLicenseForCompany((int) $company->id) ?? $company->licenses()->latest()->first();

        return [
            'company' => $company->loadCount(['users', 'stations']),
            'license' => $license?->load(['commercialPlan.modules', 'assignments.user']),
            'subscription' => \App\Models\CompanySubscription::query()->where('company_id', $company->id)->with('plan')->first(),
            'plans' => \App\Models\CommercialPlan::query()->orderBy('sort_order')->get(),
            'modules' => \App\Models\SystemModule::query()->orderBy('sort_order')->get(),
            'overrides' => \App\Models\CompanyModuleOverride::query()->where('company_id', $company->id)->get()->keyBy('system_module_id'),
            'events' => \App\Models\EntitlementEvent::query()->where('company_id', $company->id)->with(['actor', 'fromPlan', 'toPlan'])->latest('id')->limit(30)->get(),
            'users' => $company->users()->with('roleRelation')->orderBy('name')->get(),
            'stations' => $company->stations()->orderBy('name')->get(),
            'preview' => null,
        ];
    }
}
