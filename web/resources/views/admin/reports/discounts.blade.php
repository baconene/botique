@extends('layouts.admin')
@section('title', 'Discounts')
@php
    $L = \App\Support\Look::class;
    $I = \App\Services\Pos\Finance\Insights::class;
    $m = fn ($c) => $L::money($c / 100);
    $k = $d['kpis'];
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Reports</span>
        <h1>Discounts</h1>
        <p class="muted">{{ $periodLabel }}@if ($f->tender) · {{ $f->tender }}@endif @if ($f->channel) · {{ $f->channel }}@endif — what was given away, on which channel, product and order.</p>
    </div>
    <div class="report-actions"><button type="button" class="btn ghost print-report">Print</button></div>
</div>
@include('admin.reports.nav')

<details class="panel filter-fold" @if ($f->count()) open @endif>
    <summary><span>Filters</span>@if ($f->count())<span class="badge">{{ $f->count() }} on</span>@else<span class="muted">This period · all tenders · all channels</span>@endif</summary>
    <form class="fold-row" method="get">
        <div class="field"><label for="period">Period</label><select id="period" name="period" onchange="document.querySelectorAll('.fin-custom').forEach(e => e.hidden = this.value !== 'custom')">
            @foreach (\App\Services\Pos\Finance\Filters::PERIODS as $pk => $pl)<option value="{{ $pk }}" @selected($f->period === $pk)>{{ $pl }}</option>@endforeach</select></div>
        <div class="field fin-custom" @if ($f->period !== 'custom') hidden @endif><label for="from">From</label><input id="from" type="date" name="from" value="{{ $f->range->from->toDateString() }}"></div>
        <div class="field fin-custom" @if ($f->period !== 'custom') hidden @endif><label for="to">To</label><input id="to" type="date" name="to" value="{{ $f->range->to->toDateString() }}"></div>
        <div class="field"><label for="tender">Payment tender</label><select id="tender" name="tender"><option value="">All tenders</option>@foreach ($tenders as $t)<option @selected($f->tender === $t)>{{ $t }}</option>@endforeach</select></div>
        <div class="field"><label for="channel">Sales channel</label><select id="channel" name="channel"><option value="">All channels</option>@foreach ($channels as $c)<option @selected($f->channel === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="fold-actions"><button class="btn accent">Show</button><a class="btn ghost" href="{{ route('admin.reports.discounts') }}">Reset</a></div>
    </form>
</details>

<section class="metric-grid report-kpis kpi-4" aria-label="Discount totals">
    <div class="stat featured"><span>Discounts given</span><strong>{{ $m($k['discounts']) }}</strong><small>{{ $I::pct($k['rate']) }} of {{ $m($k['before']) }} before discounts</small></div>
    <div class="stat"><span>Short payments</span><strong>{{ $m($k['short']) }}</strong><small>Channels that paid less than the total</small></div>
    <div class="stat"><span>Receipt discounts</span><strong>{{ $m($k['receipt']) }}</strong><small>% and peso discounts on the whole order</small></div>
    <div class="stat"><span>Item discounts</span><strong>{{ $m($k['item']) }}</strong><small>Lower prices on single items</small></div>
</section>
<p class="report-note" style="margin-top:-6px">{{ $k['discounted_orders'] }} of {{ $k['orders'] }} orders had a discount{{ $k['avg'] !== null ? ' · average '.$m($k['avg']).' per discounted order' : '' }}.</p>

<section class="panel section-space" aria-labelledby="dch-title">
    <div class="section-heading"><div><span class="eyebrow">Discounts received per channel</span><h2 id="dch-title">By sales channel</h2></div></div>
    @if ($d['channels']->isEmpty())<p class="empty-note">No sales in this period.</p>@else
    <div class="table-scroll" role="region" aria-label="Discounts by channel" tabindex="0"><table class="data compact-cards"><thead><tr><th>Channel</th><th class="num">Orders</th><th class="num">Before discounts</th><th class="num">Short payments</th><th class="num">Other receipt discounts</th><th class="num">Item discounts</th><th class="num">Total discounts</th><th class="num">Rate</th><th class="num">Paid</th></tr></thead><tbody>
    @foreach ($d['channels'] as $c)
        <tr>
            <td><a href="{{ route('admin.reports.discounts', array_merge($f->query(), ['channel' => $c->key])) }}"><strong>{{ $c->key }}</strong></a><small class="cell-sub">{{ $c->discounted }} discounted</small></td>
            <td class="num">{{ $c->orders }}</td><td class="num">{{ $m($c->before) }}</td>
            <td class="num">{{ $c->short ? $m($c->short) : '—' }}</td><td class="num">{{ $c->receipt - $c->short ? $m($c->receipt - $c->short) : '—' }}</td>
            <td class="num">{{ $c->item ? $m($c->item) : '—' }}</td><td class="num"><strong>{{ $m($c->discount) }}</strong></td>
            <td class="num">{{ $I::pct($c->rate) }}</td><td class="num">{{ $m($c->paid) }}</td>
        </tr>
    @endforeach
    </tbody></table></div>@endif
</section>

<div class="two-col section-space">
    <section class="panel" aria-labelledby="dpr-title">
        <div class="section-heading"><div><span class="eyebrow">Item discounts</span><h2 id="dpr-title">By product</h2></div></div>
        @if ($d['products']->isEmpty())<p class="empty-note">No item discounts in this period.</p>@else
        <div class="table-scroll"><table class="data keep-table"><thead><tr><th>Item</th><th class="num">Pieces</th><th class="num">Discount</th><th class="num hide-narrow">Rate</th></tr></thead><tbody>
            @foreach ($d['products'] as $p)
                <tr><td>@if ($p->product_id)<a href="{{ route('admin.reports.product', $p->product_id) }}"><strong>{{ $p->name }}</strong></a>@else<strong>{{ $p->name }}</strong>@endif<small class="cell-sub">{{ $p->variant ?: '—' }} · {{ $p->orders }} {{ $p->orders === 1 ? 'order' : 'orders' }}</small></td>
                    <td class="num">{{ $p->pieces }}</td><td class="num">{{ $m($p->discount) }}<small class="cell-sub">of {{ $m($p->list) }}</small></td><td class="num hide-narrow">{{ $I::pct($p->rate) }}</td></tr>
            @endforeach
        </tbody></table></div>@endif
    </section>
    <section class="panel" aria-labelledby="drs-title">
        <div class="section-heading"><div><span class="eyebrow">Peso discounts</span><h2 id="drs-title">By reason</h2></div></div>
        @forelse ($d['reasons'] as $x)
            <div class="mix-row"><span>{{ $x->key }}</span><span class="bd-bar" aria-hidden="true"><span style="width: {{ round($x->amount / max(1, $d['reasons']->max('amount')) * 100, 1) }}%"></span></span><strong>{{ $x->orders }}</strong><small>{{ $m($x->amount) }}</small></div>
        @empty<p class="empty-note">No peso discounts in this period.</p>@endforelse
    </section>
</div>

<section class="panel table-panel ledger-panel section-space" style="padding:0" aria-labelledby="dor-title">
    <div class="section-heading" style="padding:20px 20px 0"><div><span class="eyebrow">Which orders</span><h2 id="dor-title">Discounted orders</h2></div><span class="badge">{{ $d['orders']->count() }}</span></div>
    <div class="table-scroll" role="region" aria-label="Discounted orders" tabindex="0"><table class="data compact-cards"><thead><tr><th>Order</th><th>Channel · tender</th><th>Why</th><th class="num">Before</th><th class="num">Receipt discount</th><th class="num">Item discounts</th><th class="num">Paid</th></tr></thead><tbody>
    @forelse ($d['orders'] as $o)
        <tr>
            <td><a href="{{ route('admin.pos.receipt', $o->code) }}" target="_blank" rel="noopener"><strong>{{ $o->code }}</strong></a><small class="cell-sub">{{ $o->at->format('M j, Y · g:i A') }}@if ($o->cashier) · {{ $o->cashier }}@endif</small></td>
            <td>{{ $o->channel }}<small class="cell-sub">{{ $o->tender }}</small></td>
            <td>@if ($o->reason){{ $o->reason }}@elseif ($o->percent > 0){{ rtrim(rtrim(number_format($o->percent, 2), '0'), '.') }}% off @elseif ($o->item)Item price @else — @endif</td>
            <td class="num">{{ $m($o->before) }}</td><td class="num">{{ $o->receipt ? '−'.$m($o->receipt) : '—' }}</td><td class="num">{{ $o->item ? '−'.$m($o->item) : '—' }}</td>
            <td class="num"><strong>{{ $m($o->paid) }}</strong></td>
        </tr>
    @empty
        <tr><td class="empty-note">No discounted orders in this period.</td><td class="hide-narrow"></td><td class="hide-narrow"></td><td class="hide-narrow"></td><td class="hide-narrow"></td><td class="hide-narrow"></td><td class="hide-narrow"></td></tr>
    @endforelse
    </tbody></table></div>
</section>
<p class="report-note">Cancelled orders are left out. Item discounts are recorded for web POS sales; a price lowered at a Windows register is already in its total but is not broken out here. "Before discounts" includes tax.</p>
@endsection
