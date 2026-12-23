<x-modal
    id="editPurchaseModal"
    title-id="editPurchaseModalTitle"
    title="Editar compra de GLP"
    description="Modifique los datos de la factura, galones o soporte de la compra."
    max-width="max-w-4xl"
    header-class="border-b border-slate-100 bg-gradient-to-r from-slate-900 to-slate-800 text-white"
    close-button-class="text-slate-300 hover:bg-slate-700 hover:text-white"
>
    <form id="editPurchaseForm" method="post" enctype="multipart/form-data" action="" class="space-y-5 p-5 sm:p-6">
        @csrf
        @method('PUT')

        <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
            <h4 class="mb-3 text-xs font-bold uppercase tracking-wider text-blue-700">1. Datos del Proveedor y Documento</h4>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block text-xs font-bold text-slate-700">Proveedor
                    <select id="edit_supplier_id" name="supplier_id" required>
                        <option value="">Seleccione proveedor</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->trade_name ?: $supplier->legal_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-700">Tipo de documento
                    <select id="edit_document_type" name="document_type" required>
                        <option value="invoice">Factura</option>
                        <option value="conduce">Conduce</option>
                        <option value="other">Otro</option>
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-700">Número de factura
                    <input type="text" id="edit_invoice_number" name="invoice_number" required>
                </label>
                <label class="block text-xs font-bold text-slate-700">Fecha de factura
                    <input type="date" id="edit_invoice_date" name="invoice_date" required>
                </label>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
            <h4 class="mb-3 text-xs font-bold uppercase tracking-wider text-emerald-700">2. Galones y Costos</h4>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block text-xs font-bold text-slate-700">Galones ordenados<input type="number" inputmode="decimal" step="0.0001" min="0.0001" id="edit_gallons_ordered" name="gallons_ordered"></label>
                <label class="block text-xs font-bold text-slate-700">Galones facturados<input type="number" inputmode="decimal" step="0.0001" min="0.0001" id="edit_gallons_invoiced" name="gallons_invoiced" required></label>
                <label class="block text-xs font-bold text-slate-700">Galones realmente recibidos<input type="number" inputmode="decimal" step="0.0001" min="0.0001" id="edit_gallons_received" name="gallons_received" required></label>
                <label class="block text-xs font-bold text-slate-700">Costo por galón (RD$)<input type="number" inputmode="decimal" step="0.0001" min="0" id="edit_unit_cost" name="unit_cost" required></label>
                <label class="block text-xs font-bold text-slate-700">Transporte (RD$)<input type="number" inputmode="decimal" step="0.01" min="0" id="edit_transport_cost" name="transport_cost"></label>
                <label class="block text-xs font-bold text-slate-700">Otros costos (RD$)<input type="number" inputmode="decimal" step="0.01" min="0" id="edit_other_costs" name="other_costs"></label>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
            <h4 class="mb-3 text-xs font-bold uppercase tracking-wider text-amber-700">3. Datos del Camión y Tanque</h4>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block text-xs font-bold text-slate-700">Placa del camión<input type="text" id="edit_vehicle_plate" name="vehicle_plate"></label>
                <label class="block text-xs font-bold text-slate-700">Número de viaje<input type="text" id="edit_trip_number" name="trip_number"></label>
                <label class="block text-xs font-bold text-slate-700">Conductor<input type="text" id="edit_driver_name" name="driver_name"></label>
                <label class="block text-xs font-bold text-slate-700">Transportista<input type="text" id="edit_carrier_name" name="carrier_name"></label>
                <label class="block text-xs font-bold text-slate-700">Sello<input type="text" id="edit_truck_seal" name="truck_seal"></label>
                <label class="block text-xs font-bold text-slate-700">Tanque antes (gal)<input type="number" inputmode="decimal" step="0.0001" min="0" id="edit_tank_before_gallons" name="tank_before_gallons"></label>
                <label class="block text-xs font-bold text-slate-700">Tanque después (gal)<input type="number" inputmode="decimal" step="0.0001" min="0" id="edit_tank_after_gallons" name="tank_after_gallons"></label>
                <label class="block text-xs font-bold text-slate-700">Nuevo soporte adjunto<input type="file" name="invoice_file" accept="{{ $purchasePdfEnabled ? '.pdf,.jpg,.jpeg,.png,.webp' : '.jpg,.jpeg,.png,.webp' }}"></label>
            </div>
            <label class="mt-4 block text-xs font-bold text-slate-700">Observación
                <textarea id="edit_observation" name="observation" rows="3" required placeholder="Detalles de la compra o modificaciones realizadas"></textarea>
            </label>
        </div>

        <div class="sticky bottom-0 -mx-5 flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 bg-white/95 px-5 py-4 backdrop-blur-xs sm:-mx-6 sm:px-6">
            <button type="button" data-modal-close class="min-h-11 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">
                Cancelar
            </button>
            <button type="submit" class="min-h-11 rounded-xl bg-blue-600 px-6 py-2.5 text-sm font-black text-white shadow-md transition hover:bg-blue-700">
                Guardar Cambios
            </button>
        </div>
    </form>
</x-modal>

<script nonce="{{ $cspNonce ?? '' }}">
    function openEditPurchaseModal(purchase, trigger = null) {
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
        if (window.GlpModal) window.GlpModal.open(modal, trigger || document.activeElement);
        else modal.classList.remove('hidden');
    }

    function closeEditPurchaseModal() {
        const modal = document.getElementById('editPurchaseModal');
        if (window.GlpModal) window.GlpModal.close(modal);
        else modal.classList.add('hidden');
    }
</script>
