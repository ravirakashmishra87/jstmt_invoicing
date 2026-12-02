<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PreparesDocumentLines;
use App\Models\BankAccount;
use App\Models\CommissionInvoice;
use App\Models\CompanyProfile;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\State;
use App\Models\Supplier;
use App\Services\AmountInWords;
use App\Services\DocumentNumberService;
use App\Services\TaxCalculationService;
use App\Support\UpiPaymentQr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class CommissionInvoiceController extends Controller
{
    use PreparesDocumentLines;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $commissionInvoices = CommissionInvoice::query()
            ->with('supplier')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('commission_invoice_number', 'like', "%{$search}%")
                        ->orWhere('vendor_name', 'like', "%{$search}%")
                        ->orWhere('vendor_gstin', 'like', "%{$search}%")
                        ->orWhere('sale_reference', 'like', "%{$search}%")
                        ->orWhere('customer_name_on_sale', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('invoice_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('commission-invoices.index', compact('commissionInvoices', 'search', 'status'));
    }

    public function create(): View
    {
        return view('commission-invoices.create', array_merge($this->lookups(), [
            'commissionInvoice' => null,
        ]));
    }

    public function store(Request $request, TaxCalculationService $tax): RedirectResponse
    {
        $document = $this->persist($request, $tax, null);

        return redirect()
            ->route('commission-invoices.show', $document)
            ->with('success', 'Draft commission invoice saved. Issue it to lock the CI number.');
    }

    public function show(CommissionInvoice $commissionInvoice): View
    {
        $commissionInvoice->load(['items.product', 'taxSummary', 'supplier', 'sourceInvoice']);

        return view('commission-invoices.show', compact('commissionInvoice'));
    }

    public function edit(CommissionInvoice $commissionInvoice): View|RedirectResponse
    {
        if (! $commissionInvoice->isEditable()) {
            return redirect()
                ->route('commission-invoices.show', $commissionInvoice)
                ->with('error', 'Only draft commission invoices can be edited.');
        }

        $commissionInvoice->load(['items', 'sourceInvoice']);

        return view('commission-invoices.create', array_merge($this->lookups(), [
            'commissionInvoice' => $commissionInvoice,
        ]));
    }

    public function update(Request $request, CommissionInvoice $commissionInvoice, TaxCalculationService $tax): RedirectResponse
    {
        if (! $commissionInvoice->isEditable()) {
            return redirect()
                ->route('commission-invoices.show', $commissionInvoice)
                ->with('error', 'Only draft commission invoices can be edited.');
        }

        $document = $this->persist($request, $tax, $commissionInvoice);

        return redirect()
            ->route('commission-invoices.show', $document)
            ->with('success', 'Commission invoice updated.');
    }

    public function issue(CommissionInvoice $commissionInvoice, DocumentNumberService $numbers): RedirectResponse
    {
        if ($commissionInvoice->status !== 'draft') {
            return back()->with('error', 'Only draft commission invoices can be issued.');
        }

        DB::transaction(function () use ($commissionInvoice, $numbers) {
            $locked = CommissionInvoice::query()->lockForUpdate()->findOrFail($commissionInvoice->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Only draft commission invoices can be issued.',
                ]);
            }

            if (str_starts_with($locked->commission_invoice_number, 'DRAFT')) {
                $locked->commission_invoice_number = $numbers->next('commission_invoice');
            }

            $locked->status = 'issued';
            $locked->issued_at = now();
            $locked->updated_by = auth()->id();
            $locked->save();
        });

        return redirect()
            ->route('commission-invoices.show', $commissionInvoice->fresh())
            ->with('success', 'Commission invoice issued. Number is locked. No stock movement was made.');
    }

    public function cancel(CommissionInvoice $commissionInvoice): RedirectResponse
    {
        if ($commissionInvoice->status === 'cancelled') {
            return back()->with('error', 'This commission invoice is already cancelled.');
        }

        $commissionInvoice->update([
            'status' => 'cancelled',
            'updated_by' => auth()->id(),
        ]);

        return redirect()
            ->route('commission-invoices.show', $commissionInvoice)
            ->with('success', 'Commission invoice cancelled.');
    }

    public function pdf(CommissionInvoice $commissionInvoice): Response
    {
        $commissionInvoice->load(['items', 'taxSummary', 'supplier']);
        $company = CompanyProfile::query()->with('state')->first();
        $bank = BankAccount::query()->where('is_default', true)->first()
            ?? BankAccount::query()->where('is_active', true)->first();
        $upiQr = UpiPaymentQr::pngDataUri(
            $bank,
            (float) $commissionInvoice->grand_total,
            (string) $commissionInvoice->commission_invoice_number,
        );

        $pdf = Pdf::loadView('pdf.commission-invoice', [
            'commissionInvoice' => $commissionInvoice,
            'company' => $company,
            'bank' => $bank,
            'upiQr' => $upiQr,
        ])->setPaper('a4');

        $filename = preg_replace('/[\/\\\\]+/', '-', $commissionInvoice->commission_invoice_number).'.pdf';

        return $pdf->stream($filename);
    }

    private function persist(Request $request, TaxCalculationService $tax, ?CommissionInvoice $document): CommissionInvoice
    {
        $data = $request->validate($this->rules());

        return DB::transaction(function () use ($data, $tax, $document) {
            $supplier = Supplier::query()->with(['addresses.state'])->findOrFail($data['supplier_id']);
            $context = $this->supplierContext($supplier, $data['place_of_supply_code'] ?? null);

            if (($context['pos_code'] ?? '') === '') {
                throw ValidationException::withMessages([
                    'place_of_supply_code' => 'Select place of supply (vendor state).',
                ]);
            }

            $saleAmount = round((float) $data['sale_amount'], 2);
            $commissionPercent = round((float) $data['commission_percent'], 4);
            $commissionAmount = round($saleAmount * $commissionPercent / 100, 2);

            if ($commissionAmount <= 0) {
                throw ValidationException::withMessages([
                    'commission_percent' => 'Commission amount must be greater than zero.',
                ]);
            }

            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '') {
                $description = 'Sales commission';
            }

            $hsn = trim((string) ($data['hsn_sac'] ?? ''));
            if ($hsn === '') {
                $hsn = '998599';
            }

            $taxRate = (float) ($data['tax_rate'] ?? 18);
            $productId = $data['product_id'] ?? null;
            $product = $productId ? Product::with(['hsnSac', 'taxRate', 'uom'])->find($productId) : null;

            if ($product) {
                if (($data['tax_rate'] ?? null) === null || $data['tax_rate'] === '') {
                    $taxRate = (float) ($product->taxRate?->rate ?? $taxRate);
                }
                if (($data['hsn_sac'] ?? null) === null || trim((string) $data['hsn_sac']) === '') {
                    $hsn = $product->hsnSac?->code ?: $hsn;
                }
                if ($description === 'Sales commission' && filled($product->name)) {
                    $description = $product->name;
                }
            }

            $sellerState = $this->sellerStateCode();
            $interState = strtoupper($sellerState) !== strtoupper((string) $context['pos_code']);

            $prepared = $this->prepareLines([[
                'product_id' => $product?->id,
                'description' => $description,
                'quantity' => 1,
                'uom' => $product?->uom?->code ?: 'NOS',
                'rate' => $commissionAmount,
                'discount_percent' => 0,
                'tax_rate' => $taxRate,
            ]], [], $tax, $interState);

            $prepared['items'][0]['is_service'] = true;
            $prepared['items'][0]['hsn_sac'] = $hsn;
            $prepared['tax_lines'][0]['hsn_sac'] = $hsn;

            $totals = $tax->calculate(
                $prepared['tax_lines'],
                $sellerState,
                (string) $context['pos_code'],
                $this->roundOffRule()
            );

            $sourceInvoice = null;
            if (! empty($data['source_invoice_id'])) {
                $sourceInvoice = Invoice::query()->find($data['source_invoice_id']);
            }

            $fy = FinancialYear::query()
                ->whereDate('start_date', '<=', $data['invoice_date'])
                ->whereDate('end_date', '>=', $data['invoice_date'])
                ->first();

            $attributes = [
                'invoice_date' => $data['invoice_date'],
                'financial_year_id' => $fy?->id,
                'supplier_id' => $supplier->id,
                'source_invoice_id' => $sourceInvoice?->id,
                'vendor_name' => $supplier->trade_name ?: $supplier->legal_name,
                'vendor_address' => $context['billing_address'],
                'vendor_gstin' => $supplier->gstin,
                'vendor_state' => $context['billing_state'],
                'vendor_state_code' => $context['billing_state_code'],
                'vendor_contact' => $supplier->mobile ?: $supplier->email,
                'place_of_supply' => $context['pos_name'],
                'place_of_supply_code' => $context['pos_code'],
                'tax_type' => $totals['tax_type'],
                'sale_reference' => $data['sale_reference'] ?? ($sourceInvoice?->invoice_number),
                'customer_name_on_sale' => $data['customer_name_on_sale'] ?? ($sourceInvoice?->buyer_name),
                'sale_amount' => $saleAmount,
                'commission_percent' => $commissionPercent,
                'commission_amount' => $commissionAmount,
                'subtotal' => $prepared['gross_total'],
                'discount_amount' => $prepared['discount_total'],
                'taxable_amount' => $totals['taxable_amount'],
                'cgst_amount' => $totals['cgst_amount'],
                'sgst_amount' => $totals['sgst_amount'],
                'igst_amount' => $totals['igst_amount'],
                'round_off' => $totals['round_off'],
                'grand_total' => $totals['grand_total'],
                'amount_in_words' => AmountInWords::convert($totals['grand_total']),
                'tax_amount_in_words' => AmountInWords::taxAmount($totals['tax_amount']),
                'supply_type' => $supplier->gstin ? 'B2B' : 'B2C',
                'notes' => $data['notes'] ?? null,
                'updated_by' => auth()->id(),
            ];

            if ($document) {
                $document->update($attributes);
            } else {
                $document = CommissionInvoice::create([
                    ...$attributes,
                    'commission_invoice_number' => 'DRAFT-'.strtoupper(substr(uniqid(), -6)),
                    'status' => 'draft',
                    'created_by' => auth()->id(),
                ]);
            }

            $document->items()->delete();
            $document->taxSummary()->delete();

            foreach ($prepared['items'] as $index => $item) {
                $document->items()->create([
                    'sr_no' => $index + 1,
                    'product_id' => $item['product_id'],
                    'item_code' => $item['item_code'] ?? null,
                    'product_name' => $item['product_name'] ?? $description,
                    'description' => $item['description'],
                    'hsn_sac' => $item['hsn_sac'] ?: $hsn,
                    'quantity' => $item['quantity'],
                    'uom' => $item['uom'] ?: 'NOS',
                    'rate' => $item['rate'],
                    'discount_percent' => $item['discount_percent'],
                    'discount_amount' => $item['discount_amount'],
                    'amount' => $item['amount'],
                    'tax_rate' => $item['tax_rate'],
                    'cgst_rate' => $item['cgst_rate'],
                    'sgst_rate' => $item['sgst_rate'],
                    'igst_rate' => $item['igst_rate'],
                    'cgst_amount' => $item['cgst_amount'],
                    'sgst_amount' => $item['sgst_amount'],
                    'igst_amount' => $item['igst_amount'],
                    'tax_amount' => $item['tax_amount'],
                    'is_service' => true,
                ]);
            }

            foreach ($totals['hsn_summary'] as $row) {
                $document->taxSummary()->create($row);
            }

            return $document->fresh(['items', 'taxSummary']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'invoice_date' => ['required', 'date'],
            'place_of_supply_code' => ['required', 'exists:states,code'],
            'source_invoice_id' => ['nullable', 'exists:invoices,id'],
            'sale_reference' => ['nullable', 'string', 'max:255'],
            'customer_name_on_sale' => ['nullable', 'string', 'max:255'],
            'sale_amount' => ['required', 'numeric', 'min:0.01'],
            'commission_percent' => ['required', 'numeric', 'min:0.0001', 'max:100'],
            'description' => ['nullable', 'string'],
            'hsn_sac' => ['nullable', 'string', 'max:20'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'product_id' => ['nullable', 'exists:products,id'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lookups(): array
    {
        return [
            'suppliers' => Supplier::query()
                ->where('is_active', true)
                ->with('addresses')
                ->orderBy('legal_name')
                ->get(),
            'states' => State::query()->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()
                ->where('is_active', true)
                ->where('product_type', 'service')
                ->with(['taxRate', 'hsnSac', 'uom'])
                ->orderBy('name')
                ->get(),
            'sourceInvoices' => Invoice::query()
                ->whereIn('status', ['issued', 'partially_paid', 'paid'])
                ->latest('invoice_date')
                ->latest('id')
                ->limit(100)
                ->get(['id', 'invoice_number', 'invoice_date', 'buyer_name', 'grand_total', 'status']),
        ];
    }
}
