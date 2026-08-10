# GLP Control
## Manual de usuario

**Guía completa para clientes, usuarios de empresa y usuarios Master**  
**Versión 1.0 | 1 de agosto de 2026**

Este manual explica cómo utilizar GLP Control de forma segura y ordenada. Está dirigido a propietarios, administradores, supervisores, cajeros, despachadores, encargados de inventario, contadores, auditores y usuarios Master.

> **Importante:** este documento describe el uso operativo de la plataforma. No sustituye la política interna de seguridad, las obligaciones fiscales ni la legislación aplicable sobre protección de datos.

## Contenido

1. Alcance y conceptos básicos  
2. Acceso, contraseñas y MFA  
3. Roles y responsabilidades  
4. Navegación y panel principal  
5. Operación diaria de la estación  
6. Ventas, facturas y anulaciones  
7. Caja, turnos y conciliación  
8. Inventario, tanques y lecturas manuales  
9. Compras, proveedores y documentos  
10. Dispensadores y mantenimiento  
11. Reportes y auditoría  
12. Administración de empresa y usuarios  
13. Operación del usuario Master  
14. Manejo de datos sensibles  
15. Incidentes, errores y soporte  
16. Listas de verificación  
17. Glosario

## 1. Alcance y conceptos básicos

### 1.1 Qué es GLP Control

GLP Control es una plataforma web multiempresa para administrar estaciones de gas licuado de petróleo. Centraliza ventas, inventario, caja, facturación, compras, mantenimiento, usuarios, licencias, reportes y auditoría.

Cada empresa opera únicamente sus propios datos. La cuenta Master administra la plataforma y puede supervisar varias empresas, pero el personal de una empresa no puede acceder a otra.

### 1.2 Principios de operación

- **Cada operación tiene un responsable:** el sistema registra usuario, fecha, estación y contexto.
- **La evidencia no se borra:** una venta anulada, una compra rechazada o un ajuste conserva su historial.
- **La aprobación separa funciones:** registrar una operación y aprobarla son responsabilidades distintas cuando el flujo lo exige.
- **El inventario se reconcilia:** las lecturas físicas sirven como evidencia y los movimientos autorizados alimentan el inventario teórico.
- **El permiso se valida en el servidor:** que una opción no aparezca en el menú no reemplaza la autorización de la ruta.

### 1.3 Separación entre empresa y estación

Un usuario de empresa normalmente pertenece a una empresa y a una estación. Sus consultas y operaciones se filtran por esas relaciones. Si una cuenta aparece sin estación, debe solicitar la corrección al administrador antes de registrar operaciones.

## 2. Acceso, contraseñas y MFA

### 2.1 Acceso de empresa

1. Abra la dirección web oficial y seleccione **Usuario de empresa**.
2. Escriba su correo y contraseña.
3. Seleccione **Iniciar sesión**.
4. Si el sistema lo solicita, complete el cambio de contraseña o la verificación MFA.

No use el acceso Master para trabajar operaciones de una estación. Son portales y permisos separados.

### 2.2 Primer inicio o contraseña temporal

Las contraseñas entregadas al crear o restablecer una cuenta son temporales y se muestran una sola vez. Al iniciar sesión, el sistema solicita crear una contraseña propia.

La contraseña nueva debe cumplir:

- mínimo 12 caracteres;
- letras y combinación de mayúsculas y minúsculas;
- números;
- símbolos;
- sin espacios;
- máximo 128 caracteres.

No reutilice la contraseña temporal en otros servicios. No la envíe por correo sin protección, chat grupal o captura de pantalla.

### 2.3 Contraseña olvidada

1. Seleccione **¿Olvidó su contraseña?**.
2. Escriba el correo de la cuenta.
3. Abra el enlace recibido y cree una contraseña nueva.
4. Si no llega el mensaje, revise spam y confirme el correo con el administrador.

El sistema no debe revelar si un correo existe o no. Esto evita que terceros enumeren cuentas válidas.

### 2.4 Autenticación multifactor

La política de seguridad puede exigir MFA para usuarios Master, propietarios, administradores, supervisores o cuentas con permisos de aprobación.

Para activar MFA:

1. Abra la pantalla de configuración de MFA cuando el sistema la solicite.
2. Escanee el código QR con una aplicación autenticadora confiable.
3. Escriba el código de seis dígitos vigente.
4. Guarde los códigos de recuperación en un lugar privado y separado del dispositivo.

