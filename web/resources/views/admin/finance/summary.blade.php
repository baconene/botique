@extends('layouts.admin')
@section('title', 'Financials')
@php
    $L = \App\Support\Look::class;
    $m = fn ($c) => $L::money($c / 100);
    $sm = fn ($c) => ($c < 0 ? '−' : '').$L::money(abs($c) / 100);
    $pct = fn ($v) => \App\Services\Pos\Finance\Insights::pct($v);
    $closing = $opening + $s['net'];
    $maxDay = max(1, collect($s['daily'])->max(fn ($d) => max($d['in'], $d['out'])));
@endphp
@section('content')
@include('admin.finance.head', ['title' => 'Summary'])

<section class="metric-grid report-kpis kpi-4" aria-label="Key numbers">
    <div class="stat featured"><span>Net result</span><strong>{{ $sm($s['net']) }}</strong><small>Money in − money out · margin {{ $pct($s['margin']) }}</small></div>
    <div class="stat"><span>Net sales</span><strong>{{ $m($s['net_sales']) }}</strong><small>{{ $s['receipts'] }} receipts · {{ $m($s['cancelled']) }} cancelled</small></div>
    <div class="stat"><span>Other income</span><strong>{{ $m($s['other_income']) }}</strong><small>Income adjustments</small></div>
    <div class="stat"><span>Expenses</span><strong>{{ $m($s['expenses']) }}</strong><small>{{ $pct($s['expense_ratio']) }} of income</small></div>
</section>

<div class="fin-layout section-space">
<section class="panel" aria-labelledby="pl-title">
    <div class="section-heading"><div><span class="eyebrow">Income and expenses</span><h2 id="pl-title">{{ $periodLabel }}</h2></div></div>
    <table class="data fin-statement">
        <tbody>
            <tr><th>Sales (incl. tax)</th><td class="num">{{ $m($s['gross_sales']) }}</td></tr>
            @if ($s['discounts'] > 0)<tr class="detail"><th><a href="{{ route('admin.reports.discounts', $f->query()) }}">Discounts given</a> <small>already taken off the sales above</small></th><td class="num">{{ $m($s['discounts']) }}</td></tr>@endif
            <tr class="minus"><th>Cancelled orders <small>{{ $s['cancel_count'] }}</small></th><td class="num">−{{ $m($s['cancelled']) }}</td></tr>
            <tr class="sub"><th>Net sales</th><td class="num">{{ $m($s['net_sales']) }}</td></tr>
            <tr><th>Other income</th><td class="num">{{ $m($s['other_income']) }}</td></tr>
            @foreach ($s['income_categories'] as $c)<tr class="detail"><th>{{ $c->key }}</th><td class="num">{{ $sm($c->net) }}</td></tr>@endforeach
            <tr class="sub"><th>Total income</th><td class="num">{{ $m($s['net_sales'] + $s['other_income']) }}</td></tr>
            <tr class="minus"><th>Expenses</th><td class="num">−{{ $m($s['expenses']) }}</td></tr>
            @foreach ($s['expense_categories'] as $c)<tr class="detail"><th>{{ $c->key }}</th><td class="num">{{ $sm($c->net) }}</td></tr>@endforeach
            <tr class="total"><th>Net result</th><td class="num">{{ $sm($s['net']) }}</td></tr>
        </tbody>
    </table>
    <p class="report-note">Sales include {{ $m($s['tax']) }} tax. A cancelled order counts on the day it was cancelled, so a sale from an earlier period can be cancelled in this one.</p>
</section>
<section class="panel fin-balance" aria-labelledby="bal-title">
    <span class="eyebrow">Running balance</span>
    <h2 id="bal-title">Cash position</h2>
    <dl>
        <div><dt>Opening balance</dt><dd>{{ $sm($opening) }}</dd></div>
        <div><dt>Money in</dt><dd class="amt-in">+{{ $m($s['money_in']) }}</dd></div>
        <div><dt>Money out</dt><dd class="amt-out">−{{ $m($s['money_out']) }}</dd></div>
        <div class="closing"><dt>Closing balance</dt><dd>{{ $sm($closing) }}</dd></div>
    </dl>
    <p class="report-note">Everything recorded before {{ $f->range->from->format('M j, Y') }} is the opening balance. <a href="{{ route('admin.finance.ledger', $f->query()) }}">See every entry in the ledger</a>.</p>
    <div class="fin-mini">
        <div><span>Average order</span><strong>{{ $s['aov'] === null ? '—' : $m($s['aov']) }}</strong></div>
        <div><span>Cancellation rate</span><strong>{{ $pct($s['cancel_rate']) }}</strong></div>
    </div>
</section>
</div>

