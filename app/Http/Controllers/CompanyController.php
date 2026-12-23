<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FiscalAuthorization;
use App\Models\InvoiceTemplate;
use App\Models\EcfDocument;
use App\Models\EcfSequenceVoid;
use App\Models\Invoice;
use App\Jobs\SyncPendingEcfBatchJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\UniqueConstraintViolationException;
use App\Services\SecureUploadService;
use App\Services\AuditService;
use App\Services\EcfPayloadBuilder;
use App\Services\EcfReconciliationService;
use App\Services\MSellerEcfService;
use App\Services\MonthlyInvoiceAutoSendService;
use App\Services\RncLookupService;
use App\Services\ZarelaFactEcfService;
use Illuminate\Support\Facades\DB;
use Throwable;

class CompanyController extends Controller
{
    public function index(Request $request, \App\Services\LicenseService $licenseService, MSellerEcfService $mseller)
    {
        $company = Company::with(['fiscalAuthorizations', 'invoiceTemplates', 'selectedInvoiceTemplate'])
            ->findOrFail($request->user()->company_id);

        $fiscalUsage = $licenseService->getFiscalInvoiceUsage($company);

        $ecfDocuments = EcfDocument::with('invoice')
            ->where('company_id', $company->id)
            ->latest()
            ->limit(15)
            ->get();
        $ecfStatsQuery = EcfDocument::query()->where('company_id', $company->id);
        $ecfStats = [
            'total' => (clone $ecfStatsQuery)->count(),
            'accepted' => (clone $ecfStatsQuery)->whereIn('status', ['accepted', 'accepted_conditional'])->count(),
            'pending' => (clone $ecfStatsQuery)->whereIn('status', ['queued', 'sending', 'received'])->count(),
            'not_found' => (clone $ecfStatsQuery)->where('status', 'not_found')->count(),
            'rejected' => (clone $ecfStatsQuery)->whereIn('status', ['rejected', 'error'])->count(),
        ];
        $ecfProvider = (string) config('services.zarelafact.provider', 'zarelafact');
        $isZarelaFact = $ecfProvider === 'zarelafact';

        if ($isZarelaFact) {
            $ecfProviderName = 'ZarelaFact';
            $externalTenantId = $company->ensureExternalTenantId();
            $fiscalAccountId = $company->zarelafact_fiscal_account_id ?: config('services.zarelafact.fiscal_account_id');
            $ecfConfigured = filled(config('services.zarelafact.partner_key')) && filled($fiscalAccountId);
            $ecfEnabled = (bool) config('services.zarelafact.enabled', false);
            $ecfEnvironment = (string) config('services.zarelafact.environment', 'testecf');
            $ecfValidateBeforeSend = (bool) config('services.zarelafact.validate_before_send', true);
            $ecfExtraInfo = [
                'Cuenta fiscal' => $fiscalAccountId ?: 'Pendiente de vinculación',
                'ID del cliente' => $externalTenantId,
                'Estado producción' => ucfirst((string) ($company->zarelafact_production_state ?: 'inactive')),
            ];
        } else {
            $ecfProviderName = $company->ecfEngineLabel();
            $ecfConfigured = $mseller->isConfigured($company);
            $ecfEnabled = $mseller->enabled($company);
            $ecfEnvironment = $company->activeMsellerEnvironment();
            $ecfValidateBeforeSend = $mseller->shouldValidateBeforeSend();
            $certLabels = [
                'not_started' => 'Pendiente de postulación',
                'pending' => 'Pendiente de postulación',
                'postulacion' => 'En postulación OFV',
                'set_pruebas' => 'Set de pruebas / CerteCF',
                'declaracion_jurada' => 'Declaración jurada pendiente',
                'certified' => 'Emisor electrónico certificado',
                'production' => 'Emisor electrónico certificado',
            ];
            $contingencyLabels = [
                'none' => 'Operación normal',
                'connectivity_72h' => 'Conectividad (72h)',
                'serie_b_15d' => 'Serie B (15 días)',
            ];
            $ecfExtraInfo = [
                'Certificación DGII' => $certLabels[$company->ecf_certification_status ?? 'pending'] ?? ($company->ecf_certification_status ?: 'Pendiente'),
                'Contingencia' => $contingencyLabels[$company->contingency_mode ?? 'none'] ?? 'Normal',
            ];
        }

        $ecfStatus = ! $ecfEnabled
            ? 'Desactivado'
            : ($ecfConfigured ? 'Listo para probar' : 'Pendiente de credenciales');

        $msellerConfigured = $ecfConfigured;
        $msellerStatus = $ecfStatus;

        $defaults = [
            ['code' => 'a4_classic', 'name' => 'A4 clásica', 'description' => 'Diseño tradicional y claro para impresión láser.', 'primary_color' => '#111827', 'accent_color' => '#2563eb'],
            ['code' => 'compact', 'name' => 'A4 compacta', 'description' => 'Formato limpio de una página con información esencial.', 'primary_color' => '#0f766e', 'accent_color' => '#14b8a6'],
            ['code' => 'corporate', 'name' => 'A4 corporativa', 'description' => 'Presentación amplia para clientes empresariales y crédito.', 'primary_color' => '#7f1d1d', 'accent_color' => '#dc2626'],
        ];

        foreach ($defaults as $default) {
            $template = InvoiceTemplate::firstOrCreate(
                ['company_id' => $company->id, 'code' => $default['code']],
                $default + ['paper_size' => 'A4', 'show_qr' => true, 'show_tax_breakdown' => true]
            );

            if (! $template->primary_color || ! $template->accent_color) {
                $template->update([
                    'primary_color' => $template->primary_color ?: $default['primary_color'],
                    'accent_color' => $template->accent_color ?: $default['accent_color'],
                ]);
            }
        }

        $company->load(['invoiceTemplates', 'selectedInvoiceTemplate']);
        $templates = $company->invoiceTemplates;

        if (! $company->selected_invoice_template_id && $templates->isNotEmpty()) {
            $company->update(['selected_invoice_template_id' => $templates->first()->id]);
            $company->setRelation('selectedInvoiceTemplate', $templates->first());
        }

        $templateData = $templates->map(function (InvoiceTemplate $template): array {
            return [
                'id' => $template->id,
                'code' => $template->code,
                'name' => $template->name,
                'description' => $template->description,
                'paper_size' => $template->paper_size ?: 'A4',
                'primary_color' => $template->primary_color ?: '#111827',
                'accent_color' => $template->accent_color ?: '#2563eb',
                'footer_text' => $template->footer_text,
                'show_qr' => (bool) $template->show_qr,
                'show_tax_breakdown' => (bool) $template->show_tax_breakdown,
            ];
        })->values();

        return view('company.index', compact(
            'company',
            'templates',
            'templateData',
            'ecfDocuments',
            'isZarelaFact',
            'msellerConfigured',
            'msellerStatus',
            'ecfProviderName',
            'ecfConfigured',
            'ecfEnabled',
            'ecfEnvironment',
            'ecfValidateBeforeSend',
            'ecfStatus',
            'ecfExtraInfo',
            'fiscalUsage',
            'ecfStats'
        ));
    }

