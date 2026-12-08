@extends('layouts.admin')
@section('title', 'Financial recap')
@php
    $L = \App\Support\Look::class;
    $I = \App\Services\Pos\Finance\Insights::class;
    $m = fn ($c) => $L::money($c / 100);
    $sm = fn ($c) => ($c < 0 ? '−' : '').$L::money(abs($c) / 100);
    $maxAbs = max(1, $periods->max(fn ($p) => max(abs($p['net']), $p['net_sales'] + $p['other_income'], $p['expenses'])));
    $t = $total;
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Reports · {{ $startDay === 1 ? 'calendar months' : 'periods start on day '.$startDay }}</span>
        <h1>Financial recap</h1>
        <p class="muted">The last {{ $n }} accounting periods: {{ $periods->first()['range']->label }} to {{ $periods->last()['range']->label }}.</p>
    </div>
    <div class="report-actions">
        <a class="btn ghost" href="{{ route('admin.finance.summary') }}">Open Financials</a>
        <button type="button" class="btn ghost print-report">Print</button>
    </div>
</div>
@include('admin.reports.nav')

<nav class="chip-row" aria-label="Number of periods">
    @foreach ([3, 6, 12] as $k)<a href="{{ route('admin.reports.financials', ['periods' => $k]) }}" @if ($n === $k) aria-current="true" @endif>Last {{ $k }} periods</a>@endforeach
</nav>

<section class="metric-grid report-kpis kpi-4" aria-label="Totals">
    <div class="stat featured"><span>Net result</span><strong>{{ $sm($t['net']) }}</strong><small>Margin {{ $I::pct($t['margin']) }}</small></div>
    <div class="stat"><span>Net sales</span><strong>{{ $m($t['net_sales']) }}</strong><small>{{ $t['receipts'] }} receipts · {{ $m($t['cancelled']) }} cancelled · <a href="{{ route('admin.reports.discounts', ['period' => 'custom', 'from' => $t['range']->from->toDateString(), 'to' => $t['range']->to->toDateString()]) }}">{{ $m($t['discounts']) }} discounts</a></small></div>
    <div class="stat"><span>Other income</span><strong>{{ $m($t['other_income']) }}</strong><small>Income adjustments</small></div>
    <div class="stat"><span>Expenses</span><strong>{{ $m($t['expenses']) }}</strong><small>{{ $I::pct($t['expense_ratio']) }} of income</small></div>
</section>

<div class="fin-layout section-space">
<section class="panel" aria-labelledby="trend-title">
    <div class="section-heading"><div><span class="eyebrow">Period by period</span><h2 id="trend-title">Income, expenses and result</h2></div></div>
    <div class="recap-chart" role="img" aria-label="Income, expenses and net result per period. Exact figures are in the table below.">
        @foreach ($periods as $p)
            @php($inc = $p['net_sales'] + $p['other_income'])
            <div class="recap-col">
                <div class="recap-track">
                    <span class="r-inc" style="height: {{ max(0, $inc) / $maxAbs * 100 }}%" title="{{ $p['range']->label }}: income {{ $m($inc) }}"></span>
                    <span class="r-exp" style="height: {{ $p['expenses'] / $maxAbs * 100 }}%" title="Expenses {{ $m($p['expenses']) }}"></span>
                    <span class="r-net {{ $p['net'] < 0 ? 'neg' : '' }}" style="height: {{ abs($p['net']) / $maxAbs * 100 }}%" title="Net {{ $sm($p['net']) }}"></span>
                </div>
                <small>{{ $p['range']->from->format($startDay === 1 ? 'M' : 'M j') }}</small>
            </div>
        @endforeach
    </div>
    <ul class="where-legend"><li><i class="w-sold"></i>Income</li><li><i class="fin-out-key"></i>Expenses</li><li><i class="w-held"></i>Net result (red when below zero)</li></ul>
</section>
<section class="panel" aria-labelledby="ins-title">
    <div class="section-heading"><div><span class="eyebrow">What the numbers say</span><h2 id="ins-title">Insights</h2></div></div>
    <ul class="insights">@foreach ($insights as [$tone, $head, $detail])<li class="tone-{{ $tone }}"><strong>{{ $head }}</strong><span>{{ $detail }}</span></li>@endforeach</ul>
</section>
</div>

