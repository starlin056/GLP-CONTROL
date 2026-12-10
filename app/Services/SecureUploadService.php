<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SecureUploadService
{
    public function pdfUploadsAllowed(): bool
    {
        return ! config('security.uploads.pdf_requires_scanner', true)
            || filled(config('security.uploads.clamav_host'));
    }

    /** @return array{path:string,sha256:string,size:int,mime:string,scan_status:string} */
    public function store(UploadedFile $file, string $directory, bool $allowPdf = true): array
    {
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages(['document' => 'El archivo está vacío o no se pudo leer.']);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            [$bytes, $mime] = $this->sanitizeImage($bytes, $mime);
        } elseif ($mime === 'application/pdf' && $allowPdf && $this->pdfUploadsAllowed()) {
            $this->validatePdf($bytes);
        } else {
            throw ValidationException::withMessages([
                'document' => 'Solo se aceptan imágenes JPG/PNG/WEBP'.($allowPdf ? ' o PDF' : '').' válidos.',
            ]);
        }

        $scanStatus = $this->scan($bytes);
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => throw new RuntimeException('Tipo de archivo inesperado.'),
        };
        $path = trim($directory, '/').'/'.Str::uuid().'.'.$extension;
        Storage::disk('local')->put($path, $bytes);

        return [
            'path' => $path,
            'sha256' => hash('sha256', $bytes),
            'size' => strlen($bytes),
            'mime' => $mime,
            'scan_status' => $scanStatus,
        ];
    }

    /** @return array{0:string,1:string} */
    private function sanitizeImage(string $bytes, string $mime): array
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ($info[0] * $info[1]) > config('security.uploads.max_image_pixels', 20000000)) {
            throw ValidationException::withMessages(['document' => 'La imagen no es válida o supera el límite de resolución.']);
        }

        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            throw ValidationException::withMessages(['document' => 'La imagen no se pudo decodificar de forma segura.']);
        }

        ob_start();
        $written = match ($mime) {
            'image/png' => imagepng($image, null, 8),
            'image/webp' => function_exists('imagewebp') ? imagewebp($image, null, 85) : imagejpeg($image, null, 90),
            default => imagejpeg($image, null, 90),
        };
        $sanitized = ob_get_clean();
        imagedestroy($image);

        if (! $written || ! is_string($sanitized) || $sanitized === '') {
            throw ValidationException::withMessages(['document' => 'La imagen no se pudo normalizar de forma segura.']);
        }

        return [$sanitized, $mime];
    }

    private function validatePdf(string $bytes): void
    {
        if (! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -2048), '%%EOF')) {
            throw ValidationException::withMessages(['document' => 'El PDF está incompleto o no es válido.']);
        }

        if (preg_match('~/(?:JavaScript|JS|Launch|EmbeddedFile|OpenAction|RichMedia|XFA|AcroForm)\b~i', $bytes) === 1) {
            throw ValidationException::withMessages(['document' => 'El PDF contiene contenido activo no permitido.']);
        }
    }

    private function scan(string $bytes): string
    {
        $host = config('security.uploads.clamav_host');
        if (! $host) {
            if (config('security.uploads.scan_required')) {
                throw ValidationException::withMessages(['document' => 'El análisis antivirus no está disponible. Intente más tarde.']);
            }

            return 'sanitized_local';
        }

        $timeout = max(2, (int) config('security.uploads.scanner_timeout_seconds', 10));
        $socket = @fsockopen((string) $host, (int) config('security.uploads.clamav_port', 3310), $errorCode, $error, $timeout);
        if (! is_resource($socket)) {
            throw ValidationException::withMessages(['document' => 'El análisis antivirus no está disponible. Intente más tarde.']);
        }

        stream_set_timeout($socket, $timeout);
        fwrite($socket, "zINSTREAM\0");
        foreach (str_split($bytes, 8192) as $chunk) {
            fwrite($socket, pack('N', strlen($chunk)).$chunk);
        }
        fwrite($socket, pack('N', 0));
        $response = stream_get_contents($socket);
        fclose($socket);

        if (! is_string($response) || ! str_contains($response, 'OK')) {
            if (is_string($response) && str_contains($response, 'FOUND')) {
                throw ValidationException::withMessages(['document' => 'El archivo fue rechazado por el análisis antivirus.']);
            }
            throw ValidationException::withMessages(['document' => 'No se pudo completar el análisis antivirus.']);
        }

        return 'clean';
    }
}
