# Despliegue seguro en Hostinger

## Archivos de liberación

Se generan en la carpeta `release/`, fuera de la aplicación:

- `glp-control-release-1.0.0.zip`: aplicación, dependencias PHP de producción y recursos Vite compilados.
- `glp-control-database-clean.sql`: esquema actualizado con roles, permisos y planes; no contiene usuarios, empresas, clientes ni operaciones.
- `SHA256SUMS.txt`: huellas para comprobar que los archivos no cambiaron durante la subida.

No suba `.env`, la carpeta local `backups/`, otra exportación SQL ni el proyecto XAMPP completo.

## Estructura que crea el ZIP

Extraiga el ZIP en el directorio del dominio, un nivel por encima de `public_html`:

```text
/home/USUARIO/domains/DOMINIO/
├── glp-control/       aplicación privada, vendor, storage y .env del servidor
└── public_html/       único directorio accesible desde Internet
    ├── build/
    ├── index.php
    └── .htaccess
```

El `index.php` del paquete ya apunta a `../glp-control` y declara `public_html` como ruta pública. Si el subdominio usa otra raíz, ajuste esas rutas antes de abrir tráfico. No coloque `glp-control/` dentro de `public_html`.

## Base de datos

La base de Hostinger ya fue creada manualmente. Si está vacía, selecciónela en phpMyAdmin e importe `glp-control-database-clean.sql`. La importación crea las tablas y catálogos mínimos, pero ninguna cuenta.

No importe este SQL sobre una base con datos reales: contiene `DROP TABLE IF EXISTS`. En una actualización de una instalación con datos, conserve la base y ejecute solamente:

```bash
php artisan migrate --force
```

El usuario MySQL de la aplicación debe ser exclusivo de esta base, tener contraseña larga y no ser `root`.

## Crear el `.env` solamente en el servidor

Dentro de `glp-control/`, copie `.env.hostinger.example` como `.env` y complete los valores marcados. Como esta liberación parte de una base limpia:

```bash
php artisan key:generate --force
```

Genere `SECURITY_AUDIT_HMAC_KEY` con un secreto diferente de `APP_KEY`, por ejemplo:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Controles que deben permanecer activos:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://SUBDOMINIO.DOMINIO
APP_TIMEZONE=America/Santo_Domingo
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SECURITY_FORCE_HTTPS=true
SECURITY_HSTS_ENABLED=true
SECURITY_CSP_ENABLED=true
SECURITY_MFA_REQUIRED=true
SECURITY_PASSWORD_COMPROMISED_CHECK=true
SECURITY_UPLOAD_SCAN_REQUIRED=false
SECURITY_UPLOAD_PDF_REQUIRES_SCANNER=true
BANK_TRANSFER_ENABLED=false
```

`SECURITY_CLAMAV_HOST` debe apuntar a un servicio ClamAV confiable y accesible desde PHP. Las cargas fallan de forma segura si el escáner requerido no responde. No desactive este control para abrir el sitio.

La transferencia bancaria queda desactivada por defecto. Actívela únicamente después de configurar banco, titular y número de cuenta desde el área Master o el entorno; el preflight rechaza una configuración activa pero incompleta.

Configure `TRUSTED_PROXIES` solo con las IP o redes documentadas del proxy que termina HTTPS. No use `*` en un alojamiento que acepte conexiones directas al servidor PHP.

## Inicialización por SSH

Desde la carpeta privada `glp-control/`:

```bash
php artisan optimize:clear
php artisan migrate:status
php artisan security:preflight --production
php artisan security:audit-verify
php artisan schedule:list
php artisan mail:diagnose destino-seguro@dominio.com --send
php artisan system:master:create seguridad@dominio.com --name="Administrador Master"
php artisan optimize
```

El preflight debe terminar con `Resultado: controles de seguridad verificados.`. Si falla, no abra el sitio al público. La contraseña temporal del Master vence en 24 horas; cámbiela inmediatamente y complete MFA TOTP antes de continuar.

## Permisos y cron

- `.env`: lectura para la cuenta del sitio, sin acceso público; preferiblemente modo `640`.
- `storage/` y `bootstrap/cache/`: escritura para PHP.
- código y `vendor/`: solo lectura para el proceso web cuando el panel lo permita.
- no cree un enlace público a `storage/app/private`.

Configure un cron cada minuto con la ruta privada real mostrada por `pwd`:

```text
* * * * * /usr/bin/php /home/USUARIO/domains/DOMINIO/glp-control/artisan schedule:run >> /dev/null 2>&1
```

## Verificación antes de habilitar clientes

1. Compare en el servidor los SHA-256 con `SHA256SUMS.txt` y elimine el ZIP y el SQL después de usarlos.
2. Confirme que `/.env`, `/.git/HEAD`, `/storage/logs/laravel.log`, `/vendor/`, `/database/` y cualquier `.sql` responden 403/404.
3. Compruebe redirección HTTP→HTTPS, HSTS, CSP sin `unsafe-inline` y cookie `Secure; HttpOnly; SameSite=Lax`.
4. Pruebe login, cambio de contraseña, recuperación por correo, enrolamiento MFA y un código de recuperación.
5. Use dos usuarios distintos para probar aprobación de compra, cierre de caja y anulación; la autoaprobación debe rechazarse.
6. Pruebe una venta y verifique operador, cajero, inventario, factura y auditoría.
7. Suba una imagen/PDF válido y confirme el estado de escaneo; un PDF con contenido activo debe rechazarse.
8. Ejecute `php artisan security:audit-verify`, el scheduler y una restauración de respaldo en un entorno separado.
9. Mantenga CardNET deshabilitado hasta completar afiliación y certificación; no presente el NCF/QR interno como e-CF oficial de DGII.

La apertura al público solo se autoriza después de completar estas pruebas sobre la URL real de Hostinger.
