<?php

namespace App\Http\Controllers;

use App\Jobs\SyncEcfDocument;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\CustomerTaxProfile;
use App\Models\Dispenser;
use App\Models\FiscalAuthorization;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CustomerService;
use App\Services\InventoryService;
use App\Services\InvoiceService;
use App\Services\QuoteConversionService;
use App\Services\QuoteWorkflowService;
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
        $customer = Customer::query()
            ->where('company_id', $request->user()->company_id)
            ->where('tax_id', $profile->tax_id)
            ->first();

        return response()->json([
            'id' => $profile->id,
            'tax_id' => $profile->tax_id,
            'identification_type' => $profile->identification_type,
            'legal_name' => $profile->legal_name,
            'trade_name' => $profile->trade_name,
            'address' => $profile->address,
            'economic_activity' => $profile->economic_activity,
            'tax_status' => $profile->tax_status,
            'customer_email' => $customer?->email,
            'last_verified_at' => $profile->last_verified_at?->toIso8601String(),
        ]);
    }

    public function index(Request $request, InventoryService $inventory, \App\Services\LicenseService $licenseService)
    {
        abort_unless($request->user()->can('sales.view'), 403);
        $station = $request->user()->station;
        $tank = $station->tanks()->first();
        $latestReading = $tank?->readings()->latest('measured_at')->first();
        $tankGauge = $inventory->tankGaugeSnapshot($tank, $latestReading);
        $inventoryGallons = (float) $tankGauge['current_gallons'];
        $availableGallons = (float) $tankGauge['saleable_gallons'];
        $activeShift = CashShift::with('opener')->where('station_id', $station->id)->where('status', 'open')->latest('opened_at')->first();
        if (($request->user()->roleRelation?->slug ?? $request->user()->role) === 'cashier' && $activeShift?->opened_by !== $request->user()->id) $activeShift = null;
        $dispensers = Dispenser::with('tank')->where('station_id', $station->id)->where('status', 'available')->orderBy('code')->get();
        $company = $station->company()->first() ?? $request->user()->company;
        $posTypes = ($company && $company->isElectronicIssuerInProduction() && ($company->contingency_mode ?? 'none') !== 'serie_b_15d')
            ? ['E31', 'E32', 'E44', 'E45', 'E46']
            : ['E31', 'E32', 'E44', 'E45', 'E46', 'B01', 'B02', 'B14', 'B15'];

        $documentTypes = FiscalAuthorization::where('company_id', $request->user()->company_id)->where('active', true)
            ->whereIn('document_type', $posTypes)
            ->whereRaw('used_count < (authorized_to - authorized_from + 1)')
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))
            ->orderBy('document_type')->get();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(['completed', 'voided'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $salesQuery = Sale::with(['invoice', 'dispenser'])->where('station_id', $station->id);
        if ($request->user()->isCashier()) $salesQuery->where('cashier_id', $request->user()->id);
        if (filled($filters['search'] ?? null)) {
            $like = '%'.trim($filters['search']).'%';
            $salesQuery->where(function ($query) use ($like) {
                $query->where('sale_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('customer_tax_id', 'like', $like)
                    ->orWhereHas('invoice', fn ($invoice) => $invoice->where('ncf', 'like', $like));
            });
        }
        if (filled($filters['status'] ?? null)) $salesQuery->where('status', $filters['status']);
        if (filled($filters['from'] ?? null)) $salesQuery->whereDate('sold_at', '>=', $filters['from']);
        if (filled($filters['to'] ?? null)) $salesQuery->whereDate('sold_at', '<=', $filters['to']);
        $sales = $salesQuery->latest('sold_at')->paginate(8)->withQueryString();
        $fiscalUsage = $licenseService->getFiscalInvoiceUsage((int) $request->user()->company_id);
        $approvedQuotes = Quote::query()
            ->where('company_id', $request->user()->company_id)
            ->where('station_id', $station->id)
            ->whereIn('status', ['draft', 'issued', 'sent', 'approved'])
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()))
            ->whereHas('items', fn ($query) => $query->where('item_type', 'fuel'))
            ->whereDoesntHave('items', fn ($query) => $query->where('item_type', '!=', 'fuel'))
            ->with(['customer.taxProfile', 'items'])
            ->latest('id')
            ->limit(25)
            ->get();
        $saleIdempotencyKey = (string) \Illuminate\Support\Str::uuid();

        return view('sales.index', compact('station', 'tank', 'tankGauge', 'inventoryGallons', 'availableGallons', 'activeShift', 'dispensers', 'documentTypes', 'sales', 'fiscalUsage', 'approvedQuotes', 'saleIdempotencyKey'));
    }

    public function store(Request $request, SalesService $service, QuoteConversionService $conversion, QuoteWorkflowService $quotes, CustomerService $customers, AuditService $audit)
    {
        abort_unless($request->user()->can('sales.create'), 403);
        $data = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'cash_shift_id' => ['required', 'integer', 'exists:cash_shifts,id'],
            'dispenser_id' => ['required', 'integer', 'exists:dispensers,id'],
            'operator_id' => ['required', 'integer', 'exists:users,id'],
            'quantity_mode' => ['required', Rule::in(['gallons', 'amount'])],
            'gallons' => ['nullable', 'required_if:quantity_mode,gallons', 'numeric', 'gt:0', 'max:999999.9999'],
            'sale_amount' => ['nullable', 'required_if:quantity_mode,amount', 'numeric', 'gt:0', 'max:999999999.99'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'transfer', 'bonogas', 'cheque'])],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'amount_received' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'document_type' => ['required', Rule::in(['E31', 'E32', 'E44', 'E45', 'E46', 'B01', 'B02', 'B14', 'B15'])],
            'customer_name' => ['nullable', 'string', 'max:180'],
            'customer_tax_id' => ['nullable', 'string', 'max:30'],
            'foreign_tax_id' => ['nullable', 'string', 'max:30'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_tax_profile_id' => ['nullable', 'integer'],
            'quote_id' => ['nullable', 'integer'],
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
            'E31', 'B01', 'E44', 'B14' => 'taxpayer',
            'B15', 'E45' => 'government',
            'E46' => 'export',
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
        } elseif (in_array($data['document_type'], ['E31', 'B01', 'E44', 'B14', 'B15', 'E45'], true) && config('services.rnc_lookup.enforce_verification')) {
            throw ValidationException::withMessages(['customer_tax_id' => 'Consulte y confirme el RNC antes de emitir este comprobante.']);
        }
        if ($normalizedTaxId !== '' && ! in_array(strlen($normalizedTaxId), [9, 11], true)) {
            throw ValidationException::withMessages(['customer_tax_id' => 'El RNC debe tener 9 dígitos o la cédula 11 dígitos.']);
        }
        if ($customerType === 'government' && strlen($normalizedTaxId) !== 9) {
            throw ValidationException::withMessages(['customer_tax_id' => 'Para una entidad gubernamental registre un RNC válido de 9 dígitos.']);
        }
        if (in_array($data['document_type'], ['E31', 'B01', 'E44', 'B14', 'B15', 'E45', 'E46'], true) && blank(trim((string) ($data['customer_name'] ?? '')))) {
            throw ValidationException::withMessages(['customer_name' => 'Registre el nombre o razón social del cliente.']);
        }

        $estimatedPrice = (float) ($request->user()->station?->sale_price_per_gallon ?? 0);
        $estimatedTotal = ($data['quantity_mode'] ?? 'amount') === 'amount'
            ? (float) ($data['sale_amount'] ?? 0)
            : round((float) ($data['gallons'] ?? 0) * $estimatedPrice, 2);

        if ($data['document_type'] === 'E32' && $estimatedTotal >= 250000.00) {
            $foreignId = trim((string) ($data['foreign_tax_id'] ?? ''));
            if ($normalizedTaxId === '' && $foreignId === '') {
                throw ValidationException::withMessages([
                    'customer_tax_id' => 'Por norma DGII, toda Factura de Consumo Electrónica (E32) igual o mayor a RD$ 250,000.00 requiere RNC/Cédula o pasaporte del comprador.',
                ]);
            }
            $cleanName = trim((string) ($data['customer_name'] ?? ''));
            if ($cleanName === '' || strcasecmp($cleanName, 'Consumidor final') === 0) {
                throw ValidationException::withMessages([
                    'customer_name' => 'Para facturas E32 iguales o mayores a RD$ 250,000.00 registre el nombre completo o razón social del comprador.',
                ]);
            }
        }

        $data['customer_type'] = $customerType;
        $data['customer_tax_profile_id'] = $profile?->id;
        $data['customer_tax_id'] = $normalizedTaxId !== '' ? $normalizedTaxId : null;
        $data['foreign_tax_id'] = filled($data['foreign_tax_id'] ?? null) ? trim((string) $data['foreign_tax_id']) : null;
        $customerEmail = filled($data['customer_email'] ?? null) ? trim((string) $data['customer_email']) : null;
        $data['payment_reference'] = filled($data['payment_reference'] ?? null) ? trim($data['payment_reference']) : null;
        $customer = $profile && $data['customer_tax_id']
            ? $this->rememberCustomer($customers, $request->user(), $profile, $customerEmail)
            : null;
        if ($customer) {
            $data['customer_id'] = $customer->id;
        }
        $data['customer_email'] = $customerEmail ?? ($customer?->email ?: null);

        $quote = $this->approvedFuelQuote($request, $data['quote_id'] ?? null);
        if ($quote?->status === 'converted') {
            return redirect()->route('sales.show', $quote->sale_id)->with('status', "La cotización {$quote->number} ya fue facturada.");
        }
        if ($quote) {
            if ($quote->customer_id && $customer && (int) $quote->customer_id !== (int) $customer->id) {
                throw ValidationException::withMessages(['customer_tax_id' => 'El RNC no corresponde al cliente de la cotización.']);
            }
            if ($customer && ! $quote->customer_id) $quote->update(['customer_id' => $customer->id]);
            $quote = $this->promoteFuelQuote($quotes, $request->user(), $quote);
            $quote = $conversion->convert($request->user(), $quote, [
                'document_type' => $data['document_type'],
                'cash_shift_id' => $data['cash_shift_id'],
                'dispenser_id' => $data['dispenser_id'],
                'operator_id' => $data['operator_id'],
                'payment_method' => $data['payment_method'],
                'amount_received' => $data['amount_received'] ?? null,
                'customer_email' => $data['customer_email'],
            ]);
            $sale = $quote->sale;
            $status = "Cotización {$quote->number} facturada. El inventario y la caja quedaron registrados.";
        } else {
            $sale = $service->create($request->user(), $data);
            $status = 'Venta facturada, cobrada y descontada del inventario correctamente.';
        }
        $audit->record($request, 'created', 'sales', $sale, ['sale_number' => $sale->sale_number, 'gallons' => $sale->gallons, 'total' => $sale->total, 'payment_method' => $sale->payment_method, 'payment_reference' => $sale->payment_reference, 'customer_type' => $sale->customer_type, 'invoice' => $sale->invoice?->ncf, 'quote_id' => $quote?->id, 'customer_id' => $sale->customer_id]);

        return redirect()->route('sales.show', $sale)->with('status', $status);
    }

    public function show(Request $request, Sale $sale, InvoiceService $invoiceService)
    {
        abort_unless($request->user()->can('sales.view'), 403);
        abort_unless($sale->station_id === $request->user()->station_id, 404);
        $this->assertSaleAccess($request, $sale);
        $sale->load(['station.company', 'invoice.template', 'invoice.fiscalAuthorization', 'invoice.referencedInvoice', 'invoice.ecfDocument', 'invoice.receivable.allocations.receipt', 'invoice.receivable.movements', 'dispenser', 'operator', 'cashier', 'shift', 'voidRequests.requester', 'voidRequests.reviewer']);
        $qrDataUri = $sale->invoice ? $invoiceService->qrDataUri($invoiceService->officialQrUrl($sale->invoice)) : null;
        $templateSettings = $sale->invoice ? $invoiceService->templateSettings($sale->invoice) : $invoiceService->templateSettings(new \App\Models\Invoice());
        $expirationDate = $sale->invoice ? $invoiceService->formattedFiscalExpirationDate($sale->invoice) : null;
        $documentLabel = $sale->invoice ? $invoiceService->documentLabel($sale->invoice) : 'Comprobante de venta';
        $ncfPrefix = $sale->invoice ? $invoiceService->ncfPrefix($sale->invoice) : 'e-NCF';
        $pendingVoidRequest = $sale->voidRequests->firstWhere('status', 'pending');

        return view('sales.show', compact('sale', 'qrDataUri', 'templateSettings', 'expirationDate', 'documentLabel', 'ncfPrefix', 'pendingVoidRequest'));
    }

    public function syncEcf(Request $request, Sale $sale)
    {
        abort_unless($request->user()->can('sales.view'), 403);
        abort_unless($sale->station_id === $request->user()->station_id, 404);
        $this->assertSaleAccess($request, $sale);

        $ecf = $sale->invoice?->ecfDocument;
        if (! $ecf) {
            return back()->withErrors(['ecf' => 'Esta venta no tiene un comprobante electrónico e-CF asociado.']);
        }

        try {
            SyncEcfDocument::dispatchSync($ecf->id, true);
            $ecf->refresh();
            $diag = $ecf->diagnosticMessage();

            return back()->with('status', "Estado e-CF {$ecf->encf} actualizado ({$ecf->statusLabel()}): {$diag}");
        } catch (\Throwable $e) {
            return back()->withErrors(['ecf' => 'No se pudo consultar el estado ante el Motor e-CF: '.$e->getMessage()]);
        }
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

    private function approvedFuelQuote(Request $request, mixed $quoteId): ?Quote
    {
        if (blank($quoteId)) return null;
        $quote = Quote::query()
            ->whereKey($quoteId)
            ->where('company_id', $request->user()->company_id)
            ->where('station_id', $request->user()->station_id)
            ->with('items')
            ->first();
        if (! $quote) {
            throw ValidationException::withMessages(['quote_id' => 'La cotización no pertenece a esta estación.']);
        }
        if ($quote->status === 'converted' && $quote->sale_id) return $quote;
        if (! in_array($quote->status, ['draft', 'issued', 'sent', 'approved'], true)) {
            throw ValidationException::withMessages(['quote_id' => 'Esa cotización ya no se puede facturar.']);
        }
        if ($quote->valid_until && $quote->valid_until->lt(today())) {
            throw ValidationException::withMessages(['quote_id' => 'La cotización está vencida.']);
        }
        if ($quote->items->count() !== 1 || $quote->items->first()->item_type !== 'fuel') {
            throw ValidationException::withMessages(['quote_id' => 'El punto de venta solo factura cotizaciones de gas propano.']);
        }

        return $quote;
    }

    private function promoteFuelQuote(QuoteWorkflowService $quotes, User $user, Quote $quote): Quote
    {
        $steps = [
            'draft' => ['issued', 'sent', 'approved'],
            'issued' => ['sent', 'approved'],
            'sent' => ['approved'],
            'approved' => [],
        ][$quote->status] ?? null;
        if ($steps === null) {
            throw ValidationException::withMessages(['quote_id' => 'Esa cotización ya no se puede facturar.']);
        }
        foreach ($steps as $status) {
            $quote = $quotes->transition($user, $quote, $status, 'Facturada desde el punto de venta');
        }

        return $quote;
    }

    private function rememberCustomer(CustomerService $customers, User $user, CustomerTaxProfile $profile, ?string $email = null): Customer
    {
        try {
            $payload = [
                'tax_id' => $profile->tax_id,
                'legal_name' => $profile->legal_name,
                'trade_name' => $profile->trade_name,
                'address' => $profile->address,
                'type' => strlen($profile->tax_id) === 11 ? 'individual' : 'business',
                'primary_station_id' => $user->station_id,
                'active' => true,
            ];
            if ($email !== null && $email !== '') {
                $payload['email'] = $email;
            }

            return $customers->save($user, $payload);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'No se pudo guardar el cliente.';
            throw ValidationException::withMessages(['customer_tax_id' => $message]);
        }
    }

    private function assertSaleAccess(Request $request, Sale $sale): void
    {
        if ($request->user()->isCashier()) abort_unless((int) $sale->cashier_id === (int) $request->user()->id, 404);
    }
}
