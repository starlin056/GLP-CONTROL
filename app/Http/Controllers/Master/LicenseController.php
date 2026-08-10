<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LicenseService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LicenseController extends Controller
{
    public function index(LicenseService $licenses)
    {
        $items = License::with(['company', 'assignments'])->orderByDesc('created_at')->paginate(20);
        return view('master.licenses.index', ['licenses' => $items, 'companies' => Company::orderBy('legal_name')->get(), 'licenseService' => $licenses]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;
        $activeUsers = User::where('company_id', $data['company_id'])
            ->where('is_master', false)
            ->where('active', true)
            ->get();

        if ($activeUsers->count() > (int) $data['max_users']) {
            throw ValidationException::withMessages([
                'max_users' => "La empresa tiene {$activeUsers->count()} usuarios activos. La licencia debe cubrirlos.",
            ]);
        }

        $license = DB::transaction(function () use ($data, $activeUsers, $request): License {
            $license = License::create($data);

            foreach ($activeUsers as $user) {
                LicenseAssignment::create([
                    'license_id' => $license->id,
                    'user_id' => $user->id,
                    'status' => 'active',
                    'activated_at' => $license->starts_at,
                    'expires_at' => $license->ends_at,
                    'assigned_by' => $request->user()->id,
                ]);
            }

            return $license;
        });

        $audit->record($request, 'created', 'licenses', $license, ['company_id' => $license->company_id, 'max_users' => $license->max_users]);
        return back()->with('status', 'Licencia creada correctamente.');
    }

    public function update(Request $request, License $license, LicenseService $licenses, UserProvisioningService $provisioning, AuditService $audit)
    {
        $data = $this->validated($request, $license);
        if ((int) $data['company_id'] !== (int) $license->company_id) {
            throw ValidationException::withMessages(['company_id' => 'Una licencia no puede trasladarse a otra empresa.']);
        }
        $occupied = $licenses->occupiedSeats($license);
        if ((int) $data['max_users'] < $occupied) throw ValidationException::withMessages(['max_users' => "Hay {$occupied} asientos ocupados."]);

        DB::transaction(function () use ($license, $data, $provisioning): void {
            $license->update($data);
            $license->assignments()->where('status', 'active')->update(['expires_at' => $license->ends_at, 'updated_at' => now()]);
            if (in_array($license->status, ['suspended', 'revoked', 'expired'], true)) {
                foreach ($license->assignments()->with('user')->where('status', 'active')->get() as $assignment) {
                    $provisioning->invalidateSessions($assignment->user);
                }
            }
        });
        $audit->record($request, 'updated', 'licenses', $license, ['status' => $license->status, 'max_users' => $license->max_users]);
        return back()->with('status', 'Licencia actualizada correctamente.');
    }

    private function validated(Request $request, ?License $license = null): array
    {
        return $request->validate([
            'company_id' => ['required', 'exists:companies,id'], 'name' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'status' => ['required', Rule::in(['scheduled', 'active', 'suspended', 'expired', 'revoked'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
