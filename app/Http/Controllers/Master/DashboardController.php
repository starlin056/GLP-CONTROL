<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\License;
use App\Models\User;

class DashboardController extends Controller
{
    public function __invoke()
    {
        return view('master.dashboard', [
            'companies' => Company::count(), 'activeCompanies' => Company::where('active', true)->count(),
            'users' => User::where('is_master', false)->count(),
            'activeLicenses' => License::where('status', 'active')->where('starts_at', '<=', now())->where('ends_at', '>=', now())->count(),
            'expiringLicenses' => License::with('company')->where('status', 'active')->whereBetween('ends_at', [now(), now()->addDays(30)])->orderBy('ends_at')->get(),
        ]);
    }
}
