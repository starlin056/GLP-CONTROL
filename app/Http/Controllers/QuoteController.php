<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Dispenser;
use App\Models\Quote;
use App\Models\Station;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\QuoteConversionService;
use App\Services\QuoteWorkflowService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class QuoteController extends Controller
{
    public function index(Request $request, QuoteWorkflowService $workflow)
    {
        $workflow->expireDue($request->user());
        $quotes = Quote::query()
            ->where('company_id', $request->user()->company_id)
            ->where('station_id', $request->user()->station_id)
            ->with('customer')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('quotes.index', ['quotes' => $quotes]);
    }

    public function create(Request $request)
    {
        return view('quotes.form', $this->formData($request->user()));
    }

    public function store(Request $request, QuoteWorkflowService $workflow)
    {
        $quote = $workflow->create($request->user(), $this->validated($request));

        return redirect()->route('quotes.show', $quote)->with('status', 'Borrador de cotización creado.');
    }

    public function show(Request $request, Quote $quote, InvoiceService $invoices)
    {
        $quote->load(['items', 'customer', 'histories.user', 'invoice', 'sale', 'company', 'station']);

        return view('quotes.show', [
            'quote' => $quote,
            'templateSettings' => $invoices->activeTemplateSettings($quote->company),
            'shifts' => CashShift::query()->where('station_id', $request->user()->station_id)->where('status', 'open')->get(),
            'dispensers' => Dispenser::query()->where('station_id', $request->user()->station_id)->where('status', 'available')->get(),
            'operators' => User::query()->where('station_id', $request->user()->station_id)->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function edit(Request $request, Quote $quote)
    {
        abort_unless($quote->status === 'draft', 403);
        $quote->load('items');

        return view('quotes.form', $this->formData($request->user()) + ['quote' => $quote]);
    }

    public function update(Request $request, Quote $quote, QuoteWorkflowService $workflow)
    {
        $workflow->updateDraft($request->user(), $quote, $this->validated($request));

        return redirect()->route('quotes.show', $quote)->with('status', 'Borrador actualizado.');
    }

    public function transition(Request $request, Quote $quote, QuoteWorkflowService $workflow)
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['issued', 'sent', 'approved', 'rejected', 'cancelled'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->authorizeTransition($request->user(), $data['to']);
        $workflow->transition($request->user(), $quote, $data['to'], $data['note'] ?? null);

        return back()->with('status', 'Estado actualizado.');
    }

    public function duplicate(Request $request, Quote $quote, QuoteWorkflowService $workflow)
    {
        $copy = $workflow->duplicate($request->user(), $quote);

        return redirect()->route('quotes.show', $copy)->with('status', 'Cotización duplicada como borrador.');
    }

    public function convert(Request $request, Quote $quote, QuoteConversionService $conversion)
    {
        $data = $request->validate([
            'document_type' => ['required', Rule::in(['E31', 'E32', 'E44', 'E45', 'E46', 'B01', 'B02', 'B14', 'B15'])],
            'cash_shift_id' => ['nullable', 'integer'],
            'dispenser_id' => ['nullable', 'integer'],
            'operator_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', Rule::in(['cash', 'card', 'transfer', 'bonogas', 'cheque'])],
            'amount_received' => ['nullable', 'numeric', 'min:0'],
        ]);
        $conversion->convert($request->user(), $quote, $data);

        return redirect()->route('quotes.show', $quote)->with('status', 'Cotización convertida.');
    }

    public function pdf(Quote $quote, InvoiceService $invoices)
    {
        $quote->load(['items', 'customer', 'company', 'station']);
        $templateSettings = $invoices->activeTemplateSettings($quote->company);
        $html = view('quotes.pdf', [
            'quote' => $quote,
            'templateSettings' => $templateSettings,
            'logoDataUri' => $this->companyLogoDataUri($quote->company->logo_path ?? null),
        ])->render();
        $tempDir = storage_path('app/dompdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('tempDir', $tempDir);
        $options->set('fontDir', $tempDir);
        $options->set('fontCache', $tempDir);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $paper = match ($templateSettings['paper_size']) {
            'LETTER' => 'letter',
            'LASER_80MM' => [0, 0, 226.77, 900],
            default => 'a4',
        };
        $dompdf->setPaper($paper, 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$quote->number.'.pdf"',
        ]);
    }

    private function formData(User $user): array
    {
        $station = Station::query()->whereKey($user->station_id)->first();

        return [
            'customers' => Customer::query()->where('company_id', $user->company_id)->where('active', true)->orderBy('legal_name')->get(),
            'salePrice' => (float) ($station?->sale_price_per_gallon ?? 0),
            'taxRate' => (float) ($station?->sale_tax_rate ?? 0),
        ];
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

    public function conversionContext(Request $request, Quote $quote)
    {
        return [
            'shifts' => CashShift::query()->where('station_id', $request->user()->station_id)->where('status', 'open')->get(),
            'dispensers' => Dispenser::query()->where('station_id', $request->user()->station_id)->where('status', 'available')->get(),
            'operators' => User::query()->where('station_id', $request->user()->station_id)->where('active', true)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'valid_until' => ['nullable', 'date'],
            'payment_terms' => ['required', Rule::in(['cash', 'credit'])],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'conditions' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.catalog_item_id' => ['nullable', 'integer'],
            'items.*.item_type' => ['required', Rule::in(['fuel', 'service', 'product'])],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
    }

    private function authorizeTransition(User $user, string $to): void
    {
        $ability = match ($to) {
            'issued', 'sent' => 'quotes.issue',
            'approved', 'rejected' => 'quotes.approve',
            'cancelled' => 'quotes.cancel',
            default => 'quotes.update',
        };
        abort_unless($user->can($ability), 403);
    }
}
