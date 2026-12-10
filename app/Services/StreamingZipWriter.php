<?php

namespace App\Services;

use RuntimeException;

/**
 * Escritor ZIP secuencial de una sola pasada (sin reescrituras en disco y con consumo mínimo de RAM).
 *
 * Ideal para empaquetar miles de PDFs en hosting compartido:
 * - Usa 1 solo descriptor de archivo en todo el proceso (evita límites `ulimit -n` de ZipArchive).
 * - Escribe archivos ya comprimidos (PDF, XLSX) en modo STORE (0) sin recompresión ni copias temporales.
 * - Comprime texto/CSV con DEFLATE (8) y marca bandera UTF-8 (bit 11 / 0x0800) para acentos.
 */
class StreamingZipWriter
{
    /** @var resource|null */
    private $handle = null;

    /** @var array<int, string> */
    private array $centralDirectory = [];

    private int $offset = 0;

    private int $entryCount = 0;

    private bool $closed = false;

    public function __construct(private readonly string $fullPath)
    {
        $dir = dirname($fullPath);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio del archivo ZIP: {$dir}");
        }

        $fp = @fopen($fullPath, 'wb');
        if ($fp === false) {
            throw new RuntimeException("No se pudo abrir el archivo ZIP para escritura: {$fullPath}");
        }

