<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cotización {{ $quote->number }}</title>
    @php
        $company = $quote->company;
        $is80mm = $templateSettings['paper_size'] === 'LASER_80MM';
        $customerName = $quote->customer->legal_name ?? 'Consumidor final';
        $taxRate = (float) ($quote->items->first()->tax_rate ?? 0);
    @endphp
    <style>
        @page { margin: {{ $is80mm ? '4mm' : '12mm' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; font-family: DejaVu Sans, sans-serif; font-size: {{ $is80mm ? '8pt' : '10pt' }}; }
        h1, p { margin: 0; }
        .sheet-header { background: {{ $templateSettings['primary_color'] }}; color: #ffffff; padding: {{ $is80mm ? '10px 6px' : '18px' }}; }
        .sheet-header h1 { font-size: {{ $is80mm ? '12pt' : '18pt' }}; }
        .laser-header { border-bottom: 3px solid {{ $templateSettings['primary_color'] }}; color: {{ $templateSettings['primary_color'] }}; padding: 8px 4px 10px; text-align: center; }
        .logo { max-height: 16mm; max-width: 36mm; }
        .number { margin-top: 6px; font-size: {{ $is80mm ? '11pt' : '13pt' }}; font-weight: bold; }
        .body { padding: {{ $is80mm ? '8px 4px' : '16px 0 0' }}; }
        .meta { width: 100%; margin-bottom: 12px; }
        .meta td { width: 50%; padding: 2px 0; vertical-align: top; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items th { border-bottom: 2px solid {{ $templateSettings['accent_color'] }}; color: {{ $templateSettings['primary_color'] }}; text-align: left; padding: 6px 4px; font-size: .9em; }
        table.items td { border-bottom: 1px solid #e2e8f0; padding: 8px 4px; }
        .right { text-align: right; }
        .center { text-align: center; }
        .totals { width: {{ $is80mm ? '100%' : '240px' }}; margin-left: auto; margin-top: 12px; }
        .totals td { padding: 3px 0; }
        .total td { border-top: 2px solid {{ $templateSettings['accent_color'] }}; color: {{ $templateSettings['primary_color'] }}; font-weight: bold; font-size: 12pt; padding-top: 6px; }
        .footer { margin-top: 16px; border-top: 1px solid {{ $templateSettings['accent_color'] }}; padding-top: 8px; text-align: center; font-size: .85em; }
        .muted { color: #64748b; }
    </style>
</head>
<body>
    @if($is80mm)
        <header class="laser-header">
            @if(!empty($logoDataUri))<img class="logo" src="{{ $logoDataUri }}" alt="Logo">@endif
            <h1>{{ $company->trade_name ?: $company->legal_name }}</h1>
            <p>RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
            @if($company->address)<p>{{ $company->address }}</p>@endif
            @if($company->phone)<p>Tel. {{ $company->phone }}</p>@endif
            <p class="number">Cotización {{ $quote->number }}</p>
        </header>
    @else
        <header class="sheet-header">
            <table style="width:100%"><tr>
                <td>
                    @if(!empty($logoDataUri))<img class="logo" src="{{ $logoDataUri }}" alt="Logo"><br>@endif
                    <h1>{{ $company->trade_name ?: $company->legal_name }}</h1>
                    <p>RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
                    <p>{{ $company->address ?: $quote->station?->address }}</p>
                    @if($company->phone)<p>Tel. {{ $company->phone }}</p>@endif
                </td>
                <td class="right">
                    <p style="font-size:14pt;font-weight:bold;">Cotización</p>
                    <p class="number">{{ $quote->number }}</p>
                    <p>{{ ($quote->issued_on ?? $quote->created_at)?->format('d/m/Y') }}</p>
                </td>
            </tr></table>
        </header>
    @endif
    <div class="body">
        <table class="meta">
            <tr><td><b>Cliente:</b> {{ $customerName }}</td><td class="right"><b>RNC/Cédula:</b> {{ $quote->customer?->tax_id ?: '—' }}</td></tr>
            <tr><td><b>Vigencia:</b> {{ $quote->valid_until?->format('d/m/Y') ?: 'Sin fecha' }}</td><td class="right"><b>Condición:</b> {{ $quote->payment_terms === 'credit' ? 'Crédito' : 'Contado' }}</td></tr>
        </table>
        <table class="items">
            <thead><tr><th>Descripción</th><th class="center">Cantidad</th><th class="right">Precio</th><th class="right">Total</th></tr></thead>
            <tbody>
                @foreach($quote->items as $item)
                    <tr>
                        <td><b>{{ $item->description }}</b></td>
                        <td class="center">{{ number_format((float) $item->quantity, 4) }} {{ $item->unit }}</td>
                        <td class="right">{{ number_format((float) $item->unit_price, 4) }}</td>
                        <td class="right"><b>{{ number_format((float) $item->line_total, 2) }}</b></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <table class="totals">
            @if($templateSettings['show_tax_breakdown'])
                <tr><td>Subtotal</td><td class="right">RD$ {{ number_format((float) $quote->subtotal, 2) }}</td></tr>
                @if((float) $quote->discount_total > 0)<tr><td>Descuento</td><td class="right">RD$ {{ number_format((float) $quote->discount_total, 2) }}</td></tr>@endif
                <tr><td>ITBIS ({{ number_format($taxRate, 2) }}%)</td><td class="right">RD$ {{ number_format((float) $quote->tax_total, 2) }}</td></tr>
            @endif
            <tr class="total"><td>TOTAL</td><td class="right">RD$ {{ number_format((float) $quote->total, 2) }}</td></tr>
        </table>
        @if($quote->notes)<p style="margin-top:12px;"><b>Notas:</b> {{ $quote->notes }}</p>@endif
        <footer class="footer">
            <b>{{ $templateSettings['footer_text'] }}</b>
            <p class="muted">Documento de cotización. No sustituye un comprobante fiscal.</p>
        </footer>
    </div>
</body>
</html>
