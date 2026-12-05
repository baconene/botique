@extends('layouts.admin')
@section('title', 'Sales reports')
@php
    $L = \App\Support\Look::class;
    $R = \App\Services\Pos\Reports\SalesReport::class;
    $m = fn ($cents) => $L::money(($cents ?? 0) / 100);
    $now = $report->current();
    $before = $report->previous();
    $last = $report->end->copy()->subDay();
    $prevLast = $report->start->copy()->subDay();
    $range = $report->start->isSameDay($last) ? $report->start->format('M j, Y') : $report->start->format('M j').' – '.$last->format('M j, Y');
    $prevRange = $report->prevStart->isSameDay($prevLast) ? $report->prevStart->format('M j, Y') : $report->prevStart->format('M j').' – '.$prevLast->format('M j, Y');
    $query = request()->except('page');
    $from = $report->start->toDateString();
    $to = $last->toDateString();
    $activePreset = collect($presets)->search(fn ($p) => $p[0] === $from && $p[1] === $to);
    $breakdowns = $report->breakdowns();
    $active = $report->activeFilters();
    $insights = $report->insights($m);
    $issued = $report->refundsIssued();
    $gp = $report->grossProfit();
    $top = $report->topProducts();
    $trend = $report->trend();
    $ledger = $report->ledgerTotals();
    $channelItems = $report->channelItems();
    $productChannels = $report->productChannels();
    $palette = ['#6d3f6b', '#58aeb2', '#d29a5b', '#b48bb0', '#7f9a5b', '#c96f7a', '#4f6d8f', '#a8875c'];
    $colorOf = $breakdowns['channel']->pluck('key')->values()->mapWithKeys(fn ($c, $i) => [$c => $palette[$i % count($palette)]]);
    $delta = function ($nowV, $beforeV, bool $hasPrev) use ($R) {
        if (! $hasPrev) return 'No sales in the previous period';
        $c = $R::change($nowV, $beforeV);
        if ($c === null) return $nowV ? 'Previous period: none' : 'Same as previous period';
        if (abs($c) < 0.5) return 'About the same as previous';
        return ($c > 0 ? 'Up ' : 'Down ').$R::pct(abs($c)).' vs previous';
    };
    $hasPrev = $before['receipts'] > 0 || $before['refunded_receipts'] > 0;
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Reports</span>
        <h1>Sales</h1>
        <p class="muted">{{ $range }} · {{ $report->days }} {{ $report->days === 1 ? 'day' : 'days' }} · {{ config('app.timezone') }} time</p>
    </div>
    <div class="report-actions">
        <a class="btn" href="{{ route('admin.reports.sales.export', $query) }}">Download CSV</a>
        <button type="button" class="btn ghost print-report">Print</button>
    </div>
</div>
@include('admin.reports.nav')