Cada código de recuperación debe considerarse equivalente a una llave de acceso. No lo fotografíe ni lo almacene en un chat. Si usa un código de recuperación, avise al administrador para regenerar el conjunto.

### 2.5 Cierre de sesión y sesiones

- Cierre sesión al terminar, especialmente en equipos compartidos.
- No marque **Recordarme** en computadoras públicas.
- Si pierde el teléfono, cambia de equipo o sospecha de acceso, solicite restablecimiento de contraseña y revocación de sesiones.
- Un cambio de contraseña o desactivación de cuenta invalida las sesiones anteriores según la política del sistema.

## 3. Roles y responsabilidades

| Rol | Uso principal | No debe hacer sin autorización |
|---|---|---|
| Propietario | Control completo de su empresa | Compartir credenciales o delegar aprobaciones sin control |
| Administrador | Usuarios, empresa, operaciones y configuraciones | Usar una cuenta ajena o aprobar sin revisar evidencia |
| Supervisor | Operación, cierres, compras y aprobaciones | Autoaprobar una operación propia cuando el flujo lo impide |
| Cajero | Ventas, efectivo y su turno | Modificar precios, inventario o usuarios |
| Despachador | Operación de dispensadores | Cambiar precios o datos administrativos |
| Encargado de inventario | Tanques, compras, proveedores y mantenimiento | Ajustar existencias sin causa documentada |
| Contador | Consultas administrativas, compras, caja y reportes | Alterar evidencia operativa fuera de su permiso |
| Auditor | Consulta y trazabilidad | Registrar operaciones que no corresponden a su función |
| Master | Empresas, licencias, planes, pagos y auditoría global | Compartir credenciales Master o procesar pagos sin verificación externa |

Los permisos finales dependen del rol activo configurado en la base de datos. El administrador debe asignar el mínimo permiso necesario para el trabajo.

## 4. Navegación y panel principal

### 4.1 Menú lateral

El menú muestra únicamente los módulos permitidos para la cuenta. En teléfono y tablet puede abrirse con el botón de tres líneas, tocando el fondo para cerrar o deslizando desde el borde izquierdo. En equipos grandes permanece visible como panel lateral.

Módulos habituales:

- Panel principal.
- Punto de venta.
- Inventario y tanques.
- Dispensadores.
- Compras y proveedores.
- Turnos y caja.
- Control de facturas.
- Reportes.
- Mantenimiento.
- Empresa, usuarios, perfil y auditoría.

### 4.2 Panel principal

Use el panel para revisar el estado general y entrar rápidamente a las operaciones permitidas. Las tarjetas y alertas son indicadores operativos; la decisión final debe confirmarse con los registros fuente.

### 4.3 Navegación táctil

- Toque una vez los botones y enlaces.
- Deslice el menú desde el borde izquierdo para abrirlo.
- Deslice el panel hacia la izquierda para cerrarlo.
- En tablas anchas, deslice horizontalmente solo dentro del área de la tabla.
- No pulse varias veces un botón de aprobación mientras la pantalla está procesando.

## 5. Operación diaria de la estación

### 5.1 Inicio de jornada

Antes de vender:

1. Inicie sesión con su propia cuenta.
2. Revise alertas de inventario y mantenimiento.
3. Confirme que dispensadores y tanque estén disponibles.
4. Abra el turno de caja si su función lo permite.
5. Registre las lecturas iniciales solicitadas.
6. Informe cualquier diferencia antes de iniciar ventas.

### 5.2 Orden recomendado de trabajo

1. Apertura de caja y totalizadores.
2. Verificación del tanque y dispensadores.
3. Registro de ventas.
4. Registro de movimientos manuales con explicación.
5. Revisión de alertas y documentos pendientes.
6. Cierre, conteo y entrega a aprobación.

### 5.3 Evidencia de una operación

Una evidencia útil identifica qué ocurrió, cuándo, dónde, quién participó y qué documento lo respalda. Escriba observaciones concretas: "diferencia de 2.5 galones al comparar lectura física con inventario teórico; se adjunta fotografía y lectura del medidor".

Evite frases vagas como "se corrigió" o "todo bien" cuando existe una diferencia de dinero, galones o documentos.

## 6. Ventas, facturas y anulaciones

### 6.1 Registrar una venta

