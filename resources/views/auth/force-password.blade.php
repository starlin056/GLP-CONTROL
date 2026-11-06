<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar contraseña · GLP Control</title>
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
        .heading { margin: 12px 0 4px; color: #0f172a; font-size: 28px; letter-spacing: -.03em; }
        .subtitle { margin: 0 0 16px; color: #64748b; font-size: 13px; line-height: 1.55; }
        .notice { margin-bottom: 20px; padding: 12px; border-radius: 8px; background: #fffbeb; color: #92400e; font-size: 13px; line-height: 1.5; border: 1px solid #fef3c7; }
        input { width: 100%; padding: 12px; border: 1px solid #dbe3ef; border-radius: 8px; font-size: 15px; }
        input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,0.15); }
        .submit { width: 100%; padding: 13px; border: 0; border-radius: 9px; background: #2563eb; color: #fff; font-weight: 800; cursor: pointer; font-size: 14px; margin-top: 10px; }
        .submit:hover { background: #1d4ed8; }
        .logout { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #f8fafc; color: #475569; font-weight: 700; cursor: pointer; font-size: 13px; margin-top: 12px; }
        .logout:hover { background: #f1f5f9; color: #1e293b; }
        .error { margin: 12px 0; padding: 10px; border-radius: 8px; background: #fef2f2; color: #b42332; font-size: 13px; border: 1px solid #fecaca; }
        @media (max-width: 760px) { .shell { max-width: 480px; grid-template-columns: 1fr; } .intro { display: none; } .form-panel { padding: 32px 26px; } }
    </style>
    @include('components.password-styles')
    @vite('resources/js/app.js')
</head>
<body>
    <main class="shell">
        <section class="intro">
            <p class="brand">GLP <span>CONTROL</span> <span style="font-size:12px;font-weight:700;color:#34d399;vertical-align:middle;margin-left:8px;background:rgba(52,211,153,0.12);padding:2px 7px;border-radius:6px;border:1px solid rgba(52,211,153,0.25);">v{{ config('app.version') }}</span></p>
            <p class="eyebrow">Seguridad Obligatoria</p>
            <h1>Actualización de contraseña temporal.</h1>
            <p>Por seguridad de su cuenta y de la estación, debe definir una nueva contraseña personalizada antes de continuar.</p>
            <ul>
                <li>Protección contra accesos no autorizados</li>
                <li>Validación en tiempo real</li>
                <li>Cifrado reforzado</li>
            </ul>
        </section>

        <section class="form-panel">
            <h1 class="heading">Cambie su contraseña</h1>
            <p class="subtitle">Se requiere cambiar la contraseña antes de poder acceder a las funciones del sistema.</p>

            <div class="notice">Esta contraseña fue generada temporalmente por un administrador. Debe reemplazarla por una contraseña personal y segura.</div>

            <form method="post" action="{{ route('password.force.update') }}">
                @csrf
                @method('PUT')
                <x-password-input name="current_password" label="Contraseña temporal" autocomplete="current-password" :autofocus="true" />
                <x-password-input name="password" label="Nueva contraseña" autocomplete="new-password" :minlength="12" :maxlength="128" />
                <x-password-input name="password_confirmation" label="Confirmar nueva contraseña" autocomplete="new-password" :minlength="12" :maxlength="128" />
                @include('components.password-requirements')

                @if ($errors->any())
                    <div class="error">{{ $errors->first() }}</div>
                @endif

                <button type="submit" class="submit">Guardar y continuar</button>
            </form>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="logout">Cerrar sesión</button>
            </form>
        </section>
    </main>
    @include('components.pwa-install')
</body>
</html>
