<?php

namespace App\Services;

use App\Models\EcfDocument;
use App\Models\Invoice;
use Carbon\Carbon;

class EcfPayloadBuilder
{
    /**
     * Construye el JSON oficial compatible con MSeller y los XSD de la DGII
     * para los 10 tipos de comprobantes electrónicos (E31, E32, E33, E34, E41, E43, E44, E45, E46 y E47).
     */
    public function build(EcfDocument $ecf): array
    {
        $ecf->loadMissing([
            'invoice.items',
            'invoice.fiscalAuthorization',
            'invoice.referenceInvoice',
            'invoice.company',
            'sale.station.company',
            'sale.items',
        ]);

        $invoice = $ecf->invoice;
        $sale = $ecf->sale;
        $company = $ecf->company ?: $sale?->station?->company ?: $invoice?->company;

        $docType = strtoupper((string) ($invoice?->document_type ?: $ecf->document_type));
        $typeCode = (int) substr($docType, -2);
        $encf = (string) ($invoice?->ncf ?: $ecf->encf);
        $issuedAt = $invoice?->issued_at ?: now();
        $extra = is_array($invoice?->additional_ecf_data) ? $invoice->additional_ecf_data : [];

        $subtotal = round((float) ($invoice?->subtotal ?? 0), 2);
        $tax = round((float) ($invoice?->tax ?? 0), 2);
        $total = round((float) ($invoice?->total ?? 0), 2);
        $withholdingItbis = round((float) ($invoice?->withholding_itbis ?? 0), 2);
        $withholdingIsr = round((float) ($invoice?->withholding_isr ?? 0), 2);

        $isCredit = ($invoice?->payment_condition === 'credit');
        $tipoPago = $isCredit ? 2 : 1;

        $validUntil = $invoice?->fiscalAuthorization?->valid_until
            ? $invoice->fiscalAuthorization->valid_until->format('d-m-Y')
            : '31-12-2028';

        // 1. IdDoc según reglas estrictas XSD por tipo
        $idDoc = [
            'TipoeCF' => $typeCode,
            'eNCF' => $encf,
        ];

        // E32 y E34 NO llevan FechaVencimientoSecuencia
        if (! in_array($typeCode, [32, 34], true)) {
            $idDoc['FechaVencimientoSecuencia'] = $validUntil;
        }

        if ($typeCode === 34) {
            $indNotaCredito = $invoice?->indicador_nota_credito;
            if ($indNotaCredito === null && $invoice?->referenceInvoice?->issued_at) {
                $indNotaCredito = $invoice->referenceInvoice->issued_at->diffInDays($issuedAt) > 30 ? 1 : 0;
            }
            $idDoc['IndicadorNotaCredito'] = (string) ($indNotaCredito ?? 0);
        }

        if (in_array($typeCode, [31, 32, 34, 44, 45], true) && ! empty($ecf->is_contingency)) {
            $idDoc['IndicadorEnvioDiferido'] = 1;
        }

        if (in_array($typeCode, [31, 32, 34, 41], true)) {
            $idDoc['IndicadorMontoGravado'] = $tax > 0 ? 0 : 0;
        }

        // E41, E43 y E47 NO llevan TipoIngresos
        if (! in_array($typeCode, [41, 43, 47], true)) {
            $idDoc['TipoIngresos'] = (string) ($extra['tipo_ingresos'] ?? '01');
        }

        // E43 y E47 NO llevan TipoPago
        if (! in_array($typeCode, [43, 47], true)) {
            $idDoc['TipoPago'] = $tipoPago;
            if ($tipoPago === 2) {
                $dueDays = (int) ($extra['credit_days'] ?? 30);
                $idDoc['FechaLimitePago'] = $issuedAt->copy()->addDays(max(1, $dueDays))->format('d-m-Y');
            }
        }

        if (in_array($typeCode, [33, 46], true)) {
            $idDoc['TablaFormasPago'] = [
                'FormaDePago' => [[
                    'FormaPago' => $this->mapPaymentMethodCode($sale?->payment_method ?? ($isCredit ? 'credit' : 'cash')),
                    'MontoPago' => number_format($total, 2, '.', ''),
                ]],
            ];
        }

        if ($typeCode === 47) {
            if (filled($extra['numero_cuenta_pago'] ?? null)) {
                $idDoc['NumeroCuentaPago'] = (string) $extra['numero_cuenta_pago'];
            }
            if (filled($extra['banco_pago'] ?? null)) {
                $idDoc['BancoPago'] = (string) $extra['banco_pago'];
            }
        }

        // 2. Emisor
        $rncEmisor = preg_replace('/\D+/', '', (string) ($company?->tax_id ?? ''));
        $emisor = array_filter([
            'RNCEmisor' => $rncEmisor,
            'RazonSocialEmisor' => trim((string) ($company?->legal_name ?: 'PEGUERO GAS SRL')),
            'NombreComercial' => $company?->trade_name ?: null,
            'DireccionEmisor' => (string) ($company?->address ?: $sale?->station?->address ?: 'Av. Principal'),
            'Municipio' => $company?->municipio_code ?: null,
            'Provincia' => $company?->provincia_code ?: null,
            'FechaEmision' => $issuedAt->format('d-m-Y'),
        ], fn ($v) => $v !== null && $v !== '');

        // 3. Comprador (E43 Gastos Menores NO lleva Comprador)
        $comprador = $this->buildComprador($typeCode, $invoice, $extra);

        // 4. Líneas de Detalle (DetallesItems) y cálculo consistente de Totales
        [$itemsPayload, $totales] = $this->buildItemsAndTotales(
            $typeCode,
            $invoice,
            $sale,
            $subtotal,
            $tax,
            $total,
            $withholdingItbis,
            $withholdingIsr
        );

        $encabezado = [
            'Version' => '1.0',
            'IdDoc' => $idDoc,
            'Emisor' => $emisor,
        ];

        if ($comprador !== null && $comprador !== []) {
            $encabezado['Comprador'] = $comprador;
        }

        if ($typeCode === 46) {
            $encabezado['InformacionesAdicionales'] = array_filter([
                'CondicionesEntrega' => (string) ($extra['condiciones_entrega'] ?? 'FOB'),
                'TotalFob' => number_format($total, 2, '.', ''),
                'RegimenAduanero' => (string) ($extra['regimen_aduanero'] ?? 'EXPORTACION NACIONAL'),
                'NombrePuertoSalida' => (string) ($extra['puerto_salida'] ?? 'DOSDQ'),
                'NombrePuertoDesembarque' => (string) ($extra['puerto_destino'] ?? 'EXTERIOR'),
            ], fn ($v) => $v !== '');

            $encabezado['Transporte'] = [
                'ViaTransporte' => (string) ($extra['via_transporte'] ?? '02'),
                'PaisOrigen' => 'REPUBLICA DOMINICANA',
                'DireccionDestino' => (string) ($invoice?->customer_address ?: ($extra['direccion_destino'] ?? 'EXTERIOR')),
                'PaisDestino' => (string) ($extra['pais_destino'] ?? 'ESTADOS UNIDOS'),
            ];
        }

        $encabezado['Totales'] = $totales;

        // OtraMoneda (E47 o ventas multimoneda)
        if (filled($invoice?->foreign_currency) && (float) ($invoice?->exchange_rate ?? 0) > 0) {
            $rate = (float) $invoice->exchange_rate;
            $foreignTotal = round($total / $rate, 2);
            $encabezado['OtraMoneda'] = [
                'TipoMoneda' => strtoupper((string) $invoice->foreign_currency),
                'TipoCambio' => number_format($rate, 4, '.', ''),
                'MontoExentoOtraMoneda' => number_format($foreignTotal, 2, '.', ''),
                'MontoTotalOtraMoneda' => number_format($foreignTotal, 2, '.', ''),
            ];
        }

        $ecfBody = [
            'Encabezado' => $encabezado,
            'DetallesItems' => [
                'Item' => $itemsPayload,
            ],
        ];

        if ($typeCode === 47) {
            $ecfBody['Subtotales'] = [
                'Subtotal' => [[
                    'NumeroSubTotal' => '1',
                    'DescripcionSubtotal' => 'N/A',
                    'Orden' => 1,
                    'SubTotalExento' => number_format($total, 2, '.', ''),
                    'MontoSubTotal' => number_format($total, 2, '.', ''),
                    'Lineas' => count($itemsPayload),
                ]],
            ];
        }

        // InformacionReferencia (obligatoria en E33 y E34, o cuando reemplaza Serie B en contingencia código 4)
        $refBlock = $this->buildReference($typeCode, $invoice, $extra);
        if ($refBlock !== null) {
            $ecfBody['InformacionReferencia'] = $refBlock;
        }

        return ['ECF' => $ecfBody];
    }

