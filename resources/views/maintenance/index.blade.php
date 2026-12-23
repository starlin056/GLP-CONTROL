@extends('layouts.app')

@section('title', 'Mantenimiento | GLP Control')
@section('heading', 'Mantenimiento')

@php
    $statusLabels = [
        'scheduled' => 'Programado',
        'in_progress' => 'En ejecución',
        'completed' => 'Completado',
        'cancelled' => 'Cancelado',
    ];
    $typeLabels = [
        'preventive' => 'Preventivo',
        'corrective' => 'Correctivo',
        'inspection' => 'Inspección',
        'calibration' => 'Calibración',
        'certification' => 'Certificación',
    ];
    $priorityLabels = [
        'low' => 'Baja',
        'medium' => 'Media',
        'high' => 'Alta',
        'critical' => 'Crítica',
    ];
    $assetOptions = [['type' => 'station', 'id' => $station->id, 'label' => 'Estación · '.$station->name]];
    foreach ($assets['tanks'] as $tank) {
        $assetOptions[] = ['type' => 'tank', 'id' => $tank->id, 'label' => 'Tanque · '.($tank->name ?: $tank->code)];
    }
    foreach ($assets['dispensers'] as $dispenser) {
        $assetOptions[] = ['type' => 'dispenser', 'id' => $dispenser->id, 'label' => 'Dispensador · '.$dispenser->code];
    }
@endphp