1. Abra **Punto de venta**.
2. Seleccione el dispensador.
3. Seleccione el operador autorizado.
4. Indique galones o monto según la pantalla.
5. Seleccione el método de pago.
6. Registre los datos del cliente cuando corresponda.
7. Revise precio, impuestos, total y cambio.
8. Confirme la venta y entregue la factura.

La venta registra el movimiento de inventario y la afectación de caja. No repita la operación si la pantalla tarda; confirme primero si la venta quedó registrada.

### 6.2 Facturas y datos del cliente

Los datos fiscales deben escribirse exactamente como fueron proporcionados por el cliente. No copie datos fiscales en notas libres, chats o archivos personales. Verifique que la autorización fiscal y la secuencia estén vigentes antes de operar.

### 6.3 Solicitud de anulación

1. Abra la venta correspondiente.
2. Seleccione **Solicitar anulación**.
3. Escriba una causa verificable.
4. Envíe la solicitud.
5. Espere la decisión desde **Control de facturas**.

La venta no se elimina. Una anulación aprobada conserva la evidencia y genera los reversos de inventario y caja que correspondan.

### 6.4 Autorización de anulaciones

El autorizador debe revisar la venta, el motivo, el usuario solicitante y la evidencia. Debe rechazar solicitudes incompletas y dejar una observación clara. Nunca solicite la contraseña administrativa a otra persona por chat.

## 7. Caja, turnos y conciliación

### 7.1 Abrir un turno

1. Entre a **Turnos y caja**.
2. Seleccione **Abrir turno**.
3. Registre el fondo inicial.
4. Registre los totalizadores iniciales solicitados.
5. Revise y confirme.

Solo debe existir un turno abierto por estación. Si hay uno anterior abierto, consulte al supervisor antes de crear otro.

### 7.2 Movimientos manuales

Registre cada ingreso o egreso extraordinario con monto, dirección y concepto. Un movimiento sin explicación no permite conciliar la caja ni determinar responsabilidades.

No use un movimiento manual para ocultar una venta, un faltante o un retiro no autorizado.

### 7.3 Cierre de caja

1. Cuente el efectivo físicamente.
2. Registre el totalizador final.
3. Revise ventas por método de pago.
4. Compare efectivo esperado contra contado.
5. Compare galones esperados contra totalizadores.
6. Escriba la causa de cualquier diferencia.
7. Envíe el cierre a aprobación.

El supervisor o administrador debe revisar las diferencias antes de aprobar. El cierre aprobado se conserva como evidencia y no debe modificarse por fuera del flujo.

## 8. Inventario, tanques y lecturas manuales

### 8.1 Inventario teórico y lectura física

El inventario teórico se calcula con entradas y salidas autorizadas. La lectura física es la observación real del operador y sirve para comparar ambos valores.

Para registrar una lectura:

1. Abra **Inventario y tanques**.
2. Seleccione el tanque.
3. Escriba los galones observados.
4. Complete fecha, temperatura y nota si están disponibles.
5. Revise el porcentaje calculado automáticamente.
6. Guarde la lectura.

El operador registra galones observados. El sistema calcula el porcentaje usando la capacidad operativa. La lectura física no modifica por sí sola el inventario teórico.

### 8.2 Diferencias y ajustes

Una diferencia no es automáticamente una pérdida ni una acusación. Primero compare:

- lectura física y hora de la lectura;
- ventas y anulaciones;
- compras recibidas y documentos;
- movimientos manuales;
- totalizadores de dispensadores;
- mantenimiento o intervención técnica.

Solo un usuario autorizado debe registrar un ajuste. El ajuste debe incluir motivo, cantidad, evidencia y responsable. El sistema conserva la entrada del ajuste y su movimiento asociado.

### 8.3 Capacidad, reserva y alertas

La capacidad operativa no puede superar la capacidad nominal. La reserva mínima representa el nivel que requiere atención prioritaria. Las alertas de inventario se mantienen hasta que el estado se normaliza o un responsable las atiende.

- **Crítica:** el inventario está en o por debajo de la reserva mínima.
- **Baja:** el inventario se acerca al punto de pedido.
- **Normal:** el nivel está dentro del rango operativo esperado.

Ante una alerta crítica, confirme la lectura y coordine abastecimiento. No cierre la alerta sin una acción o evidencia.

## 9. Compras, proveedores y documentos

### 9.1 Registrar una compra

