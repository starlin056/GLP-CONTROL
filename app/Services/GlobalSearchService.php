<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerTaxProfile;
use App\Models\Dispenser;
use App\Models\Invoice;
use App\Models\InventoryPurchase;
use App\Models\MaintenanceTask;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Route;

class GlobalSearchService
{
    private const PER_GROUP = 5;

    /** @return array{groups: list<array{key: string, label: string, items: list<array<string, string>>}>} */
    public function search(User $user, string $query): array
    {
        $needle = $this->normalize($query);
        if (mb_strlen($needle) < 2) {
            return ['groups' => []];
        }

        if ($user->is_master && ! $user->company_id) {
            return ['groups' => []];
        }

        $companyId = (int) $user->company_id;
        if ($companyId <= 0) {
            return ['groups' => []];
        }

        $groups = [];

        $screens = $this->matchScreens($user, $needle);
        if ($screens !== []) {
            $groups[] = ['key' => 'screens', 'label' => 'Pantallas', 'items' => $screens];
        }

        $recordSources = [
            ['key' => 'customers', 'label' => 'Clientes', 'permission' => 'customers.view', 'search' => fn () => $this->searchCommercialCustomers($user, $needle)],
            ['key' => 'tax_profiles', 'label' => 'Perfiles fiscales', 'permission' => 'sales.view', 'search' => fn () => $this->searchCustomers($companyId, $needle)],
            ['key' => 'sales', 'label' => 'Ventas', 'permission' => 'sales.view', 'search' => fn () => $this->searchSales($user, $needle)],
            ['key' => 'invoices', 'label' => 'Facturas', 'permission' => 'invoice_control.view', 'search' => fn () => $this->searchInvoices($user, $needle)],
            ['key' => 'suppliers', 'label' => 'Proveedores', 'permission' => 'suppliers.view', 'search' => fn () => $this->searchSuppliers($companyId, $needle)],
            ['key' => 'purchases', 'label' => 'Compras', 'permission' => 'purchases.view', 'search' => fn () => $this->searchPurchases($user, $needle)],
            ['key' => 'dispensers', 'label' => 'Dispensadores', 'permission' => 'dispensers.view', 'search' => fn () => $this->searchDispensers($user, $needle)],
            ['key' => 'users', 'label' => 'Usuarios', 'permission' => 'users.view', 'search' => fn () => $this->searchUsers($companyId, $needle)],
            ['key' => 'maintenance', 'label' => 'Mantenimiento', 'permission' => 'maintenance.view', 'search' => fn () => $this->searchMaintenance($user, $needle)],
        ];

        foreach ($recordSources as $group) {
            if (! $user->can($group['permission'])) {
                continue;
            }
            $items = ($group['search'])();
            if ($items === []) {
                continue;
            }
            $groups[] = [
                'key' => $group['key'],
                'label' => $group['label'],
                'items' => $items,
            ];
        }

        return ['groups' => $groups];
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function matchScreens(User $user, string $needle): array
    {
        $items = [];
        foreach ($this->screenCatalog() as $entry) {
            if (! $user->can($entry['permission']) || ! Route::has($entry['route'])) {
                continue;
            }
            if (! $this->matchesNeedle($needle, $entry['label'], $entry['keywords'])) {
                continue;
            }
            $items[] = [
                'type' => 'screen',
                'title' => $entry['label'],
                'subtitle' => $entry['group'],
                'url' => route($entry['route']),
            ];
        }

        return array_slice($items, 0, 8);
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchCustomers(int $companyId, string $needle): array
    {
        $profiles = CustomerTaxProfile::query()
            ->where('company_id', $companyId)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('tax_id', 'like', $like)
                    ->orWhere('legal_name', 'like', $like)
                    ->orWhere('trade_name', 'like', $like);
            })
            ->orderByDesc('last_verified_at')
            ->limit(self::PER_GROUP)
            ->get();

        return $profiles->map(fn (CustomerTaxProfile $profile) => [
            'type' => 'record',
            'title' => $profile->legal_name ?: $profile->trade_name ?: $profile->tax_id,
            'subtitle' => 'Perfil fiscal · RNC '.$profile->tax_id,
            'url' => route('sales.index'),
        ])->all();
    }

