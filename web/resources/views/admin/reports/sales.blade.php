@extends('layouts.admin')
@section('title', 'Sales reports')
@php($L = \App\Support\Look::class)
@section('content')
<div class="page-head"><div><span class="eyebrow">The business edit</span><h1>Reports</h1><p class="muted">A clearer view of what is selling.</p></div><button type="button" class="btn print-report">Print this page</button></div>
@include('admin.reports.nav')
<form class="report-filters panel" method="get">
<div class="field"><label for="from">From</label><input type="date" id="from" name="from" value="{{ $from }}" required></div>
<div class="field"><label for="to">To</label><input type="date" id="to" name="to" value="{{ $to }}" required></div>
<button class="btn accent">Apply dates</button><a class="btn" href="{{ route('admin.reports.sales') }}">Last 30 days</a>
</form>
<p class="report-note">Sale dates: {{ $from }} to {{ $to }} · {{ config('app.timezone') }}. Completed sales exclude fully refunded receipts. Refund totals below refer to receipts originally sold in this period, regardless of refund date.</p>
<div class="report-flow">
<div class="metric-grid">
<div class="stat featured"><span>Completed sales · incl. tax</span><strong>{{ $L::money($totals->total) }}</strong><small>{{ $totals->orders }} receipts</small></div>
<div class="stat"><span>Tax collected</span><strong>{{ $L::money($totals->tax) }}</strong></div>
<div class="stat"><span>Discounts</span><strong>{{ $L::money($totals->discounts) }}</strong></div>
<div class="stat"><span>Refunded receipts</span><strong>{{ $L::money($refunds) }}</strong></div>
</div>
<div class="two-col section-space">
<section class="panel"><div class="section-heading"><h2>Sales by day</h2><span class="badge">Completed</span></div>
@if($daily->isEmpty())<p class="empty-note">No completed sales in this period. Try another date range.</p>@else
<div class="rank-list scroll-chart">@foreach($daily as $day)<div class="rank-row"><span>{{ $day->day }}</span><meter min="0" max="{{ max(1,$daily->max('total')) }}" value="{{ $day->total }}" aria-label="Sales on {{ $day->day }}"></meter><strong>{{ $L::money($day->total) }}</strong></div>@endforeach</div>
@endif</section>
<section class="panel"><h2>Payment mix</h2><div class="rank-list">@forelse($payments as $payment)<div class="rank-row"><span>{{ $payment->payment_method }}<small>{{ $payment->orders }} receipts</small></span><meter min="0" max="{{ max(1,$totals->total) }}" value="{{ $payment->total }}" aria-label="{{ $payment->payment_method }} sales"></meter><strong>{{ $L::money($payment->total) }}</strong></div>@empty<p class="empty-note">Payment totals will appear after your first sale.</p>@endforelse</div>
<h3 class="section-space">Sales by channel</h3><div class="rank-list">@forelse($channels as $row)<div class="rank-row"><span>{{ $row->channel }}<small>{{ $row->orders }} receipts</small></span><meter min="0" max="{{ max(1,$totals->total) }}" value="{{ $row->total }}" aria-label="{{ $row->channel }} sales"></meter><strong>{{ $L::money($row->total) }}</strong></div>@empty<p class="empty-note">Channel totals will appear after your first sale.</p>@endforelse</div>
<h3 class="section-space">Most purchased</h3>@forelse($top as $item)<div class="list-row"><span>{{ $item->name }}</span><strong>{{ $item->units }} units</strong></div>@empty<p class="muted">No items sold in this period.</p>@endforelse
</section></div>
<section class="panel" id="ledger"><div class="section-heading"><h2>Sales ledger</h2><span class="badge">{{ $sales->total() }} receipts</span></div>
<p class="report-note">Choose a receipt to see what was bought, how it was paid and who recorded it.</p>
<div class="table-scroll" role="region" aria-label="Sales ledger"><table class="data ledger keep-table"><thead><tr><th>Receipt</th><th class="hide-narrow">Payment</th><th>Status</th><th class="num">Total</th><th><span class="visually-hidden">Details</span></th></tr></thead><tbody>
@forelse($sales as $sale)
<tr class="ledger-row" data-detail-url="{{ route('admin.reports.sales.receipt', $sale->code) }}">
<td><a href="{{ route('admin.pos.receipt',$sale->code) }}" data-detail-url="{{ route('admin.reports.sales.receipt', $sale->code) }}" aria-label="Receipt {{ $sale->code }}, details">{{ $sale->code }}</a><small class="cell-sub">{{ $sale->sale_date->format('M j, g:i A') }}</small></td>
<td class="hide-narrow">{{ $sale->payment_method }}</td>
<td><span class="badge {{ $sale->refunded ? 'bad' : 'ok' }}">{{ $sale->refunded ? 'Refunded' : 'Paid' }}</span></td>
<td class="num"><strong>{{ $L::money($sale->total) }}</strong></td>
<td class="ledger-go" aria-hidden="true">›</td>
</tr>
@empty<tr><td colspan="5" class="empty-note">No receipts in this period.</td></tr>@endforelse
</tbody></table></div>
@include('admin.reports.pagination', ['paginator'=>$sales])
</section>
</div>
@include('admin.reports.detail-drawer')
@endsection
