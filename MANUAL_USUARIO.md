# GLP Control — manual de usuario

**Versión:** 29 de julio de 2026

## 1. Acceso al sistema

### Usuario de empresa

1. Abra `/login`.
2. Escriba correo y contraseña.
3. Use el visor si necesita confirmar lo escrito.
4. Seleccione **Iniciar sesión**.

### Usuario Master

1. Abra `/master/login` o seleccione **Usuario Master** en el login.
2. Ingrese las credenciales de la cuenta global.
3. Las cuentas de empresa no pueden entrar al área Master.

### Primer inicio

La contraseña entregada al crear una cuenta es temporal. El sistema solicitará:

1. contraseña temporal actual;
2. nueva contraseña segura;
3. confirmación de la nueva contraseña.

Debe cumplir todos los indicadores visibles. Después del cambio se abrirá el panel correspondiente.

### Contraseña olvidada

Seleccione **¿Olvidó su contraseña?**, escriba el correo y use el enlace recibido. Si no llega:

- revise spam;
- confirme con Master que el correo sea correcto;
- solicite al administrador un restablecimiento temporal;
- verifique que el servidor tenga correo real configurado.

## 2. Manual de Usuario Master

### Crear una empresa manualmente

1. Entre a **Empresas**.
2. Registre razón social, nombre comercial y RNC.
3. Cree la estación inicial y seleccione zona horaria.
4. Defina nombre, fechas y límite de la licencia.
5. Registre el administrador y seleccione rol Propietario o Administrador.
6. Guarde y copie la contraseña temporal mostrada una sola vez.
7. Entréguela al usuario por un canal seguro.

### Suspender una empresa

En **Empresas**, cambie su estado. Los usuarios perderán sus sesiones y no podrán entrar mientras la empresa permanezca suspendida. Los datos no se borran.

### Administrar licencias

En **Licencias** puede:

- crear una licencia para una empresa existente;
- cambiar fechas, límite de usuarios, estado y notas;
- consultar asientos ocupados;
- suspender, vencer o revocar acceso.

No reduzca el límite por debajo de los usuarios ocupados. Una licencia suspendida bloquea toda la empresa.

### Administrar planes

En **Planes comerciales**:

1. defina código y nombre;
2. establezca precio en RD$ y duración;
3. configure usuarios y estaciones permitidos;
4. escriba una característica por línea;
5. decida si aparece destacado y activo;
6. ordene su posición pública.

Desactivar un plan impide nuevas contrataciones, pero no modifica órdenes o licencias históricas.

### Configurar transferencia bancaria

1. Abra **Pagos y órdenes**.
2. Expanda **Configuración de transferencia y estado CardNET**.
3. Registre banco, titular, tipo, cuenta, identificación e instrucciones.
4. Active **Publicar transferencia bancaria**.
5. Guarde.

La cuenta y la identificación se almacenan cifradas.

### Revisar una transferencia

1. Abra una orden **En revisión**.
2. Compruebe empresa, plan y monto.
3. Abra el comprobante privado.
4. Verifique en el banco la referencia, fecha, titular y valor.
5. Escriba observaciones.
6. Introduzca su contraseña Master.
7. Seleccione **Aprobar y activar** o **Rechazar**.

Al aprobar se crean empresa, estación, licencia y administrador. Si el correo está inactivo, copie la contraseña temporal mostrada y entréguela de forma segura.

### Reembolso, contracargo o reverso

Solo se registra después de confirmarlo en el banco o pasarela:

1. abra la orden activada;
2. seleccione el tipo de incidencia;
3. escriba motivo y referencia externa;
4. confirme con su contraseña Master.

La licencia queda suspendida y los datos permanecen intactos. El sistema no ejecuta la devolución bancaria.

### Crear y editar roles

1. Abra **Roles y permisos**.
2. Cree o seleccione un rol.
3. Marque solamente los módulos y acciones necesarios.
4. Guarde y pruebe con una cuenta no privilegiada.

Puede desactivar cualquier rol. Solo puede eliminar roles personalizados sin usuarios. Los roles base no se eliminan.

### Administrar usuarios globalmente

En **Usuarios** puede filtrar por empresa, crear, editar, activar/desactivar y restablecer contraseñas. La creación ocupa un asiento de la licencia. No se puede mover una cuenta de una empresa a otra.

## 3. Manual del administrador de empresa

### Crear usuarios

1. Abra **Usuarios**.
2. Revise los asientos ocupados y el límite.
3. Registre nombre, correo, estación y rol.
4. Guarde y copie la contraseña temporal.

La operación falla si la licencia no está vigente o no hay asientos. No asigne más permisos de los necesarios.

### Activar, desactivar y restablecer

- Desactivar revoca el asiento e invalida sesiones.
- Reactivar vuelve a ocupar un asiento disponible.
- Restablecer genera una nueva contraseña temporal e invalida sesiones anteriores.
- Un administrador no puede desactivarse a sí mismo ni dejar la empresa sin otro administrador activo.

