# GLP Control — documentación funcional y técnica

**Versión documentada:** 29 de julio de 2026  
**Framework:** Laravel 12.64  
**Estado:** implementación funcional validada en entorno local XAMPP  
**Base de datos local:** MySQL, esquema `glp_control`

## 1. Propósito

GLP Control es una plataforma web multiempresa para estaciones de gas licuado de petróleo. Centraliza:

- ventas, facturas y verificación mediante QR;
- inventario teórico, lecturas físicas, compras y ajustes;
- dispensadores, precios y totalizadores;
- apertura, conciliación y cierre de caja;
- proveedores, documentos y aprobaciones;
- mantenimiento preventivo y alertas;
- empresas, estaciones, usuarios, roles y permisos;
- licencias por empresa y límite de usuarios;
- planes comerciales, órdenes y pagos;
- auditoría global y por empresa.

La cuenta **Master** administra el producto vendido, mientras que cada empresa opera únicamente sus propios datos.

## 2. Tipos de acceso

### Usuario Master

Es una cuenta global sin empresa ni estación asignada. Puede:

- administrar empresas y su estado;
- crear licencias y modificar límites o vigencia;
- crear usuarios de cualquier empresa;
- administrar planes comerciales;
- revisar transferencias y activar contrataciones;
- crear, editar, activar, desactivar o eliminar roles permitidos;
- consultar auditoría global;
- registrar reembolsos, reversos y contracargos.

Las rutas `/master/*` están protegidas por autenticación, cuenta activa, cambio obligatorio de contraseña y middleware `master`.

### Usuario de empresa

Pertenece a una empresa, estación y rol. Para acceder necesita simultáneamente:

1. usuario activo;
2. empresa activa;
3. licencia activa y vigente de la misma empresa;
4. asignación de asiento de licencia activa;
5. rol activo con el permiso requerido.

Los datos se limitan por `company_id` y `station_id`. Un usuario no puede operar sobre otra empresa.

## 3. Arquitectura

```text
Navegador
   ↓
Rutas web + CSRF + límites de solicitudes
   ↓
Middleware de acceso, licencia, empresa y permisos
   ↓
Controladores y validación
   ↓
Servicios de negocio + transacciones + idempotencia
   ↓
Modelos Eloquent
   ↓
MySQL y almacenamiento privado
```

### Stack

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.2+, Laravel 12 |
| Base de datos | MySQL |
| Interfaz | Blade y Tailwind CSS 4 |
| Activos | Vite 7 |
| ORM | Eloquent |
| Autenticación | Sesiones web de Laravel |
| Sesiones, caché y cola | Base de datos |
| QR | `endroid/qr-code` |
| Pruebas | PHPUnit 11 |
| Entorno actual | Windows, Apache y XAMPP |

### Directorios importantes

| Ruta | Responsabilidad |
|---|---|
| `app/Http/Controllers` | Entradas web, validación y autorización. |
| `app/Http/Controllers/Master` | Administración global exclusiva de Master. |
| `app/Http/Middleware` | Acceso activo, Master, tenant, contraseña y cabeceras. |
| `app/Models` | Entidades y relaciones de datos. |
| `app/Services` | Reglas transaccionales de negocio. |
| `app/Services/Payments` | Checkout, pasarelas, activación e incidencias. |
| `database/migrations` | Esquema versionado. |
| `resources/views` | Pantallas Blade y errores personalizados. |
| `routes/web.php` | Rutas públicas, autenticadas, Master y tenant. |
| `storage/app/private` | Logos, comprobantes y adjuntos privados. |
| `tests/Feature` | Pruebas de los flujos críticos. |

## 4. Autenticación y contraseñas

### Rutas

- `/login`: acceso de usuarios de empresa.
- `/master/login`: acceso visual específico para Master.
- `/forgot-password`: solicitud de recuperación.
- `/reset-password/{token}`: cambio mediante enlace válido.
- `/change-password`: cambio obligatorio del primer acceso.

### Contraseña temporal

Al crear o restablecer un usuario se genera una contraseña temporal aleatoria. Se muestra una sola vez y se marca `must_change_password=true`. Antes de entrar al sistema, el usuario debe crear una contraseña propia.

Requisitos:

- mínimo 10 caracteres;
- letras mayúsculas y minúsculas;
- números;
- símbolos;
- sin espacios;
- máximo 128 caracteres.

Las pantallas incluyen indicador de requisitos y visor para mostrar u ocultar la contraseña.

Al cambiar o restablecer una contraseña se invalidan las demás sesiones del usuario. La respuesta de recuperación no revela si el correo está registrado.

## 5. Roles, módulos y permisos

