@extends('layouts.app')
@section('title', $grn ? 'Edit stock inward' : 'New stock inward')
@section('page', $grn ? 'Edit stock inward' : 'New stock inward')
@section('subtitle', 'Goods receipt from supplier')

@section('content')
@php
    $doc = $grn;
    $oldItems = old('items');
    if ($oldItems === null && $doc) {
        $oldItems = $doc->items->map(function ($item) {
            return [
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'remarks' => $item->remarks,
            ];
        })->all();
    }
    if (empty($oldItems)) {
        $oldItems = [['product_id' => '', 'quantity' => 1, 'unit_cost' => '', 'remarks' => '']];
    }
@endphp
@include('partials.back-to-list', ['url' => route('grns.index'), 'label' => 'Back to stock inward'])

<form method="POST" action="{{ $doc ? route('grns.update', $doc) : route('grns.store') }}" class="mt-3" id="grn-form">
    @csrf
    @if($doc) @method('PUT') @endif

    <div class="alert alert-info">
        Record goods received from a supplier. Save as draft, then <strong>Issue</strong> to increase stock.
        Opening balances still use Stock → Opening stock.
    </div>

    <div class="card mb-3"><div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Supplier <span class="text-danger">*</span></label>
                <select name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                    <option value="">Select supplier</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $doc?->supplier_id) === (string) $supplier->id)>
                            {{ $supplier->legal_name }}
                        </option>
                    @endforeach
                </select>
                @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Warehouse <span class="text-danger">*</span></label>
                <select name="warehouse_id" class="form-select @error('warehouse_id') is-invalid @enderror" required>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id', $doc?->warehouse_id) === (string) $warehouse->id || (! old('warehouse_id') && ! $doc && $warehouse->is_default))>
                            {{ $warehouse->name }}
                        </option>
                    @endforeach
                </select>
                @error('warehouse_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">GRN date <span class="text-danger">*</span></label>
                <input type="date" name="grn_date" class="form-control @error('grn_date') is-invalid @enderror" value="{{ old('grn_date', optional($doc?->grn_date)->toDateString() ?: now()->toDateString()) }}" required>
                @error('grn_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Supplier invoice no.</label>
                <input name="supplier_invoice_number" class="form-control @error('supplier_invoice_number') is-invalid @enderror" value="{{ old('supplier_invoice_number', $doc?->supplier_invoice_number) }}">
                @error('supplier_invoice_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Supplier invoice date</label>
                <input type="date" name="supplier_invoice_date" class="form-control @error('supplier_invoice_date') is-invalid @enderror" value="{{ old('supplier_invoice_date', optional($doc?->supplier_invoice_date)->toDateString()) }}">
                @error('supplier_invoice_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label">Notes</label>
                <input name="notes" class="form-control @error('notes') is-invalid @enderror" value="{{ old('notes', $doc?->notes) }}">
                @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div></div>

    <div class="card mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span>Lines</span>
            <button type="button" class="btn btn-sm btn-outline-primary" id="add-grn-line"><i class="bi bi-plus-lg"></i> Add line</button>
        </div>
        <div class="card-body">
            @error('items')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
            <div id="grn-lines" class="d-flex flex-column gap-3">
                @foreach($oldItems as $i => $line)
                    @include('grns._line', ['index' => $i, 'line' => $line, 'products' => $products])
                @endforeach
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary">{{ $doc ? 'Update draft' : 'Save draft' }}</button>
        <a class="btn btn-outline-secondary" href="{{ route('grns.index') }}">Cancel</a>
    </div>
</form>

<template id="grn-line-template">
    @include('grns._line', ['index' => '__INDEX__', 'line' => ['product_id' => '', 'quantity' => 1, 'unit_cost' => '', 'remarks' => ''], 'products' => $products])
</template>
@endsection

@push('scripts')
<script>
(function () {
    const lines = document.getElementById('grn-lines');
    const template = document.getElementById('grn-line-template');
    if (!lines || !template) {
        return;
    }

    const products = @json($products->mapWithKeys(fn ($p) => [$p->id => ['purchase_price' => (float) $p->purchase_price]]));

    function bindLine(row) {
        const select = row.querySelector('[data-product]');
        const cost = row.querySelector('[data-unit-cost]');
        const remove = row.querySelector('[data-remove-line]');

        select?.addEventListener('change', function () {
            const meta = products[select.value] || null;
            if (meta && cost && (cost.value === '' || cost.value === '0')) {
                cost.value = meta.purchase_price;
            }
        });

        remove?.addEventListener('click', function () {
            if (lines.querySelectorAll('.grn-line').length <= 1) {
                return;
            }
            row.remove();
        });
    }

    document.getElementById('add-grn-line')?.addEventListener('click', function () {
        const index = lines.querySelectorAll('.grn-line').length;
        const html = template.innerHTML.replaceAll('__INDEX__', String(index));
        const wrap = document.createElement('div');
        wrap.innerHTML = html.trim();
        const node = wrap.firstElementChild;
        if (!node) {
            return;
        }
        lines.appendChild(node);
        bindLine(node);
    });

    lines.querySelectorAll('.grn-line').forEach(bindLine);
})();
</script>
@endpush
