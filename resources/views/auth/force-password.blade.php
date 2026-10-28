<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar contraseña · GLP Control</title>
    @include('components.pwa-head')
    <style nonce="{{ $cspNonce ?? '' }}">
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f7fb; color: #172033; font-family: Segoe UI, Arial, sans-serif; }
        .box { width: min(540px, calc(100% - 40px)); padding: 34px; border-radius: 15px; background: #fff; box-shadow: 0 15px 40px #17203318; }
        h1 { margin-top: 0; }
        input { padding: 12px; border: 1px solid #dbe3ef; border-radius: 8px; font-size: 15px; }
        .submit, .logout { width: 100%; padding: 13px; border: 0; border-radius: 8px; color: #fff; font-weight: 700; cursor: pointer; }
        .submit { background: #2563eb; }
        .logout { background: #475569; }
        .error { margin: 12px 0; color: #b42332; font-size: 13px; }
        .notice { padding: 12px; border-radius: 8px; background: #fffbeb; color: #92400e; font-size: 13px; line-height: 1.5; }
    </style>
    @include('components.password-styles')
    @vite('resources/js/app.js')
</head>
<body>
    <main class="box">
        <h1>Cambie su contraseña</h1>
        <div class="notice">Esta contraseña fue generada temporalmente. Debe reemplazarla por una contraseña segura antes de acceder al sistema.</div>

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

            <button class="submit">Guardar y continuar</button>
        </form>
        <form class="mt-3" method="post" action="{{ route('logout') }}">
            @csrf
            <button class="logout">Cerrar sesión</button>
        </form>
    </main>
    @include('components.pwa-install')
</body>
</html>