1. Seleccione o cree el proveedor autorizado.
2. Registre tipo y número de documento.
3. Indique galones comprados, facturados y recibidos.
4. Registre costo unitario, transporte y otros costos.
5. Complete placa, viaje, conductor, transportista y sello cuando aplique.
6. Registre lecturas del tanque antes y después.
7. Adjunte factura, conduce o evidencia válida.
8. Guarde como borrador o envíe a revisión.

### 9.2 Aprobación de una compra

El aprobador debe verificar proveedor, documento, galones, costos, lecturas, sello, diferencias y archivo adjunto. La compra aprobada alimenta el inventario y el costo promedio. Un borrador o una compra rechazada no debe aumentar existencias.

No se debe aprobar una compra propia cuando el flujo exige separación de funciones.

### 9.3 Archivos adjuntos

Los documentos se almacenan de forma privada. Solo deben abrirse desde la pantalla autorizada. No cree enlaces públicos ni descargue facturas a carpetas compartidas sin protección.

Si un archivo parece manipulado, contiene contenido activo, no abre o no corresponde al documento, no lo apruebe y repórtelo.

### 9.4 Proveedores

Mantenga razón social, nombre comercial, contacto y datos fiscales actualizados. Evite duplicar proveedores por diferencias de escritura. Una modificación debe conservar un motivo operativo cuando afecte una compra pendiente.

## 10. Dispensadores y mantenimiento

### 10.1 Dispensadores

En **Dispensadores** consulte código, estado, tanque, totalizador y datos técnicos. Solo usuarios autorizados pueden modificar precio, disponibilidad o calibración.

No habilite un dispensador que esté fuera de servicio, en mantenimiento o pendiente de revisión. Un totalizador que disminuye puede indicar reinicio o reemplazo; debe documentarse mediante el flujo autorizado.

### 10.2 Mantenimiento

1. Cree la tarea con activo, tipo, prioridad y fecha.
2. Asigne responsable o proveedor.
3. Adjunte evidencia cuando sea necesario.
4. Cambie el estado al iniciar el trabajo.
5. Complete con costo real, notas y evidencia final.

Si la tarea es recurrente, el sistema puede crear la siguiente fecha sin borrar el historial. Revise los recordatorios y confirme que el scheduler del servidor esté funcionando en producción.

## 11. Reportes y auditoría

### 11.1 Reportes

En **Reportes** seleccione 7, 30 o 90 días para revisar:

- ventas, galones, ticket promedio y margen;
- inventario, cobertura y alertas;
- métodos de pago y caja;
- productividad de dispensadores;
- mantenimiento, calibraciones y disponibilidad;
- compras recibidas y diferencias;
- señales de conciliación.

Las pérdidas potenciales y hallazgos son señales para investigar, no acusaciones. Confírmelos con lecturas, documentos, ventas y cierres antes de registrar un ajuste.

### 11.2 Auditoría

En **Auditoría** puede filtrar por módulo y acción. Revise actor, fecha, estación, operación, dirección IP y detalle disponible.

La auditoría es evidencia de control. No intente editar o borrar registros. Si observa una actividad no reconocida:

1. tome nota del evento y la hora;
2. no comparta capturas con datos innecesarios;
3. avise al administrador o soporte;
4. solicite revisión de sesiones, contraseña y MFA.

## 12. Administración de empresa y usuarios

### 12.1 Crear un usuario

1. Abra **Usuarios**.
2. Revise asientos ocupados y límite de licencia.
3. Registre nombre, correo, estación y rol.
4. Asigne solo los permisos necesarios.
5. Entregue la contraseña temporal por un canal seguro.
6. Confirme que el usuario cambie la contraseña en su primer acceso.

No cree cuentas genéricas como cajero1 o admin para uso compartido. Cada persona debe tener una identidad individual.

### 12.2 Desactivar o restablecer

- Desactivar una cuenta bloquea el acceso y libera o revoca su asiento según el flujo.
- Restablecer una contraseña genera una nueva clave temporal e invalida sesiones anteriores.
- No desactive al único administrador activo de la empresa.
- Verifique la identidad del solicitante antes de restablecer una cuenta.

### 12.3 Empresa, facturación y datos fiscales

Mantenga razón social, nombre comercial, RNC, dirección, contacto, logo, autorizaciones fiscales y plantillas actualizados. Antes de operar, pruebe el formato de factura y verifique la vigencia de las autorizaciones.

## 13. Operación del usuario Master

Esta sección es exclusiva para la administración global del producto.

### 13.1 Empresas y licencias

