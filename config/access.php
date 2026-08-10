<?php

return [
    'modules' => [
        'dashboard' => ['name' => 'Panel principal', 'group' => 'Operación', 'route' => 'dashboard', 'icon' => 'dashboard', 'sort' => 10],
        'sales' => ['name' => 'Punto de venta', 'group' => 'Operación', 'route' => 'sales.index', 'icon' => 'sales', 'sort' => 20],
        'inventory' => ['name' => 'Inventario y tanques', 'group' => 'Operación', 'route' => 'inventory.index', 'icon' => 'tank', 'sort' => 30],
        'dispensers' => ['name' => 'Dispensadores', 'group' => 'Operación', 'route' => 'dispensers.index', 'icon' => 'dispenser', 'sort' => 40],
        'purchases' => ['name' => 'Compras', 'group' => 'Administración', 'route' => 'purchases.index', 'icon' => 'purchase', 'sort' => 50],
        'suppliers' => ['name' => 'Proveedores', 'group' => 'Administración', 'route' => 'suppliers.index', 'icon' => 'supplier', 'sort' => 60],
        'cash' => ['name' => 'Turnos y caja', 'group' => 'Administración', 'route' => 'cash.index', 'icon' => 'cash', 'sort' => 70],
        'invoice_control' => ['name' => 'Control de facturas', 'group' => 'Administración', 'route' => 'invoice-control.index', 'icon' => 'invoice-control', 'sort' => 80],
        'reports' => ['name' => 'Reportes', 'group' => 'Administración', 'route' => 'reports.index', 'icon' => 'report', 'sort' => 90],
        'maintenance' => ['name' => 'Mantenimiento', 'group' => 'Administración', 'route' => 'maintenance.index', 'icon' => 'maintenance', 'sort' => 100],
        'company' => ['name' => 'Empresa', 'group' => 'Sistema', 'route' => 'company.index', 'icon' => 'company', 'sort' => 100],
        'profile' => ['name' => 'Mi perfil', 'group' => 'Sistema', 'route' => 'profile', 'icon' => 'profile', 'sort' => 110],
        'users' => ['name' => 'Usuarios', 'group' => 'Sistema', 'route' => 'users.index', 'icon' => 'profile', 'sort' => 120],
        'audit' => ['name' => 'Auditoría', 'group' => 'Sistema', 'route' => 'audit.index', 'icon' => 'audit', 'sort' => 130],
    ],

    'permissions' => [
        'dashboard' => ['view' => 'Ver panel principal'],
        'sales' => ['view' => 'Ver ventas', 'create' => 'Registrar ventas', 'operate' => 'Figurar como operador', 'void_request' => 'Solicitar anulaciones', 'void_authorize' => 'Autorizar anulaciones'],
        'inventory' => ['view' => 'Ver inventario', 'reading_create' => 'Registrar lecturas', 'reserve_update' => 'Modificar reserva', 'settings_update' => 'Modificar tanque', 'adjustment_create' => 'Registrar ajustes'],
        'dispensers' => ['view' => 'Ver dispensadores', 'manage' => 'Editar dispensadores', 'pricing_update' => 'Modificar precios'],
        'purchases' => ['view' => 'Ver compras', 'create' => 'Registrar compras', 'documents' => 'Gestionar documentos', 'approve' => 'Aprobar compras', 'reject' => 'Rechazar compras'],
        'suppliers' => ['view' => 'Ver proveedores', 'manage' => 'Gestionar proveedores'],
        'cash' => ['view' => 'Ver caja', 'open' => 'Abrir turno', 'movement_create' => 'Registrar movimientos', 'close' => 'Solicitar cierre', 'approve' => 'Aprobar cierre'],
        'invoice_control' => ['view' => 'Ver control de facturas', 'authorize' => 'Aprobar o rechazar anulaciones'],
        'reports' => ['view' => 'Ver reportes'],
        'maintenance' => ['view' => 'Ver mantenimiento', 'manage' => 'Gestionar mantenimiento', 'complete' => 'Completar mantenimiento', 'cancel' => 'Cancelar mantenimiento'],
        'company' => ['view' => 'Ver empresa', 'update' => 'Editar empresa', 'fiscal_manage' => 'Gestionar comprobantes', 'templates_manage' => 'Gestionar plantillas'],
        'profile' => ['view' => 'Ver perfil', 'void_authorize' => 'Revisar anulaciones'],
        'users' => ['view' => 'Ver usuarios', 'create' => 'Crear usuarios', 'update' => 'Editar usuarios', 'activate' => 'Activar o desactivar usuarios', 'reset_password' => 'Restablecer contraseñas', 'assign_role' => 'Asignar roles'],
        'audit' => ['view' => 'Ver auditoría'],
    ],

    'roles' => [
        'owner' => ['name' => 'Propietario', 'description' => 'Control completo de su empresa.', 'all' => true],
        'admin' => ['name' => 'Administrador', 'description' => 'Administración completa de la empresa.', 'all' => true],
        'supervisor' => ['name' => 'Supervisor', 'description' => 'Supervisión operativa, cierres y aprobaciones.', 'permissions' => [
            'dashboard.view', 'sales.view', 'sales.create', 'sales.operate', 'sales.void_request',
            'inventory.view', 'inventory.reading_create', 'inventory.reserve_update', 'inventory.adjustment_create',
            'dispensers.view', 'dispensers.manage', 'dispensers.pricing_update',
            'purchases.view', 'purchases.create', 'purchases.documents', 'purchases.approve', 'purchases.reject',
            'cash.view', 'cash.open', 'cash.movement_create', 'cash.close', 'cash.approve', 'invoice_control.view',
            'reports.view', 'maintenance.view', 'maintenance.manage', 'maintenance.complete', 'maintenance.cancel',
            'profile.view', 'audit.view',
        ]],
        'cashier' => ['name' => 'Cajero', 'description' => 'Ventas y caja de su propio turno.', 'permissions' => [
            'dashboard.view', 'sales.view', 'sales.create', 'sales.operate', 'sales.void_request', 'cash.view', 'cash.open',
            'cash.movement_create', 'cash.close', 'invoice_control.view', 'profile.view',
        ]],
        'dispatcher' => ['name' => 'Despachador', 'description' => 'Operación de dispensadores.', 'permissions' => [
            'dashboard.view', 'sales.operate', 'dispensers.view', 'profile.view',
        ]],
        'inventory' => ['name' => 'Encargado de inventario', 'description' => 'Inventario, compras y mantenimiento.', 'permissions' => [
            'dashboard.view', 'inventory.view', 'inventory.reading_create', 'inventory.adjustment_create',
            'dispensers.view', 'purchases.view', 'purchases.create', 'purchases.documents',
            'suppliers.view', 'suppliers.manage', 'maintenance.view', 'maintenance.manage', 'maintenance.complete', 'profile.view',
        ]],
        'accountant' => ['name' => 'Contador', 'description' => 'Consultas administrativas, compras y reportes.', 'permissions' => [
            'dashboard.view', 'purchases.view', 'suppliers.view', 'cash.view', 'reports.view', 'profile.view',
        ]],
        'auditor' => ['name' => 'Auditor', 'description' => 'Consulta de información y trazabilidad.', 'permissions' => [
            'dashboard.view', 'inventory.view', 'dispensers.view', 'cash.view', 'reports.view', 'maintenance.view', 'profile.view', 'audit.view',
        ]],
    ],
];
