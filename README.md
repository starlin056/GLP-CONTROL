# GLP Control

**Plataforma SaaS Multi-Empresa para Estaciones de GLP con Facturación Electrónica DGII (Ley 32-23)**

Control integral de despacho en pista, tanques de GLP, dispensadores, turnos de caja, inventario, compras, cuentas por cobrar, licenciamiento comercial y facturación electrónica nativa autorizada por la DGII.

![GLP Control — Portada del Sistema](portada.png)

[![Version](https://img.shields.io/badge/version-v1.0.0.3-2563EB?style=flat&logo=git&logoColor=white)](CHANGELOG.md)
[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat&logo=php&logoColor=white)](https://php.net)
[![Laravel Version](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=flat&logo=laravel&logoColor=white)](https://laravel.com)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4.x-06B6D4?style=flat&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Vite](https://img.shields.io/badge/Vite-7.x-646CFF?style=flat&logo=vite&logoColor=white)](https://vitejs.dev)
[![DGII Compliance](https://img.shields.io/badge/DGII_e--CF-Ley_32--23_%7C_Dec._587--24-059669?style=flat&logo=shield&logoColor=white)](https://dgii.gov.do)
[![PWA Ready](https://img.shields.io/badge/PWA-Ready-5A0FC8?style=flat&logo=pwa&logoColor=white)](https://web.dev/progressive-web-apps/)
[![Test Suite](https://img.shields.io/badge/Tests-209_passed_%7C_1807_assertions-16A34A?style=flat&logo=checkmarx&logoColor=white)](tests)

<details>
<summary><strong>Ver captura completa del portal comercial actual (Landing Page)</strong></summary>
<br>
<p align="center">
  <img src="docs/vista-landing-completa.png" alt="GLP Control — Vista completa del portal comercial" width="100%">
</p>
</details>

---

## Tabla de Contenidos

1. [Descripción General](#descripción-general)
2. [Módulos Principales del Sistema](#módulos-principales-del-sistema)
3. [Facturación Electrónica DGII (e-CF)](#facturación-electrónica-dgii-e-cf)
4. [Esquema Comercial y Licenciamiento](#esquema-comercial-y-licenciamiento)
5. [Arquitectura y Seguridad](#arquitectura-y-seguridad)
6. [Requisitos del Sistema](#requisitos-del-sistema)
7. [Instalación Local](#instalación-local)
8. [Despliegue en Producción (Hostinger / VPS)](#despliegue-en-producción-hostinger--vps)
9. [Pruebas Automatizadas](#pruebas-automatizadas)
10. [Estructura del Proyecto](#estructura-del-proyecto)
11. [Documentación Adicional](#documentación-adicional)

---

## Descripción General

**GLP Control** es una solución ERP y Punto de Venta (POS) multi-inquilino (*multi-tenant*) de grado industrial, diseñada exclusivamente para la comercialización de gas licuado de petróleo (GLP) al por menor y mayor en la República Dominicana.

La plataforma resuelve la complejidad operativa y regulatoria del sector:
- **Aislamiento Multi-Empresa Estricto**: Cada estación u operadora gestiona sus propios datos comerciales, usuarios, estaciones, dispensadores y configuraciones fiscales.
- **Acceso Master Global**: Un panel administrativo independiente para gestionar el ecosistema SaaS, cobro de licencias, cupos fiscales, planes comerciales, aprobaciones de pago y auditoría global.
- **Punto de Venta de Alta Velocidad (POS)**: Despacho ágil en pista con emisión síncrona de comprobantes e-CF en menos de 6 segundos, tickets térmicos con código QR firmado y código de seguridad oficial.
- **Cumplimiento Tributario Integral**: Implementación estricta de la **Ley 32-23 de Facturación Electrónica**, el **Decreto 587-24** y la **Norma General 01-2020** de la DGII.

---

## Módulos Principales del Sistema

| Módulo | Alcance y Funcionalidad |
|---|---|
| **Punto de Venta (POS en Pista)** | Despacho por galones o monto en RD\$, selección de dispensador/tanque, cálculo automático de ITBIS, verificación obligatoria de RNC para ventas $\ge$ RD\$ 250,000 en E32, tickets térmicos de 80 mm, PDF A4 y envío automático por correo al cliente. |
| **Facturación e-CF** | Emisión oficial, Representación Impresa (RI) normativa DGII, consulta y sincronización directa de estatus, conciliación por lotes contra DGII (`ecf:reconcile-dgii`), diagnóstico de rechazos, anulación de secuencias (`ANECF`) y certificación asistida. |
| **Exportación de Facturas** | Exportación contable en paquete `.zip` por streaming de bajo consumo (`StreamingZipWriter`), PDF consolidado multipágina (hasta 200 facturas), libro Microsoft Excel nativo `.xlsx` de 3 hojas (`XlsxWorkbookWriter`), preparación progresiva por lotes y envío por correo con respaldo por enlace firmado. |
| **Respaldos Fiscales y Correo** | Respaldos fiscales automáticos mensuales (`backups:send-monthly`) y al renovar licencia en `.zip` organizados por mes y tipo de comprobante (PDFs + CSV contable), además de envío automático o reenvío manual de facturas PDF/XML al cliente. |
| **Turnos y Caja** | Apertura con fondo base, movimientos de entrada/salida, arqueo ciego, conciliación por método de pago (efectivo, tarjetas, transferencias, crédito) y **tarjeta de conciliación fiscal e-CF del turno**. |
| **Inventario y Tanques** | Medición física de tanques horizontales cilíndricos, cálculo de galones teóricos, calibración geométrica, mermas operativas y alertas preventivas de nivel crítico. |
| **Dispensadores y Mangueras** | Monitoreo de totalizadores electrónicos y mecánicos, precios configurables por galón, control de estados (disponible, en servicio, calibración, inactivo) y registro de lecturas. |
| **Clientes y Cuentas por Cobrar** | Padrón de clientes con validación automática en DGII, límites de crédito, plazos de pago, registro de recibos de cobro y amortización de facturas a crédito. |
| **Cotizaciones** | Creación de propuestas comerciales con precios y descuentos por galón, historial de estados y **conversión a factura de venta en un solo clic** sin duplicidad. |
| **Compras y Proveedores** | Órdenes de compra de GLP a granel, edición de compras con gestión de adjuntos, recepción de camiones cisterna, actualización automática del costo promedio por galón y cuentas por pagar. |
| **Mantenimiento** | Control preventivo y correctivo de dispensadores, válvulas, bombas y extintores, con notificaciones programadas. |
| **Reportes y Analítica** | Indicadores de ventas por turno, día y mes, galones despachados, márgenes brutos, comparativas entre dispensadores y exportación tabular. |
| **Panel Master SaaS** | Aprovisionamiento de empresas, asignación de planes, licencias comerciales con cálculo de ciclo e-CF, sincronización automática de entorno con el Motor e-CF, respaldos fiscales por empresa, catálogo de módulos (`SystemModule`), registro de pagos y auditoría centralizada. |

---

## Facturación Electrónica DGII (e-CF)

GLP Control integra un motor multi-tenant para facturación electrónica conforme a los requerimientos de la Dirección General de Impuestos Internos (DGII):

```mermaid
flowchart LR
    A[Venta POS en Pista] --> B[EcfPayloadBuilder]
    B --> C{Umbral RD$ 250k?}
    C -->|Sí / Requiere RNC| D[Validador MegaPlus DGII]
    C -->|No / Consumo Final| E[Generación E32 1-a-1]
    D --> E
    E --> F[MSellerEcfService]
    F --> G[Cifrado TLS + Token Seguro]
    G --> H[MSeller e-CF / DGII]
    H --> I[Respuesta con QR y Cód. Seguridad]
    I --> J[Impresión Ticket Térmico 80mm]
```

### 1. Los 10 Tipos Oficiales de e-CF Soportados
- **E31** — Factura de Crédito Fiscal Electrónica.
- **E32** — Factura de Consumo Electrónica (MSeller gestiona el RFCE 1-a-1 y resguardo XML de 10 años).
- **E33** — Nota de Débito Electrónica.
- **E34** — Nota de Crédito Electrónica (con cálculo automático de plazo > 30 días según normativa).
- **E41** — Compras Electrónicas.
- **E43** — Gastos Menores Electrónico.
- **E44** — Regímenes Especiales de Tributación Electrónico.
- **E45** — Gubernamental Electrónico.
- **E46** — Exportaciones Electrónico.
- **E47** — Pagos al Exterior Electrónico.

### 2. Validador Oficial de RNC en Línea
- Integración nativa con la API oficial del padrón de contribuyentes de la DGII (vía MegaPlus).
- **Inmutabilidad legal**: Al consultar el RNC, la **Razón Social Legal** (`legal_name`) se autocompleta con el nombre registrado en la DGII y se bloquea contra edición manual.
- Los clientes solo pueden modificar datos comerciales (`trade_name`, dirección, teléfono), garantizando que no se emitan e-CF con razones sociales alteradas.
- Una vez la estación entra en producción electrónica, el RNC queda estrictamente bloqueado.

### 3. Carga Segura de Certificados Digitales `.p12` / `.pfx`
- Formulario de instalación directa en [`/company`](resources/views/company/index.blade.php) y en el panel Master.
- **Cero persistencia de claves privadas**: El archivo `.p12` y su contraseña se verifican localmente en memoria (`openssl_pkcs12_read`) y se transmiten vía `multipart/form-data` cifrado con KMS a la subcuenta de facturación.
- Nunca se almacenan certificados ni claves privadas en disco ni en base de datos local de GLP Control.

### 4. Contingencia Fiscal (Decreto 587-24 / Norma 01-2020)
- **Falla de Conectividad**: Encolamiento automático con reintento seguro durante la ventana legal de 72 horas.
- **Contingencia Serie B**: Soporte de emisión física extraordinaria (hasta 15 días) con registro posterior del motivo de auditoría y reemplazo de comprobante (`replaced_ncf`).
- **Inmutabilidad Fiscal**: Guardia a nivel de modelo que impide eliminar o alterar documentos aceptados o en proceso ante la DGII.

### 5. Representación Impresa (RI), Conciliación DGII y Exportación Contable
- **RI Normativa (80 mm y PDF A4)**: Generación de Representación Impresa con e-NCF, código QR oficial DGII con fecha/hora/segundos y código de seguridad, aplicando fecha de vencimiento obligatoria en E31 y omitiéndola en E32 conforme a normativa.
- **Conciliación por Lotes y Diagnóstico**: Reconciliación cursorizada de comprobantes pendientes contra la DGII (`php artisan ecf:reconcile-dgii` y desde Empresa/Master) preservando códigos de seguridad, junto con botón de sincronización directa y diagnóstico detallado de rechazos en el detalle de venta.
- **Exportación y Respaldos Fiscales**: Descarga masiva en `.zip` por streaming (`StreamingZipWriter`), PDF consolidado multipágina y Excel nativo `.xlsx` de 3 hojas (`XlsxWorkbookWriter`), además de envío automático de facturas por correo al cliente y respaldos fiscales mensuales programados (`php artisan backups:send-monthly`).

---

## Esquema Comercial y Licenciamiento

El sistema implementa una arquitectura comercial de **doble capa** que protege tanto al proveedor de la plataforma como a las estaciones clientes:

1. **Cuota Fiscal Incluida (`max_fiscal_invoices`)**: Comprobantes e-CF incluidos en el plan mensual contratado en GLP Control (ej. 150 comprobantes).
2. **Excedente Facturable (`extra_fiscal_invoice_price`)**: Emisiones por encima del límite incluido se acumulan a la tarifa pactada en DOP y se liquidan automáticamente en la orden de renovación (`CheckoutOrder`).
3. **Tope Mayorista de Protección (`hard_max_fiscal_invoices`)**: Límite estricto (ej. 500 comprobantes) que bloquea nuevas emisiones al alcanzar el tope del plan mayorista subyacente, impidiendo sobrecostos imprevistos.

---

## Arquitectura y Seguridad

### Diagrama de Flujo del Sistema

```mermaid
flowchart TD
    subgraph Cliente["Navegador / POS PWA"]
        UI[Vistas Blade / TailwindCSS 4]
        SW[Service Worker Offline]
    end

    subgraph Seguridad["Capa de Seguridad"]
        CSP[CSP con Nonce Dinámico]
        MFA[MFA TOTP + Dispositivos de Confianza]
        RateLimit[Rate Limiting Anti-Abuso]
        TenantMW[EnsureTenantUser + Licensing]
    end

    subgraph Backend["Laravel 12 Application Core"]
        Controllers[Controladores Web & API]
        Services[Servicios de Negocio Transaccionales]
        Queue[Colas Database con Backoff]
        Audit[Auditoría con Cadena Hash Inmutable]
    end

    subgraph Datos["Persistencia y Cifrado"]
        DB[(MariaDB 10.5+ / MySQL 8.0+)]
        EncryptedFields[Campos Cifrados: API Keys, Passwords]
        Storage[Storage Privado con Hashing SHA-256]
    end

    UI --> CSP
    CSP --> MFA
    MFA --> RateLimit
    RateLimit --> TenantMW
    TenantMW --> Controllers
    Controllers --> Services
    Services --> Queue
    Services --> DB
    Services --> EncryptedFields
    Services --> Storage
    Services --> Audit
```

### Medidas de Seguridad Implementadas
- **Content Security Policy (CSP) Estricto**: Todas las directivas de script y estilo utilizan tokens criptográficos `nonce`, bloqueando ataques XSS e inyecciones en línea.
- **Aislamiento Multi-Tenant**: Cada consulta está acotada por `company_id` y `station_id`. Las rutas `/master/*` exigen autenticación exclusiva Master con confirmación de contraseña para operaciones financieras.
- **Autenticación en Dos Factores (MFA)**: Soporte TOTP (Google Authenticator) con opción de recordar dispositivo de confianza mediante huella digital del navegador.
- **Auditoría Inmutable**: Registro de todas las operaciones sensibles (ventas, aperturas/cierres de caja, cambios de precio, anulaciones de secuencias y configuraciones fiscales) con firma hash y estado anterior/posterior.

---

## Requisitos del Sistema

- **PHP**: Versión `>= 8.2` (con extensiones: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`).
- **Base de Datos**: MariaDB `>= 10.5` o MySQL `>= 8.0` con cotejamiento `utf8mb4_unicode_ci`.
- **Node.js**: `>= 18.x` y **NPM** `>= 9.x`.
- **Composer**: `>= 2.2`.
- **Servidor Web**: Apache (con `mod_rewrite` habilitado) o Nginx.

---

## Instalación Local

### 1. Clonar el Repositorio

```powershell
git clone https://github.com/starlin056/glp-control.git
cd glp-control
```

### 2. Instalar Dependencias de PHP y Frontend

```powershell
composer install
npm install
```

### 3. Configurar el Entorno

Copie la plantilla de variables de entorno:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

Configure en el archivo `.env` los parámetros de su base de datos local:

```dotenv
APP_NAME="GLP Control"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost/glp-control/public
APP_TIMEZONE=America/Santo_Domingo

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=glp_control
DB_USERNAME=root
DB_PASSWORD=

# Facturación Electrónica DGII (MSeller e-CF)
ECF_PROVIDER=mseller
MSELLER_ENABLED=true
MSELLER_ENVIRONMENT=TesteCF
MSELLER_BASE_URL=https://ecf.api.mseller.app
MSELLER_TIMEOUT=15
MSELLER_POS_SYNC_TIMEOUT=6
MSELLER_VALIDATE_BEFORE_SEND=false

# Consulta Oficial de RNC (MegaPlus DGII)
RNC_LOOKUP_ENABLED=true
RNC_LOOKUP_BASE_URL=https://rnc.megaplus.com.do/api/consulta
RNC_LOOKUP_ENFORCE_VERIFICATION=true
```

### 4. Ejecutar Migraciones y Datos Semilla

```powershell
php artisan migrate --seed
php artisan storage:link
npm run build
```

### 5. Crear la Cuenta Master del Sistema

```powershell
php artisan system:master:create admin@glpcontrol.com --name="Administrador Master"
```

El comando generará una contraseña temporal de un solo uso que deberá cambiarse obligatoriamente al iniciar sesión por primera vez.

### 6. Iniciar el Servidor de Desarrollo

```powershell
php artisan serve
```

Acceda a la aplicación en `http://localhost:8000`:
- **Landing Pública / Planes**: `/`
- **Acceso de Empresas / Estaciones**: `/login`
- **Acceso de Administrador Master**: `/master/login`

---

## Despliegue en Producción (Hostinger / VPS)

### Actualización Segura y Cero Destructiva de Base de Datos

Para entornos de producción activos con ventas en curso, **no ejecute `migrate:fresh`**. Utilice los scripts SQL no destructivos e idempotentes:

- 📁 [`database/sql/produccion_mseller_ecf_upgrade_safe.sql`](database/sql/produccion_mseller_ecf_upgrade_safe.sql) — Esquema multi-tenant e-CF, certificados y motor DGII.
- 📁 [`database/sql/produccion_respaldos_email_conciliacion_safe.sql`](database/sql/produccion_respaldos_email_conciliacion_safe.sql) — Columnas de respaldo fiscal mensual y envío de facturas por correo.

Garantías de los scripts:
- ✅ **Cero sentencias destructivas**: No contienen `DROP`, `TRUNCATE` ni `DELETE`.
- ✅ **Cero pérdida de datos**: Preservan el 100% de las ventas, facturas, clientes, turnos y arqueos existentes.
- ✅ **100% Idempotentes**: Pueden ejecutarse repetidamente sin arrojar errores de columnas duplicadas.

### Procesos de Fondo en Producción

En el servidor de producción, mantenga activos los siguientes procesos persistentes:

1. **Worker de Colas para Emisión e-CF**:
   ```bash
   php artisan queue:work --tries=3 --backoff=10,60,300 --timeout=90
   ```

2. **Programador de Tareas (Cron de Servidor)**:
   Agregue la siguiente entrada al crontab del servidor (cada minuto; ejecuta automáticamente `ecf:sync-pending` cada 10 min y `backups:send-monthly` el día 1 de cada mes a las 03:00):
   ```bash
   * * * * * cd /ruta-a-la-app && php artisan schedule:run >> /dev/null 2>&1
   ```

---

## Pruebas Automatizadas

El proyecto cuenta con una cobertura integral de pruebas automatizadas con PHPUnit:

```powershell
php artisan test
```

### Resumen de la Suite
- **Total de Pruebas**: **209 pruebas aprobadas** (**1,807 aserciones**) en entorno SQLite en memoria.
- **Suites Destacadas**:
  - `CompanyRncAndCertificateTest`: Validación de RNC oficial en DGII, bloqueo de razón social legal y carga cifrada de `.p12`.
  - `MSellerIntegrationTest`: Los 10 tipos de e-CF, POS rápido (< 6s), webhooks HMAC-SHA256, anulación ANECF y contingencia.
  - `DgiiRiAndMasterSyncTest`: Representación Impresa normativa DGII (E31/E32), diagnóstico de rechazos y sincronización Master con el Motor e-CF.
  - `EcfDgiiReconciliationTest`: Conciliación cursorizada por lotes contra la DGII y preservación de códigos de seguridad.
  - `InvoiceExportsModuleTest`: Exportación de facturas en ZIP streaming, PDF consolidado, libro Excel `.xlsx` de 3 hojas, envío a contabilidad y aislamiento multi-tenant.
  - `FiscalBackupAndEmailTest`: Respaldos fiscales ZIP por mes y tipo, envío automático/reenvío de facturas por correo al cliente y enlaces firmados.
  - `FiscalInvoiceLimitationTest`: Cuotas incluidas, sobrecargos por excedente y tope duro de seguridad.
  - `CommercialDocumentsTest`: Flujo cotización $\to$ factura $\to$ cuentas por cobrar $\to$ recibo.
  - `SalesCashWorkflowTest`: Cierre ciego de turno, arqueo y conciliación fiscal.
  - `AccessControlWorkflowTest`: Autenticación, MFA, roles RBAC y aislamiento tenant.

---

## Estructura del Proyecto

```text
laravel-app/
├── app/
│   ├── Console/Commands/       # Comandos Artisan (Master, ecf:reconcile-dgii, backups:send-monthly)
│   ├── Http/
│   │   ├── Controllers/        # Controladores POS, Caja, Ventas, Empresa, Exportación y Respaldos
│   │   │   ├── Master/         # Controladores del panel administrativo Master
│   │   │   └── Webhooks/       # Controladores de webhooks MSeller y PayPal
│   │   └── Middleware/         # Aislamiento tenant, MFA, CSP, cabeceras seguras
│   ├── Jobs/                   # Trabajos en cola (envío y sincronización e-CF)
│   ├── Models/                 # Modelos Eloquent con relaciones y casts seguros
│   ├── Notifications/          # Notificaciones de correo (facturas, exportaciones y respaldos)
│   └── Services/               # Servicios de lógica de negocio transaccional
│       ├── Ecf/                # Constructor de XML e-CF y validaciones DGII
│       ├── EcfReconciliationService.php # Conciliación masiva cursorizada ante DGII
│       ├── FiscalBackupService.php      # Generación y envío de respaldos fiscales ZIP
│       ├── InvoiceExportService.php     # Exportación ZIP streaming, PDF consolidado y Excel .xlsx
│       ├── MSellerEcfService.php        # Cliente de comunicación con MSeller / Motor e-CF
│       ├── RncLookupService.php         # Consulta oficial de RNC en padrón DGII
│       └── Payments/                    # Pasarelas de pago y órdenes de renovación
├── database/
│   ├── migrations/             # Migraciones estructuradas del esquema
│   ├── seeders/                # Datos semilla de módulos, roles y permisos
│   └── sql/                    # Scripts SQL seguros para actualización en producción
├── docs/                       # Documentación técnica y runbooks de arquitectura
├── public/                     # Punto de entrada web, manifiesto PWA y assets
├── resources/
│   ├── css/                    # Estilos Tailwind CSS 4
│   ├── js/                     # Lógica frontend, soporte PWA y validaciones
│   └── views/                  # Vistas Blade organizadas por módulo
└── tests/
    ├── Feature/                # Pruebas de integración y flujos funcionales
    └── Unit/                   # Pruebas unitarias de servicios
```

---

## Documentación Adicional

Todos los manuales técnicos, guías operativas y runbooks se encuentran centralizados en el directorio [`docs/`](docs/):

- [`CHANGELOG.md`](CHANGELOG.md) — Registro histórico detallado de versiones, mejoras y parches de seguridad.
- [`docs/ESTADO_PROYECTO.md`](docs/ESTADO_PROYECTO.md) — Reporte ejecutivo del estado operativo actual, módulos en producción y hoja de ruta.
- [`docs/DOCUMENTACION_SISTEMA.md`](docs/DOCUMENTACION_SISTEMA.md) — Manual técnico integral de arquitectura, base de datos y seguridad.
- [`docs/MANUAL_USUARIO.md`](docs/MANUAL_USUARIO.md) — Guía de operación paso a paso para cajeros, administradores y cuenta Master.
- [`docs/INSTALACION_Y_OPERACION.md`](docs/INSTALACION_Y_OPERACION.md) — Guía de instalación, configuración de colas, cron y respaldos.
- [`docs/DESPLIEGUE_HOSTINGER.md`](docs/DESPLIEGUE_HOSTINGER.md) — Instrucciones de empaque y despliegue en producción Hostinger.
- [`docs/PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md`](docs/PLAN_SEGURIDAD_Y_DESPLIEGUE_HOSTINGER.md) — Protocolos de endurecimiento, políticas de seguridad y cabeceras.
- [`docs/PAGOS_PRODUCCION.md`](docs/PAGOS_PRODUCCION.md) — Configuración de pasarelas de pago, transferencias y PayPal.
- [`docs/entitlements-y-documentos-comerciales.md`](docs/entitlements-y-documentos-comerciales.md) — Especificación de cotizaciones y cuentas por cobrar.
- [`docs/runbook-migracion-entitlements.md`](docs/runbook-migracion-entitlements.md) — Runbook de migración de entitlements.

---

## Licencia

Este software es propiedad de **GLP Control**. Todos los derechos reservados. Su distribución, copia o uso no autorizado está estrictamente prohibido bajo los términos de la licencia comercial del producto.
