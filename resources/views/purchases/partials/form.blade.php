<form method="post" enctype="multipart/form-data" action="{{ route('inventory.purchases.store') }}" class="space-y-5">
    @csrf
    <input type="hidden" name="tank_id" value="{{ $tank->id }}">
    <input type="hidden" name="document_number" value="pending">

    <section class="overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-sm">
        <div class="flex items-center gap-3 border-b border-blue-100 bg-blue-50 px-6 py-4"><span class="grid h-9 w-9 place-items-center rounded-xl bg-blue-600 font-black text-white">1</span><div><h2 class="font-black">Proveedor y factura</h2><p class="text-xs text-slate-500">Datos que identifican la compra real.</p></div></div>
        <div class="grid gap-4 p-6 md:grid-cols-2 xl:grid-cols-4">
            <label>Proveedor<select name="supplier_id" required><option value="">Seleccione proveedor</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->trade_name ?: $supplier->legal_name }}</option>@endforeach</select></label>
            <label>Tipo de documento<select name="document_type" required><option value="invoice">Factura</option><option value="conduce">Conduce</option><option value="other">Otro</option></select></label>
            <label>Número de factura<input name="invoice_number" value="{{ old('invoice_number') }}" placeholder="Ej. FAC-000184" required></label>
            <label>Fecha de factura<input type="date" name="invoice_date" value="{{ old('invoice_date', now()->format('Y-m-d')) }}" required></label>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-emerald-200 bg-white shadow-sm">
        <div class="flex items-center gap-3 border-b border-emerald-100 bg-emerald-50 px-6 py-4"><span class="grid h-9 w-9 place-items-center rounded-xl bg-emerald-600 font-black text-white">2</span><div><h2 class="font-black">Galones y costos</h2><p class="text-xs text-slate-500">La cantidad recibida será la entrada de inventario.</p></div></div>
        <div class="grid gap-4 p-6 sm:grid-cols-2 xl:grid-cols-3">
            <label>Galones comprados<input type="number" step="0.0001" min="0.0001" name="gallons_ordered" value="{{ old('gallons_ordered') }}" placeholder="Ej. 4500.0000"></label>
            <label>Galones facturados<input type="number" step="0.0001" min="0.0001" name="gallons_invoiced" value="{{ old('gallons_invoiced') }}" placeholder="Ej. 4500.0000" required></label>
            <label>Galones realmente recibidos<input type="number" step="0.0001" min="0.0001" name="gallons_received" value="{{ old('gallons_received') }}" placeholder="Ej. 4498.5000" required></label>
            <label>Costo por galón<input type="number" step="0.0001" min="0" name="unit_cost" value="{{ old('unit_cost') }}" placeholder="Ej. 118.5000" required></label>
            <label>Transporte<input type="number" step="0.01" min="0" name="transport_cost" value="{{ old('transport_cost', 0) }}" placeholder="Ej. 2500.00"></label>
            <label>Otros costos<input type="number" step="0.01" min="0" name="other_costs" value="{{ old('other_costs', 0) }}" placeholder="Ej. 0.00"></label>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
        <div class="flex items-center gap-3 border-b border-amber-100 bg-amber-50 px-6 py-4"><span class="grid h-9 w-9 place-items-center rounded-xl bg-amber-500 font-black text-white">3</span><div><h2 class="font-black">Camión, tanque y soporte</h2><p class="text-xs text-slate-500">Evidencia de la recepción en la estación.</p></div></div>
        <div class="grid gap-4 p-6 sm:grid-cols-2 xl:grid-cols-4">
            <label>Placa del camión<input name="vehicle_plate" value="{{ old('vehicle_plate') }}" placeholder="Ej. L123456"></label>
            <label>Número de viaje<input name="trip_number" value="{{ old('trip_number') }}" placeholder="Ej. VIAJE-045"></label>
            <label>Conductor<input name="driver_name" value="{{ old('driver_name') }}" placeholder="Ej. Juan Pérez"></label>
            <label>Transportista<input name="carrier_name" value="{{ old('carrier_name') }}" placeholder="Ej. Transporte GLP SRL"></label>
            <label>Sello<input name="truck_seal" value="{{ old('truck_seal') }}" placeholder="Ej. SEL-7890"></label>
            <label>Tanque antes<input type="number" step="0.0001" min="0" name="tank_before_gallons" value="{{ old('tank_before_gallons') }}" placeholder="Ej. 800.0000"></label>
            <label>Tanque después<input type="number" step="0.0001" min="0" name="tank_after_gallons" value="{{ old('tank_after_gallons') }}" placeholder="Ej. 5298.5000"></label>
            <label>Factura o conduce<input type="file" name="invoice_file" accept="{{ $purchasePdfEnabled ? '.pdf,.jpg,.jpeg,.png,.webp' : '.jpg,.jpeg,.png,.webp' }}"><span class="mt-1 block text-xs font-normal text-slate-500">{{ $purchasePdfEnabled ? 'PDF, JPG, PNG o WEBP' : 'JPG, PNG o WEBP' }}, opcional, máximo 5 MB.</span></label>
            <label class="sm:col-span-2 xl:col-span-4">Observación<textarea name="observation" rows="3" placeholder="Describa diferencias o incidencias" required>{{ old('observation') }}</textarea></label>
        </div>
    </section>

    <div class="flex flex-col justify-between gap-4 rounded-2xl bg-slate-900 p-5 text-white sm:flex-row sm:items-center">
        <div class="max-w-2xl">
            <p class="font-bold">Finalizar recepción</p>
            @if ($canSelfApprove)
                <p class="mt-1 text-sm text-slate-300">Como administrador, puede confirmar y aprobar la compra automáticamente. La contraseña es opcional; si la escribe, se valida como autorización adicional.</p>
                <label class="mt-3 block max-w-sm text-xs font-bold text-slate-200">Contraseña de autorización (opcional)<input type="password" name="approval_password" autocomplete="current-password" class="mt-1 w-full rounded-xl border-slate-600 bg-slate-800 text-white" placeholder="Solo si desea validarla"></label>
            @else
                <p class="mt-1 text-sm text-slate-300">Confirmar envía la compra a revisión. Un usuario autorizado debe aprobarla para sumar los galones al inventario. El soporte fotográfico es opcional.</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-3"><button name="submit_action" value="draft" class="rounded-xl border border-slate-600 px-5 py-3 text-sm font-bold text-white">Guardar borrador</button><button name="submit_action" value="confirm" class="rounded-xl bg-emerald-500 px-5 py-3 text-sm font-black text-slate-950">{{ $canSelfApprove ? 'Confirmar y autorizar compra' : 'Enviar a revisión' }}</button></div>
    </div>
</form>
