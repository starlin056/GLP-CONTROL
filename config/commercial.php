<?php

return [
    /* Precios comerciales sugeridos. Pueden modificarse aquí sin editar la vista. */
    'plans' => [
        [
            'name' => 'Esencial',
            'price' => 3900,
            'period' => 'mes',
            'description' => 'Para estaciones que comienzan a digitalizar su operación.',
            'users' => 5,
            'stations' => '1 estación',
            'featured' => false,
            'features' => ['Ventas y caja', 'Inventario y tanques', 'Compras y proveedores', 'Facturación con QR', 'Soporte estándar'],
        ],
        [
            'name' => 'Profesional',
            'price' => 7900,
            'period' => 'mes',
            'description' => 'Control integral para operaciones en crecimiento.',
            'users' => 15,
            'stations' => 'Hasta 3 estaciones',
            'featured' => true,
            'features' => ['Todo en Esencial', 'Roles y permisos avanzados', 'Auditoría completa', 'Mantenimiento preventivo', 'Reportes gerenciales', 'Soporte prioritario'],
        ],
        [
            'name' => 'Corporativo',
            'price' => 14900,
            'period' => 'mes',
            'description' => 'Para grupos empresariales con mayor volumen y control.',
            'users' => 40,
            'stations' => 'Hasta 10 estaciones',
            'featured' => false,
            'features' => ['Todo en Profesional', 'Administración multiempresa', 'Licenciamiento ampliado', 'Acompañamiento de implementación', 'Respaldo y revisión operativa', 'Soporte preferencial'],
        ],
    ],

    'services' => [
        ['icon' => '◫', 'name' => 'Punto de venta', 'description' => 'Ventas rápidas de GLP con operador, dispensador, forma de pago y comprobante.'],
        ['icon' => '◒', 'name' => 'Inventario y tanques', 'description' => 'Existencia calculada, lecturas físicas, reservas, conciliaciones y alertas.'],
        ['icon' => '⌁', 'name' => 'Dispensadores y precios', 'description' => 'Estado de equipos, asignación operativa y actualización controlada de precios.'],
        ['icon' => '▣', 'name' => 'Compras y proveedores', 'description' => 'Recepciones, costos, documentos, aprobaciones y trazabilidad de suplidores.'],
        ['icon' => '$', 'name' => 'Turnos y caja', 'description' => 'Aperturas, movimientos, cierres, diferencias y aprobación administrativa.'],
        ['icon' => '✓', 'name' => 'Facturación verificable', 'description' => 'Comprobantes configurables, numeración fiscal, QR y consulta pública.'],
        ['icon' => '⚙', 'name' => 'Mantenimiento', 'description' => 'Agenda preventiva, evidencias, recordatorios y recurrencia de tareas.'],
        ['icon' => '↗', 'name' => 'Reportes y auditoría', 'description' => 'Indicadores operativos e historial protegido de acciones importantes.'],
        ['icon' => '◆', 'name' => 'Usuarios y licencias', 'description' => 'Roles por permiso, límites de usuarios, vencimientos y administración centralizada.'],
    ],

    'advantages' => [
        'Información centralizada para tomar decisiones con datos actuales.',
        'Permisos por acción: cada usuario ve solamente lo que necesita.',
        'Menos errores manuales en inventario, caja y facturación.',
        'Trazabilidad de aprobaciones, anulaciones y operaciones sensibles.',
        'Preparado para administrar varias empresas desde un panel centralizado.',
        'Interfaz adaptable a computadoras, tabletas y teléfonos.',
    ],

    'considerations' => [
        'Requiere un servidor y una red estables para operar de forma continua.',
        'La calidad de los reportes depende del registro correcto de las operaciones.',
        'Migraciones de datos o integraciones externas se cotizan según su alcance.',
        'La configuración fiscal debe revisarse con el responsable contable de la empresa.',
    ],
];
