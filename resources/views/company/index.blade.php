@extends('layouts.app')

@section('title', 'Empresa · GLP Control')
@section('heading', 'Empresa y facturación')

@section('content')
@php($selectedTemplateId = $company->selected_invoice_template_id)

<div class="mb-7">
    <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Identidad fiscal y comercial</p>
    <h1 class="mt-1 text-3xl font-black text-slate-900">Empresa y comprobantes</h1>
    <p class="mt-2 text-sm text-slate-500">Configura los datos que aparecerán en tus facturas impresas en formato A4.</p>
</div>

@if(session('status'))
    <div class="mb-5 rounded-2xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">✓ {{ session('status') }}</div>
@endif
@if($errors->any())
    <div class="mb-5 rounded-2xl bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>
@endif

<nav class="company-tabs mb-6 flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm" aria-label="Secciones de empresa">
    <button type="button" class="company-tab company-tab-active rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="data-panel" aria-selected="true">Datos de la empresa</button>
    <button type="button" class="company-tab rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="fiscal-panel" aria-selected="false">Comprobantes fiscales</button>
    <button type="button" class="company-tab rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="ecf-panel" aria-selected="false">e-CF / MSeller</button>
    <button type="button" class="company-tab rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="templates-panel" aria-selected="false">Plantillas de factura</button>
</nav>

<section id="data-panel" class="company-panel max-w-4xl">
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 bg-blue-50 p-6">
            <h2 class="text-lg font-bold text-slate-900">Datos legales y comerciales</h2>
            <p class="mt-1 text-sm text-slate-500">Esta información se reutiliza automáticamente al generar una venta.</p>
        </div>
        <form class="grid gap-5 p-6 sm:grid-cols-2" method="post" action="{{ route('company.update') }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <label>Razón social<input class="company-input" name="legal_name" value="{{ $company->legal_name }}" placeholder="Ej. Caribe Gas, SRL" required></label>
            <label>Nombre comercial<input class="company-input" name="trade_name" value="{{ $company->trade_name }}" placeholder="Ej. Caribe Gas"></label>
            <label>RNC<input class="company-input" name="tax_id" value="{{ $company->tax_id }}" placeholder="Ej. 1-01-12345-6"></label>
            <label>Teléfono<input class="company-input" name="phone" value="{{ $company->phone }}" placeholder="Ej. 809-555-0101"></label>
            <label>Correo electrónico<input class="company-input" type="email" name="email" value="{{ $company->email }}" placeholder="Ej. facturacion@empresa.com"></label>
            <label>Logo<input class="company-input" type="file" name="logo" accept=".jpg,.jpeg,.png"><span class="mt-1 block text-xs font-normal text-slate-500">JPG o PNG · máximo 4 MB.</span></label>
            <label class="sm:col-span-2">Dirección fiscal<input class="company-input" name="address" value="{{ $company->address }}" placeholder="Ej. Av. Independencia #100, Santo Domingo"></label>
            <button class="rounded-xl bg-blue-600 px-5 py-3 font-bold text-white transition hover:bg-blue-700 sm:col-span-2">Guardar datos</button>
        </form>
    </div>

    <div class="hidden rounded-2xl border border-slate-300 bg-white p-5 shadow-sm" aria-hidden="true">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="font-bold text-slate-900">Vista previa factura A4</h2>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">Láser B/N</span>
        </div>
        <div class="border-2 border-black p-5 text-[10px] text-black">
            @if($company->logo_path)<img src="{{ route('company.logo') }}" class="mb-2 h-10 max-w-20 object-contain" alt="Logo de la empresa">@endif
            <div class="flex justify-between border-b-2 border-black pb-3">
                <div><b class="text-sm">{{ $company->trade_name ?: $company->legal_name }}</b><p>{{ $company->address ?: 'Dirección fiscal' }}</p><p>{{ $company->phone ?: 'Teléfono' }} · {{ $company->email ?: 'Correo electrónico' }}</p></div>
                <div class="text-right"><b>FACTURA E31</b><p>B01-00000001</p><p>RNC: {{ $company->tax_id ?: 'Pendiente' }}</p></div>
            </div>
            <div class="my-4 border border-black p-2">Cliente: Consumidor final · RNC: —</div>
            <table class="w-full"><tr class="border-b border-black"><th class="text-left">Descripción</th><th>Cant.</th><th>Total</th></tr><tr><td class="py-5">GLP por galón</td><td>—</td><td>RD$ —</td></tr></table>
            <div class="mt-4 ml-auto w-40 border-t border-black pt-2 text-right">Subtotal: RD$ —<br>ITBIS: RD$ —<br><b>Total: RD$ —</b></div>
            <p class="mt-5 border-t border-black pt-2 text-center">QR y código de seguridad al emitir</p>
        </div>
    </div>
