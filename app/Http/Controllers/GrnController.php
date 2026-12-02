<?php

namespace App\Http\Controllers;

use App\Models\FinancialYear;
use App\Models\Grn;
use App\Models\GrnItem;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\DocumentNumberService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class GrnController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $grns = Grn::query()
            ->with(['supplier', 'warehouse'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('grn_number', 'like', "%{$search}%")
                        ->orWhere('supplier_invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', function ($supplier) use ($search) {
                            $supplier->where('legal_name', 'like', "%{$search}%")
                                ->orWhere('trade_name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('grn_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('grns.index', compact('grns', 'search', 'status'));
    }

    public function create(): View
    {
        return view('grns.create', array_merge($this->lookups(), [
            'grn' => null,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $document = $this->persist($request, null);

        return redirect()
            ->route('grns.show', $document)
            ->with('success', 'Draft stock inward saved. Issue it to post stock and lock the GRN number.');
    }

    public function show(Grn $grn): View
    {
        $grn->load(['items.product', 'items.serials', 'supplier', 'warehouse']);

        return view('grns.show', compact('grn'));
    }

    public function edit(Grn $grn): View|RedirectResponse
    {
        if (! $grn->isEditable()) {
            return redirect()
                ->route('grns.show', $grn)
                ->with('error', 'Only draft stock inwards can be edited.');
        }

        $grn->load(['items.serials']);

        return view('grns.create', array_merge($this->lookups(), [
            'grn' => $grn,
        ]));
    }

    public function update(Request $request, Grn $grn): RedirectResponse
    {
        if (! $grn->isEditable()) {
            return redirect()
                ->route('grns.show', $grn)
                ->with('error', 'Only draft stock inwards can be edited.');
        }

        $document = $this->persist($request, $grn);

        return redirect()
            ->route('grns.show', $document)
            ->with('success', 'Stock inward updated.');
    }

    public function issue(Grn $grn, DocumentNumberService $numbers, StockService $stock): RedirectResponse
    {
        if ($grn->status !== 'draft') {
            return back()->with('error', 'Only draft stock inwards can be issued.');
        }

        try {
            DB::transaction(function () use ($grn, $numbers, $stock) {
                $locked = Grn::query()->lockForUpdate()->with(['items.product', 'items.serials'])->findOrFail($grn->id);

                if ($locked->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'status' => 'Only draft stock inwards can be issued.',
                    ]);
                }

                if ($locked->items->isEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => 'Add at least one product line before issuing.',
                    ]);
                }

                if (str_starts_with($locked->grn_number, 'DRAFT')) {
                    $locked->grn_number = $numbers->next('grn');
                }

                foreach ($locked->items as $item) {
                    $product = $item->product;
                    if (! $product) {
                        throw ValidationException::withMessages([
                            'items' => 'A line references a missing product.',
                        ]);
                    }

                    $unitCost = (float) $item->unit_cost;
                    $remarks = $item->remarks ?: 'GRN '.$locked->grn_number;

                    if ((float) $item->quantity <= 0) {
                        throw ValidationException::withMessages([
                            'items' => $item->label().' quantity must be greater than zero.',
                        ]);
                    }

                    // Serial matching is optional for now: post by quantity when no serials are entered.
                    $serials = $item->serials
                        ->pluck('serial_number')
                        ->map(fn ($s) => trim((string) $s))
                        ->filter()
                        ->unique()
                        ->values();

                    if ($serials->isNotEmpty()) {
                        foreach ($serials as $serialNumber) {
                            $exists = ProductSerial::query()
                                ->where('product_id', $product->id)
                                ->where('serial_number', $serialNumber)
                                ->exists();

                            if ($exists) {
                                throw ValidationException::withMessages([
                                    'items' => 'Serial '.$serialNumber.' already exists for '.$item->label().'.',
                                ]);
                            }

                            $stock->stockIn(
                                $product->id,
                                1,
                                'grn',
                                $locked->id,
                                $locked->grn_number,
                                $serialNumber,
                                $unitCost,
                                (int) $locked->warehouse_id,
                                $remarks,
                                auth()->id(),
                                $locked->grn_number,
                            );
                        }

                        $remainder = (float) $item->quantity - $serials->count();
                        if ($remainder > 0.0001) {
                            $stock->stockIn(
                                $product->id,
                                $remainder,
                                'grn',
                                $locked->id,
                                $locked->grn_number,
                                null,
                                $unitCost,
                                (int) $locked->warehouse_id,
                                $remarks,
                                auth()->id(),
                                $locked->grn_number,
                            );
                        }
                    } else {
                        $stock->stockIn(
                            $product->id,
                            (float) $item->quantity,
                            'grn',
                            $locked->id,
                            $locked->grn_number,
                            null,
                            $unitCost,
                            (int) $locked->warehouse_id,
                            $remarks,
                            auth()->id(),
                            $locked->grn_number,
                        );
                    }
                }

                $locked->status = 'issued';
                $locked->issued_at = now();
                $locked->updated_by = auth()->id();
                $locked->save();
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('grns.show', $grn->fresh())
            ->with('success', 'Stock inward issued. Stock and GRN number are locked.');
    }

    public function cancel(Grn $grn, StockService $stock): RedirectResponse
    {
        if ($grn->status === 'cancelled') {
            return back()->with('error', 'This stock inward is already cancelled.');
        }

        if ($grn->status === 'draft') {
            $grn->update([
                'status' => 'cancelled',
                'updated_by' => auth()->id(),
            ]);

            return redirect()
                ->route('grns.show', $grn)
                ->with('success', 'Draft stock inward cancelled.');
        }

        if ($grn->status !== 'issued') {
            return back()->with('error', 'Only issued or draft stock inwards can be cancelled.');
        }

        try {
            DB::transaction(function () use ($grn, $stock) {
                $locked = Grn::query()->lockForUpdate()->findOrFail($grn->id);

                if ($locked->status !== 'issued') {
                    throw new RuntimeException('Only issued stock inwards can reverse stock on cancel.');
                }

                $soldSerial = ProductSerial::query()
                    ->where('grn_reference', $locked->grn_number)
                    ->where('status', 'sold')
                    ->exists();

                if ($soldSerial) {
                    throw new RuntimeException('Cannot cancel: one or more serials from this GRN have already been sold.');
                }

                $stock->reverseDocument('grn', $locked->id, auth()->id());

                ProductSerial::query()
                    ->where('grn_reference', $locked->grn_number)
                    ->whereIn('status', ['in_stock', 'scrapped'])
                    ->update(['status' => 'scrapped']);

                $locked->status = 'cancelled';
                $locked->updated_by = auth()->id();
                $locked->save();
            });
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('grns.show', $grn->fresh())
            ->with('success', 'Stock inward cancelled and stock reversed.');
    }

    private function persist(Request $request, ?Grn $document): Grn
    {
        $data = $request->validate($this->rules());

        return DB::transaction(function () use ($data, $document) {
            $lines = $this->normalizedLines($data['items'] ?? []);
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Add at least one product line.',
                ]);
            }

            $subtotal = round($lines->sum(fn (array $line) => $line['amount']), 2);
            $fyId = FinancialYear::query()->where('is_current', true)->value('id');

            $payload = [
                'grn_date' => $data['grn_date'],
                'financial_year_id' => $fyId,
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'supplier_invoice_date' => $data['supplier_invoice_date'] ?? null,
                'subtotal' => $subtotal,
                'notes' => $data['notes'] ?? null,
                'updated_by' => auth()->id(),
            ];

            if ($document) {
                $document->update($payload);
                $document->items()->each(function (GrnItem $item) {
                    $item->serials()->delete();
                });
                $document->items()->delete();
            } else {
                $document = Grn::create(array_merge($payload, [
                    'grn_number' => 'DRAFT-'.strtoupper(substr(uniqid(), -6)),
                    'status' => 'draft',
                    'created_by' => auth()->id(),
                ]));
            }

            foreach ($lines as $index => $line) {
                $item = $document->items()->create([
                    'sr_no' => $index + 1,
                    'product_id' => $line['product_id'],
                    'product_name' => $line['product_name'],
                    'sku' => $line['sku'],
                    'uom' => $line['uom'],
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'amount' => $line['amount'],
                    'remarks' => $line['remarks'],
                ]);

                foreach ($line['serials'] as $serialNumber) {
                    $item->serials()->create(['serial_number' => $serialNumber]);
                }
            }

            return $document->fresh(['items.serials']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'grn_date' => ['required', 'date'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:100'],
            'supplier_invoice_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.remarks' => ['nullable', 'string', 'max:255'],
            'items.*.serial_numbers' => ['nullable', 'string'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return Collection<int, array{product_id: int, product_name: string, sku: string|null, uom: string|null, quantity: float, unit_cost: float, amount: float, remarks: string|null, serials: list<string>}>
     */
    private function normalizedLines(array $rawItems): Collection
    {
        $products = Product::query()
            ->with('uom')
            ->whereIn('id', collect($rawItems)->pluck('product_id')->filter()->all())
            ->get()
            ->keyBy('id');

        return collect($rawItems)
            ->values()
            ->map(function (array $row, int $index) use ($products) {
                $product = $products->get((int) ($row['product_id'] ?? 0));
                if (! $product || $product->product_type === 'service') {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'Select a goods product for each line.',
                    ]);
                }

                $quantity = round((float) ($row['quantity'] ?? 0), 4);
                $unitCost = round((float) ($row['unit_cost'] ?? $product->purchase_price), 4);
                $serials = collect(preg_split('/\r\n|\r|\n/', (string) ($row['serial_numbers'] ?? '')))
                    ->map(fn ($line) => trim($line))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                return [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'uom' => $product->uom->code ?? $product->uom->name ?? null,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'amount' => round($quantity * $unitCost, 2),
                    'remarks' => $row['remarks'] ?? null,
                    'serials' => $serials,
                ];
            });
    }

    /**
     * @return array{suppliers: Collection, warehouses: Collection, products: Collection}
     */
    private function lookups(): array
    {
        return [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('legal_name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()
                ->with('uom')
                ->where('is_active', true)
                ->where('product_type', 'goods')
                ->orderBy('name')
                ->get(['id', 'sku', 'name', 'purchase_price', 'track_serial', 'uom_id']),
        ];
    }
}
