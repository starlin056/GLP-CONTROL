<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Station;
use App\Services\AuditService;
use App\Services\CustomerService;
use App\Services\ReceivableReportService;
use App\Services\RncLookupService;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $customers = Customer::query()
            ->where('company_id', $request->user()->company_id)
            ->with('creditTerms')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $like = '%'.$request->string('search').'%';
                $query->where(fn ($inner) => $inner->where('legal_name', 'like', $like)->orWhere('tax_id', 'like', $like)->orWhere('trade_name', 'like', $like));
            })
            ->orderBy('legal_name')
            ->paginate(20)
            ->withQueryString();

        return view('customers.index', [
            'customers' => $customers,
            'stations' => Station::query()->where('company_id', $request->user()->company_id)->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function lookupRnc(Request $request, RncLookupService $lookup)
    {
        abort_unless($request->user()->can('customers.create') || $request->user()->can('customers.update'), 403);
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

    public function store(Request $request, CustomerService $customers, AuditService $audit)
    {
        $data = $this->validated($request);
        $customer = $customers->save($request->user(), $data);
        $audit->record($request, 'saved', 'customers', $customer, ['target_company_id' => $customer->company_id]);

        return redirect()->route('customers.show', $customer)->with('status', 'Cliente guardado.');
    }

    public function show(Request $request, Customer $customer, ReceivableReportService $reports)
    {
        $customer->load(['creditTerms', 'taxProfile', 'primaryStation', 'stations']);

        return view('customers.show', [
            'customer' => $customer,
            'statement' => $reports->statement($request->user(), $customer),
            'stations' => Station::query()->where('company_id', $request->user()->company_id)->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Customer $customer, CustomerService $customers, AuditService $audit)
    {
        $data = $this->validated($request);
        $customer = $customers->save($request->user(), $data, $customer);
        $audit->record($request, 'updated', 'customers', $customer, ['target_company_id' => $customer->company_id]);

        return back()->with('status', 'Cliente actualizado.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', 'in:individual,business'],
            'legal_name' => ['required', 'string', 'max:180'],
            'trade_name' => ['nullable', 'string', 'max:180'],
            'tax_id' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:80'],
            'municipality' => ['nullable', 'string', 'max:80'],
            'segment' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'primary_station_id' => ['nullable', 'integer'],
            'station_ids' => ['nullable', 'array'],
            'station_ids.*' => ['integer'],
            'active' => ['nullable', 'boolean'],
            'blocked' => ['nullable', 'boolean'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]) + [
            'active' => $request->boolean('active', true),
            'blocked' => $request->boolean('blocked'),
        ];
    }
}
