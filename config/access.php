<?php

return [
    'modules' => [
        'dashboard' => ['name' => 'Panel principal', 'description' => 'Resumen operativo de la estación y accesos del día.', 'group' => 'Operación', 'route' => 'dashboard', 'icon' => 'dashboard', 'sort' => 10, 'kind' => 'technical', 'required' => true],
        'sales' => ['name' => 'Punto de venta', 'description' => 'Despacho de GLP, ventas y comprobantes del punto de venta.', 'group' => 'Operación', 'route' => 'sales.index', 'icon' => 'sales', 'sort' => 20, 'kind' => 'commercial', 'required' => false],
        'customers' => ['name' => 'Clientes', 'description' => 'Directorio de clientes, RNC y condiciones de crédito de la empresa.', 'group' => 'Operación', 'route' => 'customers.index', 'icon' => 'profile', 'sort' => 25, 'kind' => 'commercial', 'required' => false],
        'quotes' => ['name' => 'Cotizaciones', 'description' => 'Cotizaciones de combustible y servicios, con conversión a venta o factura. Requiere Clientes.', 'group' => 'Operación', 'route' => 'quotes.index', 'icon' => 'invoice-control', 'sort' => 26, 'kind' => 'commercial', 'required' => false, 'dependencies' => ['customers']],
        'inventory' => ['name' => 'Inventario y tanques', 'description' => 'Lecturas, existencias, reserva y ajustes de tanques.', 'group' => 'Operación', 'route' => 'inventory.index', 'icon' => 'tank', 'sort' => 30, 'kind' => 'commercial', 'required' => false],
        'dispensers' => ['name' => 'Dispensadores', 'description' => 'Equipos de despacho y precios de venta.', 'group' => 'Operación', 'route' => 'dispensers.index', 'icon' => 'dispenser', 'sort' => 40, 'kind' => 'commercial', 'required' => false],
        'purchases' => ['name' => 'Compras', 'description' => 'Órdenes y recepción de combustible o insumos. Requiere Proveedores.', 'group' => 'Administración', 'route' => 'purchases.index', 'icon' => 'purchase', 'sort' => 50, 'kind' => 'commercial', 'required' => false, 'dependencies' => ['suppliers']],
        'suppliers' => ['name' => 'Proveedores', 'description' => 'Catálogo de proveedores de la empresa.', 'group' => 'Administración', 'route' => 'suppliers.index', 'icon' => 'supplier', 'sort' => 60, 'kind' => 'commercial', 'required' => false],
        'cash' => ['name' => 'Turnos y caja', 'description' => 'Apertura, movimientos y cierre de turno.', 'group' => 'Administración', 'route' => 'cash.index', 'icon' => 'cash', 'sort' => 70, 'kind' => 'commercial', 'required' => false],
        'invoice_control' => ['name' => 'Control de facturas', 'description' => 'Seguimiento y autorización de comprobantes emitidos. Requiere Punto de venta.', 'group' => 'Administración', 'route' => 'invoice-control.index', 'icon' => 'invoice-control', 'sort' => 80, 'kind' => 'commercial', 'required' => false, 'dependencies' => ['sales']],
        'receivables' => ['name' => 'Cuentas por cobrar', 'description' => 'Cartera, cobros y reversiones de facturas a crédito. Requiere Clientes.', 'group' => 'Administración', 'route' => 'receivables.index', 'icon' => 'cash', 'sort' => 85, 'kind' => 'commercial', 'required' => false, 'dependencies' => ['customers']],
        'reports' => ['name' => 'Reportes', 'description' => 'Consultas de ventas, inventario y operación.', 'group' => 'Administración', 'route' => 'reports.index', 'icon' => 'report', 'sort' => 90, 'kind' => 'commercial', 'required' => false],
        'maintenance' => ['name' => 'Mantenimiento', 'description' => 'Órdenes de mantenimiento de equipos e instalaciones.', 'group' => 'Administración', 'route' => 'maintenance.index', 'icon' => 'maintenance', 'sort' => 100, 'kind' => 'commercial', 'required' => false],
        'licensing' => ['name' => 'Licencia de la empresa', 'description' => 'Renovación y pago de la licencia. Siempre disponible.', 'group' => 'Sistema', 'route' => 'license.pay', 'icon' => 'license', 'sort' => 105, 'kind' => 'technical', 'required' => true],
        'company' => ['name' => 'Empresa', 'description' => 'Datos fiscales, comprobantes y plantillas de la empresa.', 'group' => 'Sistema', 'route' => 'company.index', 'icon' => 'company', 'sort' => 110, 'kind' => 'commercial', 'required' => false],
        'profile' => ['name' => 'Mi perfil', 'description' => 'Datos personales y seguridad de la cuenta. Siempre disponible.', 'group' => 'Sistema', 'route' => 'profile', 'icon' => 'profile', 'sort' => 115, 'kind' => 'technical', 'required' => true],
        'users' => ['name' => 'Usuarios', 'description' => 'Altas, roles y acceso del personal de la empresa.', 'group' => 'Sistema', 'route' => 'users.index', 'icon' => 'profile', 'sort' => 120, 'kind' => 'commercial', 'required' => false],
        'audit' => ['name' => 'Auditoría', 'description' => 'Historial de acciones sensibles dentro de la empresa.', 'group' => 'Sistema', 'route' => 'audit.index', 'icon' => 'audit', 'sort' => 130, 'kind' => 'commercial', 'required' => false],
    ],

    'baseline_modules' => [
        'sales', 'customers', 'quotes', 'inventory', 'dispensers', 'purchases', 'suppliers', 'cash', 'invoice_control', 'receivables', 'reports', 'maintenance', 'company', 'users', 'audit',
    ],

    'permissions' => [
        'dashboard' => ['view' => 'Ver panel principal'],
        'sales' => ['view' => 'Ver ventas', 'create' => 'Registrar ventas', 'operate' => 'Figurar como operador', 'void_request' => 'Solicitar anulaciones', 'void_authorize' => 'Autorizar anulaciones'],
        'customers' => ['view' => 'Ver clientes', 'create' => 'Registrar clientes', 'update' => 'Editar clientes', 'manage_credit' => 'Administrar crédito'],
        'quotes' => ['view' => 'Ver cotizaciones', 'create' => 'Crear cotizaciones', 'update' => 'Editar borradores', 'issue' => 'Emitir cotizaciones', 'approve' => 'Aprobar o rechazar cotizaciones', 'convert' => 'Convertir cotizaciones', 'cancel' => 'Cancelar cotizaciones'],
        'inventory' => ['view' => 'Ver inventario', 'reading_create' => 'Registrar lecturas', 'reserve_update' => 'Modificar reserva', 'settings_update' => 'Modificar tanque', 'adjustment_create' => 'Registrar ajustes'],
        'dispensers' => ['view' => 'Ver dispensadores', 'manage' => 'Editar dispensadores', 'pricing_update' => 'Modificar precios'],
        'purchases' => ['view' => 'Ver compras', 'create' => 'Registrar compras', 'documents' => 'Gestionar documentos', 'approve' => 'Aprobar compras', 'reject' => 'Rechazar compras'],
        'suppliers' => ['view' => 'Ver proveedores', 'manage' => 'Gestionar proveedores'],
        'cash' => ['view' => 'Ver caja', 'open' => 'Abrir turno', 'movement_create' => 'Registrar movimientos', 'close' => 'Solicitar cierre', 'approve' => 'Aprobar cierre'],
        'invoice_control' => ['view' => 'Ver control de facturas', 'authorize' => 'Aprobar o rechazar anulaciones'],
        'receivables' => ['view' => 'Ver cuentas por cobrar', 'collect' => 'Registrar cobros', 'reverse' => 'Revertir cobros', 'export' => 'Exportar cartera'],
        'reports' => ['view' => 'Ver reportes'],
        'maintenance' => ['view' => 'Ver mantenimiento', 'manage' => 'Gestionar mantenimiento', 'complete' => 'Completar mantenimiento', 'cancel' => 'Cancelar mantenimiento'],
        'licensing' => ['pay' => 'Renovar la licencia de la empresa'],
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
            'dashboard.view', 'purchases.view', 'suppliers.view', 'cash.view', 'reports.view', 'profile.view', 'licensing.pay',
        ]],
        'auditor' => ['name' => 'Auditor', 'description' => 'Consulta de información y trazabilidad.', 'permissions' => [
            'dashboard.view', 'inventory.view', 'dispensers.view', 'cash.view', 'reports.view', 'maintenance.view', 'profile.view', 'audit.view',
        ]],
    ],
];
