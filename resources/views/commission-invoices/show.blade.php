@extends('layouts.app')
@section('title', $commissionInvoice->commission_invoice_number)
@section('page', $commissionInvoice->commission_invoice_number)
@section('subtitle', $commissionInvoice->vendor_name.' · '.\App\Helpers\IndianFormat::date($commissionInvoice->invoice_date))

@section('content')
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    @include('partials.back-to-list', ['url' => route('commission-invoices.index'), 'label' => 'Back to commission invoices'])
    @include('partials.status', ['status' => $commissionInvoice->status])
    @if($commissionInvoice->isEditable() && auth()->user()->hasPermission('commission_invoices.edit'))
        <a class="btn btn-outline-primary" href="{{ route('commission-invoices.edit', $commissionInvoice) }}">Edit draft</a>
    @endif
    @if(auth()->user()->hasPermission('commission_invoices.print'))
        <a class="btn btn-outline-secondary" target="_blank" href="{{ route('commission-invoices.pdf', $commissionInvoice) }}">PDF</a>
    @endif
    @include('partials.email-document', [
        'type' => 'commission_invoice',
        'id' => $commissionInvoice->id,
        'label' => 'Email supplier',
        'confirm' => 'Send this commission invoice PDF to the supplier by email now?',
    ])
    @if($commissionInvoice->status === 'draft' && auth()->user()->hasPermission('commission_invoices.approve'))
        <form method="POST" action="{{ route('commission-invoices.issue', $commissionInvoice) }}" onsubmit="return confirm('Issue this commission invoice and lock the CI number? No stock will be moved.')">
            @csrf
            <button class="btn btn-primary">Issue</button>
        </form>
    @endif
    @if($commissionInvoice->status !== 'cancelled' && auth()->user()->hasPermission('commission_invoices.approve'))
        <form method="POST" action="{{ route('commission-invoices.cancel', $commissionInvoice) }}" onsubmit="return confirm('Cancel this commission invoice?')">
            @csrf
            <button class="btn btn-outline-danger">Cancel</button>
        </form>
    @endif
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Bill to (vendor)</div>
        <div class="fw-semibold">{{ $commissionInvoice->vendor_name }}</div>
        <div>{{ $commissionInvoice->vendor_address }}</div>
        <div>GSTIN {{ $commissionInvoice->vendor_gstin ?: '—' }} · {{ $commissionInvoice->vendor_state }} ({{ $commissionInvoice->vendor_state_code }})</div>
        <div class="small mt-1">{{ $commissionInvoice->vendor_contact }}</div>
    </div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Sale reference</div>
        <div>Sale amount {{ \App\Helpers\IndianFormat::money($commissionInvoice->sale_amount) }} · Commission {{ \App\Helpers\IndianFormat::number($commissionInvoice->commission_percent, 2) }}% = {{ \App\Helpers\IndianFormat::money($commissionInvoice->commission_amount) }}</div>
        <div class="small mt-1">Reference {{ $commissionInvoice->sale_reference ?: '—' }}</div>
        <div class="small">Buyer on vendor sale {{ $commissionInvoice->customer_name_on_sale ?: '—' }}</div>
        @if($commissionInvoice->sourceInvoice)
            <div class="small">Source invoice <a href="{{ route('invoices.show', $commissionInvoice->sourceInvoice) }}">{{ $commissionInvoice->sourceInvoice->invoice_number }}</a></div>
        @endif
        <div class="small mt-1">Place of supply {{ $commissionInvoice->place_of_supply }} ({{ $commissionInvoice->place_of_supply_code }}) · {{ strtoupper(str_replace('_', ' ', $commissionInvoice->tax_type)) }}</div>
        <div class="small text-muted">Service invoice — no stock / serial / e-Way</div>
    </div></div></div>
</div>

<div class="card mb-3"><div class="table-responsive">
    <table class="table table-sm mb-0">
        <thead><tr><th>#</th><th>Description</th><th>SAC/HSN</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th><th class="text-end">Tax</th></tr></thead>
        <tbody>
            @foreach($commissionInvoice->items as $item)
                <tr>
                    <td>{{ $item->sr_no }}</td>
                    <td>{{ $item->description ?: $item->product_name }}</td>
                    <td>{{ $item->hsn_sac }}</td>
                    <td class="text-end">{{ \App\Helpers\IndianFormat::number($item->quantity, 2) }} {{ $item->uom }}</td>
                    <td class="text-end">{{ \App\Helpers\IndianFormat::money($item->rate) }}</td>
                    <td class="text-end">{{ \App\Helpers\IndianFormat::money($item->amount) }}</td>
                    <td class="text-end">{{ \App\Helpers\IndianFormat::money($item->tax_amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div></div>

<div class="row g-3">
    <div class="col-lg-7">
        @if($commissionInvoice->taxSummary->isNotEmpty())
            <div class="card mb-3"><div class="card-header bg-white">HSN / SAC summary</div><div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>SAC/HSN</th><th class="text-end">Taxable</th><th class="text-end">Rate</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th></tr></thead>
                    <tbody>
                        @foreach($commissionInvoice->taxSummary as $row)
                            <tr>
                                <td>{{ $row->hsn_sac }}</td>
                                <td class="text-end">{{ \App\Helpers\IndianFormat::money($row->taxable_value) }}</td>
                                <td class="text-end">{{ \App\Helpers\IndianFormat::number($row->tax_rate, 2) }}%</td>
                                <td class="text-end">{{ \App\Helpers\IndianFormat::money($row->cgst_amount) }}</td>
                                <td class="text-end">{{ \App\Helpers\IndianFormat::money($row->sgst_amount) }}</td>
                                <td class="text-end">{{ \App\Helpers\IndianFormat::money($row->igst_amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div></div>
        @endif
        @if($commissionInvoice->notes)
            <div class="card"><div class="card-body"><div class="text-muted small">Notes</div><div>{{ $commissionInvoice->notes }}</div></div></div>
        @endif
    </div>
    <div class="col-lg-5">
        <div class="card"><div class="card-body">
            <div class="d-flex justify-content-between"><span>Taxable</span><strong>{{ \App\Helpers\IndianFormat::money($commissionInvoice->taxable_amount) }}</strong></div>
            <div class="d-flex justify-content-between"><span>CGST</span><span>{{ \App\Helpers\IndianFormat::money($commissionInvoice->cgst_amount) }}</span></div>
            <div class="d-flex justify-content-between"><span>SGST</span><span>{{ \App\Helpers\IndianFormat::money($commissionInvoice->sgst_amount) }}</span></div>
            <div class="d-flex justify-content-between"><span>IGST</span><span>{{ \App\Helpers\IndianFormat::money($commissionInvoice->igst_amount) }}</span></div>
            <div class="d-flex justify-content-between"><span>Round off</span><span>{{ \App\Helpers\IndianFormat::money($commissionInvoice->round_off) }}</span></div>
            <hr>
            <div class="d-flex justify-content-between fs-5"><span>Grand total</span><strong>{{ \App\Helpers\IndianFormat::money($commissionInvoice->grand_total) }}</strong></div>
            <div class="small text-muted mt-2">{{ $commissionInvoice->amount_in_words }}</div>
        </div></div>
    </div>
</div>
@endsection