Los módulos y permisos están almacenados en `system_modules`, `permissions`, `roles` y la tabla pivote de roles/permisos. La navegación también consulta permisos; ocultar el menú no sustituye la autorización de la ruta.

### Módulos configurables

- Panel principal.
- Punto de venta.
- Inventario y tanques.
- Dispensadores.
- Compras.
- Proveedores.
- Turnos y caja.
- Control de facturas.
- Reportes.
- Mantenimiento.
- Empresa.
- Usuarios.
- Mi perfil.
- Auditoría.

Cada módulo contiene acciones específicas, por ejemplo `view`, `create`, `approve`, `manage`, `update`, `activate` o `reset_password`.

### Administración de roles

Desde `/master/roles` se puede:

- crear un rol y seleccionar permisos por módulo;
- editar su nombre, descripción y matriz de permisos;
- desactivar o reactivar el rol;
- eliminar un rol personalizado que no tenga usuarios;
- conservar roles del sistema: no se eliminan, pero pueden desactivarse.

Al desactivar un rol se invalidan las sesiones de los usuarios afectados. Un módulo sin permiso no aparece y su URL directa devuelve acceso denegado.

### Roles base

| Rol | Alcance habitual |
|---|---|
| Propietario | Control completo de su empresa. |
| Administrador | Administración completa de la empresa. |
| Supervisor | Operación, cierres, compras y aprobaciones. |
| Cajero | Ventas y caja de su turno. |
| Despachador | Operación de dispensadores. |
| Inventario | Existencias, compras, proveedores y mantenimiento. |
| Contador | Compras, caja, consultas y reportes. |
| Auditor | Consulta y trazabilidad sin operación general. |

Los permisos finales siempre son los seleccionados en el rol de base de datos.

## 6. Licencias

Una licencia pertenece a una empresa y define:

- fecha inicial y final;
- estado: `scheduled`, `active`, `suspended`, `expired` o `revoked`;
- máximo de usuarios;
- máximo de estaciones;
- plan, orden y pago de origen cuando proviene del checkout;
- notas y usuario Master creador.

Cada usuario de empresa ocupa un asiento en `license_assignments`. Crear o reactivar un usuario falla si la licencia alcanzó su límite. Desactivar un usuario revoca su asiento e invalida sus sesiones.

Suspender, revocar o vencer una licencia bloquea el acceso de los usuarios sin borrar información. La cuenta Master no consume licencia.

## 7. Módulo Master

### Panel general

Muestra empresas totales y activas, usuarios licenciados, licencias vigentes y licencias próximas a vencer.

### Empresas

Permite crear en una transacción:

1. empresa;
2. estación inicial;
3. licencia;
4. usuario propietario o administrador;
5. asiento de licencia.

También permite suspender o reactivar la empresa. La suspensión invalida las sesiones de sus usuarios.

### Licencias

Permite crear y editar vigencia, límite de usuarios, estado y notas. No permite reducir el límite por debajo de los asientos ocupados ni trasladar la licencia a otra empresa.

### Usuarios globales

Permite filtrar por empresa, crear, editar, activar, desactivar y restablecer contraseñas. Un usuario no se traslada entre empresas; se crea una cuenta nueva para preservar la separación de datos.

### Planes comerciales

Permite editar código, nombre, precio en DOP, duración, usuarios, estaciones, características, orden, plan destacado y estado público. Al crear una orden se guarda una instantánea del plan; cambiar el plan después no cambia el precio contratado.

### Pagos y órdenes

Incluye indicadores, filtros, configuración bancaria, estado de afiliación CardNET, revisión de comprobantes y trazabilidad de eventos.

### Auditoría global

Registra actor, acción, módulo, entidad, empresa, estación, IP, agente de usuario y metadatos relevantes.

## 8. Sitio público y contratación

La raíz `/` es una página única con descripción del producto, servicios, ventajas, limitaciones, preguntas y planes en pesos dominicanos. Los planes activos se obtienen de la base de datos; existe configuración de respaldo para una instalación sin migrar.

### Checkout

1. El cliente selecciona un plan activo.
2. Registra responsable, correo, empresa, RNC opcional y estación.
3. El servidor toma el precio real; cualquier precio enviado por el navegador se ignora.
4. Se crea una orden con UUID, token público de 64 caracteres, instantánea del plan y vencimiento.
5. El cliente recibe una URL privada de seguimiento.

### Transferencia bancaria

- Configurable por Master.
- Número de cuenta e identificación cifrados en base de datos.
- Comprobantes PDF/JPG/PNG de hasta 10 MB en almacenamiento privado.
- Detección de comprobante duplicado por SHA-256 y referencia bancaria.
- Monto, banco, titular, fecha y referencia obligatorios.
- Una orden no acepta dos comprobantes pendientes simultáneamente.