</section>

<section id="fiscal-panel" class="company-panel hidden">
    <div class="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 bg-amber-50 p-6"><h2 class="text-lg font-bold">Comprobantes fiscales autorizados</h2><p class="text-sm text-slate-500">Administra tus rangos E31–E34 y agrega B15/E45 para clientes gubernamentales.</p><p class="mt-2 text-xs text-amber-800">B15 es comprobante gubernamental; E45 es su equivalente electrónico. B14 corresponde a regímenes especiales, no a entidades gubernamentales.</p></div>
            <div class="space-y-4 p-6">
                @forelse($company->fiscalAuthorizations as $authorization)
                    @php($rangeTotal = $authorization->authorized_to - $authorization->authorized_from + 1)
                    @php($consumedPercent = $rangeTotal ? min(100, round($authorization->used_count / $rangeTotal * 100, 1)) : 0)
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <div class="flex justify-between gap-4"><div><b class="rounded bg-slate-900 px-2 py-1 text-xs text-white">{{ $authorization->document_type }}</b> <b>{{ $authorization->series }}</b><p class="mt-2 text-xs text-slate-500">Rango: {{ number_format($authorization->authorized_from) }} — {{ number_format($authorization->authorized_to) }}</p><p class="text-xs text-slate-500">Registro: {{ $authorization->registered_at?->format('d/m/Y') ?: $authorization->created_at->format('d/m/Y') }} · Vencimiento: {{ $authorization->valid_until?->format('d/m/Y') ?: 'No definido' }}</p></div><div class="text-right"><b>{{ $authorization->remaining_count }}</b><p class="text-[10px] text-slate-500">disponibles</p></div></div>
                        <div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-100"><div id="fiscal-progress-{{ $authorization->id }}" class="h-full rounded-full {{ $consumedPercent >= 85 ? 'bg-red-500' : ($consumedPercent >= 60 ? 'bg-amber-500' : 'bg-blue-600') }}"></div></div><div class="mt-2 text-xs text-slate-500">{{ $authorization->used_count }} utilizados · {{ $consumedPercent }}% consumido</div>
                        <div class="mt-3 flex flex-wrap gap-2"><button type="button" class="edit-fiscal rounded-lg bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700" data-id="{{ $authorization->id }}">Editar</button><form method="post" action="{{ route('company.fiscal.toggle', $authorization) }}">@csrf @method('PATCH')<button class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold">{{ $authorization->active ? 'Desactivar' : 'Activar' }}</button></form><form method="post" action="{{ route('company.fiscal.delete', $authorization) }}">@csrf @method('DELETE')<button class="delete-fiscal rounded-lg bg-red-50 px-3 py-1.5 text-xs font-bold text-red-700" data-used="{{ $authorization->used_count }}">Eliminar</button></form></div>
                    </div>
                @empty
                    <p class="rounded-xl bg-amber-50 p-5 text-sm text-amber-800">No hay autorizaciones registradas.</p>
                @endforelse
            </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="text-lg font-bold">Registrar autorización</h2><p class="mt-1 text-sm text-slate-500">La fecha de registro y la fecha de vencimiento son diferentes.</p><form class="mt-5 space-y-3" method="post" enctype="multipart/form-data" action="{{ route('company.fiscal.store') }}">@csrf<select class="company-input" name="document_type" required><option value="">Seleccione el tipo de comprobante</option><option value="E31">E31 · Crédito fiscal</option><option value="E32">E32 · Consumo</option><option value="E33">E33 · Nota de débito</option><option value="E34">E34 · Nota de crédito</option><option value="B15">B15 · Gubernamental</option><option value="E45">E45 · Gubernamental electrónico</option></select><input class="company-input" name="series" placeholder="Ej. B15 o E45" required><div class="grid grid-cols-2 gap-3"><input class="company-input" type="number" name="authorized_from" placeholder="Desde: 1" required><input class="company-input" type="number" name="authorized_to" placeholder="Hasta: 1000" required></div><label>Fecha de registro<input class="company-input" type="date" name="registered_at" value="{{ now()->format('Y-m-d') }}" required></label><label>Fecha de vencimiento<input class="company-input" type="date" name="valid_until" required></label><input class="company-input" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png"><button class="w-full rounded-xl bg-slate-900 px-4 py-3 font-bold text-white">Guardar autorización</button></form></div>
    </div>
