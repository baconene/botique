@extends('layouts.admin')
@section('title', 'Performance')
@php
    $L = \App\Support\Look::class;
    $I = \App\Services\Pos\Finance\Insights::class;
    $m = fn ($c) => $L::money($c / 100);
    $sm = fn ($c) => ($c < 0 ? '−' : '').$L::money(abs($c) / 100);
    $delta = function ($a, $b, $lowerIsBetter = false) use ($I) {
        $d = $I::change($a, $b);
        if ($d === null) { return '<span class="delta">no earlier figure</span>'; }
        $good = $lowerIsBetter ? $d <= 0 : $d >= 0;
        return '<span class="delta '.($good ? 'up' : 'down').'">'.($d >= 0 ? '▲ ' : '▼ ').$I::pct(abs($d)).'</span>';
    };
    $rows = [
        ['Net result', 'net', false], ['Net sales', 'net_sales', false], ['Sales (incl. tax)', 'gross_sales', false], ['Cancelled orders', 'cancelled', true],
        ['Other income', 'other_income', false], ['Expenses', 'expenses', true], ['Money in', 'money_in', false], ['Money out', 'money_out', true],
    ];
    $len = max(count($now['daily']), count($before['daily']));
    $maxDay = max(1, collect($now['daily'])->max('sales'), collect($before['daily'])->max('sales'));
    $cumNow = 0; $cumBefore = 0;
    $prevByKey = fn ($list) => $list->keyBy('key');
@endphp
@section('content')
@include('admin.finance.head', ['title' => 'Performance'])

<p class="fin-versus"><strong>{{ $now['range']->label }}</strong> <span>compared with</span> <strong>{{ $before['range']->label }}</strong></p>

<section class="metric-grid report-kpis kpi-4" aria-label="Compared">
    <div class="stat featured"><span>Net result</span><strong>{{ $sm($now['net']) }}</strong><small>{!! $delta($now['net'], $before['net']) !!} was {{ $sm($before['net']) }}</small></div>
    <div class="stat"><span>Net sales</span><strong>{{ $m($now['net_sales']) }}</strong><small>{!! $delta($now['net_sales'], $before['net_sales']) !!} was {{ $m($before['net_sales']) }}</small></div>
    <div class="stat"><span>Expenses</span><strong>{{ $m($now['expenses']) }}</strong><small>{!! $delta($now['expenses'], $before['expenses'], true) !!} was {{ $m($before['expenses']) }}</small></div>
    <div class="stat"><span>Average order</span><strong>{{ $now['aov'] === null ? '—' : $m($now['aov']) }}</strong><small>@if ($now['aov'] !== null && $before['aov'] !== null){!! $delta($now['aov'], $before['aov']) !!} was {{ $m($before['aov']) }}@else{{ $now['kept_receipts'] }} receipts kept @endif</small></div>
</section>

<div class="fin-layout section-space">
<section class="panel" aria-labelledby="ins-title">
    <div class="section-heading"><div><span class="eyebrow">What changed</span><h2 id="ins-title">Insights</h2></div></div>
    @if (empty($insights))<p class="empty-note">Not enough activity in either period to compare yet.</p>@else
    <ul class="insights">@foreach ($insights as [$tone, $head, $detail])<li class="tone-{{ $tone }}"><strong>{{ $head }}</strong><span>{{ $detail }}</span></li>@endforeach</ul>@endif
</section>
<section class="panel" aria-labelledby="cmp-title">
    <div class="section-heading"><h2 id="cmp-title">Side by side</h2></div>
    <div class="table-scroll"><table class="data keep-table"><thead><tr><th></th><th class="num">Now</th><th class="num">Before</th><th class="num">Change</th></tr></thead><tbody>
        @foreach ($rows as [$label, $key, $low])
            <tr><th>{{ $label }}</th><td class="num">{{ $sm($now[$key]) }}</td><td class="num">{{ $sm($before[$key]) }}</td><td class="num">{!! $delta($now[$key], $before[$key], $low) !!}</td></tr>
        @endforeach
        <tr><th>Receipts</th><td class="num">{{ $now['receipts'] }}</td><td class="num">{{ $before['receipts'] }}</td><td class="num">{!! $delta($now['receipts'], $before['receipts']) !!}</td></tr>
        <tr><th>Cancellation rate</th><td class="num">{{ $I::pct($now['cancel_rate']) }}</td><td class="num">{{ $I::pct($before['cancel_rate']) }}</td><td></td></tr>
        <tr><th>Margin</th><td class="num">{{ $I::pct($now['margin']) }}</td><td class="num">{{ $I::pct($before['margin']) }}</td><td></td></tr>
    </tbody></table></div>
