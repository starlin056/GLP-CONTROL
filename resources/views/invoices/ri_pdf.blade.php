<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>RI {{ $invoice->ncf }}</title>
    @php
        $invoiceService = app(\App\Services\InvoiceService::class);
        $company = $invoice->company;
        $ecfDoc = $ecfDoc ?? $invoice->ecfDocument;
        $is80mm = ($templateSettings['paper_size'] ?? 'LETTER') === 'LASER_80MM';
        $primaryColor = $templateSettings['primary_color'] ?? '#0f172a';
        $accentColor = $templateSettings['accent_color'] ?? '#0284c7';
        $documentLabel = $documentLabel ?? $invoiceService->documentLabel($invoice);
        $ncfPrefix = $ncfPrefix ?? $invoiceService->ncfPrefix($invoice);
        $expirationDate = $expirationDate ?? $invoiceService->formattedFiscalExpirationDate($invoice);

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
                ?: ($invoice->additional_ecf_data['ncf_modificado'] ?? (in_array($invoice->document_type, ['E33', 'E34'], true) ? 'E310000000001' : null)));

        $refDate = $invoice->referencedInvoice?->issued_at?->format('d/m/Y')
            ?: (! empty($invoice->additional_ecf_data['fecha_ncf_modificado'])
                ? \Carbon\Carbon::parse($invoice->additional_ecf_data['fecha_ncf_modificado'])->format('d/m/Y')
                : $invoice->issued_at->format('d/m/Y'));

        $refCode = (string) ($invoice->modification_code
            ?: ($invoice->additional_ecf_data['codigo_modificacion'] ?? '1'));

        $modificationLabels = [
            '1' => '1 · Anula el NCF modificado',
            '2' => '2 · Corrige texto del comprobante modificado',
            '3' => '3 · Corrige montos del NCF modificado',
            '4' => '4 · Reemplazo de NCF emitido en contingencia',
            '5' => '5 · Referencia Factura Consumo Electrónica',
        ];

        $refReason = $invoice->modification_reason
            ?: ($invoice->additional_ecf_data['razon_modificacion']
                ?? ($refCode === '1' ? 'Anulación de comprobante fiscal' : 'Ajuste de prueba certificación DGII'));
    @endphp
    <style>
        @page { margin: {{ $is80mm ? '3mm' : '10mm' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; font-family: Helvetica, Arial, sans-serif; font-size: {{ $is80mm ? '8pt' : '9.5pt' }}; line-height: 1.3; }
        h1, h2, h3, p { margin: 0; }
        .header { width: 100%; border-bottom: 2px solid {{ $primaryColor }}; padding-bottom: 8px; margin-bottom: 10px; }
        .company-legal { font-size: {{ $is80mm ? '11pt' : '14pt' }}; font-weight: bold; color: {{ $primaryColor }}; }
        .company-trade { font-size: {{ $is80mm ? '8pt' : '10pt' }}; color: #475569; font-weight: bold; }
        .meta-box { width: 100%; margin-bottom: 10px; border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 8px; background: #f8fafc; }
        .meta-table { width: 100%; border-collapse: collapse; }
        .meta-table td { padding: 2px 4px; vertical-align: top; }
        .doc-title-box { background: {{ $primaryColor }}; color: #ffffff; padding: 6px 8px; text-align: right; border-radius: 4px; }
        .doc-ncf { font-size: {{ $is80mm ? '10pt' : '13pt' }}; font-weight: bold; font-family: Courier, monospace; }
        .ref-box { width: 100%; margin-bottom: 10px; border: 1px solid #93c5fd; background: #eff6ff; padding: 6px 8px; border-radius: 4px; font-size: 0.9em; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 8px; }
        table.items th { border-bottom: 2px solid {{ $accentColor }}; background: #f1f5f9; color: {{ $primaryColor }}; text-align: left; padding: 5px 4px; font-size: 0.85em; text-transform: uppercase; }
        table.items td { border-bottom: 1px solid #e2e8f0; padding: 5px 4px; }
        .right { text-align: right; }
        .center { text-align: center; }
        .totals-table { width: {{ $is80mm ? '100%' : '260px' }}; margin-left: auto; border-collapse: collapse; margin-top: 6px; }
        .totals-table td { padding: 2px 4px; }
        .total-row td { border-top: 2px solid {{ $primaryColor }}; font-weight: bold; font-size: 1.1em; color: {{ $primaryColor }}; padding-top: 4px; }
        .qr-section { width: 100%; text-align: center; margin-top: 14px; border-top: 1px solid #cbd5e1; padding-top: 10px; }
        .qr-img { height: 112px; width: 112px; margin: 0 auto; display: block; background: #ffffff; padding: 3px; }
        .qr-caption { font-family: Courier, monospace; font-size: 8.5pt; margin-top: 4px; line-height: 1.4; color: #0f172a; }
        .footer-note { font-size: 7.5pt; color: #64748b; margin-top: 8px; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="vertical-align: top; width: 62%;">
                    <div class="company-legal">{{ $company->legal_name }}</div>
                    @if($company->trade_name && $company->trade_name !== $company->legal_name)
                        <div class="company-trade">{{ $company->trade_name }}</div>
                    @endif
                    <div style="font-size: 0.9em; margin-top: 3px;">
                        <b>RNC:</b> {{ $company->tax_id ?: 'No registrado' }}<br>
                        @if($company->address){{ $company->address }}<br>@endif
                        @if($company->phone)Tel. {{ $company->phone }}@endif
                    </div>
                </td>
                <td style="vertical-align: top; width: 38%; text-align: right;">
                    <div class="doc-title-box">
                        <div style="font-size: 0.85em; text-transform: uppercase;">{{ $documentLabel }}</div>
                        <div class="doc-ncf">{{ $ncfPrefix }}: {{ $invoice->ncf }}</div>
                        @if($expirationDate)
                            <div style="font-size: 0.8em; font-weight: bold; margin-top: 2px;">Fecha Vencimiento: {{ $expirationDate }}</div>
                        @endif
                        <div style="font-size: 0.8em; margin-top: 2px;">Emisión: {{ $invoice->issued_at->format('d/m/Y H:i:s') }}</div>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="meta-box">
        <table class="meta-table">
            <tr>
                <td><b>Cliente / Beneficiario:</b> {{ $invoice->customer_name }}</td>
                <td class="right"><b>Condición:</b> {{ $invoice->payment_condition === 'credit' ? 'CRÉDITO' : 'CONTADO' }}</td>
            </tr>
            <tr>
                <td><b>RNC / Cédula / ID:</b> {{ $invoice->customer_tax_id ?: '—' }}</td>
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
                <th>Descripción</th>
                <th class="center">Cant.</th>
                <th class="right">Precio</th>
                <th class="right">Importe</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoice->items as $item)
                <tr>
                    <td><b>{{ $item->description }}</b></td>
                    <td class="center">{{ number_format((float) $item->quantity, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="right"><b>{{ number_format((float) $item->line_total, 2) }}</b></td>
                </tr>
            @empty
                <tr>
                    <td><b>GLP Propano</b></td>
                    <td class="center">1.00</td>
                    <td class="right">{{ number_format((float) $invoice->total, 2) }}</td>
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
                <td style="font-size: 0.85em; color: #475569;">ITBIS Retenido:</td>
                <td class="right" style="font-size: 0.85em;">RD$ {{ number_format((float) $invoice->withholding_itbis, 2) }}</td>
            </tr>
        @endif
        @if((float) $invoice->withholding_isr > 0)
            <tr>
                <td style="font-size: 0.85em; color: #475569;">ISR Retenido:</td>
                <td class="right" style="font-size: 0.85em;">RD$ {{ number_format((float) $invoice->withholding_isr, 2) }}</td>
            </tr>
        @endif
        <tr class="total-row">
            <td>TOTAL:</td>
            <td class="right">RD$ {{ number_format((float) $invoice->total, 2) }}</td>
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
            Representación Impresa oficial autorizada por la DGII conforme a la Ley 32-23 y Norma 01-2020.
        </div>
    </div>
</body>
</html>
