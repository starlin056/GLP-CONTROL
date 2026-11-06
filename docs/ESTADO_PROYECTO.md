# Estado Actual del Proyecto — GLP Control

**Versión actual:** `v1.0.0.2`  
**Fecha de actualización:** 5 de noviembre de 2026  
**Estado operativo:** En Producción Activa (SaaS Multi-Empresa + Emisión Oficial DGII e-CF)

---

## 1. Resumen Ejecutivo

**GLP Control** se encuentra desplegado y operando establemente en entorno de producción bajo arquitectura multi-inquilino (*multi-tenant*), cumpliendo con los estándares técnicos y tributarios de la **Dirección General de Impuestos Internos (DGII)** conforme a la **Ley 32-23**, el **Decreto 587-24** y la **Norma General 01-2020**.

En la versión **1.0.0.2**, se completó y verificó en vivo el ciclo completo de certificación y **puesta en producción oficial (`eCF`)**, incluyendo firma criptográfica con certificados digitales `.p12`, recepción asíncrona de estados mediante Webhooks firmados con `HMAC-SHA256`, aislamiento cifrado de credenciales por empresa y homologación visual de los flujos de seguridad de cuentas.

---

## 2. Estado de Módulos Principales

| Módulo / Componente | Estado | Detalles de Operación |
|---|---|---|
| **POS y Despacho en Pista** | Operativo (100%) | Despacho por monto o galones, cálculo automático, impresión térmica 80 mm con timbre QR DGII. |
| **Facturación Electrónica e-CF** | En Producción DGII | Emisión síncrona/asíncrona de E31–E47 vía MSeller API (`TesteCF`, `CerteCF` y `eCF` oficial). |
| **Receptor Webhook e-CF** | Operativo (100%) | Verificación `HMAC-SHA256` multi-tenant, control de idempotencia y descarte seguro de eventos `"test": true`. |
| **Certificados Digitales (.p12)** | Operativo (100%) | Validación X.509 en memoria sin almacenamiento de clave privada en disco ni base de datos local. |
| **Padrón RNC / Cédula DGII** | Operativo (100%) | Consulta en línea con autocompletado e inmutabilidad de razón social legal en empresas y clientes. |
| **Turnos de Caja y Arqueo** | Operativo (100%) | Apertura, cierres ciegos, conciliación por medio de pago y resumen de comprobantes del turno. |
| **Tanques, Dispensadores e Inventario** | Operativo (100%) | Aforo de tanques cilíndricos horizontales, control de mermas, compras de GLP y alertas críticas. |
| **Clientes, Cotizaciones y CxC** | Operativo (100%) | Límites de crédito, conversión de cotización a venta en 1 clic, abonos y antigüedad de saldos. |
| **Licenciamiento y Pagos SaaS** | Operativo (100%) | Control de asientos, vigencia mensual/anual, cuotas de e-CF incluidas, recargo por excedentes y reinicio automático de ciclo fiscal al renovar por PayPal o transferencia bancaria. |
| **Seguridad, RBAC y Autenticación** | Operativo (100%) | 2FA TOTP con recuerdo de dispositivo por 30 días, políticas CSP con `nonce` dinámico y flujos de recuperación/cambio forzado de contraseña homologados. |

---

## 3. Arquitectura de Seguridad y Aislamiento

1. **Cifrado de Secretos Multi-Tenant (`AES-256-CBC`)**:
   - Todas las contraseñas de subcuentas, `X-API-KEY` por ambiente (`TesteCF`, `CerteCF`, `eCF`) y secretos de firma Webhook (`whsec_...`) se almacenan cifrados en base de datos y nunca se exponen en texto plano en formularios HTML.
2. **Integridad de Secuencias Fiscales**:
   - Restricción única compuesta `(company_id, ncf)` con bloqueo pesimista (`SELECT ... FOR UPDATE`) durante el despacho para impedir colisiones de concurrencia en pista.
   - Separación estricta entre secuencias históricas Serie B (`B01`/`B02`) y rangos electrónicos autorizados por la OFV de la DGII (`E31`–`E47`).
3. **Políticas de Cabeceras HTTP (`SecurityHeaders`)**:
   - Aplicación global de `Content-Security-Policy` con `nonce` criptográfico por petición, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy` y `Strict-Transport-Security` (HSTS) en producción.

---

## 4. Empaquetado y Despliegue Continuo

Los artefactos de despliegue para servidores de producción se generan mediante los scripts automatizados:
- `scripts/build_full_package.php` — Compila assets con Vite, instala dependencias `vendor/` optimizadas sin paquetes de desarrollo, excluye archivos `.env` para proteger las credenciales del servidor y genera sumas de verificación `SHA-256`.
- `database/sql/produccion_mseller_ecf_upgrade_safe.sql` — Script SQL 100% idempotente y cero destructivo para actualización de esquemas en bases de datos activas.

---

## 5. Hoja de Ruta (Próximas Fases)

- **En Desarrollo**: Módulo de Delivery y despacho de cilindros a domicilio con trazabilidad de choferes y rutas.
- **Planificado**: Canal de pedidos en línea para clientes residenciales y comerciales con integración directa a estación.