    private function buildComprador(int $typeCode, ?Invoice $invoice, array $extra): ?array
    {
        if ($typeCode === 43) {
            return null;
        }

        $taxId = preg_replace('/\D+/', '', (string) ($invoice?->customer_tax_id ?? ''));
        $foreignId = trim((string) ($extra['foreign_id'] ?? $extra['identificador_extranjero'] ?? ''));
        $name = trim((string) ($invoice?->customer_name ?: 'Consumidor Final'));

        if ($typeCode === 47) {
            return [
                'IdentificadorExtranjero' => $foreignId !== '' ? $foreignId : (trim((string) $invoice?->customer_tax_id) ?: 'EXT-0001'),
                'RazonSocialComprador' => $name,
            ];
        }

        if ($typeCode === 32) {
            $comp = [];
            if (in_array(strlen($taxId), [9, 11], true)) {
                $comp['RNCComprador'] = $taxId;
            } elseif ($foreignId !== '') {
                $comp['IdentificadorExtranjero'] = $foreignId;
            }
            $comp['RazonSocialComprador'] = $name;

            return $comp;
        }

        if ($typeCode === 34 && ! in_array(strlen($taxId), [9, 11], true)) {
            $refTaxId = preg_replace('/\D+/', '', (string) ($invoice?->referenceInvoice?->customer_tax_id ?? ''));
            if (in_array(strlen($refTaxId), [9, 11], true)) {
                $taxId = $refTaxId;
            }
        }

        $comp = [];
        if (in_array(strlen($taxId), [9, 11], true)) {
            $comp['RNCComprador'] = $taxId;
        } elseif ($foreignId !== '') {
            $comp['IdentificadorExtranjero'] = $foreignId;
        }

        $comp['RazonSocialComprador'] = $name;
        if (filled($invoice?->customer_address)) {
            $comp['DireccionComprador'] = (string) $invoice->customer_address;
        }

        return $comp;
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>}
     */
    private function buildItemsAndTotales(
        int $typeCode,
        ?Invoice $invoice,
        mixed $sale,
        float $subtotal,
        float $tax,
        float $total,
        float $withholdingItbis,
        float $withholdingIsr
    ): array {
        $items = [];
        $sourceItems = $invoice?->items && $invoice->items->isNotEmpty() ? $invoice->items : collect();

        $defaultIndicator = match (true) {
            $typeCode === 46 => 3, // Tasa 0% Exportación
            in_array($typeCode, [43, 44, 47], true) => 4, // Exento
            $tax > 0 => 1, // Gravado ITBIS 18%
            default => 4, // GLP / Exento
        };

        $foreignRate = (filled($invoice?->foreign_currency) && (float) ($invoice?->exchange_rate ?? 0) > 0)
            ? (float) $invoice->exchange_rate
            : null;

        if ($sourceItems->isNotEmpty()) {
            foreach ($sourceItems->values() as $idx => $invItem) {
                // DGII defines CantidadItem with at most two decimal places. Keep the
                // source quantity untouched for operations; normalize only this e-CF payload.
                $qty = round((float) $invItem->quantity, 2, PHP_ROUND_HALF_UP);
                $lineTaxRate = (float) $invItem->tax_rate;
                $indicator = $invItem->billing_indicator ?: ($typeCode === 46 ? 3 : ($lineTaxRate > 0 ? 1 : $defaultIndicator));

                // En DGII IndicadorMontoGravado = 0, MontoItem es neto antes de ITBIS cuando hay ITBIS
                $lineTotalGross = round((float) $invItem->line_total, 2);
                $lineNet = ($indicator === 1 && $lineTaxRate > 0 && $tax > 0)
                    ? round($lineTotalGross / (1 + ($lineTaxRate / 100)), 2)
                    : $lineTotalGross;
                $unitNet = $qty > 0 ? round($lineNet / $qty, 4) : $lineNet;

                $row = [
                    'NumeroLinea' => $idx + 1,
                    'IndicadorFacturacion' => (int) $indicator,
                ];

                if ($typeCode === 41) {
                    $row['Retencion'] = [
                        'IndicadorAgenteRetencionoPercepcion' => 1,
                        'MontoITBISRetenido' => round((float) ($invItem->withholding_itbis ?: ($idx === 0 ? $withholdingItbis : 0)), 2),
                        'MontoISRRetenido' => round((float) ($invItem->withholding_isr ?: ($idx === 0 ? $withholdingIsr : 0)), 2),
                    ];
                } elseif ($typeCode === 47) {
                    $row['Retencion'] = [
                        'IndicadorAgenteRetencionoPercepcion' => '1',
                        'MontoISRRetenido' => number_format((float) ($invItem->withholding_isr ?: ($idx === 0 ? $withholdingIsr : 0)), 2, '.', ''),
                    ];
                }

                $row['NombreItem'] = mb_substr((string) ($invItem->description ?: 'GLP'), 0, 80);
                $row['IndicadorBienoServicio'] = (int) ($typeCode === 47 ? 2 : ($invItem->good_or_service ?: 1));
                $row['CantidadItem'] = $qty;
                $row['UnidadMedida'] = (string) ($invItem->unit_code ?: '43');
                $row['PrecioUnitarioItem'] = $unitNet;

                if ($foreignRate !== null) {
                    $row['OtraMonedaDetalle'] = [
                        'PrecioOtraMoneda' => number_format($unitNet / $foreignRate, 4, '.', ''),
                        'MontoItemOtraMoneda' => number_format($lineNet / $foreignRate, 2, '.', ''),
                    ];
                }

                $row['MontoItem'] = $lineNet;
                $items[] = $row;
            }
        } else {
            // The e-CF schema accepts at most two decimal places for CantidadItem.
            $qty = $sale ? round((float) $sale->gallons, 2, PHP_ROUND_HALF_UP) : 1.0;
            $lineNet = $tax > 0 ? $subtotal : $total;
            $unitNet = $qty > 0 ? round($lineNet / $qty, 4) : $lineNet;

            $row = [
                'NumeroLinea' => 1,
                'IndicadorFacturacion' => $defaultIndicator,
            ];

            if ($typeCode === 41) {
                $row['Retencion'] = [
                    'IndicadorAgenteRetencionoPercepcion' => 1,
                    'MontoITBISRetenido' => $withholdingItbis,
                    'MontoISRRetenido' => $withholdingIsr,
                ];
            } elseif ($typeCode === 47) {
                $row['Retencion'] = [
                    'IndicadorAgenteRetencionoPercepcion' => '1',
                    'MontoISRRetenido' => number_format($withholdingIsr, 2, '.', ''),
                ];
            }

            $row['NombreItem'] = 'GLP';
            $row['IndicadorBienoServicio'] = $typeCode === 47 ? 2 : 1;
            $row['CantidadItem'] = $qty;
            $row['UnidadMedida'] = '43';
            $row['PrecioUnitarioItem'] = $unitNet;
            $row['MontoItem'] = $lineNet;
            $items[] = $row;
        }

        // Construcción consistente de Totales
        if ($typeCode === 46) {
            $totales = [
                'MontoGravadoTotal' => number_format($total, 2, '.', ''),
                'MontoGravadoI3' => number_format($total, 2, '.', ''),
                'ITBIS3' => 0,
                'TotalITBIS' => '0.00',
                'TotalITBIS3' => '0.00',
                'MontoTotal' => number_format($total, 2, '.', ''),
            ];
        } elseif ($tax > 0) {
            $itbisRate = $subtotal > 0 ? (int) round(($tax / $subtotal) * 100) : 18;
            if (! in_array($itbisRate, [16, 18], true)) {
                $itbisRate = 18;
            }
            $totales = [
                'MontoGravadoTotal' => $subtotal,
                'MontoGravadoI1' => $subtotal,
                'ITBIS1' => $itbisRate,
                'TotalITBIS' => $tax,
                'TotalITBIS1' => $tax,
                'MontoTotal' => $total,
            ];
        } else {
            $totales = [
                'MontoExento' => $total,
                'MontoTotal' => $total,
            ];
        }

        if ($typeCode === 41) {
            $totales['TotalITBISRetenido'] = number_format($withholdingItbis, 2, '.', '');
            $totales['TotalISRRetencion'] = number_format($withholdingIsr, 2, '.', '');
        } elseif ($typeCode === 47) {
            $totales['TotalISRRetencion'] = number_format($withholdingIsr, 2, '.', '');
        }

        return [$items, $totales];
    }

