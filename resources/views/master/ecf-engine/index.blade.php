@extends('layouts.master')
@section('title', 'Motor e-CF SellerNet / DGII · Master')
@section('heading', 'Centro de Control del Motor e-CF (SellerNet .NET 8 · DGII)')
@section('content')
<div class="space-y-6">
    @if(session('status'))
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm font-semibold text-emerald-800">
            {{ session('status') }}
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 p-4 text-sm font-semibold text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Estado del Microservicio SellerNet (.NET 8) y KPIs Globales --}}
    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold uppercase tracking-widest text-blue-600">Emisor y Receptor Oficial DGII</span>
                    @if($motorHealth['online'])
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-bold text-emerald-800">
                            <span class="h-2 w-2 rounded-full bg-emerald-600"></span>
                            Motor SellerNet Online ({{ $motorHealth['url'] }})
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-0.5 text-xs font-bold text-amber-800">
                            ⚠ Motor Local Offline ({{ $motorHealth['url'] }})
                        </span>
                    @endif
                </div>
                <h2 class="mt-1 text-xl font-black text-slate-900">{{ $motorHealth['service'] }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Desde este panel gestionas todas las empresas emisoras, instalas sus certificados <code>.p12</code>, ejecutas el Set de Pruebas de Certificación DGII (<code>E31</code> a <code>E47</code>) y monitoreas todos los e-CF generados y aceptados sin límites de emisión.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @php($defaultCompany = $companies->firstWhere('id', $selectedCompanyId) ?: $companies->first())
                @if($defaultCompany)
                    <a href="{{ route('master.companies.ecf.ri-zip', ['company' => $defaultCompany->id]) }}" class="rounded-2xl bg-blue-600 px-4 py-2.5 text-xs font-black text-white shadow-sm hover:bg-blue-500 inline-flex items-center gap-1.5" title="Descargar paquete completo de representaciones impresas (PDF) para el Paso 5 de la DGII">
                        <span>📦</span> Descargar RIs en ZIP (Paso 5 DGII)
                    </a>
                @endif
                <a href="{{ rtrim($motorHealth['url'], '/') }}/dashboard" target="_blank" rel="noopener noreferrer" class="rounded-2xl bg-emerald-600 px-4 py-2.5 text-xs font-black text-white shadow-sm hover:bg-emerald-500">
                    🚀 Abrir Portal SaaS del Motor (Estilo MSeller / Límites) ↗
                </a>
                @if(!empty($motorHealth['certificate']))
                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-2.5 text-xs">
                        <span class="block font-bold uppercase text-emerald-700">Certificado Cargado en Motor (.NET 8)</span>
                        <b class="text-slate-900">{{ $motorHealth['certificate']['subject'] ?? 'Activo' }}</b>
                        <span class="block text-slate-600">Vence: {{ $motorHealth['certificate']['expiresAt'] ?? '—' }} · Amb: {{ $motorHealth['certificate']['environment'] ?? 'TesteCF' }}</span>
                    </div>
                @endif
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6 text-xs">
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <span class="block font-bold uppercase text-slate-400">Empresas Activas</span>
                <b class="mt-1 block text-2xl font-black text-slate-900">{{ number_format($globalStats['active_companies']) }}</b>
                <span class="text-emerald-700 font-semibold">{{ $globalStats['sellernet_companies'] }} con SellerNet Propio</span>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <span class="block font-bold uppercase text-slate-400">Certificados .p12</span>
                <b class="mt-1 block text-2xl font-black text-blue-700">{{ number_format($globalStats['active_certificates']) }}</b>
                <span class="text-slate-500">Instalados y vigentes</span>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <span class="block font-bold uppercase text-slate-400">Total e-CF Generados</span>
                <b class="mt-1 block text-2xl font-black text-slate-900">{{ number_format($globalStats['total_ecfs']) }}</b>
                <span class="text-slate-500">Sin límite mensual</span>
            </div>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4">
                <span class="block font-bold uppercase text-emerald-700">e-CF Aceptados / Firmados</span>
                <b class="mt-1 block text-2xl font-black text-emerald-800">{{ number_format($globalStats['accepted_ecfs']) }}</b>
                <span class="text-emerald-700">Con Código de Seguridad + QR</span>
            </div>
            <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
                <span class="block font-bold uppercase text-amber-700">En Cola / Proceso</span>
                <b class="mt-1 block text-2xl font-black text-amber-800">{{ number_format($globalStats['pending_ecfs']) }}</b>
                <span class="text-amber-700">Pendientes de TrackId DGII</span>
            </div>
            <div class="rounded-2xl border border-red-200 bg-red-50/60 p-4">
                <span class="block font-bold uppercase text-red-700">Rechazados / Anulados</span>
                <b class="mt-1 block text-2xl font-black text-red-800">{{ number_format($globalStats['rejected_ecfs']) }}</b>
                <span class="text-slate-600">{{ number_format($globalStats['voided_sequences']) }} secuencias ANECF</span>
            </div>
        </div>
    </section>

    {{-- Resultado del Set de Pruebas recién ejecutado --}}
    @if(session('cert_test_results'))
        <section class="rounded-3xl border border-emerald-300 bg-emerald-50/50 p-6 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-emerald-700">Resultado del Set de Pruebas DGII</p>
                    <h3 class="text-base font-black text-slate-900">Comprobantes procesados en esta ejecución</h3>
                </div>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-emerald-200 bg-white">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 uppercase">
                        <tr>
                            <th class="p-3">Tipo</th>
                            <th class="p-3">e-NCF</th>
                            <th class="p-3">Resultado</th>
                            <th class="p-3">Código Seguridad (6 dígitos)</th>
                            <th class="p-3">Estado / Detalle</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach(session('cert_test_results') as $row)
                            <tr>
                                <td class="p-3 font-black text-slate-900">{{ $row['type'] }}</td>
                                <td class="p-3 font-mono font-bold text-blue-900">{{ $row['encf'] }}</td>
                                <td class="p-3">
                                    @if($row['ok'])
                                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-bold text-emerald-800">✓ OK</span>
                                    @else
                                        <span class="rounded-full bg-red-100 px-2.5 py-0.5 font-bold text-red-800">✕ ERROR</span>
                                    @endif
                                </td>
                                <td class="p-3 font-mono font-bold text-slate-900">{{ $row['security_code'] }}</td>
                                <td class="p-3 text-slate-600">{{ $row['status'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- 1. Empresas Activas, Carga de .p12 y Lanzador del Set de Pruebas DGII --}}
    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Gestión Multi-Empresa</p>
                <h3 class="text-lg font-black text-slate-900">Empresas Emisoras, Certificados (.p12) y Certificación DGII</h3>
            </div>
        </div>

        <div class="table-scroll table-scroll-sticky rounded-2xl border border-slate-200">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase">
                    <tr>
                        <th class="p-3">Empresa / RNC</th>
                        <th class="p-3">Motor y URL Activa</th>
                        <th class="p-3">Ambiente / Etapa DGII</th>
                        <th class="p-3">Certificado Digital (.p12)</th>
                        <th class="p-3 text-center">Generados / Aceptados</th>
                        <th class="p-3 text-right">Acciones Rápidas y Set de Pruebas DGII</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($companies as $comp)
                        <tr class="hover:bg-slate-50/80">
                            <td class="p-3">
                                <div class="font-black text-slate-900 text-sm">{{ $comp->legal_name }}</div>
                                <div class="text-slate-500">RNC: <b class="font-mono text-slate-700">{{ $comp->tax_id ?: 'Sin RNC' }}</b> · {{ $comp->active ? 'Activa' : 'Suspendida' }}</div>
                            </td>
                            <td class="p-3">
                                @if($comp->isSellerNetEngine())
                                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 font-bold text-emerald-800">
                                        ● SellerNet (.NET 8)
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 font-bold text-slate-700">
                                        MSeller Externo
                                    </span>
                                @endif
                                <div class="mt-1 font-mono text-[11px] text-slate-500">{{ $comp->resolvedEcfBaseUrl() }}</div>
                            </td>
                            <td class="p-3">
                                <span class="font-bold text-slate-900">{{ $comp->activeMsellerEnvironment() }}</span>
                                <div class="text-slate-500">{{ $comp->ecf_certification_status ?: 'not_started' }}</div>
                            </td>
                            <td class="p-3">
                                @if($comp->hasActiveCertificate())
                                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 font-bold text-emerald-800">
                                        ✓ Activo ({{ $comp->ecf_certificate_expires_at?->format('d/m/Y') }})
                                    </span>
                                    <div class="mt-1 truncate max-w-[200px] text-[11px] text-slate-500" title="{{ $comp->ecf_certificate_subject }}">{{ $comp->ecf_certificate_subject }}</div>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 font-bold text-amber-800">
                                        ⚠ Sin .p12
                                    </span>
                                @endif
                            </td>
                            <td class="p-3 text-center">
                                <span class="font-black text-sm text-slate-900">{{ number_format($comp->total_ecfs_count) }}</span>
                                <span class="text-slate-400">/</span>
                                <span class="font-bold text-sm text-emerald-700">{{ number_format($comp->accepted_ecfs_count) }} OK</span>
                                @if($comp->rejected_ecfs_count > 0)
                                    <div class="text-[11px] font-bold text-red-600">{{ $comp->rejected_ecfs_count }} rechazados</div>
                                @endif
                            </td>
                            <td class="p-3">
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <form method="post" action="{{ route('master.companies.mseller.cert-set', $comp) }}" class="inline-flex items-center gap-1">
                                        @csrf
                                        <input type="hidden" name="redirect_to" value="engine">
                                        <input type="hidden" name="environment" value="{{ $comp->activeMsellerEnvironment() }}">
                                        <select name="document_type" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px] font-bold">
                                            <option value="all">Set Completo Homologación (E31-E47 + E32>250K)</option>
                                            <option value="E31">Solo E31 (Crédito Fiscal)</option>
                                            <option value="E32">E32 (Estándar y >250K)</option>
                                            <option value="E32_250K">Solo E32 > 250K</option>
                                            <option value="E33">Solo E33 (Nota Débito con Ref)</option>
                                            <option value="E34">Solo E34 (Nota Crédito con Ref)</option>
                                            <option value="E41">Solo E41 (Compras con Retención)</option>
                                            <option value="E43">Solo E43 (Gastos Menores)</option>
                                            <option value="E44">Solo E44 (Régimen Especial)</option>
                                            <option value="E45">Solo E45 (Gubernamental)</option>
                                            <option value="E46">Solo E46 (Exportación)</option>
                                            <option value="E47">Solo E47 (Pagos Exterior USD)</option>
                                        </select>
                                        <select name="mode" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px] font-bold">
                                            <option value="validate">Firmar y Validar (Prueba)</option>
                                            <option value="send">Enviar en Vivo a DGII</option>
                                        </select>
                                        <button class="rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">
                                            Ejecutar Prueba
                                        </button>
                                    </form>
                                    <a href="{{ route('master.companies.show', ['company' => $comp, 'tab' => 'mseller']) }}" class="rounded-xl bg-slate-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-slate-800">
                                        Configurar / Cargar .p12
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- 2. Bandeja Global de Comprobantes Electrónicos Emitidos (e-CF) --}}
    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Monitoreo y Conservación Fiscal (10 Años)</p>
                <h3 class="text-lg font-black text-slate-900">Bandeja de Comprobantes Electrónicos Emitidos (e-CF)</h3>
            </div>

            <form method="get" action="{{ route('master.ecf-engine.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <select name="company_id" class="rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                    <option value="">Todas las empresas</option>
                    @foreach($companies as $comp)
                        <option value="{{ $comp->id }}" @selected($selectedCompanyId === $comp->id)>{{ $comp->legal_name }}</option>
                    @endforeach
                </select>
                <select name="document_type" class="rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                    <option value="">Todos los tipos (E31-E47)</option>
                    @foreach(['E31','E32','E33','E34','E41','E43','E44','E45','E46','E47'] as $tp)
                        <option value="{{ $tp }}" @selected($selectedType === $tp)>{{ $tp }}</option>
                    @endforeach
                </select>
                <select name="status" class="rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                    <option value="">Todos los estados</option>
                    <option value="accepted" @selected($selectedStatus === 'accepted')>Aceptados / Firmados</option>
                    <option value="received" @selected($selectedStatus === 'received')>Enviados / En Cola DGII</option>
                    <option value="rejected" @selected($selectedStatus === 'rejected')>Rechazados</option>
                </select>
                <button class="rounded-xl bg-blue-600 px-4 py-2 font-bold text-white hover:bg-blue-700">Filtrar</button>
            </form>
        </div>

        <div class="table-scroll table-scroll-sticky rounded-2xl border border-slate-200">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase">
                    <tr>
                        <th class="p-3">Fecha / Ambiente</th>
                        <th class="p-3">Empresa</th>
                        <th class="p-3">Tipo / e-NCF</th>
                        <th class="p-3">Código Seguridad</th>
                        <th class="p-3">Estado DGII</th>
                        <th class="p-3">TrackId DGII</th>
                        <th class="p-3 text-right">XML Firmado / QR</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($ecfDocuments as $doc)
                        <tr class="hover:bg-slate-50/80">
                            <td class="p-3">
                                <div class="font-bold text-slate-900">{{ $doc->created_at?->format('d/m/Y H:i:s') }}</div>
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600">{{ $doc->environment }}</span>
                            </td>
                            <td class="p-3 font-bold text-slate-800">
                                {{ $doc->company?->legal_name ?? '—' }}
                            </td>
                            <td class="p-3">
                                <span class="rounded bg-blue-100 px-1.5 py-0.5 font-bold text-blue-900">{{ $doc->document_type }}</span>
                                <span class="ml-1 font-mono font-bold text-slate-900">{{ $doc->encf }}</span>
                            </td>
                            <td class="p-3 font-mono font-black text-slate-900">
                                {{ $doc->security_code ?: '—' }}
                                @if($doc->signed_date)
                                    <div class="font-sans text-[10px] font-normal text-slate-500">Firma: {{ $doc->signed_date }}</div>
                                @endif
                            </td>
                            <td class="p-3">
                                @php($isDocRejected = in_array($doc->status, ['rejected', 'error'], true) || str_contains(mb_strtolower($doc->statusLabel()), 'rechaz'))
                                @if(in_array($doc->status, ['accepted', 'accepted_conditional'], true) && ! $isDocRejected)
                                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 font-bold text-emerald-800">
                                        ✓ {{ $doc->statusLabel() }}
                                    </span>
                                @elseif($isDocRejected)
                                    <span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 font-bold text-red-800">
                                        ✕ {{ $doc->statusLabel() }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 font-bold text-amber-800">
                                        ● {{ $doc->statusLabel() }}
                                    </span>
                                @endif
                                <div class="mt-1 max-w-xs text-[11px] leading-snug {{ $isDocRejected ? 'font-semibold text-red-700' : 'text-slate-500' }}">
                                    {{ $doc->diagnosticMessage() }}
                                </div>
                            </td>
                            <td class="p-3 font-mono text-[11px] text-slate-600">
                                {{ $doc->dgii_track_id ?: ($doc->internal_track_id ?: '—') }}
                            </td>
                            <td class="p-3 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    @if($doc->company_id)
                                        <a href="{{ route('master.companies.ecf.print', ['company' => $doc->company_id, 'ecfDocument' => $doc->id]) }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-slate-300 bg-white px-2 py-1 font-bold text-slate-800 hover:bg-slate-100" title="Ver Representación Impresa (RI)">
                                            Ver RI
                                        </a>
                                        <a href="{{ route('master.companies.ecf.pdf', ['company' => $doc->company_id, 'ecfDocument' => $doc->id]) }}" class="rounded-lg border border-emerald-300 bg-emerald-50 px-2 py-1 font-bold text-emerald-800 hover:bg-emerald-100" title="Descargar Representación Impresa en PDF para Paso 5">
                                            RI (PDF)
                                        </a>
                                    @endif
                                    @if($doc->qr_url)
                                        <a href="{{ $doc->qr_url }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-blue-200 bg-blue-50 px-2 py-1 font-bold text-blue-800 hover:bg-blue-100">
                                            QR ↗
                                        </a>
                                    @endif
                                    @if($doc->signed_xml && $doc->company_id)
                                        <a href="{{ route('master.companies.ecf.xml', ['company' => $doc->company_id, 'ecfDocument' => $doc->id]) }}" class="rounded-lg bg-slate-900 px-2 py-1 font-bold text-white hover:bg-slate-800">
                                            XML
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-8 text-center text-slate-500">
                                Aún no hay comprobantes registrados en la bandeja. Presione <b>«Ejecutar Prueba»</b> arriba en cualquier empresa para generar y firmar los 10 tipos de e-CF (E31 a E47).
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>
            {{ $ecfDocuments->links() }}
        </div>
    </section>
</div>
@endsection
