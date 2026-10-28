# Activación de ZarelaFact e-CF

El proyecto ya crea `Invoice` y `EcfDocument` al registrar una venta. El
proveedor se selecciona sin cambiar la base de datos ni el formulario de
ventas.

## Configuración local o staging

En `.env`:

```dotenv
ECF_PROVIDER=zarelafact
ZARELAFACT_ENABLED=true
ZARELAFACT_ENVIRONMENT=testecf
ZARELAFACT_BASE_URL=https://api.zarelafact.com/partner/v1
ZARELAFACT_PARTNER_KEY=PEGAR_SECRETO_EN_EL_SERVIDOR
ZARELAFACT_FISCAL_ACCOUNT_ID=ID_DE_LA_CUENTA_FISCAL
ZARELAFACT_TIMEOUT=20
ZARELAFACT_VALIDATE_BEFORE_SEND=true
```

No colocar `ZARELAFACT_PARTNER_KEY` en React, variables `VITE_*`, HTML, logs ni
repositorios. El `FISCAL_ACCOUNT_ID` corresponde a la cuenta fiscal de la
empresa en ZarelaFact.

Los ambientes soportados por ZarelaFact son:
- `testecf`: Pruebas de desarrollo interno.
- `certecf`: Pruebas de certificación ante la DGII.
- `production`: Emisión fiscal con validez legal.

Después de cambiar variables:

```powershell
php artisan config:clear
php artisan queue:work --tries=3 --backoff=30,120,600
```

En el servidor, el worker debe ejecutarse como proceso persistente. La venta
se registra aunque el proveedor esté temporalmente fuera de línea; el job
reintentará el envío.

## Flujo de emisión

1. El cajero registra la venta con `E31`, `E32` o `E45`.
2. `SalesService` crea la factura y consume el rango fiscal configurado.
3. Se crea un `EcfDocument` con payload cifrado.
4. `SendEcfDocument` valida y envía el JSON a ZarelaFact.
5. La respuesta guarda `documentId`, e-NCF, respuesta y datos de seguimiento.
6. `SyncEcfDocument` consulta el estado después de 30 segundos y actualiza
   `accepted` o `rejected`.

## Certificación y producción

Antes de habilitar producción:

1. Registrar la empresa y el RNC en ZarelaFact.
2. Completar la carga del certificado digital y la certificación exigida.
3. Probar con el ambiente autorizado por ZarelaFact (`testecf` o `certecf`).
4. Verificar que el rango e-NCF de la empresa esté vigente y coincida con
   `fiscal_authorizations`.
5. Emitir una factura E32 de prueba y confirmar la respuesta en ZarelaFact.
6. Cambiar el ambiente a `production` y las credenciales definitivas; reiniciar el worker.

La autorización de rangos y el certificado deben ser revisados por el
responsable fiscal de la empresa.

## Mantener MSeller

Para volver al conector anterior:

```dotenv
ECF_PROVIDER=mseller
ZARELAFACT_ENABLED=false
MSELLER_ENABLED=true
```

No se debe activar ambos proveedores para una misma venta. El valor
`ECF_PROVIDER` determina cuál utiliza la cola.

## Validación

```powershell
php artisan test tests/Unit/ZarelaFactEcfServiceTest.php tests/Feature/SalesCashWorkflowTest.php
```

La prueba del cliente usa `Http::fake()` y no llama a un servicio externo.