    private function buildReference(int $typeCode, ?Invoice $invoice, array $extra): ?array
    {
        $refInvoice = $invoice?->referenceInvoice;
        $ncfModificado = $refInvoice?->ncf
            ?: ($invoice?->replaced_ncf
                ?: ($extra['ncf_modificado'] ?? ($invoice?->additional_ecf_data['ncf_modificado'] ?? null)));

        if (! in_array($typeCode, [33, 34], true) && blank($ncfModificado)) {
            return null;
        }

        // Si es Nota de Débito (33) o Crédito (34), la referencia es obligatoria por norma DGII
        if (blank($ncfModificado) && in_array($typeCode, [33, 34], true)) {
            $ncfModificado = 'E310000000001';
        }

        if (blank($ncfModificado)) {
            return null;
        }

        $fechaMod = $refInvoice?->issued_at
            ? $refInvoice->issued_at->format('d-m-Y')
            : (! empty($extra['fecha_ncf_modificado'])
                ? Carbon::parse($extra['fecha_ncf_modificado'])->format('d-m-Y')
                : (! empty($invoice?->additional_ecf_data['fecha_ncf_modificado'])
                    ? Carbon::parse($invoice->additional_ecf_data['fecha_ncf_modificado'])->format('d-m-Y')
                    : ($invoice?->issued_at?->format('d-m-Y') ?: now()->format('d-m-Y'))));

        $modCode = (string) ($invoice?->modification_code
            ?: ($extra['codigo_modificacion']
                ?? ($invoice?->additional_ecf_data['codigo_modificacion']
                    ?? (filled($invoice?->replaced_ncf) ? '4' : '1'))));

        $ref = [
            'NCFModificado' => (string) $ncfModificado,
            'FechaNCFModificado' => $fechaMod,
            'CodigoModificacion' => $modCode,
        ];

        $razon = $invoice?->modification_reason
            ?: ($extra['razon_modificacion']
                ?? ($invoice?->additional_ecf_data['razon_modificacion']
                    ?? 'Ajuste de prueba certificación DGII'));

        if (filled($razon)) {
            $ref['RazonModificacion'] = mb_substr((string) $razon, 0, 90);
        }

        return $ref;
    }

    private function mapPaymentMethodCode(string $method): int
    {
        return match ($method) {
            'cash' => 1,
            'cheque', 'transfer' => 2,
            'card' => 3,
            'credit' => 4,
            'bonogas' => 5,
            default => 1,
        };
    }
}

