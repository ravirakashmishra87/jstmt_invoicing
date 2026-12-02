@extends('layouts.app')
@section('title', 'Stock inward')
@section('page', 'Stock inward')
@section('subtitle', 'Goods receipt notes')

@section('content')
<div class="list-hero">
    <div class="kicker">Inventory</div>
    <h1>Stock inward (GRN)</h1>
    <p>Receive purchased machines and parts from suppliers. Issuing posts stock to the ledger.</p>
</div>

<div class="list-toolbar">
    <form class="search-wrap" method="GET">
        <input class="form-control" name="q" value="{{ $search }}" placeholder="GRN, supplier, vendor invoice">
        <select name="status" class="form-select">
            <option value="">All statuses</option>
            @foreach(['draft', 'issued', 'cancelled'] as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ \Illuminate\Support\Str::headline($option) }}</option>
            @endforeach
        </select>
        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-funnel"></i> Filter</button>
    </form>
    @if(auth()->user()->hasPermission('grns.create'))
        <a class="btn btn-primary" href="{{ route('grns.create') }}"><i class="bi bi-plus-lg"></i> New stock inward</a>
    @endif
</div>

<div class="list-panel">
    <div class="list-panel-head">
        <h2>GRN list</h2>
        <span class="text-muted small">{{ $grns->total() }} record{{ $grns->total() === 1 ? '' : 's' }}</span>
    </div>
    <div class="table-responsive">
        <table class="table list-table align-middle mb-0">
            <thead>
                <tr>
                    <th>Number</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>Warehouse</th>
                    <th class="text-end">Subtotal</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($grns as $row)
                    <tr>
                        <td><div class="title">{{ $row->grn_number }}</div>
                            @if($row->supplier_invoice_number)
                                <div class="sub">Vendor inv. {{ $row->supplier_invoice_number }}</div>
                            @endif
                        </td>
                        <td>{{ \App\Helpers\IndianFormat::date($row->grn_date) }}</td>
                        <td>{{ $row->supplier->legal_name ?? '—' }}</td>
                        <td>{{ $row->warehouse->name ?? '—' }}</td>
                        <td class="text-end fw-semibold">{{ \App\Helpers\IndianFormat::money($row->subtotal) }}</td>
                        <td>@include('partials.status', ['status' => $row->status])</td>
                        <td class="text-end">
                            @include('partials.row-actions', [
                                'viewUrl' => auth()->user()->hasPermission('grns.view') ? route('grns.show', $row) : null,
                                'editUrl' => ($row->isEditable() && auth()->user()->hasPermission('grns.edit')) ? route('grns.edit', $row) : null,
                                'deleteUrl' => null,
                            ])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="list-empty"><i class="bi bi-box-arrow-in-down"></i>No stock inwards yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($grns->hasPages())
    <div class="mt-3">{{ $grns->links() }}</div>
@endif
@endsection
