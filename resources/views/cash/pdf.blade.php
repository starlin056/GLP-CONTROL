<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cierre {{ $shift->shift_number }}</title>
    @php
        $company = $shift->station->company;
        $is80mm = $templateSettings['paper_size'] === 'LASER_80MM';
        $statusLabels = ['open' => 'Turno abierto', 'pending_approval' => 'Pendiente de aprobación', 'closed' => 'Cierre aprobado'];
        $salePaymentLabels = ['cash'=>'EFECTIVO','card'=>'TARJETA','transfer'=>'TRANSFERENCIA','bonogas'=>'BONOGAS','cheque'=>'CHEQUE'];
    @endphp
    <style>
        @page { margin: {{ $is80mm ? '4mm' : '10mm' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; font-family: DejaVu Sans, sans-serif; font-size: {{ $is80mm ? '7.5pt' : '9pt' }}; line-height: 1.35; }
        h1, h2, p { margin: 0; }
        h1 { font-size: {{ $is80mm ? '12pt' : '17pt' }}; }
        h2 { margin: 0 0 6px; font-size: {{ $is80mm ? '9pt' : '12pt' }}; }
        .header { padding: {{ $is80mm ? '10px 4px' : '16px' }}; border-bottom: 3px solid {{ $templateSettings['primary_color'] }}; text-align: center; color: {{ $templateSettings['primary_color'] }}; }
        .logo { max-width: {{ $is80mm ? '42mm' : '42mm' }}; max-height: 18mm; margin-bottom: 6px; }
        .document-title { padding: 10px 0; border-bottom: 1px solid #cbd5e1; text-align: center; }
        .document-title strong { display: block; font-size: {{ $is80mm ? '10pt' : '13pt' }}; }
        .section { margin-top: {{ $is80mm ? '10px' : '16px' }}; page-break-inside: avoid; }
        .box { border: 1px solid #cbd5e1; border-radius: 5px; padding: 7px; }
        .muted { color: #64748b; }
        .strong { font-weight: bold; }
        .amount { text-align: right; white-space: nowrap; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: {{ $is80mm ? '4px 2px' : '6px 5px' }}; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        th { color: #475569; font-size: .85em; text-align: left; }
        .summary td { width: 50%; }
        .payment td:first-child { font-weight: bold; }
        .total td { border-top: 2px solid #94a3b8; border-bottom: 0; font-weight: bold; }
        .sale-card { margin-bottom: 5px; padding: 6px; border: 1px solid #cbd5e1; border-radius: 4px; page-break-inside: avoid; }
        .signature { padding-top: 28px; }
        .signature td { width: {{ $is80mm ? '100%' : '50%' }}; padding: 8px; border: 0; text-align: center; }
        .signature-line { border-top: 1px solid #111827; padding-top: 5px; }
        .footer { margin-top: 16px; padding-top: 8px; border-top: 1px solid {{ $templateSettings['accent_color'] }}; text-align: center; font-size: .85em; }
    </style>
</head>
<body>
    <header class="header">
        @if(!empty($logoDataUri))<img class="logo" src="{{ $logoDataUri }}" alt="Logo">@endif
        <h1>{{ $company->trade_name ?: $company->legal_name }}</h1>
        <p>RNC: {{ $company->tax_id ?: 'No registrado' }}</p>
        @if($company->address)<p>{{ $company->address }}</p>@endif
        @if($company->phone)<p>Tel. {{ $company->phone }}</p>@endif
    </header>

    <div class="document-title">
        <strong>REPORTE DE CIERRE DE CAJA</strong>
        <p>{{ $shift->shift_number }}</p>
        <p>{{ $statusLabels[$shift->status] ?? $shift->status }} - {{ now()->format('d/m/Y H:i') }}</p>
    </div>

    <section class="section box">
        <table class="summary">
            <tr><td><span class="muted">Apertura</span><br><b>{{ $shift->opened_at->format('d/m/Y H:i') }}</b><br>{{ $shift->opener->name }}</td><td><span class="muted">Entrega</span><br><b>{{ $shift->submitted_at?->format('d/m/Y H:i') ?? 'Pendiente' }}</b><br>{{ $shift->submitter?->name ?? '-' }}</td></tr>
            <tr><td><span class="muted">Aprobacion</span><br><b>{{ $shift->closed_at?->format('d/m/Y H:i') ?? 'Pendiente' }}</b><br>{{ $shift->approver?->name ?? '-' }}</td><td><span class="muted">Ventas completadas</span><br><b>{{ $summary['sales_count'] }}</b><br>{{ number_format($summary['gallons'],4) }} galones</td></tr>
        </table>
    </section>

    <section class="section">
        <h2>Cuadre por método de pago</h2>
        <div class="box">
            @if($is80mm)
                @foreach($paymentLabels as $key => $label)
                    @php($expected=(float)($expectedPaymentTotals[$key] ?? 0))
                    @if($key === 'cash' || $expected > 0)
                    <div class="sale-card">
                        <b>{{ $label }}</b><span style="float:right"><b>{{ array_key_exists($key, $countedPaymentTotals) && $countedPaymentTotals[$key] !== null ? 'RD$ '.number_format((float)$countedPaymentTotals[$key],2) : '-' }}</b></span><br>
                        <span class="muted">Esperado: RD$ {{ number_format($expected,2) }} - Diferencia: {{ array_key_exists($key, $paymentDifferences) && $paymentDifferences[$key] !== null ? 'RD$ '.number_format((float)$paymentDifferences[$key],2) : '-' }}</span>
                    </div>
                    @endif
                @endforeach
                <table><tr class="total"><td>Total vendido</td><td class="amount">RD$ {{ number_format($summary['sales_total'],2) }}</td></tr><tr class="total"><td>Total verificado</td><td class="amount">{{ $summary['counted_reconciliation_total'] !== null ? 'RD$ '.number_format($summary['counted_reconciliation_total'],2) : 'Pendiente' }}</td></tr><tr class="total"><td>Diferencia total</td><td class="amount">{{ $summary['reconciliation_difference'] !== null ? 'RD$ '.number_format($summary['reconciliation_difference'],2) : 'Pendiente' }}</td></tr></table>
            @else
            <table class="payment">
                <thead><tr><th>Método</th><th class="amount">Verificado</th><th class="amount">Esperado</th><th class="amount">Diferencia</th></tr></thead>
                <tbody>
                @foreach($paymentLabels as $key => $label)
                    @php($expected=(float)($expectedPaymentTotals[$key] ?? 0))
                    @if($key === 'cash' || $expected > 0)
                    <tr>
                        <td>{{ $label }}</td>
                        <td class="amount">{{ array_key_exists($key, $countedPaymentTotals) && $countedPaymentTotals[$key] !== null ? 'RD$ '.number_format((float)$countedPaymentTotals[$key],2) : '-' }}</td>
                        <td class="amount">RD$ {{ number_format($expected,2) }}</td>
                        <td class="amount">{{ array_key_exists($key, $paymentDifferences) && $paymentDifferences[$key] !== null ? 'RD$ '.number_format((float)$paymentDifferences[$key],2) : '-' }}</td>
                    </tr>
                    @endif
                @endforeach
                <tr class="total"><td>Total vendido</td><td colspan="3" class="amount">RD$ {{ number_format($summary['sales_total'],2) }}</td></tr>
                <tr class="total"><td>Total verificado</td><td colspan="3" class="amount">{{ $summary['counted_reconciliation_total'] !== null ? 'RD$ '.number_format($summary['counted_reconciliation_total'],2) : 'Pendiente' }}</td></tr>
                <tr class="total"><td>Diferencia total</td><td colspan="3" class="amount">{{ $summary['reconciliation_difference'] !== null ? 'RD$ '.number_format($summary['reconciliation_difference'],2) : 'Pendiente' }}</td></tr>
                </tbody>
            </table>
            @endif
        </div>
    </section>

    @if(!empty($ecfSummary['by_type']))
    <section class="section">
        <h2>Conciliación Fiscal e-CF del Turno</h2>
        <div class="box">
            <p>
                <b>Aceptados/Recibidos:</b> {{ $ecfSummary['accepted'] }} |
                <b>En proceso:</b> {{ $ecfSummary['processing'] }} |
                <b>Contingencia:</b> {{ $ecfSummary['contingency'] }} |
                <b>Error/Rechazo:</b> {{ $ecfSummary['errors'] }}
            </p>
            <p class="muted" style="margin-top:4px;">
                @foreach($ecfSummary['by_type'] as $docCode => $meta)
                    <b>{{ $docCode }}:</b> {{ $meta['count'] }} (RD$ {{ number_format($meta['total'], 2) }})@if(!$loop->last) · @endif
                @endforeach
            </p>
        </div>
    </section>
    @endif

    <section class="section">
        <h2>Conciliación de dispensadores</h2>
        <div class="box">
            @if($is80mm)
                @foreach($shift->readings as $reading)
                <div class="sale-card"><b>{{ $reading->dispenser->code }}</b><span style="float:right">Diferencia: <b>{{ $reading->difference_gallons !== null ? number_format((float)$reading->difference_gallons,4) : '-' }}</b></span><br><span class="muted">Apertura {{ number_format((float)$reading->opening_totalizer,4) }} - Cierre {{ $reading->closing_totalizer !== null ? number_format((float)$reading->closing_totalizer,4) : '-' }}<br>Medidor {{ $reading->meter_gallons !== null ? number_format((float)$reading->meter_gallons,4) : '-' }} - Ventas {{ $reading->registered_gallons !== null ? number_format((float)$reading->registered_gallons,4) : '-' }}</span></div>
                @endforeach
            @else
            <table>
                <thead><tr><th>Dispensador</th><th class="amount">Apertura</th><th class="amount">Cierre</th><th class="amount">Medidor</th><th class="amount">Ventas</th><th class="amount">Diferencia</th></tr></thead>
                <tbody>@foreach($shift->readings as $reading)<tr><td><b>{{ $reading->dispenser->code }}</b></td><td class="amount">{{ number_format((float)$reading->opening_totalizer,4) }}</td><td class="amount">{{ $reading->closing_totalizer !== null ? number_format((float)$reading->closing_totalizer,4) : '-' }}</td><td class="amount">{{ $reading->meter_gallons !== null ? number_format((float)$reading->meter_gallons,4) : '-' }}</td><td class="amount">{{ $reading->registered_gallons !== null ? number_format((float)$reading->registered_gallons,4) : '-' }}</td><td class="amount">{{ $reading->difference_gallons !== null ? number_format((float)$reading->difference_gallons,4) : '-' }}</td></tr>@endforeach</tbody>
            </table>
            @endif
        </div>
    </section>

    <section class="section">
        <h2>Ventas del turno</h2>
        @foreach($completedSales as $sale)
            <div class="sale-card"><b>{{ $sale->sale_number }}</b> - {{ $sale->invoice?->ncf ?? 'Sin NCF' }}<br><span class="muted">{{ $sale->sold_at->format('H:i') }} - {{ $sale->dispenser?->code ?? '-' }} - {{ number_format((float)$sale->gallons,4) }} gal - {{ $salePaymentLabels[$sale->payment_method] ?? strtoupper($sale->payment_method) }}</span><br><span class="strong">RD$ {{ number_format((float)$sale->total,2) }}</span></div>
        @endforeach
    </section>

    <table class="signature"><tr><td><div class="signature-line"><b>Firma del cajero(a)</b><br>{{ $shift->submitter?->name ?? $shift->opener->name }}<br><br>Fecha: ____________________</div></td>@if($is80mm)</tr><tr>@endif<td><div class="signature-line"><b>Firma de administrador / supervisor</b><br>{{ $shift->approver?->name ?? 'Nombre: ____________________' }}<br><br>Fecha: ____________________</div></td></tr></table>
    <footer class="footer"><b>{{ $templateSettings['footer_text'] }}</b><br>Reporte administrativo generado por GLP Control · Conserve este documento firmado.</footer>
</body>
</html>
