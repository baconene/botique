@extends('layouts.admin')
@section('title', $product->name.' report')
@php
    $L = \App\Support\Look::class;
    $k = $kpis;
    $pct = fn ($v) => $v === null ? '—' : (round($v) == $v ? (int) $v : round($v, 1)).'%';
    $variant = trim($product->size.' / '.$product->color, ' /');
    $maxMonth = max(1, $monthly->max(fn ($m) => max($m['sold'], $m['sent'])));
    $reasons = \App\Http\Controllers\Web\InventoryController::REASONS;
    $me = auth('staff')->user();
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.reports.products') }}">Product reports</a> · {{ $product->category ?: 'Uncategorised' }}</span>
        <h1>{{ $product->name }}</h1>
        <p class="muted">{{ $variant ?: 'No size or colour' }} · <code>{{ $product->barcode }}</code> · {{ $product->price > 0 ? $L::money($product->price) : 'No price yet' }}</p>
    </div>
    <div class="report-actions">
        @if ($me->hasPermission('inventory.edit'))<a class="btn ghost" href="{{ route('admin.inventory.edit', $product) }}">Edit item</a>@endif
        <a class="btn ghost" href="{{ route('admin.inventory.index', ['q' => $product->barcode]) }}">Find in inventory</a>
        <button type="button" class="btn ghost print-report">Print</button>
    </div>
</div>
@include('admin.reports.nav')

<section class="metric-grid report-kpis kpi-4" aria-label="Key numbers">
    <div class="stat featured"><span>On hand in shop</span><strong>{{ $k['on_hand'] }}</strong><small>Reorder at {{ $product->reorder_level }}</small></div>
    <div class="stat"><span>Sold</span><strong>{{ $k['sold'] }}</strong><small>{{ $k['receipts'] }} {{ $k['receipts'] === 1 ? 'receipt' : 'receipts' }}@if ($k['sales'] > 0) · {{ $L::money($k['sales']) }}@endif</small></div>
    <div class="stat"><span>With external sellers</span><strong>{{ $k['held'] }}</strong><small>{{ $k['sent'] }} sent · {{ $k['returned'] }} returned</small></div>
    <div class="stat"><span>Sell-through</span><strong>{{ $pct($k['sell_through']) }}</strong><small>Sold ÷ (sold + on hand)</small></div>
</section>

<section class="panel section-space" aria-labelledby="where-title">
    <div class="section-heading"><div><span class="eyebrow">Where did it go</span><h2 id="where-title">Every piece accounted for</h2></div></div>
    @php($all = max(1, max(0, $k['on_hand']) + $k['sold'] + $k['held']))
    <div class="where-bar" role="img" aria-label="{{ max(0, $k['on_hand']) }} in the shop, {{ $k['sold'] }} sold, {{ $k['held'] }} with external sellers">
        <span class="w-shop" style="width: {{ max(0, $k['on_hand']) / $all * 100 }}%"></span><span class="w-sold" style="width: {{ $k['sold'] / $all * 100 }}%"></span><span class="w-held" style="width: {{ $k['held'] / $all * 100 }}%"></span>
    </div>
    <ul class="where-legend">
        <li><i class="w-shop"></i>In the shop <strong>{{ max(0, $k['on_hand']) }}</strong></li>
        <li><i class="w-sold"></i>Sold <strong>{{ $k['sold'] }}</strong></li>
        <li><i class="w-held"></i>With external sellers <strong>{{ $k['held'] }}</strong></li>
    </ul>
</section>

<section class="panel section-space" aria-labelledby="pmonth-title">
    <div class="section-heading"><div><h2 id="pmonth-title">Sold and sent per month</h2></div><span class="badge">Last 12 months</span></div>
    <div class="pair-chart" role="img" aria-label="Units sold and sent to sellers per month. Exact figures are listed below.">
        @foreach ($monthly as $mo)
            <div class="pair-col"><div class="pair-track">
                <span class="pair-sold" style="height: {{ $mo['sold'] / $maxMonth * 100 }}%" title="{{ $mo['long'] }}: {{ $mo['sold'] }} sold"></span>
                <span class="pair-sent" style="height: {{ $mo['sent'] / $maxMonth * 100 }}%" title="{{ $mo['long'] }}: {{ $mo['sent'] }} sent"></span>
            </div><small>{{ $mo['label'] }}</small></div>
        @endforeach
    </div>
    <ul class="where-legend"><li><i class="w-sold"></i>Sold</li><li><i class="w-held"></i>Sent to sellers</li></ul>
    <details class="chart-data"><summary>View the figures</summary><div class="table-scroll"><table class="data"><thead><tr><th>Month</th><th class="num">Sold</th><th class="num">Sent to sellers</th></tr></thead><tbody>
        @foreach ($monthly as $mo)<tr><td>{{ $mo['long'] }}</td><td class="num">{{ $mo['sold'] }}</td><td class="num">{{ $mo['sent'] }}</td></tr>@endforeach
    </tbody></table></div></details>
</section>

