<?php

$sourceDir = 'c:/xampp/htdocs/dispensadora de GLP/release/glp-control-release-1.2.0';
$zipPath = 'c:/xampp/htdocs/dispensadora de GLP/release/glp-control-release-1.2.0.zip';

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("Cannot open zip\n");
}

$realSource = realpath($sourceDir);
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($realSource, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);

$count = 0;
foreach ($files as $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($realSource) + 1);
        $relativePath = str_replace('\\', '/', $relativePath);
        $zip->addFile($filePath, $relativePath);
        $count++;
    }
}
$zip->close();
echo "Rebuilt ZIP with pure POSIX forward slashes! Files: $count, Size: " . filesize($zipPath) . " bytes\n";

