<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $isPreview ? 'Vista previa QR · GLP Control' : 'Validación de factura · GLP Control' }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
<main class="mx-auto min-h-screen max-w-2xl px-4 py-10 sm:px-6">
    <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl">
        <div class="{{ $isPreview ? 'bg-slate-800' : ($isValid ? 'bg-emerald-700' : 'bg-red-700') }} p-7 text-white">
            <p class="text-xs font-bold uppercase tracking-[.2em] opacity-80">GLP Control · Verificación digital</p>
            <h1 class="mt-3 text-3xl font-black">{{ $isPreview ? 'Vista previa de plantilla' : ($isValid ? 'Factura validada' : 'Factura no válida') }}</h1>
            <p class="mt-2 text-sm opacity-90">{{ $isPreview ? 'Este QR es solo de demostración y no representa una factura emitida.' : ($isValid ? 'El documento coincide con el registro firmado del negocio.' : 'No fue posible confirmar la integridad o el estado de este documento.') }}</p>
        </div>
        <div class="p-7">
            @if($isPreview)
                <div class="rounded-2xl bg-amber-50 p-5 text-sm text-amber-900"><b>QR de demostración.</b> Al emitir una factura real, el QR apuntará a su comprobante único, con NCF, fecha, monto y estado.</div>
            @elseif($invoice)
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><p class="text-xs font-bold uppercase text-slate-400">Emisor</p><p class="mt-1 font-black text-slate-900">{{ $invoice->company->trade_name ?: $invoice->company->legal_name }}</p><p class="text-sm text-slate-500">RNC: {{ $invoice->company->tax_id ?: 'No registrado' }}</p></div>
                    <div class="sm:text-right"><p class="text-xs font-bold uppercase text-slate-400">Comprobante</p><p class="mt-1 font-black text-slate-900">{{ $invoice->ncf }}</p><p class="text-sm text-slate-500">Tipo {{ $invoice->document_type }} · {{ $invoice->issued_at->format('d/m/Y H:i') }}</p></div>
                </div>
                <dl class="mt-6 divide-y divide-slate-100 rounded-2xl border border-slate-200"><div class="flex justify-between gap-4 p-4 text-sm"><dt class="text-slate-500">Cliente</dt><dd class="text-right font-semibold text-slate-900">{{ $invoice->customer_name }}</dd></div><div class="flex justify-between gap-4 p-4 text-sm"><dt class="text-slate-500">Subtotal</dt><dd class="font-semibold text-slate-900">RD$ {{ number_format((float) $invoice->subtotal, 2) }}</dd></div><div class="flex justify-between gap-4 p-4 text-sm"><dt class="text-slate-500">Impuestos</dt><dd class="font-semibold text-slate-900">RD$ {{ number_format((float) $invoice->tax, 2) }}</dd></div><div class="flex justify-between gap-4 p-4"><dt class="font-bold text-slate-700">Total</dt><dd class="text-xl font-black text-slate-900">RD$ {{ number_format((float) $invoice->total, 2) }}</dd></div></dl>
                <p class="mt-5 text-xs text-slate-500">La validación confirma la emisión y la integridad del registro en GLP Control. Para validez tributaria como e-CF, el comprobante debe ser emitido por un contribuyente autorizado y consultarse en DGII.</p>
            @endif
        </div>
    </div>
</main>
</body>
</html>
