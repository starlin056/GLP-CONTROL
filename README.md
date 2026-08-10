# GLP Control

**Software comercial para estaciones de GLP**

Controle cada galón, cada venta y cada decisión desde una plataforma centralizada para la operación completa de la estación.

![GLP Control — portada del sistema](portada.png)

## Tabla de contenidos

1. [Qué es](#qué-es)
2. [Módulos del sistema](#módulos-del-sistema)
3. [Arquitectura](#arquitectura)
4. [Stack tecnológico](#stack-tecnológico)
5. [Seguridad](#seguridad)
6. [Instalación local (XAMPP)](#instalación-local-xampp)
7. [Verificación](#verificación)
8. [Continuar el desarrollo](#continuar-el-desarrollo)
9. [Producción y Hostinger](#producción-y-hostinger)
10. [Documentación](#documentación)
11. [Advertencias](#advertencias)

---

## Qué es

GLP Control es una plataforma web **multiempresa** para administrar estaciones de gas licuado de petróleo. Centraliza ventas, inventario, dispensadores, compras, caja, facturación, mantenimiento, reportes, auditoría, usuarios, roles, licencias y contratación comercial.

Hay dos tipos de acceso:

| Tipo | Alcance |
|---|---|
| **Master** | Administra el producto: empresas, licencias, planes, pagos, roles globales y auditoría. No pertenece a una empresa. |
| **Usuario de empresa** | Opera solo los datos de su empresa y estación, según rol, licencia activa y permisos. |

La landing pública (`/`) presenta el producto, planes en DOP y el flujo de contratación. El panel autenticado concentra la operación diaria de la estación.

---

## Módulos del sistema

| Módulo | Qué cubre |
|---|---|
| **Panel principal** | Resumen de estación, tanque, inventario teórico, ventas del día y estado operativo. |
| **Ventas / POS** | Registro de ventas, facturas y verificación pública mediante QR. |
| **Inventario y tanques** | Lecturas físicas, inventario teórico, reservas, ajustes autorizados y alertas. |
| **Dispensadores** | Código, estado, totalizadores, calibración y precio por galón. |
| **Compras** | Borradores, aprobación, recepción, costos y documentos privados. |
| **Proveedores** | Alta, datos fiscales, contacto y activación/desactivación. |
| **Turnos y caja** | Apertura, movimientos, conciliación y cierre sin diferencias. |
| **Facturación** | Plantillas, control fiscal, verificación y datos de empresa. |
| **Mantenimiento** | Tareas preventivas, recordatorios y seguimiento. |
| **Reportes** | Análisis operativo y comercial de la estación. |
| **Empresa / usuarios** | Perfil de empresa, usuarios, roles y permisos por módulo. |
| **Auditoría** | Trazabilidad de acciones sensibles (global Master y por empresa). |
| **Master comercial** | Empresas, licencias, planes, checkout, transferencias y activaciones. |
| **Seguridad de acceso** | Auth, MFA, cambio obligatorio de contraseña y licencias controladas. |

### Flujo comercial (sitio público)

1. El cliente elige un plan activo.
2. Registra responsable, empresa y estación.
3. Paga por transferencia bancaria y sube el comprobante.
4. Master revisa y aprueba.
5. El sistema crea de forma idempotente empresa, estación, licencia, administrador y asiento.

CardNET está preparado a nivel de abstracción, pero permanece **deshabilitado** hasta afiliación, cliente certificado y certificación oficial.

---

## Arquitectura

```mermaid
flowchart TD
  browser[Navegador]
  routes[Rutas web CSRF y rate limits]
  middleware[Middleware acceso licencia tenant MFA]
  controllers[Controladores y validacion]
  services[Servicios de negocio]
  models[Modelos Eloquent]
  mysql[(MySQL)]
  privateStorage[storage/app/private]

  browser --> routes
  routes --> middleware
  middleware --> controllers
  controllers --> services
  services --> models
  models --> mysql
  services --> privateStorage
```

### Separación Master / tenant

- Rutas `/master/*`: solo cuenta Master.
- Rutas de empresa: exigen usuario activo, empresa activa, licencia vigente, asiento de licencia y permiso del rol.
- Los datos se aíslan por `company_id` y `station_id`.

### Directorios clave

| Ruta | Responsabilidad |
|---|---|
| `app/Http/Controllers` | Entradas web, validación y autorización. |
| `app/Http/Controllers/Master` | Administración global Master. |
| `app/Http/Middleware` | Acceso, HTTPS, MFA, tenant, cabeceras. |
| `app/Services` | Reglas de negocio transaccionales. |
| `app/Services/Payments` | Checkout, pasarelas, activación e incidencias. |
| `database/migrations` | Esquema versionado. |
| `resources/views` | Pantallas Blade. |
| `routes/web.php` | Rutas públicas, autenticadas, Master y tenant. |
| `storage/app/private` | Logos, comprobantes y adjuntos privados. |
| `tests/Feature` | Pruebas de flujos críticos. |

---

## Stack tecnológico

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.2+, Laravel 12 |
| Base de datos | MySQL |
| Interfaz | Blade, Tailwind CSS 4 |
| Activos | Vite 7 |
| ORM | Eloquent |
| Auth | Sesiones web de Laravel |
| Sesiones / caché / cola | Driver `database` |
| QR | `endroid/qr-code` |
| Pruebas | PHPUnit 11 |
| Entorno local comprobado | Windows, Apache, XAMPP |

---

## Seguridad

Implementado en el código:

- Hash seguro de contraseñas y política fuerte (mínimo 10 caracteres, mayúsculas, minúsculas, números y símbolos).
- Contraseñas temporales de un solo uso con `must_change_password`.
- MFA (TOTP) con protección contra reutilización de códigos.
- Invalidación de sesiones al cambiar contraseña, suspender acceso o desactivar roles.
- CSRF, regeneración de sesión al login y sesiones cifradas.
- Permisos por acción; ocultar el menú **no** sustituye la autorización de la ruta.
- Separación multiempresa y por estación.
- Confirmación de contraseña Master en operaciones financieras sensibles.
- Rate limiting en login, checkout y verificaciones públicas.
- Transacciones, bloqueos de fila e idempotencia en activaciones y movimientos.
- Archivos privados con validación de tipo/tamaño y hashes SHA-256.
- Cifrado de datos bancarios e identificación en configuración de pagos.
- Cadena de integridad en auditoría.
- Cabeceras de seguridad: CSP, `X-Frame-Options: DENY`, `nosniff`, referrer y permissions policy; HSTS en HTTPS de producción.
- Páginas de error personalizadas (403, 404, 419, 429, 500, 503).

En producción debe usarse HTTPS, `APP_ENV=production`, `APP_DEBUG=false`, cookies seguras, usuario MySQL con privilegios mínimos y rotación de secretos.

Detalle completo: [DOCUMENTACION_SISTEMA.md](DOCUMENTACION_SISTEMA.md) (sección Seguridad) y [PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md](PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md).

---

## Instalación local (XAMPP)

### Requisitos

- PHP 8.2+ (en XAMPP: `C:\xampp\php\php.exe`)
- Composer 2
- MySQL 8 compatible
- Node.js y npm
- Apache con `mod_rewrite`

### Paso 1 — Obtener el código

```powershell
git clone https://github.com/starlin056/glp-control.git
cd glp-control
```

Si ya trabaja en el árbol local:

```powershell
cd "C:\xampp\htdocs\dispensadora de GLP\laravel-app"
```

### Paso 2 — Dependencias PHP y frontend

```powershell
composer install
Copy-Item .env.example .env
C:\xampp\php\php.exe artisan key:generate
npm install
```

### Paso 3 — Base de datos

1. Cree la base `glp_control` y un usuario MySQL de aplicación (no use `root` en producción).
2. Configure en `.env` al menos:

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

No publique credenciales reales en el repositorio ni en capturas.

### Paso 4 — Migrar, enlazar storage y compilar

```powershell
C:\xampp\php\php.exe artisan migrate --force
C:\xampp\php\php.exe artisan storage:link
npm run build
```

### Paso 5 — Primera cuenta Master

```powershell
C:\xampp\php\php.exe artisan system:master:create master@su-dominio.com --name="Administrador Master"
```

La contraseña temporal aparece **una sola vez**. Debe cambiarse en el primer acceso. No asigne empresa, estación ni licencia a la cuenta Master.

### Paso 6 — Abrir la aplicación

```text
http://localhost/dispensadora%20de%20GLP/laravel-app/public/
```

- Landing: `/`
- Login empresa: `/login`
- Login Master: `/master/login`

Guía ampliada: [INSTALACION_Y_OPERACION.md](INSTALACION_Y_OPERACION.md).

---

## Verificación

```powershell
C:\xampp\php\php.exe artisan test
npm run build
C:\xampp\php\php.exe artisan migrate:status
C:\xampp\php\php.exe artisan schedule:list
```

Estado de referencia documentado: **32 pruebas aprobadas** y **224 aserciones** (validación local).

Comandos de negocio programados (cada hora, con `withoutOverlapping`):

| Comando | Función |
|---|---|
| `maintenance:reminders` | Recordatorios de mantenimiento |
| `inventory:alerts` | Alertas de inventario bajo/crítico |
| `payments:expire-orders` | Vencimiento de órdenes impagas |

En desarrollo puede usar `php artisan schedule:work`. Con cola `database`, mantenga `php artisan queue:work`.

---

## Continuar el desarrollo

### Flujo diario recomendado

1. Crear rama o trabajar sobre `master` según su flujo de equipo.
2. Levantar assets en caliente mientras edita vistas/CSS/JS:

```powershell
npm run dev
```

3. Aplicar migraciones nuevas:

```powershell
C:\xampp\php\php.exe artisan migrate
```

4. Escribir o actualizar pruebas en `tests/Feature` para el flujo tocado.
5. Validar antes de integrar:

```powershell
C:\xampp\php\php.exe artisan test
npm run build
```

6. Limpiar cachés si cambió configuración:

```powershell
C:\xampp\php\php.exe artisan optimize:clear
```

### Dónde implementar cambios

| Necesidad | Dónde empezar |
|---|---|
| Nueva pantalla o ajuste UI | `resources/views`, `resources/css`, `resources/js` |
| Nueva ruta / permiso | `routes/web.php`, seeders de permisos, middleware |
| Regla de negocio | `app/Services` (preferir servicios sobre lógica en controladores) |
| Nuevo módulo Master | `app/Http/Controllers/Master` + vistas `resources/views/master` |
| Pagos / checkout | `app/Services/Payments` |
| Esquema de datos | `database/migrations` |
| Prueba de regresión | `tests/Feature` |

### Convenciones

- Mantener transacciones e idempotencia en operaciones financieras e inventario.
- No guardar secretos en el código; use `.env` y los ejemplos `.env.example` / `.env.hostinger.example`.
- No ejecutar `migrate:fresh` sobre datos reales.
- Tras desplegar código con colas: `php artisan queue:restart`.
- Documentar cambios operativos en los `.md` correspondientes cuando afecten instalación, seguridad o pagos.

### Empaquetado de release (Hostinger)

Existe el script [`scripts/build-hostinger-release.ps1`](scripts/build-hostinger-release.ps1) para generar el ZIP de liberación fuera del árbol de la app. Detalle en [DESPLIEGUE_HOSTINGER.md](DESPLIEGUE_HOSTINGER.md).

---

## Producción y Hostinger

Checklist mínimo:

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con HTTPS.
2. Correo SMTP/transaccional real (`MAIL_MAILER=log` no entrega).
3. Scheduler cada minuto y worker de cola si aplica.
4. Solo `public/` (o `public_html/`) expuesto; el resto de la app fuera del document root.
5. Respaldos de MySQL y de `storage/app/private`.
6. Validar con `php artisan mail:diagnose correo@destino.com --send` y `php artisan security:preflight` cuando corresponda.

Documentos:

- [DESPLIEGUE_HOSTINGER.md](DESPLIEGUE_HOSTINGER.md)
- [PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md](PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md)
- [PAGOS_PRODUCCION.md](PAGOS_PRODUCCION.md)

---

## Documentación

| Documento | Contenido |
|---|---|
| [DOCUMENTACION_SISTEMA.md](DOCUMENTACION_SISTEMA.md) | Arquitectura, módulos, seguridad, datos, roles, licencias y pagos. |
| [MANUAL_USUARIO.md](MANUAL_USUARIO.md) | Uso paso a paso para Master, administradores, cajeros y demás roles. |
| [INSTALACION_Y_OPERACION.md](INSTALACION_Y_OPERACION.md) | Instalación, scheduler, colas, correo, respaldos y operación. |
| [PAGOS_PRODUCCION.md](PAGOS_PRODUCCION.md) | Transferencias, correo y preparación segura de CardNET. |
| [DESPLIEGUE_HOSTINGER.md](DESPLIEGUE_HOSTINGER.md) | Empaque y despliegue en Hostinger. |
| [PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md](PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md) | Plan de seguridad y despliegue. |
| [output/pdf/MANUAL_USUARIO_GLP_CONTROL_PREMIUM.pdf](output/pdf/MANUAL_USUARIO_GLP_CONTROL_PREMIUM.pdf) | Manual de usuario en PDF. |
| [.env.example](.env.example) | Catálogo de variables sin secretos. |

---

## Advertencias

- Nunca publique `.env`, contraseñas temporales, dumps con datos reales ni `vendor`/`node_modules` como fuente de verdad.
- No use `migrate:fresh` ni importe SQL con `DROP TABLE` sobre una base productiva con datos.
- Configure un proveedor de correo real antes de operar recuperación de contraseña o notificaciones.
- CardNET no debe habilitarse hasta completar afiliación, integración certificada y pruebas.
- Valide la configuración fiscal dominicana con el responsable contable y la normativa vigente.
- Mantenga respaldos cifrados de MySQL y de archivos privados.
