# Plan de remediación de seguridad y despliegue en Hostinger

## 1. Decisión actual

**Estado del artefacto local: GO PARA SUBIR. Estado de apertura pública en Hostinger: pendiente del preflight y las pruebas sobre la URL real.**

Controles cerrados y verificados localmente:

- el ZIP usa separación física entre `glp-control/` y `public_html/` y no contiene `.env`, datos privados, pruebas ni dependencias de desarrollo;
- `DatabaseSeeder` no crea cuentas demo y el SQL limpio contiene cero usuarios, empresas y operaciones;
- MFA TOTP, recuperación, bloqueo de repetición, claves temporales con vencimiento y límites por cuenta/IP están activos;
- la autorización por rol, la segregación de funciones, el inventario transaccional y la atribución operador/cajero tienen pruebas negativas;
- las cargas se normalizan, se guardan fuera del directorio público, aplican cuotas y fallan de forma segura si ClamAV no está disponible;
- la auditoría usa una cadena HMAC verificable y la CSP ya no contiene `unsafe-inline`;
- pasan 42 pruebas con 288 aserciones, `composer audit`, `npm audit`, compilación Vite y caché Blade.

## 2. Regla de liberación

La liberación cambia a **GO** únicamente cuando:

1. los 16 hallazgos del informe estén corregidos o exista una aceptación de riesgo escrita y aprobada;
2. `php artisan test` termine con cero fallos;
3. `composer audit --locked` y `npm audit` no reporten vulnerabilidades explotables;
4. las pruebas negativas de autorización, archivos, concurrencia y autenticación pasen;
5. un escaneo desde Internet confirme que solo `public/` es accesible;
6. exista respaldo restaurable de archivos y base de datos;
7. scheduler, cola, correo, alertas, almacenamiento y rotación de logs funcionen en Hostinger;
8. no existan credenciales compartidas, temporales vencidas, datos demo ni secretos locales en el paquete.

## 3. Plan de remediación

### Fase A — Contención y secretos (P0)

| Hallazgo | Acción | Archivos o infraestructura | Prueba de aceptación |
|---|---|---|---|
| VULN-0001 | Servir únicamente el contenido de `public/`. Mantener código, `.env`, `storage/`, respaldos y Git fuera de `public_html`. Deshabilitar índices. Rotar cualquier secreto que haya estado expuesto. | Hostinger, `.htaccess`, `public/index.php`, estructura del servidor | Las rutas `/.env`, `/.git/HEAD`, `/storage/logs/laravel.log`, `/backups/*.sql`, `/vendor/` y `/database/` responden 404/403 desde Internet. |
| VULN-0002 | No desplegar XAMPP ni PHP-CGI. Usar PHP 8.3 o superior provisto y parcheado por Hostinger, después de validar compatibilidad. | hPanel PHP Configuration | `php -v`, `php -m` y `composer check-platform-reqs` pasan; no existe una ruta pública `/php-cgi/`. |
| VULN-0003 | Eliminar credenciales demo de `DatabaseSeeder`; separar datos de desarrollo de los seeders productivos y bloquear su ejecución cuando `APP_ENV=production`. | `database/seeders/DatabaseSeeder.php`, nuevos seeders locales | Buscar `owner@example.com` y contraseñas demo no devuelve resultados en el artefacto. Ejecutar seed en producción no crea usuarios demo. |
| VULN-0004 | Forzar HTTPS, HSTS y cookies `Secure`, `HttpOnly`, `SameSite=Lax` o `Strict`. Configurar correctamente proxies confiables. | `.env` del servidor, `config/session.php`, middleware de HTTPS/proxy | HTTP redirige a HTTPS; la cookie de sesión incluye `Secure; HttpOnly; SameSite=Lax`; HSTS aparece solo sobre HTTPS. |
| VULN-0005 | Desactivar depuración y exposición de versiones y errores. Usar páginas 4xx/5xx genéricas. | `.env`, PHP Configuration, cabeceras del servidor | `APP_DEBUG=false`, `display_errors=Off`; respuestas 500 no muestran rutas, trazas ni versiones. |
| VULN-0006 | Crear una base y un usuario exclusivos en Hostinger. No usar `root`, no habilitar acceso remoto salvo lista blanca y no conceder `GRANT`, `FILE` ni privilegios administrativos. | hPanel MySQL, `.env` del servidor | La app migra y opera con su usuario; ese usuario no puede crear usuarios, otorgar privilegios ni leer otras bases. |

