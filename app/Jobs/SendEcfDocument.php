<?php

namespace App\Jobs;

use App\Models\EcfDocument;
use App\Services\MSellerEcfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class SendEcfDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 60;

    public function __construct(public int $ecfDocumentId) {}

    public function handle(MSellerEcfService $mseller): void
    {
        $ecf = EcfDocument::with(['invoice.fiscalAuthorization', 'sale.station.company'])->findOrFail($this->ecfDocumentId);
        if (in_array($ecf->status, ['accepted', 'rejected'], true)) return;

        $payload = $this->payload($ecf);
        $ecf->update(['document_payload' => $payload, 'status' => 'validating']);

        try {
            if (config('services.mseller.validate_before_send', true)) {
                $validation = $mseller->validateDocument($payload);
                $ecf->update(['validation_response' => $validation]);
                if (($validation['valid'] ?? false) !== true) {
                    $this->reject($ecf, (string) ($validation['message'] ?? 'MSeller no validó el documento.'));
                    return;
                }
            }

            $response = $mseller->sendDocument($payload);
            $ecf->update([
                'status' => 'received',
                'encf' => $response['ecf'] ?? $ecf->encf,
                'internal_track_id' => $response['internalTrackId'] ?? null,
                'security_code' => $response['securityCode'] ?? null,
                'qr_url' => $response['qr_url'] ?? null,
                'response_payload' => $response,
                'sent_at' => now(),
                'last_error' => null,
            ]);
        } catch (ValidationException $exception) {
            $this->reject($ecf, collect($exception->errors())->flatten()->first() ?: 'MSeller rechazó el documento.');
        } catch (Throwable $exception) {
            $ecf->update(['status' => 'error', 'last_error' => $exception->getMessage()]);
            Log::error('MSeller e-CF submission failed', ['ecf_document_id' => $ecf->id, 'exception' => $exception]);
            throw $exception;
        }
    }

    private function payload(EcfDocument $ecf): array
    {
        $invoice = $ecf->invoice;
        $sale = $ecf->sale;
        $company = $sale?->station?->company;
        $tax = (float) $invoice->tax;
        $subtotal = (float) $invoice->subtotal;
        $total = (float) $invoice->total;
        $type = (string) $invoice->document_type;
        $typeCode = substr($type, -2);
        $customerTaxId = $invoice->customer_tax_id ?: '00000000000';
        $customerName = $invoice->customer_name ?: 'Consumidor Final';
        $itemTaxed = $tax > 0;

        $idDoc = [
            'TipoeCF' => $typeCode,
            'eNCF' => $invoice->ncf,
            'IndicadorEnvioDiferido' => '0',
            'IndicadorMontoGravado' => $itemTaxed ? '1' : '0',
            'TipoIngresos' => '05',
            'TipoPago' => '1',
            'TotalPaginas' => 1,
        ];
        if ($invoice->fiscalAuthorization?->valid_until) {
            $idDoc['FechaVencimientoSecuencia'] = $invoice->fiscalAuthorization->valid_until->format('d-m-Y');
        }

        $payload = [
            'ECF' => [
                'Encabezado' => [
                    'Version' => '1.0',
                    'IdDoc' => $idDoc,
                    'Emisor' => [
                        'RNCEmisor' => preg_replace('/\D+/', '', (string) $company?->tax_id),
                        'RazonSocialEmisor' => $company?->legal_name,
                        'NombreComercial' => $company?->trade_name,
                        'DireccionEmisor' => $company?->address ?: $sale?->station?->address,
                        'FechaEmision' => $invoice->issued_at->format('d-m-Y'),
                    ],
                    'Comprador' => [
                        'RNCComprador' => $customerTaxId,
                        'RazonSocialComprador' => $customerName,
                    ],
                    'Totales' => [
                        'MontoGravadoTotal' => $itemTaxed ? $subtotal : 0,
                        'MontoGravadoI1' => $itemTaxed ? $subtotal : 0,
                        'MontoExento' => $itemTaxed ? 0 : $subtotal,
                        'ITBIS1' => $itemTaxed ? (float) $sale->tax_rate : 0,
                        'TotalITBIS' => $tax,
                        'TotalITBIS1' => $tax,
                        'MontoTotal' => $total,
                        'MontoNoFacturable' => 0,
                    ],
                ],
                'DetallesItems' => [
                    'Item' => [[
                        'NumeroLinea' => '1',
                        'IndicadorFacturacion' => $itemTaxed ? '1' : '4',
                        'NombreItem' => 'GLP',
                        'IndicadorBienoServicio' => '1',
                        'CantidadItem' => (float) $sale->gallons,
                        'UnidadMedida' => '43',
                        'PrecioUnitarioItem' => (float) $sale->unit_price,
                        'MontoItem' => $total,
                    ]],
                ],
                'FechaHoraFirma' => '',
            ],
        ];

        return array_replace_recursive($payload, $typeCode === '32' ? [] : [
            'ECF' => ['Paginacion' => ['Pagina' => [[
                'PaginaNo' => 1,
                'NoLineaDesde' => 1,
                'NoLineaHasta' => 1,
                'MontoSubtotalPagina' => $total,
                'SubtotalItbisPagina' => $tax,
            ]]]],
        ]);
    }

    private function reject(EcfDocument $ecf, string $message): void
    {
        $ecf->update(['status' => 'rejected', 'rejected_at' => now(), 'last_error' => $message]);
    }
}
