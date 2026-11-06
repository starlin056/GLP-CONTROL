<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nueva contraseña · GLP Control</title>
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
        .heading { margin: 12px 0 4px; color: #0f172a; font-size: 28px; letter-spacing: -.03em; }
        .subtitle { margin: 0 0 20px; color: #64748b; font-size: 13px; line-height: 1.55; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 700; color: #334155; }
        input { width: 100%; padding: 12px; border: 1px solid #dbe3ef; border-radius: 8px; font-size: 15px; }
        input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,0.15); }
        .submit { width: 100%; padding: 13px; border: 0; border-radius: 9px; background: #2563eb; color: #fff; font-weight: 800; cursor: pointer; font-size: 14px; margin-top: 10px; }
        .submit:hover { background: #1d4ed8; }
        .error { margin: 12px 0; padding: 10px; border-radius: 8px; background: #fef2f2; color: #b42332; font-size: 13px; border: 1px solid #fecaca; }
        .status { margin: 12px 0; padding: 12px; border-radius: 8px; background: #ecfdf5; color: #065f46; font-size: 13px; border: 1px solid #a7f3d0; line-height: 1.5; }
        @media (max-width: 760px) { .shell { max-width: 480px; grid-template-columns: 1fr; } .intro { display: none; } .form-panel { padding: 32px 26px; } }
    </style>
    @include('components.password-styles')
    @vite('resources/js/app.js')
</head>
<body>
    <main class="shell">
        <section class="intro">
            <p class="brand">GLP <span>CONTROL</span> <span style="font-size:12px;font-weight:700;color:#34d399;vertical-align:middle;margin-left:8px;background:rgba(52,211,153,0.12);padding:2px 7px;border-radius:6px;border:1px solid rgba(52,211,153,0.25);">v{{ config('app.version') }}</span></p>
            <p class="eyebrow">Seguridad de Acceso</p>
            <h1>Cree una nueva clave segura.</h1>
            <p>Asegúrese de establecer una clave robusta que cumpla con las normas de seguridad del sistema.</p>
            <ul>
                <li>Mínimo 12 caracteres</li>
                <li>Mayúsculas, minúsculas y números</li>
                <li>Símbolo especial requerido</li>
            </ul>
        </section>

        <section class="form-panel">
            <a class="back" href="{{ route('login') }}">← Cancelar y volver al inicio</a>

            <h1 class="heading">Nueva contraseña</h1>
            <p class="subtitle">Escriba su nueva contraseña. Los indicadores comprobarán el cumplimiento de cada requisito de seguridad en tiempo real.</p>

            <form method="post" action="{{ route('password.update') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="form-group">
                    <label for="reset-email">Correo electrónico</label>
                    <input id="reset-email" type="email" name="email" value="{{ old('email', $email) }}" data-no-example required>
                </div>
                
                <x-password-input name="password" label="Nueva contraseña" autocomplete="new-password" :minlength="12" :maxlength="128" />
                <x-password-input name="password_confirmation" label="Confirmar nueva contraseña" autocomplete="new-password" :minlength="12" :maxlength="128" />
                
                @include('components.password-requirements')

                @if ($errors->any())
                    <div class="error">{{ $errors->first() }}</div>
                @endif

                <button type="submit" class="submit">Guardar nueva contraseña</button>
            </form>
        </section>
    </main>
    @include('components.pwa-install')
</body>
</html>
