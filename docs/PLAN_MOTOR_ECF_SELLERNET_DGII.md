# Manual Maestro: Despliegue en VPS, Configuración del Motor e-CF (`.NET 8` + `SellerNet`) e Integración Multi-Sistema / Multi-RNC

**Fecha de actualización:** 8 de noviembre de 2026  
**Arquitectura:** **Hub Fiscal Centralizado Multi-RNC en VPS (`dgii-ecf-service`)** + **Sistemas de Facturación (GLP Control en Hosting Compartido y Otros Sistemas Externos)**.

---

## 📊 1. Tablero de Control de Fases

| Fase | Descripción | Estado | Notas |
| :--- | :--- | :--- | :--- |
| **Fase 0** | Diseño de Arquitectura Híbrida (Hosting Compartido + VPS) | ✅ **Completado** | GLP Control sigue en Hostinger; el motor `.NET 8` corre en 1 VPS para todos los clientes. |
| **Fase 1** | Construcción del Microservicio `.NET 8 + SellerNet` Multi-RNC | ✅ **Completado** | Bóveda `.p12` aislada por RNC (`AES-256-GCM`), conversión JSON→XML, firma `RSA-SHA256`, `RFCE` automático (`E32 < 250k`). |
| **Fase 2** | Endpoints Oficiales Receptor DGII (`/rnc/{rnc}/fe/...`) + Webhooks | ✅ **Completado** | Semilla, Validación, Recepción (`ARECF`), Aprobación Comercial (`ACECF`) y Webhooks `HMAC-SHA256`. |
| **Fase 3** | Panel Master en GLP Control (Separación 100% `SellerNet` vs `MSeller`) | ✅ **Completado** | Selector de 1 clic, diagnóstico de rechazos DGII y simulador de los 10 tipos (`E31`–`E47`). |
| **Fase 4** | Empaquetado VPS (`Dockerfile`, `docker-compose.yml`, Nginx + SSL) | ✅ **Completado** | Instalador automático en `dgii-ecf-service/deploy/setup-vps.sh`. |
| **Fase 5** | Subida al VPS, Certificación `CerteCF` y Conexión de Otros Sistemas | 🔄 **Listo para ejecutar** | Sigue las Secciones 3, 4, 5 y 6 de este manual. |

---

## 🏗️ 2. ¿Cómo funciona un solo VPS para GLP Control + Otros Sistemas de Facturación?

Con esta arquitectura **NO necesitas un VPS por cliente ni un VPS por sistema**. Un **único VPS económico (~US$4–$6/mes)** aloja el motor `dgii-ecf-service` (`https://ecf.tudominio.com`) y atiende simultáneamente:
1. **GLP Control** (alojado en tu Hosting Compartido actual), con una o múltiples empresas.
2. **Sistema de Facturación #2** (ej. POS de supermercado, ferretería, clínica, ERP en otro hosting o servidor).
3. **Sistema de Facturación #3** (en PHP, Laravel, Node.js, Python, C#, etc.).

```mermaid
flowchart TB
    subgraph Clientes["Tus Sistemas de Facturación (En Hostings Compartidos o Nube)"]
        S1["Sistema 1: GLP Control (Laravel)\nRNC 131090257 (Peguero Gas)\nRNC 132000001 (Otra Envasadora)"]
        S2["Sistema 2: ERP / POS Externo (PHP / Node / Python)\nRNC 101555555 (Ferretería Cliente B)"]
        S3["Sistema 3: Facturación Web\nRNC 130999999 (Comercial Cliente C)"]
    end

    subgraph VPS["1 SOLO VPS (~US$5/mes) · https://ecf.tudominio.com"]
        API["Motor .NET 8 + SellerNet (DgiiEcf)"]
        Vault[("Bóveda Cifrada Multi-RNC\n• 131090257.cert.enc\n• 132000001.cert.enc\n• 101555555.cert.enc\n• 130999999.cert.enc")]
        SQLite[("SQLite TrackIds & Auditoría")]
        Rec["Receptor DGII Multi-RNC\n/rnc/{RNC}/fe/..."]
    end

    subgraph DGII["Servidores Oficiales DGII"]
        DGIIApi["TesteCF / CerteCF / Producción eCF"]
    end

    S1 & S2 & S3 -->|"POST /{env}/documentos-ecf (JSON)"| API
    API <--> Vault
    API <--> SQLite
    API -->|"Firma con el .p12 del RNC Emisor"| DGIIApi
    DGIIApi -->|"Robot DGII / Proveedores llaman a /rnc/{RNC}/fe/..."| Rec
    Rec --> API
```