</section>

<section id="ecf-panel" class="company-panel hidden">
    <div class="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 bg-blue-50 p-6">
                <p class="text-xs font-bold uppercase tracking-widest text-blue-700">Facturación electrónica</p>
                <h2 class="mt-1 text-xl font-black text-slate-900">Documentos e-CF con MSeller</h2>
                <p class="mt-2 text-sm text-slate-600">Las facturas E31, E32 y E45 se validan y envían desde el proceso seguro de la aplicación.</p>
            </div>
            <div class="space-y-3 p-6">
                @forelse($ecfDocuments as $document)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4">
                        <div><b>{{ $document->encf ?: 'Pendiente de e-NCF' }}</b><p class="text-xs text-slate-500">{{ $document->document_type }} · {{ $document->invoice?->customer_name ?: 'Consumidor final' }} · {{ $document->created_at->format('d/m/Y H:i') }}</p>@if($document->last_error)<p class="mt-1 text-xs font-semibold text-red-700">{{ $document->last_error }}</p>@endif</div>
                        <span class="rounded-full px-3 py-1 text-xs font-bold {{ $document->status === 'accepted' ? 'bg-emerald-50 text-emerald-700' : ($document->status === 'rejected' || $document->status === 'error' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700') }}">{{ strtoupper($document->status) }}</span>
                    </div>
                @empty
                    <p class="rounded-xl bg-slate-50 p-5 text-sm text-slate-600">Todavía no hay documentos e-CF registrados.</p>
                @endforelse
            </div>
        </div>
        <div class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-slate-400">Conexión</p><h2 class="mt-1 text-lg font-black">MSeller</h2></div><span class="rounded-full px-3 py-1 text-xs font-bold {{ $msellerConfigured && config('services.mseller.enabled') ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $msellerStatus }}</span></div>
                <dl class="mt-5 space-y-3 text-sm"><div class="flex justify-between gap-4"><dt class="text-slate-500">Ambiente</dt><dd class="font-bold">{{ config('services.mseller.environment') }}</dd></div><div class="flex justify-between gap-4"><dt class="text-slate-500">Validación previa</dt><dd class="font-bold">{{ config('services.mseller.validate_before_send') ? 'Activada' : 'Desactivada' }}</dd></div><div class="flex justify-between gap-4"><dt class="text-slate-500">Credenciales</dt><dd class="font-bold">{{ $msellerConfigured ? 'Configuradas' : 'No configuradas' }}</dd></div></dl>
            </div>
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900"><b>Para probar localmente</b><p class="mt-2">Configura una nueva clave de prueba, correo y contraseña en el archivo local `.env`. Nunca se muestran ni se guardan en la pantalla.</p><p class="mt-2">Después registra la autorización E31, E32 o E45 en la pestaña Comprobantes fiscales.</p></div>
        </div>
    </div>
</section>

