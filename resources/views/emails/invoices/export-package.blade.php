<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>Paquete Contable · {{ $companyName }}</title>
</head>
<body style="margin:0;padding:0;background-color:#eef3f8;color:#0f172a;font-family:'Segoe UI',Arial,Helvetica,sans-serif;-webkit-font-smoothing:antialiased;">
    {{-- Texto de vista previa (Gmail / Outlook / Apple Mail) --}}
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;">
        Paquete contable de {{ $companyName }} ({{ $periodLabel }}) · {{ number_format($totalCount) }} factura(s) · Total neto RD$ {{ $netTotal }}.&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;background-color:#eef3f8;">
        <tr>
            <td align="center" style="padding:28px 12px;">
                <table role="presentation" width="640" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:640px;border-collapse:separate;background-color:#ffffff;border:1px solid #dbe5f0;border-radius:22px;overflow:hidden;box-shadow:0 16px 40px rgba(15,23,42,.10);">

                    {{-- ENCABEZADO CORPORATIVO OSCURO --}}
                    <tr>
                        <td style="padding:0;background-color:#020617;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="padding:28px 32px 22px;" valign="middle">
                                        <p style="margin:0;color:#ffffff;font-size:21px;font-weight:900;letter-spacing:-.5px;">
                                            GLP <span style="color:#34d399;">CONTROL</span>
                                        </p>
                                        <p style="margin:5px 0 0;color:#94a3b8;font-size:11px;font-weight:700;letter-spacing:1.6px;text-transform:uppercase;">
                                            Paquete Contable de Facturación
                                        </p>
                                    </td>
                                    <td align="right" valign="middle" style="padding:22px 32px 18px 12px;">
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0" align="right">
                                            <tr>
                                                <td style="background-color:#0f2747;border:1px solid #1d4ed8;border-radius:12px;padding:8px 14px;text-align:right;">
                                                    <p style="margin:0;color:#93c5fd;font-size:10px;font-weight:800;letter-spacing:.9px;text-transform:uppercase;">RNC Emisor</p>
                                                    <p style="margin:2px 0 0;color:#ffffff;font-size:13px;font-weight:900;font-family:'Consolas','Courier New',monospace;">{{ $rnc }}</p>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="2" style="height:5px;background-color:#2563eb;font-size:0;line-height:0;">&nbsp;</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- CUERPO PRINCIPAL --}}
                    <tr>
                        <td style="padding:32px 32px 26px;">
                            <p style="margin:0 0 8px;color:#2563eb;font-size:11px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase;">
                                Entrega Oficial de Comprobantes
                            </p>
                            <h1 style="margin:0;color:#0f172a;font-size:26px;line-height:1.2;font-weight:900;letter-spacing:-.6px;">
                                {{ $companyName }}
                            </h1>
                            <p style="margin:12px 0 0;color:#334155;font-size:14px;line-height:1.65;">
                                Hola. Hemos preparado y enviado el paquete contable de facturas vendidas correspondiente al período <strong style="color:#0f172a;">{{ $periodLabel }}</strong>.
                            </p>

                            {{-- Pastilla de filtros aplicados --}}
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:16px 0 0;">
                                <tr>
                                    <td style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:10px 14px;color:#475569;font-size:12px;line-height:1.5;">
                                        <strong style="color:#0f172a;">Alcance:</strong> {{ $filtersLabel }}
                                        &nbsp;&middot;&nbsp;
                                        <strong style="color:#0f172a;">Generado:</strong> {{ $generatedAt }}
                                    </td>
                                </tr>
                            </table>

                            {{-- Nota opcional del remitente --}}
                            @if(!empty($senderNote))
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:18px 0 0;">
                                    <tr>
                                        <td style="background-color:#eff6ff;border:1px solid #bfdbfe;border-left:4px solid #2563eb;border-radius:12px;padding:14px 16px;">
                                            <p style="margin:0 0 4px;color:#1d4ed8;font-size:10px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;">Nota para contabilidad</p>
                                            <p style="margin:0;color:#1e3a8a;font-size:13px;line-height:1.6;font-weight:600;">{{ $senderNote }}</p>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            {{-- TARJETAS KPI (2x2) --}}
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:22px 0 0;border-collapse:separate;border-spacing:0 10px;">
                                <tr>
                                    <td width="49%" valign="top" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:14px 16px;">
                                        <p style="margin:0;color:#64748b;font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase;">Facturas incluidas</p>
                                        <p style="margin:6px 0 0;color:#0f172a;font-size:22px;font-weight:900;line-height:1.1;">{{ number_format($totalCount) }}</p>
                                        <p style="margin:5px 0 0;color:#475569;font-size:11px;">
                                            <span style="color:#059669;font-weight:700;">{{ number_format($validCount) }} vigentes</span>
                                            &nbsp;&middot;&nbsp;
                                            <span style="color:{{ $voidedCount > 0 ? '#dc2626' : '#64748b' }};font-weight:700;">{{ number_format($voidedCount) }} anuladas</span>
                                        </p>
                                    </td>
                                    <td width="2%">&nbsp;</td>
                                    <td width="49%" valign="top" style="background-color:#eff6ff;border:1px solid #bfdbfe;border-radius:14px;padding:14px 16px;">
                                        <p style="margin:0;color:#1d4ed8;font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase;">Total neto vendido</p>
                                        <p style="margin:6px 0 0;color:#1e3a8a;font-size:22px;font-weight:900;line-height:1.1;">RD$ {{ $netTotal }}</p>
                                        <p style="margin:5px 0 0;color:#1e40af;font-size:11px;">Excluye comprobantes anulados</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td width="49%" valign="top" style="background-color:#ecfdf5;border:1px solid #a7f3d0;border-radius:14px;padding:14px 16px;">
                                        <p style="margin:0;color:#047857;font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase;">Galones despachados</p>
                                        <p style="margin:6px 0 0;color:#065f46;font-size:20px;font-weight:900;line-height:1.1;">{{ $netGallons }} gal</p>
                                        <p style="margin:5px 0 0;color:#047857;font-size:11px;">Volumen neto vigente</p>
                                    </td>
                                    <td width="2%">&nbsp;</td>
                                    <td width="49%" valign="top" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:14px 16px;">
                                        <p style="margin:0;color:#64748b;font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase;">Subtotal e ITBIS</p>
                                        <p style="margin:6px 0 0;color:#0f172a;font-size:15px;font-weight:800;line-height:1.25;">Subtotal: RD$ {{ $netSubtotal }}</p>
                                        <p style="margin:4px 0 0;color:#475569;font-size:12px;font-weight:700;">ITBIS: RD$ {{ $netTax }}</p>
                                    </td>
                                </tr>
                            </table>

                            {{-- DESGLOSE POR TIPO DE COMPROBANTE --}}
                            @if(!empty($byType))
                                <p style="margin:24px 0 10px;color:#0f172a;font-size:13px;font-weight:900;letter-spacing:.3px;text-transform:uppercase;">
                                    Desglose por tipo de comprobante
                                </p>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;border-collapse:collapse;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
                                    <thead>
                                        <tr style="background-color:#0f172a;">
                                            <th align="left" style="padding:10px 12px;color:#ffffff;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.7px;">Tipo</th>
                                            <th align="left" style="padding:10px 8px;color:#ffffff;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.7px;">Descripción</th>
                                            <th align="right" style="padding:10px 8px;color:#ffffff;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.7px;">Docs</th>
                                            <th align="right" style="padding:10px 12px;color:#ffffff;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.7px;">Total Neto</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($byType as $idx => $typeRow)
                                            <tr style="background-color:{{ $loop->even ? '#f8fafc' : '#ffffff' }};">
                                                <td style="padding:9px 12px;border-top:1px solid #e2e8f0;color:#0f172a;font-size:12px;font-weight:900;font-family:'Consolas','Courier New',monospace;">
                                                    {{ $typeRow['type'] }}
                                                </td>
                                                <td style="padding:9px 8px;border-top:1px solid #e2e8f0;color:#334155;font-size:12px;">
                                                    {{ $typeRow['label'] }}
                                                </td>
                                                <td align="right" style="padding:9px 8px;border-top:1px solid #e2e8f0;color:#0f172a;font-size:12px;font-weight:700;">
                                                    {{ number_format((int) $typeRow['count']) }}
                                                </td>
                                                <td align="right" style="padding:9px 12px;border-top:1px solid #e2e8f0;color:#0f172a;font-size:12px;font-weight:800;">
                                                    RD$ {{ number_format((float) $typeRow['total'], 2) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                        <tr style="background-color:#f1f5f9;">
                                            <td colspan="2" style="padding:10px 12px;border-top:2px solid #0f172a;color:#0f172a;font-size:12px;font-weight:900;">
                                                TOTAL NETO (excluye anuladas)
                                            </td>
                                            <td align="right" style="padding:10px 8px;border-top:2px solid #0f172a;color:#0f172a;font-size:12px;font-weight:900;">
                                                {{ number_format($totalCount) }}
                                            </td>
                                            <td align="right" style="padding:10px 12px;border-top:2px solid #0f172a;color:#1e3a8a;font-size:13px;font-weight:900;">
                                                RD$ {{ $netTotal }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            @endif

                            {{-- SECCIÓN DE DOCUMENTOS Y DESCARGAS --}}
                            <p style="margin:26px 0 10px;color:#0f172a;font-size:13px;font-weight:900;letter-spacing:.3px;text-transform:uppercase;">
                                Documentos incluidos en esta entrega
                            </p>

                            @foreach($artifactsView as $item)
                                @php
                                    $extColor = match($item['format']) {
                                        'excel' => '#059669',
                                        'pdf' => '#2563eb',
                                        default => '#0f172a',
                                    };
                                    $extTag = match($item['format']) {
                                        'excel' => 'XLSX',
                                        'pdf' => 'PDF',
                                        default => 'ZIP',
                                    };
                                @endphp
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;margin-bottom:12px;background-color:#ffffff;border:1px solid #cbd5e1;border-radius:14px;">
                                    <tr>
                                        <td style="padding:14px 16px;">
                                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                                <tr>
                                                    <td width="54" valign="middle">
                                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                                            <tr>
                                                                <td align="center" width="44" height="44" style="width:44px;height:44px;background-color:{{ $extColor }};border-radius:11px;color:#ffffff;font-size:11px;font-weight:900;letter-spacing:.5px;">
                                                                    {{ $extTag }}
                                                                </td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                    <td valign="middle" style="padding-left:6px;">
                                                        <p style="margin:0;color:#0f172a;font-size:14px;font-weight:800;">
                                                            {{ $item['label'] }}
                                                        </p>
                                                        <p style="margin:3px 0 0;color:#64748b;font-size:11px;font-family:'Consolas','Courier New',monospace;word-break:break-all;">
                                                            {{ $item['file_name'] }} &middot; {{ $item['size_formatted'] }}
                                                        </p>
                                                        <p style="margin:6px 0 0;">
                                                            @if($item['attached'])
                                                                <span style="display:inline-block;background-color:#dcfce7;color:#166534;font-size:10px;font-weight:800;padding:3px 9px;border-radius:999px;letter-spacing:.3px;">
                                                                    &#10003; Adjunto directamente en este correo
                                                                </span>
                                                            @else
                                                                <span style="display:inline-block;background-color:#dbeafe;color:#1d4ed8;font-size:10px;font-weight:800;padding:3px 9px;border-radius:999px;letter-spacing:.3px;">
                                                                    Enlace de descarga segura (válido {{ $signedLinkDays ?? 7 }} días)
                                                                </span>
                                                            @endif
                                                        </p>
                                                    </td>
                                                </tr>
                                            </table>

                                            @if(!$item['attached'] && !empty($item['signed_url']))
                                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top:12px;">
                                                    <tr>
                                                        <td align="center" style="border-radius:10px;background-color:{{ $extColor }};">
                                                            <a href="{{ $item['signed_url'] }}" style="display:block;padding:12px 18px;color:#ffffff;text-decoration:none;font-size:13px;font-weight:800;">
                                                                Descargar {{ $item['label'] }} ({{ $item['size_formatted'] }})
                                                            </a>
                                                        </td>
                                                    </tr>
                                                </table>
                                            @elseif(!empty($item['signed_url']))
                                                <p style="margin:10px 0 0;padding-top:8px;border-top:1px dashed #e2e8f0;font-size:11px;color:#64748b;">
                                                    Respaldo en línea ({{ $signedLinkDays ?? 7 }} días):
                                                    <a href="{{ $item['signed_url'] }}" style="color:#2563eb;font-weight:700;text-decoration:underline;">Descargar copia directa</a>
                                                </p>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @endforeach

                            {{-- AVISO DE SEGURIDAD Y CONSERVACIÓN --}}
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;margin-top:18px;background-color:#f0fdf4;border:1px solid #bbf7d0;border-radius:14px;">
                                <tr>
                                    <td width="42" valign="top" style="padding:15px 0 15px 16px;color:#059669;font-size:18px;font-weight:900;">&#10003;</td>
                                    <td style="padding:14px 16px 14px 6px;">
                                        <p style="margin:0;color:#065f46;font-size:12px;line-height:1.6;">
                                            <strong>Entrega segura y lista para contabilidad.</strong><br>
                                            El libro Excel (.xlsx) incluye 3 hojas (<em>Facturas</em>, <em>Resumen</em> y <em>Detalle de ítems</em>) listas para conciliación, y los documentos PDF/ZIP conservan cada Representación Impresa organizada por mes y tipo de comprobante. Los enlaces de respaldo están firmados criptográficamente y permanecen activos durante <strong>{{ $signedLinkDays ?? 7 }} días</strong>.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            @if($hasLinkedFiles)
                                <div style="margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;">
                                    <p style="margin:0 0 6px;color:#64748b;font-size:11px;line-height:1.5;">
                                        Si algún botón de descarga no abre directamente, copie y pegue el enlace en su navegador:
                                    </p>
                                    @foreach($artifactsView as $item)
                                        @if(!$item['attached'] && !empty($item['signed_url']))
                                            <p style="margin:4px 0 0;word-break:break-all;font-size:10px;line-height:1.5;color:#2563eb;">
                                                <strong style="color:#334155;">{{ $item['label'] }}:</strong>
                                                <a href="{{ $item['signed_url'] }}" style="color:#2563eb;text-decoration:underline;">{{ $item['signed_url'] }}</a>
                                            </p>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </td>
                    </tr>

                    {{-- PIE CORPORATIVO --}}
                    <tr>
                        <td style="padding:22px 32px;background-color:#f8fafc;border-top:1px solid #e2e8f0;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td valign="top">
                                        <p style="margin:0;color:#0f172a;font-size:13px;font-weight:800;">{{ $companyName }}</p>
                                        <p style="margin:4px 0 0;color:#64748b;font-size:11px;line-height:1.5;">
                                            RNC {{ $rnc }}@if(!empty($companyPhone)) &middot; Tel. {{ $companyPhone }}@endif
                                            @if(!empty($requestedByName))<br>Enviado por: {{ $requestedByName }}@endif
                                        </p>
                                    </td>
                                    <td align="right" valign="top">
                                        <p style="margin:0;color:#0f172a;font-size:12px;font-weight:900;">GLP <span style="color:#059669;">CONTROL</span></p>
                                        <p style="margin:4px 0 0;color:#94a3b8;font-size:11px;">
                                            <a href="mailto:{{ $supportEmail }}" style="color:#2563eb;text-decoration:none;">{{ $supportEmail }}</a>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>

                <p style="margin:16px 0 0;color:#94a3b8;font-size:10px;line-height:1.5;text-align:center;">
                    Este correo fue enviado automáticamente desde {{ $appName }}. Conserve estos archivos como respaldo de su contabilidad mensual.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
