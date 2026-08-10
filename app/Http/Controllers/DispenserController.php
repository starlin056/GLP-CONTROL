<?php

namespace App\Http\Controllers;

use App\Models\Dispenser;
use App\Models\Tank;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DispenserController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('dispensers.view'), 403);
        $station = $request->user()->station;
        $dispensers = Dispenser::with(['tank', 'shiftReadings' => fn ($query) => $query->latest('id')->limit(1)])
            ->where('station_id', $station->id)->orderBy('code')->get();
        $tanks = Tank::where('station_id', $station->id)->where('status', 'active')->orderBy('code')->get();

        return view('dispensers.index', compact('station', 'dispensers', 'tanks'));
    }

    public function store(Request $request, AuditService $audit)
    {
        $station = $request->user()->station;
        abort_unless($station && $station->active, 403);
        $data = $request->validate([
            'tank_id' => ['required', Rule::exists('tanks', 'id')->where(fn ($query) => $query->where('station_id', $station->id)->where('status', 'active'))],
            'code' => ['required', 'string', 'max:30', Rule::unique('dispensers', 'code')->where(fn ($query) => $query->where('station_id', $station->id))],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'current_totalizer_gallons' => ['required', 'numeric', 'min:0', 'max:999999999999.9999'],
            'last_calibrated_at' => ['nullable', 'date'],
            'calibration_due_at' => ['nullable', 'date', 'after_or_equal:last_calibrated_at'],
            'status' => ['required', Rule::in(['available', 'maintenance', 'out_of_service'])],
        ]);

        $dispenser = Dispenser::create($data + [
            'station_id' => $station->id,
            'hose_count' => 1,
            'unit' => 'gallon',
            'mode' => 'manual',
        ]);
        $audit->record($request, 'created', 'dispensers', $dispenser, [
            'code' => $dispenser->code,
            'tank_id' => $dispenser->tank_id,
            'initial_totalizer_gallons' => (float) $dispenser->current_totalizer_gallons,
        ]);

        return redirect()->route('dispensers.index')->with('status', "Manguera {$dispenser->code} creada correctamente.");
    }

    public function update(Request $request, Dispenser $dispenser, AuditService $audit)
    {
        abort_unless($request->user()->can('dispensers.manage'), 403);
        abort_unless($dispenser->station_id === $request->user()->station_id, 404);
        $data = $request->validate([
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'current_totalizer_gallons' => ['required', 'numeric', 'min:0', 'max:999999999999.9999'],
            'last_calibrated_at' => ['nullable', 'date'],
            'calibration_due_at' => ['nullable', 'date', 'after_or_equal:last_calibrated_at'],
            'status' => ['required', Rule::in(['available', 'maintenance', 'out_of_service'])],
        ]);
        if ((float) $data['current_totalizer_gallons'] < (float) $dispenser->current_totalizer_gallons) {
            return back()->withErrors([
                'current_totalizer_gallons' => 'El totalizador no puede disminuir. Un reemplazo o reinicio requiere un flujo de mantenimiento documentado.',
            ])->withInput();
        }
        $before = $dispenser->only(array_keys($data));
        $dispenser->update($data);
        $audit->record($request, 'updated', 'dispensers', $dispenser, ['before' => $before, 'after' => $dispenser->only(array_keys($data))]);

        return back()->with('status', "Manguera {$dispenser->code} actualizada correctamente.");
    }

    public function updatePricing(Request $request, AuditService $audit)
    {
        abort_unless($request->user()->can('dispensers.pricing_update'), 403);
        $data = $request->validate([
            'sale_price_per_gallon' => ['required', 'numeric', 'gt:0', 'max:999999.9999'],
            'sale_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        $station = $request->user()->station;
        $before = $station->only(array_keys($data));
        $station->update($data);
        $audit->record($request, 'pricing_updated', 'dispensers', $station, ['before' => $before, 'after' => $station->only(array_keys($data))]);

        return back()->with('status', 'Precio de venta e impuesto actualizados para el punto de venta.');
    }

}
