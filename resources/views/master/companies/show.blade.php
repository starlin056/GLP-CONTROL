@extends('layouts.master')
@section('title', $company->legal_name.' · Master')
@section('heading', 'Ficha de empresa')
@section('content')
@php($tab = request('tab', 'general'))
<div class="space-y-6">
    @if(session('status'))<div class="rounded-xl bg-emerald-50 p-4 text-sm font-semibold text-emerald-700">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif
    <div class="flex flex-wrap gap-2">
        @foreach(['general' => 'General', 'mseller' => 'e-CF / MSeller', 'subscription' => 'Suscripción', 'modules' => 'Módulos', 'license' => 'Licencia', 'users' => 'Usuarios', 'stations' => 'Sucursales', 'history' => 'Historial'] as $key => $label)
            <a class="rounded-xl px-3 py-2 text-xs font-bold {{ $tab === $key ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200' }}" href="{{ route('master.companies.show', $company) }}?tab={{ $key }}">{{ $label }}</a>
        @endforeach
    </div>

    @if($tab === 'general')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-2xl font-black">{{ $company->legal_name }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $company->trade_name }} · RNC {{ $company->tax_id ?: 'Sin RNC' }}</p>
            <p class="mt-4 text-sm">Estado: {{ $company->active ? 'Activa' : 'Suspendida' }} · {{ $company->users_count }} usuarios · {{ $company->stations_count }} sucursales</p>
        </section>
    @endif

    @if($tab === 'mseller')
        <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Aprovisionamiento Multi-Tenant Cifrado</p>
                    <h2 class="mt-1 text-xl font-black text-slate-900">Credenciales MSeller e-CF de {{ $company->trade_name ?: $company->legal_name }}</h2>
                    <p class="mt-1 text-xs text-slate-500">Todas las contraseñas, API Keys y secretos Webhook se cifran con AES-256 en la base de datos. El cliente nunca ve la tarifa mayorista de MSeller.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="post" action="{{ route('master.companies.mseller.test', $company) }}">
                        @csrf
                        <button class="rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800">
                            Probar Login MSeller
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

            <div class="grid gap-4 sm:grid-cols-3 text-xs">
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    <span class="block font-bold uppercase text-slate-400">Ambiente Activo</span>
                    <b class="mt-1 block text-base text-slate-900">{{ $company->activeMsellerEnvironment() }}</b>
                    <span class="text-slate-500">Credenciales propias: {{ $company->hasCustomMsellerCredentials() ? 'Sí (aisladas)' : 'Usando .env global' }}</span>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    <span class="block font-bold uppercase text-slate-400">Peticiones API (Mes UTC {{ $company->mseller_requests_month_key ?: now()->utc()->format('Y-m') }})</span>
                    <b class="mt-1 block text-base text-slate-900">{{ number_format((int) $company->mseller_requests_used_month) }} / {{ number_format((int) ($company->mseller_monthly_req_limit ?: 2000)) }}</b>
                    <span class="text-slate-500">Incluye envíos y consultas batch</span>
                </div>
                <div class="rounded-2xl border border-blue-200 bg-blue-50 p-4">
                    <span class="block font-bold uppercase text-blue-700">Webhook Receptor HMAC</span>
                    <code class="mt-1 block break-all font-mono text-[11px] font-bold text-blue-950">{{ route('webhooks.mseller.ecf') }}</code>
                    <span class="text-blue-700">Regístrelo en MSeller para evitar polling</span>
                </div>
            </div>

            <form method="post" action="{{ route('master.companies.mseller.update', $company) }}" class="grid gap-4 md:grid-cols-2" autocomplete="off">
                @csrf @method('PUT')
                <label class="block text-xs font-bold text-slate-700">
                    Correo cuenta MSeller del cliente
                    <input type="email" name="mseller_email" value="{{ old('mseller_email', $company->mseller_email) }}" placeholder="facturacion@cliente.com" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    Contraseña cuenta MSeller {{ filled($company->mseller_password) ? '(Guardada · deje vacío para conservar)' : '' }}
                    <input type="password" name="mseller_password" autocomplete="new-password" placeholder="{{ filled($company->mseller_password) ? '••••••••••••' : 'Contraseña MSeller' }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm">
                </label>

                <label class="block text-xs font-bold text-slate-700">
                    API Key · TesteCF {{ filled($company->mseller_api_key_testecf) ? '(Configurada)' : '' }}
                    <input type="password" name="mseller_api_key_testecf" autocomplete="new-password" placeholder="{{ filled($company->mseller_api_key_testecf) ? '•••••••••••• (conservar)' : 'X-API-KEY de TesteCF' }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm font-mono">
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    API Key · CerteCF (Certificación DGII) {{ filled($company->mseller_api_key_certecf) ? '(Configurada)' : '' }}
                    <input type="password" name="mseller_api_key_certecf" autocomplete="new-password" placeholder="{{ filled($company->mseller_api_key_certecf) ? '•••••••••••• (conservar)' : 'X-API-KEY de CerteCF' }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm font-mono">
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    API Key · eCF (Producción DGII) {{ filled($company->mseller_api_key_ecf) ? '(Configurada)' : '' }}
                    <input type="password" name="mseller_api_key_ecf" autocomplete="new-password" placeholder="{{ filled($company->mseller_api_key_ecf) ? '•••••••••••• (conservar)' : 'X-API-KEY de Producción eCF' }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm font-mono">
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    Webhook Signing Secret (`whsec_...`) {{ filled($company->mseller_webhook_secret) ? '(Configurado)' : '' }}
                    <input type="password" name="mseller_webhook_secret" autocomplete="new-password" placeholder="{{ filled($company->mseller_webhook_secret) ? '•••••••••••• (conservar)' : 'Secreto HMAC del Webhook' }}" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm font-mono">
                </label>

                <label class="block text-xs font-bold text-slate-700">
                    Entorno activo de emisión
                    <select name="mseller_environment" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm font-semibold">
                        @foreach(['TesteCF' => 'TesteCF · Pre-Certificación / Pruebas', 'CerteCF' => 'CerteCF · Set de Pruebas DGII', 'eCF' => 'eCF · Producción Oficial DGII'] as $envVal => $envLabel)
                            <option value="{{ $envVal }}" @selected(($company->mseller_environment ?: 'TesteCF') === $envVal)>{{ $envLabel }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    Etapa de Certificación DGII
                    <select name="ecf_certification_status" class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm font-semibold">
                        @foreach(['not_started' => 'Sin iniciar / Pendiente', 'postulacion' => 'En postulación OFV', 'set_pruebas' => 'Set de pruebas en curso', 'declaracion_jurada' => 'Declaración jurada pendiente', 'production' => 'Certificado en Producción (Oculta Serie B salvo contingencia)'] as $stVal => $stLbl)
                            <option value="{{ $stVal }}" @selected((in_array($company->ecf_certification_status, ['pending', null, ''], true) ? 'not_started' : ($company->ecf_certification_status === 'certified' ? 'production' : $company->ecf_certification_status)) === $stVal)>{{ $stLbl }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-700">
                    Tope técnico mensual de requests API en MSeller
                    <input type="number" name="mseller_monthly_req_limit" min="100" max="1000000" value="{{ old('mseller_monthly_req_limit', $company->mseller_monthly_req_limit ?: 2000) }}" required class="mt-1 w-full rounded-xl border border-slate-300 p-2.5 text-sm font-semibold">
                    <span class="mt-1 block text-[11px] font-normal text-slate-500">Ej. 2000 para plan Gratis (250 e-CF) o 6000 para plan Pro (500 e-CF). Para el tope comercial de facturas cobradas al cliente configure "Tope duro mensual" en su Licencia.</span>
                </label>
                <div class="flex items-center pt-5">
                    <label class="inline-flex items-center gap-2 text-xs font-bold text-red-700 cursor-pointer">
                        <input type="checkbox" name="clear_mseller_credentials" value="1" class="rounded border-slate-300 text-red-600">
                        <span>Limpiar credenciales propias de esta empresa</span>
                    </label>
                </div>

                <div class="md:col-span-2 pt-2">
                    <button class="rounded-xl bg-blue-600 px-6 py-3 text-sm font-bold text-white hover:bg-blue-700">
                        Guardar Configuración MSeller e-CF
                    </button>
                </div>
            </form>

            {{-- Instalación de Certificado Digital .p12 desde Master --}}
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-6 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-500">Firma Digital Tributaria DGII</p>
                        <h3 class="mt-1 text-base font-black text-slate-900">Certificado Digital (.p12 / .pfx) de la Subcuenta</h3>
                        <p class="mt-1 text-xs text-slate-600">Instala el certificado directamente en la subcuenta MSeller de esta empresa. GLP Control nunca guarda el archivo ni la contraseña.</p>
                    </div>
                    @if($company->hasActiveCertificate())
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">
                            ✓ Certificado Activo · Vence {{ $company->ecf_certificate_expires_at?->format('d/m/Y') }} ({{ $company->certificateDaysRemaining() }} días)
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
                            ⚠ Pendiente de instalar .p12
                        </span>
                    @endif
                </div>

                @if($company->hasActiveCertificate())
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-xs text-emerald-950 font-mono">
                        Titular: <b>{{ $company->ecf_certificate_subject }}</b><br>
                        Huella SHA-256: <b>{{ $company->ecf_certificate_fingerprint }}</b>
                    </div>
                @endif

                <form method="post" action="{{ route('master.companies.mseller.certificate.upload', $company) }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-2 pt-2">
                    @csrf
                    <label class="block text-xs font-bold text-slate-700">
                        Archivo .p12 o .pfx
                        <input type="file" name="certificate_file" accept=".p12,.pfx" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs">
                    </label>
                    <label class="block text-xs font-bold text-slate-700">
                        Contraseña privada del certificado
                        <input type="password" name="certificate_password" required autocomplete="new-password" placeholder="Contraseña del .p12" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-mono">
                    </label>
                    <div class="sm:col-span-2">
                        <button class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">
                            Instalar Certificado en Subcuenta MSeller
                        </button>
                    </div>
                </form>
            </div>

            {{-- Guía de Acompañamiento Técnico DGII CerteCF para el Partner --}}
            <div class="rounded-2xl border border-blue-200 bg-blue-50/60 p-6 space-y-3">
                <p class="text-xs font-bold uppercase tracking-widest text-blue-700">Guía de Asistencia al Cliente · Pasos DGII CerteCF</p>
                <h3 class="text-base font-black text-slate-900">Datos para la Postulación en la Oficina Virtual (OFV) del Cliente</h3>
                <p class="text-xs text-slate-600">Cuando guíes al cliente por llamada o control remoto en su Oficina Virtual de la DGII, utiliza estos datos exactos:</p>

                <div class="grid gap-2 sm:grid-cols-3 text-xs pt-1">
                    <div class="rounded-xl border border-blue-200 bg-white p-3">
                        <span class="block text-slate-500 font-semibold">Tipo de software:</span>
                        <b class="text-slate-900">Desarrollo EXTERNO</b>
                    </div>
                    <div class="rounded-xl border border-blue-200 bg-white p-3">
                        <span class="block text-slate-500 font-semibold">Nombre del software:</span>
                        <b class="text-slate-900">MSeller (v1.0)</b>
                    </div>
                    <div class="rounded-xl border border-blue-200 bg-white p-3">
                        <span class="block text-slate-500 font-semibold">Proveedor y RNC:</span>
                        <b class="text-slate-900">IT SOLUCLICK SRL · 130862346</b>
                    </div>
                    <div class="rounded-xl border border-blue-200 bg-white p-3 sm:col-span-3">
                        <span class="block text-slate-500 font-semibold">URL de Certificación (CerteCF):</span>
                        <code class="font-mono text-blue-900 font-bold">https://ecf.api.mseller.app/CerteCF</code>
                    </div>
                    <div class="rounded-xl border border-blue-200 bg-white p-3 sm:col-span-3">
                        <span class="block text-slate-500 font-semibold">URL de Producción (eCF):</span>
                        <code class="font-mono text-emerald-900 font-bold">https://ecf.api.mseller.app/eCF</code>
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
@endsection
