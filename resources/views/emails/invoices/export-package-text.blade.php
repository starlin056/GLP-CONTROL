GLP CONTROL — PAQUETE CONTABLE DE FACTURACIÓN
======================================================================

Empresa: {{ $companyName }} (RNC: {{ $rnc }})
Período: {{ $periodLabel }}
Alcance: {{ $filtersLabel }}
Generado: {{ $generatedAt }}
@if(!empty($senderNote))

NOTA PARA CONTABILIDAD:
{{ $senderNote }}
@endif

RESUMEN DEL PERÍODO
----------------------------------------------------------------------
- Facturas incluidas: {{ number_format($totalCount) }} ({{ number_format($validCount) }} vigentes · {{ number_format($voidedCount) }} anuladas)
- Galones netos: {{ $netGallons }} gal
- Subtotal neto: RD$ {{ $netSubtotal }}
- ITBIS neto: RD$ {{ $netTax }}
- Total neto vendido: RD$ {{ $netTotal }} (excluye anuladas)
@if(!empty($byType))

DESGLOSE POR TIPO DE COMPROBANTE
----------------------------------------------------------------------
@foreach($byType as $typeRow)
- {{ $typeRow['type'] }} ({{ $typeRow['label'] }}): {{ number_format((int) $typeRow['count']) }} doc(s) · RD$ {{ number_format((float) $typeRow['total'], 2) }}
@endforeach
@endif

DOCUMENTOS INCLUIDOS
----------------------------------------------------------------------
@foreach($artifactsView as $item)
- {{ $item['label'] }} ({{ $item['file_name'] }} · {{ $item['size_formatted'] }})
  Modo: {{ $item['attached'] ? 'Adjunto directamente en este correo' : 'Disponible mediante enlace seguro (válido '.($signedLinkDays ?? 7).' días)' }}
@if(!empty($item['signed_url']))
  Descarga directa: {{ $item['signed_url'] }}
@endif
@endforeach

@if(!empty($requestedByName))
Enviado desde {{ $appName }} por: {{ $requestedByName }}.
@endif
Soporte: {{ $supportEmail }}
