<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Receivable;
use App\Services\ReceivableReportService;
use App\Services\ReceivableService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReceivableController extends Controller
{
    public function index(Request $request, ReceivableReportService $reports)
    {
        $from = Carbon::parse($request->input('from', now()->startOfMonth()->toDateString()))->startOfDay();
        $to = Carbon::parse($request->input('to', now()->toDateString()))->endOfDay();
        $portfolio = $reports->portfolio($request->user(), $request->integer('station_id') ?: null);

        return view('receivables.index', [
            'portfolio' => $portfolio,
            'collections' => $reports->collections($request->user(), $from, $to, $request->integer('station_id') ?: null),
            'customers' => Customer::query()->where('company_id', $request->user()->company_id)->where('active', true)->orderBy('legal_name')->get(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);
    }

    public function collect(Request $request, ReceivableService $receivables)
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'transfer', 'bonogas', 'cheque'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'allow_advance' => ['nullable', 'boolean'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.receivable_id' => ['required', 'integer'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0'],
        ]);
        $customer = Customer::query()->whereKey($data['customer_id'])->where('company_id', $request->user()->company_id)->firstOrFail();
        $receipt = $receivables->collect(
            $request->user(),
            $customer,
            number_format((float) $data['amount'], 2, '.', ''),
            $data['payment_method'],
            $data['allocations'],
            $data['idempotency_key'],
            $request->boolean('allow_advance'),
            $data['reference'] ?? null,
        );
        $documents = $receipt->allocations
            ->map(function ($allocation): string {
                $invoice = $allocation->receivable?->invoice;
                $ncf = $invoice?->ncf ?: 'sin comprobante';
                $sale = $invoice?->sale?->sale_number;

                return $sale ? $ncf.' · '.$sale : $ncf;
            })
            ->unique()
            ->implode(', ');

        return back()->with('status', 'Cobro '.$receipt->number.' aplicado a la factura a crédito '.$documents.'.');
    }

    public function reverse(Request $request, CustomerReceipt $receipt, ReceivableService $receivables)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $receivables->reverse($request->user(), $receipt, $data['reason']);

        return back()->with('status', 'Recibo reversado.');
    }

    public function export(Request $request, ReceivableReportService $reports)
    {
        $portfolio = $reports->portfolio($request->user());
        $lines = ["cliente,comprobante,vencimiento,saldo,estado"];
        foreach ($portfolio['open'] as $row) {
            $receivable = $row['receivable'];
            $lines[] = implode(',', [
                '"'.str_replace('"', '""', (string) $receivable->customer?->legal_name).'"',
                $receivable->invoice?->ncf,
                $receivable->due_at?->toDateString(),
                $row['balance'],
                $receivable->status,
            ]);
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="cuentas-por-cobrar.csv"',
        ]);
    }

    public function show(Receivable $receivable, ReceivableService $receivables)
    {
        $receivable->load(['customer', 'invoice.sale', 'movements', 'allocations.receipt']);

        return view('receivables.show', [
            'receivable' => $receivable,
            'balance' => $receivables->balance($receivable),
        ]);
    }
}
