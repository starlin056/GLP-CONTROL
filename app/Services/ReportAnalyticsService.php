<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\CustomerReceipt;
use App\Models\Dispenser;
use App\Models\DispenserShiftReading;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\MaintenanceTask;
use App\Models\Receivable;
use App\Models\Sale;
use App\Models\Station;
use Carbon\CarbonPeriod;

class ReportAnalyticsService
{
    public function build(Station $station, int $days = 30): array
    {
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $end = now()->endOfDay();
        $start = now()->startOfDay()->subDays($days - 1);
        $previousStart = $start->copy()->subDays($days);
        $previousEnd = $start->copy()->subSecond();

        $currentSales = $this->salesTotals($station, $start, $end);
        $previousSales = $this->salesTotals($station, $previousStart, $previousEnd);
        $currentSales['gross_margin'] = round($currentSales['revenue'] - $currentSales['cost'], 2);
        $currentSales['margin_percent'] = $currentSales['revenue'] > 0
            ? round(($currentSales['gross_margin'] / $currentSales['revenue']) * 100, 1)
            : 0;
        $currentSales['average_ticket'] = $currentSales['count'] > 0
            ? round($currentSales['revenue'] / $currentSales['count'], 2)
            : 0;
        $currentSales['revenue_trend'] = $this->trend($currentSales['revenue'], $previousSales['revenue']);
        $currentSales['gallons_trend'] = $this->trend($currentSales['gallons'], $previousSales['gallons']);

        $dailyRows = Sale::query()
            ->where('station_id', $station->id)
            ->where('status', 'completed')
            ->whereBetween('sold_at', [$start, $end])
            ->selectRaw('DATE(sold_at) as sale_day, COUNT(*) as sales_count, SUM(total) as revenue, SUM(gallons) as gallons')
            ->groupByRaw('DATE(sold_at)')
            ->orderBy('sale_day')
            ->get()
            ->keyBy('sale_day');

        $daily = collect(CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()))
            ->map(function ($date) use ($dailyRows) {
                $key = $date->format('Y-m-d');
                $row = $dailyRows->get($key);

                return [
                    'date' => $key,
                    'label' => $date->format('d/m'),
                    'count' => (int) ($row?->sales_count ?? 0),
                    'revenue' => round((float) ($row?->revenue ?? 0), 2),
                    'gallons' => round((float) ($row?->gallons ?? 0), 4),
                ];
            })->values();