### Fase B — Identidad, permisos y fraude interno (P0)

| Hallazgo | Acción | Archivos principales | Prueba de aceptación |
|---|---|---|---|
| VULN-0007 | Añadir MFA obligatorio para Master, administradores y aprobadores. Preferir WebAuthn/passkeys o TOTP, con códigos de recuperación de un solo uso cifrados/hasheados y reautenticación para acciones críticas. | autenticación, modelo/migración de MFA, middleware y vistas | Una cuenta privilegiada sin MFA no puede entrar al área protegida ni aprobar operaciones. Se prueban enrolamiento, recuperación, revocación y step-up. |
| VULN-0008 | Aplicar contraseñas no comprometidas, límites por cuenta+IP+dispositivo y demoras progresivas. Añadir `temporary_password_expires_at`; invalidar contraseñas temporales vencidas y sesiones previas. | controladores Auth, `UserProvisioningService`, migración de usuarios, limitadores | Contraseñas comprometidas se rechazan; el límite sigue actuando aunque cambie la IP; una clave temporal vencida no autentica. |
| VULN-0009 | Exigir `users.assign_role` además de `users.create`/`users.update`. Impedir asignar un rol igual o superior al propio y validar empresa/estación en servidor. | `routes/web.php`, `CompanyUserController`, policies/services | Un rol personalizado con `users.update` pero sin `users.assign_role` recibe 403 y no puede asignar administrador. |
| VULN-0010 | Aplicar segregación de funciones: creador/solicitante no puede aprobar su propia compra, turno, anulación o ajuste sensible. Crear permisos separados y flujo de doble control. | `InventoryController`, `InventoryService`, `CashShiftService`, servicios de aprobación | Intentos de autoaprobación reciben 422/403; otro usuario autorizado puede aprobar; ambos actores quedan auditados. |

### Fase C — Integridad transaccional y lógica de negocio (P0)

| Hallazgo | Acción | Archivos principales | Prueba de aceptación |
|---|---|---|---|
| VULN-0011 | Mover validación y escritura de compras/ajustes a una sola transacción. Bloquear tanque y operación con `lockForUpdate()`, recalcular inventario dentro del bloqueo, comprobar capacidad/reserva y conservar idempotencia. | `InventoryController`, `InventoryService` | Pruebas concurrentes no permiten inventario negativo, sobre capacidad ni doble movimiento. Una colisión devuelve error controlado. |
| VULN-0012 | Conservar `operator_id` validado en lugar de reemplazarlo por el usuario autenticado; mantener `cashier_id` separado y comprobar que ambos pertenecen a la estación. | `SalesController`, `SalesService` | Una venta registra operador y cajero correctos; no acepta operador de otra estación o inactivo. |
| Prueba fallida | Corregir la regresión de autorización/anulación detectada por `SalesCashWorkflowTest`. | servicio/controlador de anulaciones y prueba | La suite completa pasa repetidamente con base limpia. |

### Fase D — Archivos, disponibilidad y contenido activo (P0)