    private function searchCommercialCustomers(User $user, string $needle): array
    {
        $like = '%'.$needle.'%';

        return Customer::query()
            ->where('company_id', $user->company_id)
            ->where(function ($query) use ($like): void {
                $query->where('legal_name', 'like', $like)
                    ->orWhere('trade_name', 'like', $like)
                    ->orWhere('tax_id', 'like', $like);
            })
            ->orderBy('legal_name')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Customer $customer) => [
                'type' => 'record',
                'title' => $customer->legal_name,
                'subtitle' => 'Cliente · '.($customer->tax_id ?: 'Sin RNC'),
                'url' => route('customers.show', $customer),
            ])->all();
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchSales(User $user, string $needle): array
    {
        $sales = Sale::query()
            ->where('station_id', $user->station_id)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('sale_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('customer_tax_id', 'like', $like);
            })
            ->latest('sold_at')
            ->limit(self::PER_GROUP)
            ->get();

        return $sales->map(function (Sale $sale) {
            $url = Route::has('sales.show') ? route('sales.show', $sale) : route('sales.index');

            return [
                'type' => 'record',
                'title' => 'Venta '.$sale->sale_number,
                'subtitle' => trim(($sale->customer_name ?: 'Consumidor final').' · RD$ '.number_format((float) $sale->total, 2)),
                'url' => $url,
            ];
        })->all();
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchInvoices(User $user, string $needle): array
    {
        $invoices = Invoice::query()
            ->with('sale')
            ->where('company_id', $user->company_id)
            ->where('station_id', $user->station_id)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('ncf', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('customer_tax_id', 'like', $like);
            })
            ->latest('issued_at')
            ->limit(self::PER_GROUP)
            ->get();

        return $invoices->map(function (Invoice $invoice) {
            $sale = $invoice->sale;
            $url = ($sale && Route::has('sales.show'))
                ? route('sales.show', $sale)
                : route('invoice-control.index');

            return [
                'type' => 'record',
                'title' => $invoice->ncf ?: 'Factura #'.$invoice->id,
                'subtitle' => trim(($invoice->customer_name ?: 'Cliente').' · RD$ '.number_format((float) $invoice->total, 2)),
                'url' => $url,
            ];
        })->all();
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchSuppliers(int $companyId, string $needle): array
    {
        return Supplier::query()
            ->where('company_id', $companyId)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('legal_name', 'like', $like)
                    ->orWhere('trade_name', 'like', $like)
                    ->orWhere('tax_id', 'like', $like);
            })
            ->orderBy('legal_name')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Supplier $supplier) => [
                'type' => 'record',
                'title' => $supplier->legal_name,
                'subtitle' => 'Proveedor'.($supplier->tax_id ? ' · RNC '.$supplier->tax_id : ''),
                'url' => route('suppliers.index'),
            ])->all();
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchPurchases(User $user, string $needle): array
    {
        return InventoryPurchase::query()
            ->where('station_id', $user->station_id)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('document_number', 'like', $like)
                    ->orWhere('invoice_number', 'like', $like)
                    ->orWhere('supplier_name', 'like', $like);
            })
            ->latest('received_at')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (InventoryPurchase $purchase) => [
                'type' => 'record',
                'title' => $purchase->document_number ?: ('Compra #'.$purchase->id),
                'subtitle' => trim(($purchase->supplier_name ?: 'Proveedor').' · '.$purchase->gallons_received.' gal'),
                'url' => route('purchases.index'),
            ])->all();
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchDispensers(User $user, string $needle): array
    {
        return Dispenser::query()
            ->where('station_id', $user->station_id)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('code', 'like', $like)
                    ->orWhere('brand', 'like', $like)
                    ->orWhere('model', 'like', $like)
                    ->orWhere('serial_number', 'like', $like);
            })
            ->orderBy('code')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (Dispenser $dispenser) => [
                'type' => 'record',
                'title' => 'Dispensador '.$dispenser->code,
                'subtitle' => trim(($dispenser->brand ?: '').' '.($dispenser->model ?: '')),
                'url' => route('dispensers.index'),
            ])->all();
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchUsers(int $companyId, string $needle): array
    {
        return User::query()
            ->where('company_id', $companyId)
            ->where('is_master', false)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            })
            ->orderBy('name')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (User $member) => [
                'type' => 'record',
                'title' => $member->name,
                'subtitle' => $member->email,
                'url' => route('users.index'),
            ])->all();
    }

    /** @return list<array{type: string, title: string, subtitle: string, url: string}> */
    private function searchMaintenance(User $user, string $needle): array
    {
        return MaintenanceTask::query()
            ->where('company_id', $user->company_id)
            ->where('station_id', $user->station_id)
            ->where(function ($query) use ($needle): void {
                $like = '%'.$needle.'%';
                $query->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('vendor', 'like', $like);
            })
            ->orderByDesc('due_date')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (MaintenanceTask $task) => [
                'type' => 'record',
                'title' => $task->title,
                'subtitle' => 'Mantenimiento · '.$task->status,
                'url' => route('maintenance.index'),
            ])->all();
    }

    /** @return list<array{label: string, route: string, permission: string, group: string, keywords: list<string>}> */
    private function screenCatalog(): array
    {
        $catalog = [];
        $seenRoutes = [];

        foreach (config('navigation.groups', []) as $group => $items) {
            foreach ($items as $item) {
                $route = $item['route'];
                if (isset($seenRoutes[$route])) {
                    continue;
                }
                $seenRoutes[$route] = true;
                $keywords = array_values(array_unique(array_merge(
                    [$item['label'], $group],
                    $item['keywords'] ?? []
                )));
                $catalog[] = [
                    'label' => $item['search_title'] ?? $item['label'],
                    'route' => $route,
                    'permission' => $item['permission'],
                    'group' => $group,
                    'keywords' => $keywords,
                ];
            }
        }

        foreach (config('navigation.account_destinations', []) as $item) {
            $route = $item['route'];
            if (isset($seenRoutes[$route])) {
                continue;
            }
            $seenRoutes[$route] = true;
            $catalog[] = [
                'label' => $item['search_title'] ?? $item['label'],
                'route' => $route,
                'permission' => $item['permission'],
                'group' => $item['group'] ?? 'Cuenta · cabecera',
                'keywords' => $item['keywords'] ?? [],
            ];
        }

        return $catalog;
    }

    /** @param list<string> $keywords */
    private function matchesNeedle(string $needle, string $label, array $keywords): bool
    {
        if (str_contains($this->normalize($label), $needle)) {
            return true;
        }

        foreach ($keywords as $keyword) {
            if (str_contains($this->normalize($keyword), $needle) || str_contains($needle, $this->normalize($keyword))) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $translit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return $translit !== false ? preg_replace('/[^a-z0-9\s]/', '', $translit) ?? $value : $value;
    }
}