<section class="panel section-space" aria-labelledby="table-title">
    <div class="section-heading"><h2 id="table-title">Recap by period</h2><span class="badge">Newest last</span></div>
    <div class="table-scroll" role="region" aria-label="Recap by period" tabindex="0"><table class="data compact-cards"><thead><tr><th>Period</th><th class="num">Receipts</th><th class="num">Sales</th><th class="num">Cancelled</th><th class="num">Net sales</th><th class="num">Other income</th><th class="num">Expenses</th><th class="num">Net result</th><th class="num">Margin</th><th class="num">vs before</th></tr></thead><tbody>
    @foreach ($periods as $i => $p)
        @php($prev = $i > 0 ? $periods[$i - 1]['net'] : null)
        @php($d = $prev === null ? null : $I::change($p['net'], $prev))
        <tr>
            <td><a href="{{ route('admin.finance.summary', ['period' => 'custom', 'from' => $p['range']->from->toDateString(), 'to' => $p['range']->to->toDateString()]) }}"><strong>{{ $p['range']->label }}</strong></a></td>
            <td class="num">{{ $p['receipts'] }}</td>
            <td class="num">{{ $m($p['gross_sales']) }}</td>
            <td class="num">{{ $p['cancelled'] ? '−'.$m($p['cancelled']) : '—' }}</td>
            <td class="num">{{ $m($p['net_sales']) }}</td>
            <td class="num">{{ $m($p['other_income']) }}</td>
            <td class="num">{{ $p['expenses'] ? '−'.$m($p['expenses']) : '—' }}</td>
            <td class="num"><strong class="{{ $p['net'] < 0 ? 'amt-out' : '' }}">{{ $sm($p['net']) }}</strong></td>
            <td class="num">{{ $I::pct($p['margin']) }}</td>
            <td class="num">@if ($d === null)—@else<span class="delta {{ $d >= 0 ? 'up' : 'down' }}">{{ $d >= 0 ? '▲' : '▼' }} {{ $I::pct(abs($d)) }}</span>@endif</td>
        </tr>
    @endforeach
    </tbody><tfoot><tr><th>Total</th><td class="num">{{ $t['receipts'] }}</td><td class="num">{{ $m($t['gross_sales']) }}</td><td class="num">−{{ $m($t['cancelled']) }}</td><td class="num">{{ $m($t['net_sales']) }}</td><td class="num">{{ $m($t['other_income']) }}</td><td class="num">−{{ $m($t['expenses']) }}</td><td class="num">{{ $sm($t['net']) }}</td><td class="num">{{ $I::pct($t['margin']) }}</td><td></td></tr></tfoot></table></div>
</section>

<section class="panel section-space" aria-labelledby="ch-title">
    <div class="section-heading"><div><span class="eyebrow">Summary per channel</span><h2 id="ch-title">Net sales by channel, per period</h2></div></div>
    @if ($channelNames->isEmpty())<p class="empty-note">No sales yet.</p>@else
    <div class="table-scroll" role="region" aria-label="Channels by period" tabindex="0"><table class="data compact-cards"><thead><tr><th>Period</th>@foreach ($channelNames as $c)<th class="num">{{ $c }}</th>@endforeach</tr></thead><tbody>
        @foreach ($periods as $p)
            <tr><td>{{ $p['range']->label }}</td>@foreach ($channelNames as $c)@php($row = $p['channels']->firstWhere('key', $c))<td class="num">{{ $row ? $sm($row->net) : '—' }}</td>@endforeach</tr>
        @endforeach
    </tbody><tfoot><tr><th>Total</th>@foreach ($channelNames as $c)@php($row = $t['channels']->firstWhere('key', $c))<td class="num">{{ $row ? $sm($row->net) : '—' }}@if ($row)<small class="cell-sub">{{ $I::pct($row->share) }} · {{ $row->receipts }} receipts @if ($row->discount) · {{ $m($row->discount) }} discounts @endif</small>@endif</td>@endforeach</tr></tfoot></table></div>@endif
</section>

<div class="two-col section-space">
    <section class="panel" aria-labelledby="tn-title">
        <div class="section-heading"><h2 id="tn-title">Payment tenders, all periods</h2></div>
        @forelse ($t['tenders'] as $x)
            <div class="mix-row"><span>{{ $x->key }}</span><span class="bd-bar" aria-hidden="true"><span style="width: {{ round($x->share, 1) }}%"></span></span><strong>{{ $I::pct($x->share) }}</strong><small>{{ $sm($x->net) }}</small></div>
        @empty<p class="empty-note">No payments yet.</p>@endforelse
    </section>
    <section class="panel" aria-labelledby="ex-title">
        <div class="section-heading"><h2 id="ex-title">Where the money went</h2></div>
        @php($exTotal = max(1, $t['expenses']))
        @forelse ($t['expense_categories'] as $x)
            <div class="mix-row"><span>{{ $x->key }}</span><span class="bd-bar" aria-hidden="true"><span style="width: {{ max(0, round(-$x->net / $exTotal * 100, 1)) }}%"></span></span><strong>{{ $I::pct(-$x->net / $exTotal * 100) }}</strong><small>{{ $m(-$x->net) }}</small></div>
        @empty<p class="empty-note">No expenses recorded yet. Add them under Financials → + Expense.</p>@endforelse
    </section>
</div>
<p class="report-note">Same formulas as Financials → Summary. Periods follow the accounting cut-off in Settings. A cancelled order counts in the period it was cancelled.</p>
@endsection
