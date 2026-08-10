<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FiscalAuthorization;
use App\Models\InvoiceTemplate;
use App\Models\EcfDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Services\SecureUploadService;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Throwable;

class CompanyController extends Controller
{
    public function index(Request $request)
    {
        $company = Company::with(['fiscalAuthorizations', 'invoiceTemplates', 'selectedInvoiceTemplate'])
            ->findOrFail($request->user()->company_id);

        $ecfDocuments = EcfDocument::with('invoice')
            ->whereHas('invoice', fn ($query) => $query->where('company_id', $company->id))
            ->latest()
            ->limit(10)
            ->get();
        $msellerConfigured = filled(config('services.mseller.email'))
            && filled(config('services.mseller.password'))
            && filled(config('services.mseller.api_key'));
        $msellerStatus = ! config('services.mseller.enabled')
            ? 'Desactivado'
            : ($msellerConfigured ? 'Listo para probar' : 'Pendiente de credenciales');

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

        return view('company.index', compact('company', 'templates', 'templateData', 'ecfDocuments', 'msellerConfigured', 'msellerStatus'));
    }

    public function update(Request $request, SecureUploadService $uploads, AuditService $audit)
    {
        abort_unless($request->user()->can('company.update'), 403);
        $company = Company::findOrFail($request->user()->company_id);
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:180'],
            'trade_name' => ['nullable', 'string', 'max:180'],
            'tax_id' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'address' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ]);

        if ($request->hasFile('logo')) {
            $stored = $uploads->store($request->file('logo'), 'company', false);
            $data['logo_path'] = $stored['path'];
        }

        unset($data['logo']);
        $oldLogo = $company->logo_path;
        $before = $company->only(['legal_name', 'trade_name', 'tax_id', 'phone', 'email', 'address', 'logo_path']);
        try {
            $company->update($data);
        } catch (Throwable $exception) {
            if (isset($stored)) Storage::disk('local')->delete($stored['path']);
            throw $exception;
        }
        if (isset($stored) && $oldLogo) Storage::disk('local')->delete($oldLogo);
        $audit->record($request, 'updated', 'company', $company, [
            'before' => $before,
            'after' => $company->only(array_keys($before)),
        ]);

        return back()->with('status', 'Información de empresa actualizada.');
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
        $data = $request->validate([
            'document_type' => ['required', 'in:E31,E32,E33,E34,B15,E45'],
            'series' => ['required', 'string', 'max:20'],
            'authorized_from' => ['required', 'integer', 'min:1'],
            'authorized_to' => ['required', 'integer', 'min:1'],
            'registered_at' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:registered_at'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'authorized_to.min' => 'El número final debe ser mayor que cero.',
            'valid_until.after_or_equal' => 'La fecha de vencimiento debe ser igual o posterior a la fecha de registro.',
        ]);

        if ((int) $request->authorized_to < (int) $request->authorized_from) {
            throw ValidationException::withMessages(['authorized_to' => 'El número final debe ser mayor o igual al inicial.']);
        }

        return $data;
    }

    private function requireAdminPassword(Request $request): void
    {
        abort_unless($request->user()->can('company.fiscal_manage'), 403);
        $request->validate(['admin_password' => ['required', 'string']], ['admin_password.required' => 'Confirme la contraseña administrativa.']);
        abort_unless(Hash::check($request->admin_password, $request->user()->password), 403, 'Contraseña administrativa incorrecta.');
    }
}
