# Entitlements, clientes, cotizaciones y cuentas por cobrar

Este documento describe el comportamiento que el código aplica hoy. No promete contabilidad de partida doble ni límites de terminales de punto de venta: no existe una entidad de terminal.

## Acceso efectivo

`App\Services\EffectiveAccessService` autoriza una acción comercial solo si se cumplen todas las condiciones aplicables:

1. La empresa está activa y la licencia vigente cubre al usuario y a su sucursal.
2. El módulo está permitido por el plan, o por una excepción vigente.
3. Las dependencias del módulo también están permitidas.
4. El rol del usuario tiene el permiso. Un módulo habilitado no concede permisos por sí solo.
5. Si el plan tiene permisos seleccionados, el permiso debe estar en ese conjunto. Si no se selecciona ninguno, valen todos los permisos de los módulos habilitados y el rol sigue limitando.

Master (`users.is_master`) omite estas restricciones. `is_master` no es asignable en masa.

Los módulos `dashboard`, `licensing` y `profile` son técnicos y obligatorios. La renovación usa `licensing.pay`, así que quitar el módulo Empresa no bloquea el pago de la licencia.

## Planes sin módulos guardados

`commercial_plans.modules_configured = false` usa el catálogo base, que incluye el punto de venta y también clientes, cotizaciones y cuentas por cobrar. Master puede apagar un módulo guardando una selección más corta en el plan.

Los tres planes comerciales existentes no cambian de precio ni de cupos al editar el catálogo. Esos límites se copian a la licencia solo cuando Master confirma un cambio de plan.

## Cambio manual de plan

`PlanChangeService` exige motivo, muestra la vista previa y aplica el cambio en una transacción. No crea cobros, reembolsos ni prorrateos. La fecha de vencimiento de la licencia no se mueve.

Si los usuarios o sucursales activos superan el plan nuevo, Master debe elegir exactamente la cantidad permitida. Si hay un propietario o administrador, al menos uno debe conservarse. Los demás pierden el asiento y sus sesiones, pero los usuarios, sucursales y documentos no se borran. La prioridad automática, cuando no hay una selección previa, conserva primero a propietario o administrador, después el acceso reciente y finalmente el identificador menor.

`company_subscriptions.billing_policy` queda en `manual_no_charge`. El historial vive en `entitlement_events` y en la auditoría. `audit_logs.target_company_id` identifica la empresa afectada y no entra en el HMAC; los registros anteriores siguen verificándose con su cadena original.

Una excepción `grant` o `deny` puede vencer. La denegación prevalece. No se pueden exceptuar módulos técnicos obligatorios.

## Clientes

`customers` pertenece a la empresa. La sucursal principal es opcional. El RNC se normaliza y es único por empresa cuando existe; las identificaciones vacías pueden repetirse. Si ya hay un perfil fiscal con el mismo RNC, el cliente queda enlazado. El saldo no es un campo editable.

## Cotizaciones

Los importes nuevos se calculan con `App\Support\Money` en centavos enteros y se guardan como `DECIMAL`. La cotización es impuesto exclusivo. Crear o emitir una cotización no mueve inventario ni abre una cuenta por cobrar.

Estados: borrador, emitida, enviada, aprobada, convertida, rechazada, vencida y cancelada. Solo las transiciones declaradas en `QuoteWorkflowService` son válidas. Convertida es terminal. Una segunda conversión con la misma cotización devuelve la factura ya creada.

GLP y servicios no pueden mezclarse. El GLP se convierte con `SalesService`, exige turno, dispensador y operador, y usa el precio vigente de la sucursal. Un servicio se factura por `InvoiceService` sin salida de inventario. El crédito abre exactamente una cuenta por cobrar por factura.

## Cuentas por cobrar

El saldo es la suma de `receivable_movements`. Un abono parcial reduce el saldo; el mismo `idempotency_key` no aplica el cobro dos veces. Un excedente solo queda como anticipo si el usuario lo autoriza. Reversar un recibo confirmado crea el movimiento contrario y, si el cobro fue en efectivo con turno abierto, el movimiento de caja compensatorio. No hay libro mayor general: el evento queda en auditoría con `accounting_event`.

Los reportes de cartera muestran abiertos, vencidos, antigüedad 0–30, 31–60, 61–90 y más de 90, cobros del período, mayores deudores y exportación CSV para quien tenga `receivables.export`.

## Concurrencia

SQLite no aplica `lockForUpdate`. La suite de MySQL en CI ejecuta las mismas pruebas sobre InnoDB, pero no lanza dos procesos simultáneos contra la misma fila. Las claves únicas de factura, recibo, asignación y secuencia cubren el doble registro cuando la base rechaza el duplicado.
