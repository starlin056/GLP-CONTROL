<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\CustomerTaxProfile;
use App\Models\Dispenser;
use App\Models\FiscalAuthorization;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditService;
use App\Services\InventoryService;
use App\Services\InvoiceService;
use App\Services\SalesService;
use App\Services\SaleVoidAuthorizationService;
use App\Services\RncLookupService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SalesController extends Controller
{
    public function lookupCustomer(Request $request, RncLookupService $lookup)
    {
        abort_unless($request->user()->can('sales.view'), 403);
        $data = $request->validate(['customer_tax_id' => ['required', 'string', 'max:30']]);
        $profile = $lookup->lookup((int) $request->user()->company_id, $data['customer_tax_id']);

        return response()->json([
            'id' => $profile->id,
            'tax_id' => $profile->tax_id,
            'identification_type' => $profile->identification_type,
            'legal_name' => $profile->legal_name,
            'trade_name' => $profile->trade_name,
            'address' => $profile->address,
            'economic_activity' => $profile->economic_activity,
            'tax_status' => $profile->tax_status,
            'last_verified_at' => $profile->last_verified_at?->toIso8601String(),
        ]);
    }

    public function index(Request $request, InventoryService $inventory)
    {
        abort_unless($request->user()->can('sales.view'), 403);
        $station = $request->user()->station;
        $tank = $station->tanks()->firstOrFail();
        $inventoryGallons = (float) $inventory->theoreticalGallons($tank);
        $availableGallons = max(0, $inventoryGallons - (float) $tank->minimum_reserve_gallons);
        $activeShift = CashShift::with('opener')->where('station_id', $station->id)->where('status', 'open')->latest('opened_at')->first();
        if (($request->user()->roleRelation?->slug ?? $request->user()->role) === 'cashier' && $activeShift?->opened_by !== $request->user()->id) $activeShift = null;
        $dispensers = Dispenser::with('tank')->where('station_id', $station->id)->where('status', 'available')->orderBy('code')->get();
        $operators = User::where('station_id', $station->id)->where('active', true)->get()->filter(fn (User $user) => $user->can('sales.operate'))->sortBy('name')->values();
        $documentTypes = FiscalAuthorization::where('company_id', $request->user()->company_id)->where('active', true)
            ->whereRaw('used_count < (authorized_to - authorized_from + 1)')
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))
            ->orderBy('document_type')->get();
        $salesQuery = Sale::with(['invoice', 'dispenser', 'operator', 'cashier', 'shift'])->where('station_id', $station->id);
        if ($request->user()->isCashier()) $salesQuery->where('cashier_id', $request->user()->id);
        $sales = $salesQuery->latest('sold_at')->paginate(15);

        return view('sales.index', compact('station', 'tank', 'inventoryGallons', 'availableGallons', 'activeShift', 'dispensers', 'operators', 'documentTypes', 'sales'));
    }

    public function store(Request $request, SalesService $service, AuditService $audit)
    {
        abort_unless($request->user()->can('sales.create'), 403);
        $data = $request->validate([
            'cash_shift_id' => ['required', 'integer', 'exists:cash_shifts,id'],
            'dispenser_id' => ['required', 'integer', 'exists:dispensers,id'],
            'operator_id' => ['required', 'integer', 'exists:users,id'],
            'quantity_mode' => ['required', Rule::in(['gallons', 'amount'])],
            'gallons' => ['nullable', 'required_if:quantity_mode,gallons', 'numeric', 'gt:0', 'max:999999.9999'],
            'sale_amount' => ['nullable', 'required_if:quantity_mode,amount', 'numeric', 'gt:0', 'max:999999999.99'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'transfer', 'bonogas', 'cheque'])],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'amount_received' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'document_type' => ['required', 'string', 'max:10'],
            'customer_name' => ['nullable', 'string', 'max:180'],
            'customer_tax_id' => ['nullable', 'string', 'max:30'],
            'customer_tax_profile_id' => ['nullable', 'integer'],
        ]);
        $operator = User::whereKey($data['operator_id'])->where('station_id', $request->user()->station_id)->where('active', true)->first();
        if (! $operator) throw ValidationException::withMessages(['operator_id' => 'Seleccione un operador activo de esta estación.']);
        if (! $operator->can('sales.operate')) {
            throw ValidationException::withMessages(['operator_id' => 'El operador seleccionado no está autorizado.']);
        }
        if (in_array($data['payment_method'], ['transfer', 'cheque'], true) && blank(trim((string) ($data['payment_reference'] ?? '')))) {
            throw ValidationException::withMessages(['payment_reference' => $data['payment_method'] === 'cheque'
                ? 'El código o número del cheque es obligatorio.'
                : 'El código o número de la transferencia es obligatorio.']);
        }

        $customerType = match ($data['document_type']) {
            'E31' => 'taxpayer',
            'B15', 'E45' => 'government',
            default => 'consumer',
        };
        $profile = null;
        $normalizedTaxId = RncLookupService::normalize((string) ($data['customer_tax_id'] ?? ''));
        if (filled($data['customer_tax_profile_id'] ?? null)) {
            $profile = CustomerTaxProfile::where('company_id', $request->user()->company_id)
                ->whereKey($data['customer_tax_profile_id'])
                ->first();
            if (! $profile || $profile->tax_id !== $normalizedTaxId) {
                throw ValidationException::withMessages(['customer_tax_id' => 'El perfil fiscal seleccionado no corresponde al RNC indicado.']);
            }
            $cacheDays = max(1, (int) config('services.rnc_lookup.cache_days', 30));
            if (! $profile->last_verified_at?->gte(now()->subDays($cacheDays))) {
                throw ValidationException::withMessages(['customer_tax_id' => 'Vuelva a consultar el RNC antes de emitir la factura.']);
            }
            $data['customer_name'] = $profile->legal_name;
            $data['customer_tax_id'] = $profile->tax_id;
            $data['customer_address'] = $profile->address;
            $data['customer_trade_name'] = $profile->trade_name;
            $data['customer_tax_status'] = $profile->tax_status;
        } elseif (in_array($data['document_type'], ['E31', 'B15', 'E45'], true) && config('services.rnc_lookup.enforce_verification')) {
            throw ValidationException::withMessages(['customer_tax_id' => 'Consulte y confirme el RNC antes de emitir este comprobante.']);
        }
        if ($normalizedTaxId !== '' && ! in_array(strlen($normalizedTaxId), [9, 11], true)) {
            throw ValidationException::withMessages(['customer_tax_id' => 'El RNC debe tener 9 dígitos o la cédula 11 dígitos.']);
        }
        if ($customerType === 'government' && strlen($normalizedTaxId) !== 9) {
            throw ValidationException::withMessages(['customer_tax_id' => 'Para una entidad gubernamental registre un RNC válido de 9 dígitos.']);
        }
        if (in_array($data['document_type'], ['E31', 'B15', 'E45'], true) && blank(trim((string) ($data['customer_name'] ?? '')))) {
            throw ValidationException::withMessages(['customer_name' => 'Registre el nombre o razón social del cliente.']);
        }
        if ($data['document_type'] === 'E32') $data['customer_tax_id'] = null;
        $data['customer_type'] = $customerType;
        $data['customer_tax_profile_id'] = $profile?->id;
        $data['customer_tax_id'] = $normalizedTaxId !== '' ? $normalizedTaxId : null;
        $data['payment_reference'] = filled($data['payment_reference'] ?? null) ? trim($data['payment_reference']) : null;

        $sale = $service->create($request->user(), $data);
        $audit->record($request, 'created', 'sales', $sale, ['sale_number' => $sale->sale_number, 'gallons' => $sale->gallons, 'total' => $sale->total, 'payment_method' => $sale->payment_method, 'payment_reference' => $sale->payment_reference, 'customer_type' => $sale->customer_type, 'invoice' => $sale->invoice?->ncf]);

        return redirect()->route('sales.show', $sale)->with('status', 'Venta facturada, cobrada y descontada del inventario correctamente.');
    }

    public function show(Request $request, Sale $sale, InvoiceService $invoiceService)
    {
        abort_unless($request->user()->can('sales.view'), 403);
        abort_unless($sale->station_id === $request->user()->station_id, 404);
        $this->assertSaleAccess($request, $sale);
        $sale->load(['station.company', 'invoice.template', 'invoice.ecfDocument', 'dispenser', 'operator', 'cashier', 'shift', 'voidRequests.requester', 'voidRequests.reviewer']);
        $qrDataUri = $sale->invoice ? $invoiceService->qrDataUri($invoiceService->verificationUrl($sale->invoice)) : null;
        $templateSettings = $sale->invoice ? $invoiceService->templateSettings($sale->invoice) : $invoiceService->templateSettings(new \App\Models\Invoice());
        $pendingVoidRequest = $sale->voidRequests->firstWhere('status', 'pending');

        return view('sales.show', compact('sale', 'qrDataUri', 'templateSettings', 'pendingVoidRequest'));
    }

    public function requestVoid(Request $request, Sale $sale, SaleVoidAuthorizationService $service, AuditService $audit)
    {
        abort_unless($request->user()->can('sales.void_request'), 403);
        abort_unless($sale->station_id === $request->user()->station_id, 404);
        $this->assertSaleAccess($request, $sale);
        $data = $request->validate(['void_reason' => ['required', 'string', 'min:10', 'max:255']]);
        $authorization = $service->request($sale, $request->user(), $data['void_reason']);
        $audit->record($request, 'void_requested', 'sales', $authorization, ['sale_id' => $sale->id, 'sale_number' => $sale->sale_number, 'reason' => $authorization->reason, 'requested_by' => $request->user()->id]);

        return back()->with('status', 'Solicitud enviada. La factura seguirá válida hasta que un propietario o administrador la autorice desde su perfil.');
    }

    public function void(Request $request, Sale $sale, SaleVoidAuthorizationService $service, AuditService $audit)
    {
        abort_unless($request->user()->can('sales.void_request'), 403);
        abort_unless($sale->station_id === $request->user()->station_id, 404);
        $this->assertSaleAccess($request, $sale);
        $data = $request->validate([
            'void_reason' => ['required', 'string', 'min:10', 'max:255'],
            'admin_email' => ['nullable', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'max:255'],
        ]);
        if (! $request->user()->can('sales.void_authorize') && blank($data['admin_email'] ?? null)) {
            throw ValidationException::withMessages(['admin_email' => 'Indique el correo del propietario o administrador que autoriza.']);
        }
        [$voided, $authorization, $approver] = $service->authorizeWithCredentials($sale, $request->user(), $data);
        $audit->record($request, 'void_approved', 'sales', $voided, ['authorization_id' => $authorization->id, 'sale_number' => $voided->sale_number, 'reason' => $voided->void_reason, 'requested_by' => $request->user()->id, 'approved_by' => $approver->id, 'method' => 'credentials']);

        return back()->with('status', "Venta {$voided->sale_number} anulada con autorización administrativa, reversión de inventario y caja.");
    }

    private function assertSaleAccess(Request $request, Sale $sale): void
    {
        if ($request->user()->isCashier()) abort_unless((int) $sale->cashier_id === (int) $request->user()->id, 404);
    }
}
