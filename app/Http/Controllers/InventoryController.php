<?php

namespace App\Http\Controllers;

use App\Models\Tank;
use App\Models\Supplier;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\AuditService;
use App\Models\InventoryPurchase;
use App\Models\InventoryMovement;
use App\Models\PurchaseDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Services\InventoryAlertService;
use App\Services\SecureUploadService;
use Throwable;

class InventoryController extends Controller
{
    public function index(InventoryAlertService $alerts, InventoryService $inventory)
    {
        $tank = Tank::with('station')->where('station_id', auth()->user()->station_id)->first();
        if (! $tank) {
            return view('inventory.setup', [
                'station' => auth()->user()->station,
                'tankGauge' => $inventory->tankGaugeSnapshot(null),
            ]);
        }
        // Respaldo para instalaciones XAMPP donde el scheduler aún no está activo.
        $alerts->sendForStation($tank->station_id);
        $readings = $tank->readings()->with('user')->latest('measured_at')->limit(10)->get();
        $movements = $tank->movements()->latest()->limit(10)->get();
        $tankGauge = $inventory->tankGaugeSnapshot($tank, $readings->first());
        $theoretical = (string) $tankGauge['current_gallons'];
        $replenishment = $tankGauge;

        return view('inventory.index', compact('tank', 'readings', 'movements', 'theoretical', 'replenishment', 'tankGauge'));
    }

    public function storeInitialTank(Request $request, AuditService $audit)
    {
        $station = $request->user()->station;
        abort_unless($station && $station->active, 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('tanks', 'code')->where(fn ($query) => $query->where('station_id', $station->id))],
            'name' => ['required', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'nominal_capacity_gallons' => ['required', 'numeric', 'gt:0', 'max:999999999.9999'],
            'operational_capacity_gallons' => ['required', 'numeric', 'gt:0', 'max:999999999.9999'],
            'minimum_reserve_gallons' => ['required', 'numeric', 'min:0', 'max:999999999.9999'],
        ]);

        $nominal = (float) $data['nominal_capacity_gallons'];
        $operational = (float) $data['operational_capacity_gallons'];
        $reserve = (float) $data['minimum_reserve_gallons'];
        if ($operational > $nominal) {
            return back()->withErrors(['operational_capacity_gallons' => 'La capacidad operativa no puede superar la capacidad nominal del fabricante.'])->withInput();
        }
        if ($reserve >= $operational) {
            return back()->withErrors(['minimum_reserve_gallons' => 'La reserva debe ser menor que la capacidad operativa.'])->withInput();
        }

        $tank = DB::transaction(function () use ($station, $data): Tank {
            $lockedStation = \App\Models\Station::whereKey($station->id)->lockForUpdate()->firstOrFail();
            if ($lockedStation->tanks()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'tank' => 'La estación ya tiene un tanque configurado.',
                ]);
            }

