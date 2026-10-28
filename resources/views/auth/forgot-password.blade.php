<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Restablecer contraseña · GLP Control</title>
    @include('components.pwa-head')
    <style nonce="{{ $cspNonce ?? '' }}">
        body{margin:0;background:#f4f7fb;font-family:Segoe UI,Arial;color:#172033;display:grid;place-items:center;min-height:100vh}.box{background:#fff;width:min(420px,calc(100% - 40px));padding:34px;border-radius:15px;box-shadow:0 15px 40px #17203318}label{display:grid;gap:6px;margin:18px 0;font-size:13px}input{padding:12px;border:1px solid #dbe3ef;border-radius:8px;font-size:15px}button{width:100%;border:0;background:#2563eb;color:#fff;padding:13px;border-radius:8px;font-weight:700}.error{color:#b42332;font-size:13px}.status{color:#047857;background:#ecfdf5;padding:12px;border-radius:8px;font-size:13px}a{display:block;margin-top:16px;text-align:center;color:#2563eb;text-decoration:none}
    </style>
</head>
<body>
<main class="box">
    <h1>Restablecer contraseña</h1>
    <p>Escriba el correo de su cuenta. Si está registrado, enviaremos un enlace seguro.</p>
    @if(session('status'))<div class="status">{{ session('status') }}</div>@endif
    <form method="post" action="{{ route('password.email') }}">
        @csrf
        <label>Correo electrónico<input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
        @error('email')<div class="error">{{ $message }}</div>@enderror
        <button>Enviar enlace</button>
    </form>
    <a href="{{ route('login') }}">Volver al inicio de sesión</a>
</main>
@include('components.pwa-install')
</body>
</html>
