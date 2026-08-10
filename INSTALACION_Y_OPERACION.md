# GLP Control — instalación y operación técnica

**Versión:** 29 de julio de 2026

## 1. Requisitos

- PHP 8.2 o superior con extensiones requeridas por Laravel/MySQL.
- Composer 2.
- MySQL 8 o versión compatible.
- Node.js y npm.
- Apache con `mod_rewrite` o servidor equivalente.
- HTTPS obligatorio en producción.
- Acceso para ejecutar scheduler, worker y respaldos.

Entorno local comprobado: XAMPP con PHP `C:\xampp\php\php.exe`.

## 2. Instalación local con XAMPP

```powershell
cd "C:\xampp\htdocs\dispensadora de GLP\laravel-app"
composer install
Copy-Item .env.example .env
C:\xampp\php\php.exe artisan key:generate
npm install
```

Cree la base `glp_control` y un usuario MySQL de aplicación. Configure `.env` sin publicar las credenciales.

```powershell
C:\xampp\php\php.exe artisan migrate --force
C:\xampp\php\php.exe artisan storage:link
npm run build
```

Abra:

```text
http://localhost/dispensadora%20de%20GLP/laravel-app/public/
```

## 3. Variables esenciales

```dotenv
APP_NAME="GLP Control"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost/dispensadora%20de%20GLP/laravel-app/public
APP_TIMEZONE=America/Santo_Domingo

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=glp_control
DB_USERNAME=glp_app
DB_PASSWORD=secreto-local

SESSION_DRIVER=database
SESSION_ENCRYPT=true
QUEUE_CONNECTION=database
CACHE_STORE=database
```

No copie valores reales a documentación, repositorio o capturas.

## 4. Primera cuenta Master

```powershell
C:\xampp\php\php.exe artisan system:master:create master@su-dominio.com --name="Usuario Master"
```

El comando genera una contraseña aleatoria y la muestra una vez. Guárdela temporalmente en un canal seguro. La cuenta debe cambiarla al iniciar.

Nunca cree Master asignándole empresa, estación o licencia. No ejecute seeders demo en una base productiva.

## 5. Migraciones y datos

Comprobar estado:

```powershell
C:\xampp\php\php.exe artisan migrate:status
```

Aplicar nuevas migraciones:

```powershell
C:\xampp\php\php.exe artisan migrate --force
```

Antes de migrar producción:

1. cree respaldo de MySQL y archivos privados;
2. pruebe la migración en una copia;
3. revise espacio disponible;
4. coloque la aplicación en mantenimiento si el cambio lo requiere;
5. nunca use `migrate:fresh` en datos reales.

## 6. Activos y vistas

Desarrollo:

```powershell
npm run dev
```

Producción:

```powershell
npm ci
npm run build
C:\xampp\php\php.exe artisan view:cache
```

Después de cambios de configuración:

```powershell
C:\xampp\php\php.exe artisan optimize:clear
C:\xampp\php\php.exe artisan config:cache
C:\xampp\php\php.exe artisan route:cache
C:\xampp\php\php.exe artisan view:cache
```

No ejecute `config:cache` mientras `.env` esté incompleto.

## 7. Scheduler

El scheduler procesa mantenimientos, inventario y órdenes vencidas.

Desarrollo:

```powershell
C:\xampp\php\php.exe artisan schedule:work
```

Producción Windows: cree una tarea cada minuto.

- Programa: `C:\xampp\php\php.exe`
- Argumentos: `artisan schedule:run`
- Directorio: `C:\xampp\htdocs\dispensadora de GLP\laravel-app`
- Ejecutar aunque no haya usuario conectado.

Verificación:

```powershell
C:\xampp\php\php.exe artisan schedule:list
C:\xampp\php\php.exe artisan maintenance:reminders
C:\xampp\php\php.exe artisan inventory:alerts
C:\xampp\php\php.exe artisan payments:expire-orders
```

## 8. Worker de cola

