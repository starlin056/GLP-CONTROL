<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\EcfDocument;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\License;
use App\Models\Role;
use App\Services\AuditService;
use App\Services\EcfPayloadBuilder;
use App\Services\EcfReconciliationService;
use App\Services\InvoiceService;
use App\Services\MSellerEcfService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use ZipArchive;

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
                'fiscal_cycle_starts_at' => $data['starts_at'],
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
            'ecf_engine_mode' => ['nullable', 'in:sellernet,mseller'],
            'ecf_custom_base_url' => ['nullable', 'url', 'max:255'],
            'mseller_email' => ['nullable', 'email', 'max:255'],
            'mseller_password' => ['nullable', 'string', 'max:255'],
            'mseller_api_key_testecf' => ['nullable', 'string', 'max:255'],
            'mseller_api_key_certecf' => ['nullable', 'string', 'max:255'],
            'mseller_api_key_ecf' => ['nullable', 'string', 'max:255'],
            'mseller_webhook_secret' => ['nullable', 'string', 'max:255'],
            'mseller_environment' => ['nullable', 'in:TesteCF,CerteCF,eCF'],
            'ecf_certification_status' => ['nullable', 'in:not_started,pending,postulacion,set_pruebas,declaracion_jurada,certified,production'],
            'mseller_monthly_req_limit' => ['nullable', 'integer', 'min:100', 'max:1000000'],
        ]);

        $targetEnvironment = $data['mseller_environment'] ?? ($company->mseller_environment ?: 'TesteCF');
        $targetCertStatus = $data['ecf_certification_status'] ?? ($company->ecf_certification_status ?: 'not_started');
        $isCertified = in_array($targetCertStatus, ['certified', 'production'], true);
        $engineMode = $data['ecf_engine_mode']
            ?? (filled($data['mseller_email'] ?? null) ? 'mseller' : ($company->ecf_engine_mode ?: 'sellernet'));
        $isExplicitSellerNet = $engineMode === 'sellernet';
        $isExplicitMseller = $engineMode === 'mseller';

        $inputUrl = array_key_exists('ecf_custom_base_url', $data) && filled($data['ecf_custom_base_url'])
            ? rtrim(trim((string) $data['ecf_custom_base_url']), '/')
            : '';

        if ($engineMode === 'mseller') {
            $resolvedUrl = ($inputUrl !== '' && ! str_contains($inputUrl, '127.0.0.1') && ! str_contains($inputUrl, 'localhost'))
                ? $inputUrl
                : rtrim((string) config('services.mseller.base_url', 'https://ecf.api.mseller.app'), '/');
        } else {
            $resolvedUrl = ($inputUrl !== '' && ! str_contains($inputUrl, 'mseller.app'))
                ? $inputUrl
                : rtrim((string) config('services.sellernet.base_url', config('services.mseller.sellernet_url', 'http://127.0.0.1:8080')), '/');
        }

        $updates = [
            'ecf_engine_mode' => $engineMode,
            'ecf_custom_base_url' => $resolvedUrl,
            'mseller_enabled' => true,
            'mseller_environment' => $targetEnvironment,
            'ecf_certification_status' => $targetCertStatus,
            'electronic_issuer_since' => $isCertified ? ($company->electronic_issuer_since ?? today()) : null,
            'mseller_monthly_req_limit' => $isExplicitSellerNet
                ? 999999
                : (int) ($data['mseller_monthly_req_limit'] ?? ($company->mseller_monthly_req_limit >= 999999 ? 1000 : ($company->mseller_monthly_req_limit ?: 2000))),
        ];

        if ($isExplicitSellerNet && blank($data['mseller_email'] ?? null)) {
            $updates['mseller_email'] = (string) config('services.sellernet.email', 'ecf@glpcontrol.local');
            $updates['mseller_password'] = (string) config('services.sellernet.password', 'ChangeThisStrongPassword!2026');
            $updates['mseller_api_key_testecf'] = filled($data['mseller_api_key_testecf'] ?? null)
                ? trim((string) $data['mseller_api_key_testecf'])
                : ($company->mseller_api_key_testecf ?: (string) config('services.sellernet.api_key_testecf', 'glp_testecf_key_2026'));
            $updates['mseller_api_key_certecf'] = filled($data['mseller_api_key_certecf'] ?? null)
                ? trim((string) $data['mseller_api_key_certecf'])
                : ($company->mseller_api_key_certecf ?: (string) config('services.sellernet.api_key_certecf', 'glp_certecf_key_2026'));
            $updates['mseller_api_key_ecf'] = filled($data['mseller_api_key_ecf'] ?? null)
                ? trim((string) $data['mseller_api_key_ecf'])
                : ($company->mseller_api_key_ecf ?: (string) config('services.sellernet.api_key_ecf', 'glp_prod_ecf_key_2026'));
            $updates['mseller_webhook_secret'] = filled($data['mseller_webhook_secret'] ?? null)
                ? trim((string) $data['mseller_webhook_secret'])
                : ($company->mseller_webhook_secret ?: (string) config('services.sellernet.webhook_secret', 'whsec_local_sellernet_secret_2026'));
        } else {
            $existingEmail = $company->mseller_email === 'ecf@glpcontrol.local' ? null : $company->mseller_email;
            $updates['mseller_email'] = filled($data['mseller_email'] ?? null)
                ? trim((string) $data['mseller_email'])
                : $existingEmail;

            if ($isExplicitMseller && $company->mseller_email === 'ecf@glpcontrol.local') {
                // Limpiar marcadores internos de SellerNet para usar credenciales MSeller propias o del .env
                if (blank($data['mseller_password'] ?? null)) {
                    $updates['mseller_password'] = null;
                }
                if (blank($data['mseller_api_key_testecf'] ?? null)) {
                    $updates['mseller_api_key_testecf'] = null;
                }
                if (blank($data['mseller_api_key_certecf'] ?? null)) {
                    $updates['mseller_api_key_certecf'] = null;
                }
                if (blank($data['mseller_api_key_ecf'] ?? null)) {
                    $updates['mseller_api_key_ecf'] = null;
                }
            }

            foreach (['mseller_password', 'mseller_api_key_testecf', 'mseller_api_key_certecf', 'mseller_api_key_ecf', 'mseller_webhook_secret'] as $secretField) {
                if (filled($data[$secretField] ?? null)) {
                    $updates[$secretField] = trim((string) $data[$secretField]);
                }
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

        $engineEnvSync = $mseller->syncEnvironmentToEngine($company, $company->activeMsellerEnvironment());

        $audit->record($request, 'mseller_credentials_updated', 'companies', $company, [
            'ecf_engine_mode' => $company->ecf_engine_mode,
            'ecf_custom_base_url' => $company->ecf_custom_base_url,
            'mseller_environment' => $company->mseller_environment,
            'ecf_certification_status' => $company->ecf_certification_status,
            'mseller_monthly_req_limit' => $company->mseller_monthly_req_limit,
            'engine_environment_synced' => (bool) ($engineEnvSync['ok'] ?? false),
        ]);

        $statusMessage = 'Configuración de '.$company->ecfEngineLabel().' ('.$company->resolvedEcfBaseUrl().') guardada exitosamente. Entorno activo: '.$company->activeMsellerEnvironment().'.';
        if ($engineEnvSync['ok'] ?? false) {
            $statusMessage .= ' Motor e-CF actualizado a '.$company->activeMsellerEnvironment().'.';
        } elseif (! ($engineEnvSync['skipped'] ?? false) && filled($engineEnvSync['message'] ?? null)) {
            $statusMessage .= ' (Aviso sincronización Motor: '.$engineEnvSync['message'].')';
        }

        return redirect()
            ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
            ->with('status', $statusMessage);
    }

    public function quickSetupSellerNet(Request $request, Company $company, MSellerEcfService $mseller, AuditService $audit)
    {
        $data = $request->validate([
            'base_url' => ['nullable', 'url', 'max:255'],
            'generate_test_p12' => ['nullable', 'boolean'],
        ]);

        $baseUrl = rtrim((string) ($data['base_url'] ?? config('services.mseller.sellernet_url', 'http://127.0.0.1:8080')), '/');

        $company->update([
            'ecf_engine_mode' => 'sellernet',
            'ecf_custom_base_url' => $baseUrl,
            'mseller_enabled' => true,
            'mseller_environment' => 'TesteCF',
            'mseller_email' => 'ecf@glpcontrol.local',
            'mseller_password' => 'ChangeThisStrongPassword!2026',
            'mseller_api_key_testecf' => 'glp_testecf_key_2026',
            'mseller_api_key_certecf' => 'glp_certecf_key_2026',
            'mseller_api_key_ecf' => 'glp_ecf_prod_key_2026',
            'mseller_webhook_secret' => 'whsec_local_sellernet_secret_2026',
            'mseller_monthly_req_limit' => 999999,
        ]);

        $mseller->forgetCachedTokens($company);
        $certMessage = '';

        if ($request->boolean('generate_test_p12', true)) {
            try {
                $tmpP12 = $this->createSelfSignedTestPkcs12($company, 'TestPass123!');
                $uploadedFile = new \Illuminate\Http\UploadedFile(
                    $tmpP12,
                    'certificado-prueba-local.p12',
                    'application/x-pkcs12',
                    null,
                    true
                );
                $certRes = $mseller->uploadCertificate($company, $uploadedFile, 'TestPass123!', 'TesteCF');
                @unlink($tmpP12);
                $certMessage = ' Certificado .p12 de prueba instalado en el motor local ('.$certRes['subject'].').';
            } catch (\Throwable $e) {
                $certMessage = ' (Nota certificado local: '.$e->getMessage().')';
            }
        }

        $audit->record($request, 'master_quick_setup_sellernet', 'companies', $company, [
            'base_url' => $baseUrl,
        ]);

        return redirect()
            ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
            ->with('status', "E-CF / SellerNet activado para {$company->legal_name} en {$baseUrl} sin límite de emisiones.{$certMessage}");
    }

    private function createSelfSignedTestPkcs12(Company $company, string $password): string
    {
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        foreach ([
            getenv('OPENSSL_CONF') ?: null,
            'C:/xampp/apache/conf/openssl.cnf',
            'C:/xampp/php/extras/ssl/openssl.cnf',
        ] as $candidateConf) {
            if ($candidateConf && is_file($candidateConf)) {
                $config['config'] = $candidateConf;
                break;
            }
        }

        $privKey = openssl_pkey_new($config);
        if ($privKey === false) {
            throw new \RuntimeException('No fue posible generar par RSA en OpenSSL local.');
        }

        $dn = [
            'countryName' => 'DO',
            'stateOrProvinceName' => 'Distrito Nacional',
            'localityName' => 'Santo Domingo',
            'organizationName' => $company->legal_name ?: 'GLP Control Test',
            'commonName' => ($company->trade_name ?: $company->legal_name ?: 'GLP Control').' TesteCF',
        ];

        $csr = openssl_csr_new($dn, $privKey, $config);
        $x509 = openssl_csr_sign($csr, null, $privKey, 365, $config, random_int(1000, 999999));

        $p12Bytes = '';
        if (! openssl_pkcs12_export($x509, $p12Bytes, $privKey, $password)) {
            throw new \RuntimeException('No fue posible exportar contenedor PKCS#12 (.p12) de prueba.');
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'ecf_p12_') ?: (sys_get_temp_dir().'/ecf_test_'.uniqid().'.p12');
        file_put_contents($tmpPath, $p12Bytes);

        return $tmpPath;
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
                ->withErrors(['mseller' => 'Las credenciales del '.$company->ecfEngineLabel().' aún no están activas para esta empresa.']);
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
                'engine' => $company->ecfEngineLabel(),
            ]);

            $secInfo = filled($validation['securityCode'] ?? null)
                ? ' · Código de Seguridad: '.$validation['securityCode']
                : '';

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->with('status', 'Esquema y firma e-CF E32 validados exitosamente contra '.$company->ecfEngineLabel().' ['.$company->resolvedEcfBaseUrl().' · '.$company->activeMsellerEnvironment().']'.$secInfo.'.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = $e->validator->errors()->first() ?: $e->getMessage();

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->withErrors(['mseller' => $msg]);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'CERTIFICATE_NOT_CONFIGURED')) {
                $msg = 'Falta certificado digital (.p12): suba su certificado tributario directamente en '.$company->ecfEngineLabel().' usando el formulario de abajo.';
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

    public function syncCertificate(Request $request, Company $company, MSellerEcfService $mseller, AuditService $audit)
    {
        $res = $mseller->syncCertificateFromEngine($company);
        if ($res && ! empty($res['synced'])) {
            $audit->record($request, 'master_synced_certificate', 'companies', $company, [
                'subject' => $res['subject'],
                'expires_at' => $res['expires_at']?->toDateString(),
            ]);

            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
                ->with('status', '✓ Certificado sincronizado exitosamente desde el motor e-CF: '.$res['subject'].' (Vence: '.$res['expires_at']?->format('d/m/Y').').');
        }

        return redirect()
            ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller'])
            ->withErrors(['mseller' => 'No se pudo detectar un certificado activo en el motor fiscal '.$company->ecfEngineLabel().' ('.$company->resolvedEcfBaseUrl().'). Verifique que el servicio esté respondiendo.']);
    }

    public function ecfEngineDashboard(Request $request)
    {
        $companies = Company::query()
            ->withCount([
                'ecfDocuments as total_ecfs_count',
                'ecfDocuments as accepted_ecfs_count' => fn ($q) => $q->whereIn('status', ['accepted', 'accepted_conditional']),
                'ecfDocuments as pending_ecfs_count' => fn ($q) => $q->whereIn('status', ['queued', 'sending', 'received']),
                'ecfDocuments as rejected_ecfs_count' => fn ($q) => $q->whereIn('status', ['rejected', 'error']),
            ])
            ->orderByDesc('active')
            ->orderBy('legal_name')
            ->get();

        $selectedCompanyId = $request->integer('company_id');
        $selectedStatus = $request->string('status')->trim()->toString();
        $selectedType = $request->string('document_type')->trim()->toString();

        $ecfQuery = EcfDocument::query()->with(['company', 'invoice'])->latest('id');
        if ($selectedCompanyId > 0) {
            $ecfQuery->where('company_id', $selectedCompanyId);
        }
        if ($selectedStatus !== '') {
            $ecfQuery->where('status', $selectedStatus);
        }
        if ($selectedType !== '') {
            $ecfQuery->where('document_type', $selectedType);
        }

        $ecfDocuments = $ecfQuery->paginate(25)->withQueryString();

        $globalStats = [
            'active_companies' => $companies->where('active', true)->count(),
            'sellernet_companies' => $companies->filter(fn (Company $c) => $c->isSellerNetEngine())->count(),
            'active_certificates' => $companies->filter(fn (Company $c) => $c->hasActiveCertificate())->count(),
            'total_ecfs' => EcfDocument::count(),
            'accepted_ecfs' => EcfDocument::whereIn('status', ['accepted', 'accepted_conditional'])->count(),
            'pending_ecfs' => EcfDocument::whereIn('status', ['queued', 'sending', 'received'])->count(),
            'rejected_ecfs' => EcfDocument::whereIn('status', ['rejected', 'error'])->count(),
            'voided_sequences' => (int) \App\Models\EcfSequenceVoid::sum('total_voided'),
        ];

        $motorUrl = rtrim((string) config('services.mseller.sellernet_url', 'http://127.0.0.1:8080'), '/');
        $motorHealth = ['online' => false, 'service' => 'Motor SellerNet (.NET 8)', 'url' => $motorUrl, 'certificate' => null];
        try {
            $resp = \Illuminate\Support\Facades\Http::timeout(3)->acceptJson()->get($motorUrl.'/');
            if ($resp->successful()) {
                $json = (array) $resp->json();
                $motorHealth['online'] = true;
                $motorHealth['service'] = (string) ($json['service'] ?? 'E-CF / SellerNet');
                $motorHealth['certificate'] = $json['certificate'] ?? null;
            }
        } catch (\Throwable) {
            $motorHealth['online'] = false;
        }

        return view('master.ecf-engine.index', [
            'companies' => $companies,
            'ecfDocuments' => $ecfDocuments,
            'globalStats' => $globalStats,
            'motorHealth' => $motorHealth,
            'selectedCompanyId' => $selectedCompanyId,
            'selectedStatus' => $selectedStatus,
            'selectedType' => $selectedType,
        ]);
    }

    public function runCertTestSet(
        Request $request,
        Company $company,
        MSellerEcfService $mseller,
        EcfPayloadBuilder $builder,
        AuditService $audit
    ) {
        $data = $request->validate([
            'environment' => ['nullable', 'in:TesteCF,CerteCF,eCF'],
            'document_type' => ['nullable', 'string', 'max:20'],
            'mode' => ['nullable', 'in:validate,send'],
            'redirect_to' => ['nullable', 'in:company,engine'],
        ]);

        $env = $data['environment'] ?? $company->activeMsellerEnvironment();
        $sendLive = ($data['mode'] ?? 'validate') === 'send';
        $requestedType = strtoupper((string) ($data['document_type'] ?? 'ALL'));

        $testDefinitions = [
            'E31' => [
                'type' => 'E31',
                'encf' => 'E310000000001',
                'customer_name' => 'CLIENTE CREDITO FISCAL DGII SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP Propano a Granel',
                'item_qty' => 11.0947,
                'item_price' => 135.20,
            ],
            'E32' => [
                'type' => 'E32',
                'encf' => 'E320000000001',
                'customer_name' => 'Consumidor Final',
                'customer_tax_id' => null,
                'customer_type' => 'consumer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP Consumo Estación',
                'item_qty' => 11.0947,
                'item_price' => 135.20,
            ],
            'E32_250K' => [
                'type' => 'E32',
                'encf' => 'E320000000002',
                'customer_name' => 'CLIENTE CONSUMO MAYOR SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'consumer',
                'subtotal' => 255000.00,
                'tax' => 0.00,
                'total' => 255000.00,
                'item_desc' => 'GLP Comercial Despacho Mayor a 250K',
                'item_qty' => 1886.0947,
                'item_price' => 135.20,
            ],
            'E33' => [
                'type' => 'E33',
                'encf' => 'E330000000001',
                'customer_name' => 'CLIENTE CREDITO FISCAL DGII SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 500.00,
                'tax' => 0.00,
                'total' => 500.00,
                'item_desc' => 'Cargo por Ajuste Nota de Débito',
                'item_qty' => 1.0,
                'item_price' => 500.00,
                'ref_ncf' => 'E310000000001',
                'mod_code' => '1',
                'mod_reason' => 'Ajuste de prueba certificación DGII',
            ],
            'E34' => [
                'type' => 'E34',
                'encf' => 'E340000000001',
                'customer_name' => 'CLIENTE CREDITO FISCAL DGII SRL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 500.00,
                'tax' => 0.00,
                'total' => 500.00,
                'item_desc' => 'Descuento por Corrección Nota de Crédito',
                'item_qty' => 1.0,
                'item_price' => 500.00,
                'ref_ncf' => 'E310000000001',
                'mod_code' => '1',
                'mod_reason' => 'Ajuste de prueba certificación DGII',
            ],
            'E41' => [
                'type' => 'E41',
                'encf' => 'E410000000001',
                'customer_name' => 'PROVEEDOR INFORMAL DE SERVICIOS',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'Servicios Informales de Mantenimiento',
                'item_qty' => 1.0,
                'item_price' => 1500.00,
            ],
            'E43' => [
                'type' => 'E43',
                'encf' => 'E430000000001',
                'customer_name' => $company->legal_name,
                'customer_tax_id' => null,
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'Gastos Menores de Operación Estación',
                'item_qty' => 1.0,
                'item_price' => 1500.00,
            ],
            'E44' => [
                'type' => 'E44',
                'encf' => 'E440000000001',
                'customer_name' => 'EMPRESA ZONA FRANCA REGIMEN ESPECIAL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP para Régimen Especial Exonerado',
                'item_qty' => 11.0947,
                'item_price' => 135.20,
            ],
            'E45' => [
                'type' => 'E45',
                'encf' => 'E450000000001',
                'customer_name' => 'INSTITUCION GUBERNAMENTAL OFICIAL',
                'customer_tax_id' => '131000001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP para Entidad Gubernamental',
                'item_qty' => 11.0947,
                'item_price' => 135.20,
            ],
            'E46' => [
                'type' => 'E46',
                'encf' => 'E460000000001',
                'customer_name' => 'CARIBBEAN ENERGY IMPORTERS LLC',
                'customer_tax_id' => null,
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'GLP para Exportación Internacional',
                'item_qty' => 11.0947,
                'item_price' => 135.20,
            ],
            'E47' => [
                'type' => 'E47',
                'encf' => 'E470000000001',
                'customer_name' => 'GLOBAL ENERGY CONSULTING GROUP LLC',
                'customer_tax_id' => 'EXT-0001',
                'customer_type' => 'taxpayer',
                'subtotal' => 1500.00,
                'tax' => 0.00,
                'total' => 1500.00,
                'item_desc' => 'Servicios Técnicos Extranjeros de Asesoría',
                'item_qty' => 1.0,
                'item_price' => 1500.00,
                'foreign_currency' => 'USD',
                'exchange_rate' => 60.00,
            ],
        ];

        $keysToRun = match ($requestedType) {
            'ALL' => array_keys($testDefinitions),
            'E32' => ['E32', 'E32_250K'],
            default => isset($testDefinitions[$requestedType]) ? [$requestedType] : array_keys($testDefinitions),
        };

        $results = [];
        $okCount = 0;

        foreach ($keysToRun as $key) {
            $def = $testDefinitions[$key];
            $docType = $def['type'];
            $encf = $def['encf'];

            $sampleInvoice = new Invoice([
                'company_id' => $company->id,
                'document_type' => $docType,
                'ncf' => $encf,
                'issued_at' => now(),
                'customer_name' => $def['customer_name'],
                'customer_tax_id' => $def['customer_tax_id'],
                'customer_type' => $def['customer_type'],
                'subtotal' => number_format((float) $def['subtotal'], 2, '.', ''),
                'tax' => number_format((float) $def['tax'], 2, '.', ''),
                'total' => number_format((float) $def['total'], 2, '.', ''),
                'payment_condition' => 'cash',
                'modification_code' => $def['mod_code'] ?? null,
                'modification_reason' => $def['mod_reason'] ?? null,
                'replaced_ncf' => $def['ref_ncf'] ?? null,
                'foreign_currency' => $def['foreign_currency'] ?? null,
                'exchange_rate' => $def['exchange_rate'] ?? null,
                'additional_ecf_data' => array_filter([
                    'ncf_modificado' => $def['ref_ncf'] ?? null,
                    'fecha_ncf_modificado' => isset($def['ref_ncf']) ? now()->format('Y-m-d') : null,
                    'codigo_modificacion' => $def['mod_code'] ?? null,
                    'razon_modificacion' => $def['mod_reason'] ?? null,
                ]),
            ]);
            $sampleInvoice->setRelation('company', $company);

            $sampleItem = new InvoiceItem([
                'description' => $def['item_desc'] ?? 'GLP Propano',
                'quantity' => (float) ($def['item_qty'] ?? 1.0),
                'unit_price' => (float) ($def['item_price'] ?? $def['total']),
                'line_total' => (float) $def['total'],
                'billing_indicator' => 4,
                'unit_code' => '43',
            ]);
            $sampleInvoice->setRelation('items', collect([$sampleItem]));

            $sampleEcf = new EcfDocument([
                'company_id' => $company->id,
                'document_type' => $docType,
                'encf' => $encf,
                'environment' => $env,
            ]);
            $sampleEcf->setRelation('invoice', $sampleInvoice);
            $sampleEcf->setRelation('company', $company);

            try {
                $payload = $builder->build($sampleEcf);
                $res = $mseller->sendDocument($payload, $company, ! $sendLive, 25, $env);

                $secCode = (string) ($res['securityCode'] ?? '—');
                $statusLabel = (string) ($res['status'] ?? ($res['valid'] ?? false ? 'Firmado OK (Prueba)' : 'Aceptado'));
                if ($sendLive) {
                    $normalized = MSellerEcfService::normalizeStatus($statusLabel);
                    $mappedStatus = $normalized['status'];
                    $statusLabel = $normalized['mseller_status'];
                } else {
                    $mappedStatus = 'accepted';
                }

                $errorMsg = in_array($mappedStatus, ['rejected', 'error'], true)
                    ? (string) ($res['error'] ?? $res['message'] ?? 'Rechazado por DGII.')
                    : null;

                $existingDoc = EcfDocument::query()
                    ->where('company_id', $company->id)
                    ->where('environment', $env)
                    ->where('encf', $encf)
                    ->whereNull('invoice_id')
                    ->first();

                $docAttrs = [
                    'company_id' => $company->id,
                    'invoice_id' => null,
                    'issued_by' => $request->user()?->id,
                    'environment' => $env,
                    'document_type' => $docType,
                    'encf' => $encf,
                    'status' => $mappedStatus,
                    'mseller_status' => $statusLabel,
                    'internal_track_id' => $res['internalTrackId'] ?? ('cert-'.strtolower($docType).'-'.uniqid()),
                    'dgii_track_id' => $res['dgiiTrackId'] ?? $res['trackId'] ?? null,
                    'security_code' => $existingDoc?->security_code ?: ($res['securityCode'] ?? null),
                    'qr_url' => $res['qr_url'] ?? $res['qrUrl'] ?? null,
                    'signed_date' => $res['signedDate'] ?? null,
                    'signed_xml' => $res['signedXml'] ?? $res['xml'] ?? null,
                    'dgii_messages' => is_array($res['messages'] ?? null) ? $res['messages'] : null,
                    'last_error' => $errorMsg,
                    'document_payload' => $payload,
                    'response_payload' => $res,
                    'sent_at' => now(),
                    'accepted_at' => $mappedStatus === 'accepted' ? now() : null,
                    'rejected_at' => in_array($mappedStatus, ['rejected', 'error'], true) ? now() : null,
                ];

                if ($existingDoc) {
                    $existingDoc->update($docAttrs);
                    $savedDoc = $existingDoc;
                } else {
                    $savedDoc = EcfDocument::create($docAttrs);
                }

                $okCount++;
                $results[] = [
                    'key' => $key,
                    'type' => $docType,
                    'encf' => $encf,
                    'ok' => true,
                    'security_code' => $savedDoc->security_code ?: $secCode,
                    'status' => $statusLabel,
                    'track_id' => $savedDoc->dgii_track_id,
                    'ecf_id' => $savedDoc->id,
                ];
            } catch (\Throwable $e) {
                $results[] = [
                    'key' => $key,
                    'type' => $docType,
                    'encf' => $encf,
                    'ok' => false,
                    'security_code' => '—',
                    'status' => $e->getMessage(),
                    'track_id' => null,
                    'ecf_id' => null,
                ];
            }
        }

        $audit->record($request, 'master_ran_dgii_certification_set', 'companies', $company, [
            'environment' => $env,
            'mode' => $sendLive ? 'send_live' : 'validate_sign',
            'ok_count' => $okCount,
            'total_types' => count($keysToRun),
        ]);

        $targetRoute = ($data['redirect_to'] ?? 'company') === 'engine'
            ? route('master.ecf-engine.index', ['company_id' => $company->id])
            : route('master.companies.show', ['company' => $company, 'tab' => 'mseller']);

        return redirect($targetRoute)
            ->with('status', "Set de Pruebas DGII ({$env}) ejecutado para {$company->legal_name}: {$okCount}/".count($keysToRun).' comprobantes procesados y registrados en la bandeja.')
            ->with('cert_test_results', $results);
    }

    public function printEcfDocument(Company $company, EcfDocument $ecfDocument, InvoiceService $invoiceService)
    {
        abort_if((int) $ecfDocument->company_id !== (int) $company->id, 404);

        $invoice = $this->resolveInvoiceForEcfDocument($company, $ecfDocument);
        $qrUrl = $ecfDocument->qr_url ?: $invoiceService->officialQrUrl($invoice);
        $qrDataUri = $invoiceService->qrDataUri($qrUrl);
        $templateSettings = $invoiceService->activeTemplateSettings($company);
        $expirationDate = $invoiceService->formattedFiscalExpirationDate($invoice);
        $documentLabel = $invoiceService->documentLabel($invoice);
        $ncfPrefix = $invoiceService->ncfPrefix($invoice);
        $ecfDoc = $ecfDocument;

        return view('invoices.print', compact('invoice', 'ecfDoc', 'qrDataUri', 'templateSettings', 'expirationDate', 'documentLabel', 'ncfPrefix'));
    }

    public function downloadEcfDocumentPdf(Company $company, EcfDocument $ecfDocument, InvoiceService $invoiceService)
    {
        abort_if((int) $ecfDocument->company_id !== (int) $company->id, 404);

        $invoice = $this->resolveInvoiceForEcfDocument($company, $ecfDocument);
        $templateSettings = $invoiceService->activeTemplateSettings($company);
        $pdf = $invoiceService->renderRiPdf($invoice, $ecfDocument, $templateSettings);

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?: 'RNC';
        $filename = "RI_{$rnc}_{$ecfDocument->encf}.pdf";

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function downloadCertificationSetZip(Company $company, InvoiceService $invoiceService)
    {
        $docs = EcfDocument::query()
            ->where('company_id', $company->id)
            ->whereIn('environment', ['CerteCF', 'TesteCF', $company->activeMsellerEnvironment()])
            ->orderBy('id', 'desc')
            ->get()
            ->unique('encf');

        if ($docs->isEmpty()) {
            return back()->withErrors(['mseller' => "No hay comprobantes de certificación registrados para {$company->legal_name}. Ejecute primero el Set de Pruebas."]);
        }

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?: 'RNC';
        $zipFilename = "Representaciones_Impresas_DGII_Paso5_{$rnc}_".now()->format('Ymd_His').".zip";
        $zipPath = storage_path('app/temp_'.$zipFilename);

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return back()->withErrors(['mseller' => 'No se pudo crear el archivo ZIP de Representaciones Impresas.']);
        }

        $templateSettings = $invoiceService->activeTemplateSettings($company);

        foreach ($docs as $doc) {
            $invoice = $this->resolveInvoiceForEcfDocument($company, $doc);
            $pdfContent = $invoiceService->renderRiPdf($invoice, $doc, $templateSettings);
            $pdfName = "RI_{$rnc}_{$doc->encf}.pdf";
            $zip->addFromString($pdfName, $pdfContent);
        }

        $zip->close();

        return response()->download($zipPath, $zipFilename)->deleteFileAfterSend(true);
    }

    private function resolveInvoiceForEcfDocument(Company $company, EcfDocument $ecfDocument): Invoice
    {
        if ($ecfDocument->invoice) {
            $ecfDocument->invoice->loadMissing(['company', 'items', 'ecfDocument', 'referencedInvoice', 'fiscalAuthorization', 'template']);
            return $ecfDocument->invoice;
        }

        $payload = is_array($ecfDocument->document_payload)
            ? $ecfDocument->document_payload
            : json_decode((string) $ecfDocument->document_payload, true);

        $ecf = $payload['ECF'] ?? [];
        $encabezado = $ecf['Encabezado'] ?? [];
        $comprador = $encabezado['Comprador'] ?? [];
        $totales = $encabezado['Totales'] ?? [];
        $itemsData = $ecf['DetallesItems']['Item'] ?? [];
        $ref = $ecf['InformacionReferencia'] ?? [];

        $total = (float) ($totales['MontoTotal'] ?? 1500.00);
        $subtotal = (float) ($totales['MontoGravadoTotal'] ?? ($totales['MontoExento'] ?? $total));
        $tax = (float) ($totales['TotalITBIS'] ?? 0.00);

        $items = collect();
        if (is_array($itemsData)) {
            $itemsList = isset($itemsData['NumeroLinea']) ? [$itemsData] : $itemsData;
            foreach ($itemsList as $it) {
                $items->push(new InvoiceItem([
                    'description' => $it['NombreItem'] ?? 'GLP Propano',
                    'quantity' => (float) ($it['CantidadItem'] ?? 1.0),
                    'unit_price' => (float) ($it['PrecioUnitarioItem'] ?? $total),
                    'line_total' => (float) ($it['MontoItem'] ?? $total),
                    'billing_indicator' => (int) ($it['IndicadorFacturacion'] ?? 4),
                    'unit_code' => (string) ($it['UnidadMedida'] ?? '43'),
                ]));
            }
        }

        if ($items->isEmpty()) {
            $items->push(new InvoiceItem([
                'description' => $ecfDocument->document_type === 'E43' ? 'Gastos Menores de Operación Estación' : 'GLP Propano',
                'quantity' => 1.0,
                'unit_price' => $total,
                'line_total' => $total,
                'billing_indicator' => 4,
                'unit_code' => '43',
            ]));
        }

        $inv = new Invoice([
            'id' => $ecfDocument->id,
            'company_id' => $company->id,
            'public_token' => $ecfDocument->security_code ?: ('cert-'.strtolower($ecfDocument->encf ?: 'test')),
            'document_type' => $ecfDocument->document_type,
            'ncf' => $ecfDocument->encf,
            'issued_at' => $ecfDocument->sent_at ?: ($ecfDocument->created_at ?: now()),
            'customer_name' => $comprador['RazonSocialComprador'] ?? ($ecfDocument->document_type === 'E43' ? $company->legal_name : 'Consumidor Final'),
            'customer_tax_id' => $comprador['RNCComprador'] ?? ($comprador['IdentificadorExtranjero'] ?? null),
            'customer_type' => $ecfDocument->document_type === 'E32' ? 'consumer' : 'taxpayer',
            'subtotal' => $subtotal,
            'tax' => $tax,
            'withholding_itbis' => (float) ($totales['TotalITBISRetenido'] ?? 0.00),
            'withholding_isr' => (float) ($totales['TotalISRRetencion'] ?? 0.00),
            'total' => $total,
            'payment_condition' => 'cash',
            'replaced_ncf' => $ref['NCFModificado'] ?? (in_array($ecfDocument->document_type, ['E33', 'E34'], true) ? 'E310000000001' : null),
            'modification_code' => (string) ($ref['CodigoModificacion'] ?? '1'),
            'modification_reason' => (string) ($ref['RazonModificacion'] ?? 'Ajuste de prueba certificación DGII'),
            'additional_ecf_data' => [
                'ncf_modificado' => $ref['NCFModificado'] ?? null,
                'fecha_ncf_modificado' => $ref['FechaNCFModificado'] ?? null,
                'codigo_modificacion' => $ref['CodigoModificacion'] ?? null,
                'razon_modificacion' => $ref['RazonModificacion'] ?? null,
                'fecha_vencimiento_secuencia' => $encabezado['IdDoc']['FechaVencimientoSecuencia'] ?? null,
            ],
        ]);
        $inv->id = $ecfDocument->id;

        if ($ecfDocument->document_type && $ecfDocument->document_type !== 'E32') {
            $auth = \App\Models\FiscalAuthorization::query()
                ->where('company_id', $company->id)
                ->where('document_type', $ecfDocument->document_type)
                ->orderByDesc('active')
                ->orderByDesc('valid_until')
                ->first();
            if ($auth) {
                $inv->setRelation('fiscalAuthorization', $auth);
            }
        }

        $inv->setRelation('company', $company);
        $inv->setRelation('items', $items);
        $inv->setRelation('ecfDocument', $ecfDocument);

        return $inv;
    }

    public function downloadEcfXml(Company $company, EcfDocument $ecfDocument, MSellerEcfService $mseller)
    {
        abort_if((int) $ecfDocument->company_id !== (int) $company->id, 404);

        $xml = (string) ($ecfDocument->signed_xml ?? '');
        if ($xml === '' && $company->isSellerNetEngine()) {
            $remote = $mseller->fetchSignedXmlFromEngine($company, (string) $ecfDocument->encf, $ecfDocument->environment);
            $xml = (string) ($remote['signedXml'] ?? '');
            if ($xml !== '') {
                $ecfDocument->update(['signed_xml' => $xml]);
            }
        }

        if ($xml === '') {
            return back()->withErrors(['mseller' => "El comprobante {$ecfDocument->encf} aún no tiene XML firmado almacenado."]);
        }

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?: 'RNC';
        $filename = "{$rnc}{$ecfDocument->encf}.xml";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function downloadRemoteEcfXml(Request $request, Company $company, MSellerEcfService $mseller)
    {
        $encf = trim((string) $request->query('encf', ''));
        $env = trim((string) $request->query('env', $company->activeMsellerEnvironment()));
        if ($encf === '') {
            return back()->withErrors(['mseller' => 'Indique el e-NCF del XML que desea descargar.']);
        }

        $remote = $mseller->fetchSignedXmlFromEngine($company, $encf, $env);
        $xml = (string) ($remote['signedXml'] ?? '');
        if ($xml === '') {
            return back()->withErrors(['mseller' => "El comprobante {$encf} no tiene XML firmado disponible en el Motor e-CF."]);
        }

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?: 'RNC';
        $filename = "{$rnc}{$encf}.xml";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function syncDocuments(Request $request, Company $company, MSellerEcfService $mseller, AuditService $audit)
    {
        $filterEnv = trim((string) $request->input('ecf_env', 'all'));
        if (! in_array($filterEnv, ['all', 'TesteCF', 'CerteCF', 'eCF'], true)) {
            $filterEnv = 'all';
        }

        $res = $mseller->syncDocumentsFromEngine($company, $filterEnv, 150);

        if (! ($res['ok'] ?? false)) {
            return redirect()
                ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller', 'ecf_env' => $filterEnv])
                ->withErrors(['mseller' => 'No se pudieron sincronizar los comprobantes desde el Motor: '.($res['message'] ?? 'Error de conexión')]);
        }

        $audit->record($request, 'master_synced_ecf_documents', 'companies', $company, [
            'environment' => $filterEnv,
            'synced' => $res['synced'] ?? 0,
            'created' => $res['created'] ?? 0,
            'updated' => $res['updated'] ?? 0,
        ]);

        return redirect()
            ->route('master.companies.show', ['company' => $company, 'tab' => 'mseller', 'ecf_env' => $filterEnv])
            ->with('status', '✓ '.$res['message']);
    }

    private function showData(Company $company, \App\Services\LicenseService $licenses): array
    {
        $isMsellerTab = request()->query('tab') === 'mseller';
        $rawEnv = trim((string) request()->query('ecf_env', $company->activeMsellerEnvironment()));
        $selectedEcfEnv = in_array($rawEnv, ['all', 'TesteCF', 'CerteCF', 'eCF'], true)
            ? $rawEnv
            : $company->activeMsellerEnvironment();

        $engineSummary = ['ok' => false, 'kpis' => null, 'items' => [], 'error' => null];

        if ($company->isSellerNetEngine() && $isMsellerTab) {
            $mseller = app(\App\Services\MSellerEcfService::class);
            try {
                $mseller->syncCertificateFromEngine($company);
                $company->refresh();
            } catch (\Throwable) {
                // Silencioso si el motor está temporalmente inaccesible
            }

            try {
                $engineSummary = $mseller->fetchDocumentsSummaryFromEngine($company, $selectedEcfEnv, 50);
            } catch (\Throwable $e) {
                $engineSummary['error'] = $e->getMessage();
            }
        }

        $license = $licenses->activeLicenseForCompany((int) $company->id) ?? $company->licenses()->latest()->first();

        $localCounts = [
            'all' => $company->ecfDocuments()->count(),
            'eCF' => $company->ecfDocuments()->where('environment', 'eCF')->count(),
            'CerteCF' => $company->ecfDocuments()->where('environment', 'CerteCF')->count(),
            'TesteCF' => $company->ecfDocuments()->where('environment', 'TesteCF')->count(),
        ];

        $scopedLocalQuery = $company->ecfDocuments()
            ->when($selectedEcfEnv !== 'all', fn ($q) => $q->where('environment', $selectedEcfEnv));

        $ecfStats = [
            'total' => (clone $scopedLocalQuery)->count(),
            'accepted' => (clone $scopedLocalQuery)->whereIn('status', ['accepted', 'accepted_conditional'])->count(),
            'pending' => (clone $scopedLocalQuery)->whereIn('status', ['queued', 'sending', 'received'])->count(),
            'not_found' => (clone $scopedLocalQuery)->where('status', 'not_found')->count(),
            'rejected' => (clone $scopedLocalQuery)->whereIn('status', ['rejected', 'error'])->count(),
            'contingency' => (clone $scopedLocalQuery)->where('is_contingency', true)->count(),
            'voided' => (int) $company->ecfSequenceVoids()->sum('total_voided'),
        ];

        $envCounts = $localCounts;
        $localDocs = (clone $scopedLocalQuery)->with('invoice')->latest('id')->limit(30)->get();
        $recentEcfs = $localDocs;

        if (! empty($engineSummary['ok']) && is_array($engineSummary['kpis'] ?? null)) {
            $k = $engineSummary['kpis'];
            $envCounts = [
                'all' => max($localCounts['all'], (int) ($k['total'] ?? 0)),
                'eCF' => max($localCounts['eCF'], (int) ($k['produccionCount'] ?? 0)),
                'CerteCF' => max($localCounts['CerteCF'], (int) ($k['certificacionCount'] ?? 0)),
                'TesteCF' => max($localCounts['TesteCF'], (int) ($k['pruebasCount'] ?? 0)),
            ];

            $remoteTotal = (int) ($k['filteredTotal'] ?? ($selectedEcfEnv === 'all' ? ($k['total'] ?? 0) : 0));
            if ($remoteTotal > $ecfStats['total']) {
                $ecfStats['total'] = $remoteTotal;
                $ecfStats['accepted'] = (int) ($k['acceptedCount'] ?? $ecfStats['accepted']);
                $ecfStats['pending'] = (int) ($k['pendingCount'] ?? $ecfStats['pending']);
                $ecfStats['rejected'] = (int) ($k['rejectedCount'] ?? $ecfStats['rejected']);
            }

            $existingKeys = $localDocs->map(fn (EcfDocument $d) => $d->environment.'|'.$d->encf)->all();
            $merged = $localDocs->values()->all();

            foreach ((array) ($engineSummary['items'] ?? []) as $item) {
                $encf = trim((string) ($item['encf'] ?? ''));
                $itemEnv = trim((string) ($item['environment'] ?? $selectedEcfEnv));
                if ($encf === '' || in_array($itemEnv.'|'.$encf, $existingKeys, true)) {
                    continue;
                }

                $tipoInt = (int) ($item['tipoEcf'] ?? 0);
                $docType = $tipoInt > 0
                    ? 'E'.str_pad((string) $tipoInt, 2, '0', STR_PAD_LEFT)
                    : substr($encf, 0, 3);
                $rawStatus = (string) ($item['status'] ?? '');
                $norm = mb_strtolower($rawStatus);
                $mapped = str_contains($norm, 'condicional')
                    ? 'accepted_conditional'
                    : ((str_contains($norm, 'aceptado') || str_contains($norm, 'válido') || str_contains($norm, 'valido'))
                        ? 'accepted'
                        : ((str_contains($norm, 'rechaz') || str_contains($norm, 'error')) ? 'rejected' : 'received'));

                $virtualDoc = new EcfDocument([
                    'company_id' => $company->id,
                    'environment' => $itemEnv,
                    'document_type' => $docType,
                    'encf' => $encf,
                    'internal_track_id' => $item['internalTrackId'] ?? null,
                    'dgii_track_id' => $item['dgiiTrackId'] ?? null,
                    'security_code' => $item['securityCode'] ?? null,
                    'qr_url' => $item['qrUrl'] ?? null,
                    'signed_date' => $item['signedDate'] ?? null,
                    'status' => $mapped,
                    'mseller_status' => $rawStatus ?: null,
                    'last_error' => $item['errorMessage'] ?? null,
                ]);
                $virtualDoc->created_at = ! empty($item['createdAt']) ? Carbon::parse($item['createdAt']) : now();
                $virtualDoc->setAttribute('is_remote_only', true);
                $virtualDoc->setAttribute('has_remote_xml', (bool) ($item['hasSignedXml'] ?? false));
                $merged[] = $virtualDoc;
            }

            $recentEcfs = collect($merged)->take(30)->values();
        }

        $certSubject = (string) ($company->ecf_certificate_subject ?? '');
        $preProdChecklist = [
            'cert_uploaded' => $company->hasActiveCertificate(),
            'cert_official' => $company->hasActiveCertificate()
                && ! str_contains(mb_strtolower($certSubject), 'teste')
                && ! str_contains(mb_strtolower($certSubject), 'prueba'),
            'prod_api_key' => filled($company->activeMsellerApiKey('eCF')),
            'active_sequences' => \App\Models\FiscalAuthorization::query()
                ->where('company_id', $company->id)
                ->where('active', true)
                ->whereRaw('used_count < (authorized_to - authorized_from + 1)')
                ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))
                ->count(),
            'env_is_prod' => $company->activeMsellerEnvironment() === 'eCF',
            'cert_stage_prod' => $company->ecf_certification_status === 'production',
            'engine_online' => ! empty($engineSummary['ok']),
        ];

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
            'ecfStats' => $ecfStats,
            'recentEcfs' => $recentEcfs,
            'selectedEcfEnv' => $selectedEcfEnv,
            'envCounts' => $envCounts,
            'engineSummary' => $engineSummary,
            'preProdChecklist' => $preProdChecklist,
            'preview' => null,
        ];
    }

    public function reconcileDgii(Request $request, Company $company, EcfReconciliationService $reconciler, AuditService $audit)
    {
        $data = $request->validate([
            'environment' => ['nullable', 'in:eCF,CerteCF,TesteCF,all'],
            'batch_size' => ['nullable', 'integer', 'min:1', 'max:100'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $env = $data['environment'] ?? 'eCF';
        $result = $reconciler->reconcileBatch(
            $company,
            $env,
            (int) ($data['batch_size'] ?? 25),
            ['received', 'queued', 'sending'],
            (int) ($data['after_id'] ?? 0)
        );

        $audit->record($request, 'ecf_dgii_reconciled', 'company', $company, [
            'environment' => $env,
            'processed' => $result['processed'],
            'accepted' => $result['accepted'],
            'accepted_conditional' => $result['accepted_conditional'],
            'rejected' => $result['rejected'],
            'not_found' => $result['not_found'],
            'still_pending' => $result['still_pending'],
        ]);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back()->with('status', "Conciliación DGII ({$env}): {$result['processed']} procesados ({$result['accepted']} aceptados, {$result['not_found']} no encontrados, {$result['rejected']} rechazados).");
    }
}
