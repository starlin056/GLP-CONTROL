<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Validation\ValidationException;

class EcfValidationService
{
    public const ALL_DOCUMENT_TYPES = [
        'E31', 'E32', 'E33', 'E34', 'E41', 'E43', 'E44', 'E45', 'E46', 'E47',
        'B01', 'B02', 'B04', 'B14', 'B15',
    ];

    public const POS_DOCUMENT_TYPES = [
        'E31', 'E32', 'E44', 'E45', 'E46', 'B01', 'B02', 'B14', 'B15',
    ];

    public const ADMIN_ECF_TYPES = [
        'E33', 'E34', 'E41', 'E43', 'E47',
    ];

    /**
     * Valida las reglas fiscales de la DGII antes de consumir una secuencia e-NCF.
     */
    public function validateBeforeIssue(Company $company, array $data): void
    {
        $type = strtoupper((string) ($data['document_type'] ?? ''));

        if (! in_array($type, self::ALL_DOCUMENT_TYPES, true)) {
            throw ValidationException::withMessages([
                'document_type' => "El tipo de comprobante {$type} no es reconocido por la DGII.",
            ]);
        }

        // CantidadItem is limited to two decimal places by the DGII e-CF format.
        // Reject quantities that would round to zero before an e-NCF is reserved.
        if (str_starts_with($type, 'E')) {
            foreach ($data['items'] ?? [] as $index => $item) {
                if (! is_array($item) || ! isset($item['quantity']) || ! is_numeric($item['quantity'])) {
                    continue;
                }

                if (round((float) $item['quantity'], 2, PHP_ROUND_HALF_UP) <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => 'La cantidad del ítem debe ser al menos 0.01 para representarse con los dos decimales permitidos por DGII.',
                    ]);
                }
            }
        }

        // Si el contribuyente ya es emisor electrónico en producción, bloquear Serie B salvo contingencia excepcional activa (15 días)
        if (str_starts_with($type, 'B') && $company->isElectronicIssuerInProduction()) {
            if ($company->contingency_mode !== 'serie_b_15d') {
                throw ValidationException::withMessages([
                    'document_type' => 'Un emisor electrónico activo en producción no puede emitir comprobantes Serie B salvo en contingencia excepcional activa (Decreto 587-24).',
                ]);
            }

            if ($company->contingency_started_at && $company->contingency_started_at->diffInDays(now()) > 15) {
                throw ValidationException::withMessages([
                    'document_type' => 'El plazo máximo de 15 días de contingencia Serie B ha expirado (Decreto 587-24). Debe regularizar la emisión electrónica.',
                ]);
            }
        }

        $total = round((float) ($data['total'] ?? 0), 2);
        $taxId = preg_replace('/\D+/', '', (string) ($data['customer_tax_id'] ?? ''));
        $customerName = trim((string) ($data['customer_name'] ?? ''));
        $extra = is_array($data['additional_ecf_data'] ?? null) ? $data['additional_ecf_data'] : [];
        $foreignId = trim((string) ($extra['foreign_id'] ?? $extra['identificador_extranjero'] ?? ''));

        switch ($type) {
            case 'E31':
            case 'B01':
                if (! in_array(strlen($taxId), [9, 11], true)) {
                    throw ValidationException::withMessages([
                        'customer_tax_id' => 'Para Factura de Crédito Fiscal (E31) es obligatorio un RNC de 9 dígitos o Cédula de 11 dígitos válido.',
                    ]);
                }
                if ($customerName === '' || mb_strtolower($customerName) === 'consumidor final') {
                    throw ValidationException::withMessages([
                        'customer_name' => 'Para Factura de Crédito Fiscal (E31) debe indicar la razón social o nombre del comprador.',
                    ]);
                }
                break;

            case 'E32':
                if ($total >= 250000.00) {
                    $hasValidDominicanId = in_array(strlen($taxId), [9, 11], true);
                    if (! $hasValidDominicanId && $foreignId === '') {
                        throw ValidationException::withMessages([
                            'customer_tax_id' => 'Toda Factura de Consumo Electrónica (E32) igual o mayor a RD$ 250,000.00 requiere identificar obligatoriamente al comprador con RNC/Cédula o pasaporte extranjero.',
                        ]);
                    }
                    if ($customerName === '' || mb_strtolower($customerName) === 'consumidor final') {
                        throw ValidationException::withMessages([
                            'customer_name' => 'Indique el nombre completo o razón social del comprador para consumos de RD$ 250,000.00 o más.',
                        ]);
                    }
                }
                break;

            case 'E33':
            case 'E34':
                $hasRef = ! empty($data['reference_invoice_id']) || ! empty($data['replaced_ncf']) || ! empty($extra['ncf_modificado']);
                if (! $hasRef) {
                    throw ValidationException::withMessages([
                        'reference_invoice_id' => "Las Notas de Débito/Crédito ({$type}) exigen referenciar el comprobante fiscal original (NCFModificado).",
                    ]);
                }
                $modCode = (string) ($data['modification_code'] ?? '1');
                if (! in_array($modCode, ['1', '2', '3', '4', '5'], true)) {
                    throw ValidationException::withMessages([
                        'modification_code' => 'El código de modificación DGII debe estar entre 1 y 5.',
                    ]);
                }
                if ($type === 'E34' && ! empty($data['reference_invoice_id'])) {
                    $orig = Invoice::find($data['reference_invoice_id']);
                    if ($orig && $total > ((float) $orig->total + 0.01) && $modCode !== '2') {
                        throw ValidationException::withMessages([
                            'total' => 'El monto de una Nota de Crédito (E34) no puede superar el total del comprobante original.',
                        ]);
                    }
                }
                break;

            case 'E41':
                if (! in_array(strlen($taxId), [9, 11], true)) {
                    throw ValidationException::withMessages([
                        'customer_tax_id' => 'Para Comprobante de Compras (E41) debe registrar la Cédula (11 dígitos) o RNC (9 dígitos) del proveedor informal.',
                    ]);
                }
                if ($customerName === '') {
                    throw ValidationException::withMessages([
                        'customer_name' => 'Indique el nombre del proveedor para el Comprobante de Compras (E41).',
                    ]);
                }
                break;

            case 'E43':
                if ($total <= 0) {
                    throw ValidationException::withMessages([
                        'total' => 'El monto del gasto menor (E43) debe ser mayor que cero.',
                    ]);
                }
                break;

            case 'E44':
            case 'B14':
                if (! in_array(strlen($taxId), [9, 11], true)) {
                    throw ValidationException::withMessages([
                        'customer_tax_id' => 'Para Regímenes Especiales (E44) debe indicar un RNC o Cédula válido del beneficiario.',
                    ]);
                }
                if ($customerName === '') {
                    throw ValidationException::withMessages([
                        'customer_name' => 'Indique la razón social del beneficiario de régimen especial.',
                    ]);
                }
                break;

            case 'E45':
            case 'B15':
                if (strlen($taxId) !== 9) {
                    throw ValidationException::withMessages([
                        'customer_tax_id' => 'Para Comprobante Gubernamental (E45) se requiere un RNC estatal válido de 9 dígitos.',
                    ]);
                }
                if ($customerName === '') {
                    throw ValidationException::withMessages([
                        'customer_name' => 'Indique el nombre de la institución gubernamental.',
                    ]);
                }
                break;

            case 'E46':
                if ($customerName === '') {
                    throw ValidationException::withMessages([
                        'customer_name' => 'Indique el nombre o razón social del comprador en el exterior para Exportaciones (E46).',
                    ]);
                }
                break;

            case 'E47':
                $extId = $foreignId !== '' ? $foreignId : (string) ($data['customer_tax_id'] ?? '');
                if (trim($extId) === '') {
                    throw ValidationException::withMessages([
                        'customer_tax_id' => 'Para Pagos al Exterior (E47) es obligatorio el Identificador Extranjero del proveedor no residente.',
                    ]);
                }
                if ($customerName === '') {
                    throw ValidationException::withMessages([
                        'customer_name' => 'Indique la razón social o nombre del proveedor en el exterior (E47).',
                    ]);
                }
                break;
        }
    }
}

