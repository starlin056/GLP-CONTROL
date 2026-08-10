<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class SystemUpdatesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'version' => config('app.version'),
            'title' => 'Novedades de GLP Control',
            'items' => [
                ['title' => 'Sitio restaurado y vendor completo', 'message' => 'Esta actualización restablece las dependencias PHP completas y corrige el error general del sitio producido por un vendor incompleto.'],
                ['title' => 'PDF del cierre estabilizado', 'message' => 'La descarga del cierre usa Dompdf directo, logo embebido y formato A4, Carta o 80 mm según la plantilla activa.'],
                ['title' => 'Tarjeta y BONOGAS separados', 'message' => 'El cuadre muestra por separado los montos de tarjeta y BONOGAS, con textos uniformes respecto a los demás métodos.'],
                ['title' => 'Impresión y verificación MFA', 'message' => 'Se mantienen la vista de impresión del cierre y la experiencia renovada de verificación en dos pasos.'],
            ],
            'notice' => 'Estamos trabajando para incorporar la facturación electrónica autorizada por la DGII. Esta actualización prepara el sistema para ese proceso, que será habilitado después de completar las validaciones y certificaciones correspondientes.',
        ], 200, [
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
