<?php

$sqlFile = 'C:/Users/starl/.gemini/antigravity/brain/065cc055-dbad-4018-8360-a21b6bb17f49/.user_uploaded/media_1793140278081_931f96b7.sql';
if (!file_exists($sqlFile)) {
    die("File not found\n");
}

$handle = fopen($sqlFile, 'r');
$inMigrations = false;
$migrations = [];

while (($line = fgets($handle)) !== false) {
    if (strpos($line, "INSERT INTO `migrations`") !== false) {
        $inMigrations = true;
    }
    if ($inMigrations) {
        // extract (id, 'migration_name', batch)
        if (preg_match_all("/\(\d+,\s*'([^']+)',\s*\d+\)/", $line, $matches)) {
            foreach ($matches[1] as $m) {
                $migrations[] = $m;
            }
        }
        if (strpos($line, ";") !== false) {
            break;
        }
    }
}
fclose($handle);

echo "Found " . count($migrations) . " migrations in uploaded SQL:\n";
foreach ($migrations as $m) {
    echo " - $m\n";
}

// Compare with migrations on disk
$diskFiles = glob(__DIR__ . '/../database/migrations/*.php');
$diskMigrations = [];
foreach ($diskFiles as $f) {
    $name = basename($f, '.php');
    $diskMigrations[] = $name;
}

echo "\nMissing migrations that need to be run:\n";
$missing = array_diff($diskMigrations, $migrations);
foreach ($missing as $m) {
    echo " * $m\n";
}