{{-- Dates first: quick presets, custom range tucked away. --}}
<section class="report-period" aria-label="Report period">
    <nav class="preset-row" aria-label="Quick date ranges">
        @foreach ($presets as $label => [$pf, $pt])
            <a href="{{ route('admin.reports.sales', array_filter(array_merge($query, ['from' => $pf, 'to' => $pt]))) }}" @if ($activePreset === $label) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <details class="report-dates" @if ($activePreset === false || $errors->any()) open @endif>
        <summary>Custom dates</summary>
        <form method="get" class="report-filters">
            @foreach (array_intersect_key($query, $R::FILTERS) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <div class="field"><label for="from">From</label><input type="date" id="from" name="from" value="{{ $from }}" required></div>
            <div class="field"><label for="to">To</label><input type="date" id="to" name="to" value="{{ $to }}" required></div>
            <button class="btn accent">Show these dates</button>
        </form>
    </details>
</section>

@if ($now['receipts'] > 0 && $now['receipts'] < $R::LOW_VOLUME)
    <p class="report-flag" role="note"><strong>Low volume:</strong> {{ $now['receipts'] }} paid {{ $R::plural($now['receipts'], 'receipt') }} in this period, so a single sale moves the percentages a lot.</p>
@endif

<div class="report-flow">
{{-- Key numbers --}}
<section class="metric-grid report-kpis" aria-label="Key numbers">
    <div class="stat featured"><span>Net sales (excl. tax)</span><strong>{{ $m($now['net']) }}</strong><small>{{ $delta($now['net'], $before['net'], $hasPrev) }}</small></div>
    <div class="stat"><span>Paid receipts</span><strong>{{ number_format($now['receipts']) }}</strong><small>{{ $delta($now['receipts'], $before['receipts'], $hasPrev) }}</small></div>
    <div class="stat"><span>Average order</span><strong>{{ $now['aov'] === null ? '—' : $m($now['aov']) }}</strong><small>{{ $now['aov'] === null ? 'No paid receipts' : $delta($now['aov'], $before['aov'], $hasPrev && $before['aov'] !== null) }}</small></div>
    <div class="stat"><span>Discounts given</span><strong>{{ $m($now['discounts']) }}</strong><small>{{ $delta($now['discounts'], $before['discounts'], $hasPrev) }}</small></div>
    <div class="stat"><span>Refunded later</span><strong>{{ $m($now['refunded']) }}</strong><small>{{ $now['refunded_receipts'] }} {{ $R::plural($now['refunded_receipts'], 'receipt') }} sold in this period</small></div>
</section>
<p class="report-note">Compared with the previous {{ $report->days }} {{ $report->days === 1 ? 'day' : 'days' }} ({{ $prevRange }}): net sales {{ $m($before['net']) }} from {{ $before['receipts'] }} paid {{ $R::plural($before['receipts'], 'receipt') }}. Tax collected this period: {{ $m($now['tax']) }}; total collected incl. tax: {{ $m($now['collected']) }}.</p>

@if ($now['receipts'] === 0)
    <section class="panel empty-state">
        <h2>No completed sales in this period</h2>
        <p class="muted">@if ($now['refunded_receipts'] > 0){{ $now['refunded_receipts'] }} {{ $R::plural($now['refunded_receipts'], 'receipt') }} from these dates {{ $now['refunded_receipts'] === 1 ? 'was' : 'were' }} refunded, so nothing counts toward net sales. @endif Try another date range above.</p>
    </section>
@else
    {{-- What changed --}}
    <section class="panel insights" aria-labelledby="insights-title">
        <h2 id="insights-title">What changed</h2>
        <ul>@foreach ($insights as $line)<li>{{ $line }}</li>@endforeach</ul>
    </section>

    <div class="report-split">
        <section class="panel" aria-labelledby="trend-title">
            <div class="section-heading"><h2 id="trend-title">Net sales by {{ $report->days > 62 ? 'week' : 'day' }}</h2><span class="badge">Excl. tax</span></div>
            @php($peak = max(1, collect($trend)->max('net')))
            <div class="trend-chart" aria-hidden="true">
                @foreach ($trend as $b)
                    <div class="trend-col" title="{{ $b['label'] }}: {{ $m($b['net']) }} ({{ $b['receipts'] }})"><span class="trend-bar" style="height: {{ round($b['net'] / $peak * 100, 1) }}%"></span></div>
                @endforeach
            </div>
            <div class="trend-axis" aria-hidden="true"><span>{{ $trend[0]['label'] }}</span><span>{{ end($trend)['label'] }}</span></div>
            <details class="chart-data"><summary>View the figures</summary>
                <div class="table-scroll"><table class="data"><thead><tr><th>{{ $report->days > 62 ? 'Week' : 'Day' }}</th><th class="num">Paid receipts</th><th class="num">Net sales</th></tr></thead><tbody>
                @foreach ($trend as $b)<tr><td>{{ $b['label'] }}</td><td class="num">{{ $b['receipts'] }}</td><td class="num">{{ $m($b['net']) }}</td></tr>@endforeach
                </tbody></table></div>
            </details>
        </section>

        <section class="panel" aria-labelledby="top-title">
            <h2 id="top-title">Top products</h2>
            <p class="panel-note">Line revenue after receipt discounts, excl. tax. Refunded receipts left out.</p>
            <div class="top-lists">
                @foreach (['by_revenue' => 'By revenue', 'by_units' => 'By units'] as $key => $title)
                    <div>
                        <h3>{{ $title }}</h3>
                        <ol class="top-list">
                            @foreach ($top[$key] as $row)
                                <li><span>{{ $row['name'] }}@if ($row['variant'] !== '')<small>{{ $row['variant'] }}</small>@endif</span><strong>{{ $key === 'by_revenue' ? $m($row['revenue']) : $row['units'].' '.$R::plural($row['units'], 'unit') }}</strong></li>
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    {{-- Three different questions about the same paid receipts; each list adds up to net sales. --}}
    <section class="section-space" aria-labelledby="breakdown-title">
        <div class="section-heading"><h2 id="breakdown-title">Where sales came from, where they were recorded, how they were paid</h2></div>
        <p class="report-note">Each list splits the same {{ $now['receipts'] }} paid {{ $R::plural($now['receipts'], 'receipt') }} ({{ $m($now['net']) }} net) a different way, so each adds up to net sales on its own. Choose a row to filter the receipt list below.</p>
        <div class="breakdown-grid">
            @foreach ([
                'channel' => ['Sales channel', 'Where the customer bought. Receipts with no channel (Windows register sales) count as In store.'],
                'terminal' => ['Recorded at', 'The register or terminal saved on the receipt. This is where it was entered, not where the customer bought.'],
                'cashier' => ['Recorded by', 'The staff member signed in when the receipt was recorded.'],
                'payment' => ['Payment method', 'How the customer paid, including tenders no longer offered.'],
            ] as $dim => [$title, $help])
                <section class="panel breakdown" aria-labelledby="bd-{{ $dim }}">
                    <h3 id="bd-{{ $dim }}">{{ $title }}</h3>
                    <p class="panel-note">{{ $help }}</p>
                    <ul class="bd-list">
                        @foreach ($breakdowns[$dim] as $row)
                            @php($on = ($report->filters[$dim] ?? null) === $row['key'])
                            <li><a class="bd-row {{ $row['key'] === $R::NOT_RECORDED ? 'is-unknown' : '' }}" href="{{ route('admin.reports.sales', array_filter(array_merge($query, [$dim => $on ? null : $row['key']]))) }}#receipts" @if ($on) aria-current="true" @endif>
                                <span class="bd-label">@if ($dim === 'channel')<i class="ch-dot" style="background: {{ $colorOf[$row['key']] ?? '#9a82b3' }}" aria-hidden="true"></i>@endif{{ $row['label'] }}<small>{{ $row['receipts'] }} {{ $R::plural($row['receipts'], 'receipt') }}@if ($dim === 'channel') · {{ $channelItems[$row['key']] ?? 0 }} {{ $R::plural($channelItems[$row['key']] ?? 0, 'item') }}@endif</small></span>
                                <span class="bd-amount">{{ $m($row['net']) }}<small>{{ $R::pct($row['share'] ?? 0) }}</small></span>
                                <span class="bd-bar" aria-hidden="true"><span style="width: {{ round($row['share'] ?? 0, 1) }}%"></span></span>
                            </a></li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </section>

    <section class="panel section-space" id="product-channels" aria-labelledby="pc-title">
        <div class="section-heading"><h2 id="pc-title">Products by channel</h2><span class="badge">Top {{ $productChannels->count() }} by units</span></div>
        <ol class="pc-list">
            @foreach ($productChannels as $item)
                <li>
                    <div class="pc-head"><span class="pc-name">{{ $item['name'] }}@if ($item['variant'] !== '')<small>{{ $item['variant'] }}</small>@endif</span><strong>{{ $item['units'] }} {{ $R::plural($item['units'], 'unit') }}</strong></div>
                    <div class="ch-split pc-split" aria-hidden="true">@foreach ($item['channels'] as $ch => $u)<span style="width: {{ round($u / max(1, $item['units']) * 100, 2) }}%; background: {{ $colorOf[$ch] ?? '#9a82b3' }}"></span>@endforeach</div>
                    <p class="pc-chips">@foreach ($item['channels'] as $ch => $u)<span><i class="ch-dot" style="background: {{ $colorOf[$ch] ?? '#9a82b3' }}" aria-hidden="true"></i>{{ $ch }} {{ $u }}</span>@endforeach</p>
                </li>
            @endforeach
        </ol>
        <p class="report-note">Units on paid receipts in this period, split by where the customer bought. Receipts with no channel count as In store.</p>
    </section>

    <div class="report-split section-space">
        <section class="panel" aria-labelledby="gp-title">
            <div class="section-heading"><h2 id="gp-title">Gross profit</h2>
                <span class="badge {{ ['complete' => 'ok', 'incomplete' => 'warn', 'missing' => 'bad'][$gp['status']] ?? '' }}">{{ ['complete' => 'All costs recorded', 'incomplete' => 'Incomplete', 'missing' => 'No costs recorded'][$gp['status']] ?? '' }}</span></div>
            @if ($gp['status'] === 'missing')
                <p class="muted">None of the {{ $gp['units'] }} units sold in this period have a cost recorded at the time of sale (sales from before version 1.8, items without a cost, or custom charges), so gross profit can't be worked out. Today's costs are not used for past sales.</p>
            @else
                <dl class="figure-list">
                    <div><dt>Revenue with a recorded cost</dt><dd>{{ $m($gp['costed_revenue']) }}</dd></div>
                    <div><dt>Cost of those goods</dt><dd>{{ $m($gp['cogs']) }}</dd></div>
                    <div><dt>Gross profit</dt><dd>{{ $m($gp['gross_profit']) }}</dd></div>
                    <div><dt>Gross margin</dt><dd>{{ $gp['margin'] === null ? '—' : $R::pct($gp['margin']) }}</dd></div>
                </dl>
                <p class="panel-note">Covers {{ $R::pct($gp['coverage'] ?? 0) }} of line revenue ({{ $gp['costed_units'] }} of {{ $gp['units'] }} units). @if ($gp['status'] === 'incomplete')The rest was sold without a recorded cost and is left out, not costed at today's prices. @endif Gross profit is before expenses; it is not net profit.</p>
            @endif
        </section>

        <section class="panel" aria-labelledby="refund-title">
            <h2 id="refund-title">Refunds</h2>
            <dl class="figure-list">
                <div><dt>Sold in this period, refunded later <small>by sale date</small></dt><dd>{{ $m($now['refunded']) }}<small>{{ $now['refunded_receipts'] }} {{ $R::plural($now['refunded_receipts'], 'receipt') }}</small></dd></div>
                <div><dt>Refunds issued in this period <small>by refund date</small></dt><dd>{{ $m($issued['amount']) }}<small>{{ $issued['receipts'] }} {{ $R::plural($issued['receipts'], 'receipt') }}@if ($issued['from_earlier']), {{ $issued['from_earlier'] }} from earlier sales @endif</small></dd></div>
            </dl>
            <p class="panel-note">Amounts include tax. Net sales already leave out refunded receipts (by the day they were sold), so neither figure is subtracted again.</p>
        </section>
    </div>
@endif

{{-- Receipt list --}}
<section class="panel section-space" id="receipts" aria-labelledby="receipts-title">
    <div class="section-heading"><h2 id="receipts-title">Receipts</h2><span class="badge">{{ $receipts->total() }} {{ $R::plural($receipts->total(), 'receipt') }}</span></div>
    @if ($active)
        <div class="filter-chips" aria-label="Active filters">
            @foreach ($active as $dim => $f)
                <a class="chip" href="{{ route('admin.reports.sales', array_filter(array_merge($query, [$dim => null]))) }}#receipts" aria-label="Remove filter {{ $f['name'] }}: {{ $f['label'] }}">{{ $f['name'] }}: <strong>{{ $f['label'] }}</strong> <span aria-hidden="true">×</span></a>
            @endforeach
            <a class="text-link" href="{{ route('admin.reports.sales', ['from' => $from, 'to' => $to]) }}#receipts">Clear filters</a>
        </div>
    @endif
    <p class="report-note">{{ $active ? 'Matching receipts' : 'All receipts' }}: {{ $ledger['paid'] }} paid, {{ $m($ledger['net']) }} net excl. tax ({{ $m($ledger['collected']) }} incl. tax)@if ($ledger['refunded'])<span>; {{ $ledger['refunded'] }} refunded ({{ $m($ledger['refunded_amount']) }}), not counted</span>@endif. Choose a receipt to see what was bought and who recorded it. Filters apply to this list and the CSV download; the summary above always covers every receipt in the period.</p>
    <div class="table-scroll" role="region" aria-label="Receipts"><table class="data ledger keep-table"><thead><tr><th>Receipt</th><th class="hide-narrow">Sales channel</th><th class="hide-narrow">Payment</th><th>Status</th><th class="num">Net</th><th><span class="visually-hidden">Details</span></th></tr></thead><tbody>
    @forelse ($receipts as $r)
        @php($detail = route('admin.reports.sales.receipt', $r->code))
        <tr class="ledger-row {{ $r->refunded ? 'is-refunded' : '' }}" data-detail-url="{{ $detail }}">
            <td><a href="{{ route('admin.pos.receipt', $r->code) }}" data-detail-url="{{ $detail }}" aria-label="Receipt {{ $r->code }}, details">{{ $r->code }}</a><small class="cell-sub">{{ \Illuminate\Support\Carbon::parse($r->sale_date)->format('M j, g:i A') }}</small></td>
            <td class="hide-narrow">{{ $R::label($r->channel_key) }}</td>
            <td class="hide-narrow">{{ $R::label($r->payment_key) }}</td>
            <td><span class="badge {{ $r->refunded ? 'bad' : 'ok' }}">{{ $r->refunded ? 'Refunded' : 'Paid' }}</span></td>
            <td class="num"><strong>{{ $m($r->net_c) }}</strong></td>
            <td class="ledger-go" aria-hidden="true">›</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty-note">{{ $active ? 'No receipts match these filters in this period.' : 'No receipts in this period.' }}</td></tr>
    @endforelse
    </tbody></table></div>
    @include('admin.reports.pagination', ['paginator' => $receipts])
</section>

</div>

<details class="panel formula-notes">
    <summary>How these numbers are worked out</summary>
    <ul>
        <li><strong>Net sale</strong> of a receipt = total − tax = subtotal − receipt discount. <strong>Net sales</strong> = net sale of every paid receipt dated in the period.</li>
        <li><strong>Paid receipts</strong> are receipts dated in the period that have not been refunded. <strong>Average order</strong> = net sales ÷ paid receipts.</li>
        <li><strong>Refunded later</strong> counts receipts sold in the period that were refunded at any time; they are already left out of net sales. <strong>Refunds issued</strong> uses the refund date, so it can include earlier sales. Neither is subtracted again.</li>
        <li><strong>Line revenue</strong> = unit price × quantity minus the line's share of the receipt discount, excl. tax. <strong>Gross profit</strong> = line revenue − cost recorded at the time of sale, for lines that have one. Costs are never filled in from today's product costs.</li>
        <li><strong>Previous period</strong> = the same number of days just before the selected dates. Percent changes are not shown when the previous period had no sales.</li>
        <li>Days run from midnight to midnight in the shop's timezone ({{ config('app.timezone') }}). Receipts with no sales channel count as In store; a blank register or cashier shows as Not recorded.</li>
    </ul>
</details>
@include('admin.reports.detail-drawer')
@endsection
