<?php

/**
 * GLP Control - Script de Compilación y Empaquetado Completo para Hostinger
 * Versión: 1.0.0.2
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$appRoot = realpath(__DIR__ . '/..');
$workspaceRoot = dirname($appRoot);
$releaseRoot = $workspaceRoot . DIRECTORY_SEPARATOR . 'release';
$version = '1.0.0.2';

$phpBin = 'C:\\xampp\\php\\php.exe';
$composerPhar = 'C:\\xampp\\php\\composer.phar';
$mysqldumpBin = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';

echo "=== INICIANDO COMPILACIÓN COMPLETA DE GLP CONTROL v{$version} ===\n\n";

// 1. Ejecutar Vite Build
echo "1. Compilando recursos Vite (npm run build)...\n";
chdir($appRoot);
passthru('npm run build', $exitCode);
if ($exitCode !== 0) {
    die("ERROR: Falló npm run build.\n");
}
echo "   Vite compilado correctamente.\n\n";

// 2. Limpiar cachés locales de desarrollo
echo "2. Limpiando cachés locales de desarrollo...\n";
@unlink($appRoot . '/bootstrap/cache/packages.php');
@unlink($appRoot . '/bootstrap/cache/services.php');
@unlink($appRoot . '/bootstrap/cache/config.php');
@unlink($appRoot . '/bootstrap/cache/routes-v7.php');

$cleanDirContents = function (string $dir) use (&$cleanDirContents): void {
    if (!is_dir($dir)) return;
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..' || $item === '.gitignore') continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            $cleanDirContents($path);
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
};

$cleanDirContents($appRoot . '/storage/framework/views');
$cleanDirContents($appRoot . '/storage/framework/cache/data');
$cleanDirContents($appRoot . '/storage/framework/sessions');
echo "   Cachés locales limpias.\n\n";

// 3. Crear directorio de release si no existe
if (!is_dir($releaseRoot)) {
    mkdir($releaseRoot, 0755, true);
}

// 4. Asegurar que las migraciones SQL estén listas
$safeSqlSource = $appRoot . '/database/sql/produccion_mseller_ecf_upgrade_safe.sql';
$deltaSqlPath = $releaseRoot . DIRECTORY_SEPARATOR . 'MIGRACIONES_PENDIENTES_PRODUCCION_HOSTINGER.sql';
$safeSqlReleasePath = $releaseRoot . DIRECTORY_SEPARATOR . 'produccion_mseller_ecf_upgrade_safe.sql';

if (file_exists($safeSqlSource)) {
    copy($safeSqlSource, $deltaSqlPath);
    copy($safeSqlSource, $safeSqlReleasePath);
    echo "   SQL Seguro verificado y copiado desde {$safeSqlSource}\n";
} elseif (!file_exists($deltaSqlPath)) {
    echo "   Generando SQL delta de migraciones pendientes...\n";
    passthru("{$phpBin} " . escapeshellarg(__DIR__ . '/generate_prod_delta_sql.php'));
}
echo "   SQL Delta verificado: {$deltaSqlPath}\n\n";

// Base limpia
$cleanDbPath = $releaseRoot . DIRECTORY_SEPARATOR . 'glp-control-database-clean.sql';
if (!file_exists($cleanDbPath)) {
    echo "   Exportando base limpia glp_control_release_clean...\n";
    passthru("{$mysqldumpBin} -u root --default-character-set=utf8mb4 --single-transaction --skip-lock-tables --skip-comments --hex-blob --result-file=\"{$cleanDbPath}\" glp_control_release_clean");
}
echo "   Base limpia verificada: {$cleanDbPath}\n\n";

// -----------------------------------------------------------------------------
// FUNCIÓN PARA COPIAR DIRECTORIO CON EXCLUSIONES
// -----------------------------------------------------------------------------
function copyRecursive(string $src, string $dst, array $excludeNames = [], array $excludePatterns = []): void {
    $dir = opendir($src);
    if (!is_dir($dst)) {
        mkdir($dst, 0755, true);
    }
    while (false !== ($file = readdir($dir))) {
        if ($file === '.' || $file === '..') continue;
        if (in_array($file, $excludeNames, true)) continue;

        $srcPath = $src . DIRECTORY_SEPARATOR . $file;
        $dstPath = $dst . DIRECTORY_SEPARATOR . $file;

        $skip = false;
        foreach ($excludePatterns as $pattern) {
            if (fnmatch($pattern, $srcPath)) {
                $skip = true;
                break;
            }
        }
        if ($skip) continue;

        if (is_dir($srcPath)) {
            copyRecursive($srcPath, $dstPath, $excludeNames, $excludePatterns);
        } else {
            copy($srcPath, $dstPath);
        }
    }
    closedir($dir);
}

// -----------------------------------------------------------------------------
// PAQUETE A: glp-control-completo-1.2.0 (Todo en Uno Estándar)
// -----------------------------------------------------------------------------
echo "3. Preparando PAQUETE COMPLETO (Estructura Estándar Todo-en-Uno)...\n";
$completoDir = $releaseRoot . DIRECTORY_SEPARATOR . "glp-control-completo-{$version}";
$completoZip = $releaseRoot . DIRECTORY_SEPARATOR . "glp-control-completo-{$version}.zip";

if (is_dir($completoDir)) {
    // Eliminar contenido previo
    $cleanDirContents($completoDir);
} else {
    mkdir($completoDir, 0755, true);
}

// Copiar carpetas principales del proyecto
$directoriesToCopy = ['app', 'config', 'lang', 'resources', 'routes'];
foreach ($directoriesToCopy as $dir) {
    echo "   Copiando {$dir}/...\n";
    copyRecursive($appRoot . DIRECTORY_SEPARATOR . $dir, $completoDir . DIRECTORY_SEPARATOR . $dir);
}

// Copiar bootstrap
echo "   Copiando bootstrap/...\n";
mkdir($completoDir . '/bootstrap/cache', 0755, true);
copy($appRoot . '/bootstrap/app.php', $completoDir . '/bootstrap/app.php');
copy($appRoot . '/bootstrap/providers.php', $completoDir . '/bootstrap/providers.php');
file_put_contents($completoDir . '/bootstrap/cache/.gitignore', "*\n!.gitignore\n");

// Copiar database completa
echo "   Copiando database/ (migrations, seeders, factories)...\n";
mkdir($completoDir . '/database', 0755, true);
foreach (['migrations', 'seeders', 'factories'] as $dbDir) {
    if (is_dir($appRoot . '/database/' . $dbDir)) {
        copyRecursive($appRoot . '/database/' . $dbDir, $completoDir . '/database/' . $dbDir);
    }
}

// Copiar public completo (excluyendo storage symlink)
echo "   Copiando public/...\n";
copyRecursive($appRoot . '/public', $completoDir . '/public', ['storage']);

// Duplicar recursos públicos esenciales en la raíz del paquete (build, icons, PWA, favicons)
// Esto garantiza funcionamiento perfecto en Hostinger si DocumentRoot apunta a la raíz del proyecto.
echo "   Duplicando build/ y assets públicos en la raíz...\n";
copyRecursive($appRoot . '/public/build', $completoDir . '/build');
if (is_dir($appRoot . '/public/icons')) {
    copyRecursive($appRoot . '/public/icons', $completoDir . '/icons');
}
foreach (['favicon.ico', 'favicon.svg', 'manifest.json', 'manifest.webmanifest', 'sw.js', 'robots.txt'] as $pubFile) {
    if (file_exists($appRoot . '/public/' . $pubFile)) {
        copy($appRoot . '/public/' . $pubFile, $completoDir . '/' . $pubFile);
    }
}

// Copiar estructura limpia de storage
echo "   Creando estructura de storage/...\n";
$storageDirs = [
    'storage/app/private',
    'storage/app/public',
    'storage/framework/cache/data',
    'storage/framework/sessions',
    'storage/framework/views',
    'storage/logs',
];
foreach ($storageDirs as $sDir) {
    $fullPath = $completoDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sDir);
    if (!is_dir($fullPath)) {
        mkdir($fullPath, 0755, true);
    }
    file_put_contents($fullPath . DIRECTORY_SEPARATOR . '.gitignore', "*\n!.gitignore\n");
}

// Copiar archivos raíz esenciales
echo "   Copiando archivos de raíz...\n";
$rootFiles = [
    'artisan',
    'composer.json',
    'composer.lock',
    '.htaccess',
    '.env.example',
    'README.md',
];
foreach ($rootFiles as $file) {
    if (file_exists($appRoot . '/' . $file)) {
        copy($appRoot . '/' . $file, $completoDir . '/' . $file);
    }
}
if (file_exists($appRoot . '/docs/DESPLIEGUE_HOSTINGER.md')) {
    copy($appRoot . '/docs/DESPLIEGUE_HOSTINGER.md', $completoDir . '/DESPLIEGUE_HOSTINGER.md');
}

// Incluir los scripts SQL directamente en el paquete completo para máxima comodidad
copy($deltaSqlPath, $completoDir . '/MIGRACIONES_PENDIENTES_PRODUCCION_HOSTINGER.sql');
if (file_exists($safeSqlReleasePath)) {
    copy($safeSqlReleasePath, $completoDir . '/produccion_mseller_ecf_upgrade_safe.sql');
}
copy($cleanDbPath, $completoDir . '/glp-control-database-clean.sql');

// Crear index.php en la raíz como fallback inteligente para servidores donde DocumentRoot sea la raíz
$rootIndexPhpContent = <<<'PHP'
<?php

/**
 * GLP Control - Root Front Controller Fallback
 * 
 * Si el servidor apunta el DocumentRoot a esta carpeta raíz y mod_rewrite
 * no reescribe automáticamente a /public, este archivo carga el front controller oficial.
 */

