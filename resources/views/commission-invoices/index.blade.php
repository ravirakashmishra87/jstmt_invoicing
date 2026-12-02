@extends('layouts.app')
@section('title', 'Commission invoices')
@section('page', 'Commission invoices')
@section('subtitle', 'Vendor commission billing')

@section('content')
<div class="list-hero">
    <div class="kicker">Billing</div>
    <h1>Commission invoices</h1>
    <p>Service invoices billed to vendors when a buyer purchases directly from them and JST earns a commission.</p>
</div>

<div class="list-toolbar">
    <form class="search-wrap" method="GET">
        <input class="form-control" name="q" value="{{ $search }}" placeholder="Number, vendor, sale ref">
        <select name="status" class="form-select">
            <option value="">All statuses</option>
            @foreach(['draft', 'issued', 'cancelled'] as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ \Illuminate\Support\Str::headline($option) }}</option>
            @endforeach
        </select>
        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-funnel"></i> Filter</button>
    </form>
    @if(auth()->user()->hasPermission('commission_invoices.create'))
        <a class="btn btn-primary" href="{{ route('commission-invoices.create') }}"><i class="bi bi-plus-lg"></i> New commission invoice</a>
    @endif
</div>

<div class="list-panel">
    <div class="list-panel-head">
        <h2>Commission list</h2>
        <span class="text-muted small">{{ $commissionInvoices->total() }} record{{ $commissionInvoices->total() === 1 ? '' : 's' }}</span>
    </div>
    <div class="table-responsive">
        <table class="table list-table align-middle mb-0">
            <thead>
                <tr>
                    <th>Number</th>
                    <th>Date</th>
                    <th>Vendor</th>
                    <th class="text-end">Sale amount</th>
                    <th class="text-end">Commission</th>
                    <th class="text-end">Total</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($commissionInvoices as $row)
                    <tr>
                        <td><div class="title">{{ $row->commission_invoice_number }}</div></td>
                        <td>{{ \App\Helpers\IndianFormat::date($row->invoice_date) }}</td>
                        <td>{{ $row->vendor_name }}</td>
                        <td class="text-end">{{ \App\Helpers\IndianFormat::money($row->sale_amount) }}</td>
                        <td class="text-end">{{ \App\Helpers\IndianFormat::number($row->commission_percent, 2) }}%</td>
                        <td class="text-end fw-semibold">{{ \App\Helpers\IndianFormat::money($row->grand_total) }}</td>
                        <td>@include('partials.status', ['status' => $row->status])</td>
                        <td class="text-end">
                            @include('partials.row-actions', [
                                'viewUrl' => auth()->user()->hasPermission('commission_invoices.view') ? route('commission-invoices.show', $row) : null,
                                'editUrl' => ($row->isEditable() && auth()->user()->hasPermission('commission_invoices.edit')) ? route('commission-invoices.edit', $row) : null,
                                'deleteUrl' => null,
                            ])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="list-empty"><i class="bi bi-percent"></i>No commission invoices yet.</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@if($commissionInvoices->hasPages())
    <div class="mt-3">{{ $commissionInvoices->links() }}</div>
@endif
@endsection
