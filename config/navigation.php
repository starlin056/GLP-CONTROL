<?php

return [
    'groups' => [
        'Operación' => [
            ['label' => 'Panel principal', 'route' => 'dashboard', 'icon' => 'dashboard', 'active' => ['dashboard'], 'permission' => 'dashboard.view'],
            ['label' => 'Punto de venta', 'route' => 'sales.index', 'icon' => 'sales', 'active' => ['sales.*'], 'permission' => 'sales.view'],
            ['label' => 'Clientes', 'route' => 'customers.index', 'icon' => 'profile', 'active' => ['customers.*'], 'permission' => 'customers.view'],
            ['label' => 'Cotizaciones', 'route' => 'quotes.index', 'icon' => 'invoice-control', 'active' => ['quotes.*'], 'permission' => 'quotes.view'],
            ['label' => 'Inventario y tanques', 'route' => 'inventory.index', 'icon' => 'tank', 'active' => ['inventory.*'], 'permission' => 'inventory.view'],
            ['label' => 'Dispensadores', 'route' => 'dispensers.index', 'icon' => 'dispenser', 'active' => ['dispensers.*'], 'permission' => 'dispensers.view'],
        ],
        'Administración' => [
            ['label' => 'Compras', 'route' => 'purchases.index', 'icon' => 'purchase', 'active' => ['purchases.*'], 'permission' => 'purchases.view'],
            ['label' => 'Proveedores', 'route' => 'suppliers.index', 'icon' => 'supplier', 'active' => ['suppliers.*'], 'permission' => 'suppliers.view'],
            ['label' => 'Turnos y caja', 'route' => 'cash.index', 'icon' => 'cash', 'active' => ['cash.*'], 'permission' => 'cash.view'],
            ['label' => 'Control de facturas', 'route' => 'invoice-control.index', 'icon' => 'invoice-control', 'active' => ['invoice-control.*'], 'permission' => 'invoice_control.view'],
            ['label' => 'Exportar facturas', 'route' => 'invoice-exports.index', 'icon' => 'download', 'active' => ['invoice-exports.*'], 'permission' => 'reports.view'],
            ['label' => 'Cuentas por cobrar', 'route' => 'receivables.index', 'icon' => 'cash', 'active' => ['receivables.*'], 'permission' => 'receivables.view'],
            ['label' => 'Reportes', 'route' => 'reports.index', 'icon' => 'report', 'active' => ['reports.*'], 'permission' => 'reports.view'],
            ['label' => 'Mantenimiento', 'route' => 'maintenance.index', 'icon' => 'maintenance', 'active' => ['maintenance.*'], 'permission' => 'maintenance.view'],
        ],
        'Sistema' => [
            ['label' => 'Pagar Licencia', 'route' => 'license.pay', 'icon' => 'license', 'active' => ['license.*'], 'permission' => 'licensing.pay'],
            ['label' => 'Empresa', 'route' => 'company.index', 'icon' => 'company', 'active' => ['company.*'], 'permission' => 'company.view'],
            ['label' => 'Usuarios', 'route' => 'users.index', 'icon' => 'profile', 'active' => ['users.*'], 'permission' => 'users.view'],
            ['label' => 'Mi perfil', 'route' => 'profile', 'icon' => 'profile', 'active' => ['profile'], 'permission' => 'profile.view'],
            ['label' => 'Auditoría', 'route' => 'audit.index', 'icon' => 'audit', 'active' => ['audit.*'], 'permission' => 'audit.view'],
        ],
    ],
];
