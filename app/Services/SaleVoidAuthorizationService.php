<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\Sale;
use App\Models\SaleVoidRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SaleVoidAuthorizationService
{
    public function __construct(private readonly SalesService $salesService) {}

    public function request(Sale $sale, User $requester, string $reason): SaleVoidRequest
    {
        return DB::transaction(function () use ($sale, $requester, $reason) {
            $sale = Sale::whereKey($sale->id)->where('station_id', $requester->station_id)->lockForUpdate()->firstOrFail();
            $this->assertVoidable($sale);
            if (SaleVoidRequest::where('sale_id', $sale->id)->where('status', 'pending')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['void_reason' => 'Esta factura ya tiene una solicitud pendiente de autorización.']);
            }

            return SaleVoidRequest::create([
                'sale_id' => $sale->id,
                'station_id' => $sale->station_id,
                'requested_by' => $requester->id,
                'status' => 'pending',
                'reason' => $reason,
                'requested_at' => now(),
            ]);
        });
    }

    public function authorizeWithCredentials(Sale $sale, User $requester, array $credentials): array
    {
        $approver = $this->resolveApprover($requester, $credentials['admin_email'] ?? null);
        if (! $approver || ! Hash::check((string) $credentials['admin_password'], $approver->password)) {
            throw ValidationException::withMessages(['admin_password' => 'Las credenciales administrativas no son válidas.']);
        }

        if ($approver->is($requester)) {
            throw ValidationException::withMessages([
                'admin_email' => 'La anulación debe ser autorizada por otro usuario privilegiado.',
            ]);
        }

        return DB::transaction(function () use ($sale, $requester, $approver, $credentials) {
            $pending = SaleVoidRequest::where('sale_id', $sale->id)->where('status', 'pending')->lockForUpdate()->first();
            if ($pending && (int) $pending->requested_by === (int) $approver->id) {
                throw ValidationException::withMessages([
                    'admin_email' => 'No puede aprobar su propia solicitud de anulación.',
                ]);
            }
            $voided = $this->salesService->void($sale, $approver, $credentials['void_reason']);
            if ($pending) {
                $pending->update([
                    'reviewed_by' => $approver->id,
                    'status' => 'approved',
                    'authorization_method' => 'credentials',
                    'review_notes' => 'Autorización presencial con credenciales administrativas.',
                    'reviewed_at' => now(),
                ]);
                $authorization = $pending;
            } else {
                $authorization = SaleVoidRequest::create([
                    'sale_id' => $voided->id,
                    'station_id' => $voided->station_id,
                    'requested_by' => $requester->id,
                    'reviewed_by' => $approver->id,
                    'status' => 'approved',
                    'authorization_method' => 'credentials',
                    'reason' => $credentials['void_reason'],
                    'review_notes' => 'Autorización presencial con credenciales administrativas.',
                    'requested_at' => now(),
                    'reviewed_at' => now(),
                ]);
            }

            return [$voided, $authorization->fresh(['requester', 'reviewer']), $approver];
        });
    }

    public function approveFromControl(SaleVoidRequest $authorization, User $approver, string $password, ?string $notes = null): array
    {
        $this->assertAdministrator($approver);
        if (! Hash::check($password, $approver->password)) {
            throw ValidationException::withMessages(['admin_password' => 'La contraseña administrativa no es válida.']);
        }

        return DB::transaction(function () use ($authorization, $approver, $notes) {
            $authorization = SaleVoidRequest::whereKey($authorization->id)->where('station_id', $approver->station_id)->lockForUpdate()->firstOrFail();
            if ($authorization->status !== 'pending') {
                throw ValidationException::withMessages(['authorization' => 'La solicitud ya fue revisada.']);
            }
            if ((int) $authorization->requested_by === (int) $approver->id) {
                throw ValidationException::withMessages([
                    'authorization' => 'No puede aprobar su propia solicitud de anulación.',
                ]);
            }
            $voided = $this->salesService->void($authorization->sale, $approver, $authorization->reason);
            $authorization->update([
                'reviewed_by' => $approver->id,
                'status' => 'approved',
                'authorization_method' => 'invoice_control',
                'review_notes' => $notes ?: 'Aprobada desde Control de facturas.',
                'reviewed_at' => now(),
            ]);

            return [$voided, $authorization->fresh(['requester', 'reviewer'])];
        });
    }

    public function rejectFromControl(SaleVoidRequest $authorization, User $approver, string $password, string $notes): SaleVoidRequest
    {
        $this->assertAdministrator($approver);
        if (! Hash::check($password, $approver->password)) {
            throw ValidationException::withMessages(['admin_password' => 'La contraseña administrativa no es válida.']);
        }

        return DB::transaction(function () use ($authorization, $approver, $notes) {
            $authorization = SaleVoidRequest::whereKey($authorization->id)->where('station_id', $approver->station_id)->lockForUpdate()->firstOrFail();
            if ($authorization->status !== 'pending') {
                throw ValidationException::withMessages(['authorization' => 'La solicitud ya fue revisada.']);
            }
            $authorization->update([
                'reviewed_by' => $approver->id,
                'status' => 'rejected',
                'authorization_method' => 'invoice_control',
                'review_notes' => $notes,
                'reviewed_at' => now(),
            ]);

            return $authorization->fresh(['requester', 'reviewer']);
        });
    }

    private function resolveApprover(User $requester, ?string $email): ?User
    {
        if ($requester->can('sales.void_authorize') && blank($email)) {
            return User::whereKey($requester->id)->where('active', true)->first();
        }

        return User::where('company_id', $requester->company_id)
            ->where('station_id', $requester->station_id)
            ->whereRaw('LOWER(email) = ?', [strtolower(trim((string) $email))])
            ->where('active', true)->get()
            ->first(fn (User $user) => $user->can('sales.void_authorize'));
    }

    private function assertAdministrator(User $user): void
    {
        abort_unless($user->active && $user->can('sales.void_authorize'), 403);
    }

    private function assertVoidable(Sale $sale): void
    {
        if ($sale->status !== 'completed') {
            throw ValidationException::withMessages(['void_reason' => 'La venta ya no está disponible para anulación.']);
        }
        if (CashShift::whereKey($sale->cash_shift_id)->value('status') !== 'open') {
            throw ValidationException::withMessages(['void_reason' => 'No se puede solicitar una anulación después de enviar el turno a cierre.']);
        }
    }
}
