<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\License;
use App\Models\Role;
use App\Services\AuditService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index()
    {
        return view('master.companies.index', [
            'companies' => Company::withCount(['users', 'stations'])->with(['licenses' => fn ($query) => $query->latest()])->orderBy('legal_name')->paginate(20),
            'adminRoles' => Role::whereIn('slug', ['owner', 'admin'])->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, UserProvisioningService $provisioning, AuditService $audit)
    {
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:180'], 'trade_name' => ['nullable', 'string', 'max:180'],
            'tax_id' => ['nullable', 'string', 'max:30', 'unique:companies,tax_id'],
            'station_name' => ['required', 'string', 'max:180'], 'station_code' => ['required', 'string', 'max:30'],
            'station_timezone' => ['required', 'timezone:all'],
            'license_name' => ['required', 'string', 'max:120'], 'starts_at' => ['required', 'date', 'before_or_equal:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'], 'max_users' => ['required', 'integer', 'min:1'],
            'admin_name' => ['required', 'string', 'max:120'], 'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_role_id' => ['required', 'exists:roles,id'],
        ]);

        [$company, $administrator, $temporaryPassword] = DB::transaction(function () use ($data, $request, $provisioning): array {
            $company = Company::create(['legal_name' => $data['legal_name'], 'trade_name' => $data['trade_name'] ?? null, 'tax_id' => $data['tax_id'] ?? null, 'active' => true]);
            $station = $company->stations()->create(['name' => $data['station_name'], 'code' => strtoupper($data['station_code']), 'timezone' => $data['station_timezone'], 'active' => true]);
            $license = License::create(['company_id' => $company->id, 'name' => $data['license_name'], 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'max_users' => $data['max_users'], 'status' => 'active', 'created_by' => $request->user()->id]);
            $role = Role::whereKey($data['admin_role_id'])->whereIn('slug', ['owner', 'admin'])->where('active', true)->firstOrFail();
            [$administrator, $temporaryPassword] = $provisioning->create(['name' => $data['admin_name'], 'email' => $data['admin_email']], $company, $station, $role, $request->user(), $license);
            return [$company, $administrator, $temporaryPassword];
        });

        $audit->record($request, 'company_provisioned', 'companies', $company, ['administrator_id' => $administrator->id]);
        return view('master.users.credential', ['user' => $administrator, 'temporaryPassword' => $temporaryPassword]);
    }

    public function toggle(Request $request, Company $company, UserProvisioningService $provisioning, AuditService $audit)
    {
        $company->update(['active' => ! $company->active]);
        if (! $company->active) {
            $company->users()->where('is_master', false)->each(fn ($user) => $provisioning->invalidateSessions($user));
        }
        $audit->record($request, $company->active ? 'activated' : 'deactivated', 'companies', $company);
        return back()->with('status', $company->active ? 'Empresa activada.' : 'Empresa suspendida.');
    }
}