        $byDispenser = Sale::query()
            ->join('dispensers', 'dispensers.id', '=', 'sales.dispenser_id')
            ->where('sales.station_id', $station->id)
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$start, $end])
            ->selectRaw('dispensers.id, dispensers.code, SUM(sales.gallons) as gallons, SUM(sales.total) as revenue, COUNT(*) as sales_count')
            ->groupBy('dispensers.id', 'dispensers.code')
            ->orderByDesc('gallons')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'code' => $row->code,
                'gallons' => round((float) $row->gallons, 4),
                'revenue' => round((float) $row->revenue, 2),
                'count' => (int) $row->sales_count,
            ]);

        $paymentMix = Sale::query()
            ->where('station_id', $station->id)
            ->where('status', 'completed')
            ->whereBetween('sold_at', [$start, $end])
            ->selectRaw('payment_method, SUM(total) as total, COUNT(*) as sales_count')
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($row) => [
                'method' => $row->payment_method,
                'label' => $this->paymentLabel($row->payment_method),
                'total' => round((float) $row->total, 2),
                'count' => (int) $row->sales_count,
                'percent' => $currentSales['revenue'] > 0
                    ? round(((float) $row->total / $currentSales['revenue']) * 100, 1)
                    : 0,
            ])->sortByDesc('total')->values();

        $tanks = $station->tanks()->get();
        $inventory = round((float) InventoryMovement::where('station_id', $station->id)->sum('quantity_gallons'), 4);
        $capacity = round((float) $tanks->sum('operational_capacity_gallons'), 4);
        $reserve = round((float) $tanks->sum('minimum_reserve_gallons'), 4);
        $inventoryLevel = $capacity > 0 ? round(($inventory / $capacity) * 100, 1) : 0;
        $averageDailyGallons = round($currentSales['gallons'] / $days, 4);
        $coverageDays = $averageDailyGallons > 0 ? round(max(0, $inventory) / $averageDailyGallons, 1) : null;

        $latestReadings = $tanks->map(fn ($tank) => $tank->readings()->latest('measured_at')->first())->filter();
        $recentReadings = $latestReadings->filter(
            fn ($reading) => $reading->measured_at?->gte(now()->subDays(7))
        );
        $physicalShortage = round((float) $recentReadings->sum(
            fn ($reading) => min(0, (float) ($reading->difference_gallons ?? 0))
        ) * -1, 4);
        $staleReadings = $tanks->count() - $recentReadings->count();

        $dispenserReadings = DispenserShiftReading::query()
            ->whereHas('shift', fn ($query) => $query->where('station_id', $station->id))
            ->whereBetween('closed_at', [$start, $end])
            ->get();
        $unbilledGallons = round((float) $dispenserReadings->sum(
            fn ($reading) => max(0, (float) ($reading->difference_gallons ?? 0))
        ), 4);

        $cashShifts = CashShift::query()
            ->where('station_id', $station->id)
            ->whereNotNull('submitted_at')
            ->whereBetween('submitted_at', [$start, $end])
            ->get();
        $cashShortage = round((float) $cashShifts->sum(
            fn ($shift) => min(0, (float) ($shift->cash_difference ?? 0))
        ) * -1, 2);

        $purchaseShortage = round((float) InventoryPurchase::query()
            ->where('station_id', $station->id)
            ->where('status', 'approved')
            ->whereBetween('approved_at', [$start, $end])
            ->where('received_difference_gallons', '<', 0)
            ->sum('received_difference_gallons') * -1, 4);

        $negativeAdjustments = round((float) InventoryMovement::query()
            ->where('station_id', $station->id)
            ->where('type', 'authorized_adjustment')
            ->where('quantity_gallons', '<', 0)
            ->whereBetween('created_at', [$start, $end])
            ->sum('quantity_gallons') * -1, 4);

        $voided = Sale::query()
            ->where('station_id', $station->id)
            ->where('status', 'voided')
            ->whereBetween('voided_at', [$start, $end])
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(total), 0) as total_amount')
            ->first();

        $salePrice = (float) ($station->sale_price_per_gallon ?? 0);
        $leakage = collect([
            ['key' => 'physical', 'label' => 'Diferencia física de tanque', 'unit' => 'gal', 'quantity' => $physicalShortage, 'estimated_amount' => $physicalShortage * $salePrice, 'route' => 'inventory.index'],
            ['key' => 'dispensers', 'label' => 'Mangueras sin facturar', 'unit' => 'gal', 'quantity' => $unbilledGallons, 'estimated_amount' => $unbilledGallons * $salePrice, 'route' => 'dispensers.index'],
            ['key' => 'purchases', 'label' => 'Faltante en recepción', 'unit' => 'gal', 'quantity' => $purchaseShortage, 'estimated_amount' => $purchaseShortage * $salePrice, 'route' => 'purchases.index'],
            ['key' => 'adjustments', 'label' => 'Ajustes negativos', 'unit' => 'gal', 'quantity' => $negativeAdjustments, 'estimated_amount' => $negativeAdjustments * $salePrice, 'route' => 'inventory.index'],
            ['key' => 'cash', 'label' => 'Faltante de caja', 'unit' => 'RD$', 'quantity' => $cashShortage, 'estimated_amount' => $cashShortage, 'route' => 'cash.index'],
        ])->map(function ($item) {
            $item['quantity'] = round($item['quantity'], $item['unit'] === 'gal' ? 4 : 2);
            $item['estimated_amount'] = round($item['estimated_amount'], 2);

            return $item;
        });
        // La diferencia física puede ser la consecuencia de otra señal de galones.
        // Usar el mayor grupo evita contar dos veces la misma posible pérdida.
        $physicalExposure = (float) ($leakage->firstWhere('key', 'physical')['estimated_amount'] ?? 0);
        $operationalGallonExposure = (float) $leakage
            ->whereIn('key', ['dispensers', 'purchases', 'adjustments'])
            ->sum('estimated_amount');
        $estimatedLoss = round(max($physicalExposure, $operationalGallonExposure) + $cashShortage, 2);

        $openMaintenance = MaintenanceTask::query()
            ->where('station_id', $station->id)
            ->whereIn('status', ['scheduled', 'in_progress']);
        $overdueMaintenance = (clone $openMaintenance)->whereDate('due_date', '<', today())->count();
        $criticalOverdueMaintenance = (clone $openMaintenance)
            ->whereDate('due_date', '<', today())
            ->whereIn('priority', ['high', 'critical'])
            ->count();
        $maintenanceNext7 = (clone $openMaintenance)
            ->whereBetween('due_date', [today(), today()->addDays(7)])
            ->count();

        $dispensers = Dispenser::where('station_id', $station->id)->get();
        $calibrationOverdue = $dispensers->filter(
            fn ($dispenser) => $dispenser->calibration_due_at?->isBefore(today())
        )->count();
        $calibrationMissing = $dispensers->whereNull('calibration_due_at')->count();
        $unavailableDispensers = $dispensers->where('status', '!=', 'available')->count();
        $openShifts = CashShift::where('station_id', $station->id)
            ->whereIn('status', ['open', 'pending_approval'])
            ->count();

        $findings = collect();
        if ($physicalShortage > max(5, max(0, $inventory) * .01)) {
            $findings->push($this->finding('critical', 'Diferencia física relevante en tanque', number_format($physicalShortage, 2).' galones menos que el inventario teórico.', 'Realice una lectura de confirmación, revise movimientos y verifique posibles fugas antes de ajustar inventario.', 'inventory.index'));
        }
        if ($unbilledGallons > max(2, $currentSales['gallons'] * .005)) {
            $findings->push($this->finding('critical', 'Despacho no conciliado', number_format($unbilledGallons, 2).' galones medidos no coinciden con las ventas registradas.', 'Revise totalizadores, ventas anuladas y calibración por manguera antes de aprobar los cierres.', 'cash.index'));
        }
        if ($cashShortage > 0) {
            $findings->push($this->finding('high', 'Faltante de caja', 'Los cierres acumulan RD$ '.number_format($cashShortage, 2).' de diferencia negativa.', 'Compare ventas en efectivo, retiros y conteo; documente la causa por turno y responsable.', 'cash.index'));
        }
        if ($purchaseShortage > 0) {
            $findings->push($this->finding('high', 'Recepción por debajo de factura', 'Se recibieron '.number_format($purchaseShortage, 2).' galones menos de lo facturado.', 'Compare sello, medición antes/después y documento del proveedor antes de cerrar la compra.', 'purchases.index'));
        }
        if ($overdueMaintenance > 0) {
            $findings->push($this->finding($criticalOverdueMaintenance > 0 ? 'critical' : 'high', 'Mantenimiento vencido', $overdueMaintenance.' tarea(s) de mantenimiento están fuera de fecha.', 'Priorice equipos de seguridad y activos críticos; asigne responsable y cierre con evidencia.', 'maintenance.index'));
        }
        if ($calibrationOverdue > 0) {
            $findings->push($this->finding('high', 'Calibración vencida', $calibrationOverdue.' manguera(s) superaron su fecha de calibración.', 'Retire de operación el equipo si la normativa o la desviación lo exige y programe calibración.', 'dispensers.index'));
        }
        if ($calibrationMissing > 0) {
            $findings->push($this->finding('medium', 'Calendario de calibración incompleto', $calibrationMissing.' manguera(s) no tienen próxima calibración registrada.', 'Registre última y próxima calibración para anticipar fallas y mediciones incorrectas.', 'dispensers.index'));
        }
        if ($staleReadings > 0) {
            $findings->push($this->finding('medium', 'Lectura física desactualizada', $staleReadings.' tanque(s) no tienen lectura válida de los últimos 7 días.', 'Registre una lectura física con observación para confirmar el inventario teórico.', 'inventory.index'));
        }
        if ($openShifts > 0) {
            $findings->push($this->finding('medium', 'Turnos sin cierre definitivo', $openShifts.' turno(s) permanecen abiertos o pendientes de aprobación.', 'Complete el cuadre para que las diferencias de efectivo y totalizadores queden visibles.', 'cash.index'));
        }
        if ($currentSales['revenue'] > 0 && $currentSales['margin_percent'] < 5) {
            $findings->push($this->finding($currentSales['gross_margin'] <= 0 ? 'high' : 'medium', 'Margen bruto por debajo del objetivo', 'El margen estimado del período es '.number_format($currentSales['margin_percent'], 1).'%.', 'Revise costo promedio, precio por galón, impuestos y descuentos antes de modificar la tarifa.', 'dispensers.index'));
        }
        $reorderPoint = min($capacity, max($capacity * .25, $reserve * 1.25));
        $inventoryRisk = $inventory <= $reserve ? 'critical' : ($inventory <= $reorderPoint ? 'high' : null);
        if ($inventoryRisk) {
            $findings->push($this->finding($inventoryRisk, 'Inventario en nivel de reposición', 'Quedan '.number_format($inventory, 2).' galones frente a un punto de reposición de '.number_format($reorderPoint, 2).'.', 'Confirme la lectura física y programe abastecimiento sin superar la capacidad operativa.', 'inventory.index'));
        }
        $credit = $this->creditCollections($station, $start, $end);
        if ($credit['overdue_count'] > 0) {
            $findings->push($this->finding('high', 'Facturas a crédito vencidas', $credit['overdue_count'].' factura(s) a crédito superan su vencimiento por RD$ '.number_format($credit['overdue_balance'], 2).'.', 'Registre el cobro contra el comprobante emitido a crédito. El recibo conserva el NCF y el número de venta.', 'receivables.index'));
        }
        if ($findings->isEmpty()) {
            $findings->push($this->finding('ok', 'Sin desviaciones relevantes detectadas', 'Los datos disponibles no superan los umbrales de alerta del período.', 'Mantenga lecturas, cierres y mantenimientos al día para conservar la trazabilidad.', 'reports.index'));
        }

        $lossRatio = $currentSales['revenue'] > 0 ? ($estimatedLoss / $currentSales['revenue']) * 100 : 0;
        $controlScore = 100;
        $controlScore -= min(35, (int) round($lossRatio * 5));
        $controlScore -= min(24, $overdueMaintenance * 8);
        $controlScore -= min(18, $calibrationOverdue * 6);
        $controlScore -= min(8, $calibrationMissing * 2);
        $controlScore -= min(15, $unavailableDispensers * 8);
        $controlScore -= min(8, $staleReadings * 4);
        $controlScore -= $inventoryRisk === 'critical' ? 20 : ($inventoryRisk === 'high' ? 12 : 0);
        $controlScore -= $currentSales['revenue'] > 0 && $currentSales['margin_percent'] < 5 ? 10 : 0;
        $controlScore = max(0, $controlScore);
        $controlStatus = $controlScore >= 85 ? 'stable' : ($controlScore >= 65 ? 'attention' : 'critical');

        $findings = $findings->sortBy(fn ($finding) => match ($finding['severity']) {
            'critical' => 0,
            'high' => 1,
            'medium' => 2,
            default => 3,
        })->values();

        $summary = $this->summary(
            $days,
            $currentSales,
            $estimatedLoss,
            $findings->first(),
            $controlStatus
        );

        return [
            'period' => [
                'days' => $days,
                'start' => $start,
                'end' => $end,
                'label' => $start->format('d/m/Y').' – '.$end->format('d/m/Y'),
            ],
            'sales' => $currentSales,
            'previous_sales' => $previousSales,
            'daily' => $daily,
            'trend' => $this->trendBuckets($daily, $days),
            'active_days' => $daily->filter(fn (array $day) => $day['count'] > 0)->sortByDesc('date')->take(8)->values(),
            'by_dispenser' => $byDispenser,
            'payment_mix' => $paymentMix,
            'credit' => $credit,
            'inventory' => [
                'current' => $inventory,
                'capacity' => $capacity,
                'reserve' => $reserve,
                'level_percent' => $inventoryLevel,
                'coverage_days' => $coverageDays,
                'average_daily_gallons' => $averageDailyGallons,
                'stale_readings' => $staleReadings,
            ],
            'leakage' => $leakage,
            'estimated_loss' => $estimatedLoss,
            'loss_ratio' => round($lossRatio, 2),
            'voided' => [
                'count' => (int) ($voided?->total_count ?? 0),
                'amount' => round((float) ($voided?->total_amount ?? 0), 2),
            ],
            'equipment' => [
                'total_dispensers' => $dispensers->count(),
                'unavailable_dispensers' => $unavailableDispensers,
                'calibration_overdue' => $calibrationOverdue,
                'calibration_missing' => $calibrationMissing,
                'maintenance_overdue' => $overdueMaintenance,
                'critical_maintenance_overdue' => $criticalOverdueMaintenance,
                'maintenance_next7' => $maintenanceNext7,
                'open_shifts' => $openShifts,
            ],
            'findings' => $findings,
            'control_score' => $controlScore,
            'control_status' => $controlStatus,
            'summary' => $summary,
            'recent_purchases' => InventoryPurchase::with('supplier')
                ->where('station_id', $station->id)
                ->whereBetween('received_at', [$start, $end])
                ->latest('received_at')
                ->limit(8)
                ->get(),
            'generated_at' => now(),
        ];
    }

    private function salesTotals(Station $station, $start, $end): array
    {
        $row = Sale::query()
            ->where('station_id', $station->id)
            ->where('status', 'completed')
            ->whereBetween('sold_at', [$start, $end])
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(gallons), 0) as gallons, COALESCE(SUM(total), 0) as revenue, COALESCE(SUM(total_cost), 0) as cost')
            ->first();

        return [
            'count' => (int) ($row?->total_count ?? 0),
            'gallons' => round((float) ($row?->gallons ?? 0), 4),
            'revenue' => round((float) ($row?->revenue ?? 0), 2),
            'cost' => round((float) ($row?->cost ?? 0), 2),
        ];
    }

    private function creditCollections(Station $station, $start, $end): array
    {
        $open = Receivable::query()
            ->where('station_id', $station->id)
            ->with(['customer', 'invoice.sale', 'movements'])
            ->get()
            ->map(function (Receivable $receivable) {
                return [
                    'customer' => $receivable->customer?->legal_name ?: 'Cliente',
                    'ncf' => $receivable->invoice?->ncf,
                    'sale_number' => $receivable->invoice?->sale?->sale_number,
                    'sale_id' => $receivable->invoice?->sale?->id,
                    'receivable_id' => $receivable->id,
                    'due_at' => $receivable->due_at,
                    'balance' => round((float) $receivable->movements->sum('amount'), 2),
                ];
            })
            ->filter(fn (array $row) => $row['balance'] > 0.009)
            ->sortBy('due_at')
            ->values();
        $overdue = $open->filter(fn (array $row) => $row['due_at'] && $row['due_at']->lt(now()));
        $receipts = CustomerReceipt::query()
            ->where('station_id', $station->id)
            ->where('status', 'posted')
            ->whereBetween('received_at', [$start, $end])
            ->with(['customer', 'allocations.receivable.invoice.sale'])
            ->latest('received_at')
            ->get();
        $collected = round((float) $receipts->sum(fn (CustomerReceipt $receipt) => (float) $receipt->amount - (float) $receipt->unapplied_amount), 2);

        return [
            'charged' => round((float) Receivable::query()
                ->where('station_id', $station->id)
                ->whereBetween('issued_at', [$start, $end])
                ->sum('original_amount'), 2),
            'collected' => $collected,
            'open_balance' => round((float) $open->sum('balance'), 2),
            'open_count' => $open->count(),
            'overdue_count' => $overdue->count(),
            'overdue_balance' => round((float) $overdue->sum('balance'), 2),
            'receipts' => $receipts->take(8)->map(function (CustomerReceipt $receipt) {
                return [
                    'number' => $receipt->number,
                    'received_at' => $receipt->received_at,
                    'customer' => $receipt->customer?->legal_name ?: 'Cliente',
                    'method' => $this->paymentLabel($receipt->payment_method),
                    'amount' => round((float) $receipt->amount, 2),
                    'invoices' => $receipt->allocations->map(function ($allocation) {
                        $invoice = $allocation->receivable?->invoice;

                        return [
                            'ncf' => $invoice?->ncf,
                            'sale_number' => $invoice?->sale?->sale_number,
                            'sale_id' => $invoice?->sale?->id,
                            'amount' => round((float) $allocation->amount, 2),
                        ];
                    })->values(),
                ];
            })->values(),
            'open_invoices' => $open->take(8)->values(),
        ];
    }

    private function trendBuckets($daily, int $days)
    {
        if ($days <= 7) {
            return $daily;
        }

        return $daily->groupBy(fn (array $day) => \Carbon\Carbon::parse($day['date'])->startOfWeek()->toDateString())
            ->map(function ($days, string $key) {
                $start = \Carbon\Carbon::parse($key);

                return [
                    'date' => $key,
                    'label' => $start->format('d/m'),
                    'count' => (int) $days->sum('count'),
                    'revenue' => round((float) $days->sum('revenue'), 2),
                    'gallons' => round((float) $days->sum('gallons'), 4),
                ];
            })->values();
    }

    private function paymentLabel(?string $method): string
    {
        return match ($method) {
            'cash' => 'Efectivo',
            'card' => 'Tarjeta',
            'transfer' => 'Transferencia',
            'bonogas' => 'BONOGAS',
            'cheque' => 'Cheque',
            'credit' => 'Crédito',
            default => $method ? ucfirst($method) : 'Sin método',
        };
    }

    private function trend(float $current, float $previous): ?float
    {
        if ($previous <= 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function finding(string $severity, string $title, string $detail, string $recommendation, string $route): array
    {
        return compact('severity', 'title', 'detail', 'recommendation', 'route');
    }

    private function summary(int $days, array $sales, float $estimatedLoss, array $priority, string $status): string
    {
        $trend = $sales['revenue_trend'];
        $trendText = $trend === null
            ? 'sin base comparable'
            : (($trend >= 0 ? 'un aumento de ' : 'una disminución de ').number_format(abs($trend), 1).'% frente al período anterior');
        $statusText = match ($status) {
            'stable' => 'El control operativo se mantiene estable',
            'attention' => 'La operación requiere atención',
            default => 'La operación presenta riesgo alto',
        };

        $salesLabel = $sales['count'] === 1 ? 'venta' : 'ventas';

        return "En {$days} días se registraron {$sales['count']} {$salesLabel} por RD$ "
            .number_format($sales['revenue'], 2).', equivalentes a '.number_format($sales['gallons'], 2)
            ." galones y {$trendText}. {$statusText}; la pérdida potencial cuantificada es RD$ "
            .number_format($estimatedLoss, 2).". Prioridad: {$priority['title']}.";
    }
}
