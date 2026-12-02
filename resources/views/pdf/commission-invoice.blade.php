<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $commissionInvoice->commission_invoice_number }}</title>
    @include('pdf._styles')
    <style>
        .amount-words { font-size: 8pt; line-height: 1.35; }
        .totals-table td { font-size: 8pt; padding: 2px 0; }
        .totals-table .strong { font-size: 9pt; }
        .footer-note { font-size: 7pt; color: #4b5563; }
    </style>
</head>
<body>
@php
    $seller = $company;
    $doc = $commissionInvoice;
    $money = fn ($amount) => \App\Helpers\IndianFormat::number($amount);
    $date = fn ($value) => \App\Helpers\IndianFormat::date($value);
@endphp
@if($doc->status === 'cancelled')<div class="flag">CANCELLED</div>@endif
@if($doc->status === 'draft')<div class="draft">DRAFT — NOT A TAX INVOICE</div>@endif
<div class="banner">TAX INVOICE</div>
<div class="sub">Commission / service · {{ $doc->supply_type }} · {{ strtoupper(str_replace('_', ' ', $doc->tax_type)) }} · Original for recipient</div>

<table class="box">
    <tr>
        <td width="58%">
            <h1>{{ $seller->name ?? 'JST Machine Tools' }}</h1>
            <div>{{ $seller->trade_name ?? '' }}</div>
            <div>{{ $seller->address_line1 ?? '' }} {{ $seller->address_line2 ?? '' }}</div>
            <div>{{ $seller->city ?? '' }} {{ $seller->district ?? '' }} {{ $seller->state->name ?? '' }} {{ $seller->pin ?? '' }}</div>
            <div>GSTIN: <span class="strong">{{ $seller->gstin ?? '' }}</span> &nbsp; PAN: {{ $seller->pan ?? '' }}</div>
            <div>State: {{ $seller->state->name ?? '' }} &nbsp; Code: {{ $seller->state_code ?? '' }}</div>
            <div>{{ $seller->phone ?? '' }} {{ $seller->email ?? '' }}</div>
        </td>
        <td width="42%">
            <table>
                <tr><td class="muted">Invoice No.</td><td class="strong">{{ $doc->commission_invoice_number }}</td></tr>
                <tr><td class="muted">Date</td><td>{{ $date($doc->invoice_date) }}</td></tr>
                <tr><td class="muted">Place of supply</td><td>{{ $doc->place_of_supply }} ({{ $doc->place_of_supply_code }})</td></tr>
                <tr><td class="muted">Reverse charge</td><td>{{ $doc->reverse_charge ? 'Yes' : 'No' }}</td></tr>
                <tr><td class="muted">Sale reference</td><td>{{ $doc->sale_reference ?: '—' }}</td></tr>
                <tr><td class="muted">Buyer on vendor sale</td><td>{{ $doc->customer_name_on_sale ?: '—' }}</td></tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2">
            <div class="muted">Bill to (vendor)</div>
            <div class="strong">{{ $doc->vendor_name }}</div>
            <div>{{ $doc->vendor_address }}</div>
            <div>GSTIN: {{ $doc->vendor_gstin ?: 'URP' }}</div>
            <div>State: {{ $doc->vendor_state }} &nbsp; Code: {{ $doc->vendor_state_code }}</div>
            <div>{{ $doc->vendor_contact }}</div>
        </td>
    </tr>
</table>

<table class="box" style="margin-top: 6px;">
    <thead>
        <tr>
            <th width="4%">#</th>
            <th>Description</th>
            <th width="12%">SAC/HSN</th>
            <th width="8%" class="right">Qty</th>
            <th width="8%">UoM</th>
            <th width="14%" class="right">Rate</th>
            <th width="14%" class="right">Taxable</th>
        </tr>
    </thead>
    <tbody>
        @foreach($doc->items as $item)
            <tr>
                <td class="center">{{ $item->sr_no }}</td>
                <td>
                    {{ $item->description ?: $item->product_name }}
                    <br><span class="muted">Commission {{ \App\Helpers\IndianFormat::number($doc->commission_percent, 2) }}% on sale {{ $money($doc->sale_amount) }}</span>
                </td>
                <td class="center">{{ $item->hsn_sac }}</td>
                <td class="right">{{ \App\Helpers\IndianFormat::number($item->quantity, 2) }}</td>
                <td class="center">{{ $item->uom }}</td>
                <td class="right">{{ $money($item->rate) }}</td>
                <td class="right">{{ $money($item->amount) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="box" style="margin-top: 6px;">
    <tr>
        <td width="58%" class="amount-words">
            @if($doc->notes)
                <div class="muted">Note</div>
                <div style="margin-bottom: 6px;">{{ $doc->notes }}</div>
            @endif
            <div class="muted">Amount in words</div>
            <div class="strong">{{ $doc->amount_in_words }}</div>
            @if($bank ?? null)
                <div style="margin-top: 8px;">
                    <div class="strong">Bank details</div>
                    <div>{{ $bank->bank_name }} {{ $bank->branch }}</div>
                    <div>A/c {{ $bank->account_number }} &nbsp; IFSC {{ $bank->ifsc }}</div>
                    <div>{{ $bank->account_holder }}</div>
                    @if($bank->upi_id)<div>UPI {{ $bank->upi_id }}</div>@endif
                </div>
            @endif
            @if(! empty($upiQr))
                <div style="margin-top: 6px;">
                    <div class="strong" style="font-size: 7pt;">Scan to pay (UPI)</div>
                    <img src="{{ $upiQr }}" width="96" height="96" alt="UPI QR">
                </div>
            @endif
        </td>
        <td width="42%">
            <table class="totals-table" width="100%">
                <tr><td>Taxable</td><td class="right">{{ $money($doc->taxable_amount) }}</td></tr>
                <tr><td>CGST</td><td class="right">{{ $money($doc->cgst_amount) }}</td></tr>
                <tr><td>SGST</td><td class="right">{{ $money($doc->sgst_amount) }}</td></tr>
                <tr><td>IGST</td><td class="right">{{ $money($doc->igst_amount) }}</td></tr>
                <tr><td>Round off</td><td class="right">{{ $money($doc->round_off) }}</td></tr>
                <tr><td class="strong">Grand total</td><td class="right strong">{{ $money($doc->grand_total) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

@if($doc->taxSummary->isNotEmpty())
<table class="box" style="margin-top: 6px;">
    <thead>
        <tr>
            <th>SAC/HSN</th>
            <th class="right">Taxable</th>
            <th class="right">Rate</th>
            <th class="right">CGST</th>
            <th class="right">SGST</th>
            <th class="right">IGST</th>
        </tr>
    </thead>
    <tbody>
        @foreach($doc->taxSummary as $row)
            <tr>
                <td>{{ $row->hsn_sac }}</td>
                <td class="right">{{ $money($row->taxable_value) }}</td>
                <td class="right">{{ \App\Helpers\IndianFormat::number($row->tax_rate, 2) }}%</td>
                <td class="right">{{ $money($row->cgst_amount) }}</td>
                <td class="right">{{ $money($row->sgst_amount) }}</td>
                <td class="right">{{ $money($row->igst_amount) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@endif

<div class="footer-note" style="margin-top: 8px;">This is a computer-generated invoice. No stamp or signature is required.</div>
</body>
</html>