Desde **Empresas** y **Licencias** se crean o administran empresa, estación inicial, licencia, límite de usuarios, vigencia y estado. Suspender una empresa bloquea sus accesos sin borrar sus datos.

No reduzca el límite por debajo de los asientos ocupados. No traslade un usuario entre empresas; cree una cuenta nueva para conservar la separación de datos.

### 13.2 Planes y órdenes

Los planes comerciales se publican con código, nombre, precio, duración, límites y características. Una orden conserva una instantánea del plan contratado; modificar el plan no debe cambiar una orden histórica.

### 13.3 Revisión de pagos

Para una transferencia:

1. revise empresa, plan y monto;
2. abra el comprobante privado;
3. verifique referencia, fecha, titular y valor con el banco;
4. registre observaciones;
5. confirme con la contraseña Master;
6. apruebe o rechace.

El sistema registra la decisión, pero no sustituye la confirmación bancaria. Un reembolso, contracargo o reverso debe registrarse solo después de confirmarlo externamente.

### 13.4 Roles globales y auditoría

Use la matriz de permisos para crear roles mínimos. Pruebe los cambios con una cuenta no privilegiada. Consulte la auditoría global para revisar empresa, usuario, estación, módulo, acción, IP y metadatos.

## 14. Manejo de datos sensibles

### 14.1 Clasificación práctica

| Nivel | Ejemplos | Regla de manejo |
|---|---|---|
| Público | Nombre comercial publicado, descripción de planes activos | Solo publicar lo aprobado por la empresa |
| Operativo confidencial | Ventas, galones, precios, turnos, mantenimiento, proveedores | Acceso por rol y empresa; no enviar a grupos externos |
| Restringido | RNC, correo personal, IP, auditoría, facturas, contratos, comprobantes | Compartir solo con personal autorizado y por canal protegido |
| Crítico | Contraseñas, OTP, códigos de recuperación, APP KEY, credenciales MySQL, secretos de pagos | Nunca compartir; almacenar en gestor seguro y rotar si se expone |

### 14.2 Credenciales y autenticación

- No registrar contraseñas en auditoría, notas, capturas o tickets.
- No pedir códigos MFA por teléfono o chat.
- No guardar códigos de recuperación junto al celular.
- No copiar .env, claves, tokens, secretos o contraseñas a un correo.
- Si una credencial fue expuesta, cambie la contraseña, revoque sesiones y rote el secreto.

### 14.3 Datos de clientes y fiscales

Los nombres, correos, identificaciones fiscales y documentos de facturación deben usarse solo para la operación autorizada. No exporte listas completas a dispositivos personales. Evite mostrar datos completos en capturas o demostraciones; oculte la parte que no sea necesaria.

### 14.4 Datos financieros y bancarios

Los números de cuenta, titulares, referencias y comprobantes de transferencia son restringidos. Verifique montos en el banco por un canal independiente. Nunca apruebe usando únicamente una imagen enviada por chat.

El sistema puede cifrar valores de configuración bancaria y mantiene los documentos en almacenamiento privado. La seguridad depende también de HTTPS, APP KEY, permisos del servidor, cuentas individuales y control de acceso.

### 14.5 Documentos y archivos

- No coloque facturas o fotografías de tanques en carpetas públicas.
- No cree enlaces permanentes para documentos privados.
- Descargue solo cuando sea necesario y elimine copias temporales.
- No abra archivos sospechosos en equipos de operación.
- Reporte documentos alterados, duplicados o que contengan contenido activo.

### 14.6 Auditoría y privacidad

La auditoría puede incluir actor, empresa, estación, IP, agente de usuario y metadatos. Use esta información para seguridad y trazabilidad, no para divulgar datos personales. En reportes o soporte, comparta solo el evento necesario y oculte correos, IP, RNC y referencias cuando no sean indispensables.

### 14.7 Copias, exportaciones y soporte

Antes de enviar un respaldo, exportación o log:

1. confirme quién lo solicita;
2. confirme el propósito y el período;
3. elimine datos que no sean necesarios;
4. proteja el archivo con cifrado o canal privado;
5. establezca fecha de eliminación;
6. registre la entrega si la política interna lo exige.

No suba bases de datos reales a servicios de análisis, repositorios públicos o herramientas de IA sin autorización expresa y evaluación de privacidad.

### 14.8 Reglas de producción

El entorno productivo debe usar HTTPS, APP_ENV=production, APP_DEBUG=false, cookies seguras, sesiones protegidas, usuario MySQL con privilegios mínimos, almacenamiento privado y respaldos probados. No se debe publicar .env, logs, storage/app/private, .git, bases de datos ni credenciales.