### ¿Cómo funciona el aislamiento por RNC dentro del motor?
1. **Al subir el certificado `.p12`:** Se envía el campo `"rnc": "131090257"`. El motor guarda el certificado cifrado con `AES-256-GCM` bajo la llave `{Ambiente}:{RNC}` (ej. `TesteCF:131090257`).
2. **Al emitir cualquier factura (`E31` a `E47`) o anulación (`ANECF`):** El motor lee automáticamente `ECF.Encabezado.Emisor.RNCEmisor` dentro del JSON enviado, busca en su bóveda el `.p12` correspondiente a ese RNC y firma el XML exclusivamente con la llave privada de esa empresa.
3. **Al recibir comprobantes o pruebas del Robot de la DGII:** Cada cliente registra en su Oficina Virtual (OFV) sus 4 URLs con su RNC en la ruta (`/rnc/{RNC}/fe/...`), por lo que el motor sabe exactamente con cuál certificado `.p12` responder.

---

## 🚀 3. Paso a Paso: Subir y Configurar el Motor en el Servidor VPS

### Requisitos del Servidor VPS
- **Sistema Operativo:** Ubuntu 22.04 LTS o Ubuntu 24.04 LTS (64 bits).
- **Recursos mínimos:** 1 vCPU, 1 GB o 2 GB RAM, 20 GB SSD (Ej. Hostinger KVM 1, Hetzner CX22, DigitalOcean Basic Droplet, Contabo).
- **Puertos abiertos en el Firewall del VPS:** `22` (SSH), `80` (HTTP para validación SSL) y `443` (HTTPS público para la DGII y tus sistemas).

---