Con `QUEUE_CONNECTION=database`, mantenga un worker permanente:

```powershell
C:\xampp\php\php.exe artisan queue:work --tries=3 --timeout=90
```

Después de desplegar código:

```powershell
C:\xampp\php\php.exe artisan queue:restart
```

Diagnóstico:

```powershell
C:\xampp\php\php.exe artisan queue:failed
```

No elimine trabajos fallidos sin revisar primero su causa.

## 9. Correo

`MAIL_MAILER=log` es solo desarrollo: genera el contenido del mensaje en
`storage/logs/laravel.log`, pero nunca lo entrega a una bandeja de entrada.

Este despliegue utiliza **Hostinger Email** con una casilla dedicada del
dominio. Laravel usa el transporte SMTP que ya incluye y no requiere instalar
paquetes adicionales. La casilla debe existir en hPanel y el dominio debe
tener activos sus registros MX, SPF, DKIM y DMARC.

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=notificaciones@su-dominio.do
MAIL_PASSWORD=contraseña-de-la-casilla
MAIL_TIMEOUT=10
MAIL_FROM_ADDRESS=notificaciones@su-dominio.do
MAIL_FROM_NAME="GLP Control"
APP_URL=https://app.su-dominio.do
```

`MAIL_FROM_ADDRESS` debe coincidir con la casilla autenticada de Hostinger. No
guarde su contraseña en Git, documentación, capturas ni mensajes. Si SSL en el
puerto 465 no funciona en el servidor final, use `MAIL_SCHEME=null` y el
puerto 587 para STARTTLS.

Después de editar `.env`, limpie la configuración y ejecute una prueba real:

```powershell
C:\xampp\php\php.exe artisan config:clear
C:\xampp\php\php.exe artisan mail:diagnose
C:\xampp\php\php.exe artisan mail:diagnose destino@correo.com --send
```

Luego solicite un enlace desde `/forgot-password`. La recuperación de
contraseña se envía sin cola; no depende del worker. Las notificaciones
comerciales que implementan `ShouldQueue` sí requieren `queue:work`.

`PAYMENT_MAIL_ENABLED=true` habilita los correos comerciales del checkout,
pero no controla el correo de recuperación de contraseña.

### Alternativa temporal con Gmail

Para una prueba de muy bajo volumen puede usarse Gmail con verificación en dos
pasos y una contraseña de aplicación:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=cuenta@gmail.com
MAIL_PASSWORD=contraseña-de-aplicación
MAIL_TIMEOUT=10
MAIL_FROM_ADDRESS=cuenta@gmail.com
MAIL_FROM_NAME="GLP Control"
```

No use la contraseña normal de Google. Para producción se prefiere un
proveedor transaccional y un dominio propio autenticado; una cuenta personal
de Gmail tiene límites, controles antispam y una credencial con un alcance más
amplio del necesario.

Requisitos operativos:

- dominio verificado;
- SPF, DKIM y DMARC;
- `APP_URL` público y HTTPS para que el enlace del correo sea utilizable;
- worker activo para las notificaciones que sí se envían mediante cola;
- remitente autorizado;
- prueba real hacia varios proveedores de correo.

## 10. Almacenamiento

Los comprobantes y adjuntos privados se guardan bajo `storage/app/private`. Apache no debe servir ese directorio directamente. Las descargas pasan por controladores autorizados.

Permisos requeridos:

- escritura en `storage`;
- escritura en `bootstrap/cache`;
- lectura del código por Apache;
- acceso restringido al usuario del servicio.

Incluya en respaldos:

- base de datos MySQL;
- `storage/app/private`;
- `.env` de forma cifrada y separada;
- claves o certificados externos según su política.

## 11. Respaldos y restauración

Política mínima recomendada:

- respaldo diario completo;
- respaldos adicionales antes de despliegues/migraciones;
- retención diaria, semanal y mensual;
- copia fuera del servidor;
- cifrado en reposo y tránsito;
- alerta por fallo de respaldo;
- restauración de prueba periódica.