| Hallazgo | Acción | Archivos principales | Prueba de aceptación |
|---|---|---|---|
| VULN-0013 | Limitar pedidos y bytes por cuenta/correo/IP/dispositivo; exigir verificación o CAPTCHA antes de persistir archivos; usar cuota global; borrar comprobantes de pedidos vencidos/rechazados mediante tarea programada. | checkout, limitadores, `ExpireCheckoutOrders`, filesystem | Una ráfaga distribuida no puede crecer el disco sin límite; archivos vencidos se eliminan; las métricas alertan antes de agotar cuota. |
| VULN-0014 | Guardar cargas en cuarentena, validar extensión, MIME y firma real, renombrar aleatoriamente, escanear con antivirus/CDR y servir como `attachment` desde un dominio aislado sin cookies. | controladores de documentos/pagos, servicio de escaneo, configuración filesystem | EICAR y archivos políglotas se rechazan; PDF/imagen válidos pasan; la descarga no se muestra inline ni ejecuta contenido activo. |

### Fase E — Evidencia, detección y defensa en profundidad (P1 obligatorio antes del GO)

| Hallazgo | Acción | Archivos principales | Prueba de aceptación |
|---|---|---|---|
| VULN-0015 | Registrar login fallido, bloqueo, denegación de autorización, cambio de rol, MFA, cargas rechazadas y errores inesperados. Enviar una copia a almacenamiento externo append-only/SIEM y alertar por umbrales. No registrar contraseñas, tokens ni documentos. | `LoginController`, manejador de excepciones, middleware, `AuditService`, logging | Los eventos aparecen con actor/IP/correlación; un administrador de la app no puede alterar la copia externa; una simulación dispara alerta. |
| VULN-0016 | Quitar `'unsafe-inline'` de CSP. Usar nonce por respuesta o hashes para scripts/estilos imprescindibles y activar primero `Content-Security-Policy-Report-Only`. | `SecurityHeaders`, layouts Blade y assets Vite | No hay violaciones en flujos normales y la CSP final no contiene `'unsafe-inline'`. |

## 4. Validación obligatoria antes de empaquetar

Ejecutar en una copia limpia con configuración de pruebas:

```powershell
C:\xampp\php\php.exe artisan optimize:clear
C:\xampp\php\php.exe artisan test
C:\xampp\php\php.exe C:\xampp\php\composer.phar audit --locked
npm ci
npm audit
npm run build
C:\xampp\php\php.exe artisan view:cache
C:\xampp\php\php.exe artisan route:list
C:\xampp\php\php.exe artisan schedule:list
```

Añadir pruebas automatizadas para cada fila del plan y pruebas manuales desde una máquina distinta. El resultado se conserva como evidencia de liberación.

## 5. Artefacto que se subirá

El archivo de código será:

`glp-control-release-1.0.0.zip`

**Este archivo ya fue generado y verificado en `release/glp-control-release-1.0.0.zip`.**

Contenido permitido del ZIP:

- `app/`
- `bootstrap/` sin cachés locales
- `config/`
- `database/migrations/` y el seeder productivo de control de acceso
- `lang/`
- `public/`, incluyendo `public/build/` compilado
- `resources/`
- `routes/`
- `storage/` solo con directorios vacíos necesarios y `.gitignore`
- `artisan`, `composer.json` y `composer.lock`

Contenido prohibido:

- `.env`, `.env.backup`, `.env.production` o cualquier secreto;
- `backups/`, archivos `.sql`, `.zip` de respaldo o exportaciones de clientes;
- `.git/`, `.github/` si no es necesaria, logs y cachés;
- `storage/app/private/*`, sesiones, vistas compiladas y archivos temporales;
- `node_modules/`, pruebas, PHPUnit, documentación interna y datos demo;
- `vendor/` si Composer se ejecutará por SSH en Hostinger.

No se debe subir el respaldo local `glp_control-20260729-160151.sql`: contiene estado local y datos que no pertenecen a una base productiva limpia.

## 6. Estructura segura en Hostinger

Como la raíz pública habitual de Hostinger es `public_html`, separar la aplicación así:

