<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EcfSequenceVoid;
use App\Models\FiscalAuthorization;
use App\Models\Invoice;
use App\Models\SaleVoidRequest;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\MSellerEcfService;
use App\Services\RncLookupService;
use App\Services\SaleVoidAuthorizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class InvoiceControlController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('invoice_control.view'), 403);
        $user = $request->user();
        $isAdministrator = $user->can('invoice_control.authorize');
        $company = Company::findOrFail($user->company_id);

        $voidRequests = SaleVoidRequest::with(['sale.invoice', 'sale.dispenser', 'requester', 'reviewer'])
            ->where('station_id', $user->station_id)
            ->when(! $isAdministrator, fn ($query) => $query->where('requested_by', $user->id))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('requested_at')
            ->limit(100)
            ->get();

        $stats = [
            'pending' => $voidRequests->where('status', 'pending')->count(),
            'approved' => $voidRequests->where('status', 'approved')->count(),
            'rejected' => $voidRequests->where('status', 'rejected')->count(),
        ];

        $adminAuthorizations = FiscalAuthorization::query()
            ->where('company_id', $company->id)
            ->where('active', true)
            ->whereIn('document_type', ['E33', 'E34', 'E41', 'E43', 'E47', 'B04'])
            ->whereRaw('used_count < (authorized_to - authorized_from + 1)')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))
            ->orderBy('document_type')
            ->get();

        $ecfAuthorizations = FiscalAuthorization::query()
            ->where('company_id', $company->id)
            ->where('document_type', 'like', 'E%')
            ->orderBy('document_type')
            ->get();

        $recentAdminInvoices = Invoice::with(['ecfDocument', 'referencedInvoice'])
            ->where('company_id', $company->id)
            ->whereIn('document_type', ['E33', 'E34', 'E41', 'E43', 'E47', 'B04'])
            ->latest('issued_at')
            ->limit(20)
            ->get();

        $recentInvoicesForReference = Invoice::query()
            ->where('company_id', $company->id)
            ->whereIn('document_type', ['E31', 'E32', 'E44', 'E45', 'E46', 'B01', 'B02', 'B14', 'B15'])
            ->latest('issued_at')
            ->limit(50)
            ->get();

        $selectedRefInvoice = null;
        if ($request->filled('ref_invoice')) {
            $selectedRefInvoice = Invoice::query()
                ->where('company_id', $company->id)
                ->whereKey((int) $request->input('ref_invoice'))
                ->first();
        }

        $recentSequenceVoids = EcfSequenceVoid::with('creator')
            ->where('company_id', $company->id)
            ->latest()
            ->limit(15)
            ->get();

        return view('invoice-control.index', compact(
            'company',
            'isAdministrator',
            'voidRequests',
            'stats',
            'adminAuthorizations',
            'ecfAuthorizations',
            'recentAdminInvoices',
            'recentInvoicesForReference',
            'selectedRefInvoice',
            'recentSequenceVoids',
        ));
    }

    public function approve(Request $request, SaleVoidRequest $authorization, SaleVoidAuthorizationService $service, AuditService $audit)
    {
        $data = $request->validate(['admin_password' => ['required', 'string'], 'review_notes' => ['nullable', 'string', 'max:255']]);
        [$sale, $authorization] = $service->approveFromControl($authorization, $request->user(), $data['admin_password'], $data['review_notes'] ?? null);
        $audit->record($request, 'void_approved', 'sales', $sale, ['authorization_id' => $authorization->id, 'requested_by' => $authorization->requested_by, 'approved_by' => $request->user()->id, 'method' => 'invoice_control']);

        return back()->with('status', "Anulación de {$sale->sale_number} autorizada y ejecutada.");
    }

    public function reject(Request $request, SaleVoidRequest $authorization, SaleVoidAuthorizationService $service, AuditService $audit)
    {
        $data = $request->validate(['admin_password' => ['required', 'string'], 'review_notes' => ['required', 'string', 'min:5', 'max:255']]);
        $authorization = $service->rejectFromControl($authorization, $request->user(), $data['admin_password'], $data['review_notes']);
        $audit->record($request, 'void_rejected', 'sales', $authorization, ['sale_id' => $authorization->sale_id, 'requested_by' => $authorization->requested_by, 'rejected_by' => $request->user()->id]);

        return back()->with('status', 'Solicitud de anulación rechazada y registrada.');
    }

    public function storeAdministrativeEcf(Request $request, InvoiceService $invoices, AuditService $audit)
    {
        abort_unless($request->user()->can('invoice_control.authorize'), 403);
        $user = $request->user();

        $data = $request->validate([
            'admin_password' => ['required', 'string'],
            'document_type' => ['required', Rule::in(['E33', 'E34', 'E41', 'E43', 'E47', 'B04'])],
            'referenced_invoice_id' => ['nullable', 'integer'],
            'referenced_ncf' => ['nullable', 'string', 'max:19'],
            'modification_code' => ['nullable', 'integer', 'in:1,2,3,4,5'],
            'modification_reason' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:180'],
            'customer_tax_id' => ['nullable', 'string', 'max:30'],
            'foreign_tax_id' => ['nullable', 'string', 'max:30'],
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999.9999'],
            'unit_price' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'tax_rate' => ['required', 'numeric', 'in:0,16,18'],
            'indicador_bien_servicio' => ['required', 'integer', 'in:1,2'],
            'itbis_withheld' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'isr_withheld' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'isr_retention_type' => ['nullable', 'integer', 'in:1,2,3,4,5,6,7,8,9'],
            'payment_condition' => ['nullable', Rule::in(['cash', 'credit'])],
        ]);

        if (! Hash::check((string) $data['admin_password'], $user->password)) {
            throw ValidationException::withMessages(['admin_password' => 'La contraseña administrativa no es válida.']);
        }

        $docType = (string) $data['document_type'];
        $referencedInvoice = null;
        if (in_array($docType, ['E33', 'E34', 'B04'], true)) {
            if (! empty($data['referenced_invoice_id'])) {
                $referencedInvoice = Invoice::query()
                    ->where('company_id', $user->company_id)
                    ->whereKey((int) $data['referenced_invoice_id'])
                    ->first();
            } elseif (! empty($data['referenced_ncf'])) {
                $referencedInvoice = Invoice::query()
                    ->where('company_id', $user->company_id)
                    ->where('ncf', strtoupper(trim((string) $data['referenced_ncf'])))
                    ->first();
            }

            if (! $referencedInvoice) {
                throw ValidationException::withMessages([
                    'referenced_invoice_id' => 'Seleccione o escriba el NCF/e-NCF válido de la factura original de esta empresa.',
                ]);
            }
        }

        $qty = round((float) $data['quantity'], 4);
        $unitPrice = round((float) $data['unit_price'], 4);
        $taxRate = round((float) $data['tax_rate'], 2);
        $subtotal = round($qty * $unitPrice, 2);
        $tax = round($subtotal * ($taxRate / 100), 2);
        $total = round($subtotal + $tax, 2);

        $indicadorFacturacion = match (true) {
            in_array($docType, ['E43', 'E47'], true) => 4,
            (int) $taxRate === 18 => 1,
            (int) $taxRate === 16 => 2,
            default => 4,
        };

        $normalizedTaxId = RncLookupService::normalize((string) ($data['customer_tax_id'] ?? ''));
        $customerName = trim((string) ($data['customer_name'] ?? ''));
        if ($referencedInvoice && $customerName === '') {
            $customerName = (string) $referencedInvoice->customer_name;
        }
        if ($referencedInvoice && $normalizedTaxId === '' && $referencedInvoice->customer_tax_id) {
            $normalizedTaxId = RncLookupService::normalize((string) $referencedInvoice->customer_tax_id);
        }
        if ($docType === 'E43' && $customerName === '') {
            $customerName = (string) ($user->company?->legal_name ?? 'Gasto menor interno');
        }

        $extraEcfData = array_filter([
            'foreign_id' => filled($data['foreign_tax_id'] ?? null) ? trim((string) $data['foreign_tax_id']) : null,
            'isr_retention_type' => $data['isr_retention_type'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        $withholdingItbis = round((float) ($data['itbis_withheld'] ?? 0), 2);
        $withholdingIsr = round((float) ($data['isr_withheld'] ?? 0), 2);

        $invoice = $invoices->issueAdministrativeEcf($user, [
            'document_type' => $docType,
            'reference_invoice_id' => $referencedInvoice?->id,
            'modification_code' => isset($data['modification_code']) ? (string) $data['modification_code'] : (in_array($docType, ['E33', 'E34', 'B04'], true) ? '3' : null),
            'modification_reason' => $data['modification_reason'] ?? null,
            'customer_name' => $customerName ?: 'Beneficiario / Contraparte',
            'customer_tax_id' => $normalizedTaxId !== '' ? $normalizedTaxId : null,
            'customer_type' => match ($docType) {
                'E41' => 'informal_supplier',
                'E43' => 'minor_expense',
                'E47' => 'foreign_supplier',
                default => $referencedInvoice?->customer_type ?? 'taxpayer',
            },
            'subtotal' => $subtotal,
            'tax' => $tax,
            'withholding_itbis' => $withholdingItbis,
            'withholding_isr' => $withholdingIsr,
            'total' => $total,
            'payment_condition' => $data['payment_condition'] ?? 'cash',
            'additional_ecf_data' => $extraEcfData ?: null,
            'items' => [[
                'description' => trim((string) $data['description']),
                'quantity' => $qty,
                'unit_code' => (int) $data['indicador_bien_servicio'] === 2 ? '43' : '43',
                'good_or_service' => (int) $data['indicador_bien_servicio'],
                'billing_indicator' => $indicadorFacturacion,
                'unit_price' => $unitPrice,
                'tax_rate' => $taxRate,
                'withholding_itbis' => $withholdingItbis,
                'withholding_isr' => $withholdingIsr,
                'line_total' => $total,
            ]],
        ]);

        $audit->record($request, 'administrative_ecf_issued', 'invoices', $invoice, [
            'document_type' => $invoice->document_type,
            'ncf' => $invoice->ncf,
            'reference_invoice_id' => $invoice->reference_invoice_id,
            'total' => $invoice->total,
        ]);

        return redirect()
            ->route('invoices.print', $invoice)
            ->with('status', "Comprobante {$invoice->ncf} ({$invoice->document_type}) emitido y registrado correctamente.");
    }

    public function voidUnusedSequences(Request $request, MSellerEcfService $mseller, AuditService $audit)
    {
        abort_unless($request->user()->can('invoice_control.authorize'), 403);
        $user = $request->user();
        $company = Company::findOrFail($user->company_id);

        $electronicTypes = ['E31', 'E32', 'E33', 'E34', 'E41', 'E43', 'E44', 'E45', 'E46', 'E47'];
        $data = $request->validate([
            'admin_password' => ['required', 'string'],
            'document_type' => ['required', Rule::in($electronicTypes)],
            'sequence_from' => ['required', 'integer', 'min:1', 'max:9999999999'],
            'sequence_to' => ['required', 'integer', 'min:1', 'max:9999999999'],
            'reason' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        if (! Hash::check((string) $data['admin_password'], $user->password)) {
            throw ValidationException::withMessages(['admin_password' => 'La contraseña administrativa no es válida.']);
        }

        $from = (int) $data['sequence_from'];
        $to = (int) $data['sequence_to'];
        if ($to < $from) {
            throw ValidationException::withMessages(['sequence_to' => 'La secuencia final debe ser mayor o igual a la inicial.']);
        }
        if (($to - $from + 1) > 10000) {
            throw ValidationException::withMessages(['sequence_to' => 'Por seguridad solo puede anular hasta 10,000 secuencias por operación ANECF.']);
        }

        $docType = (string) $data['document_type'];
        $encfFrom = $docType . str_pad((string) $from, 10, '0', STR_PAD_LEFT);
        $encfTo = $docType . str_pad((string) $to, 10, '0', STR_PAD_LEFT);

        $alreadyIssued = Invoice::query()
            ->where('company_id', $company->id)
            ->where('document_type', $docType)
            ->whereBetween('ncf', [$encfFrom, $encfTo])
            ->pluck('ncf')
            ->take(5)
            ->all();

        if (! empty($alreadyIssued)) {
            throw ValidationException::withMessages([
                'sequence_from' => 'No puede usar ANECF sobre secuencias ya emitidas (' . implode(', ', $alreadyIssued) . '). Según Norma DGII 01-2020, un e-CF ya emitido solo se reversa mediante Nota de Crédito Electrónica (E34).',
            ]);
        }

        if (! $mseller->enabled($company) || blank($company->resolvedMsellerEmail()) || blank($company->resolvedMsellerPassword())) {
            throw ValidationException::withMessages([
                'document_type' => 'Configure y active primero las credenciales de MSeller e-CF para transmitir anulaciones ANECF a la DGII.',
            ]);
        }

        try {
            $response = $mseller->voidSequences([[
                'secuenciaDesde' => $encfFrom,
                'secuenciaHasta' => $encfTo,
            ]], $company);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'document_type' => 'MSeller rechazó la anulación de secuencias ANECF: ' . $exception->getMessage(),
            ]);
        }

        $quantity = $to - $from + 1;
        $voidRecord = DB::transaction(function () use ($company, $user, $docType, $encfFrom, $encfTo, $from, $to, $quantity, $data, $response, $mseller): EcfSequenceVoid {
            $record = EcfSequenceVoid::create([
                'company_id' => $company->id,
                'created_by' => $user->id,
                'environment' => $mseller->resolveEnvironment($company),
                'void_id' => isset($response['voidId']) ? (string) $response['voidId'] : (isset($response['id']) ? (string) $response['id'] : null),
                'status' => isset($response['status']) ? (string) $response['status'] : 'submitted',
                'total_voided' => $quantity,
                'fecha_hora_anulacion' => isset($response['fechaHoraAnulacion']) ? (string) $response['fechaHoraAnulacion'] : now()->format('d-m-Y H:i:s'),
                'file_name' => isset($response['fileName']) ? (string) $response['fileName'] : null,
                'ranges' => [[
                    'document_type' => $docType,
                    'secuenciaDesde' => $encfFrom,
                    'secuenciaHasta' => $encfTo,
                ]],
                'reason' => trim((string) $data['reason']),
                'dgii_response' => $response,
            ]);

            $auth = FiscalAuthorization::query()
                ->where('company_id', $company->id)
                ->where('document_type', $docType)
                ->lockForUpdate()
                ->first();

            if ($auth) {
                $nextCursor = (int) $auth->authorized_from + (int) $auth->used_count;
                if ($from <= $nextCursor && $to >= $nextCursor) {
                    $newUsed = min(
                        (int) $auth->authorized_to - (int) $auth->authorized_from + 1,
                        ($to - (int) $auth->authorized_from + 1)
                    );
                    $auth->update(['used_count' => max((int) $auth->used_count, $newUsed)]);
                }
            }

            return $record;
        });

        $audit->record($request, 'ecf_sequences_voided_anecf', 'fiscal_authorizations', $voidRecord, [
            'document_type' => $docType,
            'encf_from' => $encfFrom,
            'encf_to' => $encfTo,
            'total_voided' => $voidRecord->total_voided,
            'reason' => $voidRecord->reason,
        ]);

        return back()->with('status', "Rango no utilizado {$encfFrom} – {$encfTo} ({$voidRecord->total_voided} secuencia(s)) anulado ante DGII vía ANECF.");
    }
}
