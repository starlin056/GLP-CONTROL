@extends('layouts.app')

@section('title', 'Empresa · GLP Control')
@section('heading', 'Empresa y facturación')

@section('content')
@php
    $selectedTemplateId = $company->selected_invoice_template_id;
    $allowedCompanyTabs = ['data-panel', 'fiscal-panel', 'ecf-panel', 'templates-panel'];
    $activeCompanyTab = old('_tab', request('tab', ''));
    if (! in_array($activeCompanyTab, $allowedCompanyTabs, true)) {
        if ($errors->hasAny(['document_type', 'series', 'authorized_from', 'authorized_to', 'registered_at', 'valid_until', 'document'])) {
            $activeCompanyTab = 'fiscal-panel';
        } elseif ($errors->hasAny(['certificate_file', 'certificate_password', 'contingency_mode', 'contingency_reason'])) {
            $activeCompanyTab = 'ecf-panel';
        } elseif ($errors->hasAny(['name', 'description', 'paper_size', 'primary_color', 'accent_color'])) {
            $activeCompanyTab = 'templates-panel';
        } else {
            $activeCompanyTab = 'data-panel';
        }
    }
@endphp

<div class="mb-7">
    <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Identidad fiscal y comercial</p>
    <h1 class="mt-1 text-3xl font-black text-slate-900">Empresa y comprobantes</h1>
    <p class="mt-2 text-sm text-slate-500">Configura los datos que aparecerán en tus facturas impresas en formato A4.</p>
</div>

@if(session('status'))
    <div class="mb-5 rounded-2xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-800" role="status">✓ {{ session('status') }}</div>
@endif
@if($errors->any())
    <div class="mb-5 rounded-2xl bg-red-50 p-4 text-sm text-red-700" role="alert">{{ $errors->first() }}</div>
@endif

<div class="company-tabs mb-6 flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm" role="tablist" aria-label="Secciones de empresa">
    <button type="button" role="tab" aria-controls="data-panel" class="company-tab {{ $activeCompanyTab === 'data-panel' ? 'company-tab-active' : '' }} rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="data-panel" aria-selected="{{ $activeCompanyTab === 'data-panel' ? 'true' : 'false' }}">Datos de la empresa</button>
    <button type="button" role="tab" aria-controls="fiscal-panel" class="company-tab {{ $activeCompanyTab === 'fiscal-panel' ? 'company-tab-active' : '' }} rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="fiscal-panel" aria-selected="{{ $activeCompanyTab === 'fiscal-panel' ? 'true' : 'false' }}">Comprobantes fiscales</button>
    <button type="button" role="tab" aria-controls="ecf-panel" class="company-tab {{ $activeCompanyTab === 'ecf-panel' ? 'company-tab-active' : '' }} rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="ecf-panel" aria-selected="{{ $activeCompanyTab === 'ecf-panel' ? 'true' : 'false' }}">e-CF / {{ $ecfProviderName ?? 'MSeller' }}</button>
    <button type="button" role="tab" aria-controls="templates-panel" class="company-tab {{ $activeCompanyTab === 'templates-panel' ? 'company-tab-active' : '' }} rounded-xl px-4 py-2.5 text-sm font-bold transition" data-panel="templates-panel" aria-selected="{{ $activeCompanyTab === 'templates-panel' ? 'true' : 'false' }}">Plantillas de factura</button>
</div>

<section id="data-panel" role="tabpanel" class="company-panel max-w-4xl {{ $activeCompanyTab === 'data-panel' ? '' : 'hidden' }}">
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 bg-blue-50 p-6">
            <h2 class="text-lg font-bold text-slate-900">Datos legales y comerciales</h2>
            <p class="mt-1 text-sm text-slate-500">Valide su RNC para sincronizar automáticamente la razón social legal registrada ante la DGII.</p>
        </div>
        <form class="grid gap-5 p-6 sm:grid-cols-2" method="post" action="{{ route('company.update') }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <input type="hidden" name="_tab" value="data-panel">
            <div>
                <label class="block text-sm font-semibold text-slate-700">RNC o Cédula fiscal</label>
                <div class="mt-1 flex gap-2">
                    <input class="company-input font-mono" id="company-tax-id" name="tax_id" value="{{ $company->tax_id }}" placeholder="Ej. 131090257" @readonly($company->isElectronicIssuerInProduction())>
                    @if(! $company->isElectronicIssuerInProduction())
                        <button type="button" id="btn-lookup-rnc" class="rounded-xl bg-slate-900 px-3.5 py-2 text-xs font-bold text-white hover:bg-slate-800 shrink-0">
                            Validar con DGII
                        </button>
                    @endif
                </div>
                <div id="rnc-status-badge" class="mt-1.5 text-xs">
                    @if($company->tax_verified_at)
                        <span class="inline-flex items-center gap-1 font-bold text-emerald-700">
                            ✓ RNC Verificado en DGII ({{ $company->tax_status ?: 'ACTIVO' }}) · {{ $company->tax_verified_at->format('d/m/Y') }}
                        </span>
                        @if($company->economic_activity)
                            <span class="block text-[11px] text-slate-500 truncate" title="{{ $company->economic_activity }}">Actividad: {{ $company->economic_activity }}</span>
                        @endif
                    @else
                        <span class="text-slate-500">Haga clic en "Validar con DGII" para autocompletar la razón social oficial.</span>
                    @endif
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-700">Razón social legal</label>
                <input class="company-input mt-1 bg-slate-50 font-semibold text-slate-900" id="company-legal-name" name="legal_name" value="{{ $company->legal_name }}" placeholder="Razón social oficial en DGII" required readonly>
                <span class="mt-1 block text-[11px] text-slate-500">Inmutable por ley. Obtenida directamente del padrón oficial DGII.</span>
            </div>

            <label>
                <span class="block text-sm font-semibold text-slate-700">Nombre comercial</span>
                <input class="company-input mt-1" id="company-trade-name" name="trade_name" value="{{ $company->trade_name }}" placeholder="Ej. Caribe Gas">
                <span class="mt-1 block text-[11px] text-slate-500">Nombre que se imprime en los tickets y reportes de la estación.</span>
            </label>

            <label>
                <span class="block text-sm font-semibold text-slate-700">Teléfono</span>
                <input class="company-input mt-1" name="phone" value="{{ $company->phone }}" placeholder="Ej. 809-555-0101">
            </label>

            <label>
                <span class="block text-sm font-semibold text-slate-700">Correo electrónico de facturación</span>
                <input class="company-input mt-1" type="email" name="email" value="{{ $company->email }}" placeholder="Ej. facturacion@empresa.com">
            </label>

            <label>
                <span class="block text-sm font-semibold text-slate-700">Correo para respaldos contables (opcional)</span>
                <input class="company-input mt-1" type="email" name="backup_email" value="{{ old('backup_email', $company->backup_email) }}" placeholder="Ej. contabilidad@empresa.com">
                <span class="mt-1 block text-xs font-normal text-slate-500">Si se deja vacío, el ZIP mensual/por renovación se enviará al correo de facturación y administradores.</span>
            </label>

            <div class="sm:col-span-2 rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-2.5">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Envío automático de comprobantes al cliente</p>
                <label class="flex items-start gap-2.5 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" name="auto_email_invoices" value="1" class="mt-1 rounded border-slate-300 text-blue-600" @checked(old('auto_email_invoices', $company->auto_email_invoices ?? true))>
                    <span>Enviar automáticamente por correo la Representación Impresa (PDF) cada vez que se registre una venta con correo de cliente.</span>
                </label>
                <label class="flex items-start gap-2.5 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" name="auto_email_attach_xml" value="1" class="mt-1 rounded border-slate-300 text-blue-600" @checked(old('auto_email_attach_xml', $company->auto_email_attach_xml ?? false))>
                    <span>Adjuntar también el XML firmado en comprobantes B2B (E31, E44, E45, E34, etc.).</span>
                </label>
            </div>

            <label>
                <span class="block text-sm font-semibold text-slate-700">Logo de la estación</span>
                <input class="company-input mt-1 text-xs" type="file" name="logo" accept=".jpg,.jpeg,.png">
                <span class="mt-1 block text-xs font-normal text-slate-500">JPG o PNG · máximo 4 MB.</span>
            </label>

            <label class="sm:col-span-2">
                <span class="block text-sm font-semibold text-slate-700">Dirección fiscal</span>
                <input class="company-input mt-1" id="company-address" name="address" value="{{ $company->address }}" placeholder="Ej. Av. Independencia #100, Santo Domingo">
            </label>

            <button class="rounded-xl bg-blue-600 px-5 py-3 font-bold text-white transition hover:bg-blue-700 sm:col-span-2">
                Guardar datos de la empresa
            </button>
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

