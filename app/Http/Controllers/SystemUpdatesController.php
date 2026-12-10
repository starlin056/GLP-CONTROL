<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class SystemUpdatesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'version' => config('app.version'),
            'revision' => '2026.11.13-v1.0.0.3',
            'title' => 'Novedades y Actualizaciones del Sistema',
            'subtitle' => 'Emisión oficial en Producción DGII (e-CF), Representación Impresa DGII, diagnóstico de rechazos y sincronización Motor e-CF.',
            'items' => [
                [
                    'tag' => 'Producción e-CF',
                    'tag_color' => 'emerald',
                    'priority' => true,
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'document-check',
                    'title' => 'Puesta en Producción Oficial DGII, RI Normativa y Sincronización Motor e-CF (v1.0.0.3)',
                    'message' => 'Representación Impresa térmica 80mm y PDF A4 optimizada con QR oficial DGII, e-NCF y fecha de vencimiento obligatoria; diagnóstico completo de errores DGII y botón de sincronización directa en facturas; consumo de e-CF del plan por ciclo de licencia; edición de compras con adjuntos; y sincronización automática de entorno entre Master y el Motor e-CF.',
                ],
                [
                    'tag' => 'Facturación e-CF',
                    'tag_color' => 'emerald',
                    'priority' => true,
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'document-check',
                    'title' => 'Facturación Electrónica DGII Multi-Tenant (MSeller e-CF)',
                    'message' => 'Emisión oficial de los 10 tipos de Comprobantes Fiscales Electrónicos ante la DGII (E31, E32, E34 hasta E47): validación en línea de RNC oficial en DGII con razón social inmutable, carga segura de certificados .p12 con cifrado KMS de extremo a extremo, anulación de secuencias no emitidas ANECF, conciliación fiscal del turno de caja y doble capa comercial con cuota incluida y tope mayorista.',
                ],
                [
                    'tag' => 'Productividad',
                    'tag_color' => 'blue',
                    'priority' => true,
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'search',
                    'title' => 'Buscador Global Inteligente con Atajo Ctrl+K',
                    'message' => 'Localice al instante cualquier información en la estación presionando Ctrl+K (o Cmd+K en Mac): búsqueda en tiempo real de clientes (por nombre, RNC o cédula), comprobantes fiscales eNCF, ventas históricas, turnos de caja, dispensadores y mangueras con navegación rápida por teclado.',
                ],
                [
                    'tag' => 'Punto de venta',
                    'tag_color' => 'emerald',
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'document-check',
                    'title' => 'Cotizaciones de gas propano en el punto de venta',
                    'message' => 'La cotización toma el precio de venta configurado, el descuento en porcentaje y el ITBIS de la estación. Se imprime y se descarga con la plantilla de la factura. En ventas puede cargarla y convertirla en factura: inventario, caja y comprobante quedan en una sola operación. Si el comprobante lleva un RNC verificado, el cliente queda guardado.',
                ],
                [
                    'tag' => 'Optimización',
                    'tag_color' => 'teal',
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'device-phone-mobile',
                    'title' => 'Rendimiento Acelerado, Consultas Optimizadas y Diseño Responsivo Multiplataforma (PWA)',
                    'message' => 'Compilación de producción de alta velocidad con Tailwind v4 y Vite, consultas de base de datos indexadas y reducción en tiempos de respuesta de despachos, cierres de turno, inventario y calibración de tanques. Adaptado con fluidez a teléfonos móviles, tabletas, pantallas táctiles de POS y escritorios con soporte Progressive Web App instalable.',
                ],
                [
                    'tag' => 'Seguridad',
                    'tag_color' => 'emerald',
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'shield',
                    'title' => 'Autenticación 2FA: Recordar Dispositivo por 30 Días',
                    'message' => 'Para agilizar las operaciones diarias en la estación, ahora puede marcar "Recordar este dispositivo (30 días)" al introducir su código de verificación. Su acceso quedará validado en ese equipo sin pedir código diario, con revocación automática e instantánea si cambia de contraseña.',
                ],
                [
                    'tag' => 'Licencias',
                    'tag_color' => 'purple',
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'credit-card',
                    'title' => 'Renovación Bancaria con 10% de Descuento Anual',
                    'message' => 'Nuevo módulo para renovar licencias con opción anual con 10% de ahorro, datos de cuenta corriente del Banco Popular Dominicano con botón de copiado en 1 clic, carga instantánea de comprobante y alerta preventiva 3 días antes del corte.',
                ],
                [
                    'tag' => 'Clientes',
                    'tag_color' => 'blue',
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'document-check',
                    'title' => 'Consulta de RNC y cédula ante la DGII',
                    'message' => 'Al guardar un cliente, emitir un comprobante o registrar una empresa, el RNC o la cédula se consultan en la DGII. Solo se acepta un contribuyente activo y se usa la razón social oficial.',
                ],
                [
                    'tag' => 'Comercial',
                    'tag_color' => 'teal',
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'document-check',
                    'title' => 'Clientes, cotizaciones y cuentas por cobrar',
                    'message' => 'Fichas de cliente con estado fiscal, cotizaciones con seguimiento y cobranza con antigüedad, abonos y reversos. La emisión y el cobro conservan las mismas reglas de siempre.',
                ],
                [
                    'tag' => 'Licencias',
                    'tag_color' => 'purple',
                    'status' => 'completed',
                    'status_label' => 'Completada',
                    'icon' => 'credit-card',
                    'title' => 'Cobro mensual de 30 días y anual de 365',
                    'message' => 'El cobro mensual abre 30 días a partir de hoy y el anual abre 365. En Master, cambiar el ciclo recalcula esa vigencia: el círculo de la licencia se llena y cuenta solo esos días.',
                ],
                [
                    'tag' => 'Delivery',
                    'tag_color' => 'amber',
                    'status' => 'in_progress',
                    'status_label' => 'En Desarrollo',
                    'icon' => 'truck',
                    'title' => 'Módulo de Delivery y Pedidos de Gas a Domicilio',
                    'message' => 'Desarrollando herramientas especializadas para la recepción y despacho de pedidos de cilindros a domicilio, asignación de rutas a choferes, cobro contra entrega y control del estado del pedido en tiempo real.',
                ],
                [
                    'tag' => 'Ventas en Línea',
                    'tag_color' => 'indigo',
                    'status' => 'pending',
                    'status_label' => 'Próximamente',
                    'icon' => 'globe',
                    'title' => 'Ventas en Línea y Canal Web para Más Clientes',
                    'message' => 'Próximamente su estación dispondrá de un canal web y enlace a WhatsApp para recibir pedidos de gas residencial y comercial, expandiendo el alcance de su negocio y captando nuevos clientes 24/7.',
                ],
            ],
            'notice' => '💡 En GLP Control seguimos innovando sin descanso: fortalecemos la seguridad, aceleramos la velocidad del sistema y preparamos las funciones más solicitadas —Facturación Electrónica DGII, Delivery y Ventas en Línea— para impulsar su negocio hacia el futuro.',
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }
}