```text
/home/uXXXX/domains/dominio.tld/
├── glp-control/                 # aplicación privada
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── resources/
│   ├── routes/
│   ├── storage/
│   ├── vendor/
│   ├── .env                    # creado en servidor, nunca en el ZIP
│   └── artisan
└── public_html/                # único contenido accesible desde Internet
    ├── build/
    ├── index.php
    ├── .htaccess
    └── archivos públicos estrictamente necesarios
```

El `public_html/index.php` debe adaptar las tres rutas de Laravel y declarar la
raíz pública real:

```php
if (file_exists($maintenance = __DIR__.'/../glp-control/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../glp-control/vendor/autoload.php';
$app = require_once __DIR__.'/../glp-control/bootstrap/app.php';
$app->usePublicPath(__DIR__);
```

No colocar toda la aplicación dentro de `public_html` y no usar una redirección como sustituto de la separación física.

## 7. Puesta en marcha en Hostinger

1. Crear el dominio/subdominio y activar SSL antes de habilitar tráfico.
2. Seleccionar PHP 8.3 o superior y comprobar extensiones con `composer check-platform-reqs`.
3. Crear base y usuario exclusivos desde hPanel con contraseña aleatoria larga.
4. Subir `glp-control-release-1.0.0.zip` al directorio del dominio, **un nivel por encima de `public_html`**, y extraerlo como `glp-control/`.
5. Copiar únicamente el contenido de `glp-control/public/` a `public_html/` y adaptar las dos rutas de `index.php` mostradas arriba.
6. Crear `.env` directamente en `glp-control/` con `APP_ENV=production`, `APP_DEBUG=false`, URL HTTPS, cookies seguras, credenciales MySQL, correo y valores de producción. Generar una `APP_KEY` nueva si la base empieza vacía.
7. Ejecutar por SSH dentro de `glp-control/`:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan db:seed --class=AccessControlSeeder --force
php artisan system:master:create seguridad@dominio.tld --name="Administrador Master"
php artisan optimize
php artisan migrate:status
php artisan schedule:list
```

Los documentos actuales se sirven mediante controladores desde almacenamiento
privado, por lo que no se debe crear un enlace público a `storage/app/private`.
Si en el futuro se usa el disco `public`, el enlace debe apuntar únicamente a
`storage/app/public` y crearse expresamente dentro de `public_html`.

No ejecutar `php artisan db:seed` sin `--class` mientras `DatabaseSeeder` contenga o pueda volver a contener datos de demostración.

8. Dar escritura solo a `storage/` y `bootstrap/cache/`; el resto debe quedar de solo lectura para el proceso web cuando el plan lo permita.
9. Configurar cron cada minuto con la ruta real privada:

```text
/usr/bin/php /home/uXXXX/domains/dominio.tld/glp-control/artisan schedule:run
```

10. Configurar el procesamiento de cola compatible con el plan Hostinger, por ejemplo un cron frecuente con `queue:work --stop-when-empty`, y verificar correos y trabajos fallidos.
11. Crear un respaldo manual previo a la apertura y demostrar una restauración en staging.
12. Ejecutar pruebas de humo y seguridad desde Internet antes de cambiar DNS o permitir clientes.

## 8. Pruebas de humo de producción

- `/up` responde correctamente sin revelar versiones.
- login, MFA, cambio y recuperación de contraseña funcionan por correo real;
- Master, administrador, supervisor, cajero y auditor reciben únicamente sus permisos;
- autoaprobaciones y escalación de rol son rechazadas;
- venta, cierre de caja, compra, inventario y anulaciones conservan actores y trazabilidad;
- cargas válidas pasan por cuarentena/escaneo y las maliciosas se rechazan;
- scheduler genera alertas y expira/limpia pedidos;
- la cola entrega correo y registra trabajos fallidos;
- las rutas sensibles responden 404/403;
- HSTS, CSP, cookies y cabeceras de seguridad están presentes;
- respaldo y restauración conservan base y archivos privados sin hacerlos públicos.