## 15. Incidentes, errores y soporte

### 15.1 Qué hacer ante un error

1. Anote fecha, hora, módulo y acción.
2. No repita una aprobación o venta sin confirmar el resultado.
3. Tome una captura sin contraseñas, tokens, RNC completos o documentos innecesarios.
4. Verifique si el sistema muestra el registro en la lista.
5. Informe al administrador o soporte con el usuario y estación, no con la contraseña.

### 15.2 Mensajes frecuentes

| Código o mensaje | Significado | Acción |
|---|---|---|
| 403 | Falta permiso o se intentó entrar a otra área | Revisar rol, empresa y licencia |
| 404 | URL o registro no disponible | Volver al módulo y confirmar el enlace |
| 419 | Sesión o token vencido | Recargar e iniciar sesión nuevamente |
| 429 | Exceso de intentos | Esperar y evitar reintentos repetidos |
| 500 | Condición inesperada del servidor | Registrar hora y operación; contactar soporte |
| Licencia inactiva | Empresa o asiento no habilitado | Contactar administrador o Master |
| Límite de usuarios | No quedan asientos disponibles | Desactivar una cuenta o ampliar licencia |
| Correo no recibido | Configuración de correo o demora | Revisar spam y solicitar revisión del servidor |

### 15.3 Posible acceso no autorizado

Si sospecha que alguien entró a la cuenta:

1. no borre ni altere la auditoría;
2. cierre las sesiones y cambie la contraseña;
3. regenere MFA si corresponde;
4. informe hora, IP o acción observada;
5. revise ventas, caja, inventario, compras y usuarios modificados;
6. preserve documentos y respaldos relevantes.

## 16. Listas de verificación

### 16.1 Checklist diario del operador

- □ Cuenta individual y sesión correcta.
- □ Alertas de inventario y mantenimiento revisadas.
- □ Turno abierto con fondo y lecturas iniciales.
- □ Dispensadores disponibles.
- □ Ventas confirmadas una sola vez.
- □ Movimientos manuales explicados.
- □ Diferencias reportadas antes del cierre.
- □ Efectivo y totalizadores contados.
- □ Sesión cerrada al terminar.

### 16.2 Checklist del supervisor o administrador

- □ Compras revisadas contra factura, conduce y galones.
- □ Aprobaciones separadas del registro cuando aplica.
- □ Anulaciones con motivo y evidencia.
- □ Cierres de caja conciliados.
- □ Alertas críticas atendidas.
- □ Usuarios activos revisados.
- □ Auditoría consultada ante diferencias.
- □ No existen cuentas compartidas.

### 16.3 Checklist Master de producción

- □ APP_DEBUG=false y HTTPS activos.
- □ .env fuera del contenido público.
- □ Usuario MySQL exclusivo y con privilegios mínimos.
- □ Backups y restauración probados.
- □ Scheduler y cola operativos.
- □ Correo transaccional probado.
- □ Almacenamiento privado protegido.
- □ MFA habilitado para cuentas críticas.
- □ Auditoría e integridad verificadas.
- □ No existen datos demo en producción.

## 17. Glosario

| Término | Definición |
|---|---|
| Empresa | Organización propietaria de una o más estaciones |
| Estación | Punto operativo donde ocurren ventas, caja e inventario |
| Tanque | Activo de almacenamiento de GLP con capacidad y reserva |
| Inventario teórico | Entradas autorizadas menos salidas registradas |
| Lectura física | Galones observados manualmente en el tanque |
| Ajuste autorizado | Corrección documentada que modifica el libro de inventario |
| Asiento | Espacio de usuario disponible dentro de una licencia |
| MFA | Autenticación multifactor mediante código adicional |
| NCF | Número de comprobante fiscal generado según autorización |
| Scheduler | Programador que ejecuta alertas y recordatorios automáticos |
| Auditoría | Registro inmutable de acciones y contexto de seguridad |

## Contacto y control de cambios

Para soporte, indique módulo, operación, fecha, hora, empresa, estación y usuario. Nunca envíe contraseñas, códigos MFA, claves, tokens, archivos .env ni respaldos completos por un canal no autorizado.

Este manual debe revisarse cuando cambien roles, procesos fiscales, políticas de privacidad, integraciones de pago, arquitectura de almacenamiento o procedimientos de respaldo.