<section id="fiscal-panel" role="tabpanel" class="company-panel {{ $activeCompanyTab === 'fiscal-panel' ? '' : 'hidden' }}">
    <div class="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 bg-amber-50 p-6"><h2 class="text-lg font-bold">Comprobantes fiscales autorizados</h2><p class="text-sm text-slate-500">Administra tus rangos E31–E34 y agrega B15/E45 para clientes gubernamentales.</p><p class="mt-2 text-xs text-amber-800">B15 es comprobante gubernamental; E45 es su equivalente electrónico. B14 corresponde a regímenes especiales, no a entidades gubernamentales.</p></div>
            <div class="space-y-4 p-6">
                @forelse($company->fiscalAuthorizations as $authorization)
                    @php($rangeTotal = $authorization->authorized_to - $authorization->authorized_from + 1)
                    @php($consumedPercent = $rangeTotal ? min(100, round($authorization->used_count / $rangeTotal * 100, 1)) : 0)
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <div class="flex justify-between gap-4"><div><b class="rounded bg-slate-900 px-2 py-1 text-xs text-white">{{ $authorization->document_type }}</b> <b>{{ $authorization->series }}</b><p class="mt-2 text-xs text-slate-500">Rango: {{ number_format($authorization->authorized_from) }} — {{ number_format($authorization->authorized_to) }}</p><p class="text-xs text-slate-500">Registro: {{ $authorization->registered_at?->format('d/m/Y') ?: $authorization->created_at->format('d/m/Y') }} · Vencimiento: {{ $authorization->valid_until?->format('d/m/Y') ?: 'No definido' }}</p></div><div class="text-right"><b>{{ $authorization->remaining_count }}</b><p class="text-[10px] text-slate-500">disponibles</p></div></div>
                        <div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full transition-all duration-500 {{ $consumedPercent >= 85 ? 'bg-red-500' : ($consumedPercent >= 60 ? 'bg-amber-500' : 'bg-blue-600') }}" data-fiscal-width="{{ $consumedPercent }}"></div></div><div class="mt-2 text-xs text-slate-500">{{ $authorization->used_count }} utilizados · {{ $consumedPercent }}% consumido</div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" 
                                class="edit-fiscal rounded-lg bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700 hover:bg-blue-100 transition" 
                                data-id="{{ $authorization->id }}"
                                data-type="{{ $authorization->document_type }}"
                                data-series="{{ $authorization->series }}"
                                data-from="{{ $authorization->authorized_from }}"
                                data-to="{{ $authorization->authorized_to }}"
                                data-registered="{{ $authorization->registered_at?->format('Y-m-d') ?: $authorization->created_at->format('Y-m-d') }}"
                                data-valid="{{ $authorization->valid_until?->format('Y-m-d') }}"
                                data-used="{{ $authorization->used_count }}"
                                data-url="{{ route('company.fiscal.update', $authorization) }}">
                                Editar
                            </button>
                            <form method="post" action="{{ route('company.fiscal.toggle', $authorization) }}">@csrf @method('PATCH')<input type="hidden" name="_tab" value="fiscal-panel"><button class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold">{{ $authorization->active ? 'Desactivar' : 'Activar' }}</button></form>
                            <form method="post" action="{{ route('company.fiscal.delete', $authorization) }}">@csrf @method('DELETE')<input type="hidden" name="_tab" value="fiscal-panel"><button type="submit" class="delete-fiscal rounded-lg bg-red-50 px-3 py-1.5 text-xs font-bold text-red-700" data-used="{{ $authorization->used_count }}">Eliminar</button></form>
                        </div>
                    </div>
                @empty
                    <p class="rounded-xl bg-amber-50 p-5 text-sm text-amber-800">No hay autorizaciones registradas.</p>
                @endforelse
            </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><h2 class="text-lg font-bold">Registrar autorización</h2><p class="mt-1 text-sm text-slate-500">La fecha de registro y la fecha de vencimiento son diferentes.</p><form class="mt-5 space-y-3" method="post" enctype="multipart/form-data" action="{{ route('company.fiscal.store') }}">@csrf<input type="hidden" name="_tab" value="fiscal-panel"><select class="company-input" name="document_type" required><option value="">Seleccione el tipo de comprobante</option><option value="E31">E31 · Crédito fiscal electrónico</option><option value="E32">E32 · Consumo electrónico</option><option value="E33">E33 · Nota de débito electrónica</option><option value="E34">E34 · Nota de crédito electrónica</option><option value="E41">E41 · Compras electrónicas</option><option value="E43">E43 · Gastos menores electrónico</option><option value="E44">E44 · Regímenes especiales electrónico</option><option value="E45">E45 · Gubernamental electrónico</option><option value="E46">E46 · Exportaciones electrónico</option><option value="E47">E47 · Pagos al exterior electrónico</option><option value="B01">B01 · Crédito fiscal (Contingencia)</option><option value="B02">B02 · Consumo (Contingencia)</option><option value="B04">B04 · Nota de crédito (Contingencia)</option><option value="B14">B14 · Regímenes especiales (Contingencia)</option><option value="B15">B15 · Gubernamental</option></select><input class="company-input" name="series" placeholder="Ej. E32, E31 o B15" required><div class="grid grid-cols-2 gap-3"><input class="company-input" type="number" name="authorized_from" placeholder="Desde: 1" required><input class="company-input" type="number" name="authorized_to" placeholder="Hasta: 1000" required></div><label>Fecha de registro<input class="company-input" type="date" name="registered_at" value="{{ now()->format('Y-m-d') }}" required></label><label>Fecha de vencimiento<input class="company-input" type="date" name="valid_until" required></label><input class="company-input" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png"><button class="w-full rounded-xl bg-slate-900 px-4 py-3 font-bold text-white">Guardar autorización</button></form></div>
    </div>
</section>

