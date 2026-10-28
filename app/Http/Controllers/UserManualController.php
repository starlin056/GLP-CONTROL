<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class UserManualController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $modules = [
            [
                'id' => 'sales',
                'name' => 'Punto de Venta y Ventas',
                'icon' => 'sales',
                'badge' => 'Operativo',
                'badge_color' => 'emerald',
                'roles' => ['Cajero', 'Despachador', 'Supervisor', 'Administrador', 'Propietario'],
                'description' => 'Despacho de combustible por galones o monto, facturación fiscal, medios de pago y solicitudes de anulación.',
                'guides' => [
                    [
                        'title' => '¿Cómo registrar una venta por galones o pesos?',
                        'steps' => [
                            'Ingrese al módulo <b>Punto de Venta</b> desde el menú lateral.',
                            'Seleccione el <b>Dispensador</b> disponible en pista y el <b>Operador</b> a cargo del despacho.',
                            'Elija la modalidad de venta: <b>Por monto en RD$</b> o <b>Por volumen en galones</b>.',
                            'Escriba la cantidad. El sistema calculará automáticamente el subtotal, impuestos aplicables, total a cobrar y costo promedio.',
                            'Seleccione el <b>Método de pago</b> (Efectivo, Tarjeta, Transferencia, BonoGas o Cheque).',
                            'Haga clic en <b>Registrar venta</b> para guardar la transacción, descontar el inventario del tanque de forma automática y emitir la factura.',
                        ],
                        'tip' => 'Para transferencias bancarias o cheques, es obligatorio ingresar el número de comprobante o referencia bancaria para su posterior cuadre de caja.',
                    ],
                    [
                        'title' => '¿Cómo consultar un RNC o Cédula con comprobante fiscal?',
                        'steps' => [
                            'En el formulario de venta, seleccione el tipo de comprobante (E31 Crédito Fiscal, E32 Consumidor Final, B15 Gubernamental, etc.).',
                            'En el campo <b>RNC o Cédula</b>, escriba los 9 u 11 dígitos del cliente.',
                            'El sistema consultará en tiempo real el padrón oficial de la DGII y completará la razón social, nombre comercial y estado del contribuyente.',
                            'Si el cliente ya fue verificado previamente, los datos se cargarán al instante desde la memoria de la empresa.',
                        ],
                        'tip' => 'Las facturas con crédito fiscal (E31) o gubernamental (B15/E45) exigen un RNC válido y activo ante la DGII.',
                    ],
                    [
                        'title' => '¿Cómo solicitar la anulación de una venta errónea?',
                        'steps' => [
                            'Localice la venta en el listado de ventas recientes o abra su comprobante.',
                            'Haga clic en el botón <b>Solicitar anulación</b>.',
                            'Escriba una justificación clara del motivo (ej. error en monto ingresado por el despachador).',
                            'La venta pasará a estado <i>Pendiente de anulación</i> hasta que un Supervisor o Administrador la apruebe desde <b>Control de facturas</b>.',
                            'Una vez aprobada, el sistema revertirá el inventario al tanque y descontará el monto de la caja sin borrar el registro histórico de la venta.',
                        ],
                        'tip' => 'Por seguridad y trazabilidad contable, ninguna venta se elimina físicamente de la base de datos.',
                    ],
                ],
            ],
            [
                'id' => 'cash',
                'name' => 'Turnos y Cuadre de Caja',
                'icon' => 'cash',
                'badge' => 'Caja',
                'badge_color' => 'blue',
                'roles' => ['Cajero', 'Supervisor', 'Administrador'],
                'description' => 'Control de turnos, apertura con fondo y totalizadores, movimientos de efectivo, arqueo y cierre conciliado.',
                'guides' => [
                    [
                        'title' => '¿Cómo abrir un turno de caja?',
                        'steps' => [
                            'Acceda a <b>Turnos y caja</b> en el menú principal.',
                            'Haga clic en <b>Abrir turno</b>.',
                            'Ingrese el <b>Fondo inicial</b> en efectivo contado para cambio o devoluciones.',
                            'Registre las lecturas de los <b>Totalizadores iniciales</b> de cada dispensador de la estación.',
                            'Agregue notas u observaciones si hubo alguna novedad con los equipos y confirme la apertura.',
                        ],
                        'tip' => 'Solo puede existir un turno abierto simultáneamente por estación para garantizar la integridad contable.',
                    ],
                    [
                        'title' => '¿Cómo registrar ingresos o egresos manuales de caja?',
                        'steps' => [
                            'Dentro del turno activo en <b>Turnos y caja</b>, ubique la sección <i>Movimientos manuales de efectivo</i>.',
                            'Seleccione si es un <b>Ingreso</b> (ej. reposición de cambio) o un <b>Egreso</b> (ej. pago de suministros menores o retiro parcial de seguridad).',
                            'Escriba el monto exacto en pesos dominicanos (DOP).',
                            'Describa claramente el concepto del movimiento y guarde el registro.',
                        ],
                        'tip' => 'Los retiros parciales de seguridad durante el turno reducen el efectivo en caja y evitan diferencias al momento del cuadre final.',
                    ],
                    [
                        'title' => '¿Cómo enviar el turno a cierre y conciliar diferencias?',
                        'steps' => [
                            'Al finalizar el horario de trabajo, haga clic en <b>Enviar cuadre para aprobación</b>.',
                            'Cuente minuciosamente todo el efectivo en caja y digite el valor exacto en <i>Efectivo contado</i>.',
                            'Digite las lecturas finales de los totalizadores de cada dispensador.',
                            'El sistema comparará las ventas registradas contra el efectivo contado y los galones despachados contra los totalizadores.',
                            'Si existe sobrante o faltante, justifíquelo en el campo de observaciones y envíe el cuadre.',
                            'Un usuario administrador o supervisor revisará las cifras y aprobará el cierre definitivo.',
                        ],
                        'tip' => 'Una vez aprobado el cierre, puede descargar el informe en PDF oficial con desglose por método de pago para los archivos contables.',
                    ],
                ],
            ],
            [
                'id' => 'inventory',
                'name' => 'Inventario y Tanques',
                'icon' => 'tank',
                'badge' => 'Control',
                'badge_color' => 'indigo',
                'roles' => ['Encargado de inventario', 'Supervisor', 'Administrador', 'Propietario'],
                'description' => 'Medición física de tanques, libro teórico de movimientos, punto de reorden, capacidad operativa y ajustes.',
                'guides' => [
                    [
                        'title' => '¿Cómo registrar una lectura física del tanque de GLP?',
                        'steps' => [
                            'Diríjase a <b>Inventario y tanques</b>.',
                            'En el panel de lecturas, seleccione el tanque correspondiente.',
                            'Digite los galones leídos en la vara o indicador de nivel, el porcentaje de capacidad y la temperatura observada.',
                            'Agregue cualquier comentario relevante sobre la medición física y presione <b>Registrar lectura</b>.',
                            'El sistema registrará la lectura como evidencia y calculará la diferencia de conciliación contra el libro teórico.',
                        ],
                        'tip' => 'Una lectura física no altera automáticamente el inventario contable; si existe una discrepancia justificada, debe aplicarse un ajuste autorizado.',
                    ],
                    [
                        'title' => '¿Cómo configurar la reserva mínima y el punto de reorden?',
                        'steps' => [
                            'En la pantalla de <b>Inventario y tanques</b>, haga clic en <b>Configuración de capacidad y reserva</b>.',
                            'Establezca la <b>Capacidad operativa</b> (límite máximo seguro de llenado, usualmente 85% por normas de seguridad de GLP).',
                            'Defina la <b>Reserva mínima</b> de seguridad en galones.',
                            'Guarde los cambios. Cuando el inventario descienda de estos umbrales, el sistema emitirá alertas automáticas en el panel y en la campanita de notificaciones.',
                        ],
                        'tip' => 'El punto de reorden automático ayuda a programar las compras con tiempo suficiente antes de agotar la reserva operativa.',
                    ],
                ],
            ],
            [
                'id' => 'dispensers',
                'name' => 'Dispensadores y Precios',
                'icon' => 'dispenser',
                'badge' => 'Equipos',
                'badge_color' => 'amber',
                'roles' => ['Supervisor', 'Administrador', 'Propietario'],
                'description' => 'Configuración de dispensadores, calibración de mangueras, totalizadores acumulados y actualización del precio oficial.',
                'guides' => [
                    [
                        'title' => '¿Cómo actualizar el precio vigente del galón de GLP?',
                        'steps' => [
                            'Entre a <b>Dispensadores</b> en el menú principal.',
                            'En la parte superior, haga clic en <b>Actualizar precio del GLP</b>.',
                            'Digite el nuevo precio por galón en pesos dominicanos (DOP) según la resolución semanal del Ministerio de Industria y Comercio (MICM).',
                            'Presione <b>Guardar precio</b>. Todas las nuevas ventas en pista calcularán el valor a partir del nuevo precio inmediatamente.',
                        ],
                        'tip' => 'Las ventas anteriores a la actualización conservarán el precio histórico al que fueron facturadas.',
                    ],
                    [
                        'title' => '¿Cómo supervisar los totalizadores de los dispensadores?',
                        'steps' => [
                            'En la lista de <b>Dispensadores</b>, consulte el totalizador acumulado en galones de cada equipo.',
                            'El sistema cuenta con validación de seguridad: un totalizador nunca puede reducirse en una edición regular.',
                            'Si un equipo está en mantenimiento o calibración técnica, puede marcarse como <i>Inactivo</i> temporalmente para evitar que reciba ventas.',
                        ],
                        'tip' => 'Las lecturas de totalizador al abrir y cerrar turnos garantizan que ningún galón salga de la estación sin quedar registrado.',
                    ],
                ],
            ],
            [
                'id' => 'purchases',
                'name' => 'Compras y Proveedores',
                'icon' => 'purchase',
                'badge' => 'Abastecimiento',
                'badge_color' => 'teal',
                'roles' => ['Encargado de inventario', 'Supervisor', 'Administrador'],
                'description' => 'Recepción de camiones cisterna, control de precintos y lecturas, aprobación con doble control y costo promedio.',
                'guides' => [
                    [
                        'title' => '¿Cómo registrar una compra de GLP a granel?',
                        'steps' => [
                            'Vaya a <b>Compras</b> y haga clic en <b>Registrar compra</b>.',
                            'Seleccione el <b>Proveedor</b> de gas mayorista e indique el número de factura o conduce.',
                            'Digite los galones ordenados, facturados y recibidos, junto con el costo total y el costo por galón.',
                            'Llene los datos del camión cisterna: placa del cabezal, placa del tanque, nombre del chofer, precintos/sellos y lecturas antes y después de la descarga.',
                            'Adjunte el albarán o factura escaneada (PDF o imagen).',
                            'Presione <b>Guardar como borrador</b>.',
                        ],
                        'tip' => 'La compra permanece en borrador hasta su aprobación final; solo al aprobarse se incrementa el inventario del tanque y se actualiza el costo promedio ponderado.',
                    ],
                    [
                        'title' => '¿Cómo aprobar una compra en borrador?',
                        'steps' => [
                            'Un usuario con permiso de aprobación abre la compra en estado borrador.',
                            'Verifica la capacidad disponible del tanque destino para evitar derrames o sobrellenados.',
                            'Revisa el documento adjunto y los datos de recepción física.',
                            'Hace clic en <b>Aprobar compra</b>. El sistema ejecutará una transacción atómica que acredita los galones al tanque e integra el costo contable.',
                        ],
                        'tip' => 'Por segregación de funciones, se recomienda que quien recibe el combustible no sea el mismo que apruebe la compra.',
                    ],
                ],
            ],
            [
                'id' => 'fiscal',
                'name' => 'Facturación Fiscal y DGII',
                'icon' => 'invoice-control',
                'badge' => 'Fiscal',
                'badge_color' => 'blue',
                'roles' => ['Contador', 'Administrador', 'Propietario'],
                'description' => 'Configuración de datos legales, rangos de NCF, comprobantes electrónicos e-CF, plantillas y verificación QR.',
                'guides' => [
                    [
                        'title' => '¿Cómo registrar un rango de comprobantes fiscales (NCF)?',
                        'steps' => [
                            'Acceda a <b>Empresa</b> y navegue a la pestaña <b>Autorizaciones fiscales</b>.',
                            'Haga clic en <b>Nueva autorización</b>.',
                            'Seleccione el tipo de comprobante (E31, E32, B15, etc.).',
                            'Digite el prefijo de la serie, el número inicial, el número final y la fecha de vencimiento autorizada por la DGII.',
                            'El sistema irá consumiendo secuencialmente cada número y alertará cuando la serie esté próxima a agotarse o vencer.',
                        ],
                        'tip' => 'Cada factura emitida genera un código QR público y una firma HMAC con la que cualquier cliente o inspector puede verificar la validez del comprobante.',
                    ],
                    [
                        'title' => '¿Cómo personalizar la plantilla de facturación?',
                        'steps' => [
                            'En <b>Empresa</b>, seleccione la pestaña <b>Plantillas de factura</b>.',
                            'Elija el formato requerido: <b>Ticket térmico de 80 mm</b> (recomendado para pista de GLP), <b>Carta</b> o <b>A4</b>.',
                            'Configure el color principal de la marca, el encabezado, el pie de página con agradecimiento y el desglose de ITBIS.',
                            'Cargue el logo oficial de su empresa en formato PNG/JPG para que aparezca en el comprobante impreso.',
                        ],
                        'tip' => 'Las facturas ya emitidas guardan una instantánea de la plantilla vigente al momento de su impresión, preservando su validez histórica.',
                    ],
                ],
            ],
            [
                'id' => 'maintenance',
                'name' => 'Mantenimiento Preventivo',
                'icon' => 'maintenance',
                'badge' => 'Seguridad',
                'badge_color' => 'orange',
                'roles' => ['Encargado de inventario', 'Supervisor', 'Administrador'],
                'description' => 'Programa de inspecciones técnicas, pruebas hidrostáticas, calibración de válvulas y dispensadores con recurrencia.',
                'guides' => [
                    [
                        'title' => '¿Cómo programar una tarea de mantenimiento o calibración?',
                        'steps' => [
                            'Entre a <b>Mantenimiento</b> en el menú lateral.',
                            'Haga clic en <b>Nueva tarea</b>.',
                            'Seleccione el activo correspondiente (tanque, dispensador, manguera, válvula de seguridad o compresor).',
                            'Defina el tipo (Preventivo, Correctivo, Calibración o Certificación oficial), la prioridad y la fecha programada.',
                            'Asigne el responsable interno o técnico externo y guarde la tarea.',
                        ],
                        'tip' => 'Si activa la opción de recurrencia (ej. cada 90 o 365 días), al completar la tarea el sistema generará automáticamente la siguiente cita técnica.',
                    ],
                    [
                        'title' => '¿Cómo dar por completada una tarea técnica?',
                        'steps' => [
                            'Abra la tarea en la agenda de mantenimiento.',
                            'Haga clic en <b>Completar tarea</b>.',
                            'Registre los costos reales de repuestos y mano de obra, observaciones del técnico y adjunte el certificado o informe en PDF si existe.',
                            'El historial de mantenimiento del activo quedará permanentemente archivado para inspecciones de las autoridades.',
                        ],
                        'tip' => 'La campanita de la barra superior avisa con días de anticipación cuando hay tareas técnicas próximas a vencer.',
                    ],
                ],
            ],
            [
                'id' => 'reports',
                'name' => 'Reportes y Auditoría',
                'icon' => 'report',
                'badge' => 'Analítica',
                'badge_color' => 'purple',
                'roles' => ['Contador', 'Auditor', 'Administrador', 'Propietario'],
                'description' => 'Márgenes de beneficio, productividad por turno y dispensador, balance de pérdidas y trazabilidad completa.',
                'guides' => [
                    [
                        'title' => '¿Cómo consultar los reportes ejecutivos de la estación?',
                        'steps' => [
                            'Vaya a <b>Reportes</b>.',
                            'Seleccione el período de análisis deseado (Hoy, Últimos 7 días, Mes actual o Rango personalizado).',
                            'Consulte los paneles de: Total facturado en pesos, Galones despachados, Margen bruto, Productividad por dispensador y conciliación de galones.',
                            'Revise las señales de alerta técnica o discrepancias entre el efectivo cobrado y el combustible despachado.',
                        ],
                        'tip' => 'El reporte consolida automáticamente los turnos cerrados y las ventas individuales de cada operador.',
                    ],
                    [
                        'title' => '¿Cómo utilizar el módulo de Auditoría para trazabilidad?',
                        'steps' => [
                            'Acceda a <b>Auditoría</b> en el menú.',
                            'Filtre por fecha, usuario, módulo o tipo de acción (creación, edición, anulación, inicio de sesión, etc.).',
                            'Haga clic sobre cualquier registro para ver los metadatos detallados: IP de origen, navegador y valores antes/después del cambio.',
                            'El sistema cuenta con cadena criptográfica HMAC; cualquier alteración directa en la base de datos es detectada automáticamente.',
                        ],
                        'tip' => 'La auditoría es de solo lectura y no puede ser manipulada ni desactivada por ningún usuario de empresa.',
                    ],
                ],
            ],
            [
                'id' => 'security',
                'name' => 'Usuarios, Roles y Seguridad',
                'icon' => 'profile',
                'badge' => 'Seguridad',
                'badge_color' => 'slate',
                'roles' => ['Administrador', 'Propietario', 'Master'],
                'description' => 'Administración de usuarios, asientos de licencia, asignación de permisos, contraseñas seguras y 2FA/MFA.',
                'guides' => [
                    [
                        'title' => '¿Cómo crear un nuevo usuario y asignarle su rol?',
                        'steps' => [
                            'Diríjase a <b>Usuarios</b>.',
                            'Compruebe la cantidad de asientos disponibles en su licencia de GLP Control.',
                            'Haga clic en <b>Nuevo usuario</b> e ingrese nombre completo, correo institucional y estación de trabajo.',
                            'Seleccione el rol correspondiente (Cajero, Despachador, Supervisor, Inventario, Contador o Administrador).',
                            'Presione <b>Guardar usuario</b>. El sistema creará una contraseña temporal segura que se mostrará una sola vez.',
                            'Copie la clave temporal y entréguesela al colaborador de forma privada; al ingresar por primera vez el sistema le exigirá crear una contraseña propia.',
                        ],
                        'tip' => 'Si desactiva un usuario que ya no labora en la estación, su asiento en la licencia quedará liberado automáticamente para asignar a otra persona.',
                    ],
                    [
                        'title' => '¿Cómo activar la autenticación de dos factores (MFA / 2FA)?',
                        'steps' => [
                            'Los roles con privilegios administrativos tienen 2FA obligatorio por políticas de seguridad.',
                            'Al acceder a la pantalla de configuración de MFA, escanee el código QR con su aplicación autenticadora (Google Authenticator, Microsoft Authenticator o Authy).',
                            'Digite el código de 6 dígitos generado en su teléfono móvil para confirmar la vinculación.',
                            'Guarde los códigos de recuperación de emergencia en un lugar seguro.',
                        ],
                        'tip' => 'El código de 6 dígitos previene accesos no autorizados aun si su contraseña llega a verse comprometida.',
                    ],
                ],
            ],
        ];

        if ($user->is_master) {
            $modules[] = [
                'id' => 'master',
                'name' => 'Administración Global Master',
                'icon' => 'company',
                'badge' => 'SaaS Master',
                'badge_color' => 'amber',
                'roles' => ['Master'],
                'description' => 'Control global de clientes, licencias, planes comerciales en RD$, pasarelas y auditoría global.',
                'guides' => [
                    [
                        'title' => '¿Cómo dar de alta una nueva empresa y su licencia?',
                        'steps' => [
                            'En el menú Master, entre a <b>Empresas</b> y seleccione <b>Crear empresa</b>.',
                            'Complete razón social, RNC, nombre comercial y cree su primera estación de GLP.',
                            'Defina la vigencia de la licencia (fechas de inicio y fin) y el número máximo de usuarios permitidos.',
                            'Registre los datos del usuario Propietario o Administrador inicial.',
                            'Copie la contraseña temporal mostrada y entréguesela al cliente.',
                        ],
                        'tip' => 'La creación se ejecuta en una sola transacción segura que aprovisiona empresa, estación, licencia y credenciales.',
                    ],
                    [
                        'title' => '¿Cómo aprobar un pago por transferencia y activar una licencia?',
                        'steps' => [
                            'Abra <b>Pagos y órdenes</b> y ubique la orden en estado <i>En revisión</i>.',
                            'Abra el comprobante privado adjuntado por el cliente.',
                            'Verifique en la cuenta bancaria de la empresa el monto exacto, la referencia y la fecha.',
                            'Confirme con su contraseña Master y presione <b>Aprobar y activar</b>.',
                            'El sistema creará o renovará la licencia del cliente de forma automática e idempotente.',
                        ],
                        'tip' => 'Aprobar dos veces el mismo comprobante no duplicará la licencia gracias a los mecanismos de idempotencia implementados.',
                    ],
                ],
            ];
        }

        return view('manual.index', [
            'user' => $user,
            'modules' => $modules,
        ]);
    }
}