@section('content')
<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
        <div>
            <p class="text-sm font-semibold uppercase tracking-[0.18em] text-blue-600">Agenda operativa</p>
            <h1 class="mt-1 text-3xl font-black tracking-tight text-slate-900">Mantenimientos de {{ $station->name }}</h1>
            <p class="mt-2 max-w-2xl text-sm text-slate-500">Programa revisiones, calibraciones y reparaciones. Los responsables reciben avisos cuando una tarea se aproxima o vence.</p>
        </div>
        @can('maintenance.manage')
            <button type="button" data-maintenance-open="new" class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-blue-600/20 transition hover:bg-blue-700"><span class="text-xl leading-none">+</span> Agendar mantenimiento</button>
        @endif
    </div>

    @if(session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-bold">Revisa los datos del formulario:</p>
            <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            ['label' => 'Vencidos', 'value' => $stats['overdue'], 'hint' => 'Requieren atención inmediata', 'class' => 'red'],
            ['label' => 'Para hoy', 'value' => $stats['today'], 'hint' => 'Agenda del día actual', 'class' => 'amber'],
            ['label' => 'Próximos 7 días', 'value' => $stats['next7'], 'hint' => 'Planifica recursos y proveedores', 'class' => 'blue'],
            ['label' => 'Completados este mes', 'value' => $stats['completed'], 'hint' => 'Historial conservado', 'class' => 'emerald'],
        ] as $metric)
            <div class="rounded-2xl border border-{{ $metric['class'] }}-100 bg-gradient-to-br from-{{ $metric['class'] }}-50 to-white p-5 shadow-sm">
                <p class="text-sm font-semibold text-{{ $metric['class'] }}-700">{{ $metric['label'] }}</p>
                <p class="mt-3 text-3xl font-black text-{{ $metric['class'] }}-800">{{ $metric['value'] }}</p>
                <p class="mt-1 text-xs text-{{ $metric['class'] }}-600">{{ $metric['hint'] }}</p>
            </div>
        @endforeach
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <form method="get" class="grid gap-3 md:grid-cols-[1fr_1fr_auto_auto] md:items-end">
            <label class="block"><span class="field-label">Estado</span><select name="status" class="field-input"><option value="">Todos los estados</option><option value="overdue" @selected($status === 'overdue')>Vencidos</option>@foreach($statusLabels as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select></label>
            <label class="block"><span class="field-label">Prioridad</span><select name="priority" class="field-input"><option value="">Todas las prioridades</option>@foreach($priorityLabels as $key => $label)<option value="{{ $key }}" @selected($priority === $key)>{{ $label }}</option>@endforeach</select></label>
            <button class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white hover:bg-slate-700">Filtrar</button>
            <a href="{{ route('maintenance.index') }}" class="rounded-xl border border-slate-200 px-5 py-2.5 text-center text-sm font-bold text-slate-600 hover:bg-slate-50">Limpiar</a>
        </form>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div><h2 class="font-black text-slate-900">Agenda de mantenimiento</h2><p class="text-xs text-slate-500">Ordenada por urgencia y fecha límite. No se eliminan tareas para proteger la trazabilidad.</p></div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ $tasks->total() }} registros</span>
        </div>

        @if($tasks->isEmpty())
            <div class="px-6 py-16 text-center"><div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-blue-50 text-2xl text-blue-600">⚙</div><h3 class="mt-4 font-bold text-slate-900">No hay mantenimientos para mostrar</h3><p class="mt-1 text-sm text-slate-500">Agrega la primera tarea o cambia los filtros.</p></div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm" data-responsive-table>
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Mantenimiento</th><th class="px-5 py-3">Activo</th><th class="px-5 py-3">Fecha límite</th><th class="px-5 py-3">Responsable</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3 text-right">Acciones</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($tasks as $task)
                            @php
                                $assetType = $task->maintainable_type === App\Models\Tank::class ? 'tank' : ($task->maintainable_type === App\Models\Dispenser::class ? 'dispenser' : 'station');
                                $assetName = $task->maintainable?->name ?: ($task->maintainable?->code ?: 'Activo de estación');
                                $effectiveStatus = $task->is_overdue ? 'overdue' : $task->status;
                                $statusText = $task->is_overdue ? 'Vencido' : ($statusLabels[$task->status] ?? ucfirst($task->status));
                                $statusClass = ['overdue' => 'bg-red-100 text-red-700', 'scheduled' => 'bg-blue-100 text-blue-700', 'in_progress' => 'bg-amber-100 text-amber-700', 'completed' => 'bg-emerald-100 text-emerald-700', 'cancelled' => 'bg-slate-100 text-slate-600'][$effectiveStatus] ?? 'bg-slate-100 text-slate-600';
                                $priorityClass = ['low' => 'text-slate-500', 'medium' => 'text-blue-600', 'high' => 'text-orange-600', 'critical' => 'text-red-600'][$task->priority] ?? 'text-slate-500';
                            @endphp
                            <tr class="align-top hover:bg-slate-50/70">
                                <td class="px-5 py-4"><p class="font-bold text-slate-900">{{ $task->title }}</p><p class="mt-1 text-xs text-slate-500">{{ $typeLabels[$task->maintenance_type] ?? $task->maintenance_type }} · <span class="font-semibold {{ $priorityClass }}">{{ $priorityLabels[$task->priority] ?? $task->priority }}</span></p></td>
                                <td class="px-5 py-4"><p class="font-semibold text-slate-700">{{ $assetName }}</p><p class="text-xs capitalize text-slate-400">{{ $assetType === 'tank' ? 'Tanque' : ($assetType === 'dispenser' ? 'Dispensador' : 'Estación') }}</p></td>
                                <td class="whitespace-nowrap px-5 py-4"><p class="font-semibold {{ $task->is_overdue ? 'text-red-700' : 'text-slate-700' }}">{{ $task->due_date?->format('d/m/Y') }}</p><p class="text-xs text-slate-400">{{ $task->days_until_due < 0 ? abs($task->days_until_due).' días de atraso' : ($task->days_until_due === 0 ? 'Hoy' : 'En '.$task->days_until_due.' días') }}</p></td>
                                <td class="px-5 py-4 text-slate-600">{{ $task->assignee?->name ?? 'Sin asignar' }}@if($task->vendor)<p class="mt-1 text-xs text-slate-400">Proveedor: {{ $task->vendor }}</p>@endif</td>
                                <td class="px-5 py-4"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClass }}">{{ $statusText }}</span>@if($task->attachment_path)<a href="{{ route('maintenance.attachment', $task) }}" class="mt-2 block text-xs font-semibold text-blue-600 hover:underline">Ver adjunto</a>@endif</td>
                                <td class="px-5 py-4">
                                    <div class="flex justify-end gap-2">
                                        @if(auth()->user()->can('maintenance.manage') && !in_array($task->status, ['completed', 'cancelled'], true))
                                            <button type="button" data-maintenance-edit data-maintenance-id="{{ $task->id }}" data-maintenance-asset-type="{{ $assetType }}" data-maintenance-asset-id="{{ $task->maintainable_id }}" data-maintenance-title="{{ $task->title }}" data-maintenance-description="{{ $task->description }}" data-maintenance-type="{{ $task->maintenance_type }}" data-maintenance-priority="{{ $task->priority }}" data-maintenance-scheduled="{{ $task->scheduled_for?->format('Y-m-d\TH:i') }}" data-maintenance-due="{{ $task->due_date?->format('Y-m-d') }}" data-maintenance-repeat="{{ $task->repeat_interval_days }}" data-maintenance-assigned="{{ $task->assigned_to }}" data-maintenance-vendor="{{ $task->vendor }}" data-maintenance-estimated="{{ $task->estimated_cost }}" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600 hover:border-blue-300 hover:text-blue-700">Editar</button>
                                            <button type="button" data-maintenance-complete="{{ $task->id }}" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white hover:bg-emerald-700">Completar</button>
                                            @can('maintenance.cancel')<button type="button" data-maintenance-cancel="{{ $task->id }}" class="rounded-lg border border-red-200 px-3 py-2 text-xs font-bold text-red-600 hover:bg-red-50">Cancelar</button>@endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-5 py-4">{{ $tasks->links() }}</div>
        @endif
    </section>