<section id="ecf-panel" role="tabpanel" class="company-panel {{ $activeCompanyTab === 'ecf-panel' ? '' : 'hidden' }}">
    @if(isset($fiscalUsage) && $fiscalUsage['included'] > 0)
        <div class="mb-6 rounded-2xl border {{ $fiscalUsage['is_limit_reached'] ? ($fiscalUsage['allow_overage'] ? 'border-amber-300 bg-amber-50' : 'border-red-300 bg-red-50') : 'border-slate-200 bg-white' }} p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Cupo Fiscal del Plan</span>
                        @if($fiscalUsage['is_limit_reached'])
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $fiscalUsage['allow_overage'] ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800' }}">
                                {{ $fiscalUsage['allow_overage'] ? 'Cupo Superado (Recargo Activo)' : 'Límite Alcanzado' }}
                            </span>
                        @else
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800">
                                Normal
                            </span>
                        @endif
                    </div>
                    <h3 class="mt-1 text-lg font-black text-slate-900">
                        {{ $fiscalUsage['used'] }} emitidos / {{ $fiscalUsage['included'] }} comprobantes incluidos
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $fiscalUsage['warning_message'] }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 text-right">
                        <span class="block text-xs text-slate-400 font-bold uppercase">Restantes gratis</span>
                        <span class="text-base font-black text-slate-800">{{ $fiscalUsage['remaining'] }}</span>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 text-right">
                        <span class="block text-xs text-slate-400 font-bold uppercase">Excedentes</span>
                        <span class="text-base font-black {{ $fiscalUsage['extra'] > 0 ? 'text-amber-700' : 'text-slate-800' }}">{{ $fiscalUsage['extra'] }}</span>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 text-right">
                        <span class="block text-xs text-slate-400 font-bold uppercase">Recargo acumulado</span>
                        <span class="text-base font-black {{ $fiscalUsage['extra_amount'] > 0 ? 'text-amber-700' : 'text-slate-800' }}">RD$ {{ number_format($fiscalUsage['extra_amount'], 2) }}</span>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if(($ecfProviderName ?? '') === 'ZarelaFact' || ($isZarelaFact ?? true))
        <div class="mb-6 rounded-2xl border border-blue-200 bg-blue-50 p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold text-blue-950">1. Vinculación de Cuenta Fiscal en ZarelaFact</h3>
                    <p class="mt-1 text-sm text-blue-800">RNC: <b>{{ $company->tax_id }}</b> · Razón Social: <b>{{ $company->legal_name }}</b></p>
                    <p class="text-xs text-blue-700">ID del cliente (Tenant): <code class="font-mono bg-blue-100 px-1 py-0.5 rounded">{{ $company->external_tenant_id ?: $company->ensureExternalTenantId() }}</code></p>
                </div>
                <div>
                    @if($company->zarelafact_fiscal_account_id)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3.5 py-1.5 text-xs font-bold text-emerald-800">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                            Vinculada ({{ Str::limit($company->zarelafact_fiscal_account_id, 12) }})
                        </span>
                    @else
                        <button type="button" id="btn-provision-zarela" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white shadow hover:bg-blue-700 transition">
                            Vincular Empresa Ahora
                        </button>
                    @endif
                </div>
            </div>
            <div id="provision-status" class="hidden mt-3 text-xs font-semibold p-3 rounded-xl"></div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2 mb-6">
            <!-- Subida de Certificado .p12 Directa -->
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="border-b border-slate-100 pb-3 mb-4">
                    <h3 class="font-bold text-slate-900">2. Carga Segura de Certificado Digital (.p12)</h3>
                    <p class="text-xs text-slate-500 mt-1">El archivo .p12 y su contraseña viajan directamente desde su navegador a ZarelaFact. Nuestro servidor nunca los almacena ni los procesa.</p>
                </div>
                <form id="form-cert-upload" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Archivo de Certificado (.p12 o .pfx)</label>
                        <input type="file" id="cert-file" accept=".p12,.pfx" required class="company-input text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Contraseña del Certificado</label>
                        <input type="password" id="cert-passphrase" required placeholder="Contraseña privada del .p12" class="company-input text-xs">
                    </div>
                    <button type="submit" id="btn-cert-upload" class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white shadow hover:bg-slate-800 transition">
                        Instalar Certificado en ZarelaFact
                    </button>
                    <div id="cert-upload-status" class="hidden text-xs font-semibold p-3 rounded-xl"></div>
                </form>
            </div>

            <!-- Certificación DGII Asistida -->
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="border-b border-slate-100 pb-3 mb-4">
                        <h3 class="font-bold text-slate-900">3. Asistente de Certificación DGII</h3>
                        <p class="text-xs text-slate-500 mt-1">Abra el asistente guiado de ZarelaFact para postularse, subir el set de pruebas y activar la emisión de e-CF ante la DGII.</p>
                    </div>
                    <div class="text-sm space-y-2">
                        <div class="flex justify-between text-xs"><span class="text-slate-500">Estado de Producción:</span><span class="font-bold uppercase text-slate-800" id="prod-state-label">{{ $company->zarelafact_production_state ?: 'inactive' }}</span></div>
                        <p class="text-xs text-slate-500">Al completar todos los pasos requeridos por la DGII, la producción se activará automáticamente sin configuraciones manuales adicionales.</p>
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100">
                    <button type="button" id="btn-open-certification" class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white shadow hover:bg-emerald-700 transition">
                        Abrir Asistente de Pasos DGII
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal / Contenedor Iframe de Certificación DGII -->
        <div id="cert-iframe-container" class="hidden mb-6 rounded-2xl border border-emerald-200 bg-white p-4 shadow-lg">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h4 class="text-sm font-bold text-slate-900">Asistente de Certificación DGII (ZarelaFact)</h4>
                    <p class="text-xs text-slate-500">Sesión segura y aislada para la cuenta fiscal de su empresa.</p>
                </div>
                <div class="flex items-center gap-2">
                    <a id="btn-open-external-cert" href="#" target="_blank" rel="noopener noreferrer" class="hidden text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 px-3 py-1.5 rounded-lg border border-emerald-200">
                        Abrir en pestaña nueva ↗
                    </a>
                    <button type="button" id="btn-close-cert-iframe" class="text-slate-400 hover:text-slate-700 text-sm font-bold px-2 py-1">
                        Cerrar ✕
                    </button>
                </div>
            </div>
            <div class="mt-3 relative h-[650px]">
                <div id="iframe-loading" class="absolute inset-0 flex items-center justify-center bg-slate-50 text-slate-500 text-sm font-semibold">
                    Cargando asistente de certificación de ZarelaFact...
                </div>
                <iframe id="cert-iframe" class="w-full h-full rounded-xl border border-slate-200" src="" frameborder="0" allow="clipboard-read; clipboard-write"></iframe>
            </div>
        </div>
    @else
        {{-- Asistente Guiado de Certificación DGII con MSeller e-CF --}}
        <div class="mb-6 grid gap-6 lg:grid-cols-3">
            <div class="rounded-2xl border border-blue-200 bg-blue-50/70 p-6 shadow-sm lg:col-span-2 space-y-4">
                <div class="border-b border-blue-200 pb-4">
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-700">Facturación Electrónica · Ley 32-23</p>
                    <h3 class="mt-1 text-lg font-black text-slate-900">Asistente de Emisión e-CF</h3>
                    <p class="mt-1 text-xs text-slate-600">Siga estos 4 pasos guiados para activar la emisión de facturas electrónicas de su estación.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 text-xs">
                    {{-- Paso 1: RNC --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-slate-900">Paso 1 · Identidad Fiscal</span>
                            @if($company->tax_verified_at)
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">✓ Verificado</span>
                            @else
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Pendiente</span>
                            @endif
                        </div>
                        <p class="text-slate-600">RNC: <b class="font-mono text-slate-900">{{ $company->tax_id ?: 'No configurado' }}</b></p>
                        <p class="text-slate-600">Razón Social: <b class="text-slate-900">{{ $company->legal_name }}</b></p>
                        @if(! $company->tax_verified_at)
                            <p class="text-[11px] text-amber-700 font-semibold pt-1">
                                Vaya a la pestaña "Datos de la empresa" y presione "Validar con DGII".
                            </p>
                        @endif
                    </div>

                    {{-- Paso 2: Certificado Digital .p12 --}}
                    <div class="rounded-xl border {{ $company->hasActiveCertificate() ? 'border-emerald-200 bg-emerald-50/50' : 'border-blue-200 bg-white' }} p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-slate-900">Paso 2 · Certificado Digital (.p12)</span>
                            @if($company->hasActiveCertificate())
                                <span class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-bold text-white">✓ Activo</span>
                            @else
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Requerido</span>
                            @endif
                        </div>
                        @if($company->hasActiveCertificate())
                            <p class="text-slate-700 font-semibold truncate" title="{{ $company->ecf_certificate_subject }}">
                                Titular: <b>{{ $company->ecf_certificate_subject }}</b>
                            </p>
                            <p class="text-[11px] text-slate-600">
                                Vigente hasta el <b>{{ $company->ecf_certificate_expires_at?->format('d/m/Y') }}</b> ({{ $company->certificateDaysRemaining() }} días restantes).
                            </p>
                            <details class="pt-1">
                                <summary class="font-bold text-blue-700 cursor-pointer hover:underline text-[11px]">Renovar o cambiar certificado</summary>
                                <form method="post" action="{{ route('company.ecf.certificate.upload') }}" enctype="multipart/form-data" class="mt-2 space-y-2 rounded-lg border border-slate-200 bg-white p-3">
                                    @csrf
                                    <input type="hidden" name="_tab" value="ecf-panel">
                                    <label class="block font-semibold text-slate-700">Nuevo archivo .p12 o .pfx<input type="file" name="certificate_file" accept=".p12,.pfx" required class="company-input text-xs mt-1"></label>
                                    <label class="block font-semibold text-slate-700">Contraseña del certificado<input type="password" name="certificate_password" required autocomplete="new-password" placeholder="Contraseña privada" class="company-input text-xs mt-1 font-mono"></label>
                                    <button class="rounded-xl bg-slate-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-slate-800">Instalar nuevo .p12</button>
                                </form>
                            </details>
                        @else
                            <p class="text-slate-600 text-[11px]">
                                Suba su archivo .p12 o .pfx tributario emitido por la Cámara de Comercio o entidad autorizada.
                            </p>
                            <form method="post" action="{{ route('company.ecf.certificate.upload') }}" enctype="multipart/form-data" class="space-y-2 pt-1">
                                @csrf
                                <input type="hidden" name="_tab" value="ecf-panel">
                                <label class="block text-slate-700 font-semibold">Archivo .p12 o .pfx<input type="file" name="certificate_file" accept=".p12,.pfx" required class="company-input text-xs mt-1"></label>
                                <label class="block text-slate-700 font-semibold">Contraseña privada<input type="password" name="certificate_password" required autocomplete="new-password" placeholder="Contraseña del .p12" class="company-input text-xs mt-1 font-mono"></label>
                                <p class="text-[10px] text-slate-500">🔒 Se instala directamente en su subcuenta de facturación. No se guarda su clave en el servidor.</p>
                                <button class="w-full rounded-xl bg-blue-600 px-3 py-2 text-xs font-bold text-white hover:bg-blue-700">
                                    Cargar e Instalar Certificado
                                </button>
                            </form>
                        @endif
                    </div>

                    {{-- Paso 3: Acompañamiento DGII --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-slate-900">Paso 3 · Habilitación DGII</span>
                            @if($company->isElectronicIssuerInProduction())
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">Producción</span>
                            @else
                                <span class="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-800">Asistido</span>
                            @endif
                        </div>
                        <p class="text-slate-700 leading-relaxed">
                            @if($company->isElectronicIssuerInProduction())
                                <b>Estación Autorizada:</b> Emite facturas electrónicas oficiales en producción ante la DGII.
                            @else
                                <b>Gestión con su proveedor:</b> Nuestro equipo técnico gestiona la postulación y el set de pruebas oficiales en la DGII por usted.
                            @endif
                        </p>
                    </div>

                    {{-- Paso 4: Pruebas y Emisión --}}
                    <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-slate-900">Paso 4 · Pruebas y Emisión</span>
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-700">{{ $company->activeMsellerEnvironment() }}</span>
                        </div>
                        <p class="text-slate-600">
                            Pruebe la comunicación emitiendo una factura de consumo (E32) de prueba con código QR oficial.
                        </p>
                        @if(! $company->hasActiveCertificate())
                            <p class="text-[11px] font-bold text-amber-700">
                                ⚠ Cargue su certificado .p12 en el Paso 2 para poder emitir la factura de prueba.
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Botones de Acción --}}
                <div class="flex flex-wrap gap-2.5 pt-2 border-t border-blue-200">
                    <button type="button" id="btn-mseller-test-conn" class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                        Probar Conexión Fiscal
                    </button>
                    @if($company->hasActiveCertificate())
                        <button type="button" id="btn-mseller-test-inv" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-700">
                            Validar Factura de Prueba (E32)
                        </button>
                    @else
                        <button type="button" disabled class="rounded-xl bg-slate-200 px-4 py-2.5 text-xs font-bold text-slate-400 cursor-not-allowed" title="Instale primero su certificado .p12">
                            Validar Factura de Prueba (Requiere .p12)
                        </button>
                    @endif
                    <form method="post" action="{{ route('company.ecf.mseller.sync') }}" class="inline">
                        @csrf
                        <input type="hidden" name="_tab" value="ecf-panel">
                        <button class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-800 hover:bg-slate-50">
                            Sincronizar Estados Pendientes
                        </button>
                    </form>
                    <button type="button" id="btn-company-reconcile-dgii" class="rounded-xl border border-blue-300 bg-blue-50 px-4 py-2.5 text-xs font-bold text-blue-900 hover:bg-blue-100">
                        🔎 Validar pendientes ante DGII (Lotes)
                    </button>
                </div>
                <div id="company-reconcile-box" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 text-xs space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold text-slate-700">Conciliación de pendientes DGII:</span>
                        <div class="flex flex-wrap gap-2">
                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-bold text-amber-800">Pendientes: <b id="company-rec-pending">{{ number_format((int) ($ecfStats['pending'] ?? 0)) }}</b></span>
                            @if((int) ($ecfStats['not_found'] ?? 0) > 0)
                                <span class="rounded-full bg-orange-100 px-2.5 py-0.5 font-bold text-orange-800">No encontrados (DGII 0): {{ number_format((int) ($ecfStats['not_found'] ?? 0)) }}</span>
                            @endif
                        </div>
                    </div>
                    <div id="company-reconcile-progress-wrap" class="hidden space-y-1.5">
                        <div class="h-2 overflow-hidden rounded-full bg-slate-200">
                            <div id="company-reconcile-bar" class="h-full bg-blue-600 transition-all duration-300" style="width: 0%"></div>
                        </div>
                        <p id="company-reconcile-msg" class="text-[11px] font-semibold text-slate-600"></p>
                    </div>
                </div>
                <div id="mseller-diag-status" class="hidden rounded-xl p-3 text-xs font-semibold"></div>
            </div>

            {{-- Control de Contingencia Decreto 587-24 --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-widest text-amber-700">Decreto 587-24 · Norma 01-2020</p>
                <h3 class="mt-1 text-base font-black text-slate-900">Modo de Contingencia Fiscal</h3>
                <p class="mt-1 text-xs text-slate-500">En falla de internet el POS encola hasta 72h automáticamente. Use Serie B solo ante contingencia extraordinaria notificada a la DGII.</p>

                <form method="post" action="{{ route('company.ecf.contingency') }}" class="mt-4 space-y-3" autocomplete="off">
                    @csrf @method('PUT')
                    <input type="hidden" name="_tab" value="ecf-panel">
                    <label class="block text-xs font-bold text-slate-700">
                        Estado operativo
                        <select name="contingency_mode" class="company-input text-xs">
                            <option value="none" @selected(($company->contingency_mode ?? 'none') === 'none')>Operación Normal (e-CF en línea)</option>
                            <option value="connectivity_72h" @selected(($company->contingency_mode ?? '') === 'connectivity_72h')>Contingencia Conectividad (Cola 72h)</option>
                            <option value="serie_b_15d" @selected(($company->contingency_mode ?? '') === 'serie_b_15d')>Contingencia Serie B (Hasta 15 días)</option>
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-700">
                        Motivo de auditoría
                        <input name="reason" minlength="8" maxlength="255" required placeholder="Ej. Falla proveedor internet estación" class="company-input text-xs">
                    </label>
                    <label class="block text-xs font-bold text-slate-700">
                        Contraseña administrativa
                        <input type="password" name="admin_password" required autocomplete="new-password" placeholder="Confirme su contraseña" class="company-input text-xs">
                    </label>
                    <button class="w-full rounded-xl bg-amber-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-amber-700">
                        Actualizar Contingencia
                    </button>
                </form>
            </div>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 bg-blue-50 p-6">
                <p class="text-xs font-bold uppercase tracking-widest text-blue-700">Facturación electrónica</p>
                <h2 class="mt-1 text-xl font-black text-slate-900">Documentos e-CF con {{ $ecfProviderName ?? 'MSeller' }}</h2>
                <p class="mt-2 text-sm text-slate-600">Las facturas E31, E32 y E45 se validan y envían desde el proceso seguro de la aplicación.</p>
            </div>
            <div class="space-y-3 p-6">
                @forelse($ecfDocuments as $document)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4">
                        <div>
                            <b>{{ $document->encf ?: 'Pendiente de e-NCF' }}</b>
                            <p class="text-xs text-slate-500">{{ $document->document_type }} · {{ $document->invoice?->customer_name ?: 'Consumidor final' }} · {{ $document->created_at->format('d/m/Y H:i') }}</p>
                            @if($document->security_code || $document->signed_date)
                                <p class="mt-1 text-[11px] font-mono text-slate-600">
                                    @if($document->security_code)Cód. Seguridad: <b>{{ $document->security_code }}</b>@endif
                                    @if($document->signed_date) · Firma: {{ $document->signed_date }}@endif
                                </p>
                            @endif
                            @if($document->last_error)<p class="mt-1 text-xs font-semibold text-red-700">{{ $document->last_error }}</p>@endif
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-bold {{ in_array($document->status, ['accepted', 'accepted_conditional'], true) ? 'bg-emerald-50 text-emerald-700' : (in_array($document->status, ['rejected', 'error'], true) ? 'bg-red-50 text-red-700' : ($document->status === 'not_found' ? 'bg-orange-50 text-orange-800' : 'bg-amber-50 text-amber-700')) }}">{{ $document->statusLabel() }}</span>
                    </div>
                @empty
                    <p class="rounded-xl bg-slate-50 p-5 text-sm text-slate-600">Todavía no hay documentos e-CF registrados.</p>
                @endforelse
            </div>
        </div>

        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-700">Respaldo contable oficial</p>
                <h2 class="mt-1 text-lg font-black text-slate-900">Exportar / Enviar Copia de Seguridad en ZIP (Mes a Mes · Por Tipo)</h2>
                <p class="mt-1 text-xs text-slate-500">Genera carpetas organizadas por mes calendario (<code>YYYY-MM_Mes</code>) y subcarpetas por tipo de comprobante (<code>E31</code>, <code>E32</code>, <code>E34</code>, Serie B...) con sus PDF oficiales e índices CSV.</p>
            </div>
            <div data-fiscal-backup-container class="space-y-3">
            <form
                id="company-backup-form"
                data-fiscal-backup-form
                method="post"
                action="{{ route('company.backups.download') }}"
                data-prepare-url="{{ route('company.backups.prepare') }}"
                data-download-url="{{ route('company.backups.download') }}"
                data-email-url="{{ route('company.backups.email') }}"
                class="grid gap-3 md:grid-cols-4 items-end"
            >
                @csrf
                <label class="text-xs font-bold text-slate-700">Modo de período
                    <select name="period_mode" class="company-input mt-1 text-xs">
                        <option value="month" selected>Mes calendario completo</option>
                        <option value="range">Rango de fechas específico</option>
                    </select>
                </label>
                <label class="text-xs font-bold text-slate-700">Mes (YYYY-MM)
                    <input type="month" name="month" value="{{ now()->format('Y-m') }}" class="company-input mt-1 text-xs">
                </label>
                <label class="text-xs font-bold text-slate-700">Desde (opcional rango)
                    <input type="date" name="date_from" class="company-input mt-1 text-xs">
                </label>
                <label class="text-xs font-bold text-slate-700">Hasta (opcional rango)
                    <input type="date" name="date_to" class="company-input mt-1 text-xs">
                </label>
                <label class="text-xs font-bold text-slate-700 md:col-span-2">Correo destino (opcional; vacío = correo de respaldo de la empresa)
                    <input type="email" name="recipient_email" value="{{ $company->backup_email ?: $company->email }}" placeholder="contabilidad@empresa.com" class="company-input mt-1 text-xs">
                </label>
                <div class="flex flex-wrap gap-2 md:col-span-2 justify-end">
                    <button type="submit" formaction="{{ route('company.backups.download') }}" data-backup-action="download" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-800 hover:bg-slate-50">
                        ⬇️ Descargar ZIP Contable
                    </button>
                    <button type="submit" formaction="{{ route('company.backups.email') }}" data-backup-action="email" class="rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-blue-700">
                        📧 Enviar ZIP por Correo
                    </button>
                </div>
            </form>
            <div data-backup-progress class="hidden rounded-xl border border-blue-200 bg-white p-3 space-y-2">
                <div class="flex items-center justify-between gap-2 text-xs">
                    <span data-backup-msg class="font-bold text-slate-700">Preparando respaldo contable...</span>
                    <span data-backup-pct class="font-black text-blue-700">0%</span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                    <div data-backup-bar class="h-full w-0 rounded-full bg-blue-600 transition-all duration-200"></div>
                </div>
                <a data-backup-link href="#" class="hidden inline-flex items-center gap-1 text-xs font-bold text-blue-700 underline">
                    ⬇️ Descargar archivo ZIP manualmente
                </a>
            </div>
            </div>
        </div>
        <div class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Emisión Electrónica</p>
                        <h2 class="mt-1 text-lg font-black text-slate-900">{{ $ecfProviderName ?? 'MSeller e-CF' }}</h2>
                    </div>
                    @if($company->isElectronicIssuerInProduction())
                        <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">Producción DGII</span>
                    @elseif($company->hasActiveCertificate())
                        <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">En Certificación</span>
                    @else
                        <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-700">Pendiente .p12</span>
                    @endif
                </div>
                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Ambiente</dt>
                        <dd class="font-bold text-slate-800">{{ ($isZarelaFact ?? false) ? ($ecfEnvironment ?? 'testecf') : $company->activeMsellerEnvironment() }}</dd>
                    </div>
                    @if(!empty($ecfExtraInfo))
                        @foreach($ecfExtraInfo as $label => $val)
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ $label }}</dt><dd class="font-bold text-xs truncate max-w-[180px]">{{ $val }}</dd></div>
                        @endforeach
                    @endif
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Certificado Digital</dt>
                        <dd class="font-bold">
                            @if($company->hasActiveCertificate())
                                <span class="text-emerald-700">✓ Activo ({{ $company->certificateDaysRemaining() }}d)</span>
                            @else
                                <span class="text-amber-700">No instalado</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Estado DGII</dt>
                        <dd class="font-bold text-slate-800">
                            {{ $company->isElectronicIssuerInProduction() ? 'Emisor Homologado' : 'Proceso de Habilitación' }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">Conexión Fiscal</dt>
                        <dd class="font-bold text-emerald-700">En línea</dd>
                    </div>
                </dl>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-xs text-slate-600 space-y-2">
                <div class="flex items-center gap-2 font-bold text-slate-900">
                    <svg class="h-4 w-4 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                    <span>Garantía de Seguridad y Privacidad</span>
                </div>
                <p class="leading-relaxed">
                    Su archivo .p12 y contraseña son transferidos de forma directa y cifrada hacia la infraestructura certificada de facturación.
                </p>
                <p class="text-[11px] text-slate-500">
                    GLP Control no almacena su clave privada en bases de datos locales ni en archivos del servidor.
                </p>
            </div>
        </div>
    </div>
</section>

<section id="templates-panel" role="tabpanel" class="company-panel {{ $activeCompanyTab === 'templates-panel' ? '' : 'hidden' }}">
    <div class="mb-5 rounded-2xl border border-blue-100 bg-blue-50 p-5"><div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-xs font-bold uppercase tracking-widest text-blue-700">Personalización de factura</p><h2 class="mt-1 text-xl font-black text-slate-900">Elige un estilo y visualízalo antes de guardarlo</h2><p class="mt-1 text-sm text-slate-600">Las tres opciones están preparadas para impresión A4. Puedes cambiar nombre, colores, formato y contenido informativo.</p></div><span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-blue-700 shadow-sm">{{ $templates->count() }} estilos disponibles</span></div></div>

    <div class="grid items-start gap-6 xl:grid-cols-[310px_minmax(0,1fr)]">
        <div class="space-y-3" aria-label="Estilos de factura">
            @foreach($templates as $template)
                <button type="button" class="template-option w-full rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md {{ $selectedTemplateId === $template->id ? 'border-blue-600 ring-2 ring-blue-100' : 'border-slate-200' }}" data-template-id="{{ $template->id }}">
                    <span class="flex items-center justify-between gap-3"><span class="font-bold text-slate-900">{{ $template->name }}</span>@if($selectedTemplateId === $template->id)<span class="rounded-full bg-blue-600 px-2 py-1 text-[10px] font-bold text-white">Activa</span>@endif</span>
                    <span class="mt-2 block text-xs leading-5 text-slate-500">{{ $template->description }}</span>
                    @php($safePrimary = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $template->primary_color) ? $template->primary_color : '#111827')
                    @php($safeAccent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $template->accent_color) ? $template->accent_color : '#2563eb')
                    <span class="mt-3 flex gap-2"><i class="h-5 w-5 rounded-full border border-white shadow" data-dot-color="{{ $safePrimary }}"></i><i class="h-5 w-5 rounded-full border border-white shadow" data-dot-color="{{ $safeAccent }}"></i><span class="text-xs font-semibold text-slate-500">{{ $template->paper_size === 'LASER_80MM' ? 'Recibo 80 mm' : ($template->paper_size ?: 'A4') }}</span></span>
                </button>
            @endforeach
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-widest text-slate-400">Vista previa en vivo</p><h2 id="preview-template-name" class="mt-1 text-xl font-black text-slate-900">Factura A4</h2></div><span id="preview-template-format" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">A4 · Láser B/N</span></div>
            <div id="invoice-preview" class="invoice-preview mx-auto max-w-[760px] border border-slate-300 bg-white p-5 shadow-inner sm:p-8" aria-live="polite"></div>
            <div class="mt-5 flex flex-wrap justify-end gap-2"><button type="button" id="edit-template-button" class="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-200">Editar estilo</button><form id="select-template-form" method="post" action="">@csrf<input type="hidden" name="_tab" value="templates-panel"><button id="select-template-button" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-blue-700">Usar esta plantilla</button></form></div>
        </div>
    </div>
</section>

<div id="template-edit-modal" data-modal-dialog class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="template-modal-title">
    <div class="w-full max-w-xl max-h-[92dvh] overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
        <div class="flex items-start justify-between gap-4"><div><p class="text-xs font-bold uppercase tracking-widest text-blue-600">Configuración visual</p><h2 id="template-modal-title" class="mt-1 text-xl font-black text-slate-900">Editar plantilla</h2></div><button type="button" id="close-template-modal" class="rounded-lg px-2 py-1 text-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">×</button></div>
        <form id="template-edit-form" class="mt-5 grid gap-4 sm:grid-cols-2" method="post">@csrf @method('PUT')<input type="hidden" name="_tab" value="templates-panel">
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

<div id="fiscal-edit-modal" data-modal-dialog class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="fiscal-modal-title">
    <div class="w-full max-w-xl max-h-[92dvh] overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Comprobantes Fiscales</p>
                <h2 id="fiscal-modal-title" class="mt-1 text-xl font-black text-slate-900">Modificar Autorización Fiscal</h2>
            </div>
            <button type="button" id="close-fiscal-modal" class="rounded-lg px-2 py-1 text-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">×</button>
        </div>
        
        <form id="fiscal-edit-form" class="mt-5 space-y-4" method="post" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <input type="hidden" name="_tab" value="fiscal-panel">
            
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="text-xs font-bold text-slate-600">Tipo de comprobante</label>
                    <select id="fiscal-edit-type" class="company-input" name="document_type" required>
                        <option value="E31">E31 · Crédito fiscal electrónico</option>
                        <option value="E32">E32 · Consumo electrónico</option>
                        <option value="E33">E33 · Nota de débito electrónica</option>
                        <option value="E34">E34 · Nota de crédito electrónica</option>
                        <option value="E41">E41 · Compras electrónicas</option>
                        <option value="E43">E43 · Gastos menores electrónico</option>
                        <option value="E44">E44 · Regímenes especiales electrónico</option>
                        <option value="E45">E45 · Gubernamental electrónico</option>
                        <option value="E46">E46 · Exportaciones electrónico</option>
                        <option value="E47">E47 · Pagos al exterior electrónico</option>
                        <option value="B01">B01 · Crédito fiscal (Contingencia)</option>
                        <option value="B02">B02 · Consumo (Contingencia)</option>
                        <option value="B04">B04 · Nota de crédito (Contingencia)</option>
                        <option value="B14">B14 · Regímenes especiales (Contingencia)</option>
                        <option value="B15">B15 · Gubernamental</option>
                    </select>
                </div>
                <div>
                    <label class="text-xs font-bold text-slate-600">Serie</label>
                    <input id="fiscal-edit-series" class="company-input" name="series" placeholder="Ej. B15 o E32" required>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="text-xs font-bold text-slate-600">Desde (Inicio)</label>
                    <input id="fiscal-edit-from" class="company-input" type="number" name="authorized_from" required min="1">
                </div>
                <div>
                    <label class="text-xs font-bold text-slate-600">Hasta (Límite)</label>
                    <input id="fiscal-edit-to" class="company-input" type="number" name="authorized_to" required min="1">
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="text-xs font-bold text-slate-600">Fecha de registro</label>
                    <input id="fiscal-edit-registered" class="company-input" type="date" name="registered_at" required>
                </div>
                <div>
                    <label class="text-xs font-bold text-slate-600">Fecha de vencimiento</label>
                    <input id="fiscal-edit-valid" class="company-input" type="date" name="valid_until" required>
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-slate-600">Documento de resolución DGII (opcional)</label>
                <input class="company-input" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png">
                <small class="text-[11px] text-slate-400">Suba un nuevo archivo si desea reemplazar el documento de resolución anterior.</small>
            </div>

            {{-- Contenedor de contraseña si ya tiene comprobantes emitidos --}}
            <div id="fiscal-password-container" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-4">
                <p id="fiscal-password-notice" class="text-xs font-semibold text-amber-900 mb-2">
                    Esta autorización ya cuenta con comprobantes emitidos. Por seguridad contable, debe ingresar su contraseña administrativa para autorizar la modificación:
                </p>
                <input id="fiscal-edit-password" class="company-input bg-white" type="password" name="admin_password" placeholder="Contraseña de su usuario administrador">
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" id="cancel-fiscal-modal" class="rounded-xl border border-slate-200 px-4 py-2.5 font-bold text-slate-600 hover:bg-slate-50 transition">
                    Cancelar
                </button>
                <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white hover:bg-blue-700 shadow-sm transition">
                    Guardar cambios
                </button>
            </div>
        </form>
    </div>
</div>

<style nonce="{{ $cspNonce ?? '' }}">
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

<div id="company-config-data" 
    class="hidden"
    data-config="{{ json_encode([
        'templates' => $templateData,
        'companyName' => $company->trade_name ?: $company->legal_name,
        'companyTaxId' => $company->tax_id ?: '1-01-00000-0',
        'companyAddress' => $company->address ?: 'Direccion fiscal de la empresa',
        'companyPhone' => $company->phone ?: 'Telefono no registrado',
        'companyLogoUrl' => $company->logo_path ? route('company.logo') : null,
        'previewQrUrl' => route('invoices.preview.qr'),
        'selectedTemplateId' => $selectedTemplateId,
        'templateBaseUrl' => url('/company/templates'),
    ]) }}">