Al aprobar, el sistema valida el monto exacto y crea de forma idempotente empresa, estación, licencia, administrador y asiento. Aprobar nuevamente no duplica la licencia.

Al rechazar, el cliente puede consultar el motivo y enviar un comprobante corregido mientras la orden siga vigente.

### Estados principales de orden

| Estado | Significado |
|---|---|
| `pending_payment` | Creada, sin comprobante. |
| `pending_review` | Comprobante recibido. |
| `payment_rejected` | Requiere corrección. |
| `activated` | Pago aprobado y licencia creada. |
| `expired` | Venció sin completar el pago. |
| `refunded` | Reembolso registrado. |
| `disputed` | Contracargo registrado. |
| `reversed` | Pago reversado. |

### Incidencias financieras

Master confirma su contraseña y registra reembolso, contracargo o reverso con referencia y motivo. El pago y la orden cambian de estado, la licencia queda suspendida y se conserva toda la información de la empresa. Registrar la incidencia no mueve dinero en el banco; documenta una operación ya confirmada externamente.

### CardNET

Existe una abstracción de pasarela, pero CardNET permanece oculto y bloqueado hasta que:

- la afiliación comercial esté aprobada;
- existan credenciales del comercio;
- se implemente un cliente certificado que cumpla `CardNetCertifiedClient`;
- se registren firma, webhook e idempotencia según el paquete técnico oficial;
- se completen pruebas y certificación.

Activar variables por error no habilita CardNET si el cliente certificado no está instalado. Nunca se deben guardar PAN ni CVV.

## 9. Módulos operativos de empresa

### Panel principal

Resume estación, tanque principal, última lectura, inventario teórico, ventas del día y monto vendido.

### Inventario y tanques

- Lecturas físicas con galones, porcentaje, temperatura y observación.
- Inventario teórico basado en movimientos.
- Reserva mínima y punto de pedido automático.
- Capacidad nominal y operativa con límites de seguridad.
- Ajustes autorizados y conciliación físico/teórico.
- Alertas de inventario bajo y crítico idempotentes.

Una lectura física no altera el libro de inventario; el ajuste autorizado genera el movimiento correspondiente.

### Compras

- Compra en borrador, aprobada o rechazada.
- Proveedor, factura, galones ordenados/facturados/recibidos y costos.
- Datos del camión, conductor, sello y lecturas antes/después.
- Documentos privados con hash SHA-256.
- Validación de capacidad antes de aprobar.
- Entrada de inventario y actualización del costo promedio una sola vez.

### Proveedores

CRUD lógico con datos fiscales, contacto, dirección, búsqueda y activación/desactivación.

### Dispensadores

Administra código, tanque, marca, modelo, serie, mangueras, totalizador, calibración, estado y precio por galón.

### Ventas y facturas

- Venta por galones o monto.
- Operador, cajero, dispensador, turno, tanque y método de pago.
- Cálculo de subtotal, impuestos, total, cambio y costo.
- Salida idempotente de inventario y movimiento de caja.
- NCF desde autorización fiscal activa.
- Token público, firma HMAC y QR de verificación.
- Instantánea de la plantilla para preservar el formato histórico.

### Turnos y caja

- Apertura con fondo y totalizadores iniciales.
- Ingresos y egresos manuales.
- Ventas en efectivo, tarjeta o transferencia.
- Solicitud de cierre con efectivo contado y totalizadores finales.
- Diferencias de efectivo y galones.
- Aprobación final administrativa.
- Un solo turno abierto por estación.

### Anulación de ventas

No elimina la venta. Requiere autorización directa o solicitud del cajero. Crea movimientos compensatorios de inventario y caja, anula la factura y conserva motivo, actor y fecha.

### Empresa y facturación

- Datos legales y comerciales.
- Logo privado.
- Autorizaciones fiscales, rangos, consumo y vencimiento.
- Plantillas A4, Letter y láser 80 mm.
- Colores, pie, QR y desglose de impuestos.

El QR interno y el NCF configurado no sustituyen una integración oficial de e-CF/DGII cuando la normativa la requiera.

### Mantenimiento

- Tareas preventivas, correctivas, inspecciones, calibraciones y certificaciones.
- Activo relacionado, prioridad, responsable, fechas, costos y adjunto.
- Estados programado, en ejecución, completado o cancelado.
- Recurrencia automática sin borrar historial.
- Recordatorios para tareas vencidas, del día y próximas.

### Reportes

Combina ventas, compras, margen operativo, productividad, pérdidas, caja, inventario, dispensadores y señales de mantenimiento para el período permitido.

### Auditoría y notificaciones

Las operaciones críticas se registran en auditoría. Las alertas internas se guardan en base de datos y pueden marcarse individualmente o en conjunto como leídas.

## 10. Modelo de datos por dominio