        // Búfer de escritura de 256 KB para minimizar syscalls en discos compartidos
        @stream_set_write_buffer($fp, 262144);
        $this->handle = $fp;
    }

    /**
     * Agrega un archivo desde disco sin recomprimir (óptimo para PDFs y archivos .xlsx ya comprimidos).
     */
    public function addStoredFile(string $entryName, string $sourcePath, ?int $mtime = null): void
    {
        $this->assertOpen();

        if (! is_file($sourcePath)) {
            throw new RuntimeException("El archivo fuente para el ZIP no existe: {$sourcePath}");
        }

        $size = @filesize($sourcePath);
        if ($size === false) {
            throw new RuntimeException("No se pudo leer el tamaño de {$sourcePath}");
        }

        $ts = $mtime ?? (@filemtime($sourcePath) ?: time());

        // Archivos pequeños/medianos (<= 2 MB): lectura en 1 llamada C + CRC32 directo
        if ($size <= 2 * 1024 * 1024) {
            $bytes = @file_get_contents($sourcePath);
            if ($bytes === false) {
                throw new RuntimeException("No se pudo leer el archivo {$sourcePath} para agregar al ZIP.");
            }
            $this->writeEntry($entryName, $bytes, strlen($bytes), crc32($bytes), 0, $ts);

            return;
        }

        // Archivos grandes (> 2 MB): streaming puro con hash_file + stream_copy_to_stream
        $crcHex = @hash_file('crc32b', $sourcePath);
        if ($crcHex === false) {
            throw new RuntimeException("No se pudo calcular CRC32 de {$sourcePath}.");
        }
        $crc = (int) hexdec($crcHex);

        $normalized = $this->normalizeEntryName($entryName);
        [$dosTime, $dosDate] = $this->dosDateTime($ts);
        $nameLen = strlen($normalized);

        $localHeader = pack(
            'VvvvvvVVVvv',
            0x04034B50,
            20,
            0x0800,
            0,
            $dosTime,
            $dosDate,
            $crc,
            $size,
            $size,
            $nameLen,
            0
        ).$normalized;

        $this->writeRaw($localHeader);

        $src = @fopen($sourcePath, 'rb');
        if ($src === false) {
            throw new RuntimeException("No se pudo abrir {$sourcePath} para streaming al ZIP.");
        }

        try {
            $copied = stream_copy_to_stream($src, $this->handle);
            if ($copied === false || $copied !== $size) {
                throw new RuntimeException("Escritura incompleta al copiar {$sourcePath} al ZIP.");
            }
        } finally {
            fclose($src);
        }

        $this->appendCentralDirectory($normalized, 0, $dosTime, $dosDate, $crc, $size, $size, $this->offset);
        $this->offset += strlen($localHeader) + $size;
        $this->entryCount++;
    }

    /**
     * Agrega una cadena de bytes en modo STORE (sin recomprimir).
     */
    public function addStoredString(string $entryName, string $content, ?int $mtime = null): void
    {
        $this->assertOpen();
        $size = strlen($content);
        $this->writeEntry($entryName, $content, $size, crc32($content), 0, $mtime ?? time());
    }

    /**
     * Agrega una cadena de texto/datos comprimiéndola con DEFLATE (óptimo para CSV e índices).
     */
    public function addDeflatedString(string $entryName, string $content, ?int $mtime = null): void
    {
        $this->assertOpen();
        $uncompressedSize = strlen($content);
        $crc = crc32($content);
        $ts = $mtime ?? time();

        if ($uncompressedSize > 64 && function_exists('gzdeflate')) {
            $compressed = @gzdeflate($content, 6);
            if ($compressed !== false && strlen($compressed) < $uncompressedSize) {
                $this->writeEntry($entryName, $compressed, $uncompressedSize, $crc, 8, $ts);

                return;
            }
        }

        $this->writeEntry($entryName, $content, $uncompressedSize, $crc, 0, $ts);
    }

    /**
     * Escribe el directorio central y el registro EOCD y cierra el archivo de forma segura.
     */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        if (! is_resource($this->handle)) {
            return;
        }

        try {
            $cdOffset = $this->offset;
            $cdSize = 0;

            foreach ($this->centralDirectory as $record) {
                $this->writeRaw($record);
                $cdSize += strlen($record);
            }

            $eocd = pack(
                'VvvvvVVv',
                0x06054B50,
                0,
                0,
                $this->entryCount,
                $this->entryCount,
                $cdSize,
                $cdOffset,
                0
            );
            $this->writeRaw($eocd);
        } finally {
            @fclose($this->handle);
            $this->handle = null;
            $this->centralDirectory = [];
        }
    }

    /**
     * Aborta y elimina el archivo parcial si ocurrió una excepción antes de cerrar.
     */
    public function abort(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        if (is_resource($this->handle)) {
            @fclose($this->handle);
            $this->handle = null;
        }
        $this->centralDirectory = [];
        if (is_file($this->fullPath)) {
            @unlink($this->fullPath);
        }
    }

    public function __destruct()
    {
        if (! $this->closed && is_resource($this->handle)) {
            $this->abort();
        }
    }

    private function writeEntry(
        string $entryName,
        string $payload,
        int $uncompressedSize,
        int $crc,
        int $method,
        int $timestamp
    ): void {
        $normalized = $this->normalizeEntryName($entryName);
        [$dosTime, $dosDate] = $this->dosDateTime($timestamp);
        $compressedSize = strlen($payload);
        $nameLen = strlen($normalized);

        $localHeader = pack(
            'VvvvvvVVVvv',
            0x04034B50,
            20,
            0x0800,
            $method,
            $dosTime,
            $dosDate,
            $crc,
            $compressedSize,
            $uncompressedSize,
            $nameLen,
            0
        ).$normalized;

        $this->writeRaw($localHeader);
        if ($compressedSize > 0) {
            $this->writeRaw($payload);
        }

        $this->appendCentralDirectory(
            $normalized,
            $method,
            $dosTime,
            $dosDate,
            $crc,
            $compressedSize,
            $uncompressedSize,
            $this->offset
        );

        $this->offset += strlen($localHeader) + $compressedSize;
        $this->entryCount++;
    }

    private function appendCentralDirectory(
        string $normalizedName,
        int $method,
        int $dosTime,
        int $dosDate,
        int $crc,
        int $compressedSize,
        int $uncompressedSize,
        int $localHeaderOffset
    ): void {
        $this->centralDirectory[] = pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014B50,
            20,
            20,
            0x0800,
            $method,
            $dosTime,
            $dosDate,
            $crc,
            $compressedSize,
            $uncompressedSize,
            strlen($normalizedName),
            0,
            0,
            0,
            0,
            0,
            $localHeaderOffset
        ).$normalizedName;
    }

    private function writeRaw(string $bytes): void
    {
        $total = strlen($bytes);
        $written = 0;

        while ($written < $total) {
            $chunk = @fwrite($this->handle, $written === 0 ? $bytes : substr($bytes, $written));
            if ($chunk === false || $chunk === 0) {
                throw new RuntimeException("Error escribiendo datos en el archivo ZIP {$this->fullPath}.");
            }
            $written += $chunk;
        }
    }

    private function normalizeEntryName(string $entryName): string
    {
        return ltrim(str_replace('\\', '/', $entryName), '/');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function dosDateTime(int $timestamp): array
    {
        $year = max(1980, (int) date('Y', $timestamp));
        $month = (int) date('n', $timestamp);
        $day = (int) date('j', $timestamp);
        $hour = (int) date('G', $timestamp);
        $minute = (int) date('i', $timestamp);
        $second = (int) date('s', $timestamp);

        $dosTime = ($hour << 11) | ($minute << 5) | ($second >> 1);
        $dosDate = (($year - 1980) << 9) | ($month << 5) | $day;

        return [$dosTime, $dosDate];
    }

    private function assertOpen(): void
    {
        if ($this->closed || ! is_resource($this->handle)) {
            throw new RuntimeException('El archivo ZIP ya fue cerrado.');
        }
    }
}
