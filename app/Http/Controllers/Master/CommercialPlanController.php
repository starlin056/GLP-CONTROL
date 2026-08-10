<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CommercialPlan;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CommercialPlanController extends Controller
{
    public function index()
    {
        return view('master.plans.index', [
            'plans' => CommercialPlan::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $this->validated($request);
        $data['code'] = Str::slug($data['code'] ?: $data['name']);
        $data['features'] = $this->features($request);
        $data['featured'] = $request->boolean('featured');
        $data['active'] = $request->boolean('active', true);
        $plan = CommercialPlan::create($data);
        $audit->record($request, 'created', 'commercial_plans', $plan, ['price' => $plan->price]);

        return back()->with('status', 'Plan comercial creado.');
    }

    public function update(Request $request, CommercialPlan $commercialPlan, AuditService $audit)
    {
        $data = $this->validated($request, $commercialPlan);
        $data['code'] = Str::slug($data['code'] ?: $data['name']);
        $data['features'] = $this->features($request);
        $data['featured'] = $request->boolean('featured');
        $data['active'] = $request->boolean('active');
        $commercialPlan->update($data);
        $audit->record($request, 'updated', 'commercial_plans', $commercialPlan, ['price' => $commercialPlan->price]);

        return back()->with('status', 'Plan comercial actualizado.');
    }

    public function toggle(Request $request, CommercialPlan $commercialPlan, AuditService $audit)
    {
        $commercialPlan->update(['active' => ! $commercialPlan->active]);
        $audit->record($request, $commercialPlan->active ? 'activated' : 'deactivated', 'commercial_plans', $commercialPlan);

        return back()->with('status', $commercialPlan->active ? 'Plan activado.' : 'Plan desactivado.');
    }

    private function validated(Request $request, ?CommercialPlan $plan = null): array
    {
        return $request->validate([
            'code' => ['nullable', 'string', 'max:60', Rule::unique('commercial_plans', 'code')->ignore($plan?->id)],
            'name' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'currency' => ['required', 'in:DOP'],
            'billing_period_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'description' => ['nullable', 'string', 'max:1000'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_stations' => ['required', 'integer', 'min:1', 'max:10000'],
            'features_text' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);
    }

    private function features(Request $request): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) $request->input('features_text')))
            ->map(fn ($feature) => trim($feature))->filter()->values()->all();
    }
}