</section>
</div>

<section class="panel section-space" aria-labelledby="pace-title">
    <div class="section-heading"><div><span class="eyebrow">Day by day</span><h2 id="pace-title">Sales pace</h2></div><span class="badge">Day 1 = first day of each range</span></div>
    <div class="pair-chart fin-daily" role="img" aria-label="Net sales per day, this range next to the previous one. Exact figures are listed below.">
        @for ($i = 0; $i < $len; $i++)
            @php($a = $now['daily'][$i]['sales'] ?? 0)
            @php($b = $before['daily'][$i]['sales'] ?? 0)
            <div class="pair-col"><div class="pair-track">
                <span class="pair-sold" style="height: {{ max(0, $a) / $maxDay * 100 }}%" title="Day {{ $i + 1 }} now: {{ $m($a) }}"></span>
                <span class="pair-before" style="height: {{ max(0, $b) / $maxDay * 100 }}%" title="Day {{ $i + 1 }} before: {{ $m($b) }}"></span>
            </div>@if ($len <= 35)<small>{{ $i + 1 }}</small>@endif</div>
        @endfor
    </div>
    <ul class="where-legend"><li><i class="w-sold"></i>{{ $now['range']->label }}</li><li><i class="before-key"></i>{{ $before['range']->label }}</li></ul>
    <details class="chart-data"><summary>View the figures (running totals)</summary><div class="table-scroll"><table class="data"><thead><tr><th>Day</th><th class="num">Now</th><th class="num">Running</th><th class="num">Before</th><th class="num">Running</th></tr></thead><tbody>
        @for ($i = 0; $i < $len; $i++)
            @php($a = $now['daily'][$i]['sales'] ?? 0) @php($b = $before['daily'][$i]['sales'] ?? 0) @php($cumNow += $a) @php($cumBefore += $b)
            <tr><td>Day {{ $i + 1 }}</td><td class="num">{{ $sm($a) }}</td><td class="num">{{ $sm($cumNow) }}</td><td class="num">{{ $sm($b) }}</td><td class="num">{{ $sm($cumBefore) }}</td></tr>
        @endfor
    </tbody></table></div></details>
</section>

<div class="two-col section-space">
    @foreach (['channels' => ['By sales channel', 'net'], 'tenders' => ['By payment tender', 'net']] as $list => [$title, $field])
        @php($prev = $prevByKey($before[$list]))
        @php($keys = $now[$list]->pluck('key')->merge($before[$list]->pluck('key'))->unique())
        <section class="panel">
            <div class="section-heading"><h2>{{ $title }}</h2></div>
            @if ($keys->isEmpty())<p class="empty-note">Nothing to compare.</p>@else
            <div class="table-scroll"><table class="data keep-table"><thead><tr><th>{{ $list === 'channels' ? 'Channel' : 'Tender' }}</th><th class="num">Now</th><th class="num">Before</th><th class="num">Change</th></tr></thead><tbody>
                @foreach ($keys as $k)
                    @php($a = optional($now[$list]->firstWhere('key', $k))->net ?? 0)
                    @php($b = optional($prev->get($k))->net ?? 0)
                    <tr><td><strong>{{ $k }}</strong></td><td class="num">{{ $sm($a) }}</td><td class="num">{{ $sm($b) }}</td><td class="num">{!! $delta($a, $b) !!}</td></tr>
                @endforeach
            </tbody></table></div>@endif
        </section>
    @endforeach
</div>

<section class="panel" aria-labelledby="excat-title">
    <div class="section-heading"><h2 id="excat-title">Expenses by category</h2></div>
    @php($cats = $now['expense_categories']->pluck('key')->merge($before['expense_categories']->pluck('key'))->unique())
    @if ($cats->isEmpty())<p class="empty-note">No expenses recorded in either range.</p>@else
    <div class="table-scroll"><table class="data keep-table"><thead><tr><th>Category</th><th class="num">Now</th><th class="num">Before</th><th class="num">Change</th></tr></thead><tbody>
        @foreach ($cats as $k)
            @php($a = -(optional($now['expense_categories']->firstWhere('key', $k))->net ?? 0))
            @php($b = -(optional($before['expense_categories']->firstWhere('key', $k))->net ?? 0))
            <tr><td>{{ $k }}</td><td class="num">{{ $m($a) }}</td><td class="num">{{ $m($b) }}</td><td class="num">{!! $delta($a, $b, true) !!}</td></tr>
        @endforeach
    </tbody></table></div>@endif
</section>
@endsection