</div>

<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const panels = document.querySelectorAll('.company-panel');
    const tabs = document.querySelectorAll('.company-tab');
    const activateCompanyPanel = (panelId, syncHash = false) => {
        panels.forEach((panel) => panel.classList.toggle('hidden', panel.id !== panelId));
        tabs.forEach((item) => {
            const active = item.dataset.panel === panelId;
            item.classList.toggle('company-tab-active', active);
            item.setAttribute('aria-selected', String(active));
        });
        if (syncHash) {
            try { history.replaceState(null, '', '#' + panelId); } catch (_) {}
        }
    };
    tabs.forEach((tab) => tab.addEventListener('click', () => {
        if (tab.dataset.panel) activateCompanyPanel(tab.dataset.panel, true);
    }));
    const hashPanel = window.location.hash ? window.location.hash.slice(1) : '';
    if (hashPanel && document.querySelector(`.company-tab[data-panel="${hashPanel}"]`) && !document.querySelector('[role="alert"]')) {
        activateCompanyPanel(hashPanel, false);
    }

    document.querySelectorAll('[data-fiscal-width]').forEach((el) => {
        el.style.width = el.getAttribute('data-fiscal-width') + '%';
    });
    document.querySelectorAll('[data-dot-color]').forEach((el) => {
        el.style.backgroundColor = el.getAttribute('data-dot-color');
    });

    const configEl = document.getElementById('company-config-data');
    const config = configEl ? JSON.parse(configEl.dataset.config || '{}') : {};
    const templates = config.templates || [];
    const companyName = config.companyName || '';
    const companyTaxId = config.companyTaxId || '';
    const companyAddress = config.companyAddress || '';
    const companyPhone = config.companyPhone || '';
    const companyLogoUrl = config.companyLogoUrl || null;
    const previewQrUrl = config.previewQrUrl || '';
    const selectedTemplateId = config.selectedTemplateId || null;
    const templateBaseUrl = config.templateBaseUrl || '';

    const preview = document.getElementById('invoice-preview');
    const previewName = document.getElementById('preview-template-name');
    const previewFormat = document.getElementById('preview-template-format');
    const selectForm = document.getElementById('select-template-form');
    const selectButton = document.getElementById('select-template-button');
    let currentTemplate = templates.find((item) => String(item.id) === String(selectedTemplateId)) || templates[0];

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (character) => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', "'":'&#039;', '"':'&quot;' }[character]));
    const buildInvoicePreview = (template, isLaser) => {
        const logo = companyLogoUrl ? `<img src="${escapeHtml(companyLogoUrl)}" alt="Logo" class="mx-auto mb-3 h-12 max-w-24 object-contain">` : '';
        const qr = template.show_qr ? `<div class="text-center"><img src="${previewQrUrl}" alt="QR de demostracion" class="preview-qr mx-auto h-20 w-20 object-contain"><div class="mt-1 font-mono text-[10px] font-bold">Cód. Seguridad: X9kP2q</div><div class="font-mono text-[9px] text-slate-600">Firma: 13-11-2026</div></div>` : '';
        const formatClass = isLaser ? 'invoice-preview-laser' : 'invoice-preview-a4';
        return `<div class="${formatClass} preview-receipt-text">
            <div class="${isLaser ? 'preview-receipt-head text-center' : 'preview-primary flex items-start justify-between gap-5 rounded-t-lg p-5 text-white'}">
                ${isLaser ? `${logo}<div class="preview-receipt-title text-lg font-black">${escapeHtml(companyName)}</div><div>RNC: ${escapeHtml(companyTaxId)}</div><div>${escapeHtml(companyAddress)}</div><div>Tel: ${escapeHtml(companyPhone)}</div>` : `<div><div class="text-xl font-black">${escapeHtml(companyName)}</div><div class="mt-1 text-xs opacity-80">RNC: ${escapeHtml(companyTaxId)}</div><div class="mt-1 text-xs opacity-80">${escapeHtml(companyAddress)}</div></div><div class="text-right"><div class="text-base font-black">Factura de Crédito Fiscal Electrónico</div><div class="mt-1 text-xs font-bold">e-NCF: E310000000004</div><div class="text-[11px] opacity-90">Fecha Vencimiento: 31-12-2027</div></div>`}
            </div>
            <div class="${isLaser ? 'my-4 pt-4 text-center' : 'border-x border-b border-slate-200 p-5'}">
                <div class="text-base font-black">Factura de Crédito Fiscal Electrónico</div>
                <div class="${isLaser ? 'preview-receipt-ncf preview-accent mt-3' : 'preview-accent mt-3 bg-slate-100'} rounded px-2 py-2 font-black"><div>e-NCF: E310000000004</div><div class="mt-0.5 text-[11px] font-bold">Fecha Vencimiento: 31-12-2027</div></div>
            </div>
            <div class="${isLaser ? 'border-b border-slate-300 pb-4' : 'border-x border-b border-slate-200 p-5'}">
                <div class="grid gap-1 sm:grid-cols-2"><div><b>Factura:</b> FACT-202611130004</div><div class="${isLaser ? 'sm:text-left' : 'sm:text-right'}"><b>Fecha:</b> 13/11/2026 14:30</div></div>
            </div>
            <div class="${isLaser ? 'border-b border-slate-300 py-4' : 'border-x border-b border-slate-200 p-5'}"><b>Cliente:</b> SUPERMERCADO RD SRL<br><span class="text-xs text-slate-500">RNC: 131880681</span></div>
            <div class="${isLaser ? 'py-4' : 'p-5'}">
                <table class="w-full"><thead><tr class="border-b-2 border-black text-left"><th class="py-2">Descripcion</th><th class="py-2 text-center">Cant</th><th class="py-2 text-right">Precio</th><th class="py-2 text-right">Total</th></tr></thead><tbody><tr class="border-b border-slate-200"><td class="py-3">GLP Propano</td><td class="py-3 text-center">10.00</td><td class="py-3 text-right">RD$ 137.20</td><td class="py-3 text-right">RD$ 1,372.00</td></tr></tbody></table>
                <div class="mt-5 space-y-1 text-right"><div>Subtotal: <b>RD$ 1,162.71</b></div>${template.show_tax_breakdown ? '<div>ITBIS (18.00%): <b>RD$ 209.29</b></div>' : ''}<div class="preview-receipt-total border-t-2 pt-1 text-base font-black">TOTAL: <b>RD$ 1,372.00</b></div></div>
                <div class="mt-7 flex items-end justify-between gap-4 border-t border-slate-300 pt-4 text-center text-xs"><div class="flex-1"><div>${escapeHtml(template.footer_text || 'Gracias por su visita')}</div><div>13/11/2026 14:30:12</div><em>Representación Impresa e-CF · Ley 32-23</em></div>${qr}</div>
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
        const qrPlaceholder = [...preview.querySelectorAll('span')].find((element) => element.textContent.trim() === 'QR');
        if (qrPlaceholder && template.show_qr) { const qrImage = document.createElement('img'); qrImage.src = previewQrUrl; qrImage.alt = 'QR de demostración'; qrImage.className = 'h-12 w-12 object-contain'; qrPlaceholder.replaceWith(qrImage); }
        document.querySelectorAll('.template-option').forEach((option) => { const active = String(option.dataset.templateId) === String(template.id); option.classList.toggle('border-blue-600', active); option.classList.toggle('ring-2', active); option.classList.toggle('ring-blue-100', active); option.classList.toggle('border-slate-200', !active); });
        selectForm.action = `${templateBaseUrl}/${template.id}/select`;
        selectButton.textContent = String(template.id) === String(selectedTemplateId) ? 'Plantilla activa' : 'Usar esta plantilla';
    };

    document.querySelectorAll('.template-option').forEach((option) => option.addEventListener('click', () => { const template = templates.find((item) => String(item.id) === String(option.dataset.templateId)); renderPreview(template); }));
    renderPreview(currentTemplate);

    const modal = document.getElementById('template-edit-modal');
    const editButton = document.getElementById('edit-template-button');
    const closeModal = () => { modal.classList.add('hidden'); modal.classList.remove('flex'); };
    editButton.addEventListener('click', () => { if (!currentTemplate) return; modal.classList.remove('hidden'); modal.classList.add('flex'); document.getElementById('template-edit-form').action = `${templateBaseUrl}/${currentTemplate.id}`; document.getElementById('template-name').value = currentTemplate.name; document.getElementById('template-description').value = currentTemplate.description; document.getElementById('template-paper-size').value = currentTemplate.paper_size || 'A4'; document.getElementById('template-footer').value = currentTemplate.footer_text || ''; document.getElementById('template-primary-color').value = currentTemplate.primary_color || '#111827'; document.getElementById('template-accent-color').value = currentTemplate.accent_color || '#2563eb'; document.getElementById('template-show-qr').checked = Boolean(currentTemplate.show_qr); document.getElementById('template-show-tax').checked = Boolean(currentTemplate.show_tax_breakdown); });
    document.getElementById('close-template-modal').addEventListener('click', closeModal);
    document.getElementById('cancel-template-modal').addEventListener('click', closeModal);
    modal.addEventListener('click', (event) => { if (event.target === modal) closeModal(); });
    const syncModalPreview = () => {
        if (!currentTemplate) return;
        currentTemplate = { ...currentTemplate, name: document.getElementById('template-name').value || currentTemplate.name, description: document.getElementById('template-description').value || currentTemplate.description, paper_size: document.getElementById('template-paper-size').value, footer_text: document.getElementById('template-footer').value, primary_color: document.getElementById('template-primary-color').value, accent_color: document.getElementById('template-accent-color').value, show_qr: document.getElementById('template-show-qr').checked, show_tax_breakdown: document.getElementById('template-show-tax').checked };
        renderPreview(currentTemplate);
    };
    document.querySelectorAll('#template-edit-form input, #template-edit-form select, #template-edit-form textarea').forEach((field) => field.addEventListener(field.type === 'text' || field.tagName === 'TEXTAREA' ? 'input' : 'change', syncModalPreview));

    // Modal de edición de Comprobantes Fiscales
    const fiscalModal = document.getElementById('fiscal-edit-modal');
    const closeFiscalModal = () => {
        if (!fiscalModal) return;
        fiscalModal.classList.add('hidden');
        fiscalModal.classList.remove('flex');
    };

    document.querySelectorAll('.edit-fiscal').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!fiscalModal) return;
            const data = btn.dataset;
            document.getElementById('fiscal-edit-form').action = data.url;
            document.getElementById('fiscal-edit-type').value = data.type;
            document.getElementById('fiscal-edit-series').value = data.series;
            document.getElementById('fiscal-edit-from').value = data.from;
            document.getElementById('fiscal-edit-to').value = data.to;
            document.getElementById('fiscal-edit-registered').value = data.registered || '';
            document.getElementById('fiscal-edit-valid').value = data.valid || '';
            
            const usedCount = parseInt(data.used || '0', 10);
            const passContainer = document.getElementById('fiscal-password-container');
            const passInput = document.getElementById('fiscal-edit-password');
            const passNotice = document.getElementById('fiscal-password-notice');
            
            if (usedCount > 0) {
                passContainer.classList.remove('hidden');
                passInput.required = true;
                passNotice.textContent = `Esta autorización ya cuenta con ${usedCount} comprobante(s) emitido(s). Por seguridad contable, debe ingresar su contraseña administrativa para autorizar la modificación:`;
            } else {
                passContainer.classList.add('hidden');
                passInput.required = false;
                passInput.value = '';
            }

            fiscalModal.classList.remove('hidden');
            fiscalModal.classList.add('flex');
        });
    });

    document.getElementById('close-fiscal-modal')?.addEventListener('click', closeFiscalModal);
    document.getElementById('cancel-fiscal-modal')?.addEventListener('click', closeFiscalModal);
    fiscalModal?.addEventListener('click', (event) => {
        if (event.target === fiscalModal) closeFiscalModal();
    });

    // Confirmación y validación de contraseña para eliminar autorización fiscal
    document.querySelectorAll('.delete-fiscal').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            const used = parseInt(btn.dataset.used || '0', 10);
            if (used > 0) {
                const pass = prompt(`Esta autorización tiene ${used} comprobantes emitidos. Ingrese su contraseña administrativa para confirmar la eliminación:`);
                if (!pass) {
                    e.preventDefault();
                    return;
                }
                const form = btn.closest('form');
                let hidden = form.querySelector('input[name="admin_password"]');
                if (!hidden) {
                    hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'admin_password';
                    form.appendChild(hidden);
                }
                hidden.value = pass;
            } else {
                if (!confirm('¿Está seguro de eliminar esta autorización fiscal?')) {
                    e.preventDefault();
                }
            }
        });
    });

    const csrfToken = '{{ csrf_token() }}';

    // -------------------------------------------------------------
    // Validador Oficial de RNC en DGII (MegaPlus)
    // -------------------------------------------------------------
    const btnLookupRnc = document.getElementById('btn-lookup-rnc');
    const inputTaxId = document.getElementById('company-tax-id');
    const inputLegalName = document.getElementById('company-legal-name');
    const inputTradeName = document.getElementById('company-trade-name');
    const inputAddress = document.getElementById('company-address');
    const rncBadge = document.getElementById('rnc-status-badge');

    btnLookupRnc?.addEventListener('click', async () => {
        const rawRnc = (inputTaxId?.value || '').replace(/\D/g, '');
        if (!rawRnc || (rawRnc.length !== 9 && rawRnc.length !== 11)) {
            alert('Por favor ingrese un RNC (9 dígitos) o Cédula (11 dígitos) válido.');
            inputTaxId?.focus();
            return;
        }

        const originalText = btnLookupRnc.textContent;
        btnLookupRnc.disabled = true;
        btnLookupRnc.textContent = 'Consultando...';

        try {
            const resp = await fetch(`{{ route('company.rnc-lookup') }}?rnc=${encodeURIComponent(rawRnc)}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const data = await resp.json();

            if (!resp.ok || !data.success) {
                throw new Error(data.message || 'No se pudo consultar el RNC en el padrón de la DGII.');
            }

            // Actualizar campos
            if (inputLegalName && data.legal_name) {
                inputLegalName.value = data.legal_name;
                inputLegalName.readOnly = true;
            }

            if (inputTradeName && !inputTradeName.value && (data.trade_name || data.legal_name)) {
                inputTradeName.value = data.trade_name || data.legal_name;
            }

            if (inputAddress && !inputAddress.value && data.address) {
                inputAddress.value = data.address;
            }

            if (rncBadge) {
                const statusText = data.status || 'ACTIVO';
                rncBadge.innerHTML = `<span class="inline-flex items-center gap-1 font-bold text-emerald-700">✓ RNC Verificado en DGII (${statusText})</span><span class="block text-[11px] text-slate-500 truncate" title="${data.economic_activity || ''}">Actividad: ${data.economic_activity || 'Registrada en DGII'}</span>`;
            }
        } catch (err) {
            alert(err.message || 'Error al validar RNC con DGII');
            if (rncBadge) {
                rncBadge.innerHTML = `<span class="font-bold text-red-600">✕ ${err.message || 'Error al consultar DGII'}</span>`;
            }
        } finally {
            btnLookupRnc.disabled = false;
            btnLookupRnc.textContent = originalText;
        }
    });

    // MSeller Certification Helpers & Diagnostics
    document.querySelectorAll('.copy-chip').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const val = btn.getAttribute('data-copy-text') || '';
            if (!val) return;
            try {
                await navigator.clipboard.writeText(val);
                const prev = btn.textContent;
                btn.textContent = '✓ Copiado';
                setTimeout(() => { btn.textContent = prev; }, 1400);
            } catch (_) {}
        });
    });

    const diagStatus = document.getElementById('mseller-diag-status');
    const showDiag = (ok, msg) => {
        if (!diagStatus) return;
        diagStatus.className = ok
            ? 'mt-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-semibold text-emerald-900'
            : 'mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-semibold text-red-900';
        diagStatus.textContent = msg;
        diagStatus.classList.remove('hidden');
    };

    const btnMsellerConn = document.getElementById('btn-mseller-test-conn');
    btnMsellerConn?.addEventListener('click', async () => {
        btnMsellerConn.disabled = true;
        const orig = btnMsellerConn.textContent;
        btnMsellerConn.textContent = 'Probando...';
        try {
            const r = await fetch('{{ route("company.ecf.mseller.test") }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            });
            const data = await r.json();
            showDiag(Boolean(r.ok && data.ok), data.message || 'Respuesta recibida.');
        } catch (err) {
            showDiag(false, err.message || 'Error de red al probar conexión.');
        } finally {
            btnMsellerConn.disabled = false;
            btnMsellerConn.textContent = orig;
        }
    });

    const btnMsellerTestInv = document.getElementById('btn-mseller-test-inv');
    btnMsellerTestInv?.addEventListener('click', async () => {
        btnMsellerTestInv.disabled = true;
        const orig = btnMsellerTestInv.textContent;
        btnMsellerTestInv.textContent = 'Validando E32...';
        try {
            const r = await fetch('{{ route("company.ecf.mseller.test-invoice") }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            });
            const data = await r.json();
            showDiag(Boolean(r.ok && data.ok), data.message || 'Validación completada.');
        } catch (err) {
            showDiag(false, err.message || 'Error al validar factura de prueba.');
        } finally {
            btnMsellerTestInv.disabled = false;
            btnMsellerTestInv.textContent = orig;
        }
    });

    const btnCompanyReconcile = document.getElementById('btn-company-reconcile-dgii');
    const recBoxWrap = document.getElementById('company-reconcile-progress-wrap');
    const recBar = document.getElementById('company-reconcile-bar');
    const recMsg = document.getElementById('company-reconcile-msg');
    btnCompanyReconcile?.addEventListener('click', async () => {
        btnCompanyReconcile.disabled = true;
        const orig = btnCompanyReconcile.textContent;
        recBoxWrap?.classList.remove('hidden');
        let afterId = 0;
        let totals = { processed: 0, accepted: 0, conditional: 0, rejected: 0, not_found: 0, pending: 0 };
        const initialPending = Math.max(1, parseInt((document.getElementById('company-rec-pending')?.textContent || '0').replace(/\D/g, ''), 10) || 1);
        try {
            while (true) {
                btnCompanyReconcile.textContent = `Validando (${totals.processed})...`;
                const r = await fetch('{{ route("company.ecf.reconcile") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ batch_size: 25, after_id: afterId })
                });
                const data = await r.json();
                if (!r.ok) throw new Error(data.message || 'Error en conciliación DGII.');
                totals.processed += (data.processed || 0);
                totals.accepted += (data.accepted || 0);
                totals.conditional += (data.accepted_conditional || 0);
                totals.rejected += (data.rejected || 0);
                totals.not_found += (data.not_found || 0);
                totals.pending += (data.still_pending || 0);
                afterId = data.last_id || afterId;
                const pct = Math.min(100, Math.round((totals.processed / Math.max(initialPending, totals.processed + (data.remaining || 0))) * 100));
                if (recBar) recBar.style.width = `${pct}%`;
                if (recMsg) recMsg.textContent = `Procesados: ${totals.processed} · Aceptados: ${totals.accepted + totals.conditional} · No encontrados (0): ${totals.not_found} · Rechazados: ${totals.rejected} · Restantes: ${data.remaining || 0}`;
                if ((data.processed || 0) === 0 || (data.remaining || 0) <= 0) break;
            }
            if (recBar) recBar.style.width = '100%';
            if (recMsg) recMsg.textContent += ' · ✓ Conciliación finalizada. Recargue la página para ver la tabla actualizada.';
        } catch (err) {
            if (recMsg) recMsg.textContent = 'Error: ' + (err.message || 'No se pudo completar la conciliación.');
        } finally {
            btnCompanyReconcile.disabled = false;
            btnCompanyReconcile.textContent = orig;
        }
    });
})();
</script>
@endsection
