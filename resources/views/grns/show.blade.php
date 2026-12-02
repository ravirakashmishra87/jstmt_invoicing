@extends('layouts.app')
@section('title', $grn->grn_number)
@section('page', $grn->grn_number)
@section('subtitle', ($grn->supplier->legal_name ?? 'Supplier').' · '.\App\Helpers\IndianFormat::date($grn->grn_date))

@section('content')
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    @include('partials.back-to-list', ['url' => route('grns.index'), 'label' => 'Back to stock inward'])
    @include('partials.status', ['status' => $grn->status])
    @if($grn->isEditable() && auth()->user()->hasPermission('grns.edit'))
        <a class="btn btn-outline-primary" href="{{ route('grns.edit', $grn) }}">Edit draft</a>
    @endif
    @if($grn->status === 'draft' && auth()->user()->hasPermission('grns.approve'))
        <form method="POST" action="{{ route('grns.issue', $grn) }}" onsubmit="return confirm('Issue this GRN? Stock will increase and the number will lock.')">
            @csrf
            <button class="btn btn-primary">Issue</button>
        </form>
    @endif
    @if($grn->status !== 'cancelled' && auth()->user()->hasPermission('grns.approve'))
        <form method="POST" action="{{ route('grns.cancel', $grn) }}" onsubmit="return confirm('Cancel this stock inward? Issued GRNs reverse stock.')">
            @csrf
            <button class="btn btn-outline-danger">Cancel</button>
        </form>
    @endif
</div>

@if($grn->status === 'draft')
    <p class="text-muted">Issuing locks the GRN number and increases on-hand stock.</p>
@endif

<div class="row g-3 mb-3">
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Supplier</div>
        <div class="fw-semibold">{{ $grn->supplier->legal_name ?? '—' }}</div>
        <div class="small">{{ $grn->supplier->gstin ? 'GSTIN '.$grn->supplier->gstin : '' }}</div>
        <div class="small mt-2 text-muted">Warehouse</div>
        <div>{{ $grn->warehouse->name ?? '—' }}</div>
    </div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Supplier invoice</div>
        <div>{{ $grn->supplier_invoice_number ?: '—' }}
            @if($grn->supplier_invoice_date)
                · {{ \App\Helpers\IndianFormat::date($grn->supplier_invoice_date) }}
            @endif
        </div>
        @if($grn->issued_at)
            <div class="small mt-2 text-muted">Issued</div>
            <div>{{ \App\Helpers\IndianFormat::date($grn->issued_at) }}</div>
        @endif
        @if($grn->notes)
            <div class="small mt-2 text-muted">Notes</div>
            <div>{{ $grn->notes }}</div>
        @endif
    </div></div></div>
</div>

<div class="card mb-3"><div class="table-responsive">
    <table class="table table-sm mb-0">
        <thead>
            <tr>
                <th>#</th>
                <th>Product</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Unit cost</th>
                <th class="text-end">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($grn->items as $item)
                <tr>
                    <td>{{ $item->sr_no }}</td>
                    <td>
                        <div class="fw-semibold">{{ $item->product_name }}</div>
                        <div class="small text-muted">{{ $item->sku }} {{ $item->uom ? '· '.$item->uom : '' }}</div>
                        @if($item->remarks)<div class="small">{{ $item->remarks }}</div>@endif
                    </td>
                    <td class="text-end">{{ \App\Helpers\IndianFormat::number($item->quantity, 2) }}</td>
                    <td class="text-end">{{ \App\Helpers\IndianFormat::money($item->unit_cost) }}</td>
                    <td class="text-end">{{ \App\Helpers\IndianFormat::money($item->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4" class="text-end">Subtotal</th>
                <th class="text-end">{{ \App\Helpers\IndianFormat::money($grn->subtotal) }}</th>
            </tr>
        </tfoot>
    </table>
</div></div>
@endsection
