<?php

namespace App\Http\Controllers;

use App\Services\ReportAnalyticsService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request, ReportAnalyticsService $analytics)
    {
        $station = $request->user()->station;
        abort_unless($station, 404);

        $days = $request->integer('period', 30);
        if (! in_array($days, [7, 30, 90], true)) {
            $days = 30;
        }

        return view('reports.index', [
            'station' => $station,
            'report' => $analytics->build($station, $days),
        ]);
    }
}
