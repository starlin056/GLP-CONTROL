param(
    [string]$Version = '1.0.0',
    [string]$CleanDatabase = 'glp_control_release_clean'
)

$ErrorActionPreference = 'Stop'
$appRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$workspaceRoot = (Resolve-Path (Join-Path $appRoot '..')).Path
$releaseRoot = Join-Path $workspaceRoot 'release'
$stageRoot = Join-Path $releaseRoot '.stage-glp-control'
$privateRoot = Join-Path $stageRoot 'glp-control'
$publicRoot = Join-Path $stageRoot 'public_html'
$archivePath = Join-Path $releaseRoot "glp-control-release-$Version.zip"
$databasePath = Join-Path $releaseRoot 'glp-control-database-clean.sql'
$checksumPath = Join-Path $releaseRoot 'SHA256SUMS.txt'
$php = 'C:\xampp\php\php.exe'
$composer = 'C:\xampp\php\composer.phar'
$mysqldump = 'C:\xampp\mysql\bin\mysqldump.exe'
$utf8NoBom = New-Object System.Text.UTF8Encoding($false)

if ($CleanDatabase -ne 'glp_control_release_clean') {
    throw 'Por seguridad, este script solo exporta la base dedicada glp_control_release_clean.'
}
foreach ($required in @($php, $composer, $mysqldump)) {
    if (-not (Test-Path -LiteralPath $required)) { throw "No se encontró la dependencia local: $required" }
}

New-Item -ItemType Directory -Path $releaseRoot -Force | Out-Null
$resolvedRelease = (Resolve-Path $releaseRoot).Path
if (-not $stageRoot.StartsWith($resolvedRelease + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) {
    throw 'La ruta temporal quedó fuera de release; operación cancelada.'
}
if (Test-Path -LiteralPath $stageRoot) { Remove-Item -LiteralPath $stageRoot -Recurse -Force }
foreach ($oldArtifact in @($archivePath, $databasePath, $checksumPath)) {
    if (Test-Path -LiteralPath $oldArtifact) { Remove-Item -LiteralPath $oldArtifact -Force }
}
New-Item -ItemType Directory -Path $privateRoot, $publicRoot -Force | Out-Null

function Copy-Directory([string]$RelativePath) {
    $source = Join-Path $appRoot $RelativePath
    $destination = Join-Path $privateRoot $RelativePath
    New-Item -ItemType Directory -Path $destination -Force | Out-Null
    Get-ChildItem -LiteralPath $source -Force | Copy-Item -Destination $destination -Recurse -Force
}

foreach ($directory in @('app', 'config', 'resources', 'routes', 'lang')) { Copy-Directory $directory }
New-Item -ItemType Directory -Path (Join-Path $privateRoot 'bootstrap'), (Join-Path $privateRoot 'database') -Force | Out-Null
Copy-Item -LiteralPath (Join-Path $appRoot 'bootstrap\app.php') -Destination (Join-Path $privateRoot 'bootstrap\app.php')
Copy-Item -LiteralPath (Join-Path $appRoot 'bootstrap\providers.php') -Destination (Join-Path $privateRoot 'bootstrap\providers.php')
foreach ($directory in @('migrations', 'seeders')) {
    $destination = Join-Path $privateRoot "database\$directory"
    New-Item -ItemType Directory -Path $destination -Force | Out-Null
    Get-ChildItem -LiteralPath (Join-Path $appRoot "database\$directory") -Force | Copy-Item -Destination $destination -Recurse -Force
}
foreach ($file in @('artisan', 'composer.json', 'composer.lock', '.env.hostinger.example', '.htaccess', 'DESPLIEGUE_HOSTINGER.md')) {
    Copy-Item -LiteralPath (Join-Path $appRoot $file) -Destination (Join-Path $privateRoot $file)
}

foreach ($directory in @(
    'bootstrap\cache', 'storage\app\private', 'storage\app\public',
    'storage\framework\cache\data', 'storage\framework\sessions',
    'storage\framework\views', 'storage\logs'
)) {
    $path = Join-Path $privateRoot $directory
    New-Item -ItemType Directory -Path $path -Force | Out-Null
    [IO.File]::WriteAllText((Join-Path $path '.gitignore'), "*`n!.gitignore`n", $utf8NoBom)
}

Get-ChildItem -LiteralPath (Join-Path $appRoot 'public') -Force |
    Where-Object { $_.Name -ne 'storage' } |
    Copy-Item -Destination $publicRoot -Recurse -Force
$publicIndex = Join-Path $publicRoot 'index.php'
$indexContents = Get-Content -LiteralPath $publicIndex -Raw
$indexContents = $indexContents.Replace("__DIR__.'/../storage/", "__DIR__.'/../glp-control/storage/")
$indexContents = $indexContents.Replace("__DIR__.'/../vendor/", "__DIR__.'/../glp-control/vendor/")
$indexContents = $indexContents.Replace("__DIR__.'/../bootstrap/", "__DIR__.'/../glp-control/bootstrap/")
$indexContents = $indexContents.Replace("`$app = require_once __DIR__.'/../glp-control/bootstrap/app.php';", "`$app = require_once __DIR__.'/../glp-control/bootstrap/app.php';`r`n`$app->usePublicPath(__DIR__);")
[IO.File]::WriteAllText($publicIndex, $indexContents, $utf8NoBom)

& $php $composer install --working-dir=$privateRoot --no-dev --prefer-dist --optimize-autoloader --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Composer no pudo construir vendor de producción.' }
if (Test-Path -LiteralPath (Join-Path $privateRoot 'vendor\bin\phpunit')) { throw 'El paquete contiene dependencias de desarrollo.' }
foreach ($forbidden in @('.env', 'tests', 'node_modules', 'package.json', 'package-lock.json', 'phpunit.xml')) {
    if (Test-Path -LiteralPath (Join-Path $privateRoot $forbidden)) { throw "Contenido prohibido en el paquete: $forbidden" }
}

& $mysqldump -u root --default-character-set=utf8mb4 --single-transaction --skip-lock-tables --skip-comments --hex-blob --result-file=$databasePath $CleanDatabase
if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $databasePath)) { throw 'No se pudo crear la base limpia.' }

Compress-Archive -Path (Join-Path $stageRoot '*') -DestinationPath $archivePath -CompressionLevel Optimal
$hashLines = @($archivePath, $databasePath) | ForEach-Object {
    $hash = Get-FileHash -Algorithm SHA256 -LiteralPath $_
    "$($hash.Hash.ToLowerInvariant()) *$([IO.Path]::GetFileName($_))"
}
Set-Content -LiteralPath $checksumPath -Value $hashLines -Encoding ascii

Add-Type -AssemblyName System.IO.Compression.FileSystem
$archive = [IO.Compression.ZipFile]::OpenRead($archivePath)
try {
    $entryNames = @($archive.Entries | ForEach-Object { $_.FullName.Replace('\', '/') })
    if ($entryNames -match '(^|/)\.env$|(^|/)tests/|(^|/)node_modules/|(^|/)storage/logs/[^.]+') {
        throw 'La verificación final encontró contenido privado o de desarrollo en el ZIP.'
    }
    if (-not ($entryNames -contains 'public_html/index.php') -or -not ($entryNames -contains 'glp-control/artisan')) {
        throw 'El ZIP no contiene la estructura Hostinger esperada.'
    }
} finally {
    $archive.Dispose()
}

Remove-Item -LiteralPath $stageRoot -Recurse -Force
Write-Host "Release creado: $archivePath"
Write-Host "Base limpia: $databasePath"
Write-Host "Sumas SHA-256: $checksumPath"