    public function lookupRnc(Request $request, RncLookupService $lookup)
    {
        abort_unless($request->user()->can('company.view'), 403);
        $request->validate([
            'rnc' => ['required', 'string', 'max:30'],
        ]);

        $rawRnc = preg_replace('/\D/', '', (string) $request->rnc);
        if (strlen($rawRnc) !== 9 && strlen($rawRnc) !== 11) {
            throw ValidationException::withMessages([
                'rnc' => 'El RNC debe tener 9 dígitos o la Cédula 11 dígitos.',
            ]);
        }

        try {
            $official = $lookup->consult($rawRnc);

            return response()->json([
                'success' => true,
                'ok' => true,
                'rnc' => $official['tax_id'] ?? $rawRnc,
                'legal_name' => $official['legal_name'],
                'trade_name' => $official['trade_name'],
                'status' => $official['tax_status'],
                'tax_status' => $official['tax_status'],
                'economic_activity' => $official['economic_activity'],
                'payment_regime' => $official['payment_regime'],
                'address' => $official['address'] ?? null,
                'data' => $official,
            ]);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'RNC no encontrado en la DGII.';

            return response()->json([
                'success' => false,
                'ok' => false,
                'message' => $message,
                'errors' => $e->errors(),
            ], 422);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'ok' => false,
                'message' => 'Error al consultar el servicio de RNC: '.$e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, SecureUploadService $uploads, AuditService $audit, RncLookupService $lookup)
    {
        abort_unless($request->user()->can('company.update'), 403);
        $company = Company::findOrFail($request->user()->company_id);
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:180'],
            'trade_name' => ['nullable', 'string', 'max:180'],
            'tax_id' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'backup_email' => ['nullable', 'email', 'max:255'],
            'auto_email_invoices' => ['nullable', 'boolean'],
            'auto_email_attach_xml' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ]);
        $data['backup_email'] = filled($data['backup_email'] ?? null) ? trim((string) $data['backup_email']) : null;
        $data['auto_email_invoices'] = $request->boolean('auto_email_invoices');
        $data['auto_email_attach_xml'] = $request->boolean('auto_email_attach_xml');

