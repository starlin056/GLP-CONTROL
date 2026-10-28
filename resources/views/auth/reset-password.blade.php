<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nueva contraseña · GLP Control</title>
    @include('components.pwa-head')
    <style nonce="{{ $cspNonce ?? '' }}">
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f7fb; color: #172033; font-family: Segoe UI, Arial, sans-serif; }
        .box { width: min(540px, calc(100% - 40px)); padding: 34px; border-radius: 15px; background: #fff; box-shadow: 0 15px 40px #17203318; }
        h1 { margin-top: 0; }
        p { color: #64748b; line-height: 1.5; }
        input { box-sizing: border-box; width: 100%; padding: 12px; border: 1px solid #dbe3ef; border-radius: 8px; font-size: 15px; }
        .submit { width: 100%; padding: 13px; border: 0; border-radius: 8px; background: #2563eb; color: #fff; font-weight: 700; cursor: pointer; }
        .error { margin: 12px 0; color: #b42332; font-size: 13px; }
    </style>
    @include('components.password-styles')
    @vite('resources/js/app.js')
</head>
<body>
    <main class="box">
        <h1>Nueva contraseña</h1>
        <p>Construya una contraseña segura. El indicador comprobará cada requisito mientras escribe.</p>

        <form method="post" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label class="password-label" for="reset-email">
                <span>Correo electrónico</span>
                <input id="reset-email" type="email" name="email" value="{{ old('email', $email) }}" data-no-example required>
            </label>
            <x-password-input name="password" label="Nueva contraseña" autocomplete="new-password" :minlength="12" :maxlength="128" />
            <x-password-input name="password_confirmation" label="Confirmar contraseña" autocomplete="new-password" :minlength="12" :maxlength="128" />
            @include('components.password-requirements')

            @if ($errors->any())
                <div class="error">{{ $errors->first() }}</div>
            @endif

            <button class="submit">Guardar contraseña</button>
        </form>
    </main>
    @include('components.pwa-install')
</body>
</html>
