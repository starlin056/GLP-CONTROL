# Registro de Cambios (Changelog)

Todos los cambios relevantes de **GLP Control** se documentan en este archivo siguiendo el formato [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y control semántico de versiones.

---

## [1.0.0.2] — 2026-11-05

### Agregado
- **Producción Oficial DGII e-CF (`MSellerWebhookController`)**:
  - Soporte de verificación de estado `GET /webhooks/mseller/ecf` para validación de conectividad del receptor.
  - Filtrado inteligente y registro auditado de eventos de prueba (`"test": true` y cabecera `X-Ecf-Test`) en entornos productivos sin contaminar documentos contables reales.
  - Resolución jerárquica de firmas HMAC-SHA256 multi-tenant: búsqueda por RNC emisor, respaldo por subcuentas con secreto configurado y fallback seguro a configuración global.
- **Diagnóstico e-CF desde Panel Master (`Master\CompanyController`)**:
  - Nuevo endpoint y acción `POST /master/companies/{company}/mseller/test-invoice` para validar esquemas E32 directamente contra el entorno activo de la subcuenta (`TesteCF`, `CerteCF` o `eCF`).
  - Indicadores visuales de estado de configuración para secretos cifrados (`Contraseña`, `API Keys` por entorno y `Webhook Signing Secret`) sin exponer valores sensibles en texto plano en el DOM.
- **Documentación y Trazabilidad**:
  - Incorporación de `CHANGELOG.md` y reporte ejecutivo de estado en `docs/ESTADO_PROYECTO.md`.
  - Script SQL idempotente de migración delta para entornos productivos (`database/sql/migracion_produccion_delta_2026_10_28.sql`).

### Mejorado
- **Flujo de Recuperación y Seguridad de Contraseñas**:
  - Rediseño integral de las vistas `auth/forgot-password.blade.php`, `auth/reset-password.blade.php` y `auth/force-password.blade.php` alineadas con la identidad visual corporativa de GLP Control, carga de recursos compilados con Vite y compatibilidad estricta con políticas `Content-Security-Policy` (`nonce`).
- **Aislamiento Multi-Tenant (`Company` y `MSellerEcfService`)**:
  - Refuerzo en `hasCustomMsellerCredentials()` para detectar credenciales propias configuradas por clave API o contraseña cifrada AES-256.
  - Resiliencia en la verificación criptográfica local de certificados digitales `.p12` / `.pfx` y sincronización exacta de fechas de vigencia.
- **Empaquetado de Despliegue (`scripts/build_full_package.php` y `build-hostinger-release.ps1`)**:
  - Automatización de paquetes de actualización `1.0.0.2` excluyendo estrictamente archivos `.env` para preservar configuraciones productivas en Hostinger, incluyendo generación de `build.zip` y sumas `SHA256SUMS`.

### Seguridad
- **Cabeceras CSP (`SecurityHeaders`)**: Inclusión explícita de dominios autorizados de facturación electrónica y endurecimiento de reglas de orígenes permitidos.
- **Proveedores de Aplicación (`AppServiceProvider`)**: Validación reforzada de entorno y rutas públicas en despliegues compartidos o dedicados.

---

## [1.0.0.1] — 2026-10-28

### Agregado
- Integración nativa multi-tenant con **MSeller e-CF** para emisión de los 10 tipos de Comprobantes Fiscales Electrónicos de la DGII (`E31` a `E47`).
- Validador en línea de RNC/Cédula contra el padrón oficial de la DGII con bloqueo de inmutabilidad sobre la Razón Social Legal.
- Carga verificada en memoria de certificados digitales `.p12` / `.pfx` sin persistencia local de claves privadas.
- Esquema comercial de doble capa para licencias: cuota de comprobantes incluidos (`max_fiscal_invoices`), cálculo automático de excedentes (`extra_fiscal_invoice_price`) y tope duro mayorista (`hard_max_fiscal_invoices`).
- Modo de contingencia fiscal conforme al Decreto 587-24 y Norma General 01-2020 de la DGII.
- Reorganización integral de documentación técnica bajo el directorio `docs/`.

---

## [1.0.0] — 2026-08-10

### Agregado
- Lanzamiento base de **GLP Control SaaS**: Punto de Venta (POS) en pista, gestión de tanques horizontales y dispensadores, turnos ciegos de caja, inventario, compras, cotizaciones, cuentas por cobrar, control de acceso basado en roles (RBAC), autenticación 2FA con dispositivos de confianza, soporte PWA y panel administrativo Master.