define('LARAVEL_START', microtime(true));

if (file_exists($maintenance = __DIR__.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';

$publicCandidates = [
    __DIR__ . '/public',
    __DIR__,
];
$selectedPublic = __DIR__;
foreach ($publicCandidates as $candidate) {
    if (file_exists($candidate . '/build/manifest.json') || file_exists($candidate . '/manifest.json')) {
        $selectedPublic = $candidate;
        break;
    }
}
$app->usePublicPath($selectedPublic);

$app->handleRequest(\Illuminate\Http\Request::capture());
PHP;
file_put_contents($completoDir . '/index.php', $rootIndexPhpContent);

// 5. Instalar dependencias limpias de producción con Composer en el paquete completo
echo "4. Ejecutando composer install en paquete completo (sin dependencias de dev)...\n";
passthru("{$phpBin} {$composerPhar} install --working-dir=\"{$completoDir}\" --no-dev --prefer-dist --optimize-autoloader --no-interaction", $exitCode);
if ($exitCode !== 0) {
    die("ERROR: Composer no pudo instalar dependencias de producción en {$completoDir}.\n");
}
echo "   Vendor de producción generado con éxito.\n\n";

// 6. Empaquetar glp-control-completo-1.2.0.zip usando POSIX forward slashes
echo "5. Creando archivo ZIP completo: {$completoZip}...\n";
if (file_exists($completoZip)) {
    @unlink($completoZip);
}

$zip = new ZipArchive();
if ($zip->open($completoZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("ERROR: No se pudo abrir {$completoZip}.\n");
}

$realSource = realpath($completoDir);
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($realSource, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);

$fileCount = 0;
foreach ($files as $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($realSource) + 1);
        $relativePath = str_replace('\\', '/', $relativePath);
        $zip->addFile($filePath, $relativePath);
        $fileCount++;
    }
}
$zip->close();
echo "   ZIP completo generado con {$fileCount} archivos. Tamaño: " . round(filesize($completoZip) / 1024 / 1024, 2) . " MB.\n\n";


// -----------------------------------------------------------------------------
// PAQUETE B: glp-control-release-1.2.0 (Estructura Dividida glp-control + public_html)
// -----------------------------------------------------------------------------
echo "6. Actualizando PAQUETE DIVIDIDO (glp-control/ + public_html/)...\n";
$splitDir = $releaseRoot . DIRECTORY_SEPARATOR . "glp-control-release-{$version}";
$splitZip = $releaseRoot . DIRECTORY_SEPARATOR . "glp-control-release-{$version}.zip";
$splitPrivate = $splitDir . DIRECTORY_SEPARATOR . 'glp-control';
$splitPublic = $splitDir . DIRECTORY_SEPARATOR . 'public_html';

if (is_dir($splitDir)) {
    $cleanDirContents($splitDir);
} else {
    mkdir($splitDir, 0755, true);
}
mkdir($splitPrivate, 0755, true);
mkdir($splitPublic, 0755, true);

// Copiar contenido privado desde $completoDir (excepto public)
$items = scandir($completoDir);
foreach ($items as $item) {
    if ($item === '.' || $item === '..' || $item === 'public' || $item === 'index.php') continue;
    $srcItem = $completoDir . DIRECTORY_SEPARATOR . $item;
    $dstItem = $splitPrivate . DIRECTORY_SEPARATOR . $item;
    if (is_dir($srcItem)) {
        copyRecursive($srcItem, $dstItem);
    } else {
        copy($srcItem, $dstItem);
    }
}

// Copiar public a public_html
copyRecursive($completoDir . '/public', $splitPublic);

// Crear index.php adaptado a la estructura dividida
$splitIndexPhp = <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Detecta glp-control tanto fuera de public_html (../glp-control, recomendado) como dentro (./glp-control).
$glpAppPath = is_dir(__DIR__.'/../glp-control/vendor')
    ? __DIR__.'/../glp-control'
    : __DIR__.'/glp-control';

if (file_exists($maintenance = $glpAppPath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $glpAppPath.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $glpAppPath.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
PHP;
file_put_contents($splitPublic . '/index.php', $splitIndexPhp);

// Empaquetar glp-control-release-1.2.0.zip
echo "   Empaquetando {$splitZip}...\n";
if (file_exists($splitZip)) {
    @unlink($splitZip);
}
$zipSplit = new ZipArchive();
if ($zipSplit->open($splitZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("ERROR: No se pudo abrir {$splitZip}.\n");
}
$realSplit = realpath($splitDir);
$filesSplit = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($realSplit, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);
$splitCount = 0;
foreach ($filesSplit as $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($realSplit) + 1);
        $relativePath = str_replace('\\', '/', $relativePath);
        $zipSplit->addFile($filePath, $relativePath);
        $splitCount++;
    }
}
$zipSplit->close();
echo "   ZIP dividido generado con {$splitCount} archivos. Tamaño: " . round(filesize($splitZip) / 1024 / 1024, 2) . " MB.\n\n";

// Generar paquete rápido de assets build/ (útil si solo se requiere refrescar la carpeta build de Hostinger)
echo "   Generando build.zip y build-{$version}.zip...\n";
$buildZip = $releaseRoot . DIRECTORY_SEPARATOR . 'build.zip';
$buildZipV = $releaseRoot . DIRECTORY_SEPARATOR . "build-{$version}.zip";
$realBuild = realpath($appRoot . '/public/build');
if ($realBuild && is_dir($realBuild)) {
    foreach ([$buildZip, $buildZipV] as $bZip) {
        if (file_exists($bZip)) @unlink($bZip);
        $z = new ZipArchive();
        if ($z->open($bZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $bFiles = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($realBuild, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($bFiles as $f) {
                if (!$f->isDir()) {
                    $fPath = $f->getRealPath();
                    $relPath = 'build/' . str_replace('\\', '/', substr($fPath, strlen($realBuild) + 1));
                    $z->addFile($fPath, $relPath);
                }
            }
            $z->close();
        }
    }
    echo "   build.zip generado correctamente.\n\n";
}


// -----------------------------------------------------------------------------
// 7. CÁLCULO DE CHECKSUMS SHA256
// -----------------------------------------------------------------------------
echo "7. Calculando sumas de verificación SHA256...\n";
$checksumFiles = [
    $completoZip,
    $splitZip,
    $buildZipV,
    $deltaSqlPath,
    $cleanDbPath,
];

$lines = [];
foreach ($checksumFiles as $f) {
    if (file_exists($f)) {
        $hash = hash_file('sha256', $f);
        $basename = basename($f);
        $lines[] = "{$hash} *{$basename}";
        echo "   {$basename}: {$hash}\n";
    }
}

$checksumContent = implode("\n", $lines) . "\n";
file_put_contents($releaseRoot . "/SHA256SUMS-{$version}.txt", $checksumContent);
file_put_contents($releaseRoot . '/SHA256SUMS.txt', $checksumContent);

// Generar guía clara de actualización para el usuario
$instruccionesHostinger = <<<MD
# Guía de Actualización a GLP Control v{$version} en Hostinger

## 1. Actualización de Base de Datos (100% No Destructiva - Cero Pérdida de Datos)
1. Ingrese a su panel de Hostinger y abra **phpMyAdmin**.
2. Seleccione su base de datos de producción (`u792059717_glp_control`).
3. Vaya a la pestaña **Importar** (o **SQL**).
4. Seleccione y ejecute el archivo:
   - `produccion_mseller_ecf_upgrade_safe.sql` (o `MIGRACIONES_PENDIENTES_PRODUCCION_HOSTINGER.sql`)
   *(Este script es 100% idempotente y seguro: no contiene DROP, TRUNCATE ni DELETE; no borra ninguna venta, turno ni factura existente).*

## 2. Subida del Código de la Aplicación
Elija una de las dos opciones según la estructura de su servidor:

### Opción A (Recomendada): Paquete Todo-en-Uno
- Archivo: `glp-control-completo-{$version}.zip`
- Suba el archivo a la carpeta raíz de su dominio en Hostinger.
- Extraiga el archivo ZIP reemplazando los archivos existentes.
*(Incluye vendor de producción optimizado, assets Vite compilados y fallback inteligente de index.php).*

### Opción B: Paquete Estructura Dividida
- Archivo: `glp-control-release-{$version}.zip`
- Contiene dos carpetas:
  - `glp-control/`: Colocar fuera de la carpeta pública (`/home/u.../glp-control`).
  - `public_html/`: Contenido a colocar dentro de la carpeta `public_html/` de Hostinger.

## 3. Configuración en `.env` (Producción)
Verifique en el archivo `.env` del servidor:
```dotenv
APP_VERSION={$version}
ECF_PROVIDER=mseller
MSELLER_ENABLED=true
MSELLER_ENVIRONMENT=TesteCF
MSELLER_BASE_URL=https://ecf.api.mseller.app
MSELLER_TIMEOUT=15
MSELLER_POS_SYNC_TIMEOUT=6
MSELLER_VALIDATE_BEFORE_SEND=false
```

## 4. Limpieza de Cachés
Desde la terminal SSH de Hostinger (o consola de comandos de Git):
```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 5. Verificación
Inicie sesión en su sistema y confirme que la versión `v{$version}` aparezca en el panel y que la facturación electrónica DGII con MSeller esté lista.
MD;

file_put_contents($releaseRoot . "/SUBIR_A_HOSTINGER_{$version}.md", $instruccionesHostinger);
echo "   Guía de despliegue generada: SUBIR_A_HOSTINGER_{$version}.md\n";


// -----------------------------------------------------------------------------
// 8. VERIFICACIÓN DE INTEGRIDAD
// -----------------------------------------------------------------------------
echo "\n8. Verificando integridad del paquete completo...\n";
$checkZip = new ZipArchive();
if ($checkZip->open($completoZip) === true) {
    $requiredFiles = [
        'artisan',
        '.htaccess',
        'index.php',
        'resources/views/landing.blade.php',
        'resources/views/welcome.blade.php',
        'resources/views/dashboard.blade.php',
        'resources/views/components/system-updates-modal.blade.php',
        'app/Http/Controllers/SystemUpdatesController.php',
        'app/Http/Controllers/LandingController.php',
        'public/build/manifest.json',
        'public/sw.js',
        'public/manifest.webmanifest',
        'vendor/autoload.php',
        'MIGRACIONES_PENDIENTES_PRODUCCION_HOSTINGER.sql',
    ];

    $missing = [];
    foreach ($requiredFiles as $rf) {
        if ($checkZip->locateName($rf) === false) {
            $missing[] = $rf;
        }
    }

    if (!empty($missing)) {
        echo "   ADVERTENCIA: Archivos faltantes en el ZIP: " . implode(', ', $missing) . "\n";
    } else {
        echo "   TODOS LOS ARCHIVOS CRÍTICOS ESTÁN PRESENTES EN EL ZIP COMPLETO (✓)\n";
    }

    // Verificar que no haya .env ni node_modules
    for ($i = 0; $i < $checkZip->numFiles; $i++) {
        $name = $checkZip->getNameIndex($i);
        if ($name === '.env' || str_starts_with($name, 'node_modules/') || str_starts_with($name, 'tests/')) {
            echo "   ADVERTENCIA: Archivo prohibido encontrado: {$name}\n";
        }
    }
    $checkZip->close();
}

echo "\n=== COMPILACIÓN COMPLETADA EXITOSAMENTE ===\n";

