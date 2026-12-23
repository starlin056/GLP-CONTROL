@extends('layouts.master')
@section('title', $company->legal_name.' · Master')
@section('heading', 'Ficha de empresa')
@section('content')
@php($tab = old('_tab', request('tab', 'general')))
<div class="space-y-6">
    @if(session('status'))<div class="rounded-xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-700" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="rounded-xl bg-red-50 p-4 text-sm text-red-700" role="alert">{{ $errors->first() }}</div>@endif
    <nav class="flex flex-wrap gap-2" aria-label="Secciones de la empresa">
        @foreach(['general' => 'General', 'mseller' => 'e-CF / Motor Fiscal', 'subscription' => 'Suscripción', 'modules' => 'Módulos', 'license' => 'Licencia', 'users' => 'Usuarios', 'stations' => 'Sucursales', 'history' => 'Historial'] as $key => $label)
            <a class="inline-flex min-h-10 items-center rounded-xl px-3.5 py-2 text-xs font-bold transition {{ $tab === $key ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}" href="{{ route('master.companies.show', $company) }}?tab={{ $key }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if($tab === 'general')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-2xl font-black">{{ $company->legal_name }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $company->trade_name }} · RNC {{ $company->tax_id ?: 'Sin RNC' }}</p>
            <p class="mt-4 text-sm">Estado: {{ $company->active ? 'Activa' : 'Suspendida' }} · {{ $company->users_count }} usuarios · {{ $company->stations_count }} sucursales</p>
        </section>
    @endif

    @if($tab === 'mseller')
        @php($isSellerNet = $company->isSellerNetEngine())
        @php($cleanRnc = preg_replace('/\D+/', '', (string) $company->tax_id) ?: 'RNC')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-6">
            {{-- Encabezado Principal + Selector Directo de Motor Fiscal --}}
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-5">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Aprovisionamiento Multi-Tenant Cifrado</p>
                        @if($isSellerNet)
                            <span class="rounded-full bg-emerald-100 px-3 py-0.5 text-[11px] font-bold text-emerald-800">
                                ● Motor Activo: E-CF / SellerNet
                            </span>
                        @else
                            <span class="rounded-full bg-amber-100 px-3 py-0.5 text-[11px] font-bold text-amber-800">
                                ● Motor Activo: Proveedor Externo MSeller
                            </span>
                        @endif
                    </div>
                    <h2 class="mt-1 text-xl font-black text-slate-900">Facturación Electrónica DGII de {{ $company->trade_name ?: $company->legal_name }}</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        RNC: <b class="font-mono text-slate-800">{{ $company->tax_id ?: 'Sin RNC' }}</b> ·
                        Ambiente: <b class="text-slate-800">{{ $company->activeMsellerEnvironment() }}</b> ·
                        Endpoint activo: <code class="font-mono font-bold text-slate-800">{{ $company->resolvedEcfBaseUrl() }}</code>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if($isSellerNet)
                        <a href="{{ rtrim($company->resolvedEcfBaseUrl(), '/') }}/dashboard?rnc={{ $cleanRnc }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-blue-500">
                            🚀 Portal del Motor (Planes / Límites) ↗
                        </a>
                    @endif
                    <form method="post" action="{{ route('master.companies.mseller.test', $company) }}">
                        @csrf
                        <button class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                            Probar Conexión ({{ $isSellerNet ? 'SellerNet' : 'MSeller' }})
                        </button>
                    </form>
                    <form method="post" action="{{ route('master.companies.mseller.test-invoice', $company) }}">
                        @csrf
                        <button class="rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-700">
                            Probar Emisión e-CF (E32)
                        </button>
                    </form>
                </div>
            </div>

            {{-- Selector de Motor (1 Clic cambia toda la vista en el servidor) --}}
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-black uppercase tracking-wider text-slate-700">
                        Seleccione qué motor fiscal desea utilizar para {{ $company->trade_name ?: $company->legal_name }}:
                    </span>
                    <span class="text-[11px] text-slate-500">
                        Al hacer clic se activa el motor elegido y se muestra únicamente su configuración correspondiente.
                    </span>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    {{-- Opción 1: E-CF / SellerNet --}}
                    <form method="post" action="{{ route('master.companies.mseller.update', $company) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="ecf_engine_mode" value="sellernet">
                        <input type="hidden" name="mseller_environment" value="{{ $company->activeMsellerEnvironment() }}">
                        <input type="hidden" name="ecf_certification_status" value="{{ $company->ecf_certification_status ?: 'not_started' }}">
                        <button type="submit" class="w-full text-left rounded-2xl border-2 p-4 transition {{ $isSellerNet ? 'border-emerald-600 bg-emerald-50/90 shadow-sm' : 'border-slate-200 bg-white hover:border-emerald-300' }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-black text-slate-900">🟢 E-CF / SellerNet</span>
                                @if($isSellerNet)
                                    <span class="rounded-full bg-emerald-700 px-2.5 py-0.5 text-[10px] font-bold uppercase text-white">Activo</span>
                                @else
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-bold text-slate-600">Clic para activar</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-slate-600">
                                Emisiones ilimitadas sin tarifas por factura · Multi-RNC y Multi-Certificado <code>.p12</code> en tu propio VPS · Postulación OFV como <b>Desarrollo Propio</b>.
                            </p>
                        </button>
                    </form>

                    {{-- Opción 2: Proveedor Externo MSeller --}}
                    <form method="post" action="{{ route('master.companies.mseller.update', $company) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="ecf_engine_mode" value="mseller">
                        <input type="hidden" name="mseller_environment" value="{{ $company->activeMsellerEnvironment() }}">
                        <input type="hidden" name="ecf_certification_status" value="{{ $company->ecf_certification_status ?: 'not_started' }}">
                        <button type="submit" class="w-full text-left rounded-2xl border-2 p-4 transition {{ ! $isSellerNet ? 'border-amber-500 bg-amber-50/90 shadow-sm' : 'border-slate-200 bg-white hover:border-amber-300' }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-black text-slate-900">⚪ Proveedor Externo MSeller</span>
                                @if(! $isSellerNet)
                                    <span class="rounded-full bg-amber-600 px-2.5 py-0.5 text-[10px] font-bold uppercase text-white">Activo</span>
                                @else
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-bold text-slate-600">Clic para activar</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-slate-600">
                                Subcuenta externa en <code>https://ecf.api.mseller.app</code> con límite mensual por plan · Postulación OFV como <b>Desarrollo Externo (IT SOLUCLICK SRL)</b>.
                            </p>
                        </button>
                    </form>
                </div>
            </div>

            {{-- =========================================================================
                 MODO A: VISTA EXCLUSIVA DE NUESTRO MOTOR PROPIO SELLERNET (.NET 8)
                 ========================================================================= --}}
            @if($isSellerNet)
                <div class="grid gap-6 lg:grid-cols-2">
                    {{-- Paso 1: Configuración de URL y Ambiente de Nuestro Motor --}}
                    <form method="post" action="{{ route('master.companies.mseller.update', $company) }}" class="rounded-2xl border border-emerald-200 bg-emerald-50/30 p-5 space-y-4">
                        @csrf @method('PUT')
                        <input type="hidden" name="ecf_engine_mode" value="sellernet">

                        <div class="flex items-center justify-between border-b border-emerald-200/80 pb-3">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">Paso 1 · Conexión del Microservicio</p>
                                <h3 class="text-base font-black text-slate-900">Configuración de E-CF / SellerNet</h3>
                            </div>
                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-900">
                                Ilimitado
                            </span>
                        </div>

                        <label class="block text-xs font-bold text-slate-700">
                            URL del Microservicio E-CF / SellerNet
                            <input type="url" name="ecf_custom_base_url" value="{{ old('ecf_custom_base_url', $company->resolvedEcfBaseUrl()) }}" placeholder="http://127.0.0.1:8080 o https://ecf.tudominio.com" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-mono font-bold text-slate-900">
                            <span class="mt-1 block text-[11px] font-normal text-slate-500">
                                En pruebas locales use <code>http://127.0.0.1:8080</code> · Al subir al VPS ponga <code>https://ecf.tudominio.com</code>.
                            </span>
                        </label>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-xs font-bold text-slate-700">
                                Ambiente DGII Activo
                                <select name="mseller_environment" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold">
                                    @foreach(['TesteCF' => 'TesteCF · Pre-Certificación', 'CerteCF' => 'CerteCF · Certificación DGII', 'eCF' => 'eCF · Producción DGII'] as $envVal => $envLabel)
                                        <option value="{{ $envVal }}" @selected(($company->mseller_environment ?: 'TesteCF') === $envVal)>{{ $envLabel }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                Etapa de Certificación DGII
                                <select name="ecf_certification_status" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold">
                                    @foreach(['not_started' => 'Sin iniciar / Pendiente', 'postulacion' => 'En postulación OFV', 'set_pruebas' => 'Set de pruebas en curso', 'declaracion_jurada' => 'Declaración jurada pendiente', 'production' => 'Certificado en Producción'] as $stVal => $stLbl)
                                        <option value="{{ $stVal }}" @selected((in_array($company->ecf_certification_status, ['pending', null, ''], true) ? 'not_started' : ($company->ecf_certification_status === 'certified' ? 'production' : $company->ecf_certification_status)) === $stVal)>{{ $stLbl }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-[11px] text-slate-600">
                            <b>Webhook Receptor en Laravel:</b> <code class="font-mono font-bold text-slate-900">{{ route('webhooks.mseller.ecf') }}</code>
                        </div>

                        {{-- Desplegable para configurar API Keys y Webhook Secret propios de esta empresa --}}
                        <details class="rounded-xl border border-emerald-200 bg-white p-3 text-xs" @if($company->mseller_api_key_testecf || $company->mseller_api_key_certecf || $company->mseller_api_key_ecf || $company->mseller_webhook_secret) open @endif>
                            <summary class="font-bold text-emerald-900 cursor-pointer flex items-center justify-between">
                                <span>🔑 Credenciales API y Secretos Webhook de SellerNet (Opcional)</span>
                                <span class="text-[10px] text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 font-semibold">Ver / Personalizar</span>
                            </summary>
                            <div class="mt-3 space-y-3 pt-3 border-t border-slate-100">
                                <p class="text-[11px] text-slate-500">
                                    Por defecto, la empresa utiliza las credenciales globales del archivo <code>.env</code>. Si deseas asignar credenciales o API Keys exclusivas para esta empresa o generadas en el Portal del Motor, ingrésalas aquí:
                                </p>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <label class="block font-bold text-slate-700">
                                        Correo de Autenticación en E-CF / SellerNet
                                        <input type="email" name="mseller_email" value="{{ old('mseller_email', $company->resolvedMsellerEmail()) }}" placeholder="{{ config('services.sellernet.email', 'starlin056@gmail.com') }}" class="mt-1 w-full rounded-lg border border-slate-300 p-2 font-mono text-[11px]">
                                    </label>
                                    <label class="block font-bold text-slate-700">
                                        Contraseña de Acceso en E-CF / SellerNet
                                        <input type="password" name="mseller_password" autocomplete="new-password" placeholder="•••••••••••• (dejar en blanco para conservar)" class="mt-1 w-full rounded-lg border border-slate-300 p-2 font-mono text-[11px]">
                                    </label>
                                </div>
                                <div class="grid gap-2 sm:grid-cols-3">
                                    <label class="block font-bold text-slate-700">
                                        API Key · TesteCF
                                        <input type="text" name="mseller_api_key_testecf" value="{{ old('mseller_api_key_testecf', $company->mseller_api_key_testecf) }}" placeholder="{{ config('services.sellernet.api_key_testecf', 'glp_testecf_key_2026') }}" class="mt-1 w-full rounded-lg border border-slate-300 p-2 font-mono text-[11px]">
                                    </label>
                                    <label class="block font-bold text-slate-700">
                                        API Key · CerteCF
                                        <input type="text" name="mseller_api_key_certecf" value="{{ old('mseller_api_key_certecf', $company->mseller_api_key_certecf) }}" placeholder="{{ config('services.sellernet.api_key_certecf', 'glp_certecf_key_2026') }}" class="mt-1 w-full rounded-lg border border-slate-300 p-2 font-mono text-[11px]">
                                    </label>
                                    <label class="block font-bold text-slate-700">
                                        API Key · eCF
                                        <input type="text" name="mseller_api_key_ecf" value="{{ old('mseller_api_key_ecf', $company->mseller_api_key_ecf) }}" placeholder="{{ config('services.sellernet.api_key_ecf', 'glp_prod_ecf_key_2026') }}" class="mt-1 w-full rounded-lg border border-slate-300 p-2 font-mono text-[11px]">
                                    </label>
                                </div>
                                <label class="block font-bold text-slate-700">
                                    Webhook Signing Secret (HMAC-SHA256)
                                    <input type="text" name="mseller_webhook_secret" value="{{ old('mseller_webhook_secret', $company->mseller_webhook_secret) }}" placeholder="{{ config('services.sellernet.webhook_secret', 'whsec_local_sellernet_secret_2026') }}" class="mt-1 w-full rounded-lg border border-slate-300 p-2 font-mono text-[11px]">
                                </label>
                                <div class="text-[11px] text-slate-500">
                                    💡 Puedes generar o consultar las llaves dedicadas de esta empresa en el <a href="{{ rtrim($company->resolvedEcfBaseUrl(), '/') }}/dashboard/api-keys?rnc={{ $cleanRnc }}" target="_blank" class="font-bold text-blue-600 underline">Portal del Motor → API Keys ↗</a>.
                                </div>
                            </div>
                        </details>

                        <div class="pt-1">
                            <button class="w-full rounded-xl bg-emerald-700 px-5 py-2.5 text-xs font-bold text-white hover:bg-emerald-800">
                                Guardar Configuración de E-CF / SellerNet
                            </button>
                        </div>
                    </form>

                    {{-- Paso 2: Certificado Digital (.p12) aislado por RNC en E-CF / SellerNet --}}
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5 space-y-4">
                        <div class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-200 pb-3">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Paso 2 · Firma Criptográfica Aislada por RNC ({{ $cleanRnc }})</p>
                                <h3 class="text-base font-black text-slate-900">Certificado Digital (.p12 / .pfx) en E-CF / SellerNet</h3>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <form method="post" action="{{ route('master.companies.mseller.certificate.sync', $company) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100 shadow-sm inline-flex items-center gap-1" title="Consultar e importar el certificado activo instalado en el motor e-CF (VPS o local)">
                                        <span>🔄</span> Sincronizar con Motor
                                    </button>
                                </form>
                                @if($company->hasActiveCertificate())
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-800">
                                        ✓ Activo · Vence {{ $company->ecf_certificate_expires_at?->format('d/m/Y') }}
                                    </span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-800">
                                        ⚠ Pendiente .p12
                                    </span>
                                @endif
                            </div>
                        </div>

                        @if($company->hasActiveCertificate())
                            <div class="rounded-xl border border-emerald-200 bg-white p-3 text-xs font-mono text-slate-800 space-y-1">
                                <div>Titular: <b class="text-emerald-900">{{ $company->ecf_certificate_subject }}</b></div>
                                <div class="truncate text-[11px] text-slate-500">SHA-256: {{ $company->ecf_certificate_fingerprint }}</div>
                                @if(str_contains((string) $company->ecf_certificate_subject, 'TesteCF'))
                                    <div class="mt-1 rounded-lg bg-amber-50 p-2 font-sans text-[11px] text-amber-900 border border-amber-200">
                                        💡 <b>Nota importante:</b> Este es un certificado autofirmado de <b>prueba local</b> (sirve para validar XSD y firmar XML en local). Para transmitir en vivo a los servidores de la DGII sin error <i>"Tipo de certificado no admitido"</i>, cargue abajo el archivo <code>.p12</code> oficial emitido por <b>Viafirma / Cámara Santo Domingo / DigiFirma</b>.
                                    </div>
                                @endif
                            </div>
                        @endif

                        <form method="post" action="{{ route('master.companies.mseller.certificate.upload', $company) }}" enctype="multipart/form-data" class="space-y-3">
                            @csrf
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="block text-xs font-bold text-slate-700">
                                    Archivo oficial .p12 o .pfx
                                    <input type="file" name="certificate_file" accept=".p12,.pfx" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                                </label>
                                <label class="block text-xs font-bold text-slate-700">
                                    Contraseña del .p12
                                    <input type="password" name="certificate_password" required autocomplete="new-password" placeholder="Contraseña privada" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-mono">
                                </label>
                            </div>
                            <button class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                                Instalar Certificado .p12 para RNC {{ $cleanRnc }} en E-CF / SellerNet
                            </button>
                        </form>

                        <form method="post" action="{{ route('master.companies.mseller.quick-sellernet', $company) }}" class="pt-1 border-t border-slate-200">
                            @csrf
                            <input type="hidden" name="base_url" value="{{ $company->resolvedEcfBaseUrl() }}">
                            <input type="hidden" name="generate_test_p12" value="1">
                            <button class="w-full rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-900 hover:bg-emerald-100">
                                ⚡ Generar e Instalar Certificado .p12 de Prueba Local (Solo para firma y validación local)
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Paso 3: Guía de Postulación OFV (Desarrollo Propio) + Ejecutor del Set de Pruebas DGII --}}
                <div class="rounded-2xl border border-blue-200 bg-blue-50/40 p-5 space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wider text-blue-800">Paso 3 · Postulación OFV como Desarrollo Propio (Mismo VPS Multi-RNC)</p>
                            <h3 class="text-base font-black text-slate-900">Datos para Registrar en el Portal de la DGII</h3>
                            <p class="text-xs text-slate-600">Registra al cliente en su Oficina Virtual (OFV) con su propio RNC como <b>Desarrollo Propio</b> usando estas 4 URLs aisladas por RNC:</p>
                        </div>
                        <div class="flex flex-wrap gap-2 text-xs">
                            <span class="rounded-xl border border-blue-200 bg-white px-3 py-1.5">Tipo: <b class="text-emerald-800">Desarrollo PROPIO</b></span>
                            <span class="rounded-xl border border-blue-200 bg-white px-3 py-1.5">Software: <b>GLP Control e-CF (v1.0)</b></span>
                            <span class="rounded-xl border border-blue-200 bg-white px-3 py-1.5">RNC Emisor: <b>{{ $cleanRnc }}</b></span>
                        </div>
                    </div>

                    <div class="grid gap-2 sm:grid-cols-2 font-mono text-[11px]">
                        <div class="rounded-xl border border-slate-200 bg-white p-2.5">
                            <span class="block font-sans text-[10px] font-bold uppercase text-slate-400">1. URL Semilla Autenticación</span>
                            <code class="font-bold text-blue-900 break-all">{{ $company->resolvedEcfBaseUrl() }}/rnc/{{ $cleanRnc }}/fe/autenticacion/api/semilla</code>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-2.5">
                            <span class="block font-sans text-[10px] font-bold uppercase text-slate-400">2. URL Validación Certificado</span>
                            <code class="font-bold text-blue-900 break-all">{{ $company->resolvedEcfBaseUrl() }}/rnc/{{ $cleanRnc }}/fe/autenticacion/api/validacioncertificado</code>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-2.5">
                            <span class="block font-sans text-[10px] font-bold uppercase text-slate-400">3. URL Recepción e-CF</span>
                            <code class="font-bold text-emerald-900 break-all">{{ $company->resolvedEcfBaseUrl() }}/rnc/{{ $cleanRnc }}/fe/recepcion/api/ecf</code>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-2.5">
                            <span class="block font-sans text-[10px] font-bold uppercase text-slate-400">4. URL Aprobación Comercial</span>
                            <code class="font-bold text-emerald-900 break-all">{{ $company->resolvedEcfBaseUrl() }}/rnc/{{ $cleanRnc }}/fe/aprobacioncomercial/api/ecf</code>
                        </div>
                    </div>

                    {{-- Ejecutor de Pruebas E31 a E47 --}}
                    <div class="border-t border-blue-200/80 pt-4 flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h4 class="text-sm font-black text-slate-900">Ejecutar Set de Pruebas (E31 a E47)</h4>
                            <p class="text-xs text-slate-600">
                                Use <b>«Validar XSD y Firmar XML»</b> para pruebas con el <code>.p12</code> local, o <b>«Transmitir en Vivo a DGII»</b> cuando haya cargado el <code>.p12</code> oficial del cliente.
                            </p>
                        </div>
                        <form method="post" action="{{ route('master.companies.mseller.cert-set', $company) }}" class="flex flex-wrap items-center gap-2 text-xs">
                            @csrf
                            <input type="hidden" name="redirect_to" value="company">
                            <input type="hidden" name="environment" value="{{ $company->activeMsellerEnvironment() }}">
                            <select name="document_type" class="rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold text-slate-900">
                                <option value="all">Todos los 10 tipos (E31 a E47)</option>
                                @foreach(['E31' => 'E31 · Crédito Fiscal', 'E32' => 'E32 · Consumo (<250k RFCE)', 'E33' => 'E33 · Nota Débito', 'E34' => 'E34 · Nota Crédito', 'E41' => 'E41 · Compras', 'E43' => 'E43 · Gastos Menores', 'E44' => 'E44 · Regímenes Especiales', 'E45' => 'E45 · Gubernamental', 'E46' => 'E46 · Exportaciones', 'E47' => 'E47 · Pagos al Exterior'] as $tp => $tl)
                                    <option value="{{ $tp }}">{{ $tl }}</option>
                                @endforeach
                            </select>
                            <select name="mode" class="rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold text-slate-900">
                                <option value="validate">Modo 1: Validar XSD y Firmar XML (Local)</option>
                                <option value="send">Modo 2: Transmitir en Vivo a DGII (Requiere .p12 oficial)</option>
                            </select>
                            <button class="rounded-xl bg-emerald-700 px-4 py-2 font-bold text-white hover:bg-emerald-800">
                                Ejecutar Set de Pruebas
                            </button>
                        </form>
                    </div>
                </div>

            {{-- =========================================================================
                 MODO B: VISTA EXCLUSIVA DEL PROVEEDOR EXTERNO MSELLER
                 ========================================================================= --}}
            @else
                <div class="grid gap-6 lg:grid-cols-2">
                    {{-- Paso 1: Credenciales de Subcuenta Externa MSeller --}}
                    <form method="post" action="{{ route('master.companies.mseller.update', $company) }}" class="rounded-2xl border border-amber-300 bg-amber-50/40 p-5 space-y-4" autocomplete="off">
                        @csrf @method('PUT')
                        <input type="hidden" name="ecf_engine_mode" value="mseller">
                        <input type="hidden" name="ecf_custom_base_url" value="https://ecf.api.mseller.app">

                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200 pb-3">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-800">Paso 1 · Subcuenta MSeller</p>
                                <h3 class="text-base font-black text-slate-900">Credenciales MSeller e-CF</h3>
                            </div>
                            <span class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-900">
                                {{ number_format((int) $company->mseller_requests_used_month) }} / {{ number_format((int) ($company->mseller_monthly_req_limit >= 999999 ? 1000 : ($company->mseller_monthly_req_limit ?: 1000))) }} reqs
                            </span>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-xs font-bold text-slate-700">
                                Correo cuenta MSeller
                                <input type="email" name="mseller_email" value="{{ old('mseller_email', ($company->mseller_email && $company->mseller_email !== 'ecf@glpcontrol.local') ? $company->mseller_email : '') }}" placeholder="{{ config('services.mseller.email') ?: 'facturacion@cliente.com' }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
                                <span class="mt-0.5 block text-[10px] font-normal text-slate-500">Vacío = usa <code>{{ config('services.mseller.email') }}</code> del .env</span>
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                Contraseña MSeller
                                <input type="password" name="mseller_password" autocomplete="new-password" placeholder="Deje vacío para conservar / usar .env" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm">
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                API Key · TesteCF
                                <input type="password" name="mseller_api_key_testecf" autocomplete="new-password" placeholder="X-API-KEY TesteCF (o usa .env)" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-mono">
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                API Key · CerteCF
                                <input type="password" name="mseller_api_key_certecf" autocomplete="new-password" placeholder="X-API-KEY CerteCF" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-mono">
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                API Key · eCF (Producción)
                                <input type="password" name="mseller_api_key_ecf" autocomplete="new-password" placeholder="X-API-KEY Producción eCF" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-mono">
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                Tope mensual de requests MSeller
                                <input type="number" name="mseller_monthly_req_limit" min="100" max="1000000" value="{{ old('mseller_monthly_req_limit', $company->mseller_monthly_req_limit >= 999999 ? 1000 : ($company->mseller_monthly_req_limit ?: 1000)) }}" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold">
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                Entorno activo DGII
                                <select name="mseller_environment" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold">
                                    @foreach(['TesteCF' => 'TesteCF · Pruebas', 'CerteCF' => 'CerteCF · Certificación', 'eCF' => 'eCF · Producción'] as $envVal => $envLabel)
                                        <option value="{{ $envVal }}" @selected(($company->mseller_environment ?: 'TesteCF') === $envVal)>{{ $envLabel }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block text-xs font-bold text-slate-700">
                                Etapa de Certificación
                                <select name="ecf_certification_status" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-semibold">
                                    @foreach(['not_started' => 'Sin iniciar / Pendiente', 'postulacion' => 'En postulación OFV', 'set_pruebas' => 'Set de pruebas en curso', 'declaracion_jurada' => 'Declaración jurada pendiente', 'production' => 'Certificado en Producción'] as $stVal => $stLbl)
                                        <option value="{{ $stVal }}" @selected((in_array($company->ecf_certification_status, ['pending', null, ''], true) ? 'not_started' : ($company->ecf_certification_status === 'certified' ? 'production' : $company->ecf_certification_status)) === $stVal)>{{ $stLbl }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>

                        <label class="block text-xs font-bold text-slate-700">
                            Webhook Signing Secret (<code>whsec_...</code>)
                            <input type="password" name="mseller_webhook_secret" autocomplete="new-password" placeholder="Secreto HMAC del Webhook MSeller" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm font-mono">
                        </label>

                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                            <button class="rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-blue-700">
                                Guardar Configuración MSeller
                            </button>
                            <label class="inline-flex items-center gap-2 text-xs font-bold text-red-700 cursor-pointer">
                                <input type="checkbox" name="clear_mseller_credentials" value="1" class="rounded border-slate-300 text-red-600">
                                <span>Limpiar credenciales propias</span>
                            </label>
                        </div>
                    </form>

                    {{-- Paso 2 y 3 en Modo MSeller: Certificado .p12 + Datos OFV MSeller --}}
                    <div class="space-y-4">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5 space-y-3">
                            <div class="flex items-center justify-between">
                                <h3 class="text-base font-black text-slate-900">Paso 2 · Certificado (.p12) en Subcuenta MSeller</h3>
                                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $company->hasActiveCertificate() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $company->hasActiveCertificate() ? '✓ Certificado Activo' : '⚠ Pendiente .p12' }}
                                </span>
                            </div>
                            <form method="post" action="{{ route('master.companies.mseller.certificate.upload', $company) }}" enctype="multipart/form-data" class="space-y-3">
                                @csrf
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <label class="block text-xs font-bold text-slate-700">
                                        Archivo .p12 o .pfx
                                        <input type="file" name="certificate_file" accept=".p12,.pfx" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                                    </label>
                                    <label class="block text-xs font-bold text-slate-700">
                                        Contraseña del .p12
                                        <input type="password" name="certificate_password" required autocomplete="new-password" placeholder="Contraseña del .p12" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-mono">
                                    </label>
                                </div>
                                <button class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                                    Instalar Certificado en Subcuenta MSeller
                                </button>
                            </form>
                        </div>

                        <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-5 space-y-3 text-xs">
                            <h3 class="text-sm font-black text-slate-900">Paso 3 · Datos OFV para Proveedor Externo MSeller</h3>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <div class="rounded-xl border border-amber-200 bg-white p-2.5">
                                    <span class="block text-slate-500">Tipo / Software:</span>
                                    <b>Desarrollo EXTERNO · MSeller (v1.0)</b>
                                </div>
                                <div class="rounded-xl border border-amber-200 bg-white p-2.5">
                                    <span class="block text-slate-500">Proveedor y RNC:</span>
                                    <b>IT SOLUCLICK SRL · 130862346</b>
                                </div>
                                <div class="rounded-xl border border-amber-200 bg-white p-2.5 sm:col-span-2 font-mono text-[11px]">
                                    URLs: <b>https://ecf.api.mseller.app/CerteCF</b> | <b>https://ecf.api.mseller.app/eCF</b>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Datos de referencia de proveedores soportados (Oculto para no recargar la pantalla) --}}
            <div class="hidden" aria-hidden="true">IT SOLUCLICK SRL 130862346</div>

            {{-- Verificación Pre-Producción DGII (Resumen para paso a Producción) --}}
            @php($chk = $preProdChecklist ?? [])
            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-600">Checklist Pre-Producción DGII (Ley 32-23)</p>
                        <p class="text-xs text-slate-500">Verifique estos requisitos antes de cambiar el ambiente a <b>Producción (eCF)</b> y emitir facturas reales en POS.</p>
                    </div>
                    @if($isSellerNet)
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ !empty($chk['engine_online']) ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                            {{ !empty($chk['engine_online']) ? '● Motor sincronizable en línea' : '⚠ Motor sin endpoint /resumen actualizado' }}
                        </span>
                    @endif
                </div>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5 text-xs">
                    <div class="rounded-xl border bg-white p-2.5 {{ !empty($chk['cert_official']) ? 'border-emerald-300' : (!empty($chk['cert_uploaded']) ? 'border-amber-300' : 'border-red-200') }}">
                        <span class="block text-[10px] font-bold uppercase text-slate-400">1. Certificado .p12</span>
                        <b class="{{ !empty($chk['cert_official']) ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ !empty($chk['cert_official']) ? '✓ Oficial Activo' : (!empty($chk['cert_uploaded']) ? '⚠ De prueba / revisar' : '✕ Falta .p12') }}
                        </b>
                    </div>
                    <div class="rounded-xl border bg-white p-2.5 {{ !empty($chk['prod_api_key']) ? 'border-emerald-300' : 'border-amber-300' }}">
                        <span class="block text-[10px] font-bold uppercase text-slate-400">2. API Key eCF (Prod)</span>
                        <b class="{{ !empty($chk['prod_api_key']) ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ !empty($chk['prod_api_key']) ? '✓ Configurada' : '✕ Falta API Key eCF' }}
                        </b>
                    </div>
                    <div class="rounded-xl border bg-white p-2.5 {{ ((int) ($chk['active_sequences'] ?? 0)) > 0 ? 'border-emerald-300' : 'border-red-200' }}">
                        <span class="block text-[10px] font-bold uppercase text-slate-400">3. Secuencias e-NCF</span>
                        <b class="{{ ((int) ($chk['active_sequences'] ?? 0)) > 0 ? 'text-emerald-700' : 'text-red-700' }}">
                            {{ ((int) ($chk['active_sequences'] ?? 0)) > 0 ? '✓ '.$chk['active_sequences'].' rango(s) vigentes' : '✕ Sin rangos activos' }}
                        </b>
                    </div>
                    <div class="rounded-xl border bg-white p-2.5 {{ !empty($chk['env_is_prod']) ? 'border-emerald-300' : 'border-blue-200' }}">
                        <span class="block text-[10px] font-bold uppercase text-slate-400">4. Entorno Activo</span>
                        <b class="{{ !empty($chk['env_is_prod']) ? 'text-emerald-700' : 'text-blue-800' }}">
                            {{ $company->activeMsellerEnvironment() }}
                        </b>
                    </div>
                    <div class="rounded-xl border bg-white p-2.5 {{ !empty($chk['cert_stage_prod']) ? 'border-emerald-300' : 'border-amber-300' }}">
                        <span class="block text-[10px] font-bold uppercase text-slate-400">5. Etapa OFV DGII</span>
                        <b class="{{ !empty($chk['cert_stage_prod']) ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ !empty($chk['cert_stage_prod']) ? '✓ Producción' : ($company->ecf_certification_status ?: 'Pendiente') }}
                        </b>
                    </div>
                </div>
            </div>

            {{-- Monitoreo Fiscal e-CF de la Empresa --}}
            @php($ecfTotal = (int) ($ecfStats['total'] ?? 0))
            @php($ecfAccepted = (int) ($ecfStats['accepted'] ?? 0))
            @php($ecfPending = (int) ($ecfStats['pending'] ?? 0))
            @php($ecfNotFound = (int) ($ecfStats['not_found'] ?? 0))
            @php($ecfRejected = (int) ($ecfStats['rejected'] ?? 0))
            @php($ecfVoided = (int) ($ecfStats['voided'] ?? 0))
            @php($ecfAcceptanceRate = $ecfTotal > 0 ? (int) round(($ecfAccepted / $ecfTotal) * 100) : 0)
            @php($ecfAcceptedPct = $ecfTotal > 0 ? round(($ecfAccepted / $ecfTotal) * 100, 1) : 0)
            @php($ecfPendingPct = $ecfTotal > 0 ? round(($ecfPending / $ecfTotal) * 100, 1) : 0)
            @php($ecfRejectedPct = $ecfTotal > 0 ? round(($ecfRejected / $ecfTotal) * 100, 1) : 0)
            @php($ecfVoidedPct = $ecfTotal > 0 ? max(0, 100 - $ecfAcceptedPct - $ecfPendingPct - $ecfRejectedPct) : 0)
            @php($ecfHealth = $ecfTotal === 0 ? 'idle' : (($ecfRejected > 0 && $ecfAcceptanceRate < 70) ? 'attention' : ($ecfPending > 0 ? 'processing' : 'healthy')))
            @php($ecfCompanyName = $company->trade_name ?: $company->legal_name)
            @php($activeFilterEnv = $selectedEcfEnv ?? $company->activeMsellerEnvironment())
            @php($countsByEnv = $envCounts ?? ['all' => $ecfTotal, 'eCF' => 0, 'CerteCF' => 0, 'TesteCF' => 0])
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 bg-gradient-to-r from-slate-50 via-white to-blue-50/40 px-6 py-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-blue-700">Monitoreo Fiscal · Entorno {{ $activeFilterEnv === 'all' ? 'Todos' : $activeFilterEnv }}</p>
                                @if($ecfHealth === 'healthy')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                                        Operación estable
                                    </span>
                                @elseif($ecfHealth === 'processing')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                        En proceso DGII
                                    </span>
                                @elseif($ecfHealth === 'attention')
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-red-100 px-2.5 py-0.5 text-[11px] font-bold text-red-800">
                                        <span class="h-1.5 w-1.5 rounded-full bg-red-600"></span>
                                        Revisar rechazos
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">
                                        <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                                        Sin emisiones aún
                                    </span>
                                @endif
                            </div>
                            <div>
                                <h3 class="text-xl font-black tracking-tight text-slate-900">{{ $ecfCompanyName }}</h3>
                                <p class="mt-1 max-w-2xl text-sm text-slate-500">
                                    Resumen de e-CF generados por entorno, aceptación DGII y descarga de XML firmados con timbre QR.
                                </p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if($isSellerNet)
                                <form method="post" action="{{ route('master.companies.mseller.sync-documents', $company) }}">
                                    @csrf
                                    <input type="hidden" name="ecf_env" value="{{ $activeFilterEnv }}">
                                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2.5 text-xs font-bold text-emerald-900 hover:bg-emerald-100">
                                        🔄 Sincronizar desde Motor
                                    </button>
                                </form>
                                <button type="button" id="btn-master-reconcile-dgii" data-env="{{ $activeFilterEnv }}" class="inline-flex items-center gap-1.5 rounded-xl border border-blue-300 bg-blue-50 px-3.5 py-2.5 text-xs font-bold text-blue-900 hover:bg-blue-100">
                                    🔎 Validar pendientes ante DGII (Lotes)
                                </button>
                            @endif
                            <a href="{{ route('master.ecf-engine.index', ['company_id' => $company->id]) }}" class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                                Centro global del motor e-CF
                                <span aria-hidden="true">→</span>
                            </a>
                        </div>
                    </div>

                    {{-- Filtro rápido de Entorno (carga las facturas correspondientes de Producción / Certificación / Pruebas) --}}
                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-200/70 pt-3">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mr-1">Filtrar entorno:</span>
                        @foreach(['all' => 'Todos', 'eCF' => 'Producción (eCF)', 'CerteCF' => 'Certificación (CerteCF)', 'TesteCF' => 'Pruebas (TesteCF)'] as $envKey => $envLabel)
                            <a href="{{ route('master.companies.show', ['company' => $company, 'tab' => 'mseller', 'ecf_env' => $envKey]) }}"
                               class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition {{ $activeFilterEnv === $envKey ? 'bg-slate-900 text-white shadow-sm' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100' }}">
                                <span>{{ $envLabel }}</span>
                                <span class="rounded-full px-1.5 py-0.2 font-mono text-[10px] {{ $activeFilterEnv === $envKey ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">
                                    {{ number_format((int) ($countsByEnv[$envKey] ?? 0)) }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <div class="space-y-5 p-6">
                    <div class="grid gap-4 lg:grid-cols-[1.15fr_1fr]">
                        <div class="rounded-2xl border border-emerald-200 bg-gradient-to-br from-emerald-50 to-white p-5">
                            <div class="flex flex-wrap items-end justify-between gap-4">
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Aceptados / firmados</p>
                                    <p class="mt-1 text-4xl font-black tracking-tight text-emerald-900">{{ number_format($ecfAccepted) }}</p>
                                    <p class="mt-1 text-xs font-semibold text-emerald-700/80">Con código de seguridad y XML listo para descarga</p>
                                </div>
                                <div class="rounded-2xl border border-emerald-200/80 bg-white/80 px-4 py-3 text-right">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-600">Tasa de aceptación</p>
                                    <p class="text-2xl font-black text-emerald-900">{{ $ecfAcceptanceRate }}%</p>
                                    <p class="text-[11px] font-semibold text-slate-500">{{ number_format($ecfTotal) }} generados</p>
                                </div>
                            </div>
                            @if($ecfTotal > 0)
                                <div class="mt-5 space-y-2">
                                    <div class="flex h-2.5 overflow-hidden rounded-full bg-slate-100">
                                        <div class="bg-emerald-500" style="width: {{ $ecfAcceptedPct }}%"></div>
                                        <div class="bg-amber-400" style="width: {{ $ecfPendingPct }}%"></div>
                                        <div class="bg-red-500" style="width: {{ $ecfRejectedPct }}%"></div>
                                        <div class="bg-slate-400" style="width: {{ $ecfVoidedPct }}%"></div>
                                    </div>
                                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-[11px] font-semibold text-slate-500">
                                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Aceptados</span>
                                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-400"></span>En cola</span>
                                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-red-500"></span>Rechazados</span>
                                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-slate-400"></span>Anulados</span>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total generados</p>
                                <p class="mt-2 text-2xl font-black text-slate-900">{{ number_format($ecfTotal) }}</p>
                                <p class="mt-1 text-[11px] font-semibold text-slate-500">Todos los e-CF de la empresa</p>
                            </div>
                            <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700">En cola DGII</p>
                                <p class="mt-2 text-2xl font-black text-amber-900">{{ number_format($ecfPending) }}</p>
                                <p class="mt-1 text-[11px] font-semibold text-amber-700/80">Pendientes de TrackId</p>
                            </div>
                            <div class="rounded-2xl border border-red-200 bg-red-50/70 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-red-700">Rechazados</p>
                                <p class="mt-2 text-2xl font-black text-red-900">{{ number_format($ecfRejected) }}</p>
                                <p class="mt-1 text-[11px] font-semibold text-red-700/80">Requieren corrección</p>
                            </div>
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Anulados ANECF</p>
                                <p class="mt-2 text-2xl font-black text-slate-900">{{ number_format($ecfVoided) }}</p>
                                <p class="mt-1 text-[11px] font-semibold text-slate-500">Secuencias anuladas</p>
                            </div>
                        </div>
                    </div>

                    @if($ecfNotFound > 0)
                        <div class="rounded-2xl border border-orange-200 bg-orange-50 px-4 py-3 text-xs text-orange-900">
                            <b>{{ number_format($ecfNotFound) }} comprobante(s) con estado DGII código 0 (No encontrado):</b> no figuran en el portal DGII bajo este RNC o fueron emitidos en otro entorno/fecha histórica. Se excluyen de los rechazos reales.
                        </div>
                    @endif

                    <div id="master-reconcile-box" class="hidden rounded-2xl border border-blue-200 bg-blue-50/70 p-4 text-xs space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-blue-950">Validación de pendientes ante DGII en curso...</span>
                            <span id="master-reconcile-counter" class="font-mono font-bold text-blue-900">0%</span>
                        </div>
                        <div class="h-2.5 overflow-hidden rounded-full bg-blue-100">
                            <div id="master-reconcile-bar" class="h-full bg-blue-600 transition-all duration-300" style="width: 0%"></div>
                        </div>
                        <p id="master-reconcile-msg" class="font-semibold text-blue-900"></p>
                    </div>

                    <div data-fiscal-backup-container class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-blue-700">Respaldo Contable en ZIP (Mes a Mes · Por Tipo)</p>
                                <p class="text-xs text-slate-500">Carpetas <code>YYYY-MM_Mes/Tipo_Comprobante/RI_*.pdf</code> + índices CSV contables.</p>
                            </div>
                        </div>
                        <form
                            id="master-backup-form"
                            data-fiscal-backup-form
                            method="post"
                            action="{{ route('master.companies.backups.download', $company) }}"
                            data-prepare-url="{{ route('master.companies.backups.prepare', $company) }}"
                            data-download-url="{{ route('master.companies.backups.download', $company) }}"
                            data-email-url="{{ route('master.companies.backups.email', $company) }}"
                            class="grid gap-2.5 sm:grid-cols-6 items-end"
                        >
                            @csrf
                            <label class="text-[11px] font-bold text-slate-700">Período
                                <select name="period_mode" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-2.5 py-2 text-xs">
                                    <option value="month" selected>Por mes</option>
                                    <option value="range">Por rango</option>
                                </select>
                            </label>
                            <label class="text-[11px] font-bold text-slate-700">Mes
                                <input type="month" name="month" value="{{ now()->format('Y-m') }}" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-2.5 py-2 text-xs">
                            </label>
                            <label class="text-[11px] font-bold text-slate-700">Desde
                                <input type="date" name="date_from" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-2.5 py-2 text-xs">
                            </label>
                            <label class="text-[11px] font-bold text-slate-700">Hasta
                                <input type="date" name="date_to" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-2.5 py-2 text-xs">
                            </label>
                            <label class="text-[11px] font-bold text-slate-700 sm:col-span-2">Correo (opcional; vacío = empresa)
                                <input type="email" name="recipient_email" value="{{ $company->backup_email ?: $company->email }}" placeholder="contabilidad@cliente.com" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-2.5 py-2 text-xs">
                            </label>
                            <div class="flex flex-wrap gap-2 sm:col-span-6 justify-end">
                                <button type="submit" formaction="{{ route('master.companies.backups.download', $company) }}" data-backup-action="download" class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50">
                                    ⬇️ Descargar ZIP Contable
                                </button>
                                <button type="submit" formaction="{{ route('master.companies.backups.email', $company) }}" data-backup-action="email" class="rounded-xl bg-blue-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-blue-700">
                                    📧 Enviar Respaldo al Cliente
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

                    <div class="overflow-hidden rounded-2xl border border-slate-200">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/90 px-4 py-3">
                            <div>
                                <p class="text-sm font-black text-slate-900">Últimos comprobantes</p>
                                <p class="text-[11px] font-semibold text-slate-500">Descarga XML firmado y consulta del timbre QR</p>
                            </div>
                            <span class="rounded-full bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 ring-1 ring-slate-200">
                                {{ ($recentEcfs ?? collect())->count() }} recientes
                            </span>
                        </div>
                        <div class="table-scroll table-scroll-sticky">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-white text-[11px] font-bold uppercase tracking-wide text-slate-400">
                                    <tr>
                                        <th class="px-4 py-3">Fecha / Ambiente</th>
                                        <th class="px-4 py-3">Tipo / e-NCF</th>
                                        <th class="px-4 py-3">Código Seguridad</th>
                                        <th class="px-4 py-3">Estado DGII</th>
                                        <th class="px-4 py-3">TrackId</th>
                                        <th class="px-4 py-3 text-right">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($recentEcfs ?? [] as $doc)
                                        <tr class="hover:bg-slate-50/80">
                                            <td class="px-4 py-3">
                                                <div class="font-bold text-slate-900">{{ $doc->created_at?->format('d/m/Y H:i:s') }}</div>
                                                <span class="mt-1 inline-flex rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600">{{ $doc->environment }}</span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="rounded bg-blue-100 px-1.5 py-0.5 font-bold text-blue-900">{{ $doc->document_type }}</span>
                                                <div class="mt-1 font-mono font-bold text-slate-900">{{ $doc->encf }}</div>
                                            </td>
                                            <td class="px-4 py-3 font-mono font-black text-slate-900">
                                                {{ $doc->security_code ?: '—' }}
                                            </td>
                                            <td class="px-4 py-3">
                                                @php($isDocRejected = in_array($doc->status, ['rejected', 'error'], true) || str_contains(mb_strtolower($doc->statusLabel()), 'rechaz'))
                                                @if(in_array($doc->status, ['accepted', 'accepted_conditional'], true) && ! $isDocRejected)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 font-bold text-emerald-800">✓ {{ $doc->statusLabel() }}</span>
                                                @elseif($doc->status === 'not_found')
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-orange-100 px-2.5 py-0.5 font-bold text-orange-900">⚠ {{ $doc->statusLabel() }}</span>
                                                @elseif($isDocRejected)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2.5 py-0.5 font-bold text-red-800">✕ {{ $doc->statusLabel() }}</span>
                                                @else
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 font-bold text-amber-800">● {{ $doc->statusLabel() }}</span>
                                                @endif
                                                <div class="mt-1 max-w-xs text-[11px] leading-snug {{ $isDocRejected ? 'font-semibold text-red-700' : 'text-slate-500' }}">
                                                    {{ $doc->diagnosticMessage() }}
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 font-mono text-[11px] text-slate-600">
                                                {{ $doc->dgii_track_id ?: ($doc->internal_track_id ?: '—') }}
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <div class="inline-flex items-center justify-end gap-2">
                                                    @if($doc->qr_url)
                                                        <a href="{{ $doc->qr_url }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1.5 font-bold text-blue-800 hover:bg-blue-100">
                                                            Timbre QR ↗
                                                        </a>
                                                    @endif
                                                    @if($doc->id)
                                                        <a href="{{ route('master.companies.ecf.print', ['company' => $company, 'ecfDocument' => $doc]) }}" target="_blank" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-bold text-slate-700 hover:bg-slate-100">
                                                            RI
                                                        </a>
                                                    @endif
                                                    @if($doc->id && $doc->signed_xml)
                                                        <a href="{{ route('master.companies.ecf.xml', ['company' => $company, 'ecfDocument' => $doc]) }}" class="rounded-lg bg-slate-900 px-2.5 py-1.5 font-bold text-white hover:bg-slate-800">
                                                            Descargar XML
                                                        </a>
                                                    @elseif(!empty($doc->is_remote_only) && !empty($doc->has_remote_xml))
                                                        <a href="{{ route('master.companies.ecf.remote-xml', ['company' => $company, 'encf' => $doc->encf, 'env' => $doc->environment]) }}" class="rounded-lg bg-slate-900 px-2.5 py-1.5 font-bold text-white hover:bg-slate-800">
                                                            Descargar XML
                                                        </a>
                                                    @endif
                                                    @if(!$doc->qr_url && !$doc->signed_xml && empty($doc->has_remote_xml))
                                                        <span class="text-[11px] font-semibold text-slate-400">Sin archivos</span>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="px-4 py-10 text-center">
                                                <p class="text-sm font-bold text-slate-700">Aún no hay comprobantes en esta empresa</p>
                                                <p class="mt-1 text-xs text-slate-500">
                                                    Ejecuta <span class="font-bold text-slate-700">«Ejecutar Set de Pruebas DGII»</span> arriba para generar y revisar los XML firmados.
                                                </p>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    @if($tab === 'subscription')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-black">Cambio manual de plan</h2>
            <p class="mt-1 text-sm text-slate-500">La aplicación no cobra, reembolsa ni prorratea. Para una prueba gratis con fecha corta, use la pestaña Licencia.</p>
            <p class="mt-3 text-sm">Suscripción actual: {{ $subscription?->plan?->name ?? 'Sin suscripción' }} · política {{ $subscription->billing_policy ?? 'manual_no_charge' }}</p>
            <form method="post" action="{{ route('master.companies.plan.preview', $company) }}" class="mt-4 grid gap-3 md:grid-cols-2">
                @csrf
                <label class="text-sm font-semibold">Plan
                    <select name="commercial_plan_id" class="mt-1 w-full rounded-xl border-slate-300" required>
                        @foreach($plans as $plan)
                            <option value="{{ $plan->id }}" @selected(old('commercial_plan_id', $license?->commercial_plan_id) == $plan->id)>{{ $plan->name }} · {{ $plan->max_users }} usuarios · {{ $plan->max_stations }} sucursales</option>
                        @endforeach
                    </select>
                </label>
                <div class="md:col-span-2"><button class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">Previsualizar</button></div>
            </form>
            @if($preview)
                <form method="post" action="{{ route('master.companies.plan.apply', $company) }}" class="mt-6 space-y-4 rounded-2xl border border-amber-200 bg-amber-50 p-4">
                    @csrf
                    <input type="hidden" name="commercial_plan_id" value="{{ $preview['to_plan']['id'] }}">
                    <p class="text-sm font-bold">{{ $preview['billing_effect'] }} Destino: {{ $preview['to_plan']['name'] }}.</p>
                    @if($preview['requires_user_selection'])
                        <fieldset><legend class="text-sm font-bold">Usuarios que conservan acceso</legend>
                            @foreach($preview['users'] as $user)
                                <label class="mt-1 block text-sm"><input type="checkbox" name="keep_user_ids[]" value="{{ $user['id'] }}"> {{ $user['name'] }} ({{ $user['role'] }})</label>
                            @endforeach
                        </fieldset>
                    @endif
                    @if($preview['requires_station_selection'])
                        <fieldset><legend class="text-sm font-bold">Sucursales que conservan acceso</legend>
                            @foreach($preview['stations'] as $station)
                                <label class="mt-1 block text-sm"><input type="checkbox" name="keep_station_ids[]" value="{{ $station['id'] }}"> {{ $station['name'] }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                    <label class="block text-sm font-semibold">Motivo<textarea name="reason" required minlength="8" class="mt-1 w-full rounded-xl border-slate-300"></textarea></label>
                    <button class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">Confirmar cambio</button>
                </form>
            @endif
        </section>
    @endif

    @if($tab === 'modules')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-black">Excepciones temporales</h2>
            <form method="post" action="{{ route('master.companies.modules.override', $company) }}" class="mt-4 grid gap-3 md:grid-cols-2">
                @csrf
                <label class="text-sm font-semibold">Módulo<select name="system_module_id" class="mt-1 w-full rounded-xl border-slate-300">@foreach($modules as $module)<option value="{{ $module->id }}">{{ $module->name }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold">Efecto<select name="effect" class="mt-1 w-full rounded-xl border-slate-300"><option value="grant">Conceder</option><option value="deny">Denegar</option></select></label>
                <label class="text-sm font-semibold">Vence<input type="datetime-local" name="expires_at" class="mt-1 w-full rounded-xl border-slate-300"></label>
                <label class="text-sm font-semibold md:col-span-2">Motivo<textarea name="reason" required minlength="8" class="mt-1 w-full rounded-xl border-slate-300"></textarea></label>
                <button class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">Guardar excepción</button>
            </form>
            <ul class="mt-4 text-sm">
                @foreach($overrides as $override)
                    <li>{{ $modules->firstWhere('id', $override->system_module_id)?->name }} · {{ $override->effect }} · {{ $override->reason }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($tab === 'license')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-black">{{ $license->name ?? 'Sin licencia' }}</h2>
            @if($license)
                <p class="mt-2 text-sm">Plan {{ $license->commercialPlan->name ?? 'Sin plan' }} · vence {{ $license->ends_at?->format('d/m/Y H:i') }} · {{ $license->assignments->where('status', 'active')->count() }}/{{ $license->max_users }} usuarios · {{ $license->max_stations }} sucursales</p>
                <div class="mt-5">
                    @include('master.licenses.change-plan', ['license' => $license->loadMissing('company.stations'), 'plans' => $plans])
                </div>
            @else
                <p class="mt-2 text-sm text-slate-500">Esta empresa no tiene licencia. Créela desde Licencias.</p>
            @endif
        </section>
    @endif

    @if($tab === 'users')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <ul class="space-y-2 text-sm">@foreach($users as $user)<li>{{ $user->name }} · {{ $user->email }} · {{ $user->roleSlug() }} · {{ $user->active ? 'activo' : 'inactivo' }}</li>@endforeach</ul>
        </section>
    @endif

    @if($tab === 'stations')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <ul class="space-y-2 text-sm">@foreach($stations as $station)<li>{{ $station->code }} · {{ $station->name }} · {{ $station->active ? 'activa' : 'inactiva' }}</li>@endforeach</ul>
        </section>
    @endif

    @if($tab === 'history')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <ul class="space-y-2 text-sm">@forelse($events as $event)<li>{{ $event->created_at?->format('d/m/Y H:i') }} · {{ $event->event_type }} · {{ $event->fromPlan->name ?? 'sin plan' }} → {{ $event->toPlan->name ?? 'sin plan' }} · {{ $event->reason }}</li>@empty<li>Sin cambios de entitlement.</li>@endforelse</ul>
        </section>
    @endif
</div>
@if($tab === 'mseller')
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const btn = document.getElementById('btn-master-reconcile-dgii');
    if (!btn) return;
    const box = document.getElementById('master-reconcile-box');
    const bar = document.getElementById('master-reconcile-bar');
    const pctLabel = document.getElementById('master-reconcile-counter');
    const msg = document.getElementById('master-reconcile-msg');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());
    btn.addEventListener('click', async () => {
        btn.disabled = true;
        const orig = btn.textContent;
        const env = btn.dataset.env || 'eCF';
        box?.classList.remove('hidden');
        let afterId = 0;
        let totals = { processed: 0, accepted: 0, conditional: 0, rejected: 0, not_found: 0, pending: 0 };
        const startPending = Math.max(1, {{ (int) ($ecfStats['pending'] ?? 0) }});
        try {
            while (true) {
                btn.textContent = `Validando (${totals.processed})...`;
                const r = await fetch('{{ route("master.companies.ecf.reconcile", $company) }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                    body: JSON.stringify({ environment: env, batch_size: 25, after_id: afterId })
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
                const pct = Math.min(100, Math.round((totals.processed / Math.max(startPending, totals.processed + (data.remaining || 0))) * 100));
                if (bar) bar.style.width = `${pct}%`;
                if (pctLabel) pctLabel.textContent = `${pct}%`;
                if (msg) msg.textContent = `Procesados: ${totals.processed} · Aceptados: ${totals.accepted + totals.conditional} · No encontrados (DGII 0): ${totals.not_found} · Rechazados: ${totals.rejected} · Siguen pendientes: ${data.remaining || 0}`;
                if ((data.processed || 0) === 0 || (data.remaining || 0) <= 0) break;
            }
            if (bar) bar.style.width = '100%';
            if (pctLabel) pctLabel.textContent = '100%';
            if (msg) msg.innerHTML += ' · <b>✓ Conciliación finalizada.</b> <a href="" class="underline ml-1">Actualizar vista</a>';
        } catch (err) {
            if (msg) msg.textContent = 'Error: ' + (err.message || 'No se pudo completar la conciliación.');
        } finally {
            btn.disabled = false;
            btn.textContent = orig;
        }
    });
})();
</script>
@endif
@endsection