### Paso 3.1: Apuntar tu Subdominio (DNS) hacia el VPS
1. Entra al panel de DNS de tu dominio (Hostinger, Cloudflare, GoDaddy, Namecheap).
2. Crea un registro tipo **`A`**:
   - **Nombre / Host:** `ecf` (quedará como `ecf.tudominio.com`).
   - **Valor / Apunta a:** `IP_PUBLICA_DE_TU_VPS` (ej. `185.x.x.x`).
   - **TTL:** `300` o Automático.
   - *(Si usas Cloudflare, déjalo en **"DNS Only / Nube Gris"** mientras ejecutas el instalador SSL para que Let's Encrypt valide directo, o usa certificado completo).*

---

### Paso 3.2: Subir la carpeta `dgii-ecf-service` al VPS
Desde tu computadora Windows (PowerShell), sube la carpeta `dgii-ecf-service` al VPS usando `scp` (o FileZilla / WinSCP por SFTP):

```powershell
# Desde PowerShell en tu PC:
cd "c:\xampp\htdocs\dispensadora de GLP"
scp -r ./dgii-ecf-service root@IP_DE_TU_VPS:/opt/dgii-ecf-service
```

---

### Paso 3.3: Configurar el archivo `.env` del Motor en el VPS
Conéctate por SSH al VPS y edita las variables de seguridad del motor:

```bash
ssh root@IP_DE_TU_VPS
cd /opt/dgii-ecf-service
cp .env.example .env
nano .env
```

Coloca tus valores de producción en `/opt/dgii-ecf-service/.env`:

```env
# ============================================================================
# 1. CREDENCIALES MAESTRAS DEL MOTOR (Las usarán tus sistemas para conectarse)
# ============================================================================
ECF_AUTH_EMAIL=admin@tudominio.com
ECF_AUTH_PASSWORD=PonAquiUnaPasswordFuerte2026!

# API Keys para cada ambiente (puedes poner la misma llave secreta en las 3 o llaves distintas)
ECF_API_KEY_TESTECF=sk_test_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c
ECF_API_KEY_CERTECF=sk_cert_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c
ECF_API_KEY_ECF=sk_prod_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c

# ============================================================================
# 2. AMBIENTE POR DEFECTO Y RNC PRINCIPAL DE RESPALDO
# ============================================================================
DGII_DEFAULT_ENV=TesteCF
DGII_RNC_EMISOR=131090257
DGII_RAZON_SOCIAL=PEGUERO GAS SRL

# ============================================================================
# 3. LLAVE MAESTRA DE CIFRADO AES-256 PARA LA BÓVEDA DE CERTIFICADOS .P12
# ============================================================================
# (Usa una frase aleatoria larga; con esta llave se cifran todos los .p12 en disco)
MASTER_ENCRYPTION_KEY=ClaveMaestraUltraSecretaDe32CaracteresMinimo2026!

# ============================================================================
# 4. WEBHOOK HACIA GLP CONTROL (Opcional pero recomendado)
# ============================================================================
LARAVEL_WEBHOOK_URL=https://tudominio-glp.com/webhooks/mseller/ecf
LARAVEL_WEBHOOK_SECRET=whsec_SecretoHmacCompartidoConLaravel2026
```

Guarda con `Ctrl + O`, `Enter` y sal con `Ctrl + X`.

---

### Paso 3.4: Ejecutar el Instalador Automático (Docker + Nginx + SSL Let's Encrypt)
Dentro de `/opt/dgii-ecf-service`, ejecuta una sola línea reemplazando `ecf.tudominio.com` por tu subdominio real:

```bash
chmod +x deploy/setup-vps.sh
sudo bash deploy/setup-vps.sh ecf.tudominio.com soporte@tudominio.com
```

**¿Qué hace este script automáticamente?**
1. Instala `Docker Engine`, `Docker Compose`, `Nginx` y `Certbot`.
2. Crea la carpeta persistente `/opt/dgii-ecf-service/data/certificates`.
3. Compila y levanta el contenedor `.NET 8` en el puerto interno `127.0.0.1:8080` con reinicio automático (`restart: unless-stopped`).
4. Configura Nginx como Reverse Proxy y emite el certificado SSL gratuito con **Let's Encrypt (HTTPS)** con renovación automática.

### Paso 3.5: Verificar que el VPS está en línea
Abre en tu navegador:
- `https://ecf.tudominio.com/health` → Debe responder `{"status":"healthy"}`.
- `https://ecf.tudominio.com/` → Muestra el estado del servicio y rutas activas.

### Comandos útiles de mantenimiento en el VPS
```bash
# Ver logs en vivo del motor .NET 8:
cd /opt/dgii-ecf-service && docker compose logs -f

# Reiniciar el motor tras cambiar el .env:
cd /opt/dgii-ecf-service && docker compose up -d --force-recreate

# Respaldar todos los certificados .p12 cifrados y la base SQLite de TrackIds:
tar -czvf backup-ecf-data.tar.gz /opt/dgii-ecf-service/data
```

---

## 🔗 4. Conectar GLP Control (Hosting Compartido) con el Motor en tu VPS

Una vez que `https://ecf.tudominio.com` esté activo:

1. **En el archivo `.env` de GLP Control (en tu Hosting Compartido Hostinger):**
   Agrega o actualiza el bloque de nuestro motor propio (sin borrar el de MSeller por si alguna empresa usa MSeller):
   ```env
   # =========================================================================
   # E-CF / SellerNet (Microservicio en nuestro VPS)
   # =========================================================================
   SELLERNET_BASE_URL=https://ecf.tudominio.com
   SELLERNET_API_KEY=sk_test_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c
   SELLERNET_EMAIL=admin@tudominio.com
   SELLERNET_PASSWORD=PonAquiUnaPasswordFuerte2026!
   SELLERNET_WEBHOOK_SECRET=whsec_SecretoHmacCompartidoConLaravel2026
   ```
2. **En el Panel Master de GLP Control (`Master -> Empresas -> [Empresa] -> e-CF / Motor Fiscal`):**
   - Haz clic en la tarjeta **«Opción 1 · E-CF / SellerNet»**.
   - En el **Paso 1**, verifica que la URL diga `https://ecf.tudominio.com`, selecciona el ambiente (`TesteCF`, `CerteCF` o `eCF`) y guarda.
   - En el **Paso 2**, sube el archivo **`.p12` oficial** de la empresa y su contraseña.
   - Haz clic en **«Probar Conexión (SellerNet)»** y **«Probar Emisión e-CF (E32)»**.

---

## 🏛️ 5. Cómo Certificar a Cada Cliente en la DGII (Modalidad «Desarrollo Propio»)

Para que **tú no tengas que certificarte como Proveedor de Servicios (PSFE)** y cada cliente pueda emitir facturas ilimitadas:

1. Entra a la **Oficina Virtual (OFV)** de la DGII con el RNC y clave del cliente.
2. En el formulario de solicitud para ser Emisor Electrónico, elige:
   - **Tipo de Afiliación / Modalidad:** **`Desarrollo Propio`**
   - **Nombre del Software:** `GLP Control e-CF` (o el nombre del sistema del cliente), Versión `1.0`.
3. Cuando el portal de la DGII te pida las **4 URLs de Intercambio (Receptor)** para ese cliente (por ejemplo, si el RNC del cliente es **`131090257`**), registra sus URLs dedicadas con `/rnc/{RNC_DEL_CLIENTE}`:
   - **1. Semilla de Autenticación:**
     `https://ecf.tudominio.com/rnc/131090257/fe/autenticacion/api/semilla`
   - **2. Validación de Certificado:**
     `https://ecf.tudominio.com/rnc/131090257/fe/autenticacion/api/validacioncertificado`
   - **3. Recepción de e-CF:**
     `https://ecf.tudominio.com/rnc/131090257/fe/recepcion/api/ecf`
   - **4. Aprobación Comercial:**
     `https://ecf.tudominio.com/rnc/131090257/fe/aprobacioncomercial/api/ecf`
   *(Si tienes un segundo cliente con RNC `101555555`, simplemente usas `https://ecf.tudominio.com/rnc/101555555/fe/...`).*

---

## 🔌 6. Guía de Integración API para Conectar OTROS Sistemas de Facturación al Mismo Motor VPS

Puedes conectar **cualquier otro sistema tuyo** (en PHP puro, otro proyecto Laravel, Node.js, Python, C#, etc.) al mismo motor en `https://ecf.tudominio.com`.

El flujo de integración consta de **4 llamadas HTTP REST JSON**:

### 6.1. Paso 1: Obtener el Token Bearer (`POST /{env}/customer/authentication`)
Dónde `{env}` puede ser:
- `TesteCF` (Pre-certificación / Pruebas)
- `CerteCF` (Certificación DGII)
- `eCF` (Producción DGII)

**Request:**
```http
POST https://ecf.tudominio.com/TesteCF/customer/authentication
Content-Type: application/json

{
  "email": "admin@tudominio.com",
  "password": "PonAquiUnaPasswordFuerte2026!"
}
```

**Response (`200 OK`):**
```json
{
  "idToken": "VGVzdGVDRnxhZG1pbkB0dWRvbWluaW8uY29tfDE3OTQx...",
  "environment": "TesteCF",
  "expiresIn": 7200
}
```
*(Puedes guardar `idToken` en caché durante 90 minutos en tu otro sistema).*

---

### 6.2. Paso 2: Subir el Certificado `.p12` del Nuevo Cliente/RNC (`POST /{env}/customer/certificate`)
Solo necesitas hacerlo **una vez por cliente** (o cuando renueve su `.p12` cada 1 o 2 años).

**Request:**
```http
POST https://ecf.tudominio.com/TesteCF/customer/certificate
Authorization: Bearer {idToken}
Content-Type: application/json

{
  "rnc": "101555555",
  "p12": "MIIK0QIBAzCCCs8GCSqGSIb3DQEHAaCCCr...(contenido del archivo .p12 en Base64)...",
  "password": "PasswordDelCertificadoP12"
}
```

**Response (`200 OK`):**
```json
{
  "ok": true,
  "rnc": "101555555",
  "environment": "TesteCF",
  "subject": "CN=FERRETERIA EJEMPLO SRL, SERIALNUMBER=101555555...",
  "issuer": "CN=CA CAMARA DE COMERCIO...",
  "thumbprint": "A1B2C3D4...",
  "expiresAt": "2028-05-10T12:00:00Z",
  "message": "Certificado .p12 instalado y cifrado correctamente en el motor e-CF (RNC: 101555555, Amb: TesteCF)."
}
```

---

### 6.3. Paso 3: Emitir y Firmar un Comprobante Electrónico (`POST /{env}/documentos-ecf`)

- **Para validar XSD y firmar sin enviar a la DGII (pruebas locales):**
  `POST https://ecf.tudominio.com/{env}/documentos-ecf?validate=true`
- **Para firmar y transmitir en vivo a la DGII:**
  `POST https://ecf.tudominio.com/{env}/documentos-ecf`

> **Nota automática de Factura de Consumo (`E32`):**
> No tienes que preocuparte por diferenciar `RFCE`: si envías un `TipoeCF = 32` con `MontoTotal < 250000`, el motor automáticamente firma el `ECF` completo (para tu archivo legal de 10 años), construye el **Resumen `RFCE`**, genera la URL del QR de Consumo y envía solo el `RFCE` a la DGII. Si es `>= 250000` o cualquier otro tipo (`31, 33, 34, 41, 43, 44, 45, 46, 47`), envía el XML completo a la DGII.

**Headers requeridos:**
```http
POST https://ecf.tudominio.com/TesteCF/documentos-ecf
Authorization: Bearer {idToken}
X-API-KEY: sk_test_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c
Content-Type: application/json
```

**Body JSON de ejemplo (Factura de Crédito Fiscal `E31` o Consumo `E32`):**
```json
{
  "ECF": {
    "Encabezado": {
      "Version": "1.0",
      "IdDoc": {
        "TipoeCF": 31,
        "eNCF": "E310000000001",
        "FechaVencimientoSecuencia": "31-12-2027",
        "IndicadorMontoGravado": 0,
        "TipoIngresos": "01",
        "TipoPago": 1
      },
      "Emisor": {
        "RNCEmisor": "101555555",
        "RazonSocialEmisor": "FERRETERIA EJEMPLO SRL",
        "NombreComercial": "FERRETERIA EJEMPLO",
        "DireccionEmisor": "AV. PRINCIPAL NO. 10, SANTO DOMINGO",
        "FechaEmision": "08-11-2026"
      },
      "Comprador": {
        "RNCComprador": "131090257",
        "RazonSocialComprador": "CLIENTE CORPORATIVO SRL"
      },
      "Totales": {
        "MontoGravadoTotal": 1000.00,
        "MontoGravadoI1": 1000.00,
        "ITBIS1": 18,
        "TotalITBIS": 180.00,
        "TotalITBIS1": 180.00,
        "MontoTotal": 1180.00
      }
    },
    "DetallesItems": {
      "Item": [
        {
          "NumeroLinea": 1,
          "IndicadorFacturacion": 1,
          "NombreItem": "CEMENTO GRIS 42.5KG",
          "IndicadorBienoServicio": 1,
          "CantidadItem": 2,
          "UnidadMedida": "43",
          "PrecioUnitarioItem": 500.00,
          "MontoItem": 1000.00
        }
      ]
    }
  }
}
```

**Response (`200 OK`):**
```json
{
  "rnc": "101555555",
  "ecf": "E310000000001",
  "encf": "E310000000001",
  "internalTrackId": "8f1d4e3a9b2c4d5e6f7a8b9c0d1e2f3a",
  "trackId": "c4581294-d21f-4e1a-9f0c-123456789abc",
  "dgiiTrackId": "c4581294-d21f-4e1a-9f0c-123456789abc",
  "securityCode": "K9pL2m",
  "codigoSeguridad": "K9pL2m",
  "qr_url": "https://ecf.dgii.gov.do/testecf/consultatimbre?rncemisor=101555555&RncComprador=131090257&encf=E310000000001&fechaemision=08-11-2026&montototal=1180.00&fechafirma=08-11-2026%2017%3A30%3A00&codigoseguridad=K9pL2m",
  "signedDate": "08-11-2026 17:30:00",
  "signedXml": "<?xml version=\"1.0\" encoding=\"utf-8\"?><ECF>...<Signature>...</Signature></ECF>",
  "status": "Aceptado",
  "estado": "Aceptado",
  "codigo": 1,
  "messages": []
}
```

> **¿Qué debes guardar en la base de datos de tu otro sistema al recibir esta respuesta?**
> 1. `securityCode` (`K9pL2m`) → Imprímelo debajo del código QR en el ticket o PDF (`Código de Seguridad: K9pL2m`).
> 2. `signedDate` (`08-11-2026 17:30:00`) → Imprímelo como `Fecha de Firma Digital`.
> 3. `qr_url` → Conviértelo en imagen QR en la factura impresa/PDF.
> 4. `signedXml` → Guárdalo en una columna `LONGTEXT` o archivo para cumplir con los **10 años de conservación legal** exigidos por la DGII.
> 5. `dgiiTrackId` y `status` → Estado fiscal en la DGII (`Aceptado`, `Aceptado Condicional`, `En Proceso`, `Rechazado`).

---

### 6.4. Paso 4: Consultar Estado o Anular Secuencias (`ANECF`)

#### A) Consultar el estado de un e-NCF (`GET /{env}/documentos-ecf?ecf={eNCF}`)
```http
GET https://ecf.tudominio.com/TesteCF/documentos-ecf?ecf=E310000000001
Authorization: Bearer {idToken}
X-API-KEY: sk_test_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c
```

#### B) Consultar hasta 100 e-NCF en una sola llamada (`POST /{env}/documentos-ecf/status/batch`)
```http
POST https://ecf.tudominio.com/TesteCF/documentos-ecf/status/batch
Authorization: Bearer {idToken}
X-API-KEY: sk_test_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c
Content-Type: application/json

{
  "ecfs": ["E310000000001", "E320000000015"]
}
```

#### C) Anular rangos de secuencias no utilizadas (`POST /{env}/customer/void-ncf`)
```http
POST https://ecf.tudominio.com/TesteCF/customer/void-ncf
Authorization: Bearer {idToken}
Content-Type: application/json

{
  "rnc": "101555555",
  "ranges": [
    {
      "tipoEcf": 31,
      "desde": "E310000000050",
      "hasta": "E310000000055"
    }
  ]
}
```

---

### 6.5. Clase PHP Lista para Copiar y Pegar en Cualquier Otro Sistema PHP / Laravel

Si tienes otro sistema de facturación hecho en **PHP (o Laravel / CodeIgniter / Symfony)**, solo copia esta clase `DgiiSellerNetClient.php` para conectarlo en 5 minutos a tu VPS:

```php
<?php

class DgiiSellerNetClient
{
    private string $baseUrl;
    private string $env;
    private string $email;
    private string $password;
    private string $apiKey;
    private ?string $bearerToken = null;

    public function __construct(
        string $baseUrl,   // Ej: 'https://ecf.tudominio.com'
        string $env,       // 'TesteCF' | 'CerteCF' | 'eCF'
        string $email,
        string $password,
        string $apiKey
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->env = $env;
        $this->email = $email;
        $this->password = $password;
        $this->apiKey = $apiKey;
    }

    public function authenticate(): string
    {
        if ($this->bearerToken) {
            return $this->bearerToken;
        }

        $res = $this->request('POST', "/{$this->env}/customer/authentication", [
            'email' => $this->email,
            'password' => $this->password,
        ], false);

        return $this->bearerToken = $res['idToken'];
    }

    public function uploadCertificateP12(string $rnc, string $p12FilePath, string $p12Password): array
    {
        $base64 = base64_encode(file_get_contents($p12FilePath));
        return $this->request('POST', "/{$this->env}/customer/certificate", [
            'rnc' => preg_replace('/\D+/', '', $rnc),
            'p12' => $base64,
            'password' => $p12Password,
        ]);
    }

    public function sendEcf(array $ecfPayload, bool $validateOnly = false): array
    {
        $query = $validateOnly ? '?validate=true' : '';
        return $this->request('POST', "/{$this->env}/documentos-ecf{$query}", $ecfPayload);
    }

    public function checkStatus(string $encf): array
    {
        return $this->request('GET', "/{$this->env}/documentos-ecf?ecf=" . urlencode($encf));
    }

    private function request(string $method, string $path, array $body = [], bool $withAuth = true): array
    {
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($withAuth) {
            $token = $this->authenticate();
            $headers[] = "Authorization: Bearer {$token}";
            $headers[] = "X-API-KEY: {$this->apiKey}";
        }

        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 45,
        ]);

        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode((string) $raw, true) ?? [];
        if ($status >= 400) {
            throw new RuntimeException($decoded['message'] ?? "Error HTTP {$status}: {$raw}");
        }

        return $decoded;
    }
}
```

---

## 🖥️ 7. Portal Web SaaS Estilo MSeller Integrado en el Motor (`/dashboard`), Control de Planes y Usuarios

El microservicio `.NET 8` incluye su propio **Portal Web de Gestión Multi-Tenant** inspirado directamente en `https://ecf.mseller.app/dashboard`, construido con diseño moderno en **Tailwind CSS**, tipografía **Plus Jakarta Sans**, base de datos SQLite y sistema de seguridad con autenticación PBKDF2:
- **En Local:** `http://127.0.0.1:8080/dashboard` (o `http://127.0.0.1:8080/login`)
- **En tu VPS:** `https://ecf.tudominio.com/dashboard` (o `https://ecf.tudominio.com/login`)

---

### 7.1. ¿Dónde se generan y dónde se configuran las API Keys y Webhook Secrets?

Muchas veces surge la duda: *¿Dónde genero `SELLERNET_API_KEY_TESTECF`? ¿Tengo que ponerlo en `.env` o en el panel Master?*

```
                    ┌──────────────────────────────────────────────┐
                    │    1. EN EL MOTOR (.NET 8 en el VPS)         │
                    │  dgii-ecf-service/.env o /dashboard/api-keys │
                    │  Define las llaves que el motor acepta:      │
                    │  • ECF_API_KEY_TESTECF                       │
                    │  • ECF_API_KEY_CERTECF                       │
                    │  • ECF_API_KEY_ECF                           │
                    │  • LARAVEL_WEBHOOK_SECRET                    │
                    └──────────────────────┬───────────────────────┘
                                           │
                        Se conectan y coinciden con
                                           │
                    ┌──────────────────────▼───────────────────────┐
                    │       2. EN GLP CONTROL (Laravel)            │
                    │                                              │
                    │  A) Nivel Global (.env de Laravel):          │
                    │     SELLERNET_API_KEY_TESTECF=...            │
                    │     SELLERNET_API_KEY_CERTECF=...            │
                    │     SELLERNET_API_KEY_ECF=...                │
                    │     SELLERNET_WEBHOOK_SECRET=...             │
                    │                                              │
                    │  B) O Nivel Empresa (Panel Master de GLP):   │
                    │     Master -> Empresas -> PEGUERO GAS        │
                    │     -> e-CF / Motor Fiscal -> Paso 1         │
                    │     -> Desplegable "Credenciales API"        │
                    └──────────────────────────────────────────────┘
```

1. **¿Dónde se generan las llaves?**
   - **Forma Automática (Recomendada):** Entras al Portal del Motor en [`/dashboard/api-keys`](http://127.0.0.1:8080/dashboard/api-keys) y el motor genera llaves criptográficas únicas para cada empresa (con prefijos `sk_test_...`, `sk_cert_...`, `sk_prod_...`) con el botón **«🔄 Regenerar Llaves»**.
   - **Forma Manual:** Puedes inventar cualquier frase secreta segura (ej. `mi_clave_secreta_empresa1_2026`).

2. **¿Dónde se configuran en GLP Control?**
   - **Opción A (Global en `.env`):** Si todas las empresas de tu GLP Control usan las mismas llaves maestras del VPS, las colocas en el `.env` de Laravel (`SELLERNET_API_KEY_TESTECF=...`).
   - **Opción B (Directo en Master por Empresa, sin tocar `.env`):**
     Entras a **Master → Empresas → (Tu Empresa) → Pestaña e-CF / Motor Fiscal**.
     En el **Paso 1**, abres el acordeón:  
     👉 **«🔑 Credenciales API y Secretos Webhook de SellerNet (Opcional)»**.  
     Allí puedes escribir o pegar las llaves de esa empresa directamente en el formulario y hacer clic en **Guardar**. Si las dejas vacías, el sistema automáticamente toma las llaves por defecto de tu `.env`.

---

### 7.2. ¿Dónde se gestiona la Base de Datos de este Portal?

La base de datos del motor es **SQLite WAL de alta velocidad**, almacenada directamente en el VPS en:
📁 **`dgii-ecf-service/data/ecf_engine.db`**

**Ventajas clave:**
- **Cero mantenimiento:** No necesitas instalar MySQL, MariaDB ni PostgreSQL en el VPS para este microservicio.
- **Respaldo con 1 solo comando:** Con hacer `cp data/ecf_engine.db backup.db` o `tar -czvf backup-data.tar.gz data/` tienes respaldados todos los comprobantes, XMLs de 10 años, empresas y usuarios.
- **Tablas que administra automáticamente:**
  1. `portal_users`: Usuarios con acceso al portal web, roles (`admin` o `tenant`) y contraseñas cifradas.
  2. `tenants`: Cada empresa/cliente con su RNC, razón social, plan contratado, límite mensual de facturas, candado comercial y llaves API.
  3. `ecf_submissions`: Historial completo de e-CF emitidos con su XML firmado (`signed_xml`), código de seguridad, URL del Timbre QR y montos en RD$.
  4. `anecf_voids`: Anulaciones oficiales de rangos de secuencias ante la DGII.
  5. `incoming_documents`: Facturas electrónicas que otros proveedores le envían a tus clientes.

---

### 7.3. Seguridad, Login y Gestión de Usuarios (`/dashboard/users`)

Para garantizar máxima seguridad y evitar accesos no autorizados:
1. **Acceso Restringido con Pantalla de Login (`/login`):**
   - No hay bypass automático: todo usuario debe autenticarse.
   - Las contraseñas se almacenan mediante **PBKDF2 con SHA-256 y 100,000 iteraciones**.
   - La sesión viaja cifrada y firmada criptográficamente con HMAC-SHA256 en la cookie `ecf_portal_session`.
2. **Credenciales Iniciales del Administrador Master:**
   - **Usuario / Correo:** `ecf@glpcontrol.local` (o el configurado en `ECF_AUTH_EMAIL`)
   - **Contraseña:** `ChangeThisStrongPassword!2026` (o la configurada en `ECF_AUTH_PASSWORD`)
3. **Módulo de Usuarios (`/dashboard/users`):**
   - El Administrador Master puede crear usuarios adicionales desde el menú lateral:
     - **Rol SuperAdmin:** Tiene acceso total a todas las empresas, puede cambiar planes, límites, llaves y certificados.
     - **Rol Cliente / Contador:** Se restringe a un RNC específico (ej. `131090257`). Cuando ese usuario entra, **solo ve las facturas, timbres y XMLs de su empresa**, sin poder ver las demás empresas del sistema.

---

### 7.4. Capacidades y Diseño del Portal (`Tailwind CSS`)

- **Diseño Ultra-Profesional:** Tipografía `Plus Jakarta Sans` y `JetBrains Mono`, barra lateral en azul marino profundo (`#0b1329`), selector de empresa activa, y barra superior con indicador en vivo del motor y perfil del usuario.
- **Panel Principal (`/dashboard`):** Contador de documentos aceptados, condicionales y rechazados, barra de progreso mensual (`X de 200 e-CF`), monto total facturado en el mes en `RD$` y comparativa con el mes anterior.
- **Herramientas de Autoservicio:**
  - **Firmar XML (`/dashboard/tools/sign-xml`):** Firma cualquier XML o JSON con el `.p12` del cliente.
  - **Anular Secuencias (`/dashboard/tools/void-ncf`):** Envía anulaciones `ANECF` a la DGII.
  - **Certificación DGII (`/dashboard/dgii-certification`):** Ejecuta el set de pruebas `E31`–`E47`.
  - **Límites y Facturación (`/dashboard/billing`):** Ajusta cupos mensuales (ej. 200 facturas) y activa o desactiva la suspensión comercial en 1 clic.
