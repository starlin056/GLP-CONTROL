<?php

namespace App\Http\Controllers;

use App\Models\CommercialPlan;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __invoke(): View
    {
        $plans = Schema::hasTable('commercial_plans')
            ? CommercialPlan::where('active', true)->orderBy('sort_order')->get()->map(fn (CommercialPlan $plan) => [
                'code' => $plan->code,
                'name' => $plan->name,
                'price' => (float) $plan->price,
                'annual_price' => $plan->listedAnnualPrice(),
                'period' => 'cada '.$plan->monthlyDays().' días',
                'description' => $plan->description,
                'users' => $plan->max_users,
                'stations' => $plan->max_stations === 1 ? '1 estación' : "Hasta {$plan->max_stations} estaciones",
                'max_fiscal_invoices' => $plan->max_fiscal_invoices,
                'featured' => $plan->featured,
                'features' => $plan->features ?? [],
            ])->all()
            : config('commercial.plans');

        return view('landing', [
            'services' => config('commercial.services'),
            'advantages' => config('commercial.advantages'),
            'considerations' => config('commercial.considerations'),
            'problems' => config('commercial.problems'),
            'steps' => config('commercial.steps'),
            'faqs' => config('commercial.faqs'),
            'plans' => $plans,
        ]);
    }
}