### Acceso y licencias

`users`, `roles`, `permissions`, `system_modules`, tablas pivote, `licenses`, `license_assignments`, `sessions`, `password_reset_tokens`.

### Organización

`companies`, `stations`, `tanks`, `dispensers`.

### Inventario y compras

`tank_readings`, `inventory_movements`, `inventory_adjustments`, `inventory_purchases`, `inventory_alerts`, `suppliers`, `purchase_documents`.

### Ventas, caja y fiscalidad

`sales`, `cash_shifts`, `cash_movements`, `dispenser_shift_readings`, `sale_void_requests`, `fiscal_authorizations`, `invoice_templates`, `invoices`.

### Mantenimiento y control

`maintenance_tasks`, `maintenance_reminders`, `notifications`, `audit_logs`.

### Comercial y pagos

`commercial_plans`, `checkout_orders`, `payments`, `bank_transfer_submissions`, `payment_events`, `payment_settings`.

### Infraestructura Laravel

`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`.

## 11. Seguridad

Implementado:

- hash seguro de contraseñas;
- cambio obligatorio de credenciales temporales;
- invalidación de sesiones al cambiar contraseña o suspender acceso;
- CSRF en formularios;
- regeneración de sesión al iniciar;
- sesiones cifradas;
- permisos por acción y protección de URL directa;
- separación por empresa y estación;
- confirmación de contraseña Master en operaciones financieras;
- límites para login, checkout, acciones críticas y verificaciones públicas;
- transacciones y bloqueos de fila;
- claves de idempotencia y restricciones únicas;
- archivos privados y validación de tipo/tamaño;
- hashes SHA-256 para comprobantes y documentos;
- cifrado de cuenta bancaria e identificación;
- auditoría de acciones sensibles;
- páginas personalizadas 403, 404, 419, 429, 500 y 503;
- CSP, `X-Frame-Options: DENY`, `nosniff`, política de referencia y permisos;
- HSTS en HTTPS de producción.

Producción debe usar HTTPS, cookies seguras, debug desactivado, usuario MySQL con privilegios mínimos, respaldos cifrados y rotación de secretos.

## 12. Procesos programados y cola

Ejecutados cada hora con protección `withoutOverlapping`:

| Comando | Función |
|---|---|
| `maintenance:reminders` | Recordatorios de mantenimiento. |
| `inventory:alerts` | Alertas de inventario bajo/crítico. |
| `payments:expire-orders` | Vencimiento de órdenes impagas. |

El servidor debe ejecutar `php artisan schedule:run` cada minuto. Si la cola es `database`, mantener `php artisan queue:work` para correos comerciales encolados.

## 13. Correo

El modo `MAIL_MAILER=log` no entrega mensajes: los escribe en los logs. Para recuperación de contraseña y notificaciones reales se necesita SMTP o proveedor transaccional, remitente válido y configuración SPF, DKIM y DMARC.

El panel Master de pagos muestra diagnóstico del mailer, estado comercial y driver de cola.

## 14. Pruebas y validación

Comandos:

```powershell
C:\xampp\php\php.exe artisan test
npm audit --omit=dev
npm run build
C:\xampp\php\php.exe artisan migrate:status
C:\xampp\php\php.exe artisan schedule:list
```

Validación vigente:

- 32 pruebas aprobadas;
- 224 aserciones;
- compilación Vite correcta;
- cero vulnerabilidades npm detectadas;
- dependencias PHP consultadas sin avisos conocidos;
- vistas Blade compiladas;
- pruebas visuales en escritorio y móvil sin desbordamiento horizontal ni errores de consola.

La cobertura incluye acceso Master, permisos, licencia vencida, primer cambio de contraseña, recuperación, roles, errores, landing, compras, inventario, caja, ventas, anulaciones, facturas/QR, mantenimiento, reportes, checkout, transferencia, activación, cifrado bancario y cabeceras.

## 15. Estado y límites externos

El código funcional está implementado. Requieren información o autorización externa:

1. datos bancarios reales para publicar instrucciones completas;
2. proveedor y credenciales de correo;
3. dominio, HTTPS y configuración del servidor productivo;
4. afiliación, documentación y certificación CardNET;
5. validación fiscal y contable aplicable en República Dominicana;
6. política de respaldo, retención y restauración del cliente.

## 16. Documentos relacionados

- [MANUAL_USUARIO.md](MANUAL_USUARIO.md): procedimientos de uso.
- [INSTALACION_Y_OPERACION.md](INSTALACION_Y_OPERACION.md): instalación y administración técnica.
- [PAGOS_PRODUCCION.md](PAGOS_PRODUCCION.md): pagos, correo y CardNET.
- [.env.example](.env.example): catálogo de variables sin secretos.
