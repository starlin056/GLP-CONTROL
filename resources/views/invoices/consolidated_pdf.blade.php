<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Facturas Vendidas {{ $periodLabel }} · {{ $company->legal_name }}</title>
    <style>
        @page { margin: 10mm 11mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: #0f172a;
            font-family: Helvetica, Arial, sans-serif;
            font-size: 9pt;
            line-height: 1.32;
        }
        h1, h2, h3, p { margin: 0; }
        .page-break { page-break-before: always; }

        /* Portada / Resumen */
        .cover-banner {
            background: #0f172a;
            color: #ffffff;
            padding: 16px 18px;
            border-radius: 6px;
            margin-bottom: 14px;
        }
        .cover-eyebrow {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            color: #34d399;
        }
        .cover-title {
            font-size: 16pt;
            font-weight: bold;
            margin-top: 4px;
        }
        .cover-sub {
            font-size: 8.5pt;
            color: #cbd5e1;
            margin-top: 4px;
        }
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 14px -6px;
        }
        .kpi-card {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            padding: 8px 10px;
            vertical-align: top;
            width: 25%;
        }
        .kpi-card-accent {
            background: #eff6ff;
            border-color: #93c5fd;
        }
        .kpi-label {
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #475569;
        }
        .kpi-val {
            font-size: 12pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 3px;
        }
        .kpi-hint {
            font-size: 7pt;
            color: #64748b;
            margin-top: 2px;
        }
        .section-heading {
            font-size: 9.5pt;
            font-weight: bold;
            color: #0f172a;
            border-left: 3px solid #2563eb;
            padding-left: 7px;
            margin: 12px 0 6px 0;
        }
        table.summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 8.2pt;
        }
        table.summary-table th {
            background: #0f172a;
            color: #ffffff;
            text-align: left;
            padding: 5px 6px;
            font-size: 7.5pt;
            text-transform: uppercase;
        }
        table.summary-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 5px 6px;
        }
        table.summary-table tr.total-summary td {
            background: #f1f5f9;
            border-top: 2px solid #0f172a;
            font-weight: bold;
        }
        .cover-note {
            margin-top: 12px;
            border: 1px solid #bfdbfe;
            background: #eff6ff;
            border-radius: 5px;
            padding: 8px 10px;
            font-size: 7.8pt;
            color: #1e3a8a;
        }

        /* Página de factura individual */
        .inv-header {
            width: 100%;
            padding-bottom: 7px;
            margin-bottom: 9px;
        }
        .company-legal { font-size: 13pt; font-weight: bold; }
        .company-trade { font-size: 9pt; color: #475569; font-weight: bold; }
        .doc-title-box {
            color: #ffffff;
            padding: 6px 8px;
            text-align: right;
            border-radius: 4px;
        }
        .doc-ncf {
            font-size: 11.5pt;
            font-weight: bold;
            font-family: Courier, monospace;
        }
        .void-banner {
            margin-bottom: 8px;
            border: 1.5px solid #dc2626;
            background: #fef2f2;
            color: #991b1b;
            border-radius: 4px;
            padding: 6px 9px;
            font-size: 8.5pt;
            font-weight: bold;
            text-align: center;
        }
        .meta-box {
            width: 100%;
            margin-bottom: 9px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px 8px;
            background: #f8fafc;
        }
        .meta-table { width: 100%; border-collapse: collapse; }
        .meta-table td { padding: 2px 4px; vertical-align: top; font-size: 8.5pt; }
        .ref-box {
            width: 100%;
            margin-bottom: 9px;
            border: 1px solid #93c5fd;
            background: #eff6ff;
            padding: 6px 8px;
            border-radius: 4px;
            font-size: 8.2pt;
        }
        table.items {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            margin-bottom: 8px;
        }
        table.items th {
            background: #f1f5f9;
            text-align: left;
            padding: 5px 5px;
            font-size: 7.8pt;
            text-transform: uppercase;
        }
        table.items td {
            border-bottom: 1px solid #e2e8f0;
            padding: 5px 5px;
            font-size: 8.5pt;
        }
        .right { text-align: right; }
        .center { text-align: center; }
        .totals-table {
            width: 265px;
            margin-left: auto;
            border-collapse: collapse;
            margin-top: 6px;
            font-size: 8.8pt;
        }
        .totals-table td { padding: 2.5px 4px; }
        .total-row td {
            font-weight: bold;
            font-size: 10.5pt;
            padding-top: 5px;
        }
        .qr-section {
            width: 100%;
            text-align: center;
            margin-top: 12px;
            border-top: 1px solid #cbd5e1;
            padding-top: 9px;
        }
        .qr-img {
            height: 98px;
            width: 98px;
            margin: 0 auto;
            display: block;
            background: #ffffff;
            padding: 2px;
        }
        .qr-caption {
            font-family: Courier, monospace;
            font-size: 8pt;
            margin-top: 4px;
            line-height: 1.38;
            color: #0f172a;
        }
        .footer-note {
            font-size: 7.2pt;
            color: #64748b;
            margin-top: 7px;
            text-align: center;
        }
        .page-counter {
            font-size: 7pt;
            color: #64748b;
            text-align: right;
            margin-top: 4px;
        }
    </style>
</head>
<body>
    @if($includeSummaryCover)
        <div class="cover-banner">
            <div class="cover-eyebrow">Compilado Oficial de Facturación · GLP Control</div>
            <div class="cover-title">{{ $company->legal_name }}</div>
            <div class="cover-sub">
                <b>RNC:</b> {{ $company->tax_id ?: 'No registrado' }}
                @if($company->trade_name && $company->trade_name !== $company->legal_name)
                    · {{ $company->trade_name }}
                @endif
                <br>
                <b>Período seleccionado:</b> {{ $periodLabel }} · <b>Generado:</b> {{ $generatedAt->format('d/m/Y H:i') }}<br>
                {{ $activeFiltersLabel }}
            </div>
        </div>

        <table class="kpi-table">
            <tr>
                <td class="kpi-card">
                    <div class="kpi-label">Facturas incluidas</div>
                    <div class="kpi-val">{{ number_format($summary['total_count']) }}</div>
                    <div class="kpi-hint">{{ $summary['valid_count'] }} vigentes · {{ $summary['voided_count'] }} anuladas</div>
                </td>
                <td class="kpi-card">
                    <div class="kpi-label">Galones netos</div>
                    <div class="kpi-val">{{ number_format($summary['net_gallons'], 2) }}</div>
                    <div class="kpi-hint">Solo facturas vigentes</div>
                </td>
                <td class="kpi-card">
                    <div class="kpi-label">ITBIS neto</div>
                    <div class="kpi-val">RD$ {{ number_format($summary['net_tax'], 2) }}</div>
                    <div class="kpi-hint">Subtotal RD$ {{ number_format($summary['net_subtotal'], 2) }}</div>
                </td>
                <td class="kpi-card kpi-card-accent">
                    <div class="kpi-label" style="color: #1d4ed8;">Total neto vendido</div>
                    <div class="kpi-val" style="color: #1e3a8a;">RD$ {{ number_format($summary['net_total'], 2) }}</div>
                    <div class="kpi-hint">Excluye anuladas</div>
                </td>
            </tr>
        </table>

        <div class="section-heading">Resumen por Tipo de Comprobante Fiscal</div>
        <table class="summary-table">
            <thead>
                <tr>
                    <th>Tipo</th>
                    <th>Descripción</th>
                    <th class="right">Docs</th>
                    <th class="right">Vigentes</th>
                    <th class="right">Anuladas</th>
                    <th class="right">Galones</th>
                    <th class="right">Subtotal (RD$)</th>
                    <th class="right">ITBIS (RD$)</th>
                    <th class="right">Total Neto (RD$)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($summary['by_type'] as $typeRow)
                    <tr>
                        <td><b>{{ $typeRow['type'] }}</b></td>
                        <td>{{ $typeRow['label'] }}</td>
                        <td class="right">{{ $typeRow['count'] }}</td>
                        <td class="right">{{ $typeRow['valid_count'] }}</td>
                        <td class="right">{{ $typeRow['voided_count'] }}</td>
                        <td class="right">{{ number_format($typeRow['gallons'], 2) }}</td>
                        <td class="right">{{ number_format($typeRow['subtotal'], 2) }}</td>
                        <td class="right">{{ number_format($typeRow['tax'], 2) }}</td>
                        <td class="right"><b>{{ number_format($typeRow['total'], 2) }}</b></td>
                    </tr>
                @endforeach
                <tr class="total-summary">
                    <td colspan="2">TOTAL GENERAL NETO (excluye anuladas)</td>
                    <td class="right">{{ $summary['total_count'] }}</td>
                    <td class="right">{{ $summary['valid_count'] }}</td>
                    <td class="right">{{ $summary['voided_count'] }}</td>
                    <td class="right">{{ number_format($summary['net_gallons'], 2) }}</td>
                    <td class="right">{{ number_format($summary['net_subtotal'], 2) }}</td>
                    <td class="right">{{ number_format($summary['net_tax'], 2) }}</td>
                    <td class="right">RD$ {{ number_format($summary['net_total'], 2) }}</td>
                </tr>
            </tbody>
        </table>

        @if(!empty($summary['by_payment']))
            <div class="section-heading">Resumen por Método de Pago (Facturas Vigentes)</div>
            <table class="summary-table">
                <thead>
                    <tr>
                        <th>Método de Pago</th>
                        <th class="right">Facturas Vigentes</th>
                        <th class="right">Galones Netos</th>
                        <th class="right">Total Vendido (RD$)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($summary['by_payment'] as $payRow)
                        <tr>
                            <td><b>{{ $payRow['label'] }}</b></td>
                            <td class="right">{{ $payRow['count'] }}</td>
                            <td class="right">{{ number_format($payRow['gallons'], 2) }}</td>
                            <td class="right"><b>RD$ {{ number_format($payRow['total'], 2) }}</b></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="cover-note">
            <b>Contenido de este documento:</b> A partir de la página siguiente se incluye la Representación Impresa individual de cada una de las <b>{{ count($preparedInvoices) }} factura(s)</b> seleccionadas, ordenadas cronológicamente del período <b>{{ $periodLabel }}</b>.
        </div>
    @endif

    @php
        $totalDocs = count($preparedInvoices);
        $modificationLabels = [
            '1' => '1 · Anula el NCF modificado',
            '2' => '2 · Corrige texto del comprobante modificado',
            '3' => '3 · Corrige montos del NCF modificado',
            '4' => '4 · Reemplazo de NCF emitido en contingencia',
            '5' => '5 · Referencia Factura Consumo Electrónica',
        ];
    @endphp

    @foreach($preparedInvoices as $idx => $entry)
        @php
            $invoice = $entry['invoice'];
            $ecfDoc = $entry['ecfDoc'];
            $qrDataUri = $entry['qrDataUri'];
            $templateSettings = $entry['templateSettings'];
            $expirationDate = $entry['expirationDate'];
            $documentLabel = $entry['documentLabel'];
            $ncfPrefix = $entry['ncfPrefix'];
            $paymentLabel = $entry['paymentLabel'];
            $primaryColor = $templateSettings['primary_color'] ?? '#0f172a';
            $accentColor = $templateSettings['accent_color'] ?? '#0284c7';

            $rawSigned = $ecfDoc?->signed_date;
            $formattedSigned = '—';
            if ($rawSigned) {
                try {
                    $formattedSigned = \Carbon\Carbon::parse($rawSigned)->format('d-m-Y H:i:s');
                } catch (\Throwable) {
                    $formattedSigned = (string) $rawSigned;
                }
            } elseif ($ecfDoc?->sent_at) {
                $formattedSigned = $ecfDoc->sent_at->format('d-m-Y H:i:s');
            } elseif ($invoice->issued_at) {
                $formattedSigned = $invoice->issued_at->format('d-m-Y H:i:s');
            }
            $secCode = $ecfDoc?->security_code ?: '—';

            $hasRef = $invoice->referencedInvoice
                || filled($invoice->replaced_ncf)
                || filled($invoice->additional_ecf_data['ncf_modificado'] ?? null)
                || in_array($invoice->document_type, ['E33', 'E34', 'B04'], true);

            $refNcf = $invoice->referencedInvoice?->ncf
                ?: ($invoice->replaced_ncf
                    ?: ($invoice->additional_ecf_data['ncf_modificado'] ?? null));

            $refDate = $invoice->referencedInvoice?->issued_at?->format('d/m/Y')
                ?: (! empty($invoice->additional_ecf_data['fecha_ncf_modificado'])
                    ? \Carbon\Carbon::parse($invoice->additional_ecf_data['fecha_ncf_modificado'])->format('d/m/Y')
                    : $invoice->issued_at?->format('d/m/Y'));

            $refCode = (string) ($invoice->modification_code
                ?: ($invoice->additional_ecf_data['codigo_modificacion'] ?? '1'));

            $refReason = $invoice->modification_reason
                ?: ($invoice->additional_ecf_data['razon_modificacion'] ?? 'Ajuste / anulación de comprobante fiscal');
        @endphp

        <div class="invoice-page {{ ($includeSummaryCover || $idx > 0) ? 'page-break' : '' }}">
            <div class="inv-header" style="border-bottom: 2px solid {{ $primaryColor }};">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="vertical-align: top; width: 60%;">
                            <div class="company-legal" style="color: {{ $primaryColor }};">{{ $company->legal_name }}</div>
                            @if($company->trade_name && $company->trade_name !== $company->legal_name)
                                <div class="company-trade">{{ $company->trade_name }}</div>
                            @endif
                            <div style="font-size: 8.4pt; margin-top: 3px;">
                                <b>RNC:</b> {{ $company->tax_id ?: 'No registrado' }}<br>
                                @if($company->address){{ $company->address }}<br>@endif
                                @if($company->phone)Tel. {{ $company->phone }}@endif
                                @if($invoice->station?->name) · Sucursal: {{ $invoice->station->name }}@endif
                            </div>
                        </td>
                        <td style="vertical-align: top; width: 40%; text-align: right;">
                            <div class="doc-title-box" style="background: {{ $primaryColor }};">
                                <div style="font-size: 7.8pt; text-transform: uppercase;">{{ $documentLabel }}</div>
                                <div class="doc-ncf">{{ $ncfPrefix }}: {{ $invoice->ncf }}</div>
                                @if($expirationDate)
                                    <div style="font-size: 7.6pt; font-weight: bold; margin-top: 2px;">Vencimiento Sec.: {{ $expirationDate }}</div>
                                @endif
                                <div style="font-size: 7.6pt; margin-top: 2px;">Emisión: {{ $invoice->issued_at?->format('d/m/Y H:i:s') }}</div>
                            </div>
                            <div class="page-counter">Comprobante {{ $idx + 1 }} de {{ $totalDocs }}</div>
                        </td>
                    </tr>
                </table>
            </div>

            @if($invoice->status === 'voided')
                <div class="void-banner">
                    COMPROBANTE ANULADO{{ $invoice->voided_at ? ' · '.$invoice->voided_at->format('d/m/Y H:i') : '' }}{{ filled($invoice->void_reason) ? ' — '.$invoice->void_reason : '' }}
                </div>
            @endif

            <div class="meta-box">
                <table class="meta-table">
                    <tr>
                        <td><b>Cliente / Beneficiario:</b> {{ $invoice->customer_name ?: 'Consumidor final' }}</td>
                        <td class="right"><b>Condición:</b> {{ $invoice->payment_condition === 'credit' ? 'CRÉDITO' : 'CONTADO' }}</td>
                    </tr>
                    <tr>
                        <td><b>RNC / Cédula / ID:</b> {{ $invoice->customer_tax_id ?: '—' }}</td>
                        <td class="right"><b>Método de Pago:</b> {{ $paymentLabel }}@if($invoice->sale?->payment_reference) ({{ $invoice->sale->payment_reference }})@endif</td>
                    </tr>
                    <tr>
                        <td><b>No. Venta:</b> {{ $invoice->sale?->sale_number ?: '—' }}</td>
                        <td class="right"><b>Moneda:</b> {{ $invoice->foreign_currency ?: 'DOP' }}</td>
                    </tr>
                </table>
            </div>

            @if($hasRef && $refNcf)
                <div class="ref-box">
                    <b>Comprobante Modificado / Afectado (Norma DGII):</b><br>
                    e-NCF: <span style="font-family: Courier, monospace; font-weight: bold;">{{ $refNcf }}</span> ·
                    Fecha: {{ $refDate }} ·
                    Código: {{ $modificationLabels[$refCode] ?? $refCode }}<br>
                    <b>Motivo:</b> {{ $refReason }}
                </div>
            @endif

            <table class="items">
                <thead>
                    <tr>
                        <th style="border-bottom: 2px solid {{ $accentColor }}; color: {{ $primaryColor }};">Descripción</th>
                        <th class="center" style="border-bottom: 2px solid {{ $accentColor }}; color: {{ $primaryColor }};">Cant.</th>
                        <th class="right" style="border-bottom: 2px solid {{ $accentColor }}; color: {{ $primaryColor }};">Precio</th>
                        <th class="right" style="border-bottom: 2px solid {{ $accentColor }}; color: {{ $primaryColor }};">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoice->items as $item)
                        <tr>
                            <td><b>{{ $item->description }}</b></td>
                            <td class="center">{{ number_format((float) $item->quantity, 4) }}</td>
                            <td class="right">{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="right"><b>{{ number_format((float) $item->line_total, 2) }}</b></td>
                        </tr>
                    @empty
                        <tr>
                            <td><b>GLP Propano</b></td>
                            <td class="center">{{ number_format((float) ($entry['gallons'] > 0 ? $entry['gallons'] : 1), 4) }}</td>
                            <td class="right">{{ number_format((float) ($invoice->sale?->unit_price ?: $invoice->total), 2) }}</td>
                            <td class="right"><b>{{ number_format((float) $invoice->total, 2) }}</b></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <table class="totals-table">
                <tr>
                    <td>Subtotal:</td>
                    <td class="right">RD$ {{ number_format((float) $invoice->subtotal, 2) }}</td>
                </tr>
                <tr>
                    <td>ITBIS:</td>
                    <td class="right">RD$ {{ number_format((float) $invoice->tax, 2) }}</td>
                </tr>
                @if((float) $invoice->withholding_itbis > 0)
                    <tr>
                        <td style="font-size: 8pt; color: #475569;">ITBIS Retenido:</td>
                        <td class="right" style="font-size: 8pt;">RD$ {{ number_format((float) $invoice->withholding_itbis, 2) }}</td>
                    </tr>
                @endif
                @if((float) $invoice->withholding_isr > 0)
                    <tr>
                        <td style="font-size: 8pt; color: #475569;">ISR Retenido:</td>
                        <td class="right" style="font-size: 8pt;">RD$ {{ number_format((float) $invoice->withholding_isr, 2) }}</td>
                    </tr>
                @endif
                <tr class="total-row">
                    <td style="border-top: 2px solid {{ $primaryColor }}; color: {{ $primaryColor }};">TOTAL:</td>
                    <td class="right" style="border-top: 2px solid {{ $primaryColor }}; color: {{ $primaryColor }};">RD$ {{ number_format((float) $invoice->total, 2) }}</td>
                </tr>
            </table>

            <div class="qr-section">
                @if(!empty($qrDataUri))
                    <img class="qr-img" src="{{ $qrDataUri }}" alt="Timbre Digital QR DGII">
                @endif
                <div class="qr-caption">
                    <div><b>Código de Seguridad:</b> {{ $secCode }}</div>
                    <div><b>Fecha Firma Digital:</b> {{ $formattedSigned }}</div>
                </div>
                <div class="footer-note">
                    {{ $templateSettings['footer_text'] ?? 'Representación Impresa oficial autorizada por la DGII conforme a la Ley 32-23 y Norma 01-2020.' }}
                </div>
            </div>
        </div>
    @endforeach
</body>
</html>
