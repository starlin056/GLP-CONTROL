<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Services\InventoryService;

class DashboardController extends Controller
{
    public function __invoke(InventoryService $inventory)
    {
        $station = auth()->user()->station;
        $tank = $station?->tanks()->with('dispensers')->first();
        $reading = $tank?->readings()->latest('measured_at')->first();
        $tankGauge = $inventory->tankGaugeSnapshot($tank, $reading);
        $theoretical = (string) $tankGauge['current_gallons'];

        $todaySalesQuery = Sale::where('station_id', $station?->id)
            ->whereDate('sold_at', today())
            ->where('status', 'completed');
        if (auth()->user()->isCashier()) {
            $todaySalesQuery->where('cashier_id', auth()->id());
        }
        $todayAggregate = $todaySalesQuery
            ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(total), 0) as sales_total, COALESCE(SUM(gallons), 0) as sales_gallons')
            ->first();

        $todaySalesTotal = (float) ($todayAggregate?->sales_total ?? 0);
        $todaySalesCount = (int) ($todayAggregate?->sales_count ?? 0);
        $todaySalesGallons = (float) ($todayAggregate?->sales_gallons ?? 0);

        return view('dashboard', compact('station', 'tank', 'reading', 'theoretical', 'tankGauge', 'todaySalesTotal', 'todaySalesCount', 'todaySalesGallons'));
    }
}
