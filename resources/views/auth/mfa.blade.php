<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verificación en dos pasos · GLP Control</title>
    @include('components.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style nonce="{{ $cspNonce ?? '' }}">
        .mfa-otp {
            --mfa-gap: .65rem;
            display: flex;
            justify-content: center;
            gap: var(--mfa-gap);
            transition: gap .55s cubic-bezier(.22, 1, .36, 1);
        }
        .mfa-otp.is-verifying,
        .mfa-otp.is-success { --mfa-gap: .2rem; }
        .mfa-otp__cell {
            width: 2.85rem;
            height: 3.35rem;
            border: 2px solid #cbd5e1;
            border-radius: .9rem;
            background: #fff;
            text-align: center;
            font-size: 1.35rem;
            font-weight: 800;
            letter-spacing: 0;
            color: #0f172a;
            box-shadow: 0 1px 2px rgb(15 23 42 / .04);
            transition:
                border-color .25s ease,
                background-color .25s ease,
                color .25s ease,
                box-shadow .35s ease,
                transform .35s cubic-bezier(.22, 1, .36, 1);
        }
        .mfa-otp__cell:focus {
            border-color: #2563eb;
            outline: none;
            box-shadow: 0 0 0 3px rgb(37 99 235 / .16);
        }
        .mfa-otp__cell.is-filled { animation: mfa-digit-pop .22s ease; }
        .mfa-otp.is-verifying .mfa-otp__cell,
        .mfa-otp.is-success .mfa-otp__cell {
            border-color: #059669;
            background: #ecfdf5;
            color: #047857;
            box-shadow: 0 0 0 3px rgb(16 185 129 / .14);
        }
        .mfa-otp.is-success .mfa-otp__cell { transform: scale(1.04); }
        .mfa-otp.is-error { animation: mfa-shake .45s ease; }
        .mfa-otp.is-error .mfa-otp__cell {
            border-color: #dc2626;
            background: #fef2f2;
            color: #b91c1c;
            box-shadow: 0 0 0 3px rgb(220 38 38 / .12);
        }
        .mfa-otp__status {
            min-height: 1.25rem;
            margin-top: .75rem;
            text-align: center;
            font-size: .875rem;
            font-weight: 600;
            color: #64748b;
            transition: color .2s ease, opacity .2s ease;
        }
        .mfa-otp__status.is-success { color: #047857; }
        .mfa-otp__status.is-error { color: #dc2626; }
        .mfa-otp__check {
            display: none;
            margin: .85rem auto 0;
            width: 2rem;
            height: 2rem;
            border-radius: 999px;
            align-items: center;
            justify-content: center;
            background: #059669;
            color: #fff;
            box-shadow: 0 8px 18px rgb(5 150 105 / .28);
            transform: scale(.7);
            opacity: 0;
        }
        .mfa-otp.is-success ~ .mfa-otp__check {
            display: flex;
            animation: mfa-check-in .4s cubic-bezier(.22, 1, .36, 1) forwards;
        }
        @keyframes mfa-digit-pop {
            0% { transform: scale(.92); }
            70% { transform: scale(1.06); }
            100% { transform: scale(1); }
        }
        @keyframes mfa-shake {
            0%, 100% { transform: translateX(0); }
            20% { transform: translateX(-7px); }
            40% { transform: translateX(7px); }
            60% { transform: translateX(-5px); }
            80% { transform: translateX(5px); }
        }
        @keyframes mfa-check-in {
            to { opacity: 1; transform: scale(1); }
        }
        @media (prefers-reduced-motion: reduce) {
            .mfa-otp,
            .mfa-otp__cell,
            .mfa-otp__status,
            .mfa-otp__check { transition: none !important; animation: none !important; }
            .mfa-otp.is-verifying,
            .mfa-otp.is-success { --mfa-gap: .65rem; }
            .mfa-otp.is-success .mfa-otp__cell { transform: none; }
            .mfa-otp.is-success ~ .mfa-otp__check { opacity: 1; transform: none; }
        }
    </style>
</head>
<body class="grid min-h-screen place-items-center bg-slate-950 p-6 text-slate-900">
<main class="w-full max-w-lg rounded-3xl bg-white p-8 shadow-2xl">
    <p class="text-xs font-black uppercase tracking-widest text-blue-600 flex items-center justify-between">
        <span>Seguridad de la cuenta</span>
        <span class="text-[11px] font-bold text-slate-400 normal-case">v{{ config('app.version') }}</span>
    </p>
    @if (session('warning'))<div class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">{{ session('warning') }}</div>@endif

    @if ($mode === 'setup')
        <h1 class="mt-2 text-3xl font-black">Configure su autenticador</h1>
        <p class="mt-3 text-sm leading-6 text-slate-600">Escanee el QR con una aplicación TOTP y escriba el código de seis dígitos. Esta protección es obligatoria para su nivel de acceso.</p>
        <img class="mx-auto my-6 h-64 w-64" src="{{ $qrDataUri }}" alt="Código QR para configurar autenticación en dos pasos">
        <p class="text-xs font-bold uppercase text-slate-500">Clave manual</p>
        <code class="mt-2 block break-all rounded-xl bg-slate-100 p-3 text-center font-bold">{{ $secret }}</code>
        <form class="mt-6" method="post" action="{{ route('auth.mfa.confirm') }}" data-mfa-otp data-mfa-mode="setup">
            @csrf
            <input type="hidden" name="code" value="{{ old('code') }}" data-mfa-code>
            <p class="text-sm font-bold">Código de verificación</p>
            <div class="mfa-otp mt-3" data-mfa-otp-group role="group" aria-label="Código de verificación de seis dígitos">
                @for ($i = 0; $i < 6; $i++)
                    <input
                        class="mfa-otp__cell"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        maxlength="1"
                        autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
                        aria-label="Dígito {{ $i + 1 }} de 6"
                        data-mfa-digit
                        @if ($i === 0) autofocus @endif
                    >
                @endfor
            </div>
            <div class="mfa-otp__check" data-mfa-check aria-hidden="true">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5 8.5 14 15 6"/></svg>
            </div>
            <p class="mfa-otp__status @error('code') is-error @enderror" data-mfa-status role="status" aria-live="polite">@error('code'){{ $message }}@enderror</p>
            <button type="submit" class="mt-4 w-full rounded-xl bg-blue-600 px-5 py-3 font-black text-white" data-mfa-submit>Confirmar y activar MFA</button>
        </form>
    @elseif ($mode === 'recovery')
        <h1 class="mt-2 text-3xl font-black">Guarde sus códigos de recuperación</h1>
        <p class="mt-3 text-sm leading-6 text-slate-600">Cada código funciona una sola vez. Guárdelos en un gestor de contraseñas; no se volverán a mostrar.</p>
        <div class="mt-6 grid grid-cols-2 gap-3 rounded-2xl bg-slate-100 p-5 font-mono font-bold">
            @foreach ($recoveryCodes as $code)<span>{{ $code }}</span>@endforeach
        </div>
        <a class="mt-6 block rounded-xl bg-emerald-600 px-5 py-3 text-center font-black text-white" href="{{ auth()->user()->is_master ? route('master.dashboard') : route('dashboard') }}">Ya guardé los códigos</a>
    @else
        <h1 class="mt-2 text-3xl font-black">Confirme su identidad</h1>
        <p class="mt-3 text-sm leading-6 text-slate-600">Introduzca el código actual de su aplicación autenticadora.</p>
        <form class="mt-6" method="post" action="{{ route('auth.mfa.verify') }}" data-mfa-otp data-mfa-mode="challenge">
            @csrf
            <input type="hidden" name="code" value="{{ old('code') }}" data-mfa-code>
            <p class="text-sm font-bold">Código TOTP</p>
            <div class="mfa-otp mt-3" data-mfa-otp-group role="group" aria-label="Código TOTP de seis dígitos">
                @for ($i = 0; $i < 6; $i++)
                    <input
                        class="mfa-otp__cell"
                        type="text"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        maxlength="1"
                        autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
                        aria-label="Dígito {{ $i + 1 }} de 6"
                        data-mfa-digit
                        @if ($i === 0) autofocus @endif
                    >
                @endfor
            </div>
            <div class="mfa-otp__check" data-mfa-check aria-hidden="true">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5 8.5 14 15 6"/></svg>
            </div>
            <p class="mfa-otp__status @if ($errors->has('code')) is-error @endif" data-mfa-status role="status" aria-live="polite">@if ($errors->has('code')){{ $errors->first('code') }}@endif</p>
            <div class="mt-4 flex items-center justify-between rounded-xl bg-slate-50 p-3.5 border border-slate-200">
                <label class="flex items-center gap-2.5 cursor-pointer text-xs font-bold text-slate-700 select-none">
                    <input type="checkbox" name="remember_device" value="1" checked class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                    <span>Recordar este dispositivo (30 días)</span>
                </label>
                <span class="text-[10px] font-black uppercase text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full">Recomendado</span>
            </div>
            <div class="my-5 border-t border-slate-200"></div>
            <label class="text-sm font-bold">O código de recuperación<input class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 font-mono uppercase" name="recovery_code" autocomplete="off" maxlength="32" data-mfa-recovery></label>
            @if ($errors->any() && ! $errors->has('code'))<p class="mt-2 text-sm font-semibold text-red-600">{{ $errors->first() }}</p>@endif
            <button type="submit" class="mt-5 w-full rounded-xl bg-blue-600 px-5 py-3 font-black text-white" data-mfa-submit>Verificar</button>
        </form>
    @endif

    <form class="mt-4" method="post" action="{{ route('logout') }}">@csrf<button class="w-full text-sm font-bold text-slate-500">Cerrar sesión</button></form>
</main>
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const form = document.querySelector('[data-mfa-otp]');
    if (!form) return;

    const mode = form.dataset.mfaMode;
    const group = form.querySelector('[data-mfa-otp-group]');
    const digits = [...form.querySelectorAll('[data-mfa-digit]')];
    const hidden = form.querySelector('[data-mfa-code]');
    const status = form.querySelector('[data-mfa-status]');
    const recovery = form.querySelector('[data-mfa-recovery]');
    const submit = form.querySelector('[data-mfa-submit]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let busy = false;

    const codeValue = () => digits.map((input) => input.value.replace(/\D/g, '')).join('');
    const syncHidden = () => { if (hidden) hidden.value = codeValue(); };
    const setStatus = (message, state = '') => {
        if (!status) return;
        status.textContent = message || '';
        status.classList.toggle('is-success', state === 'success');
        status.classList.toggle('is-error', state === 'error');
    };
    const setBusy = (value) => {
        busy = value;
        digits.forEach((input) => { input.disabled = value; });
        if (submit) submit.disabled = value;
        if (recovery) recovery.disabled = value;
    };
    const clearDigits = () => {
        digits.forEach((input) => {
            input.value = '';
            input.classList.remove('is-filled');
        });
        syncHidden();
        digits[0]?.focus();
    };
    const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, reduceMotion ? 0 : ms));

    const seedFromHidden = () => {
        const seed = (hidden?.value || '').replace(/\D/g, '').slice(0, 6);
        if (!seed) return;
        seed.split('').forEach((char, index) => {
            if (!digits[index]) return;
            digits[index].value = char;
            digits[index].classList.add('is-filled');
        });
    };

    const focusAt = (index) => digits[Math.max(0, Math.min(digits.length - 1, index))]?.focus();

    const fillFromString = (value, startIndex = 0) => {
        const chars = value.replace(/\D/g, '').slice(0, digits.length - startIndex).split('');
        chars.forEach((char, offset) => {
            const input = digits[startIndex + offset];
            if (!input) return;
            input.value = char;
            input.classList.add('is-filled');
        });
        syncHidden();
        const next = startIndex + chars.length;
        focusAt(next >= digits.length ? digits.length - 1 : next);
        if (codeValue().length === 6) void completeCode();
    };

    const playUniteSuccess = async () => {
        group?.classList.remove('is-error');
        group?.classList.add('is-verifying');
        setStatus('Verificando…', 'success');
        await wait(280);
        group?.classList.add('is-success');
        setStatus('Código correcto', 'success');
        await wait(520);
    };

    const playError = async (message) => {
        group?.classList.remove('is-verifying', 'is-success');
        group?.classList.add('is-error');
        setStatus(message || 'El código de verificación no es válido.', 'error');
        await wait(450);
        group?.classList.remove('is-error');
        clearDigits();
        setBusy(false);
    };

    const csrfToken = () => form.querySelector('input[name="_token"]')?.value || '';

    const verifyChallenge = async () => {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                code: codeValue(),
                remember_device: form.querySelector('input[name="remember_device"]')?.checked ?? false,
            }),
        });

        let payload = null;
        try { payload = await response.json(); } catch { payload = null; }

        if (response.ok && payload?.redirect) {
            await playUniteSuccess();
            window.location.assign(payload.redirect);
            return;
        }

        const message = payload?.errors?.code?.[0]
            || payload?.message
            || 'El código de verificación no es válido.';
        await playError(message);
    };

    const completeCode = async () => {
        if (busy || codeValue().length !== 6) return;
        setBusy(true);
        group?.classList.remove('is-error', 'is-success');
        group?.classList.add('is-verifying');
        setStatus('Uniendo código…', 'success');

        if (mode === 'challenge') {
            await wait(220);
            await verifyChallenge();
            return;
        }

        syncHidden();
        await playUniteSuccess();
        form.requestSubmit();
    };

    digits.forEach((input, index) => {
        input.addEventListener('input', () => {
            if (busy) return;
            const cleaned = input.value.replace(/\D/g, '');
            if (cleaned.length > 1) {
                fillFromString(cleaned, index);
                return;
            }
            input.value = cleaned.slice(-1);
            input.classList.toggle('is-filled', input.value !== '');
            syncHidden();
            if (input.value && index < digits.length - 1) focusAt(index + 1);
            if (codeValue().length === 6) void completeCode();
        });

        input.addEventListener('keydown', (event) => {
            if (busy) return;
            if (event.key === 'Backspace' && !input.value && index > 0) {
                event.preventDefault();
                digits[index - 1].value = '';
                digits[index - 1].classList.remove('is-filled');
                syncHidden();
                focusAt(index - 1);
                return;
            }
            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                focusAt(index - 1);
            }
            if (event.key === 'ArrowRight') {
                event.preventDefault();
                focusAt(index + 1);
            }
        });

        input.addEventListener('paste', (event) => {
            if (busy) return;
            event.preventDefault();
            fillFromString(event.clipboardData?.getData('text') || '', index);
        });

        input.addEventListener('focus', () => input.select());
    });

    form.addEventListener('submit', (event) => {
        syncHidden();
        const recoveryValue = (recovery?.value || '').trim();
        const code = codeValue();

        if (mode === 'challenge' && !recoveryValue) {
            event.preventDefault();
            if (code.length !== 6) {
                setStatus('Introduzca el código de seis dígitos.', 'error');
                focusAt(0);
                return;
            }
            if (!busy) void completeCode();
            return;
        }

        if (mode === 'setup' && code.length !== 6) {
            event.preventDefault();
            setStatus('Introduzca el código de seis dígitos.', 'error');
            focusAt(0);
        }
    });

    seedFromHidden();
})();
</script>
@include('components.pwa-install')
</body>
</html>
