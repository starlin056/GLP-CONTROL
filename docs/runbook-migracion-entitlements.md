# Runbook de migración y reversión

No ejecute estas migraciones sobre producción sin un respaldo verificado y una ventana aprobada. El conjunto nuevo es aditivo. La reversión de la aplicación puede conservar las tablas; no borre documentos financieros para “limpiar” un despliegue.

## Qué cambia

La migración `2026_10_27_000010_create_entitlements_and_commercial_documents` agrega:

- metadatos de módulo, dependencias, módulos y permisos por plan, suscripción, sucursales licenciadas, excepciones y eventos de entitlement;
- `audit_logs.target_company_id`, fuera del HMAC;
- clientes, crédito, catálogo, partidas de venta y factura, cotizaciones y cuentas por cobrar;
- una partida GLP por cada venta ya existente. La venta original no se modifica ni se elimina.

Los planes actuales quedan con `modules_configured = false`. Eso mantiene el punto de venta actual y deja apagados Clientes, Cotizaciones y Cuentas por cobrar hasta que Master los active.

## Ensayo

1. Respalde la base y confirme que el archivo abre.
2. En una copia descartable de MySQL 8, ejecute `php artisan migrate --pretend` y revise el SQL.
3. Ejecute `php artisan migrate` y `php artisan db:seed --class=Database\\Seeders\\AccessControlSeeder`.
4. Compruebe `php artisan security:audit-verify`.
5. Inicie sesión como Master y como una empresa con licencia vigente. El punto de venta, la caja y la facturación deben seguir disponibles. Clientes, cotizaciones y cuentas por cobrar no deben aparecer hasta activar sus módulos.
6. Ejecute `php artisan test` en la copia, no en producción.

SQLite en memoria cubre la suite local. No demuestra bloqueos de fila. El job `mysql` de `.github/workflows/tests.yml` corre la suite en MySQL 8.

## Datos personales de pago

El código ya no inserta cuenta, nombre, teléfono ni correo personales como valores por defecto. La migración histórica `2026_10_03_000001` fue corregida en el código fuente para instalaciones nuevas. Una base que ya la ejecutó no la vuelve a correr y conserva lo que tenga en `payment_settings`. Revise esa fila en Master y sustituya cualquier dato que no deba permanecer.

## Activación recomendada

1. Abra el plan en Master y guarde los módulos. Los obligatorios no se pueden apagar. Si no marca permisos, el plan permite todos los permisos de los módulos elegidos y el rol del usuario sigue aplicando.
2. Active `customers` antes de `quotes` o `receivables`. El sistema rechaza la dependencia al revés.
3. Asigne el plan desde la ficha de la empresa. Use la vista previa. Si hay más usuarios o sucursales que el cupo, elija quién conserva el acceso. El cambio no cobra ni cambia el vencimiento.
4. Cree un cliente de prueba, una cotización de servicio y conviértala a crédito. Compruebe que existe una sola cuenta por cobrar y que un abono repetido con la misma clave no duplica el saldo.

## Reversión

1. Retire el código nuevo y vuelva al release anterior solo después del respaldo.
2. No ejecute `migrate:rollback` de `2026_10_27_000010` si ya hay clientes, cotizaciones, facturas o cobros que deban conservarse. El método `down` elimina esas tablas.
3. Si solo necesita apagar la función, desactive los módulos en el plan o registre una excepción `deny`. Los registros permanecen y las rutas responden 403.
4. Los asientos revocados por un downgrade no reactivan usuarios automáticamente. Vuelva a asignar el asiento desde Usuarios si el cupo lo permite.
5. Verifique de nuevo `php artisan security:audit-verify` antes de reabrir la operación.

## Comandos

```powershell
C:\xampp\php\php.exe artisan test
C:\xampp\php\php.exe artisan security:audit-verify
C:\xampp\php\php.exe artisan security:preflight --production
```

`security:preflight --production` revisa la configuración de un entorno productivo. No lo use como señal de que una base local está lista para desplegar.
