<section class="mt-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="border-b border-slate-100 px-6 py-5"><h2 class="text-lg font-black">Compras registradas</h2><p class="mt-1 text-sm text-slate-500">Las aprobadas ya forman parte del inventario; las pendientes requieren aprobación independiente. El soporte fotográfico o documental es opcional.</p></div>
    <div class="overflow-x-auto"><table class="min-w-full" data-responsive-table><thead class="bg-slate-50"><tr><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Factura</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Proveedor</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Galones</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Soporte</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Estado</th><th class="px-5 py-3 text-left text-xs font-bold uppercase text-slate-500">Acciones</th></tr></thead>
    <tbody class="divide-y divide-slate-100">
    @forelse ($purchases as $purchase)
        @php
            $status = [
                'draft' => ['Borrador', 'bg-slate-100 text-slate-700'],
                'pending_review' => ['Pendiente de aprobación', 'bg-amber-50 text-amber-700'],
                'approved' => ['Aprobada', 'bg-emerald-50 text-emerald-700'],
                'rejected' => ['Rechazada', 'bg-red-50 text-red-700'],
            ][$purchase->status] ?? [ucfirst(str_replace('_', ' ', $purchase->status)), 'bg-slate-100 text-slate-700'];
            $createdByCurrentUser = (int) $purchase->user_id === (int) auth()->id();
        @endphp
        <tr class="align-top hover:bg-slate-50">
            <td class="px-5 py-4"><p class="font-bold">{{ $purchase->invoice_number }}</p><p class="text-xs text-slate-500">{{ $purchase->invoice_date?->format('d/m/Y') }}</p><p class="mt-1 text-xs text-slate-400">Creada por {{ $purchase->creator?->name ?? 'usuario no disponible' }}</p></td>
            <td class="px-5 py-4 text-sm">{{ $purchase->supplier?->trade_name ?: $purchase->supplier_name }}</td>
            <td class="px-5 py-4"><p class="font-bold">{{ number_format((float) $purchase->gallons_received, 4) }}</p><p class="text-xs text-slate-500">RD$ {{ number_format((float) $purchase->total_cost, 2) }}</p></td>
            <td class="min-w-56 px-5 py-4 text-sm">
                <div class="grid grid-cols-2 gap-2">
                    @forelse ($purchase->documents as $document)
                        <a href="{{ route('inventory.purchases.documents.show', [$purchase, $document]) }}" target="_blank" rel="noopener" class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50 p-2 text-xs font-semibold text-blue-700 transition hover:border-blue-300">
                            @if (in_array($document->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true))
                                <img src="{{ route('inventory.purchases.documents.show', [$purchase, $document]) }}" alt="Soporte {{ $document->original_name }}" loading="lazy" class="mb-2 h-20 w-full rounded-lg object-cover">
                            @else
                                <div class="mb-2 flex h-20 w-full items-center justify-center rounded-lg bg-blue-100 text-blue-600">
                                    <span class="text-2xl">📄</span>
                                </div>
                            @endif
                            <span class="block truncate" title="{{ $document->original_name }}">{{ $document->original_name }}</span>
                        </a>
                    @empty
                        <span class="col-span-2 text-xs text-slate-400">Sin soporte adjunto</span>
                    @endforelse
                </div>
            </td>
            <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $status[1] }}">{{ $status[0] }}</span></td>
            <td class="min-w-72 px-5 py-4">
                <div class="flex flex-col gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        @can('purchases.create')
                            <button type="button" onclick="openEditPurchaseModal({{ json_encode($purchase) }})" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-100 hover:text-slate-900">
                                <span>✏️</span> Editar
                            </button>
                        @endcan
                        @if ($purchase->status === 'approved')
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700">
                                <span>✓</span> Inventario actualizado
                            </span>
                        @endif
                    </div>

                    @can('purchases.documents')
                        <form class="flex flex-wrap items-center gap-2" method="post" enctype="multipart/form-data" action="{{ route('inventory.purchases.documents.store', $purchase) }}">
                            @csrf
                            <input type="hidden" name="document_type" value="invoice">
                            <input class="max-w-44 text-xs file:mr-2 file:rounded-lg file:border-0 file:bg-blue-50 file:px-2 file:py-1 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100" type="file" name="document" accept="{{ $purchasePdfEnabled ? '.pdf,.jpg,.jpeg,.png,.webp' : '.jpg,.jpeg,.png,.webp' }}" required>
                            <button class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700">Subir soporte</button>
                        </form>
                    @endcan

                    @if (in_array($purchase->status, ['draft', 'pending_review'], true))
                        @can('purchases.approve')
                            @if ($createdByCurrentUser && ! $canSelfApprove)
                                <p class="rounded-lg bg-amber-50 p-2 text-xs font-semibold text-amber-800">Debe aprobar otro usuario autorizado.</p>
                            @else
                                <form class="flex flex-wrap gap-2" method="post" action="{{ route('inventory.purchases.approve', $purchase) }}">
                                    @csrf
                                    @if ($canSelfApprove)
                                        <input type="password" name="approval_password" autocomplete="current-password" placeholder="Contraseña opcional" class="max-w-48 rounded-lg border-slate-200 text-xs">
                                    @endif
                                    <button class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700">Aprobar y sumar inventario</button>
                                </form>
                            @endif
                        @endcan
                    @endif
                </div>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="px-5 py-12 text-center text-sm text-slate-500">No hay compras registradas.</td></tr>
    @endforelse
    </tbody></table></div>
    <div class="border-t border-slate-100 p-4">{{ $purchases->links() }}</div>
</section>
