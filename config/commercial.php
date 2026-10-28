<?php

return [
    /* Precios comerciales sugeridos de respaldo si la tabla aún no existe. */
    'plans' => [
        [
            'name' => 'Esencial',
            'price' => 3900,
            'period' => 'cada 30 días',
            'description' => 'Ideal para estaciones independientes que digitalizan su pista, inventario y cierres de caja.',
            'users' => 5,
            'stations' => '1 estación',
            'featured' => false,
            'features' => [
                'Punto de venta rápido por monto o galones',
                'Inventario de tanques y lecturas físicas',
                'Turnos, cierres de caja y compras',
                'Facturación con código QR e integración e-CF',
                'Soporte comercial estándar',
            ],
        ],
        [
            'name' => 'Profesional',
            'price' => 7900,
            'period' => 'cada 30 días',
            'description' => 'Control integral para estaciones en crecimiento que exigen supervisión, crédito y trazabilidad.',
            'users' => 15,
            'stations' => 'Hasta 3 estaciones',
            'featured' => true,
            'features' => [
                'Todo lo incluido en Esencial',
                'Roles y permisos granulares por empleado',
                'Cuentas por cobrar y control de crédito B2B',
                'Auditoría completa y seguridad 2FA',
                'Mantenimiento preventivo y reportes gerenciales',
                'Soporte prioritario',
            ],
        ],
        [
            'name' => 'Corporativo',
            'price' => 14900,
            'period' => 'cada 30 días',
            'description' => 'Diseñado para grupos gaseros y redes multiestación con alto volumen operativo y fiscal.',
            'users' => 40,
            'stations' => 'Hasta 10 estaciones',
            'featured' => false,
            'features' => [
                'Todo lo incluido en Profesional',
                'Administración multiestación centralizada',
                'Capacidad ampliada de usuarios y operación',
                'Acompañamiento guiado de puesta en marcha',
                'Respaldo y revisión operativa',
                'Soporte preferencial ejecutivo',
            ],
        ],
    ],

    'services' => [
        ['icon' => 'sales', 'name' => 'Punto de venta en pista', 'description' => 'Despache en segundos por monto en RD$ o por galones con precisión de 4 decimales, asignando manguera, operador, cliente y forma de pago.'],
        ['icon' => 'invoice-control', 'name' => 'Facturación Electrónica e-CF DGII', 'description' => 'Emita comprobantes E31, E32 y notas de crédito E34 con certificado digital .p12, código QR normativo y control de cuota fiscal según su plan y certificación DGII.'],
        ['icon' => 'tank', 'name' => 'Inventario y aforo de tanques', 'description' => 'Compare existencia teórica contra lectura física, configure tablas de calibración, alertas de reserva mínima y conciliación exacta por galón.'],
        ['icon' => 'dispenser', 'name' => 'Dispensadores, mangueras y precios', 'description' => 'Supervise el estado operativo de cada isla y manguera, con actualización controlada del precio oficial de venta por galón.'],
        ['icon' => 'cash', 'name' => 'Turnos, caja y cuentas por cobrar', 'description' => 'Cuadre cada turno separando efectivo, tarjeta, transferencia, cheque y crédito corporativo con flujo formal de aprobación gerencial.'],
        ['icon' => 'purchase', 'name' => 'Compras y recepción de gas', 'description' => 'Registre descargas de suplidores, audite galones facturados frente a galones recibidos y respalde cada factura de compra.'],
        ['icon' => 'search', 'name' => 'Buscador global inteligente (Ctrl+K)', 'description' => 'Localice al instante clientes por RNC o cédula, facturas emitidas, despachos históricos, turnos y dispensadores desde cualquier pantalla.'],
        ['icon' => 'maintenance', 'name' => 'Mantenimiento preventivo', 'description' => 'Programe inspecciones, fechas críticas y responsables para proteger dispensadores, válvulas, bombas y tanques de almacenamiento.'],
        ['icon' => 'audit', 'name' => 'Seguridad 2FA, roles y auditoría', 'description' => 'Proteja su empresa con verificación en dos pasos, permisos estrictos por puesto y bitácora inmutable de anulaciones y cambios sensibles.'],
    ],

    'advantages' => [
        'Visibilidad inmediata de ventas, galones, tanques y efectivo desde cualquier dispositivo.',
        'Cumplimiento fiscal ágil con soporte para Comprobantes Fiscales Electrónicos (e-CF) ante la DGII.',
        'Reducción de descuadres en cierres de turno gracias al desglose por operador y método de pago.',
        'Control estricto por rol: cada bombero, cajero o supervisor accede únicamente a lo autorizado.',
        'Cuentas por cobrar organizadas para flotas y clientes comerciales con validación de RNC.',
        'Diseño responsivo y aplicación instalable (PWA) para computadoras, tabletas, POS y teléfonos.',
    ],

    'considerations' => [
        'Requiere conexión a internet estable y navegador actualizado para sincronizar operaciones en tiempo real.',
        'La exactitud de los indicadores depende del registro disciplinado de lecturas físicas y cierres de turno.',
        'Para emitir e-CF en producción, el contribuyente debe contar con su certificado digital .p12 y habilitación ante la DGII.',
        'Migraciones de sistemas previos o desarrollos a medida se cotizan por separado según el alcance técnico.',
    ],

    'problems' => [
        ['title' => 'Galones que no cuadran al final del mes', 'detail' => 'Unifique compras de cisterna, despachos por manguera y lecturas físicas del tanque en un solo libro operativo auditable.'],
        ['title' => 'Cierres de turno lentos o con faltantes', 'detail' => 'Cada turno desglosa efectivo, tarjeta, transferencia, cheque y despachos a crédito, dejando constancia de diferencias y aprobaciones.'],
        ['title' => 'Facturación fiscal dispersa o manual', 'detail' => 'Genere comprobantes E31, E32 y notas E34 directamente desde la operación con validación de RNC y código QR verificable.'],
        ['title' => 'Falta de control sobre quién autoriza cambios', 'detail' => 'Asigne permisos individuales por empleado y consulte en la auditoría quién registró, modificó o anuló cada transacción.'],
        ['title' => 'Créditos despachados en cuadernos sueltos', 'detail' => 'Cada despacho a crédito queda vinculado al RNC del cliente y genera su cuenta por cobrar lista para seguimiento y abonos.'],
        ['title' => 'Dependencia de estar físicamente en la estación', 'detail' => 'Supervise múltiples estaciones, niveles de tanque y reportes gerenciales desde su celular, tableta o computadora con acceso 2FA.'],
    ],

    'steps' => [
        ['title' => 'Seleccione su plan ideal', 'detail' => 'Elija la licencia según su cantidad de estaciones, usuarios y volumen operativo, con precios transparentes en pesos dominicanos (RD$).'],
        ['title' => 'Complete su orden y valide el pago', 'detail' => 'Registre los datos de su empresa con consulta automática de RNC. Su entorno se activa de forma segura tras confirmar el pago.'],
        ['title' => 'Configure su pista y comience a vender', 'detail' => 'Defina tanques, mangueras, precios y permisos de su equipo para controlar ventas, caja y facturación desde el primer turno.'],
    ],

    'faqs' => [
        ['¿Qué necesito para empezar a usar GLP Control en mi estación?', 'Solo necesita conexión a internet, un navegador moderno (en PC, tableta, punto de venta o celular) y una licencia activa acorde al tamaño de su operación.'],
        ['¿El sistema incluye Facturación Electrónica (e-CF) para la DGII?', 'Sí. GLP Control integra emisión de comprobantes electrónicos E31 (Crédito Fiscal), E32 (Consumo) y E34 (Notas de Crédito), carga segura de certificado .p12 y código QR normativo. La empresa debe completar su certificación como emisor electrónico ante la DGII.'],
        ['¿Puedo administrar varias estaciones o sucursales con una misma cuenta?', 'Sí. Los planes Profesional y Corporativo permiten gestionar múltiples estaciones desde un mismo entorno empresarial, manteniendo inventarios, turnos y reportes organizados por localidad.'],
        ['¿Cómo evito que un operador vea reportes o modifique precios?', 'Mediante roles y permisos granulares. Usted decide exactamente qué módulos y acciones puede ejecutar cada usuario; lo no autorizado permanece oculto y bloqueado en el servidor.'],
        ['¿Cómo funciona la contratación y activación de la licencia?', 'Seleccione su plan en esta página, complete los datos fiscales de su empresa y realice el pago por transferencia bancaria o medio habilitado. Una vez verificado el pago, su cuenta administrativa queda activa.'],
        ['¿Tienen descuento por pago anual?', 'Sí. Al renovar o contratar en modalidad anual obtiene un 10% de ahorro frente al ciclo mensual, asegurando continuidad operativa por 365 días.'],
        ['¿Funciona en teléfonos móviles y tabletas en la pista?', 'Totalmente. La plataforma cuenta con diseño responsivo adaptable y soporte PWA (aplicación web instalable) optimizado para pantallas táctiles, móviles y escritorios.'],
        ['¿Qué sucede si mi estación necesita ayuda durante la puesta en marcha?', 'Todos los planes incluyen soporte comercial y manual de usuario detallado, y los planes superiores cuentan con atención prioritaria y acompañamiento en configuración.'],
    ],
];