### Configurar empresa y factura

En **Empresa**:

- revise datos legales, contacto y dirección;
- cargue el logo;
- configure autorizaciones fiscales y rangos;
- active y personalice la plantilla;
- verifique QR, colores, pie e impuestos;
- pruebe la impresión antes de operar.

No edite o elimine rangos ya utilizados sin la autorización correspondiente.

## 4. Operación diaria

### Apertura de caja

1. Entre a **Turnos y caja**.
2. Seleccione **Abrir turno**.
3. Confirme fondo inicial.
4. Registre los totalizadores iniciales solicitados.

Solo puede existir un turno abierto por estación.

### Registrar venta

1. Abra **Punto de venta**.
2. Seleccione dispensador y operador.
3. Indique galones o monto.
4. Seleccione método de pago.
5. Registre datos del cliente cuando corresponda.
6. Confirme la venta.
7. Revise e imprima la factura.

El sistema calcula precio, impuestos, total y cambio; también registra inventario y caja.

### Solicitar anulación

1. Abra la venta.
2. Seleccione **Solicitar anulación**.
3. Escriba una razón clara.
4. Espere aprobación desde Control de facturas.

La venta nunca se elimina. Una aprobación crea reversos de inventario y caja.

### Movimientos y cierre de caja

Durante el turno registre ingresos o egresos manuales con explicación. Para cerrar:

1. cuente el efectivo;
2. registre totalizadores finales;
3. revise diferencias de efectivo y galones;
4. envíe a aprobación;
5. el supervisor o administrador confirma el cierre.

Después de enviar el turno a cierre se restringen operaciones que modificarían la conciliación.

## 5. Inventario y compras

### Lectura física del tanque

1. Abra **Inventario y tanques**.
2. Registre galones observados, fecha, temperatura y nota.
3. Revise porcentaje y diferencia contra inventario teórico.

La lectura sirve como evidencia; no modifica el libro. Si hay diferencia, use un ajuste autorizado con causa documentada.

### Configurar tanque

Los usuarios autorizados pueden modificar capacidad nominal, capacidad operativa y reserva mínima. La capacidad operativa no puede ser mayor a la nominal ni menor al inventario registrado.

### Crear compra

1. Cree o seleccione el proveedor.
2. Registre factura, fechas, galones y costos.
3. Complete datos del camión y lecturas.
4. Adjunte documentos.
5. Guarde como borrador.
6. Un autorizado revisa y aprueba o rechaza.

La entrada de inventario y el costo promedio solo se aplican al aprobar.

### Alertas

El sistema compara inventario con reserva y punto de pedido. Una alerta crítica requiere validación inmediata de la lectura y coordinación de abastecimiento.

## 6. Dispensadores y precios

En **Dispensadores** se consulta estado, tanque, totalizador y calibración. Usuarios autorizados pueden cambiar disponibilidad, datos técnicos y precio. No habilite un equipo vencido o inseguro sin la revisión operativa correspondiente.

## 7. Mantenimiento

1. Abra **Mantenimiento**.
2. Cree la tarea y seleccione activo, tipo, prioridad y fechas.
3. Asigne responsable/proveedor y adjunto.
4. Cambie a ejecución cuando comience.
5. Complete con costo real y notas.

Si define recurrencia, al completar se crea la próxima tarea sin borrar el historial. Los recordatorios dependen del scheduler del servidor.

## 8. Reportes y auditoría

Seleccione el período en **Reportes** para revisar ventas, compras, margen, caja, inventario, pérdidas y equipos. Use **Auditoría** para conocer quién ejecutó una acción, cuándo y sobre qué registro.

## 9. Estados y mensajes frecuentes

| Mensaje o código | Acción recomendada |
|---|---|
| 403 | La cuenta no tiene permiso o intenta entrar a otra área. Revise rol y licencia. |
| 404 | La URL o el registro no existe para su empresa. |
| 419 | La sesión o token CSRF venció. Recargue e inicie sesión. |
| 429 | Se excedieron los intentos permitidos. Espere y vuelva a intentar. |
| 500 | Error interno. Anote hora y operación; entregue la información al soporte técnico. |
| Cuenta/licencia inactiva | Contacte al administrador o Master. |
| Límite de usuarios | Desactive una cuenta no utilizada o amplíe la licencia. |
| Correo no recibido | Confirme SMTP/cola o use restablecimiento temporal administrativo. |

## 10. Buenas prácticas

- Cada persona debe usar su propia cuenta.
- No comparta contraseñas ni enlaces de órdenes.
- Cierre sesión en equipos compartidos.
- Verifique banco y referencia antes de aprobar pagos.
- No elimine evidencia operativa; use anulaciones, rechazos y suspensiones.
- Revise alertas de inventario y mantenimiento diariamente.
- Confirme que el turno esté conciliado antes de aprobar el cierre.
- Reporte inmediatamente accesos o movimientos no reconocidos.
