<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CheckoutOrder;
use App\Models\CommercialPlan;
use App\Models\Company;
use App\Models\Dispenser;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Payment;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $now = now();

        $companiesCount = Company::count();
        $activeCompaniesCount = Company::where('active', true)->count();
        $usersCount = User::where('is_master', false)->count();
        $stationsCount = Station::count();
        $dispensersCount = Dispenser::count();

        // Licencias activas y total
        $activeLicensesQuery = License::where('status', 'active')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now);
        $activeLicensesCount = (clone $activeLicensesQuery)->count();
        $totalLicenses = License::count();

        // Distribución de salud de licencias
        $optimalLicenses = License::where('status', 'active')
            ->where('ends_at', '>', $now->copy()->addDays(15))->count();
        $warningLicenses = License::where('status', 'active')
            ->whereBetween('ends_at', [$now->copy()->addDays(6), $now->copy()->addDays(15)])->count();
        $criticalLicenses = License::where('status', 'active')
            ->whereBetween('ends_at', [$now, $now->copy()->addDays(5)])->count();
        $expiredLicenses = License::where(function ($q) use ($now) {
            $q->where('status', 'expired')
              ->orWhere('ends_at', '<', $now);
        })->count();
        $suspendedLicenses = License::where('status', 'suspended')->count();

        // Capacidad y asientos de usuarios
        $totalSeatsCapacity = (clone $activeLicensesQuery)->sum('max_users') ?: 0;
        $totalOccupiedSeats = LicenseAssignment::where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now))
            ->count();
        $seatOccupancyPercent = $totalSeatsCapacity > 0
            ? round(($totalOccupiedSeats / $totalSeatsCapacity) * 100, 1)
            : 0;

        // Pagos y órdenes
        $totalPaidRevenue = (float) Payment::whereIn('status', ['paid', 'approved'])->sum('amount');
        $pendingTransfersCount = CheckoutOrder::where('status', 'pending_review')->count();

        // Licencias que vencen en los próximos 30 días
        $expiringLicenses = License::with(['company', 'assignments'])
            ->where('status', 'active')
            ->whereBetween('ends_at', [$now, $now->copy()->addDays(30)])
            ->orderBy('ends_at')
            ->get();

        // Tendencia mensual histórica (Últimos 6 meses para gráfico de barras/rendimiento)
        $monthsTrend = [];
        $maxMonthCount = 1;
        $maxMonthRevenue = 1.0;

        for ($i = 5; $i >= 0; $i--) {
            $monthDate = $now->copy()->subMonths($i);
            $startOfMonth = $monthDate->copy()->startOfMonth();
            $endOfMonth = $monthDate->copy()->endOfMonth();

            $monthPayments = Payment::whereIn('status', ['paid', 'approved'])
                ->whereBetween(DB::raw('COALESCE(paid_at, created_at)'), [$startOfMonth, $endOfMonth]);
            $monthLicensesCount = (clone $monthPayments)->count();
            $monthRevenue = (float) (clone $monthPayments)->sum('amount');

            if ($monthLicensesCount > $maxMonthCount) {
                $maxMonthCount = $monthLicensesCount;
            }
            if ($monthRevenue > $maxMonthRevenue) {
                $maxMonthRevenue = $monthRevenue;
            }

            $monthsTrend[] = [
                'label' => $monthDate->format('M'),
                'full_label' => $monthDate->format('F Y'),
                'licenses_count' => $monthLicensesCount,
                'revenue' => $monthRevenue,
                'revenue_formatted' => number_format($monthRevenue, 2),
            ];
        }

        foreach ($monthsTrend as &$m) {
            $m['bar_percent'] = round(($m['licenses_count'] / $maxMonthCount) * 100, 1);
            $m['revenue_percent'] = round(($m['revenue'] / $maxMonthRevenue) * 100, 1);
        }
        unset($m);

        $planDistribution = CommercialPlan::query()->withCount([
            'subscriptions as active_companies_count' => fn ($query) => $query->where('status', 'active'),
        ])->orderBy('sort_order')->get();
        $overLimitCompanies = License::with('company')->withCount([
            'assignments as occupied_seats_count' => fn ($query) => $query->where('status', 'active')
                ->where(fn ($inner) => $inner->whereNull('expires_at')->orWhere('expires_at', '>=', $now)),
        ])->where('status', 'active')->get()->filter(fn (License $license) => $license->occupied_seats_count > $license->max_users)->values();

        return view('master.dashboard', [
            'companies' => $companiesCount,
            'activeCompanies' => $activeCompaniesCount,
            'users' => $usersCount,
            'stationsCount' => $stationsCount,
            'dispensersCount' => $dispensersCount,
            'activeLicenses' => $activeLicensesCount,
            'totalLicenses' => $totalLicenses,
            'optimalLicenses' => $optimalLicenses,
            'warningLicenses' => $warningLicenses,
            'criticalLicenses' => $criticalLicenses,
            'expiredLicenses' => $expiredLicenses,
            'suspendedLicenses' => $suspendedLicenses,
            'totalSeatsCapacity' => $totalSeatsCapacity,
            'totalOccupiedSeats' => $totalOccupiedSeats,
            'seatOccupancyPercent' => $seatOccupancyPercent,
            'totalPaidRevenue' => $totalPaidRevenue,
            'pendingTransfersCount' => $pendingTransfersCount,
            'expiringLicenses' => $expiringLicenses,
            'monthsTrend' => $monthsTrend,
            'planDistribution' => $planDistribution,
            'overLimitCompanies' => $overLimitCompanies,
        ]);
    }
}