</div>

<x-modal
    id="maintenance-modal"
    title-id="maintenance-modal-title"
    eyebrow="Agenda segura"
    title="Agendar mantenimiento"
    description="Los campos muestran ejemplos para evitar registros ambiguos."
    max-width="max-w-4xl"
    header-class="border-b border-slate-100 bg-slate-50/90 text-slate-900"
>
    <form id="maintenance-form" method="post" action="{{ route('maintenance.store') }}" enctype="multipart/form-data" class="p-5 sm:p-6">
        @csrf<input id="maintenance-method" type="hidden" name="_method" value="">
        <div class="grid gap-4 md:grid-cols-2">
            <label class="block">Activo relacionado<select id="maintenance-asset-type" name="asset_type"><option value="station">Estación</option><option value="tank">Tanque</option><option value="dispenser">Dispensador</option></select></label>
            <label class="block">Equipo o ubicación<select id="maintenance-asset-id" name="asset_id"></select></label>
            <label class="block md:col-span-2">Título del mantenimiento<input name="title" id="maintenance-title" placeholder="Ej. Inspección visual de válvula del tanque principal" required></label>
            <label class="block">Tipo<select name="maintenance_type" id="maintenance-type">@foreach($typeLabels as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
            <label class="block">Prioridad<select name="priority" id="maintenance-priority">@foreach($priorityLabels as $key => $label)<option value="{{ $key }}" @selected($key === 'medium')>{{ $label }}</option>@endforeach</select></label>
            <label class="block">Fecha y hora programada<input type="datetime-local" name="scheduled_for" id="maintenance-scheduled"><span class="mt-1 block text-xs font-normal text-slate-500">Momento previsto para iniciar.</span></label>
            <label class="block">Fecha límite<input type="date" name="due_date" id="maintenance-due" required><span class="mt-1 block text-xs font-normal text-slate-500">A partir de aquí se notifica como vencido.</span></label>
            <label class="block">Repetir cada (días)<input type="number" min="1" max="3650" name="repeat_interval_days" id="maintenance-repeat" placeholder="Ej. 180"><span class="mt-1 block text-xs font-normal text-slate-500">Opcional para inspecciones periódicas.</span></label>
            <label class="block">Responsable<select name="assigned_to" id="maintenance-assigned"><option value="">Sin asignar</option>@foreach($assignees as $assignee)<option value="{{ $assignee->id }}">{{ $assignee->name }} · {{ $assignee->role_label }}</option>@endforeach</select></label>
            <label class="block">Proveedor o técnico<input name="vendor" id="maintenance-vendor" placeholder="Ej. Taller certificado GLP del Caribe"></label>
            <label class="block">Costo estimado (RD$)<input type="number" min="0" step="0.01" name="estimated_cost" id="maintenance-estimated" placeholder="Ej. 12500.00"></label>
            <label class="block md:col-span-2">Descripción / alcance<textarea name="description" id="maintenance-description" rows="3" placeholder="Ej. Revisar conexiones, válvula de seguridad, corrosión y dejar evidencia fotográfica."></textarea></label>
            <label class="block md:col-span-2">Evidencia o cotización<input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp"><span class="mt-1 block text-xs font-normal text-slate-500">PDF, JPG, PNG o WEBP · máximo 10 MB.</span></label>
        </div>
        <div class="sticky bottom-0 -mx-5 mt-6 flex flex-wrap justify-end gap-3 border-t border-slate-100 bg-white/95 px-5 py-4 backdrop-blur-xs sm:-mx-6 sm:px-6">
            <button type="button" data-modal-close class="min-h-11 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Cancelar</button>
            <button type="submit" class="min-h-11 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-blue-700">Guardar mantenimiento</button>
        </div>
    </form>
</x-modal>

<x-modal
    id="complete-modal"
    title="Cerrar mantenimiento"
    description="Registra la evidencia final. El historial se conserva y, si aplica, se crea la próxima fecha."
    max-width="max-w-lg"
>
    <form id="complete-form" method="post" class="p-5 sm:p-6">
        @csrf<input type="hidden" name="_method" value="PATCH">
        <div class="space-y-4">
            <label class="block">Costo real (RD$)<input type="number" inputmode="decimal" min="0" step="0.01" name="actual_cost" placeholder="Ej. 11800.00"></label>
            <label class="block">Notas de finalización<textarea name="completion_notes" rows="4" required placeholder="Ej. Se cambió la válvula, se realizó prueba de hermeticidad y quedó operativa."></textarea></label>
        </div>
        <div class="sticky bottom-0 -mx-5 mt-6 flex flex-wrap justify-end gap-3 border-t border-slate-100 bg-white/95 px-5 py-4 sm:-mx-6 sm:px-6">
            <button type="button" data-modal-close class="min-h-11 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700">Cancelar</button>
            <button type="submit" class="min-h-11 rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Confirmar completado</button>
        </div>
    </form>
</x-modal>

<x-modal
    id="cancel-modal"
    title="Cancelar mantenimiento"
    description="La tarea no se elimina: se conserva con la razón de cancelación."
    max-width="max-w-lg"
>
    <form id="cancel-form" method="post" class="p-5 sm:p-6">
        @csrf<input type="hidden" name="_method" value="PATCH">
        <label class="block">Motivo de cancelación<textarea name="cancellation_reason" rows="4" required placeholder="Ej. El proveedor reprogramó la visita para el 20/08/2026."></textarea></label>
        <div class="sticky bottom-0 -mx-5 mt-6 flex flex-wrap justify-end gap-3 border-t border-slate-100 bg-white/95 px-5 py-4 sm:-mx-6 sm:px-6">
            <button type="button" data-modal-close class="min-h-11 rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700">Cancelar</button>
            <button type="submit" class="min-h-11 rounded-xl bg-red-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-red-700">Confirmar cancelación</button>
        </div>
    </form>
</x-modal>

<script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        const assetOptions = @json($assetOptions);
        const modal = document.querySelector('#maintenance-modal');
        const form = document.querySelector('#maintenance-form');
        const typeSelect = document.querySelector('#maintenance-asset-type');
        const assetSelect = document.querySelector('#maintenance-asset-id');
        const baseUrl = @json(url('/maintenance'));
        const storeUrl = @json(route('maintenance.store'));
        const openModal = (el, trigger) => window.GlpModal ? window.GlpModal.open(el, trigger) : el.classList.remove('hidden');
        const setAssets = (selected = '') => {
            assetSelect.innerHTML = '';
            assetOptions.filter((asset) => asset.type === typeSelect.value).forEach((asset) => {
                assetSelect.add(new Option(asset.label, asset.id, false, String(asset.id) === String(selected)));
            });
        };
        const resetForm = () => {
            form.reset();
            form.action = storeUrl;
            document.querySelector('#maintenance-method').value = '';
            document.querySelector('#maintenance-modal-title').textContent = 'Agendar mantenimiento';
            document.querySelector('#maintenance-priority').value = 'medium';
            typeSelect.value = 'station';
            setAssets();
        };

        document.querySelectorAll('[data-maintenance-open="new"]').forEach((button) => button.addEventListener('click', () => { resetForm(); openModal(modal, button); }));
        typeSelect?.addEventListener('change', () => setAssets());

        document.querySelectorAll('[data-maintenance-edit]').forEach((button) => button.addEventListener('click', () => {
            form.action = `${baseUrl}/${button.dataset.maintenanceId}`;
            document.querySelector('#maintenance-method').value = 'PUT';
            document.querySelector('#maintenance-modal-title').textContent = 'Editar mantenimiento';
            typeSelect.value = button.dataset.maintenanceAssetType;
            setAssets(button.dataset.maintenanceAssetId);
            document.querySelector('#maintenance-title').value = button.dataset.maintenanceTitle || '';
            document.querySelector('#maintenance-description').value = button.dataset.maintenanceDescription || '';
            document.querySelector('#maintenance-type').value = button.dataset.maintenanceType || 'preventive';
            document.querySelector('#maintenance-priority').value = button.dataset.maintenancePriority || 'medium';
            document.querySelector('#maintenance-scheduled').value = button.dataset.maintenanceScheduled || '';
            document.querySelector('#maintenance-due').value = button.dataset.maintenanceDue || '';
            document.querySelector('#maintenance-repeat').value = button.dataset.maintenanceRepeat || '';
            document.querySelector('#maintenance-assigned').value = button.dataset.maintenanceAssigned || '';
            document.querySelector('#maintenance-vendor').value = button.dataset.maintenanceVendor || '';
            document.querySelector('#maintenance-estimated').value = button.dataset.maintenanceEstimated || '';
            openModal(modal, button);
        }));

        const completeModal = document.querySelector('#complete-modal');
        const completeForm = document.querySelector('#complete-form');
        document.querySelectorAll('[data-maintenance-complete]').forEach((button) => button.addEventListener('click', () => {
            completeForm.action = `${baseUrl}/${button.dataset.maintenanceComplete}/complete`;
            openModal(completeModal, button);
        }));

        const cancelModal = document.querySelector('#cancel-modal');
        const cancelForm = document.querySelector('#cancel-form');
        document.querySelectorAll('[data-maintenance-cancel]').forEach((button) => button.addEventListener('click', () => {
            cancelForm.action = `${baseUrl}/${button.dataset.maintenanceCancel}/cancel`;
            openModal(cancelModal, button);
        }));
        setAssets();
    })();
</script>
@endsection
