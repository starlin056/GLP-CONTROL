<?php

namespace App\Http\Controllers;

use App\Models\Dispenser;
use App\Models\MaintenanceTask;
use App\Models\Station;
use App\Models\Tank;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SecureUploadService;
use App\Services\MaintenanceReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MaintenanceController extends Controller
{
    public function index(Request $request, MaintenanceReminderService $reminders)
    {
        abort_unless($request->user()->can('maintenance.view'), 403);
        $station = $request->user()->station;
        abort_unless($station, 404);

        // Idempotente: sirve como respaldo si XAMPP aún no ejecuta el scheduler.
        $reminders->sendForStation($station->id);

        $status = $request->string('status')->toString();
        $priority = $request->string('priority')->toString();
        $tasksQuery = MaintenanceTask::with(['maintainable', 'assignee', 'creator'])
            ->where('station_id', $station->id)
            ->when($status === 'overdue', fn ($query) => $query->whereIn('status', ['scheduled', 'in_progress'])->whereDate('due_date', '<', today()))
            ->when($status && $status !== 'overdue', fn ($query) => $query->where('status', $status))
            ->when($priority, fn ($query) => $query->where('priority', $priority));

        $tasks = $tasksQuery->orderByRaw("CASE WHEN status IN ('completed','cancelled') THEN 1 ELSE 0 END")
            ->orderBy('due_date')->paginate(15)->withQueryString();

        $base = MaintenanceTask::where('station_id', $station->id);
        $stats = [
            'overdue' => (clone $base)->whereIn('status', ['scheduled', 'in_progress'])->whereDate('due_date', '<', today())->count(),
            'today' => (clone $base)->whereIn('status', ['scheduled', 'in_progress'])->whereDate('due_date', today())->count(),
            'next7' => (clone $base)->whereIn('status', ['scheduled', 'in_progress'])->whereBetween('due_date', [today()->addDay(), today()->addDays(7)])->count(),
            'completed' => (clone $base)->where('status', 'completed')->whereMonth('completed_at', now()->month)->whereYear('completed_at', now()->year)->count(),
        ];

        $assets = [
            'tanks' => Tank::where('station_id', $station->id)->orderBy('name')->get(),
            'dispensers' => Dispenser::where('station_id', $station->id)->orderBy('code')->get(),
        ];
        $assignees = User::where('company_id', $request->user()->company_id)->where('station_id', $station->id)->where('active', true)->orderBy('name')->get();

        return view('maintenance.index', compact('station', 'tasks', 'stats', 'assets', 'assignees', 'status', 'priority'));
    }

    public function store(Request $request, AuditService $audit, SecureUploadService $uploads)
    {
        abort_unless($request->user()->can('maintenance.manage'), 403);
        $data = $this->validated($request);
        $this->authorizeAssignee($request, $data['assigned_to'] ?? null);
        $asset = $this->asset($request, $data['asset_type'], $data['asset_id']);

        $task = MaintenanceTask::create($this->taskData($request, $data, $asset));
        if ($request->hasFile('attachment')) {
            $stored = $uploads->store($request->file('attachment'), 'maintenance');
            $task->update(['attachment_path' => $stored['path']]);
        }
        $audit->record($request, 'created', 'maintenance_tasks', $task, ['title' => $task->title, 'due_date' => $task->due_date->toDateString()]);

        return back()->with('status', 'Mantenimiento agendado correctamente.');
    }

    public function update(Request $request, MaintenanceTask $task, AuditService $audit, SecureUploadService $uploads)
    {
        abort_unless($request->user()->can('maintenance.manage'), 403);
        $this->authorizeTask($request, $task);
        abort_if($task->status === 'completed', 422, 'Un mantenimiento completado debe conservar su historial.');
        $data = $this->validated($request);
        $this->authorizeAssignee($request, $data['assigned_to'] ?? null);
        $asset = $this->asset($request, $data['asset_type'], $data['asset_id']);
        $before = $task->only(['title', 'due_date', 'status', 'priority', 'assigned_to']);
        $task->update($this->taskData($request, $data, $asset, false) + ['status' => $task->status]);
        if ($request->hasFile('attachment')) {
            $stored = $uploads->store($request->file('attachment'), 'maintenance');
            $oldPath = $task->attachment_path;
            $task->update(['attachment_path' => $stored['path']]);
            if ($oldPath) Storage::disk('local')->delete($oldPath);
        }
        $audit->record($request, 'updated', 'maintenance_tasks', $task, ['before' => $before, 'after' => $task->only(array_keys($before))]);

        return back()->with('status', 'Mantenimiento actualizado correctamente.');
    }

    public function complete(Request $request, MaintenanceTask $task, AuditService $audit)
    {
        abort_unless($request->user()->can('maintenance.complete'), 403);
        $this->authorizeTask($request, $task);
        abort_if(in_array($task->status, ['completed', 'cancelled'], true), 422, 'Este mantenimiento ya no está abierto.');
        $data = $request->validate(['actual_cost' => ['nullable', 'numeric', 'min:0'], 'completion_notes' => ['required', 'string', 'max:2000']]);

        DB::transaction(function () use ($request, $task, $data, $audit) {
            $task->update(['status' => 'completed', 'actual_cost' => $data['actual_cost'] ?? null, 'completion_notes' => $data['completion_notes'], 'completed_at' => now(), 'completed_by' => $request->user()->id]);
            if ($task->repeat_interval_days) {
                $nextDue = $task->due_date->copy()->addDays($task->repeat_interval_days);
                $task->update(['next_due_date' => $nextDue]);
                MaintenanceTask::create($task->only(['company_id', 'station_id', 'maintainable_type', 'maintainable_id', 'assigned_to', 'title', 'description', 'maintenance_type', 'priority', 'vendor', 'estimated_cost', 'repeat_interval_days']) + ['created_by' => $request->user()->id, 'status' => 'scheduled', 'due_date' => $nextDue, 'scheduled_for' => $nextDue->startOfDay()]);
            }
            $audit->record($request, 'completed', 'maintenance_tasks', $task, ['actual_cost' => $data['actual_cost'] ?? null]);
        });

        return back()->with('status', 'Mantenimiento marcado como completado y conservado en el historial.');
    }

    public function cancel(Request $request, MaintenanceTask $task, AuditService $audit)
    {
        abort_unless($request->user()->can('maintenance.cancel'), 403);
        $this->authorizeTask($request, $task);
        $data = $request->validate(['cancellation_reason' => ['required', 'string', 'max:1000']]);
        abort_if($task->status === 'completed', 422, 'Un mantenimiento completado no puede cancelarse.');
        $task->update(['status' => 'cancelled', 'completion_notes' => 'Cancelado: '.$data['cancellation_reason']]);
        $audit->record($request, 'cancelled', 'maintenance_tasks', $task, ['reason' => $data['cancellation_reason']]);

        return back()->with('status', 'Mantenimiento cancelado; el registro histórico permanece guardado.');
    }

    public function attachment(Request $request, MaintenanceTask $task)
    {
        abort_unless($request->user()->can('maintenance.view'), 403);
        $this->authorizeTask($request, $task);
        abort_unless($task->attachment_path, 404);

        return response()->download(Storage::disk('local')->path($task->attachment_path), 'mantenimiento-'.$task->id, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'asset_type' => ['required', Rule::in(['tank', 'dispenser', 'station'])],
            'asset_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:3000'],
            'maintenance_type' => ['required', Rule::in(['preventive', 'corrective', 'inspection', 'calibration', 'certification'])],
            'priority' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
            'scheduled_for' => ['nullable', 'date'],
            'due_date' => ['required', 'date'],
            'repeat_interval_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'vendor' => ['nullable', 'string', 'max:180'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], ['due_date.required' => 'Indique la fecha límite del mantenimiento.']);
    }

    private function taskData(Request $request, array $data, object $asset, bool $includeCreator = true): array
    {
        $payload = [
            'company_id' => $request->user()->company_id,
            'station_id' => $request->user()->station_id,
            'maintainable_type' => get_class($asset),
            'maintainable_id' => $asset->id,
            'assigned_to' => $data['assigned_to'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'maintenance_type' => $data['maintenance_type'],
            'priority' => $data['priority'],
            'status' => 'scheduled',
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'due_date' => $data['due_date'],
            'repeat_interval_days' => $data['repeat_interval_days'] ?? null,
            'vendor' => $data['vendor'] ?? null,
            'estimated_cost' => $data['estimated_cost'] ?? null,
        ];

        if ($includeCreator) {
            $payload['created_by'] = $request->user()->id;
        }

        return $payload;
    }

    private function asset(Request $request, string $type, int $id): object
    {
        return match ($type) {
            'tank' => Tank::where('station_id', $request->user()->station_id)->findOrFail($id),
            'dispenser' => Dispenser::where('station_id', $request->user()->station_id)->findOrFail($id),
            'station' => Station::whereKey($request->user()->station_id)->firstOrFail(),
        };
    }

    private function authorizeTask(Request $request, MaintenanceTask $task): void
    {
        abort_unless($task->company_id === $request->user()->company_id && $task->station_id === $request->user()->station_id, 404);
    }

    private function authorizeAssignee(Request $request, ?int $userId): void
    {
        if (! $userId) {
            return;
        }

        abort_unless(User::whereKey($userId)
            ->where('company_id', $request->user()->company_id)
            ->where('station_id', $request->user()->station_id)
            ->where('active', true)
            ->exists(), 422, 'El responsable debe pertenecer a la estación y estar activo.');
    }

}
