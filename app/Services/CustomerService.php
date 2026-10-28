<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function __construct(private readonly RncLookupService $lookup) {}

    public function save(User $actor, array $data, ?Customer $customer = null): Customer
    {
        return DB::transaction(function () use ($actor, $data, $customer): Customer {
            $taxId = $this->normalizeTaxId($data['tax_id'] ?? null);
            $profile = null;
            if ($taxId) {
                try {
                    $profile = $this->lookup->lookup((int) $actor->company_id, $taxId);
                } catch (ValidationException $exception) {
                    $message = collect($exception->errors())->flatten()->first() ?: 'El RNC no pudo ser verificado.';
                    throw ValidationException::withMessages(['tax_id' => $message]);
                }
                $officialName = trim((string) $profile->legal_name);
                if (mb_strtoupper(trim((string) $data['legal_name'])) !== mb_strtoupper($officialName)) {
                    throw ValidationException::withMessages(['legal_name' => 'La razón social debe coincidir con la consulta DGII: '.$officialName]);
                }
                $data['legal_name'] = $officialName;
                if (filled($profile->trade_name)) {
                    $data['trade_name'] = $profile->trade_name;
                }
            }
            $existing = $taxId
                ? Customer::query()->where('company_id', $actor->company_id)->where('tax_id', $taxId)->lockForUpdate()->first()
                : null;
            if ($existing && (! $customer || (int) $existing->id !== (int) $customer->id)) {
                $customer = $existing;
            }

            $stationId = $data['primary_station_id'] ?? null;
            if ($stationId && ! Station::query()->whereKey($stationId)->where('company_id', $actor->company_id)->exists()) {
                throw ValidationException::withMessages(['primary_station_id' => 'La sucursal no pertenece a la empresa.']);
            }

            $payload = [
                'company_id' => $actor->company_id,
                'primary_station_id' => $stationId,
                'customer_tax_profile_id' => $profile?->id ?? $customer?->customer_tax_profile_id,
                'type' => $data['type'] ?? 'business',
                'legal_name' => trim($data['legal_name']),
                'trade_name' => $data['trade_name'] ?? null,
                'tax_id' => $taxId,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'province' => $data['province'] ?? null,
                'municipality' => $data['municipality'] ?? null,
                'segment' => $data['segment'] ?? null,
                'notes' => $data['notes'] ?? null,
                'active' => (bool) ($data['active'] ?? true),
                'blocked' => (bool) ($data['blocked'] ?? false),
            ];

            $customer ? $customer->update($payload) : $customer = Customer::create($payload);

            if (array_key_exists('station_ids', $data)) {
                $stationIds = Station::query()->where('company_id', $actor->company_id)->whereIn('id', $data['station_ids'] ?? [])->pluck('id');
                $customer->stations()->sync($stationIds);
            }

            if (array_key_exists('credit_limit', $data) && $actor->can('customers.manage_credit')) {
                $customer->creditTerms()->updateOrCreate(['customer_id' => $customer->id], [
                    'credit_limit' => $data['credit_limit'] ?? 0,
                    'credit_days' => $data['credit_days'] ?? 0,
                ]);
            }

            return $customer->fresh(['creditTerms', 'taxProfile', 'primaryStation']);
        });
    }

    public function normalizeTaxId(?string $taxId): ?string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $taxId) ?? '');

        return $normalized === '' ? null : $normalized;
    }
}
