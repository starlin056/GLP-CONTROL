@extends('layouts.legal')

@section('title', 'Política de seguridad')
@section('description', 'Política de seguridad de la información de GLP Control.')
@section('heading', 'Política de Seguridad de la Información')
@section('lead', 'Establece los compromisos, controles y responsabilidades para proteger la confidencialidad, integridad, disponibilidad y trazabilidad de la información tratada en GLP Control.')

@section('content')
    <section>
        <h2 class="text-xl font-black text-slate-950">1. Alcance y responsables</h2>
        <p class="mt-2">Esta política aplica a la plataforma GLP Control, sus portales, bases de datos, documentos, respaldos, integraciones y a toda persona con acceso autorizado. {{ config('legal.operator_name') }} administra la seguridad de la plataforma; cada empresa cliente administra correctamente sus usuarios, roles, estaciones, equipos y datos.</p>
        @if(config('legal.tax_id') || config('legal.address'))
            <p class="mt-2"><b>Operador:</b> {{ config('legal.operator_name') }}@if(config('legal.tax_id')), identificación/RNC {{ config('legal.tax_id') }}@endif @if(config('legal.address')), con domicilio en {{ config('legal.address') }}@endif.</p>
        @endif
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">2. Principios de protección</h2>
        <ul class="mt-2 list-disc space-y-2 pl-5">
            <li>Acceso bajo necesidad operativa, mínimo privilegio y separación de funciones sensibles.</li>
            <li>Protección de datos en tránsito mediante HTTPS y de secretos o campos sensibles mediante mecanismos criptográficos adecuados.</li>
            <li>Registro auditable de accesos y operaciones críticas, con controles para detectar alteraciones.</li>
            <li>Recopilación y conservación limitada a finalidades legítimas, contractuales, operativas, fiscales y de seguridad.</li>
            <li>Corrección prioritaria de vulnerabilidades según su impacto y probabilidad de explotación.</li>
        </ul>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">3. Controles aplicados</h2>
        <ul class="mt-2 list-disc space-y-2 pl-5">
            <li><b>Identidad y acceso:</b> contraseñas robustas, autenticación multifactor para funciones protegidas, sesiones seguras, permisos por módulo y revocación de cuentas inactivas.</li>
            <li><b>Operaciones críticas:</b> aprobación por un usuario autorizado distinto del originador cuando el flujo exige doble control, validación en servidor y protección contra solicitudes repetidas.</li>
            <li><b>Aplicación:</b> validación y codificación de entradas, protección CSRF, límites de tasa, cabeceras de seguridad, manejo genérico de errores y dependencias mantenidas.</li>
            <li><b>Archivos:</b> tipos y tamaños permitidos, almacenamiento privado, recodificación de imágenes y análisis antimalware cuando la infraestructura lo permite. Los formatos que no puedan inspeccionarse de forma segura pueden ser rechazados.</li>
            <li><b>Continuidad:</b> respaldos periódicos, restauraciones verificables, monitoreo de capacidad y procedimientos de recuperación.</li>
        </ul>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">4. Responsabilidades del cliente</h2>
        <p class="mt-2">La empresa cliente debe asignar cuentas individuales, revisar permisos, activar el segundo factor cuando corresponda, proteger sus dispositivos y correos, retirar accesos oportunamente, verificar sus respaldos y reportar cualquier actividad sospechosa. Está prohibido compartir contraseñas, eludir controles, cargar código malicioso, probar vulnerabilidades en producción sin autorización escrita o utilizar la plataforma para fines ilícitos.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">5. Gestión de incidentes</h2>
        <p class="mt-2">Los eventos se clasifican, contienen, investigan y documentan. Cuando un incidente confirmado pueda comprometer datos o servicios, se notificará a las partes afectadas y autoridades que correspondan conforme a la ley, con información útil sobre alcance, medidas tomadas y acciones recomendadas, sin divulgar detalles que faciliten nuevos ataques.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">6. Reporte responsable de vulnerabilidades</h2>
        <p class="mt-2">Envíe el hallazgo a <a class="font-bold text-blue-700 underline" href="mailto:{{ config('legal.security_email') }}">{{ config('legal.security_email') }}</a>, indicando URL o componente, pasos reproducibles, impacto observado y un medio de contacto. No acceda a datos ajenos, no interrumpa el servicio, no extorsione ni publique el hallazgo antes de recibir autorización. El reporte no concede permiso automático para realizar pruebas invasivas.</p>
    </section>

    <section>
        <h2 class="text-xl font-black text-slate-950">7. Revisión</h2>
        <p class="mt-2">Esta política se revisa ante cambios relevantes de tecnología, amenazas, proveedores o normativa. La versión y fecha vigentes se muestran en esta página.</p>
    </section>
@endsection