<section class="panel section-space" aria-labelledby="daily-title">
    <div class="section-heading"><h2 id="daily-title">Money in and out per day</h2><span class="badge">{{ $f->range->days() }} days</span></div>
    @if ($s['money_in'] === 0 && $s['money_out'] === 0)
        <p class="empty-note">No money moved in this period.</p>
    @else
        <div class="pair-chart fin-daily" role="img" aria-label="Money in and out per day. Exact figures are listed below.">
            @foreach ($s['daily'] as $d)
                <div class="pair-col"><div class="pair-track">
                    <span class="pair-sold" style="height: {{ $d['in'] / $maxDay * 100 }}%" title="{{ $d['long'] }}: in {{ $m($d['in']) }}"></span>
                    <span class="pair-sent fin-out" style="height: {{ $d['out'] / $maxDay * 100 }}%" title="{{ $d['long'] }}: out {{ $m($d['out']) }}"></span>
                </div>@if ($f->range->days() <= 35)<small @class(['tick-minor' => ! ($loop->first || $loop->last || ($loop->iteration % 5 === 0 && $loop->remaining >= 2))])>{{ $d['label'] }}</small>@endif</div>
            @endforeach
        </div>
        <ul class="where-legend"><li><i class="w-sold"></i>Money in</li><li><i class="fin-out-key"></i>Money out</li></ul>
        <details class="chart-data"><summary>View the figures</summary><div class="table-scroll"><table class="data"><thead><tr><th>Day</th><th class="num">In</th><th class="num">Out</th><th class="num">Net</th></tr></thead><tbody>
            @foreach ($s['daily'] as $d)@if ($d['in'] || $d['out'])<tr><td>{{ $d['long'] }}</td><td class="num">{{ $m($d['in']) }}</td><td class="num">{{ $m($d['out']) }}</td><td class="num">{{ $sm($d['net']) }}</td></tr>@endif @endforeach
        </tbody></table></div></details>
    @endif
</section>

<div class="two-col section-space">
    <section class="panel" aria-labelledby="tender-title">
        <div class="section-heading"><div><span class="eyebrow">How money came in and went out</span><h2 id="tender-title">By payment tender</h2></div></div>
        @if ($s['tenders']->isEmpty())<p class="empty-note">No payments in this period.</p>@else
        <div class="table-scroll"><table class="data keep-table"><thead><tr><th>Tender</th><th class="num">In</th><th class="num">Out</th><th class="num">Net</th><th class="hide-narrow">Share of money in</th></tr></thead><tbody>
            @foreach ($s['tenders'] as $t)
                <tr><td><a href="{{ route('admin.finance.summary', array_merge($f->query(), ['tender' => $t->key === 'Not recorded' ? null : $t->key])) }}"><strong>{{ $t->key }}</strong></a><small class="cell-sub">{{ $t->sales }} {{ $t->sales === 1 ? 'sale' : 'sales' }}</small></td>
                    <td class="num">{{ $m($t->in) }}</td><td class="num">{{ $t->out ? '−'.$m($t->out) : '—' }}</td><td class="num"><strong>{{ $sm($t->net) }}</strong></td>
                    <td class="share-cell hide-narrow"><span class="bd-bar" aria-hidden="true"><span style="width: {{ round($t->share, 1) }}%"></span></span><small>{{ $pct($t->share) }}</small></td></tr>
            @endforeach
        </tbody></table></div>@endif
    </section>
    <section class="panel" aria-labelledby="channel-title">
        <div class="section-heading"><div><span class="eyebrow">Where sales came from</span><h2 id="channel-title">By sales channel</h2></div></div>
        @if ($s['channels']->isEmpty())<p class="empty-note">No sales in this period.</p>@else
        <div class="table-scroll"><table class="data keep-table"><thead><tr><th>Channel</th><th class="num">Sales</th><th class="num">Cancelled</th><th class="num">Net</th><th class="num hide-narrow">Discounts</th><th class="num hide-narrow">Avg order</th><th class="hide-narrow">Share</th></tr></thead><tbody>
            @foreach ($s['channels'] as $c)
                <tr><td><a href="{{ route('admin.finance.summary', array_merge($f->query(), ['channel' => $c->key])) }}"><strong>{{ $c->key }}</strong></a><small class="cell-sub">{{ $c->receipts }} receipts @if ($c->other) · {{ $m($c->other) }} other income @endif</small></td>
                    <td class="num">{{ $m($c->gross) }}</td><td class="num">{{ $c->cancelled ? '−'.$m($c->cancelled) : '—' }}</td><td class="num"><strong>{{ $sm($c->net) }}</strong></td>
                    <td class="num hide-narrow">@if ($c->discount)<a href="{{ route('admin.reports.discounts', array_merge($f->query(), ['channel' => $c->key])) }}">{{ $m($c->discount) }}</a>@else — @endif</td>
                    <td class="num hide-narrow">{{ $c->aov === null ? '—' : $m($c->aov) }}</td>
                    <td class="share-cell hide-narrow"><span class="bd-bar" aria-hidden="true"><span style="width: {{ max(0, round($c->share, 1)) }}%"></span></span><small>{{ $pct($c->share) }}</small></td></tr>
            @endforeach
        </tbody></table></div>@endif
    </section>
</div>

<details class="panel formula-notes">
    <summary>How these numbers are worked out</summary>
    <ul>
        <li><strong>Sales</strong> = receipt totals (after discounts, including tax) dated in the period, from the registers and the web POS.</li>
        <li><strong>Cancelled orders</strong> = totals of orders cancelled or refunded in the period. The sale stays on record; the cancellation is a separate entry.</li>
        <li><strong>Other income / Expenses</strong> = adjustments entered by hand. A cancelled adjustment stays, with a reversal that cancels it out.</li>
        <li><strong>Net result</strong> = net sales + other income − expenses. <strong>Margin</strong> = net result ÷ total income.</li>
        <li><strong>Periods</strong> follow the accounting cut-off in Settings (each period starts on day {{ $startDay }}).</li>
    </ul>
</details>
@endsection
