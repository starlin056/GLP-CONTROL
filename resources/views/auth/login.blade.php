<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $accessType === 'master' ? 'Acceso Master' : 'Acceso de usuarios' }} · GLP Control</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.svg') }}">
    @include('components.pwa-head')
    <style nonce="{{ $cspNonce ?? '' }}">
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: radial-gradient(circle at 15% 15%, #173a70 0, #071226 36%, #030817 100%); color: #172033; font-family: Segoe UI, Arial, sans-serif; }
        .shell { display: grid; width: min(940px, 100%); overflow: hidden; border: 1px solid #ffffff1f; border-radius: 26px; background: #fff; box-shadow: 0 30px 80px #0008; grid-template-columns: minmax(280px, .9fr) minmax(360px, 1.1fr); }
        .intro { position: relative; overflow: hidden; padding: 46px; background: linear-gradient(145deg, #0f2450, #071329 65%, #064e3b); color: #fff; }
        .intro::after { content: ''; position: absolute; right: -90px; bottom: -90px; width: 260px; height: 260px; border: 45px solid #ffffff0a; border-radius: 50%; }
        .brand { margin: 0; font-size: 25px; font-weight: 900; letter-spacing: -.04em; }
        .brand span { color: #34d399; }
        .eyebrow { margin-top: 70px; color: #60a5fa; font-size: 11px; font-weight: 900; letter-spacing: .2em; text-transform: uppercase; }
        .intro h1 { max-width: 360px; margin: 12px 0; font-size: 34px; line-height: 1.08; letter-spacing: -.04em; }
        .intro p { color: #b9c7dd; font-size: 14px; line-height: 1.7; }
        .intro ul { margin: 25px 0 0; padding: 0; list-style: none; color: #d8e3f3; font-size: 13px; }
        .intro li { margin: 11px 0; }
        .intro li::before { content: '✓'; margin-right: 9px; color: #34d399; font-weight: 900; }
        .form-panel { padding: 42px 48px; }
        .back { display: inline-block; margin-bottom: 25px; color: #64748b; text-decoration: none; font-size: 12px; font-weight: 700; }
        .back:hover { color: #2563eb; }
        .access-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 7px; padding: 6px; border-radius: 13px; background: #f1f5f9; }
        .access-tab { padding: 11px 8px; border-radius: 9px; color: #64748b; text-align: center; text-decoration: none; font-size: 12px; font-weight: 800; }
        .access-tab.active { background: #fff; color: #1d4ed8; box-shadow: 0 3px 10px #0f172a12; }
        .access-tab.master.active { background: #0f172a; color: #fbbf24; }
        .heading { margin: 27px 0 4px; color: #0f172a; font-size: 28px; letter-spacing: -.03em; }
        .subtitle { margin: 0 0 20px; color: #64748b; font-size: 13px; line-height: 1.55; }
        .master-note { margin: 18px 0; padding: 12px; border: 1px solid #fde68a; border-radius: 10px; background: #fffbeb; color: #92400e; font-size: 12px; line-height: 1.5; }
        input { width: 100%; padding: 12px; border: 1px solid #dbe3ef; border-radius: 8px; font-size: 15px; }
        .submit { width: 100%; padding: 13px; border: 0; border-radius: 9px; background: #2563eb; color: #fff; font-weight: 800; cursor: pointer; }
        .submit.master { background: #0f172a; color: #fbbf24; }
        .error { margin: 12px 0; padding: 10px; border-radius: 8px; background: #fef2f2; color: #b42332; font-size: 13px; }
        .status { padding: 10px; border-radius: 8px; background: #ecfdf5; color: #047857; font-size: 13px; }
        .remember { display: flex; flex-direction: row; align-items: center; gap: 8px; margin: 16px 0; color: #334155; font-size: 13px; }
        .remember input { width: auto; }
        .link { display: block; margin-top: 16px; color: #2563eb; text-align: center; text-decoration: none; font-size: 13px; font-weight: 700; }
        .license-alert { margin: 18px 0; padding: 16px; border: 1px solid #fecdd3; border-radius: 12px; background: linear-gradient(135deg, #fff1f2, #fff); box-shadow: 0 4px 12px #e11d4814; animation: fadeIn .3s ease-out; }
        .license-alert-header { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; color: #be123c; font-size: 12px; font-weight: 800; letter-spacing: .02em; text-transform: uppercase; }
        .license-alert-badge { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #e11d48; box-shadow: 0 0 0 3px #fda4af88; }
        .license-alert-title { font-size: 15px; font-weight: 800; color: #881337; margin: 0 0 6px; }
        .license-alert-text { font-size: 13px; line-height: 1.5; color: #4c0519; margin: 0 0 12px; }
        .license-alert-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .license-btn-renew { display: inline-block; padding: 8px 14px; border-radius: 8px; background: #e11d48; color: #fff; text-decoration: none; font-size: 12px; font-weight: 800; }
        .license-btn-contact { display: inline-block; padding: 8px 14px; border-radius: 8px; border: 1px solid #fda4af; background: #fff; color: #9f1239; text-decoration: none; font-size: 12px; font-weight: 700; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        @media (max-width: 760px) { .shell { max-width: 480px; grid-template-columns: 1fr; } .intro { display: none; } .form-panel { padding: 32px 26px; } }
    </style>
    @include('components.password-styles')
    @vite('resources/js/app.js')
</head>
<body>
    <main class="shell">
        <section class="intro">
            <p class="brand">GLP <span>CONTROL</span> <span style="font-size:12px;font-weight:700;color:#34d399;vertical-align:middle;margin-left:8px;background:rgba(52,211,153,0.12);padding:2px 7px;border-radius:6px;border:1px solid rgba(52,211,153,0.25);">v{{ config('app.version') }}</span></p>
            <p class="eyebrow">Gestión para estaciones de GLP</p>
            <h1>Control operativo, seguridad y crecimiento.</h1>
            <p>Una sola plataforma para administrar ventas, inventario, caja, facturación, usuarios y licencias.</p>
            <ul>
                <li>Permisos precisos por rol</li>
                <li>Operaciones y auditoría en tiempo real</li>
                <li>Administración Master multiempresa</li>
            </ul>
        </section>

        <section class="form-panel">
            <a class="back" href="{{ route('home') }}">← Conocer GLP Control</a>

            <nav class="access-tabs" aria-label="Tipo de acceso">
                <a href="{{ route('login') }}" class="access-tab {{ $accessType === 'tenant' ? 'active' : '' }}">Usuario de empresa</a>
                <a href="{{ route('master.login') }}" class="access-tab master {{ $accessType === 'master' ? 'active' : '' }}">Usuario Master</a>
            </nav>

            <h1 class="heading">{{ $accessType === 'master' ? 'Acceso Master' : 'Bienvenido al sistema' }}</h1>
            <p class="subtitle">{{ $accessType === 'master' ? 'Administración global de empresas, licencias, roles y usuarios.' : 'Ingrese con la cuenta asignada por el administrador de su empresa.' }}</p>

            @if ($accessType === 'master')
                <div class="master-note"><b>Área protegida:</b> solamente acepta cuentas marcadas como Usuario Master.</div>
            @endif

            @if (session('status'))
                <div class="status">{{ session('status') }}</div>
            @endif

            @if (session('license_expired_notice'))
                @php($notice = session('license_expired_notice'))
                <div class="license-alert" role="alert" aria-live="assertive">
                    <div class="license-alert-header">
                        <span class="license-alert-badge"></span>
                        <span>Licencia vencida · Renovación requerida</span>
                    </div>
                    <h2 class="license-alert-title">{{ $notice['company_name'] ?? 'Empresa' }} · La cuenta está inactiva por licencia</h2>
                    <p class="license-alert-text">{{ $notice['message'] ?? 'La cuenta está inactiva por licencia. Para reactivar el acceso y transferir automáticamente, utilice la opción de renovación.' }}</p>
                    <div class="license-alert-actions">
                        <a href="{{ $notice['renewal_url'] ?? (route('home') . '#planes') }}" class="license-btn-renew">Renovar Licencia y Transferir →</a>
                        <a href="{{ route('home') }}#planes" class="license-btn-contact">Ver planes y renovar</a>
                    </div>
                </div>
            @endif

            <form method="post" action="{{ route('login.store') }}">
                @csrf
                <input type="hidden" name="access_type" value="{{ $accessType }}">
                <label class="password-label" for="email-login">
                    <span>Correo electrónico</span>
                    <input id="email-login" type="email" name="email" value="{{ old('email') }}" autocomplete="username" data-no-example required autofocus>
                </label>
                <x-password-input name="password" label="Contraseña" autocomplete="current-password" />

                @if ($errors->any())
                    <div class="error">{{ $errors->first() }}</div>
                @endif

                <label class="remember"><input type="checkbox" name="remember"> Recordarme</label>
                <button class="submit {{ $accessType === 'master' ? 'master' : '' }}">{{ $accessType === 'master' ? 'Iniciar como Master' : 'Iniciar sesión' }}</button>
            </form>
            <a class="link" href="{{ route('password.request') }}">¿Olvidó su contraseña?</a>
        </section>
    </main>
    @include('components.pwa-install')
</body>
</html>
