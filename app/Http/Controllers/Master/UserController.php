<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LicenseService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with(['company', 'station', 'roleRelation'])->where('is_master', false)
            ->when($request->filled('company_id'), fn ($query) => $query->where('company_id', $request->integer('company_id')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy('name')->paginate(20)->withQueryString();
        return view('master.users.index', [
            'users' => $users, 'companies' => Company::where('active', true)->orderBy('legal_name')->get(),
            'stations' => Station::with('company')->where('active', true)->orderBy('name')->get(),
            'roles' => Role::where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, UserProvisioningService $provisioning, AuditService $audit)
    {
        $data = $this->validated($request);
        $company = Company::whereKey($data['company_id'])->where('active', true)->firstOrFail();
        $station = Station::where('company_id', $company->id)->whereKey($data['station_id'])->where('active', true)->firstOrFail();
        $role = Role::whereKey($data['role_id'])->where('active', true)->firstOrFail();
        [$user, $temporaryPassword] = $provisioning->create($data, $company, $station, $role, $request->user());
        $audit->record($request, 'created', 'users', $user, ['company_id' => $company->id, 'role' => $role->slug]);
        return view('master.users.credential', compact('user', 'temporaryPassword'));
    }

    public function update(Request $request, User $user, AuditService $audit)
    {
        abort_if($user->is_master, 404);
        $data = $this->validated($request, $user);
        $company = Company::whereKey($data['company_id'])->where('active', true)->firstOrFail();
        $station = Station::where('company_id', $company->id)->whereKey($data['station_id'])->firstOrFail();
        $role = Role::whereKey($data['role_id'])->where('active', true)->firstOrFail();
        abort_if($company->id !== $user->company_id, 422, 'No se puede trasladar un usuario entre empresas; cree una cuenta nueva.');
        $user->update(['name' => $data['name'], 'email' => strtolower($data['email']), 'station_id' => $station->id, 'role_id' => $role->id, 'role' => $role->slug]);
        $audit->record($request, 'updated', 'users', $user, ['role' => $role->slug]);
        return back()->with('status', 'Usuario actualizado.');
    }

    public function toggle(Request $request, User $user, UserProvisioningService $provisioning, AuditService $audit)
    {
        abort_if($user->is_master, 404);
        $user->active ? $provisioning->deactivate($user) : $provisioning->activate($user, $request->user());
        $audit->record($request, $user->active ? 'activated' : 'deactivated', 'users', $user);
        return back()->with('status', $user->active ? 'Usuario activado.' : 'Usuario desactivado.');
    }

    public function resetPassword(Request $request, User $user, UserProvisioningService $provisioning, AuditService $audit)
    {
        abort_if($user->is_master, 404);
        $temporaryPassword = $provisioning->resetTemporaryPassword($user);
        $audit->record($request, 'password_reset_by_master', 'users', $user);
        return view('master.users.credential', compact('user', 'temporaryPassword'));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'company_id' => ['required', 'exists:companies,id'], 'station_id' => ['required', 'exists:stations,id'],
            'role_id' => ['required', 'exists:roles,id'], 'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
        ]);
    }
}
