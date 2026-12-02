@extends('layouts.app')
@section('title', $commissionInvoice ? 'Edit commission invoice' : 'New commission invoice')
@section('page', $commissionInvoice ? 'Edit commission invoice' : 'New commission invoice')
@section('subtitle', 'Vendor service invoice — no stock or serials')

@section('content')
@php
    $doc = $commissionInvoice;
    $selectedSupplierId = old('supplier_id', $doc?->supplier_id);
    $selectedSourceId = old('source_invoice_id', $doc?->source_invoice_id);
@endphp
@include('partials.back-to-list', ['url' => route('commission-invoices.index'), 'label' => 'Back to commission invoices'])

<form method="POST" action="{{ $doc ? route('commission-invoices.update', $doc) : route('commission-invoices.store') }}" class="mt-3">
    @csrf
    @if($doc) @method('PUT') @endif

    <div class="alert alert-info">
        Bill the <strong>vendor</strong> for JST’s commission when a buyer purchases the machine directly from them.
        Enter sale amount and commission %. Tax is calculated on the commission amount. Issuing locks the CI number only — no stock movement.
    </div>

    <div class="card mb-3"><div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Vendor (supplier) <span class="text-danger">*</span></label>
                <select name="supplier_id" id="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                    <option value="">Select vendor</option>
                    @foreach($suppliers as $supplier)
                        <option
                            value="{{ $supplier->id }}"
                            @selected((string) $selectedSupplierId === (string) $supplier->id)
                            data-state="{{ optional($supplier->addresses->firstWhere('type', 'billing') ?? $supplier->addresses->first())->state_code }}"
                        >
                            {{ $supplier->legal_name }}{{ $supplier->trade_name && $supplier->trade_name !== $supplier->legal_name ? ' ('.$supplier->trade_name.')' : '' }}
                        </option>
                    @endforeach
                </select>
                @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Invoice date <span class="text-danger">*</span></label>
                <input type="date" name="invoice_date" class="form-control @error('invoice_date') is-invalid @enderror" value="{{ old('invoice_date', optional($doc?->invoice_date)->toDateString() ?: now()->toDateString()) }}" required>
                @error('invoice_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Place of supply <span class="text-danger">*</span></label>
                <select name="place_of_supply_code" id="place_of_supply_code" class="form-select @error('place_of_supply_code') is-invalid @enderror" required>
                    <option value="">Select state</option>
                    @foreach($states as $state)
                        <option value="{{ $state->code }}" @selected((string) old('place_of_supply_code', $doc?->place_of_supply_code) === (string) $state->code)>{{ $state->name }} ({{ $state->code }})</option>
                    @endforeach
                </select>
                @error('place_of_supply_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-2">
                <label class="form-label">Tax rate %</label>
                <input type="number" step="0.01" min="0" max="100" name="tax_rate" class="form-control @error('tax_rate') is-invalid @enderror" value="{{ old('tax_rate', $doc?->items->first()?->tax_rate ?? 18) }}">
                @error('tax_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div></div>

    <div class="card mb-3"><div class="card-header bg-white">Sale &amp; commission</div><div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Source tax invoice (optional)</label>
                <select name="source_invoice_id" id="source_invoice_id" class="form-select @error('source_invoice_id') is-invalid @enderror">
                    <option value="">None</option>
                    @foreach($sourceInvoices as $invoice)
                        <option
                            value="{{ $invoice->id }}"
                            @selected((string) $selectedSourceId === (string) $invoice->id)
                            data-number="{{ $invoice->invoice_number }}"
                            data-buyer="{{ $invoice->buyer_name }}"
                            data-total="{{ $invoice->grand_total }}"
                        >
                            {{ $invoice->invoice_number }} — {{ $invoice->buyer_name }}
                        </option>
                    @endforeach
                </select>
                @error('source_invoice_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
                <label class="form-label">Sale reference</label>
                <input name="sale_reference" id="sale_reference" class="form-control @error('sale_reference') is-invalid @enderror" value="{{ old('sale_reference', $doc?->sale_reference) }}" placeholder="Vendor invoice / PO / note">
                @error('sale_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
                <label class="form-label">Buyer on vendor sale <span class="text-muted fw-normal">(optional)</span></label>
                <input name="customer_name_on_sale" id="customer_name_on_sale" class="form-control @error('customer_name_on_sale') is-invalid @enderror" value="{{ old('customer_name_on_sale', $doc?->customer_name_on_sale) }}" placeholder="Who bought the machine from the vendor">
                @error('customer_name_on_sale')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Sale amount (₹) <span class="text-danger">*</span></label>
                <input type="number" step="0.01" min="0.01" name="sale_amount" id="sale_amount" class="form-control @error('sale_amount') is-invalid @enderror" value="{{ old('sale_amount', $doc?->sale_amount) }}" required>
                @error('sale_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Commission % <span class="text-danger">*</span></label>
                <input type="number" step="0.0001" min="0.0001" max="100" name="commission_percent" id="commission_percent" class="form-control @error('commission_percent') is-invalid @enderror" value="{{ old('commission_percent', $doc?->commission_percent) }}" required>
                @error('commission_percent')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">Commission amount (₹)</label>
                <input type="text" id="commission_amount_preview" class="form-control" value="{{ old('commission_amount', $doc?->commission_amount) }}" readonly>
                <div class="form-text">Auto = sale × %</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Service product (optional)</label>
                <select name="product_id" class="form-select @error('product_id') is-invalid @enderror">
                    <option value="">Free-text line</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" @selected((string) old('product_id', $doc?->items->first()?->product_id) === (string) $product->id)>{{ $product->name }}</option>
                    @endforeach
                </select>
                @error('product_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label">Line description</label>
                <input name="description" class="form-control @error('description') is-invalid @enderror" value="{{ old('description', $doc?->items->first()?->description ?: 'Sales commission') }}">
                @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">SAC / HSN</label>
                <input name="hsn_sac" class="form-control @error('hsn_sac') is-invalid @enderror" value="{{ old('hsn_sac', $doc?->items->first()?->hsn_sac ?: '998599') }}">
                @error('hsn_sac')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-12">
                <label class="form-label">Notes</label>
                <textarea name="notes" rows="2" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $doc?->notes) }}</textarea>
                @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div></div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit">{{ $doc ? 'Update draft' : 'Save draft' }}</button>
        <a class="btn btn-outline-secondary" href="{{ route('commission-invoices.index') }}">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
(() => {
    const sale = document.getElementById('sale_amount');
    const pct = document.getElementById('commission_percent');
    const preview = document.getElementById('commission_amount_preview');
    const supplier = document.getElementById('supplier_id');
    const pos = document.getElementById('place_of_supply_code');
    const source = document.getElementById('source_invoice_id');
    const saleRef = document.getElementById('sale_reference');
    const customerName = document.getElementById('customer_name_on_sale');

    const recalc = () => {
        const amount = parseFloat(sale?.value || '0') || 0;
        const percent = parseFloat(pct?.value || '0') || 0;
        preview.value = (amount * percent / 100).toFixed(2);
    };

    sale?.addEventListener('input', recalc);
    pct?.addEventListener('input', recalc);
    recalc();

    supplier?.addEventListener('change', () => {
        const option = supplier.options[supplier.selectedIndex];
        const state = option?.dataset?.state || '';
        if (state && pos && !pos.value) {
            pos.value = state;
        }
    });

    source?.addEventListener('change', () => {
        const option = source.options[source.selectedIndex];
        if (!option || !option.value) return;
        if (saleRef && !saleRef.value) saleRef.value = option.dataset.number || '';
        if (customerName && !customerName.value) customerName.value = option.dataset.buyer || '';
        if (sale && !sale.value) sale.value = option.dataset.total || '';
        recalc();
    });
})();
</script>
@endpush
