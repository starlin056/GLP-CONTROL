<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\Dispenser;
use App\Models\Sale;
use App\Services\AuditService;
use App\Services\CashShiftService;
use App\Services\InvoiceService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CashShiftController extends Controller
{
    private const PAYMENT_LABELS = [
        'cash' => 'EFECTIVO',
        'card' => 'TARJETA',
        'bonogas' => 'BONOGAS',
        'transfer' => 'TRANSFERENCIA',
        'cheque' => 'CHEQUE',
    ];

    public function index(Request $request)
    {
        abort_unless($request->user()->can('cash.view'), 403);
        $station = $request->user()->station;
        $dispensers = Dispenser::where('station_id', $station->id)->where('status', 'available')->orderBy('code')->get();
        $isCashier = $request->user()->isCashier();
        $activeQuery = CashShift::with(['opener', 'submitter', 'approver', 'readings.dispenser', 'sales.invoice', 'cashMovements.user'])
            ->where('station_id', $station->id)->whereIn('status', ['open', 'pending_approval']);
        if ($isCashier) $activeQuery->where('opened_by', $request->user()->id);
        $activeShift = $activeQuery->latest('opened_at')->first();
        if ($activeShift) {
            foreach ($activeShift->readings as $reading) {
                $reading->live_registered_gallons = (float) $activeShift->sales
                    ->where('dispenser_id', $reading->dispenser_id)
                    ->where('status', 'completed')->sum('gallons');
            }
        }
        $recentQuery = CashShift::with(['opener', 'approver'])->where('station_id', $station->id);
        if ($isCashier) $recentQuery->where('opened_by', $request->user()->id);
        $recentShifts = $recentQuery->latest('opened_at')->limit(12)->get();
        $todaySales = Sale::where('station_id', $station->id)->whereDate('sold_at', today())->where('status', 'completed');
        if ($isCashier) $todaySales->where('cashier_id', $request->user()->id);
        $todayAggregate = $todaySales
            ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(gallons), 0) as sales_gallons, COALESCE(SUM(total), 0) as sales_total')
            ->first();
        $today = [
            'count' => (int) ($todayAggregate?->sales_count ?? 0),
            'gallons' => (float) ($todayAggregate?->sales_gallons ?? 0),
            'total' => (float) ($todayAggregate?->sales_total ?? 0),
        ];
        $paymentTotals = collect();
        if ($activeShift) {
            $paymentTotals = $activeShift->sales->where('status', 'completed')->groupBy('payment_method')
                ->map(fn ($sales) => round((float) $sales->sum('total'), 2));
        }
        $paymentLabels = self::PAYMENT_LABELS;

        return view('cash.index', compact('station', 'dispensers', 'activeShift', 'recentShifts', 'today', 'paymentTotals', 'paymentLabels'));
    }

    public function show(Request $request, CashShift $shift, InvoiceService $invoiceService)
    {
        abort_unless($request->user()->can('cash.view'), 403);
        $this->assertStation($request, $shift);
        $this->assertShiftAccess($request, $shift);

        return view('cash.show', $this->reportData($request, $shift, $invoiceService));
    }

    public function printReport(Request $request, CashShift $shift, InvoiceService $invoiceService)
    {
        abort_unless($request->user()->can('cash.view'), 403);
        $this->assertStation($request, $shift);
        $this->assertShiftAccess($request, $shift);

        return view('cash.show', array_merge(
            $this->reportData($request, $shift, $invoiceService),
            ['printOnly' => true, 'autoPrint' => true],
        ));
    }

    public function downloadPdf(Request $request, CashShift $shift, InvoiceService $invoiceService)
    {
        abort_unless($request->user()->can('cash.view'), 403);
        $this->assertStation($request, $shift);
        $this->assertShiftAccess($request, $shift);

        $data = $this->reportData($request, $shift, $invoiceService);
        $data['logoDataUri'] = $this->companyLogoDataUri($data['shift']->station->company->logo_path ?? null);
        $data['completedSales'] = $data['completedSales']->values();
        $html = view('cash.pdf', $data)->render();

        $tempDir = storage_path('app/dompdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', [base_path(), storage_path()]);
        $options->set('tempDir', $tempDir);
        $options->set('fontDir', $tempDir);
        $options->set('fontCache', $tempDir);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $paperSize = $data['templateSettings']['paper_size'] ?? 'A4';
        $dompdf->setPaper(
            $paperSize === 'LASER_80MM' ? [0.0, 0.0, 226.77, 1200.0] : strtolower((string) $paperSize),
            'portrait',
        );
        $dompdf->render();

        $filename = 'cierre-'.$shift->shift_number.'.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    private function companyLogoDataUri(?string $logoPath): ?string
    {
        if (! $logoPath || ! str_starts_with($logoPath, 'company/') || ! Storage::disk('local')->exists($logoPath)) {
            return null;
        }

        $absolute = Storage::disk('local')->path($logoPath);
        $mime = @mime_content_type($absolute) ?: 'image/png';
        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($absolute));
    }

    private function reportData(Request $request, CashShift $shift, InvoiceService $invoiceService): array
    {
        $shift->load([
            'station.company', 'opener', 'submitter', 'approver',
            'readings.dispenser', 'sales.invoice.ecfDocument', 'sales.dispenser',
            'sales.operator', 'sales.cashier', 'cashMovements.user',
        ]);

        $completedSales = $shift->sales->where('status', 'completed');
        $voidedSales = $shift->sales->where('status', 'voided');
        if ($request->user()->isCashier()) {
            $completedSales = $completedSales->where('cashier_id', $request->user()->id);
            $voidedSales = $voidedSales->where('cashier_id', $request->user()->id);
        }
        $paymentTotals = $completedSales->groupBy('payment_method')
            ->map(fn ($sales) => round((float) $sales->sum('total'), 2));
        $creditReceipts = $shift->cashMovements->where('type', 'customer_receipt')->sortBy('created_at')->values();
        $creditNets = $creditReceipts->groupBy('payment_method')->map(
            fn ($rows) => round((float) $rows->sum(fn ($row) => $row->direction === 'in' ? (float) $row->amount : -((float) $row->amount)), 2)
        );
        $manualMovements = $shift->cashMovements->whereIn('type', ['income', 'expense']);
        if ($request->user()->isCashier()) $manualMovements = $manualMovements->where('user_id', $request->user()->id);
        $manualIncome = (float) $manualMovements->where('direction', 'in')->sum('amount');
        $manualExpenses = (float) $manualMovements->where('direction', 'out')->sum('amount');
        $cashSales = (float) ($paymentTotals['cash'] ?? 0);
        $calculatedExpected = round((float) $shift->opening_cash + $cashSales + (float) ($creditNets['cash'] ?? 0) + $manualIncome - $manualExpenses, 2);
        $storedExpected = $shift->expected_payment_totals ?? [];
        $storedCounted = $shift->counted_payment_totals ?? [];
        $storedDifferences = $shift->payment_differences ?? [];
        $isLegacyVerifone = array_key_exists('verifone', $storedExpected)
            && ! array_key_exists('card', $storedExpected)
            && ! array_key_exists('bonogas', $storedExpected);
        $paymentLabels = $isLegacyVerifone
            ? ['cash' => 'EFECTIVO', 'verifone' => 'VERIFONE (TARJETA + BONOGAS)', 'transfer' => 'TRANSFERENCIA', 'cheque' => 'CHEQUE']
            : self::PAYMENT_LABELS;
        $expectedPaymentTotals = ['cash' => (float) ($storedExpected['cash'] ?? ($shift->expected_cash ?? $calculatedExpected))];
        $countedPaymentTotals = ['cash' => $storedCounted['cash'] ?? ($shift->counted_cash !== null ? (float) $shift->counted_cash : null)];
        $paymentDifferences = ['cash' => $storedDifferences['cash'] ?? ($shift->cash_difference !== null ? (float) $shift->cash_difference : null)];
        foreach (array_keys($paymentLabels) as $method) {
            if ($method === 'cash') {
                continue;
            }
            $expectedPaymentTotals[$method] = (float) ($storedExpected[$method] ?? (
                $method === 'verifone'
                    ? (float) ($paymentTotals['card'] ?? 0) + (float) ($paymentTotals['bonogas'] ?? 0) + (float) ($creditNets['card'] ?? 0) + (float) ($creditNets['bonogas'] ?? 0)
                    : (float) ($paymentTotals[$method] ?? 0) + (float) ($creditNets[$method] ?? 0)
            ));
            $countedPaymentTotals[$method] = $storedCounted[$method] ?? null;
            $paymentDifferences[$method] = $storedDifferences[$method] ?? null;
        }
        $summary = [
            'sales_count' => $completedSales->count(),
            'voided_count' => $voidedSales->count(),
            'gallons' => (float) $completedSales->sum('gallons'),
            'sales_total' => (float) $completedSales->sum('total'),
            'cash_sales' => $cashSales,
            'manual_income' => $manualIncome,
            'manual_expenses' => $manualExpenses,
            'expected_cash' => $shift->expected_cash !== null ? (float) $shift->expected_cash : $calculatedExpected,
            'expected_reconciliation_total' => $shift->expected_reconciliation_total !== null
                ? (float) $shift->expected_reconciliation_total
                : round(array_sum($expectedPaymentTotals), 2),
            'counted_reconciliation_total' => $shift->counted_reconciliation_total !== null
                ? (float) $shift->counted_reconciliation_total
                : null,
            'reconciliation_difference' => $shift->reconciliation_difference !== null
                ? (float) $shift->reconciliation_difference
                : null,
        ];
        $shiftInvoices = $completedSales->pluck('invoice')->filter();
        $ecfSummary = [
            'total_invoices' => $shiftInvoices->count(),
            'by_type' => $shiftInvoices->groupBy('document_type')->map(fn ($rows) => [
                'count' => $rows->count(),
                'total' => round((float) $rows->sum('total'), 2),
            ])->all(),
            'accepted' => $shiftInvoices->filter(fn ($inv) => in_array($inv->ecfDocument?->status, ['accepted', 'accepted_conditional', 'received'], true))->count(),
            'processing' => $shiftInvoices->filter(fn ($inv) => in_array($inv->ecfDocument?->status, ['pending', 'queued', 'sent', 'processing'], true))->count(),
            'contingency' => $shiftInvoices->filter(fn ($inv) => (bool) $inv->is_contingency || $inv->ecfDocument?->status === 'contingency_connectivity')->count(),
            'errors' => $shiftInvoices->filter(fn ($inv) => in_array($inv->ecfDocument?->status, ['rejected', 'error', 'not_found'], true))->count(),
        ];

        $templateSettings = $invoiceService->activeTemplateSettings($shift->station->company);

        return compact('shift', 'completedSales', 'voidedSales', 'paymentTotals', 'manualMovements', 'creditReceipts', 'summary', 'ecfSummary', 'templateSettings', 'paymentLabels', 'expectedPaymentTotals', 'countedPaymentTotals', 'paymentDifferences');
    }

    public function open(Request $request, CashShiftService $service, AuditService $audit)
    {
        abort_unless($request->user()->can('cash.open'), 403);
        $data = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'opening_notes' => ['nullable', 'string', 'max:1000'],
            'readings' => ['required', 'array'],
            'readings.*' => ['required', 'numeric', 'min:0', 'max:999999999999.9999'],
        ]);
        $shift = $service->open($request->user()->station, $request->user(), $data);
        $audit->record($request, 'opened', 'cash', $shift, ['shift_number' => $shift->shift_number, 'opening_cash' => $shift->opening_cash]);

        return back()->with('status', "Turno {$shift->shift_number} abierto. Ya puede registrar ventas.");
    }

    public function movement(Request $request, CashShift $shift, CashShiftService $service, AuditService $audit)
    {
        abort_unless($request->user()->can('cash.movement_create'), 403);
        $this->assertStation($request, $shift);
        $this->assertShiftAccess($request, $shift);
        $data = $request->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'description' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $movement = $service->addManualMovement($shift, $request->user(), $data);
        $audit->record($request, 'manual_movement', 'cash', $movement, $movement->only(['type', 'direction', 'amount', 'description']));

        return back()->with('status', 'Movimiento de caja registrado y auditado.');
    }

    public function submitClose(Request $request, CashShift $shift, CashShiftService $service, AuditService $audit)
    {
        abort_unless($request->user()->can('cash.close'), 403);
        $this->assertStation($request, $shift);
        $this->assertShiftAccess($request, $shift);
        $data = $request->validate([
            'counted_payments' => ['nullable', 'array'],
            'counted_payments.*' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'meter_reset' => ['nullable', 'boolean'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
            'readings' => ['required', 'array'],
            'readings.*' => ['required', 'numeric', 'min:0', 'max:999999999999.9999'],
        ]);
        $closed = $service->submitClose($shift, $request->user(), $data);
        $audit->record($request, 'close_submitted', 'cash', $closed, [
            'expected_payment_totals' => $closed->expected_payment_totals,
            'counted_payment_totals' => $closed->counted_payment_totals,
            'payment_differences' => $closed->payment_differences,
            'reconciliation_difference' => $closed->reconciliation_difference,
            'meter_reset_authorized' => (bool) ($data['meter_reset'] ?? false),
        ]);

        return back()->with('status', 'Cuadre enviado. El administrador debe revisar y aprobar el cierre definitivo.');
    }

    public function approve(Request $request, CashShift $shift, CashShiftService $service, AuditService $audit)
    {
        abort_unless($request->user()->can('cash.approve'), 403);
        $this->assertShiftAccess($request, $shift);
        $isSelfApproval = (int) $shift->opened_by === (int) $request->user()->id
            || (int) $shift->submitted_by === (int) $request->user()->id;

        if ($isSelfApproval) {
            abort_unless($request->user()->is_master || in_array($request->user()->roleSlug(), ['owner', 'admin'], true), 403);
            $request->validate(['admin_password' => ['required', 'string', 'max:255']]);
            if (! Hash::check((string) $request->admin_password, $request->user()->password)) {
                throw ValidationException::withMessages(['admin_password' => 'La contraseña administrativa es incorrecta.']);
            }

            $shift->loadMissing('readings');
            $hasMoneyDifference = abs((float) ($shift->reconciliation_difference ?? $shift->cash_difference)) > 0.01;
            $hasGallonsDifference = $shift->readings->contains(fn ($reading) => abs((float) $reading->difference_gallons) > 0.01);
            if ($hasMoneyDifference || $hasGallonsDifference) {
                throw ValidationException::withMessages([
                    'shift' => 'Un turno con diferencias de dinero o galones requiere aprobación de otro administrador.',
                ]);
            }
        }

        $closed = $service->approveClose($shift, $request->user(), $isSelfApproval);
        $audit->record($request, $isSelfApproval ? 'close_self_approved' : 'close_approved', 'cash', $closed, [
            'difference' => $closed->reconciliation_difference ?? $closed->cash_difference,
            'authorization_method' => $isSelfApproval ? 'current_password' : 'segregated_approval',
        ]);

        return back()->with('status', "Turno {$closed->shift_number} cerrado y aprobado definitivamente.");
    }

    private function assertStation(Request $request, CashShift $shift): void { abort_unless($shift->station_id === $request->user()->station_id, 404); }
    private function assertShiftAccess(Request $request, CashShift $shift): void
    {
        $this->assertStation($request, $shift);
        if ($request->user()->isCashier()) abort_unless((int) $shift->opened_by === (int) $request->user()->id, 404);
    }
}