<section id="templates-panel" class="company-panel hidden">
    <div class="mb-5 rounded-2xl border border-blue-100 bg-blue-50 p-5"><div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-xs font-bold uppercase tracking-widest text-blue-700">Personalización de factura</p><h2 class="mt-1 text-xl font-black text-slate-900">Elige un estilo y visualízalo antes de guardarlo</h2><p class="mt-1 text-sm text-slate-600">Las tres opciones están preparadas para impresión A4. Puedes cambiar nombre, colores, formato y contenido informativo.</p></div><span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-blue-700 shadow-sm">{{ $templates->count() }} estilos disponibles</span></div></div>

    <div class="grid items-start gap-6 xl:grid-cols-[310px_minmax(0,1fr)]">
        <div class="space-y-3" aria-label="Estilos de factura">
            @foreach($templates as $template)
                <button type="button" class="template-option w-full rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md {{ $selectedTemplateId === $template->id ? 'border-blue-600 ring-2 ring-blue-100' : 'border-slate-200' }}" data-template-id="{{ $template->id }}">
                    <span class="flex items-center justify-between gap-3"><span class="font-bold text-slate-900">{{ $template->name }}</span>@if($selectedTemplateId === $template->id)<span class="rounded-full bg-blue-600 px-2 py-1 text-[10px] font-bold text-white">Activa</span>@endif</span>
                    <span class="mt-2 block text-xs leading-5 text-slate-500">{{ $template->description }}</span>
                    <span class="mt-3 flex gap-2"><i id="template-primary-{{ $template->id }}" class="h-5 w-5 rounded-full border border-white shadow"></i><i id="template-accent-{{ $template->id }}" class="h-5 w-5 rounded-full border border-white shadow"></i><span class="text-xs font-semibold text-slate-500">{{ $template->paper_size === 'LASER_80MM' ? 'Recibo 80 mm' : ($template->paper_size ?: 'A4') }}</span></span>
                </button>
            @endforeach
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-slate-400">Vista previa en vivo</p><h2 id="preview-template-name" class="mt-1 text-xl font-black text-slate-900">Factura A4</h2></div><span id="preview-template-format" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">A4 · Láser B/N</span></div>
            <div id="invoice-preview" class="invoice-preview mx-auto max-w-[760px] border border-slate-300 bg-white p-5 shadow-inner sm:p-8" aria-live="polite"></div>
            <div class="mt-5 flex flex-wrap justify-end gap-2"><button type="button" id="edit-template-button" class="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-200">Editar estilo</button><form id="select-template-form" method="post" action="">@csrf<button id="select-template-button" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-blue-700">Usar esta plantilla</button></form></div>
        </div>
    </div>
</section>

<div id="template-edit-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="template-modal-title">
    <div class="w-full max-w-xl rounded-2xl bg-white p-6 shadow-2xl">
        <div class="flex items-start justify-between gap-4"><div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Configuración visual</p><h2 id="template-modal-title" class="mt-1 text-xl font-black text-slate-900">Editar plantilla</h2></div><button type="button" id="close-template-modal" class="rounded-lg px-2 py-1 text-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">×</button></div>
        <form id="template-edit-form" class="mt-5 grid gap-4 sm:grid-cols-2" method="post">@csrf @method('PUT')
            <label class="sm:col-span-2">Nombre<input class="company-input" id="template-name" name="name" placeholder="Ej. A4 corporativa" required></label>
            <label class="sm:col-span-2">Descripción<textarea class="company-input" id="template-description" name="description" rows="2" placeholder="Ej. Presentación sobria para clientes empresariales" required></textarea></label>
                    <label>Formato de papel<select class="company-input" id="template-paper-size" name="paper_size" required><option value="A4">A4 · hoja completa</option><option value="LETTER">Carta / Letter</option><option value="LASER_80MM">80 mm · recibo</option></select></label>
            <label>Texto al pie<input class="company-input" id="template-footer" name="footer_text" placeholder="Ej. Gracias por su compra"></label>
            <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-3"><input id="template-primary-color" class="h-10 w-14 cursor-pointer rounded border-0 p-0" type="color" name="primary_color" value="#111827"><span><b class="block text-sm">Color principal</b><small class="text-xs text-slate-500">Encabezado y títulos</small></span></label>
            <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-3"><input id="template-accent-color" class="h-10 w-14 cursor-pointer rounded border-0 p-0" type="color" name="accent_color" value="#2563eb"><span><b class="block text-sm">Color de acento</b><small class="text-xs text-slate-500">Detalles y resaltados</small></span></label>
            <label class="flex items-center gap-3 text-sm font-semibold"><input id="template-show-qr" class="h-4 w-4 accent-blue-600" type="checkbox" name="show_qr" value="1"> Mostrar QR / seguridad</label>
            <label class="flex items-center gap-3 text-sm font-semibold"><input id="template-show-tax" class="h-4 w-4 accent-blue-600" type="checkbox" name="show_tax_breakdown" value="1"> Mostrar desglose de impuestos</label>
            <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" id="cancel-template-modal" class="rounded-xl border border-slate-200 px-4 py-2.5 font-bold text-slate-600">Cancelar</button><button class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white hover:bg-blue-700">Guardar cambios</button></div>
        </form>
    </div>
