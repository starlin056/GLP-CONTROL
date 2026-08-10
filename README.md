# GLP Control

Plataforma web multiempresa para administrar estaciones de GLP. Incluye operación comercial, inventario, compras, ventas, caja, facturación, mantenimiento, auditoría, usuarios, roles, licencias y contratación mediante transferencia bancaria.

## Documentación

Toda la documentación se encuentra en la raíz del proyecto:

| Documento | Contenido |
|---|---|
| [DOCUMENTACION_SISTEMA.md](DOCUMENTACION_SISTEMA.md) | Arquitectura, módulos, seguridad, datos, roles, licencias, pagos y estado funcional completo. |
| [MANUAL_USUARIO.md](MANUAL_USUARIO.md) | Uso paso a paso para Master, administradores, cajeros y demás usuarios. |
| [INSTALACION_Y_OPERACION.md](INSTALACION_Y_OPERACION.md) | Instalación local, configuración, scheduler, colas, respaldos y producción. |
| [PAGOS_PRODUCCION.md](PAGOS_PRODUCCION.md) | Transferencias, correo transaccional y preparación segura de CardNET. |

## Tecnologías

- Laravel 12 y PHP 8.2 o superior.
- MySQL.
- Blade, Tailwind CSS 4 y Vite.
- Sesiones, caché y colas mediante base de datos.
- PHPUnit para pruebas automatizadas.
- `endroid/qr-code` para códigos QR.

## Inicio rápido en XAMPP

```powershell
cd "C:\xampp\htdocs\dispensadora de GLP\laravel-app"
C:\xampp\php\php.exe artisan migrate --force
npm install
npm run build
C:\xampp\php\php.exe artisan storage:link
```

URL local:

```text
http://localhost/dispensadora%20de%20GLP/laravel-app/public/
```

Crear la primera cuenta Master:

```powershell
C:\xampp\php\php.exe artisan system:master:create master@su-dominio.com --name="Administrador Master"
```

La contraseña temporal aparece una sola vez y debe cambiarse en el primer acceso.

## Verificación

```powershell
C:\xampp\php\php.exe artisan test
npm run build
C:\xampp\php\php.exe artisan migrate:status
C:\xampp\php\php.exe artisan schedule:list
```

Estado validado al 29 de julio de 2026: **32 pruebas aprobadas y 224 aserciones**.

## Advertencias de producción

- No publicar el archivo `.env` ni contraseñas temporales.
- Usar HTTPS, `APP_ENV=production`, `APP_DEBUG=false` y cookies seguras.
- Configurar un proveedor de correo real; `MAIL_MAILER=log` no entrega correos.
- Validar la conexión con `C:\xampp\php\php.exe artisan mail:diagnose correo@destino.com --send`.
- CardNET permanece deshabilitado hasta completar afiliación, integración y certificación.
- Validar la configuración fiscal dominicana con el responsable contable y la normativa vigente.
- Mantener respaldos de MySQL y de `storage/app/private`.