        if (filled($data['tax_id'] ?? null)) {
            $normalizedRnc = RncLookupService::normalize((string) $data['tax_id']);

            if ($company->isElectronicIssuerInProduction() && filled($company->tax_id) && RncLookupService::normalize((string) $company->tax_id) !== $normalizedRnc) {
                throw ValidationException::withMessages([
                    'tax_id' => 'No se puede modificar el RNC de una empresa ya autorizada en producción ante la DGII. Contacte al administrador Master.',
                ]);
            }

            // Validación estricta con el padrón oficial de la DGII (MegaPlus)
            $official = $lookup->consult($normalizedRnc);
            $data['legal_name'] = $official['legal_name']; // Integridad legal: siempre el nombre registrado en DGII
            $data['tax_id'] = $normalizedRnc;
            $data['tax_verified_at'] = now();
            $data['tax_status'] = $official['tax_status'];
            $data['tax_verification_hash'] = $official['verification_hash'];
            $data['economic_activity'] = $official['economic_activity'];
            $data['payment_regime'] = $official['payment_regime'];

            if (blank($data['trade_name'] ?? null) && filled($official['trade_name'])) {
                $data['trade_name'] = $official['trade_name'];
            }
            if (blank($data['address'] ?? null) && filled($official['address'])) {
                $data['address'] = $official['address'];
            }
        }

        if ($request->hasFile('logo')) {
            $stored = $uploads->store($request->file('logo'), 'company', false);
            $data['logo_path'] = $stored['path'];
        }

        unset($data['logo']);
        $oldLogo = $company->logo_path;
        $before = $company->only([
            'legal_name',
            'trade_name',
            'tax_id',
            'phone',
            'email',
            'backup_email',
            'auto_email_invoices',
            'auto_email_attach_xml',
            'address',
            'logo_path',
        ]);
        try {
            $company->update($data);
        } catch (Throwable $exception) {
            if (isset($stored)) Storage::disk('local')->delete($stored['path']);
            throw $exception;
        }
        if (filled($data['backup_email'] ?? null)) {
            app(MonthlyInvoiceAutoSendService::class)->rememberRecipients(
                company: $company,
                emails: [(string) $data['backup_email']],
                userId: $request->user()?->id,
                source: 'company_settings',
                markSentNow: false,
                label: 'Correo de respaldo principal'
            );
        }
        if (isset($stored) && $oldLogo) Storage::disk('local')->delete($oldLogo);
        $audit->record($request, 'updated', 'company', $company, [
            'before' => $before,
            'after' => $company->only(array_keys($before)),
        ]);