            return $lockedStation->tanks()->create($data + [
                'average_cost_per_gallon' => 0,
                'meter_type' => 'manual',
                'status' => 'active',
            ]);
        }, 3);

        $audit->record($request, 'created', 'inventory', $tank, [
            'type' => 'initial_tank_setup',
            'nominal_capacity_gallons' => $nominal,
            'operational_capacity_gallons' => $operational,
            'minimum_reserve_gallons' => $reserve,
        ]);

        return redirect()->route('inventory.index')->with('status', 'Tanque inicial configurado. Registre ahora la lectura física observada.');
    }

    public function purchasesIndex(Request $request, SecureUploadService $uploads)
    {
        $tank = Tank::where('station_id', $request->user()->station_id)->first();
        if (! $tank) {
            return redirect()->route('inventory.index')->withErrors([
                'tank' => 'Configure el tanque de la estación antes de registrar compras.',
            ]);
        }

        return view('purchases.index', [
            'tank' => $tank,
            'suppliers' => Supplier::where('company_id', $request->user()->company_id)->where('active', true)->orderBy('legal_name')->get(),
            'purchases' => InventoryPurchase::with(['supplier', 'documents', 'creator', 'approver'])
                ->where('station_id', $request->user()->station_id)->latest('received_at')->paginate(15),
            'purchasePdfEnabled' => $uploads->pdfUploadsAllowed(),
            'canSelfApprove' => in_array($request->user()->roleSlug(), ['owner', 'admin'], true)
                && $request->user()->can('purchases.approve'),
        ]);
    }

    public function storeReading(Request $request, InventoryService $inventory, AuditService $audit)
    {
        $data = $request->validate([
            'tank_id' => ['required', 'exists:tanks,id'], 'measured_at' => ['required', 'date'],
            'volume_gallons' => ['required', 'numeric', 'min:0'],
            'temperature' => ['nullable', 'numeric'], 'observation' => ['required', 'string', 'max:1000'],
        ]);
        $tank = Tank::findOrFail($data['tank_id']);
        if ($tank->station_id !== $request->user()->station_id) abort(403);
        if ((float) $data['volume_gallons'] > (float) $tank->operational_capacity_gallons) return back()->withErrors(['volume_gallons' => 'La lectura física no puede superar la capacidad operativa del tanque.'])->withInput();
        $inventory->recordManualReading($tank, $request->user(), $data);
        $audit->record($request, 'created', 'inventory', $tank, ['type' => 'manual_reading', 'gallons' => $data['volume_gallons']]);
        return back()->with('status', 'Lectura manual registrada correctamente.');
    }

    public function updateReserve(Request $request, InventoryService $inventory, AuditService $audit)
    {
        abort_unless($request->user()->can('inventory.reserve_update'), 403);
        $data = $request->validate([
            'tank_id' => ['required', 'integer', 'exists:tanks,id'],
            'minimum_reserve_gallons' => ['required', 'numeric', 'min:0', 'max:999999999.9999'],
        ]);
        $tank = Tank::whereKey($data['tank_id'])->where('station_id', $request->user()->station_id)->firstOrFail();
        if ((float) $data['minimum_reserve_gallons'] >= (float) $tank->operational_capacity_gallons) {
            return back()->withErrors(['minimum_reserve_gallons' => 'La reserva debe ser menor que la capacidad operativa del tanque.'])->withInput();
        }
        $before = (float) $tank->minimum_reserve_gallons;
        $tank->update(['minimum_reserve_gallons' => $data['minimum_reserve_gallons']]);
        $current = (float) $inventory->theoreticalGallons($tank);
        $audit->record($request, 'reserve_updated', 'inventory', $tank, ['before_gallons' => $before, 'after_gallons' => (float) $tank->minimum_reserve_gallons, 'current_inventory_gallons' => $current]);

        $message = 'Reserva mínima actualizada a '.number_format((float) $tank->minimum_reserve_gallons, 4).' galones.';
        if ($current <= (float) $tank->minimum_reserve_gallons) $message .= ' El inventario actual ya está en nivel de compra.';
        return back()->with('status', $message);
    }

    public function updateTankSettings(Request $request, InventoryService $inventory, AuditService $audit)
    {
        abort_unless($request->user()->can('inventory.settings_update'), 403);
        $data = $request->validate([
            'tank_id' => ['required', 'integer', 'exists:tanks,id'],
            'nominal_capacity_gallons' => ['required', 'numeric', 'gt:0', 'max:999999999.9999'],
            'operational_capacity_gallons' => ['required', 'numeric', 'gt:0', 'max:999999999.9999'],
            'minimum_reserve_gallons' => ['required', 'numeric', 'min:0', 'max:999999999.9999'],
        ]);

        $result = DB::transaction(function () use ($request, $data, $inventory) {
            $tank = Tank::whereKey($data['tank_id'])->where('station_id', $request->user()->station_id)->lockForUpdate()->firstOrFail();
            $nominal = (float) $data['nominal_capacity_gallons'];
            $operational = (float) $data['operational_capacity_gallons'];
            $reserve = (float) $data['minimum_reserve_gallons'];
            $current = (float) $inventory->theoreticalGallons($tank);
            $latestPhysical = (float) ($tank->readings()->latest('measured_at')->value('volume_gallons') ?? 0);

            if ($operational > $nominal) {
                throw \Illuminate\Validation\ValidationException::withMessages(['operational_capacity_gallons' => 'La capacidad operativa no puede superar la capacidad nominal del fabricante.']);
            }
            if ($operational < $current) {
                throw \Illuminate\Validation\ValidationException::withMessages(['operational_capacity_gallons' => 'La capacidad operativa no puede ser menor que el inventario actual de '.number_format($current, 4).' galones.']);
            }
            if ($operational < $latestPhysical) {
                throw \Illuminate\Validation\ValidationException::withMessages(['operational_capacity_gallons' => 'La capacidad operativa no puede ser menor que la última lectura física de '.number_format($latestPhysical, 4).' galones.']);
            }
            if ($reserve >= $operational) {
                throw \Illuminate\Validation\ValidationException::withMessages(['minimum_reserve_gallons' => 'La reserva debe ser menor que la capacidad operativa.']);
            }

            $before = $tank->only(['nominal_capacity_gallons', 'operational_capacity_gallons', 'minimum_reserve_gallons']);
            $tank->update([
                'nominal_capacity_gallons' => $nominal,
                'operational_capacity_gallons' => $operational,
                'minimum_reserve_gallons' => $reserve,
            ]);

            return [$tank->fresh(), $before, $current];
        });

        [$tank, $before, $current] = $result;
        $audit->record($request, 'tank_settings_updated', 'inventory', $tank, [
            'before' => $before,
            'after' => $tank->only(['nominal_capacity_gallons', 'operational_capacity_gallons', 'minimum_reserve_gallons']),
            'current_inventory_gallons' => $current,
        ]);

        return back()->with('status', 'Capacidad del tanque y reserva mínima actualizadas correctamente.');
    }

    public function storePurchase(Request $request, InventoryService $inventory, AuditService $audit, SecureUploadService $uploads)
    {
        $allowedDocumentMimes = $uploads->pdfUploadsAllowed() ? 'pdf,jpg,jpeg,png,webp' : 'jpg,jpeg,png,webp';
        $data = $request->validate([
            'tank_id' => ['required', 'exists:tanks,id'],
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'document_type' => ['required', 'in:invoice,conduce,other'],
            'invoice_number' => ['required', 'string', 'max:100'],
            'invoice_date' => ['required', 'date'],
            'document_number' => ['required', 'string', 'max:80'],
            'gallons_ordered' => ['nullable', 'numeric', 'gt:0'],
            'gallons_invoiced' => ['required', 'numeric', 'gt:0'],
            'gallons_received' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'other_costs' => ['nullable', 'numeric', 'min:0'],
            'vehicle_plate' => ['nullable', 'string', 'max:30'],
            'trip_number' => ['nullable', 'string', 'max:80'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'carrier_name' => ['nullable', 'string', 'max:150'],
            'truck_seal' => ['nullable', 'string', 'max:80'],
            'tank_before_gallons' => ['nullable', 'numeric', 'min:0'],
            'tank_after_gallons' => ['nullable', 'numeric', 'min:0'],
            'observation' => ['required', 'string', 'max:1000'],
            'submit_action' => ['required', 'in:draft,confirm'],
            'invoice_file' => ['nullable', 'file', 'mimes:'.$allowedDocumentMimes, 'max:5120'],
            'approval_password' => ['nullable', 'string', 'max:128'],
        ]);
        $approvalPassword = $data['approval_password'] ?? null;
        unset($data['approval_password']);
        $canSelfApprove = in_array($request->user()->roleSlug(), ['owner', 'admin'], true)
            && $request->user()->can('purchases.approve');
        if ($data['submit_action'] === 'confirm' && $canSelfApprove && filled($approvalPassword)
            && ! Hash::check($approvalPassword, (string) $request->user()->password)) {
            return back()->withErrors(['approval_password' => 'La contraseña de autorización no es correcta.'])->withInput();
        }
        $tank = Tank::findOrFail($data['tank_id']);
        if ($tank->station_id !== $request->user()->station_id) abort(403);
        $supplier = Supplier::where('company_id', $request->user()->company_id)->whereKey($data['supplier_id'])->where('active', true)->firstOrFail();
        $data['supplier_name'] = $supplier->trade_name ?: $supplier->legal_name;
        $data['document_number'] = $data['invoice_number'];
        $data['transport_cost'] = (float) ($data['transport_cost'] ?? 0);
        $data['other_costs'] = (float) ($data['other_costs'] ?? 0);
        $data['subtotal'] = round((float) $data['gallons_invoiced'] * (float) $data['unit_cost'], 2);
        $data['total_cost'] = $data['subtotal'] + (float) ($data['transport_cost'] ?? 0) + (float) ($data['other_costs'] ?? 0);
        $data['received_difference_gallons'] = (float) $data['gallons_received'] - (float) $data['gallons_invoiced'];
        if (\App\Models\InventoryPurchase::where('station_id', $tank->station_id)->where('document_number', $data['document_number'])->exists()) return back()->withErrors(['document_number' => 'Este documento ya fue registrado para la estación.'])->withInput();
        if ((float) $inventory->theoreticalGallons($tank) + (float) $data['gallons_received'] > (float) $tank->operational_capacity_gallons) return back()->withErrors(['gallons_received' => 'La recepción excede la capacidad operativa del tanque.'])->withInput();
        $purchase = $inventory->receivePurchase($tank, $request->user(), $data);
        $audit->record($request, 'created', 'purchases', $purchase, ['document' => $data['document_number'], 'gallons' => $data['gallons_received']]);

        if ($request->hasFile('invoice_file')) {
            $this->storePurchaseFile($request, $purchase, $request->file('invoice_file'), $data['document_type'], $audit, $uploads);
        }

        if ($data['submit_action'] === 'confirm') {
            if ($canSelfApprove) {
                $authorizationMethod = filled($approvalPassword) ? 'administrator_password' : 'automatic_admin';
                $inventory->approvePurchase($purchase, $request->user(), true);
                $audit->record($request, 'approved', 'purchases', $purchase, [
                    'document' => $purchase->invoice_number,
                    'authorization_method' => $authorizationMethod,
                    'self_approval' => true,
                    'has_support_document' => $purchase->documents()->exists(),
                ]);

                return redirect()->route('purchases.index')->with(
                    'status',
                    'Compra aprobada y sumada al inventario por el administrador.'
                );
            }

            $purchase->update(['status' => 'pending_review']);
            $audit->record($request, 'submitted_for_review', 'purchases', $purchase, [
                'document' => $purchase->invoice_number,
                'gallons' => $purchase->gallons_received,
            ]);

            return redirect()->route('purchases.index')->with(
                'status',
                'Compra enviada a revisión. Otro usuario autorizado debe aprobarla para alimentar el inventario.'
            );
        }

        return redirect()->route('purchases.index')->with('status', 'Compra guardada como borrador. Puede completarla desde el listado.');
    }

    public function updatePurchase(Request $request, InventoryPurchase $purchase, InventoryService $inventory, AuditService $audit, SecureUploadService $uploads)
    {
        abort_unless($request->user()->can('purchases.create'), 403);
        abort_unless($purchase->station_id === $request->user()->station_id, 403);

        $allowedDocumentMimes = $uploads->pdfUploadsAllowed() ? 'pdf,jpg,jpeg,png,webp' : 'jpg,jpeg,png,webp';
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'document_type' => ['required', 'in:invoice,conduce,other'],
            'invoice_number' => ['required', 'string', 'max:100'],
            'invoice_date' => ['required', 'date'],
            'gallons_ordered' => ['nullable', 'numeric', 'gt:0'],
            'gallons_invoiced' => ['required', 'numeric', 'gt:0'],
            'gallons_received' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'other_costs' => ['nullable', 'numeric', 'min:0'],
            'vehicle_plate' => ['nullable', 'string', 'max:30'],
            'trip_number' => ['nullable', 'string', 'max:80'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'carrier_name' => ['nullable', 'string', 'max:150'],
            'truck_seal' => ['nullable', 'string', 'max:80'],
            'tank_before_gallons' => ['nullable', 'numeric', 'min:0'],
            'tank_after_gallons' => ['nullable', 'numeric', 'min:0'],
            'observation' => ['required', 'string', 'max:1000'],
            'invoice_file' => ['nullable', 'file', 'mimes:'.$allowedDocumentMimes, 'max:5120'],
        ]);

        $exists = InventoryPurchase::where('station_id', $purchase->station_id)
            ->where('document_number', $data['invoice_number'])
            ->where('id', '!=', $purchase->id)
            ->exists();
        if ($exists) {
            return back()->withErrors(['invoice_number' => 'Este número de factura/documento ya fue registrado para la estación.'])->withInput();
        }

        $supplier = Supplier::where('company_id', $request->user()->company_id)
            ->whereKey($data['supplier_id'])
            ->where('active', true)
            ->firstOrFail();

        $data['supplier_name'] = $supplier->trade_name ?: $supplier->legal_name;
        $data['document_number'] = $data['invoice_number'];
        $data['transport_cost'] = (float) ($data['transport_cost'] ?? 0);
        $data['other_costs'] = (float) ($data['other_costs'] ?? 0);
        $data['subtotal'] = round((float) $data['gallons_invoiced'] * (float) $data['unit_cost'], 2);
        $data['total_cost'] = $data['subtotal'] + $data['transport_cost'] + $data['other_costs'];
        $data['received_difference_gallons'] = (float) $data['gallons_received'] - (float) $data['gallons_invoiced'];

        $tank = Tank::whereKey($purchase->tank_id)->lockForUpdate()->firstOrFail();

        if ($purchase->status === 'approved') {
            $diffGallons = (float) $data['gallons_received'] - (float) $purchase->gallons_received;
            $currentTheoretical = (float) $inventory->theoreticalGallons($tank);
            $newTheoretical = $currentTheoretical + $diffGallons;

            if ($newTheoretical < 0 || $newTheoretical > (float) $tank->operational_capacity_gallons) {
                return back()->withErrors(['gallons_received' => 'El ajuste en galones recibidos dejaría el inventario fuera de los límites operativos ('.$newTheoretical.' gal).'])->withInput();
            }

            $movement = InventoryMovement::where('reference_type', InventoryPurchase::class)
                ->where('reference_id', $purchase->id)
                ->first();
            if ($movement) {
                $incomingCost = (float) $data['total_cost'];
                $movement->update([
                    'quantity_gallons' => (float) $data['gallons_received'],
                    'unit_cost' => (float) $data['gallons_received'] > 0 ? $incomingCost / (float) $data['gallons_received'] : 0,
                    'observation' => 'Entrada por compra aprobada '.$data['invoice_number'].' (editada)',
                ]);
            }
        }

        $beforeData = $purchase->only([
            'supplier_id', 'document_type', 'invoice_number', 'gallons_invoiced',
            'gallons_received', 'unit_cost', 'total_cost', 'vehicle_plate',
        ]);

        $purchase->update([
            'supplier_id' => $data['supplier_id'],
            'supplier_name' => $data['supplier_name'],
            'document_type' => $data['document_type'],
            'invoice_number' => $data['invoice_number'],
            'document_number' => $data['document_number'],
            'invoice_date' => $data['invoice_date'],
            'gallons_ordered' => $data['gallons_ordered'] ?? null,
            'gallons_invoiced' => $data['gallons_invoiced'],
            'gallons_received' => $data['gallons_received'],
            'unit_cost' => $data['unit_cost'],
            'transport_cost' => $data['transport_cost'],
            'other_costs' => $data['other_costs'],
            'subtotal' => $data['subtotal'],
            'total_cost' => $data['total_cost'],
            'received_difference_gallons' => $data['received_difference_gallons'],
            'vehicle_plate' => $data['vehicle_plate'] ?? null,
            'trip_number' => $data['trip_number'] ?? null,
            'driver_name' => $data['driver_name'] ?? null,
            'carrier_name' => $data['carrier_name'] ?? null,
            'truck_seal' => $data['truck_seal'] ?? null,
            'tank_before_gallons' => $data['tank_before_gallons'] ?? null,
            'tank_after_gallons' => $data['tank_after_gallons'] ?? null,
            'observation' => $data['observation'],
        ]);

        if ($request->hasFile('invoice_file')) {
            $this->storePurchaseFile($request, $purchase, $request->file('invoice_file'), $data['document_type'], $audit, $uploads);
        }

        $audit->record($request, 'updated', 'purchases', $purchase, [
            'before' => $beforeData,
            'after' => $purchase->only(['supplier_id', 'document_type', 'invoice_number', 'gallons_invoiced', 'gallons_received', 'unit_cost', 'total_cost', 'vehicle_plate']),
        ]);

        return redirect()->route('purchases.index')->with('status', 'Compra '.$purchase->invoice_number.' actualizada correctamente.');
    }

    public function storeAdjustment(Request $request, InventoryService $inventory, AuditService $audit)
    {
        $data = $request->validate(['tank_id' => ['required', 'exists:tanks,id'], 'quantity_gallons' => ['required', 'numeric', 'not_in:0'], 'reason' => ['required', 'string', 'max:150'], 'observation' => ['required', 'string', 'max:1000']]);
        $tank = Tank::findOrFail($data['tank_id']);
        if ($tank->station_id !== $request->user()->station_id) abort(403);
        $result = (float) $inventory->theoreticalGallons($tank) + (float) $data['quantity_gallons'];
        if ($result < 0 || $result > (float) $tank->operational_capacity_gallons) return back()->withErrors(['quantity_gallons' => 'El ajuste dejaría el inventario fuera de los límites operativos del tanque.'])->withInput();
        $adjustment = $inventory->adjust($tank, $request->user(), $data);
        $audit->record($request, 'created', 'inventory', $adjustment, ['type' => 'authorized_adjustment', 'gallons' => $data['quantity_gallons'], 'reason' => $data['reason']]);
        return back()->with('status', 'Ajuste autorizado y registrado en el libro de inventario.');
    }

    public function uploadPurchaseDocument(Request $request, InventoryPurchase $purchase, AuditService $audit, SecureUploadService $uploads)
    {
        abort_unless($purchase->station_id === $request->user()->station_id, 403);
        $allowedDocumentMimes = $uploads->pdfUploadsAllowed() ? 'pdf,jpg,jpeg,png,webp' : 'jpg,jpeg,png,webp';
        $data = $request->validate(['document_type' => ['required', 'in:invoice,conduce,truck_photo,tank_photo,other'], 'document' => ['required', 'file', 'mimes:'.$allowedDocumentMimes, 'max:5120']]);
        $this->storePurchaseFile($request, $purchase, $data['document'], $data['document_type'], $audit, $uploads);
        return back()->with('status', 'Documento privado cargado correctamente.');
    }

    public function showPurchaseDocument(Request $request, InventoryPurchase $purchase, PurchaseDocument $document)
    {
        abort_unless($purchase->station_id === $request->user()->station_id, 403);
        abort_unless($document->inventory_purchase_id === $purchase->id, 404);
        abort_unless(str_starts_with($document->path, 'purchase-documents/'), 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        $path = Storage::disk('local')->path($document->path);
        $isImage = in_array($document->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true);

        $headers = [
            'Cache-Control' => 'private, no-store, max-age=0, must-revalidate',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if (! $isImage) {
            $headers['Content-Security-Policy'] = "default-src 'none'; sandbox allow-scripts";
        }

        $response = $isImage
            ? response()->file($path, $headers)
            : response()->download($path, $document->original_name, $headers);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0, must-revalidate');

        return $response;
    }

    public function approvePurchase(Request $request, InventoryPurchase $purchase, AuditService $audit)
    {
        abort_unless($request->user()->can('purchases.approve'), 403);
        abort_unless($purchase->station_id === $request->user()->station_id, 403);
        if ($purchase->status !== 'draft' && $purchase->status !== 'pending_review') return back()->withErrors(['purchase' => 'Solo se pueden aprobar compras pendientes.']);
        $data = $request->validate(['approval_password' => ['nullable', 'string', 'max:128']]);
        $canSelfApprove = in_array($request->user()->roleSlug(), ['owner', 'admin'], true)
            && $request->user()->can('purchases.approve');
        if ($canSelfApprove && filled($data['approval_password'] ?? null)
            && ! Hash::check($data['approval_password'], (string) $request->user()->password)) {
            return back()->withErrors(['approval_password' => 'La contraseña de autorización no es correcta.']);
        }
        $selfApproval = (int) $purchase->user_id === (int) $request->user()->id;
        app(InventoryService::class)->approvePurchase($purchase, $request->user(), $canSelfApprove);
        $audit->record($request, 'approved', 'purchases', $purchase, [
            'document' => $purchase->invoice_number,
            'authorization_method' => $selfApproval && filled($data['approval_password'] ?? null) ? 'administrator_password' : ($selfApproval ? 'automatic_admin' : 'independent_approver'),
            'self_approval' => $selfApproval,
            'has_support_document' => $purchase->documents()->exists(),
        ]);
        return back()->with('status', 'Compra aprobada. Queda lista para alimentar el inventario.');
    }

    public function rejectPurchase(Request $request, InventoryPurchase $purchase, AuditService $audit)
    {
        abort_unless($request->user()->can('purchases.reject'), 403);
        abort_unless($purchase->station_id === $request->user()->station_id, 403);
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:1000']]);
        if ($purchase->status === 'approved') return back()->withErrors(['purchase' => 'Una compra aprobada no puede rechazarse.']);
        $purchase->update(['status' => 'rejected', 'rejected_by' => $request->user()->id, 'rejected_at' => now(), 'rejection_reason' => $data['rejection_reason']]);
        $audit->record($request, 'rejected', 'purchases', $purchase, ['reason' => $data['rejection_reason']]);
        return back()->with('status', 'Compra rechazada y conservada en el historial.');
    }

    private function storePurchaseFile(Request $request, InventoryPurchase $purchase, $file, string $documentType, AuditService $audit, SecureUploadService $uploads): PurchaseDocument
    {
        $stored = $uploads->store($file, 'purchase-documents', $uploads->pdfUploadsAllowed());
        try {
            $document = PurchaseDocument::create([
                'inventory_purchase_id' => $purchase->id,
                'uploaded_by' => $request->user()->id,
                'document_type' => $documentType,
                'original_name' => basename($file->getClientOriginalName()),
                'path' => $stored['path'],
                'mime_type' => $stored['mime'],
                'size_bytes' => $stored['size'],
                'sha256' => $stored['sha256'],
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored['path']);
            throw $exception;
        }
        $audit->record($request, 'uploaded', 'purchases', $purchase, ['document' => $document->original_name, 'type' => $document->document_type]);
        return $document;
    }
}
