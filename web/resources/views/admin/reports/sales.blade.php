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

{{-- Where sales came from. Colours follow the channel order here and in "Products by channel". --}}
@php($palette = ['#6d3f6b', '#58aeb2', '#d29a5b', '#b48bb0', '#7f9a5b', '#c96f7a', '#4f6d8f', '#a8875c'])
@php($colorOf = $channels->pluck('channel')->values()->mapWithKeys(fn ($c, $i) => [$c => $palette[$i % count($palette)]]))
<section class="panel section-space" id="channels" aria-labelledby="channels-title">
<div class="section-heading"><h2 id="channels-title">Sales per channel</h2><span class="badge">Completed · incl. tax</span></div>
@if($channels->isEmpty())<p class="empty-note">Channel totals will appear after your first sale.</p>@else
<div class="ch-split" role="img" aria-label="Share of sales by channel: {{ $channels->map(fn ($c) => $c->channel.' '.round($c->share).'%')->implode(', ') }}">@foreach($channels as $c)<span style="width: {{ max(0.5, round($c->share, 2)) }}%; background: {{ $colorOf[$c->channel] }}" title="{{ $c->channel }}: {{ round($c->share) }}%"></span>@endforeach</div>
<div class="table-scroll" role="region" aria-label="Sales per channel"><table class="data keep-table ch-table"><thead><tr><th>Channel</th><th class="num">Receipts</th><th class="num">Items</th><th class="num">Sales</th><th class="num">Share</th></tr></thead><tbody>
@foreach($channels as $c)<tr><td><span class="ch-dot" style="background: {{ $colorOf[$c->channel] }}" aria-hidden="true"></span>{{ $c->channel }}</td><td class="num">{{ $c->orders }}</td><td class="num">{{ $c->items }}</td><td class="num"><strong>{{ $L::money($c->total) }}</strong></td><td class="num">{{ round($c->share) }}%</td></tr>@endforeach
</tbody><tfoot><tr><th>Total</th><td class="num">{{ $channels->sum('orders') }}</td><td class="num">{{ $channels->sum('items') }}</td><td class="num"><strong>{{ $L::money($totals->total) }}</strong></td><td class="num">100%</td></tr></tfoot></table></div>
<p class="report-note">Where the customer bought. Register sales have no channel and count as In store. Refunded receipts are left out.</p>
@endif
</section>
<div class="two-col section-space">
<section class="panel"><div class="section-heading"><h2>Sales by day</h2><span class="badge">Completed</span></div>
@if($daily->isEmpty())<p class="empty-note">No completed sales in this period. Try another date range.</p>@else
<div class="rank-list scroll-chart">@foreach($daily as $day)<div class="rank-row"><span>{{ $day->day }}</span><meter min="0" max="{{ max(1,$daily->max('total')) }}" value="{{ $day->total }}" aria-label="Sales on {{ $day->day }}"></meter><strong>{{ $L::money($day->total) }}</strong></div>@endforeach</div>
@endif</section>
<section class="panel"><h2>Payment mix</h2><div class="rank-list">@forelse($payments as $payment)<div class="rank-row"><span>{{ $payment->payment_method }}<small>{{ $payment->orders }} receipts</small></span><meter min="0" max="{{ max(1,$totals->total) }}" value="{{ $payment->total }}" aria-label="{{ $payment->payment_method }} sales"></meter><strong>{{ $L::money($payment->total) }}</strong></div>@empty<p class="empty-note">Payment totals will appear after your first sale.</p>@endforelse</div>
</section></div>
<section class="panel section-space" id="product-channels" aria-labelledby="pc-title">
<div class="section-heading"><h2 id="pc-title">Products by channel</h2><span class="badge">Top {{ $top->count() }} by units</span></div>
@if($top->isEmpty())<p class="empty-note">No items sold in this period.</p>@else
<ol class="pc-list">
@foreach($top as $item)
<li>
<div class="pc-head"><span class="pc-name">{{ $item->name }}@if($item->variant !== '')<small>{{ $item->variant }}</small>@endif</span><strong>{{ $item->units }} {{ $item->units === 1 ? 'unit' : 'units' }}</strong></div>
<div class="ch-split pc-split" aria-hidden="true">@foreach($item->channels as $ch => $u)<span style="width: {{ round($u / max(1, $item->units) * 100, 2) }}%; background: {{ $colorOf[$ch] ?? '#9a82b3' }}"></span>@endforeach</div>
<p class="pc-chips">@foreach($item->channels as $ch => $u)<span><i class="ch-dot" style="background: {{ $colorOf[$ch] ?? '#9a82b3' }}" aria-hidden="true"></i>{{ $ch }} {{ $u }}</span>@endforeach</p>
</li>
@endforeach
</ol>
<p class="report-note">Units on completed receipts in this period, split by where the customer bought.</p>
@endif
</section>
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