<div class="two-col section-space">
    <section class="panel" aria-labelledby="ch-title">
        <div class="section-heading"><h2 id="ch-title">Sales by channel</h2></div>
        @forelse ($channels as $c)
            <div class="mix-row"><span>{{ $c->channel }}</span><span class="bd-bar" aria-hidden="true"><span style="width: {{ $c->units / max(1, $k['sold']) * 100 }}%"></span></span><strong>{{ $c->units }}</strong><small>{{ $c->amount > 0 ? $L::money($c->amount) : '' }}</small></div>
        @empty<p class="empty-note">Not sold yet.</p>@endforelse
    </section>
    <section class="panel" aria-labelledby="sel-title">
        <div class="section-heading"><h2 id="sel-title">External sellers</h2></div>
        @forelse ($sellers as $s)
            <div class="mix-row"><span><a href="{{ route('admin.sellers.show', $s->seller_id) }}">{{ $s->seller }}</a></span><span class="bd-bar" aria-hidden="true"><span style="width: {{ $s->sent / max(1, $k['sent']) * 100 }}%"></span></span><strong>{{ $s->held }}</strong><small>held of {{ $s->sent }}</small></div>
        @empty<p class="empty-note">Never sent to an external seller.</p>@endforelse
    </section>
</div>

<section class="panel section-space" aria-labelledby="var-title">
    <div class="section-heading"><div><span class="eyebrow">Same design</span><h2 id="var-title">All sizes and colours</h2></div></div>
    <div class="table-scroll" role="region" aria-label="Sizes and colours" tabindex="0"><table class="data compact-cards"><thead><tr><th>Size / colour</th><th class="num">On hand</th><th class="num">Sold</th><th class="num">With sellers</th><th class="num">Sent to sellers</th></tr></thead><tbody>
    @foreach ($variants as $v)
        <tr class="{{ $v->id === $product->id ? 'is-current' : '' }}">
            <td><a href="{{ route('admin.reports.product', $v) }}"><i class="dot" style="background: {{ $L::swatch($v->color) }}"></i>{{ trim($v->size.' / '.$v->color, ' /') ?: '—' }}</a>@if ($v->id === $product->id) <span class="badge">This item</span>@endif</td>
            <td class="num"><span class="badge {{ $v->quantity <= 0 ? 'bad' : ($v->quantity <= $v->reorder_level ? 'warn' : 'ok') }}">{{ $v->quantity }}</span></td>
            <td class="num">{{ (int) $v->sold_units }}</td>
            <td class="num">{{ (int) $v->held_units }}</td>
            <td class="num">{{ (int) $v->sent_units }}</td>
        </tr>
    @endforeach
    </tbody><tfoot><tr><th>All</th><td class="num">{{ $variants->sum('quantity') }}</td><td class="num">{{ (int) $variants->sum('sold_units') }}</td><td class="num">{{ (int) $variants->sum('held_units') }}</td><td class="num">{{ (int) $variants->sum('sent_units') }}</td></tr></tfoot></table></div>
</section>

<div class="two-col section-space">
    <section class="panel" aria-labelledby="pp-title">
        <div class="section-heading"><h2 id="pp-title">Parcels with this item</h2></div>
        @if ($parcels->isEmpty())<p class="empty-note">Not on any parcel.</p>@else
        <div class="table-scroll"><table class="data keep-table"><thead><tr><th>Parcel</th><th>Seller</th><th class="num">Sent</th><th class="num">Back</th></tr></thead><tbody>
            @foreach ($parcels as $pp)
                <tr class="{{ $pp->status === 'cancelled' ? 'is-cancelled' : '' }}"><td><a href="{{ route('admin.parcels.show', $pp->code) }}">{{ $pp->code }}</a><small class="cell-sub">{{ \Illuminate\Support\Carbon::parse($pp->sent_on)->format('M j, Y') }}@if ($pp->status === 'cancelled') · cancelled @endif</small></td><td>{{ $pp->seller ?? '—' }}</td><td class="num">{{ $pp->quantity }}</td><td class="num">{{ $pp->returned }}</td></tr>
            @endforeach
        </tbody></table></div>@endif
    </section>
    <section class="panel" aria-labelledby="hist-title">
        <div class="section-heading"><h2 id="hist-title">Stock history</h2><span class="badge">{{ $history->total() }} changes</span></div>
        @if ($history->isEmpty())<p class="empty-note">No stock changes recorded.</p>@else
        <ol class="pd-history">
            @foreach ($history as $m)
                <li>
                    <strong class="pd-qty {{ $m->change_qty > 0 ? 'pd-in' : 'pd-out' }}">{{ $m->change_qty > 0 ? '+' : '−' }}{{ abs($m->change_qty) }}</strong>
                    <span class="pd-what">{{ $reasons[$m->reason] ?? ucfirst((string) $m->reason) }}
                        @if (str_starts_with((string) $m->reference, 'PCL-')) · <a href="{{ route('admin.parcels.show', $m->reference) }}">{{ $m->reference }}</a>
                        @elseif (in_array($m->reason, ['sale', 'refund'], true) && $m->reference) · <a href="{{ route('admin.pos.receipt', $m->reference) }}" target="_blank" rel="noopener">{{ $m->reference }}</a>@endif
                        <small>{{ \Illuminate\Support\Carbon::parse($m->created)->format('M j, Y · g:i A') }}@if (trim((string) $m->terminal) !== '') · {{ $m->terminal }}@endif</small></span>
                </li>
            @endforeach
        </ol>
        @include('admin.reports.pagination', ['paginator' => $history])
        @endif
    </section>
</div>
@endsection
