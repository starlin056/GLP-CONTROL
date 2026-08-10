@extends('layouts.legal')

@section('title', 'Términos y condiciones')
@section('description', 'Términos, condiciones de uso y descargos de responsabilidad de GLP Control.')
@section('heading', 'Términos, Condiciones y Descargos de Responsabilidad')
@section('lead', 'Regulan la contratación y el uso empresarial de GLP Control. La persona que acepta declara tener capacidad para representar a la empresa cliente.')

@section('content')
    <section>
        <h2 class="text-xl font-black text-slate-950">1. Proveedor, aceptación y servicio</h2>
        <p class="mt-2">
            El servicio GLP Control es provisto por <b>{{ config('legal.operator_name') }}</b>
            @if(config('legal.tax_id'))
                , identificación/RNC {{ config('legal.tax_id') }}
            @endif
            @if(config('legal.address'))
                , con domicilio en {{ config('legal.address') }}
            @endif
            . Al crear una orden, activar una cuenta o utilizar la plataforma, el cliente acepta estos términos y declara que los datos suministrados son verdaderos y que posee autoridad suficiente para obligar a la empresa indicada.
        </p>
        <p class="mt-2">La plataforma ofrece herramientas de administración para estaciones de GLP, sujetas al plan contratado, configuración habilitada, pago confirmado y vigencia de la licencia.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">2. Cuenta, pagos y activación</h2>
        <p class="mt-2">El precio y período visibles al confirmar la orden son validados en el servidor. Las transferencias bancarias requieren revisión; subir un comprobante no equivale a pago aprobado. Los pagos con tarjeta solo estarán disponibles después de la afiliación y certificación de la pasarela correspondiente. El cliente debe proteger credenciales, usar cuentas individuales y avisar inmediatamente sobre accesos sospechosos.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">3. Uso permitido</h2>
        <p class="mt-2">El cliente puede usar el servicio para sus operaciones autorizadas y dentro de los límites del plan. No puede intentar acceder a otras empresas, vulnerar o sobrecargar el servicio, introducir malware, alterar auditorías, compartir licencias fuera de la organización autorizada, revender sin acuerdo, infringir derechos de terceros ni utilizar la plataforma para ocultar fraude o incumplir la ley.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">4. Datos y exactitud operativa</h2>
        <p class="mt-2">El cliente conserva sus derechos sobre los datos cargados y autoriza su tratamiento para prestar, respaldar y proteger el servicio. Es responsable de la exactitud de lecturas, totalizadores, precios, ventas, inventario, compras, proveedores, documentos fiscales, datos bancarios y configuraciones. Debe revisar resultados antes de tomar decisiones y conservar las evidencias exigidas por su operación o por la ley.</p>
    </section>

    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
        <h2 class="text-xl font-black text-amber-950">5. Descargos operativos, técnicos y fiscales</h2>
        <ul class="mt-2 list-disc space-y-2 pl-5 text-amber-950">
            <li>GLP Control es una herramienta de apoyo administrativo; no sustituye inspecciones físicas, calibración metrológica, mantenimiento certificado, protocolos contra incendios, requisitos ambientales ni normas de seguridad para manejo de GLP.</li>
            <li>Las alertas de diferencia, pérdida o posible fuga son señales de conciliación que requieren verificación humana y evidencia adicional; no prueban por sí mismas robo, culpa, fraude ni fuga física.</li>
            <li>Los reportes no constituyen asesoría contable, tributaria, laboral, jurídica, financiera o de ingeniería.</li>
            <li>Una factura, QR o representación impresa generada por el sistema no adquiere automáticamente autorización fiscal ni condición de comprobante electrónico válido. El emisor debe estar autorizado, configurar sus secuencias y cumplir los requisitos vigentes de la DGII.</li>
            <li>El cliente no debe depender del sistema como único mecanismo de emergencia, parada física, detección de gas o protección de personas e instalaciones.</li>
        </ul>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">6. Disponibilidad, mantenimiento y terceros</h2>
        <p class="mt-2">Se aplican medidas razonables para mantener el servicio disponible y recuperar información, pero pueden producirse mantenimientos, fallas de internet, alojamiento, correo, energía o proveedores externos. Las fechas de restauración o disponibilidad comunicadas son estimaciones salvo acuerdo escrito distinto. El cliente debe mantener procedimientos manuales de continuidad y exportaciones o copias que resulten necesarias para su negocio.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">7. Suspensión y terminación</h2>
        <p class="mt-2">Podrá suspenderse el acceso por falta de pago, riesgo de seguridad, uso ilícito, ataque, incumplimiento material o requerimiento de autoridad. Cuando sea razonable se notificará y dará oportunidad de corregir. Al terminar el servicio, la exportación y eliminación de datos se sujetan al contrato, a la Política de Privacidad y a las obligaciones legales de conservación.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">8. Responsabilidad</h2>
        <p class="mt-2">Cada parte responde por sus actos, configuraciones y obligaciones. En la medida permitida por la ley, no se responderá por daños indirectos o decisiones basadas en datos incorrectos introducidos por el cliente, fallas de terceros fuera del control razonable o usos contrarios a estos términos. Nada de este documento excluye responsabilidad que legalmente no pueda limitarse, ni derechos irrenunciables de consumidores o usuarios.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">9. Ley aplicable, cambios y contacto</h2>
        <p class="mt-2">Estos términos se rigen por las leyes de la República Dominicana, incluidas, según corresponda, la Ley 126-02 sobre Comercio Electrónico, Documentos y Firmas Digitales, la Ley 358-05 de Protección de los Derechos del Consumidor o Usuario, la Ley 172-13 sobre datos personales y la Ley 53-07 sobre Crímenes y Delitos de Alta Tecnología. Las partes procurarán resolver de buena fe cualquier controversia, sin impedir el acceso a autoridades o tribunales competentes ni limitar derechos obligatorios. Los cambios sustanciales se comunicarán por medios razonables y regirán desde la fecha informada. Contacto: <a class="font-bold text-blue-700 underline" href="mailto:{{ config('legal.contact_email') }}">{{ config('legal.contact_email') }}</a>.</p>
    </section>
@endsection
