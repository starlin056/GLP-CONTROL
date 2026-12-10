<div id="editPurchaseModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-950/70 p-4 backdrop-blur-sm sm:p-6" role="dialog" aria-modal="true" aria-labelledby="editPurchaseModalTitle">
    <div class="mx-auto my-8 max-w-4xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl transition-all">
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-slate-100 bg-gradient-to-r from-slate-900 to-slate-800 px-6 py-5 text-white">
            <div class="flex items-center gap-3">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-blue-600 font-black text-white shadow-md">✏️</span>
                <div>
                    <h3 id="editPurchaseModalTitle" class="text-lg font-black tracking-tight">Editar compra de GLP</h3>
                    <p class="text-xs text-slate-300">Modifique los datos de la factura, galones o soporte de la compra.</p>
                </div>
            </div>
            <button type="button" onclick="closeEditPurchaseModal()" class="rounded-xl p-2 text-slate-400 hover:bg-slate-700 hover:text-white" aria-label="Cerrar modal">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <!-- Formulario -->
        <form id="editPurchaseForm" method="post" enctype="multipart/form-data" action="" class="space-y-6 p-6 sm:p-8">
            @csrf
            @method('PUT')

            <!-- Sección 1: Proveedor y Factura -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-5">
                <h4 class="mb-3 text-xs font-bold uppercase tracking-wider text-blue-700">1. Datos del Proveedor y Documento</h4>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Proveedor</label>
                        <select id="edit_supplier_id" name="supplier_id" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <option value="">Seleccione proveedor</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->trade_name ?: $supplier->legal_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Tipo de documento</label>
                        <select id="edit_document_type" name="document_type" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <option value="invoice">Factura</option>
                            <option value="conduce">Conduce</option>
                            <option value="other">Otro</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Número de factura</label>
                        <input type="text" id="edit_invoice_number" name="invoice_number" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Fecha de factura</label>
                        <input type="date" id="edit_invoice_date" name="invoice_date" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                </div>
            </div>

            <!-- Sección 2: Galones y Costos -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-5">
                <h4 class="mb-3 text-xs font-bold uppercase tracking-wider text-emerald-700">2. Galones y Costos</h4>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Galones ordenados</label>
                        <input type="number" step="0.0001" min="0.0001" id="edit_gallons_ordered" name="gallons_ordered" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Galones facturados</label>
                        <input type="number" step="0.0001" min="0.0001" id="edit_gallons_invoiced" name="gallons_invoiced" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Galones realmente recibidos</label>
                        <input type="number" step="0.0001" min="0.0001" id="edit_gallons_received" name="gallons_received" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Costo por galón (RD$)</label>
                        <input type="number" step="0.0001" min="0" id="edit_unit_cost" name="unit_cost" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Transporte (RD$)</label>
                        <input type="number" step="0.01" min="0" id="edit_transport_cost" name="transport_cost" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Otros costos (RD$)</label>
                        <input type="number" step="0.01" min="0" id="edit_other_costs" name="other_costs" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                </div>
            </div>

            <!-- Sección 3: Datos de Transporte y Tanque -->
            <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-5">
                <h4 class="mb-3 text-xs font-bold uppercase tracking-wider text-amber-700">3. Datos del Camión y Tanque</h4>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Placa del camión</label>
                        <input type="text" id="edit_vehicle_plate" name="vehicle_plate" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Número de viaje</label>
                        <input type="text" id="edit_trip_number" name="trip_number" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Conductor</label>
                        <input type="text" id="edit_driver_name" name="driver_name" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Transportista</label>
                        <input type="text" id="edit_carrier_name" name="carrier_name" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Sello</label>
                        <input type="text" id="edit_truck_seal" name="truck_seal" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Tanque antes (gal)</label>
                        <input type="number" step="0.0001" min="0" id="edit_tank_before_gallons" name="tank_before_gallons" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Tanque después (gal)</label>
                        <input type="number" step="0.0001" min="0" id="edit_tank_after_gallons" name="tank_after_gallons" class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700">Nuevo soporte adjunto (opcional)</label>
                        <input type="file" name="invoice_file" accept="{{ $purchasePdfEnabled ? '.pdf,.jpg,.jpeg,.png,.webp' : '.jpg,.jpeg,.png,.webp' }}" class="mt-1 w-full rounded-xl border border-slate-200 bg-white p-1 text-xs">
                    </div>
                </div>
                <div class="mt-4">
                    <label class="block text-xs font-bold text-slate-700">Observación</label>
                    <textarea id="edit_observation" name="observation" rows="3" required class="mt-1 w-full rounded-xl border-slate-200 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="Detalles de la compra o modificaciones realizadas"></textarea>
                </div>
            </div>

            <!-- Footer Botones -->
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-5">
                <button type="button" onclick="closeEditPurchaseModal()" class="rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-100">
                    Cancelar
                </button>
                <button type="submit" class="rounded-xl bg-blue-600 px-6 py-2.5 text-sm font-black text-white shadow-md transition hover:bg-blue-700">
                    Guardar Cambios
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
    function openEditPurchaseModal(purchase) {
        const form = document.getElementById('editPurchaseForm');
        form.action = `{{ url('/inventory/purchases') }}/${purchase.id}`;

        document.getElementById('edit_supplier_id').value = purchase.supplier_id || '';
        document.getElementById('edit_document_type').value = purchase.document_type || 'invoice';
        document.getElementById('edit_invoice_number').value = purchase.invoice_number || '';
        document.getElementById('edit_invoice_date').value = purchase.invoice_date ? purchase.invoice_date.substring(0, 10) : '';
        document.getElementById('edit_gallons_ordered').value = purchase.gallons_ordered || '';
        document.getElementById('edit_gallons_invoiced').value = purchase.gallons_invoiced || '';
        document.getElementById('edit_gallons_received').value = purchase.gallons_received || '';
        document.getElementById('edit_unit_cost').value = purchase.unit_cost || '';
        document.getElementById('edit_transport_cost').value = purchase.transport_cost || 0;
        document.getElementById('edit_other_costs').value = purchase.other_costs || 0;
        document.getElementById('edit_vehicle_plate').value = purchase.vehicle_plate || '';
        document.getElementById('edit_trip_number').value = purchase.trip_number || '';
        document.getElementById('edit_driver_name').value = purchase.driver_name || '';
        document.getElementById('edit_carrier_name').value = purchase.carrier_name || '';
        document.getElementById('edit_truck_seal').value = purchase.truck_seal || '';
        document.getElementById('edit_tank_before_gallons').value = purchase.tank_before_gallons || '';
        document.getElementById('edit_tank_after_gallons').value = purchase.tank_after_gallons || '';
        document.getElementById('edit_observation').value = purchase.observation || '';

        const modal = document.getElementById('editPurchaseModal');
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeEditPurchaseModal() {
        const modal = document.getElementById('editPurchaseModal');
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    window.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeEditPurchaseModal();
        }
    });
</script>