</div>

<style nonce="{{ $cspNonce ?? '' }}">
    @foreach($company->fiscalAuthorizations as $authorization)
        @php($rangeTotal = $authorization->authorized_to - $authorization->authorized_from + 1)
        @php($safeConsumedPercent = $rangeTotal ? min(100, round($authorization->used_count / $rangeTotal * 100, 1)) : 0)
        #fiscal-progress-{{ $authorization->id }} { width: {{ $safeConsumedPercent }}%; }
    @endforeach
    @foreach($templates as $template)
        @php($safePrimary = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $template->primary_color) ? $template->primary_color : '#111827')
        @php($safeAccent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $template->accent_color) ? $template->accent_color : '#2563eb')
        #template-primary-{{ $template->id }} { background: {{ $safePrimary }}; }
        #template-accent-{{ $template->id }} { background: {{ $safeAccent }}; }
    @endforeach
    .company-input { display:block; width:100%; margin-top:.5rem; border-radius:.75rem; border:1px solid #cbd5e1; background:#fff; padding:.65rem .75rem; color:#0f172a; box-shadow:0 1px 2px #0f172a0d; }
    .company-input:focus { border-color:#2563eb; box-shadow:0 0 0 3px #2563eb22; outline:0; }
    .invoice-preview { --preview-primary:#111827; --preview-accent:#2563eb; font-family:Arial, sans-serif; color:#111827; }
    .invoice-preview-a4 { width:100%; max-width:760px; }
    .invoice-preview-laser { width:360px; max-width:100%; padding:1.25rem !important; border-radius:.75rem; box-shadow:0 8px 24px rgb(15 23 42 / .08); }
    .invoice-preview-laser.preview-receipt-text { font-size:.78rem; line-height:1.35; }
    .invoice-preview-laser .preview-receipt-title { font-size:1.05rem; color:var(--preview-primary); }
    .invoice-preview-laser .preview-receipt-head { border-bottom:3px solid var(--preview-primary); }
    .invoice-preview-laser .preview-receipt-ncf { border:1px solid var(--preview-accent); color:var(--preview-primary); background:color-mix(in srgb, var(--preview-accent) 10%, white); }
    .invoice-preview-laser .preview-receipt-total { color:var(--preview-primary); border-color:var(--preview-accent); }
    .invoice-preview-laser .preview-qr { width:56px; height:56px; }
    .invoice-preview .preview-primary { background:var(--preview-primary); }
    .invoice-preview .preview-accent { color:var(--preview-accent); border-color:var(--preview-accent); }
    .invoice-preview .preview-line { background:var(--preview-accent); }
    @media print { .invoice-preview { box-shadow:none; border:0; } }
</style>

<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const panels = document.querySelectorAll('.company-panel');
    const tabs = document.querySelectorAll('.company-tab');
    tabs.forEach((tab) => tab.addEventListener('click', () => {
        panels.forEach((panel) => panel.classList.toggle('hidden', panel.id !== tab.dataset.panel));
        tabs.forEach((item) => { const active = item === tab; item.classList.toggle('company-tab-active', active); item.setAttribute('aria-selected', String(active)); });
    }));

    const templates = @json($templateData);
    const companyName = @json($company->trade_name ?: $company->legal_name);
    const companyTaxId = @json($company->tax_id ?: '1-01-00000-0');
    const companyAddress = @json($company->address ?: 'Direccion fiscal de la empresa');
    const companyPhone = @json($company->phone ?: 'Telefono no registrado');
    const companyLogoUrl = @json($company->logo_path ? route('company.logo') : null);
    const previewQrUrl = @json(route('invoices.preview.qr'));
    const preview = document.getElementById('invoice-preview');
    const previewName = document.getElementById('preview-template-name');
    const previewFormat = document.getElementById('preview-template-format');
    const selectForm = document.getElementById('select-template-form');
    const selectButton = document.getElementById('select-template-button');
    let currentTemplate = templates.find((item) => String(item.id) === String(@json($selectedTemplateId))) || templates[0];

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (character) => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', "'":'&#039;', '"':'&quot;' }[character]));
    const buildInvoicePreview = (template, isLaser) => {
        const logo = companyLogoUrl ? `<img src="${escapeHtml(companyLogoUrl)}" alt="Logo" class="mx-auto mb-3 h-12 max-w-24 object-contain">` : '';
        const qr = template.show_qr ? `<img src="${previewQrUrl}" alt="QR de demostracion" class="preview-qr h-14 w-14 object-contain">` : '';
        const formatClass = isLaser ? 'invoice-preview-laser' : 'invoice-preview-a4';
        return `<div class="${formatClass} preview-receipt-text">
            <div class="${isLaser ? 'preview-receipt-head text-center' : 'preview-primary flex items-start justify-between gap-5 rounded-t-lg p-5 text-white'}">
                ${isLaser ? `${logo}<div class="preview-receipt-title text-lg font-black">${escapeHtml(companyName)}</div><div>RNC: ${escapeHtml(companyTaxId)}</div><div>${escapeHtml(companyAddress)}</div><div>Tel: ${escapeHtml(companyPhone)}</div>` : `<div><div class="text-xl font-black">${escapeHtml(companyName)}</div><div class="mt-1 text-xs opacity-80">RNC: ${escapeHtml(companyTaxId)}</div><div class="mt-1 text-xs opacity-80">${escapeHtml(companyAddress)}</div></div><div class="text-right"><div class="text-lg font-black">FACTURA</div><div class="mt-1 text-xs">B02-00000001</div></div>`}
            </div>
            <div class="${isLaser ? 'my-4 pt-4 text-center' : 'border-x border-b border-slate-200 p-5'}">
                <div class="text-base font-black">Factura de Consumo (B02)</div>
                <div class="${isLaser ? 'preview-receipt-ncf preview-accent mt-3' : 'preview-accent mt-3 bg-slate-100'} rounded px-2 py-2 font-black">NCF: B0200000001</div>
            </div>
            <div class="${isLaser ? 'border-b border-slate-300 pb-4' : 'border-x border-b border-slate-200 p-5'}">
                <div class="grid gap-1 sm:grid-cols-2"><div><b>Factura:</b> FACT-20260729133821</div><div class="${isLaser ? 'sm:text-left' : 'sm:text-right'}"><b>Fecha:</b> 29/07/2026 17:38</div></div>
            </div>
            <div class="${isLaser ? 'border-b border-slate-300 py-4' : 'border-x border-b border-slate-200 p-5'}"><b>Cliente:</b> Cliente Mostrador</div>
            <div class="${isLaser ? 'py-4' : 'p-5'}">
                <table class="w-full"><thead><tr class="border-b-2 border-black text-left"><th class="py-2">Descripcion</th><th class="py-2 text-center">Cant</th><th class="py-2 text-right">Precio</th><th class="py-2 text-right">Total</th></tr></thead><tbody><tr class="border-b border-slate-200"><td class="py-3">PICA/3 Pieza</td><td class="py-3 text-center">2.00</td><td class="py-3 text-right">RD$ 275.00</td><td class="py-3 text-right">RD$ 550.00</td></tr></tbody></table>
                <div class="mt-5 space-y-1 text-right"><div>Subtotal: <b>RD$ 550.00</b></div>${template.show_tax_breakdown ? '<div>ITBIS (0.00%): <b>RD$ 0.00</b></div>' : ''}<div class="preview-receipt-total border-t-2 pt-1 text-base font-black">TOTAL: <b>RD$ 550.00</b></div></div>
                <div class="mt-7 flex items-end justify-between gap-4 border-t border-slate-300 pt-4 text-center text-xs"><div class="flex-1"><div>${escapeHtml(template.footer_text || 'Gracias por su visita')}</div><div>29/07/2026 13:55:32</div><em>Factura de consumo</em></div>${qr}</div>
            </div>
        </div>`;
    };
    const renderPreview = (template) => {
        if (!template) return;
        currentTemplate = template;
        const primary = /^#[0-9a-f]{6}$/i.test(template.primary_color) ? template.primary_color : '#111827';
        const accent = /^#[0-9a-f]{6}$/i.test(template.accent_color) ? template.accent_color : '#2563eb';
        preview.style.setProperty('--preview-primary', primary);
        preview.style.setProperty('--preview-accent', accent);
        const isLaser = template.paper_size === 'LASER_80MM';
        preview.classList.toggle('invoice-preview-laser', isLaser);
        preview.classList.toggle('invoice-preview-a4', !isLaser);
        previewName.textContent = template.name;
        previewFormat.textContent = isLaser ? 'Recibo · 80 mm' : `${template.paper_size || 'A4'} · hoja completa`;
        preview.innerHTML = buildInvoicePreview(template, isLaser);
        if (false) {
        previewFormat.textContent = `${template.paper_size || 'A4'} · Láser B/N`;
        preview.innerHTML = `<div class="preview-primary flex items-start justify-between gap-5 p-5 text-white"><div><div class="text-xl font-black">${escapeHtml(companyName)}</div><div class="mt-1 text-xs opacity-80">RNC: ${escapeHtml(companyTaxId)}</div></div><div class="text-right"><div class="text-lg font-black">FACTURA</div><div class="mt-1 text-xs">E31 · B01-00000001</div></div></div><div class="grid gap-4 border-x border-b border-slate-200 p-5 text-xs sm:grid-cols-2"><div><b class="preview-accent">EMISOR</b><p class="mt-1">${escapeHtml(companyName)}</p><p>RNC: ${escapeHtml(companyTaxId)}</p><p>Dirección fiscal de la empresa</p></div><div class="sm:text-right"><b class="preview-accent">CLIENTE</b><p class="mt-1">Consumidor final</p><p>RNC: —</p><p>Fecha: 29/07/2026</p></div></div><div class="p-5"><div class="preview-line mb-3 h-1 w-full rounded"></div><table class="w-full text-xs"><thead><tr class="border-b border-slate-300 text-left"><th class="py-2">Descripción</th><th class="py-2 text-center">Cant.</th><th class="py-2 text-right">Importe</th></tr></thead><tbody><tr class="border-b border-slate-100"><td class="py-4">GLP por galón</td><td class="py-4 text-center">1</td><td class="py-4 text-right">RD$ 0.00</td></tr><tr class="border-b border-slate-100"><td class="py-4">Servicio de despacho</td><td class="py-4 text-center">1</td><td class="py-4 text-right">RD$ 0.00</td></tr></tbody></table><div class="mt-5 ml-auto max-w-xs space-y-1 text-right text-xs"><div>Subtotal: RD$ 0.00</div>${template.show_tax_breakdown ? '<div>ITBIS: RD$ 0.00</div>' : ''}<div class="preview-accent mt-2 border-t-2 pt-2 text-base font-black">Total: RD$ 0.00</div></div><div class="mt-8 flex items-end justify-between gap-5 border-t border-slate-200 pt-4 text-[10px] text-slate-500"><span>${escapeHtml(template.footer_text || 'Gracias por su compra.')}</span>${template.show_qr ? '<span class="grid h-12 w-12 place-items-center border-2 border-slate-700 text-[8px] font-bold text-slate-700">QR</span>' : ''}</div></div>`;
        }
        const qrPlaceholder = [...preview.querySelectorAll('span')].find((element) => element.textContent.trim() === 'QR');
        if (qrPlaceholder && template.show_qr) { const qrImage = document.createElement('img'); qrImage.src = previewQrUrl; qrImage.alt = 'QR de demostración'; qrImage.className = 'h-12 w-12 object-contain'; qrPlaceholder.replaceWith(qrImage); }
        document.querySelectorAll('.template-option').forEach((option) => { const active = String(option.dataset.templateId) === String(template.id); option.classList.toggle('border-blue-600', active); option.classList.toggle('ring-2', active); option.classList.toggle('ring-blue-100', active); option.classList.toggle('border-slate-200', !active); });
        selectForm.action = `{{ url('/company/templates') }}/${template.id}/select`;
        selectButton.textContent = String(template.id) === String(@json($selectedTemplateId)) ? 'Plantilla activa' : 'Usar esta plantilla';
    };

    document.querySelectorAll('.template-option').forEach((option) => option.addEventListener('click', () => { const template = templates.find((item) => String(item.id) === String(option.dataset.templateId)); renderPreview(template); }));
    renderPreview(currentTemplate);

    const modal = document.getElementById('template-edit-modal');
    const editButton = document.getElementById('edit-template-button');
    const closeModal = () => { modal.classList.add('hidden'); modal.classList.remove('flex'); };
    editButton.addEventListener('click', () => { if (!currentTemplate) return; modal.classList.remove('hidden'); modal.classList.add('flex'); document.getElementById('template-edit-form').action = `{{ url('/company/templates') }}/${currentTemplate.id}`; document.getElementById('template-name').value = currentTemplate.name; document.getElementById('template-description').value = currentTemplate.description; document.getElementById('template-paper-size').value = currentTemplate.paper_size || 'A4'; document.getElementById('template-footer').value = currentTemplate.footer_text || ''; document.getElementById('template-primary-color').value = currentTemplate.primary_color || '#111827'; document.getElementById('template-accent-color').value = currentTemplate.accent_color || '#2563eb'; document.getElementById('template-show-qr').checked = Boolean(currentTemplate.show_qr); document.getElementById('template-show-tax').checked = Boolean(currentTemplate.show_tax_breakdown); });
    document.getElementById('close-template-modal').addEventListener('click', closeModal);
    document.getElementById('cancel-template-modal').addEventListener('click', closeModal);
    modal.addEventListener('click', (event) => { if (event.target === modal) closeModal(); });
    const syncModalPreview = () => {
        if (!currentTemplate) return;
        currentTemplate = { ...currentTemplate, name: document.getElementById('template-name').value || currentTemplate.name, description: document.getElementById('template-description').value || currentTemplate.description, paper_size: document.getElementById('template-paper-size').value, footer_text: document.getElementById('template-footer').value, primary_color: document.getElementById('template-primary-color').value, accent_color: document.getElementById('template-accent-color').value, show_qr: document.getElementById('template-show-qr').checked, show_tax_breakdown: document.getElementById('template-show-tax').checked };
        renderPreview(currentTemplate);
    };
    document.querySelectorAll('#template-edit-form input, #template-edit-form select, #template-edit-form textarea').forEach((field) => field.addEventListener(field.type === 'text' || field.tagName === 'TEXTAREA' ? 'input' : 'change', syncModalPreview));
})();
</script>
@endsection
