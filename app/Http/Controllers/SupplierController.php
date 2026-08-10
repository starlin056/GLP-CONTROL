<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\AuditService;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $base = Supplier::where('company_id', $request->user()->company_id);
        $suppliers = (clone $base)->when($request->filled('search'), function ($query) use ($request) {
            $term = '%'.$request->string('search').'%';
            $query->where(fn ($q) => $q->where('legal_name', 'like', $term)->orWhere('trade_name', 'like', $term)->orWhere('tax_id', 'like', $term));
        })->latest()->paginate(10)->withQueryString();
        $metrics = ['total' => (clone $base)->count(), 'active' => (clone $base)->where('active', true)->count(), 'inactive' => (clone $base)->where('active', false)->count(), 'with_contact' => (clone $base)->where(fn ($q) => $q->whereNotNull('phone')->orWhereNotNull('email'))->count()];
        return view('suppliers.index', compact('suppliers', 'metrics'));
    }

    public function store(Request $request, AuditService $audit)
    {
        $supplier = Supplier::create([...$this->validated($request), 'company_id' => $request->user()->company_id]);
        $audit->record($request, 'created', 'suppliers', $supplier, ['supplier' => $supplier->legal_name]);
        return back()->with('status', 'Proveedor registrado correctamente.');
    }

    public function update(Request $request, Supplier $supplier, AuditService $audit)
    {
        abort_unless($supplier->company_id === $request->user()->company_id, 403);
        $supplier->update($this->validated($request, $supplier));
        $audit->record($request, 'updated', 'suppliers', $supplier, ['supplier' => $supplier->legal_name]);
        return back()->with('status', 'Proveedor actualizado correctamente.');
    }

    public function toggle(Request $request, Supplier $supplier, AuditService $audit)
    {
        abort_unless($supplier->company_id === $request->user()->company_id, 403);
        $supplier->update(['active' => ! $supplier->active]);
        $audit->record($request, $supplier->active ? 'activated' : 'deactivated', 'suppliers', $supplier, ['supplier' => $supplier->legal_name]);
        return back()->with('status', $supplier->active ? 'Proveedor activado.' : 'Proveedor desactivado.');
    }

    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        return $request->validate(['legal_name' => ['required', 'string', 'max:180', Rule::unique('suppliers', 'legal_name')->where('company_id', $request->user()->company_id)->ignore($supplier?->id)], 'trade_name' => ['nullable', 'string', 'max:180'], 'tax_id' => ['nullable', 'string', 'max:30'], 'contact_name' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:180'], 'address' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:1000']]);
    }
}