Procedimiento de restauración:

1. aísle el servidor y active mantenimiento;
2. restaure MySQL en una base verificada;
3. restaure archivos privados conservando rutas;
4. configure el `.env` correcto;
5. limpie cachés;
6. ejecute `migrate:status` sin aplicar cambios inesperados;
7. valide login, empresa, ventas, documentos y pagos;
8. reactive scheduler y cola;
9. retire mantenimiento.

## 12. Configuración de producción

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://sistema.su-dominio.do
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SECURITY_CSP_ENABLED=true
SECURITY_HSTS_ENABLED=true
LOG_LEVEL=warning
```

Además:

- certificado TLS válido y renovación automática;
- redirección HTTP a HTTPS;
- raíz web apuntando únicamente a `public`;
- listado de directorios deshabilitado;
- `display_errors=Off` en PHP;
- cabeceras del servidor minimizadas;
- usuario MySQL sin privilegios administrativos;
- firewall y acceso remoto limitado;
- actualizaciones de PHP, Apache, MySQL y dependencias;
- monitoreo de `/up`, logs, cola, scheduler, disco y respaldos.

## 13. Despliegue recomendado

1. Respaldar.
2. Activar mantenimiento si es necesario:

```powershell
C:\xampp\php\php.exe artisan down --retry=60
```

3. Actualizar código sin reemplazar `.env` ni archivos privados.
4. Ejecutar `composer install --no-dev --optimize-autoloader`.
5. Ejecutar `npm ci` y `npm run build`.
6. Ejecutar migraciones.
7. Limpiar y reconstruir cachés.
8. Reiniciar worker.
9. Ejecutar pruebas de humo.
10. Reactivar:

```powershell
C:\xampp\php\php.exe artisan up
```

## 14. Pruebas antes de liberar

```powershell
C:\xampp\php\php.exe artisan test
npm audit --omit=dev
npm run build
C:\xampp\php\php.exe artisan view:cache
C:\xampp\php\php.exe artisan migrate:status
C:\xampp\php\php.exe artisan schedule:list
C:\xampp\php\php.exe artisan queue:failed
```

Pruebas manuales mínimas:

- login Master y empresa;
- cambio obligatorio y recuperación de contraseña;
- permiso denegado por URL directa;
- creación de usuario y límite de licencia;
- compra aprobada e inventario;
- venta, factura, QR y caja;
- anulación autorizada;
- mantenimiento y alerta;
- checkout y carga de comprobante;
- aprobación y creación de licencia;
- visualización móvil y escritorio.

## 15. Monitoreo y solución de problemas

### Error 500

Revise `storage/logs/laravel.log`, PHP/Apache y conexión MySQL. No active debug públicamente.

### Error 403 en Master

Confirme `is_master=true`, cuenta activa, contraseña ya cambiada y URL `/master/login`.

### Usuario expulsado al login

Revise usuario, empresa, licencia, fechas, asignación de asiento y rol.

### No llegan correos

Compruebe mailer distinto de `log`, credenciales, DNS, worker y trabajos fallidos.

### No se ejecutan alertas

Compruebe tarea de Windows, `schedule:list`, zona horaria y bloqueo de procesos anteriores.

### Archivos no disponibles

Revise existencia en `storage/app/private`, permisos y relación con la empresa/orden correcta.

### Activos sin estilos

Ejecute `npm run build`, confirme `public/build/manifest.json` y limpie caché del navegador.

## 16. CardNET y pagos

No habilite CardNET solo con variables. Se requiere el adaptador certificado real y su registro en el contenedor. Consulte [PAGOS_PRODUCCION.md](PAGOS_PRODUCCION.md).

## 17. Mantenimiento de dependencias

Revise periódicamente:

```powershell
composer audit
npm audit
C:\xampp\php\php.exe artisan test
```

Actualice primero en una rama o copia de pruebas, revise cambios de versión, ejecute toda la batería y mantenga `composer.lock` y `package-lock.json` coherentes.
