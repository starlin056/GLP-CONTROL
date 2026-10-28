<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Validation\ValidationException;

class CheckoutRegistrationGuard
{
    public function __construct(private readonly RncLookupService $lookup) {}

    /** @param  array<string, mixed>  $data */
    public function enforce(array $data): array
    {
        $taxId = RncLookupService::normalize((string) ($data['company_tax_id'] ?? ''));
        if ($this->taxIdTaken($taxId)) {
            throw ValidationException::withMessages([
                'company_tax_id' => 'Ya existe una empresa registrada con ese RNC. Inicie sesión y renueve desde su licencia.',
            ]);
        }

        $errors = [];
        try {
            $data['customer_name'] = $this->personName((string) $data['customer_name']);
        } catch (ValidationException $exception) {
            $errors['customer_name'] = $exception->errors()['customer_name'][0];
        }
        try {
            $data['customer_phone'] = $this->phone((string) ($data['customer_phone'] ?? ''));
        } catch (ValidationException $exception) {
            $errors['customer_phone'] = $exception->errors()['customer_phone'][0];
        }
        try {
            $this->assertRealEmail((string) $data['customer_email']);
        } catch (ValidationException $exception) {
            $errors['customer_email'] = $exception->errors()['customer_email'][0];
        }
        try {
            $data['station_name'] = $this->realText((string) $data['station_name'], 'station_name', 'El nombre de la estación');
        } catch (ValidationException $exception) {
            $errors['station_name'] = $exception->errors()['station_name'][0];
        }
        if (filled($data['company_trade_name'] ?? null)) {
            try {
                $data['company_trade_name'] = $this->realText((string) $data['company_trade_name'], 'company_trade_name', 'El nombre comercial');
            } catch (ValidationException $exception) {
                $errors['company_trade_name'] = $exception->errors()['company_trade_name'][0];
            }
        }
        if (! in_array(strlen($taxId), [9, 11], true)) {
            $errors['company_tax_id'] = 'El RNC debe tener 9 dígitos o la cédula 11 dígitos.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $official = $this->lookup->consult($taxId);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'company_tax_id' => collect($exception->errors())->flatten()->first() ?: 'El RNC o la cédula no pudo verificarse.',
            ]);
        }

        $officialName = trim((string) $official['legal_name']);
        if (mb_strtoupper(trim((string) $data['company_legal_name'])) !== mb_strtoupper($officialName)) {
            throw ValidationException::withMessages([
                'company_legal_name' => 'La razón social debe coincidir con la DGII: '.$officialName,
            ]);
        }

        $data['company_legal_name'] = $officialName;
        $data['company_tax_id'] = $official['tax_id'];
        if (blank($data['company_trade_name'] ?? null) && filled($official['trade_name'] ?? null)) {
            $data['company_trade_name'] = $official['trade_name'];
        }

        return $data;
    }

    private function taxIdTaken(string $digits): bool
    {
        if ($digits === '') {
            return false;
        }

        return Company::query()
            ->whereNotNull('tax_id')
            ->where('tax_id', '!=', '')
            ->whereRaw("REPLACE(REPLACE(REPLACE(tax_id, '-', ''), ' ', ''), '.', '') = ?", [$digits])
            ->exists();
    }

    private function personName(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));
        $parts = preg_split('/\s+/u', $value) ?: [];
        if (count($parts) < 2) {
            throw ValidationException::withMessages(['customer_name' => 'Escriba el nombre y el apellido del responsable.']);
        }
        foreach ($parts as $part) {
            if (! preg_match("/^[\p{L}][\p{L}'\-]{1,}$/u", $part) || $this->isRepetitive($part)) {
                throw ValidationException::withMessages(['customer_name' => 'El nombre del responsable debe ser una persona real, no un texto aleatorio.']);
            }
        }

        return $value;
    }

    private function phone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }
        if (! preg_match('/^(809|829|849)\d{7}$/', $digits)) {
            throw ValidationException::withMessages(['customer_phone' => 'Escriba un teléfono dominicano real de 10 dígitos (809, 829 o 849).']);
        }

        return $digits;
    }

    private function assertRealEmail(string $email): void
    {
        $local = strstr($email, '@', true) ?: '';
        $letters = preg_replace('/[^a-z]/i', '', $local) ?? '';
        if (strlen($letters) < 3 || $this->isRepetitive($local)) {
            throw ValidationException::withMessages(['customer_email' => 'El correo no parece una dirección real.']);
        }
    }

    private function realText(string $value, string $field, string $label): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));
        if (! preg_match('/^[\p{L}0-9][\p{L}0-9 .\'\-]{1,178}[\p{L}0-9.]$/u', $value)) {
            throw ValidationException::withMessages([$field => $label.' debe escribirse con letras y espacios.']);
        }
        $letters = preg_replace('/[^\p{L}]/u', '', $value) ?? '';
        if (mb_strlen($letters) < 3 || $this->isRepetitive($letters)) {
            throw ValidationException::withMessages([$field => $label.' no parece un dato real.']);
        }

        return $value;
    }

    private function isRepetitive(string $value): bool
    {
        $compact = mb_strtolower(preg_replace('/[^\p{L}\p{N}]/u', '', $value) ?? '');
        $length = mb_strlen($compact);
        if ($length < 6) {
            return false;
        }
        $chars = preg_split('//u', $compact, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count(array_unique($chars)) <= 2) {
            return true;
        }
        for ($size = 1; $size <= 3; $size++) {
            $unit = mb_substr($compact, 0, $size);
            $times = intdiv($length, $size);
            if ($times >= 4 && mb_substr($compact, 0, $size * $times) === str_repeat($unit, $times)) {
                return true;
            }
        }

        return false;
    }
}
