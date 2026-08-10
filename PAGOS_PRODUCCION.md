# Puesta en producción de pagos y correo

El sistema funciona desde ahora con transferencia bancaria y revisión Master. CardNET permanece oculto hasta que el comercio complete su afiliación, reciba el paquete técnico oficial y apruebe la certificación.

## 1. Transferencia bancaria

1. Inicie sesión como Master.
2. Abra **Pagos y órdenes**.
3. En **Configuración de transferencia y estado CardNET**, registre banco, titular, tipo y número de cuenta.
4. Active **Publicar transferencia bancaria en el checkout**.
5. Revise cada comprobante antes de aprobarlo. El número de cuenta y la identificación se guardan cifrados en la base de datos.

## 2. Correo transaccional

En el servidor de producción configure un proveedor SMTP o transaccional real. No use `MAIL_MAILER=log`, ya que ese modo solo escribe el mensaje en los registros.

Variables mínimas:

```dotenv
PAYMENT_MAIL_ENABLED=true
MAIL_MAILER=smtp
MAIL_HOST=servidor-entregado-por-el-proveedor
MAIL_PORT=587
MAIL_USERNAME=usuario-entregado-por-el-proveedor
MAIL_PASSWORD=secreto-entregado-por-el-proveedor
MAIL_SCHEME=null
MAIL_FROM_ADDRESS=notificaciones@su-dominio.do
MAIL_FROM_NAME="GLP Control"
```

Si `QUEUE_CONNECTION=database`, mantenga un proceso permanente:

```bash
php artisan queue:work --tries=3 --timeout=90
```

Después de cambiar variables ejecute `php artisan optimize:clear`. Valide SPF, DKIM y DMARC en el dominio con el proveedor elegido. La pantalla Master muestra si el correo sigue en modo de registro o si requiere un trabajador de cola.

## 3. CardNET sin bloquear las ventas

El botón CardNET no se publica mientras falte cualquiera de estos pasos:

1. Afiliación comercial aprobada por CardNET.
2. Credenciales separadas de sandbox y producción.
3. Documento técnico oficial asignado al comercio.
4. Implementación exacta de firma, solicitud, respuesta y webhook conforme a ese documento, mediante un cliente que implemente `App\Contracts\CardNetCertifiedClient` y se registre en el contenedor de Laravel.
5. Pruebas de aprobación, rechazo, duplicado, timeout, reverso, reembolso y contracargo.
6. Certificación final y autorización escrita para producción.

No se almacenan PAN ni CVV. Cuando CardNET entregue el paquete técnico, complete el adaptador existente y solo entonces configure:

```dotenv
CARDNET_ENABLED=true
CARDNET_CERTIFIED=true
CARDNET_INTEGRATION_READY=true
CARDNET_ENVIRONMENT=production
CARDNET_MERCHANT_ID=
CARDNET_TERMINAL_ID=
CARDNET_ENDPOINT=
CARDNET_API_KEY=
CARDNET_WEBHOOK_SECRET=
```

Aunque alguien active las variables antes de tiempo, CardNET seguirá oculto mientras no exista ese cliente certificado registrado. Hasta ese momento, transferencia bancaria continúa disponible y CardNET aparece como pendiente de afiliación.

## 4. Operación y seguridad

- Ejecute cada minuto `php artisan schedule:run`; el programador vence órdenes impagas automáticamente.
- Sirva la aplicación solamente sobre HTTPS en producción.
- Configure `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` y la URL HTTPS real.
- Conserve respaldos de base de datos y de `storage/app/private/payment-receipts`.
- Reembolso, contracargo y reverso se registran desde Master con confirmación de contraseña. La licencia se suspende y los datos del cliente no se eliminan.
- Un reembolso bancario registrado en el sistema es evidencia administrativa; la devolución real del dinero debe hacerse y confirmarse en el banco o la pasarela.
