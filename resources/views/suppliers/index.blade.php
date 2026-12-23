@extends('layouts.app')
@section('title', 'Proveedores · GLP Control')
@section('heading', 'Proveedores')
@section('content')
<x-page-header
    eyebrow="Cadena de suministro"
    title="Proveedores"
    description="Catálogo de empresas que suministran GLP a la estación."
>
    <x-slot:actions>
        @can('purchases.view')
            <a href="{{ route('purchases.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Registrar compra</a>
        @endcan
        @can('suppliers.manage')
            <button id="open-supplier-modal" type="button" class="inline-flex min-h-11 items-center rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-blue-700">+ Añadir proveedor</button>
        @endcan
    </x-slot:actions>
</x-page-header>

@if(session('status'))<div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800" role="status">✓ {{ session('status') }}</div>@endif
@if($errors->any())<div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">{{ $errors->first() }}</div>@endif

<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-400">Total registrados</p><p class="mt-3 text-3xl font-black">{{ $metrics['total'] }}</p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-400">Activos</p><p class="mt-3 text-3xl font-black text-emerald-600">{{ $metrics['active'] }}</p><p class="text-xs text-slate-500">Disponibles en compras</p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-400">Inactivos</p><p class="mt-3 text-3xl font-black text-slate-500">{{ $metrics['inactive'] }}</p><p class="text-xs text-slate-500">Conservados por historial</p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-400">Con contacto</p><p class="mt-3 text-3xl font-black text-violet-600">{{ $metrics['with_contact'] }}</p></div>
</div>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-col justify-between gap-4 border-b border-slate-100 p-5 sm:flex-row sm:items-center">
        <div>
            <h2 class="font-bold">Directorio de proveedores</h2>
            <p class="mt-1 text-xs text-slate-500">Los activos aparecen al registrar un camión recibido.</p>
        </div>
        <form method="get" class="flex gap-2">
            <label for="supplier-search" class="sr-only">Buscar proveedor</label>
            <input id="supplier-search" class="rounded-xl border border-slate-300 px-3 py-2.5 text-sm" type="search" name="search" value="{{ request('search') }}" placeholder="Buscar proveedor...">
            <button type="submit" class="min-h-11 rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">Buscar</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full" data-responsive-table>
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Proveedor</th>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">RNC</th>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Contacto</th>
                    <th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Estado</th>
                    <th class="px-5 py-3 text-right text-xs font-bold uppercase text-slate-500">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($suppliers as $supplier)
                    <tr class="hover:bg-slate-50">
                        <td class="px-5 py-4"><div class="flex items-center gap-3"><span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-blue-50 text-xs font-black text-blue-700">{{ strtoupper(substr($supplier->trade_name ?: $supplier->legal_name, 0, 2)) }}</span><div><p class="font-bold">{{ $supplier->trade_name ?: $supplier->legal_name }}</p><p class="text-xs text-slate-500">{{ $supplier->legal_name }}</p></div></div></td>
                        <td class="px-5 py-4 text-sm">{{ $supplier->tax_id ?: 'No informado' }}</td>
                        <td class="px-5 py-4 text-sm"><p>{{ $supplier->contact_name ?: 'Sin contacto' }}</p><p class="text-xs text-slate-500">{{ $supplier->phone ?: $supplier->email ?: 'Sin datos' }}</p></td>
                        <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $supplier->active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $supplier->active ? 'Activo' : 'Inactivo' }}</span></td>
                        <td class="px-5 py-4">
                            <div class="flex justify-end gap-2">
                                <button type="button" class="edit-supplier min-h-9 rounded-lg bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-100" data-id="{{ $supplier->id }}" data-name="{{ $supplier->legal_name }}" data-trade="{{ $supplier->trade_name }}" data-tax="{{ $supplier->tax_id }}" data-contact="{{ $supplier->contact_name }}" data-phone="{{ $supplier->phone }}" data-email="{{ $supplier->email }}" data-address="{{ $supplier->address }}" data-notes="{{ $supplier->notes }}">Editar</button>
                                <form method="post" action="{{ route('suppliers.toggle', $supplier) }}">@csrf @method('PATCH')<button class="min-h-9 rounded-lg px-3 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-100">{{ $supplier->active ? 'Desactivar' : 'Activar' }}</button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-14 text-center text-sm text-slate-500">No hay proveedores registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 p-4">{{ $suppliers->links() }}</div>
</section>

<x-modal
    id="supplier-modal"
    title-id="supplier-modal-title"
    title="Añadir proveedor"
    description="Los datos se usarán en las recepciones de compras."
    max-width="max-w-2xl"
>
    <form id="supplier-form" class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6" method="post" action="{{ route('suppliers.store') }}">
        @csrf
        <div id="supplier-method" class="hidden"></div>
        <label class="text-sm font-semibold">Razón social *<input id="supplier-legal" name="legal_name" required></label>
        <label class="text-sm font-semibold">Nombre comercial<input id="supplier-trade" name="trade_name"></label>
        <label class="text-sm font-semibold">RNC / identificación<input id="supplier-tax" name="tax_id"></label>
        <label class="text-sm font-semibold">Persona de contacto<input id="supplier-contact" name="contact_name"></label>
        <label class="text-sm font-semibold">Teléfono<input id="supplier-phone" name="phone"></label>
        <label class="text-sm font-semibold">Correo<input id="supplier-email" type="email" name="email"></label>
        <label class="text-sm font-semibold sm:col-span-2">Dirección<input id="supplier-address" name="address"></label>
        <label class="text-sm font-semibold sm:col-span-2">Notas<textarea id="supplier-notes" name="notes" rows="3"></textarea></label>
        <div class="sticky bottom-0 -mx-5 flex flex-wrap justify-end gap-3 border-t border-slate-100 bg-white/95 px-5 py-4 sm:col-span-2 sm:-mx-6 sm:px-6">
            <button type="button" data-modal-close class="min-h-11 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700">Cancelar</button>
            <button type="submit" class="min-h-11 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-700">Guardar cambios</button>
        </div>
    </form>
</x-modal>

<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const modal = document.getElementById('supplier-modal');
    const form = document.getElementById('supplier-form');
    const method = document.getElementById('supplier-method');
    const fields = { name: 'supplier-legal', trade: 'supplier-trade', tax: 'supplier-tax', contact: 'supplier-contact', phone: 'supplier-phone', email: 'supplier-email', address: 'supplier-address', notes: 'supplier-notes' };
    const openSupplier = (data = null, trigger = null) => {
        document.getElementById('supplier-modal-title').textContent = data ? 'Editar proveedor' : 'Añadir proveedor';
        form.action = data ? `{{ url('/suppliers') }}/${data.id}` : '{{ route('suppliers.store') }}';
        method.innerHTML = data ? '@method("PUT")' : '';
        Object.entries(fields).forEach(([key, id]) => {
            const el = document.getElementById(id);
            if (el) el.value = data?.[key] || '';
        });
        if (window.GlpModal) window.GlpModal.open(modal, trigger);
        else { modal.classList.remove('hidden'); modal.classList.add('flex'); }
    };
    document.getElementById('open-supplier-modal')?.addEventListener('click', (e) => openSupplier(null, e.currentTarget));
    document.querySelectorAll('.edit-supplier').forEach((button) => button.addEventListener('click', () => openSupplier(button.dataset, button)));
})();
</script>
@endsection
