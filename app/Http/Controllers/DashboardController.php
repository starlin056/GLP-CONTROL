<?php

namespace App\Http\Controllers;

use App\Models\Tank;
use App\Models\Sale;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $station = auth()->user()->station;
        $tank = $station?->tanks()->with('dispensers')->first();
        $reading = $tank?->readings()->latest('measured_at')->first();
        $theoretical = $tank ? app(\App\Services\InventoryService::class)->theoreticalGallons($tank) : '0';
        $todaySales = Sale::where('station_id', $station?->id)->whereDate('sold_at', today())->where('status', 'completed');
        if (auth()->user()->isCashier()) $todaySales->where('cashier_id', auth()->id());
        $todaySalesTotal = (float) (clone $todaySales)->sum('total');
        $todaySalesCount = (clone $todaySales)->count();
        $todaySalesGallons = (float) (clone $todaySales)->sum('gallons');
        return view('dashboard', compact('station', 'tank', 'reading', 'theoretical', 'todaySalesTotal', 'todaySalesCount', 'todaySalesGallons'));
    }
}
