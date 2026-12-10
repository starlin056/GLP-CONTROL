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

            $preserveOr = static fn (string $key, mixed $fallback = null): mixed => array_key_exists($key, $data)
                ? ($data[$key] !== '' ? $data[$key] : null)
                : $fallback;

            $payload = [
                'company_id' => $actor->company_id,
                'primary_station_id' => array_key_exists('primary_station_id', $data) ? $stationId : $customer?->primary_station_id,
                'customer_tax_profile_id' => $profile?->id ?? $customer?->customer_tax_profile_id,
                'type' => $data['type'] ?? $customer?->type ?? 'business',
                'legal_name' => trim($data['legal_name']),
                'trade_name' => $preserveOr('trade_name', $customer?->trade_name),
                'tax_id' => $taxId,
                'email' => $preserveOr('email', $customer?->email),
                'phone' => $preserveOr('phone', $customer?->phone),
                'address' => $preserveOr('address', $customer?->address),
                'province' => $preserveOr('province', $customer?->province),
                'municipality' => $preserveOr('municipality', $customer?->municipality),
                'segment' => $preserveOr('segment', $customer?->segment),
                'notes' => $preserveOr('notes', $customer?->notes),
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : ($customer?->active ?? true),
                'blocked' => array_key_exists('blocked', $data) ? (bool) $data['blocked'] : ($customer?->blocked ?? false),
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
