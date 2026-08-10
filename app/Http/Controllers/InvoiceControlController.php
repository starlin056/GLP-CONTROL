<?php

namespace App\Http\Controllers;

use App\Models\SaleVoidRequest;
use App\Services\AuditService;
use App\Services\SaleVoidAuthorizationService;
use Illuminate\Http\Request;

class InvoiceControlController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('invoice_control.view'), 403);
        $user = $request->user();
        $isAdministrator = $user->can('invoice_control.authorize');
        $voidRequests = SaleVoidRequest::with(['sale.invoice', 'sale.dispenser', 'requester', 'reviewer'])
            ->where('station_id', $user->station_id)
            ->when(! $isAdministrator, fn ($query) => $query->where('requested_by', $user->id))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('requested_at')
            ->limit(100)
            ->get();

        $stats = [
            'pending' => $voidRequests->where('status', 'pending')->count(),
            'approved' => $voidRequests->where('status', 'approved')->count(),
            'rejected' => $voidRequests->where('status', 'rejected')->count(),
        ];

        return view('invoice-control.index', compact('isAdministrator', 'voidRequests', 'stats'));
    }

    public function approve(Request $request, SaleVoidRequest $authorization, SaleVoidAuthorizationService $service, AuditService $audit)
    {
        $data = $request->validate(['admin_password' => ['required', 'string'], 'review_notes' => ['nullable', 'string', 'max:255']]);
        [$sale, $authorization] = $service->approveFromControl($authorization, $request->user(), $data['admin_password'], $data['review_notes'] ?? null);
        $audit->record($request, 'void_approved', 'sales', $sale, ['authorization_id' => $authorization->id, 'requested_by' => $authorization->requested_by, 'approved_by' => $request->user()->id, 'method' => 'invoice_control']);

        return back()->with('status', "Anulación de {$sale->sale_number} autorizada y ejecutada.");
    }

    public function reject(Request $request, SaleVoidRequest $authorization, SaleVoidAuthorizationService $service, AuditService $audit)
    {
        $data = $request->validate(['admin_password' => ['required', 'string'], 'review_notes' => ['required', 'string', 'min:5', 'max:255']]);
        $authorization = $service->rejectFromControl($authorization, $request->user(), $data['admin_password'], $data['review_notes']);
        $audit->record($request, 'void_rejected', 'sales', $authorization, ['sale_id' => $authorization->sale_id, 'requested_by' => $authorization->requested_by, 'rejected_by' => $request->user()->id]);

        return back()->with('status', 'Solicitud de anulación rechazada y registrada.');
    }

}