        return back()->with('status', 'Información de empresa actualizada y verificada con la DGII.');
    }

    public function uploadCertificate(Request $request, MSellerEcfService $mseller, AuditService $audit)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        $request->validate([
            'certificate_file' => ['required', 'file', 'max:10240'],
            'certificate_password' => ['required', 'string'],
        ], [
            'certificate_file.required' => 'Seleccione el archivo .p12 o .pfx de su certificado digital.',
            'certificate_password.required' => 'Introduzca la contraseña privada del certificado digital.',
        ]);

        $result = $mseller->uploadCertificate(
            $company,
            $request->file('certificate_file'),
            (string) $request->certificate_password
        );

        $audit->record($request, 'uploaded_certificate', 'company', $company, [
            'subject' => $result['subject'],
            'expires_at' => $result['expires_at']->toDateString(),
            'fingerprint' => $result['fingerprint'],
        ]);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $result['message'],
                'data' => [
                    'subject' => $result['subject'],
                    'expires_at' => $result['expires_at']->format('d/m/Y'),
                    'days_remaining' => (int) now()->diffInDays($result['expires_at'], false),
                ],
            ]);
        }

        return back()->with('status', $result['message']);
    }

    public function storeFiscal(Request $request, SecureUploadService $uploads, AuditService $audit)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $data = $this->fiscalData($request);
        $data['company_id'] = $request->user()->company_id;

        if ($request->hasFile('document')) {
            $data['document_path'] = $uploads->store($request->file('document'), 'fiscal-authorizations')['path'];
        }

        unset($data['document']);
        try {
            $authorization = FiscalAuthorization::create($data);
        } catch (UniqueConstraintViolationException $exception) {
            if (isset($data['document_path'])) Storage::disk('local')->delete($data['document_path']);
            throw ValidationException::withMessages([
                'series' => 'Ya existe una autorización registrada para este tipo de comprobante y serie en su empresa. Utilice la opción "Editar" en la lista de comprobantes para modificar sus rangos o extender su vigencia.',
            ]);
        } catch (Throwable $exception) {
            if (isset($data['document_path'])) Storage::disk('local')->delete($data['document_path']);
            throw $exception;
        }
        $audit->record($request, 'created', 'fiscal_authorizations', $authorization, $authorization->only([
            'document_type', 'series', 'authorized_from', 'authorized_to', 'valid_until',
        ]));

        return back()->with('status', 'Autorización fiscal registrada.');
    }

    public function updateFiscal(Request $request, FiscalAuthorization $authorization, SecureUploadService $uploads, AuditService $audit)
    {
        abort_unless($authorization->company_id === $request->user()->company_id, 403);
        if ($authorization->used_count > 0) {
            $this->requireAdminPassword($request);
        }

        $data = $this->fiscalData($request, $authorization);
        if ($request->hasFile('document')) {
            $stored = $uploads->store($request->file('document'), 'fiscal-authorizations');
            $oldPath = $authorization->document_path;
            $data['document_path'] = $stored['path'];
        }

        unset($data['document'], $data['admin_password']);
        $before = $authorization->only(['document_type', 'series', 'authorized_from', 'authorized_to', 'registered_at', 'valid_until', 'active']);
        try {
            $authorization->update($data);
        } catch (UniqueConstraintViolationException $exception) {
            if (isset($stored)) Storage::disk('local')->delete($stored['path']);
            throw ValidationException::withMessages([
                'series' => 'Ya existe otra autorización con este tipo de comprobante y serie.',
            ]);
        } catch (Throwable $exception) {
            if (isset($stored)) Storage::disk('local')->delete($stored['path']);
            throw $exception;
        }
        if (isset($stored) && $oldPath) Storage::disk('local')->delete($oldPath);
        $audit->record($request, 'updated', 'fiscal_authorizations', $authorization, [
            'before' => $before,
            'after' => $authorization->only(array_keys($before)),
        ]);

        return back()->with('status', 'Comprobante fiscal actualizado.');
    }

    public function deleteFiscal(Request $request, FiscalAuthorization $authorization, AuditService $audit)
    {
        abort_unless($authorization->company_id === $request->user()->company_id, 403);
        if ($authorization->used_count > 0) {
            $this->requireAdminPassword($request);
        }
        $documentPath = $authorization->document_path;
        DB::transaction(function () use ($request, $authorization, $audit): void {
            $audit->record($request, 'deleted', 'fiscal_authorizations', $authorization, $authorization->only([
                'document_type', 'series', 'authorized_from', 'authorized_to', 'used_count', 'valid_until',
            ]));
            $authorization->delete();
        });
        if ($documentPath) Storage::disk('local')->delete($documentPath);

        return back()->with('status', 'Comprobante fiscal eliminado.');
    }

    public function toggleFiscal(Request $request, FiscalAuthorization $authorization, AuditService $audit)
    {
        abort_unless($authorization->company_id === $request->user()->company_id, 403);
        $authorization->update(['active' => ! $authorization->active]);
        $audit->record($request, $authorization->active ? 'activated' : 'deactivated', 'fiscal_authorizations', $authorization);

        return back()->with('status', $authorization->active ? 'Comprobante activado.' : 'Comprobante desactivado.');
    }

    public function selectTemplate(Request $request, InvoiceTemplate $template, AuditService $audit)
    {
        abort_unless($template->company_id === $request->user()->company_id, 403);
        Company::whereKey($request->user()->company_id)->update(['selected_invoice_template_id' => $template->id]);
        $audit->record($request, 'template_selected', 'company', $template, ['template_code' => $template->code]);

        return back()->with('status', 'Plantilla seleccionada para las próximas facturas.');
    }

    public function updateTemplate(Request $request, InvoiceTemplate $template, AuditService $audit)
    {
        abort_unless($template->company_id === $request->user()->company_id, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:255'],
            'paper_size' => ['required', 'in:A4,LETTER,LASER_80MM'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $data['show_qr'] = $request->boolean('show_qr');
        $data['show_tax_breakdown'] = $request->boolean('show_tax_breakdown');
        $before = $template->only(array_keys($data));
        $template->update($data);
        $audit->record($request, 'template_updated', 'company', $template, [
            'before' => $before,
            'after' => $template->only(array_keys($data)),
        ]);

        return back()->with('status', 'Plantilla actualizada correctamente.');
    }

    public function logo(Request $request)
    {
        $company = Company::findOrFail($request->user()->company_id);
        abort_unless($company->logo_path, 404);
        abort_unless(str_starts_with($company->logo_path, 'company/'), 404);
        abort_unless(Storage::disk('local')->exists($company->logo_path), 404);

        $response = response()->file(Storage::disk('local')->path($company->logo_path), [
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, max-age=300, must-revalidate');

        return $response;
    }

    private function fiscalData(Request $request, ?FiscalAuthorization $authorization = null): array
    {
        $companyId = $request->user()->company_id;
        $documentType = $request->input('document_type');

        $data = $request->validate([
            'document_type' => ['required', 'in:E31,E32,E33,E34,E41,E43,E44,E45,E46,E47,B01,B02,B04,B14,B15'],
            'series' => [
                'required',
                'string',
                'max:20',
                Rule::unique('fiscal_authorizations')
                    ->where(fn ($q) => $q->where('company_id', $companyId)->where('document_type', $documentType))
                    ->ignore($authorization?->id),
            ],
            'authorized_from' => ['required', 'integer', 'min:1'],
            'authorized_to' => ['required', 'integer', 'min:1'],
            'registered_at' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:registered_at'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'series.unique' => 'Ya existe una autorización registrada para este tipo de comprobante y serie en su empresa. Utilice la opción "Editar" en la lista para modificar sus rangos o extender su vigencia.',
            'authorized_to.min' => 'El número final debe ser mayor que cero.',
            'valid_until.after_or_equal' => 'La fecha de vencimiento debe ser igual o posterior a la fecha de registro.',
        ]);

        if ((int) $request->authorized_to < (int) $request->authorized_from) {
            throw ValidationException::withMessages(['authorized_to' => 'El número final debe ser mayor o igual al inicial.']);
        }

        if ($authorization && $authorization->used_count > 0) {
            $minAuthorizedTo = (int) $authorization->authorized_from + (int) $authorization->used_count - 1;
            if ((int) $request->authorized_to < $minAuthorizedTo) {
                throw ValidationException::withMessages([
                    'authorized_to' => "No puede reducir el rango por debajo de {$minAuthorizedTo}, ya que se han emitido {$authorization->used_count} comprobante(s).",
                ]);
            }
        }

        return $data;
    }

    private function requireAdminPassword(Request $request): void
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $request->validate(['admin_password' => ['required', 'string']], ['admin_password.required' => 'Confirme la contraseña administrativa para autorizar el cambio.']);
        if (! Hash::check($request->admin_password, $request->user()->password)) {
            throw ValidationException::withMessages(['admin_password' => 'Contraseña administrativa incorrecta.']);
        }
    }

    public function provisionZarelaFact(Request $request, ZarelaFactEcfService $zarelaFact, AuditService $audit)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        try {
            $result = $zarelaFact->provisionAccount($company);
            $company->refresh();

            $audit->record($request, 'ecf_provision', 'company', $company, [
                'fiscal_account_id' => $company->zarelafact_fiscal_account_id,
                'external_tenant_id' => $company->external_tenant_id,
            ]);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'fiscal_account_id' => $company->zarelafact_fiscal_account_id,
                    'external_tenant_id' => $company->external_tenant_id,
                    'message' => 'Cuenta fiscal vinculada exitosamente con ZarelaFact.',
                ]);
            }

            return back()->with('status', 'Cuenta fiscal vinculada exitosamente con ZarelaFact.');
        } catch (Throwable $e) {
            $message = ($e instanceof ValidationException)
                ? ($e->validator->errors()->first() ?: $e->getMessage())
                : $e->getMessage();

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 422);
            }

            return back()->withErrors(['ecf' => $message]);
        }
    }

    public function certificateSessionZarelaFact(Request $request, ZarelaFactEcfService $zarelaFact)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        try {
            $session = $zarelaFact->createCertificateUploadSession($company);
            return response()->json($session);
        } catch (Throwable $e) {
            $message = ($e instanceof ValidationException)
                ? ($e->validator->errors()->first() ?: $e->getMessage())
                : $e->getMessage();

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }
    }

    public function certificationSessionZarelaFact(Request $request, ZarelaFactEcfService $zarelaFact)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        try {
            $session = $zarelaFact->createCertificationSession($company);
            return response()->json($session);
        } catch (Throwable $e) {
            $message = ($e instanceof ValidationException)
                ? ($e->validator->errors()->first() ?: $e->getMessage())
                : $e->getMessage();

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }
    }

    public function productionStateZarelaFact(Request $request, ZarelaFactEcfService $zarelaFact)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        try {
            $state = $zarelaFact->getProductionState($company);
            $company->refresh();

            return response()->json([
                'state' => $company->zarelafact_production_state,
                'details' => $state,
            ]);
        } catch (Throwable $e) {
            $message = ($e instanceof ValidationException)
                ? ($e->validator->errors()->first() ?: $e->getMessage())
                : $e->getMessage();

            return response()->json([
                'state' => $company->zarelafact_production_state ?: 'inactive',
                'error' => $message,
                'message' => $message,
            ], 422);
        }
    }

    public function testMsellerConnection(Request $request, MSellerEcfService $mseller)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        try {
            $result = $mseller->testConnection($company);
        } catch (ValidationException $e) {
            $result = ['ok' => false, 'message' => $e->validator->errors()->first() ?: $e->getMessage()];
        } catch (Throwable $e) {
            $result = ['ok' => false, 'message' => $e->getMessage()];
        }

        if ($request->wantsJson()) {
            return response()->json($result, $result['ok'] ? 200 : 422);
        }

        return $result['ok']
            ? back()->with('status', $result['message'])
            : back()->withErrors(['ecf' => $result['message']]);
    }

    public function sendMsellerTestInvoice(Request $request, MSellerEcfService $mseller, EcfPayloadBuilder $builder, AuditService $audit)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        if (! $mseller->enabled($company) || ! $mseller->isConfigured($company)) {
            $msg = 'Las credenciales de '.$company->ecfEngineLabel().' aún no están activas para esta empresa.';
            return $request->wantsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->withErrors(['ecf' => $msg]);
        }

        $rnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?? '';
        if (! in_array(strlen($rnc), [9, 11], true)) {
            $msg = 'Registre un RNC válido (9 u 11 dígitos) en Datos de la empresa antes de probar e-CF.';
            return $request->wantsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->withErrors(['ecf' => $msg]);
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

            $audit->record($request, 'mseller_test_invoice_validated', 'company', $company, [
                'environment' => $company->activeMsellerEnvironment(),
                'engine' => $company->ecfEngineLabel(),
            ]);

            $secInfo = filled($validation['securityCode'] ?? null)
                ? ' · Código de Seguridad: '.$validation['securityCode']
                : '';

            $msg = 'Esquema y firma e-CF E32 validados exitosamente contra '.$company->ecfEngineLabel().' ['.$company->resolvedEcfBaseUrl().' · '.$company->activeMsellerEnvironment().']'.$secInfo.'.';
            return $request->wantsJson()
                ? response()->json(['ok' => true, 'message' => $msg, 'details' => $validation])
                : back()->with('status', $msg);
        } catch (ValidationException $e) {
            $msg = $e->validator->errors()->first() ?: $e->getMessage();

            return $request->wantsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->withErrors(['ecf' => $msg]);
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'CERTIFICATE_NOT_CONFIGURED')) {
                $msg = 'Falta certificado digital (.p12): suba su certificado tributario directamente en '.$company->ecfEngineLabel().'.';
            }

            return $request->wantsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 422)
                : back()->withErrors(['ecf' => $msg]);
        }
    }

    public function syncMsellerPending(Request $request)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        SyncPendingEcfBatchJob::dispatchSync((int) $request->user()->company_id);

        return back()->with('status', 'Sincronización por lotes de estados e-CF completada.');
    }

    public function updateContingencyMode(Request $request, AuditService $audit)
    {
        $this->requireAdminPassword($request);
        $company = Company::findOrFail($request->user()->company_id);

        $data = $request->validate([
            'contingency_mode' => ['required', 'in:none,connectivity_72h,serie_b_15d'],
            'reason' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $before = $company->contingency_mode;
        $company->update([
            'contingency_mode' => $data['contingency_mode'],
            'contingency_started_at' => $data['contingency_mode'] === 'none' ? null : ($company->contingency_started_at ?? now()),
            'contingency_notes' => $data['contingency_mode'] === 'none' ? null : $data['reason'],
        ]);

        $audit->record($request, 'ecf_contingency_updated', 'company', $company, [
            'before' => $before,
            'after' => $data['contingency_mode'],
            'reason' => $data['reason'],
        ]);

        return back()->with('status', 'Modo de contingencia fiscal actualizado correctamente.');
    }

    public function reconcileDgii(Request $request, EcfReconciliationService $reconciler, AuditService $audit)
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $company = Company::findOrFail($request->user()->company_id);

        $data = $request->validate([
            'environment' => ['nullable', 'in:eCF,CerteCF,TesteCF,all'],
            'batch_size' => ['nullable', 'integer', 'min:1', 'max:100'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $env = $data['environment'] ?? $company->activeMsellerEnvironment();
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

        return back()->with('status', "Conciliación DGII completada: {$result['processed']} procesados ({$result['accepted']} aceptados, {$result['not_found']} no encontrados, {$result['rejected']} rechazados).");
    }
}
