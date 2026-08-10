@extends('layouts.legal')

@section('title', 'Política de privacidad')
@section('description', 'Política de privacidad y tratamiento de datos personales de GLP Control.')
@section('heading', 'Política de Privacidad y Tratamiento de Datos')
@section('lead', 'Explica qué información trata GLP Control, para qué se utiliza, con quién puede compartirse y cómo ejercer los derechos relacionados con los datos personales.')

@section('content')
    <section>
        <h2 class="text-xl font-black text-slate-950">1. Responsable y ámbito</h2>
        <p class="mt-2">El servicio es operado por <b>{{ config('legal.operator_name') }}</b>@if(config('legal.tax_id')), identificación/RNC {{ config('legal.tax_id') }}@endif, en {{ config('legal.country') }}. Para consultas de privacidad escriba a <a class="font-bold text-blue-700 underline" href="mailto:{{ config('legal.contact_email') }}">{{ config('legal.contact_email') }}</a>@if(config('legal.address')) o diríjase a {{ config('legal.address') }}@endif.</p>
        <p class="mt-2">Cuando una empresa cliente carga datos de sus empleados, clientes o proveedores, dicha empresa determina las finalidades operativas y debe contar con autoridad para tratarlos. GLP Control los procesa para prestar y proteger el servicio según las instrucciones y configuración del cliente.</p>
        <p class="mt-2">Este tratamiento se orienta por la Ley 172-13 sobre Protección Integral de los Datos Personales y demás normas aplicables de la República Dominicana.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">2. Datos tratados</h2>
        <ul class="mt-2 list-disc space-y-2 pl-5">
            <li>Identificación y contacto: nombre, correo, teléfono, empresa, RNC o identificación fiscal.</li>
            <li>Cuenta y seguridad: usuario, roles, permisos, segundo factor, sesiones, dirección IP transformada o registrada cuando sea necesario, dispositivo, eventos y registros de auditoría.</li>
            <li>Operación: ventas, facturas, turnos, caja, inventario, lecturas, tanques, dispensadores, precios, compras, proveedores y mantenimiento.</li>
            <li>Contratación y pagos: plan, importe, estado, referencia y comprobantes de transferencia. GLP Control no solicita ni almacena números completos de tarjeta cuando el pago es procesado por una pasarela certificada.</li>
            <li>Comunicaciones y soporte: mensajes, solicitudes, incidencias y archivos suministrados voluntariamente.</li>
        </ul>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">3. Finalidades y fundamento</h2>
        <p class="mt-2">Los datos se utilizan para crear y administrar cuentas y licencias; ejecutar ventas, inventario y controles empresariales; procesar y revisar pagos; emitir comunicaciones transaccionales; prevenir fraude y accesos indebidos; conservar auditoría; atender soporte; cumplir obligaciones contractuales, fiscales y legales; y mejorar estabilidad y seguridad. El tratamiento se apoya, según corresponda, en la ejecución del servicio solicitado, obligaciones legales, intereses legítimos de seguridad y consentimiento cuando este sea exigible.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">4. Destinatarios y proveedores</h2>
        <p class="mt-2">No vendemos datos personales. Solo se comparten cuando es necesario con proveedores de alojamiento, correo, respaldo, soporte o pago; con personal autorizado del cliente; por instrucción válida del titular o cliente; o por obligación legal. Los análisis operativos se ejecutan localmente en la plataforma por defecto y no se envían datos de ventas, empleados o activos a servicios externos de inteligencia artificial sin una instrucción expresa y una evaluación previa.</p>
        <p class="mt-2">Algunos proveedores pueden procesar información fuera de la República Dominicana. En tal caso se aplicarán medidas contractuales y técnicas razonables, limitación de acceso y selección diligente del proveedor.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">5. Conservación</h2>
        <p class="mt-2">Los datos operativos y contractuales se conservan mientras la cuenta esté activa y durante los plazos necesarios para atender obligaciones legales, fiscales, reclamaciones y auditorías. Los registros de seguridad se conservan por el período configurado para investigación —normalmente al menos 90 días— y los respaldos siguen su ciclo de rotación. Al vencer el plazo aplicable se eliminan, anonimizan o bloquean de forma segura, salvo preservación legal.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">6. Derechos y solicitudes</h2>
        <p class="mt-2">El titular puede solicitar acceso, rectificación, actualización, oposición o supresión/cancelación cuando corresponda, así como retirar un consentimiento sin afectar tratamientos previos lícitos. La solicitud debe identificar al titular, describir el dato o acción solicitada y aportar un medio seguro de respuesta. Podremos verificar la identidad y rechazar o limitar solicitudes incompatibles con obligaciones legales, derechos de terceros o registros de seguridad necesarios.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">7. Cookies, menores y seguridad</h2>
        <p class="mt-2">La plataforma utiliza cookies esenciales de sesión y protección contra falsificación de solicitudes. No usa cookies publicitarias por defecto. El servicio está dirigido a empresas y personas adultas autorizadas, no a menores. Aplicamos controles técnicos y organizativos razonables; ningún sistema conectado puede garantizar riesgo cero, por lo que cliente y operador comparten las responsabilidades descritas en la Política de Seguridad.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">8. Cambios y contacto</h2>
        <p class="mt-2">Los cambios sustanciales se comunicarán mediante la plataforma, correo u otro medio apropiado antes de su vigencia cuando sea posible. Las solicitudes pueden enviarse a <a class="font-bold text-blue-700 underline" href="mailto:{{ config('legal.contact_email') }}">{{ config('legal.contact_email') }}</a>.</p>
    </section>
@endsection
