@extends('layouts.admin')
@section('title', 'Inventory reports')
@php
    $L = \App\Support\Look::class;
    $m = fn ($cents) => $L::money(($cents ?? 0) / 100);
    $s = $summary;
    $pct = fn ($v) => $v === null ? '—' : (round($v) == $v ? (int) $v : round($v, 1)).'%';
    $query = request()->except('page');
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Reports</span>
        <h1>Inventory</h1>
        <p class="muted">Stock on hand right now · {{ now()->format('M j, Y g:i A') }} {{ config('app.timezone') }}</p>
    </div>
    <div class="report-actions">
        <a class="btn" href="{{ route('admin.reports.inventory.export', $query) }}">Download CSV</a>
        <button type="button" class="btn ghost print-report">Print</button>
    </div>
</div>
@include('admin.reports.nav')

@php($filterCount = (($filters['q'] ?? '') !== '' ? 1 : 0) + (($filters['category'] ?? '') !== '' ? 1 : 0) + (($filters['stock'] ?? 'all') !== 'all' ? 1 : 0) + (($filters['cost'] ?? 'all') !== 'all' ? 1 : 0))
<details class="panel filter-fold" @if ($filterCount) open @endif>
    <summary><span>Filters</span>@if ($filterCount)<span class="badge">{{ $filterCount }} on</span>@else<span class="muted">Search, category, stock status, cost</span>@endif</summary>
    <form class="inv-filters" method="get">
        <div class="field inv-search"><label for="q">Find an item</label><input type="search" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, barcode, brand, size or color" maxlength="200"></div>
        <div class="inv-more-grid">
            <div class="field"><label for="category">Category</label><select id="category" name="category"><option value="">All categories</option>@foreach ($categories as $category)<option @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>@endforeach</select></div>
            <div class="field"><label for="stock">Stock status</label><select id="stock" name="stock">
                <option value="all">All stock</option>
                <option value="low" @selected(($filters['stock'] ?? '') === 'low')>Low or out of stock</option>
                <option value="out" @selected(($filters['stock'] ?? '') === 'out')>Out of stock</option>
                <option value="negative" @selected(($filters['stock'] ?? '') === 'negative')>Negative stock</option>
            </select></div>
            <div class="field"><label for="cost">Cost</label><select id="cost" name="cost">
                <option value="all">All items</option>
                <option value="missing" @selected(($filters['cost'] ?? '') === 'missing')>Cost not recorded</option>
                <option value="check" @selected(($filters['cost'] ?? '') === 'check')>Cost above price</option>
            </select></div>
        </div>
        <div class="inv-actions"><button class="btn accent">Show items</button><a class="btn ghost" href="{{ route('admin.reports.inventory') }}">Reset</a></div>
    </form>
</details>

<section class="metric-grid report-kpis kpi-4" aria-label="Stock value">
    <div class="stat featured"><span>Units on hand</span><strong>{{ number_format($s['units']) }}</strong><small>{{ $s['skus'] }} {{ $s['skus'] === 1 ? 'SKU' : 'SKUs' }} (size / color variants)</small></div>
    <div class="stat"><span>Stock at cost</span><strong>{{ $s['units'] > 0 && ! $s['costed_units'] ? '—' : $m($s['cost_value']) }}</strong><small>{{ $s['costed_units'] }} units with a recorded cost ({{ $pct($s['coverage']) }})</small></div>
    <div class="stat"><span>Stock at retail</span><strong>{{ $m($s['retail_value']) }}</strong><small>All units on hand, current prices</small></div>
    <div class="stat"><span>Markup on costed stock</span><strong>{{ $s['markup'] === null ? '—' : $m($s['markup']) }}</strong><small>Retail − cost, same items. Not profit</small></div>
</section>

@if ($s['missing_cost_skus'] || $s['negative_skus'] || $s['check_skus'] || $s['low_skus'] || $s['out_skus'])
    <section class="panel attention" aria-labelledby="attention-title">
        <h2 id="attention-title">Needs a look</h2>
        <ul class="attention-list">
            @if ($s['missing_cost_skus'])<li><a href="{{ route('admin.reports.inventory', array_merge($query, ['cost' => 'missing'])) }}#stock-detail"><strong>{{ $s['missing_cost_skus'] }} {{ $s['missing_cost_skus'] === 1 ? 'SKU' : 'SKUs' }} without a cost</strong> ({{ $s['missing_cost_units'] }} units). Left out of "Stock at cost", not counted as zero.</a></li>@endif
            @if ($s['negative_skus'])<li><a href="{{ route('admin.reports.inventory', array_merge($query, ['stock' => 'negative'])) }}#stock-detail"><strong>{{ $s['negative_skus'] }} {{ $s['negative_skus'] === 1 ? 'SKU' : 'SKUs' }} with negative stock</strong> ({{ $s['negative_units'] }} units below zero). Left out of both values until recounted.</a></li>@endif
            @if ($s['check_skus'])<li><a href="{{ route('admin.reports.inventory', array_merge($query, ['cost' => 'check'])) }}#stock-detail"><strong>{{ $s['check_skus'] }} {{ $s['check_skus'] === 1 ? 'SKU' : 'SKUs' }} cost more than their price.</strong> Check the cost or price.</a></li>@endif
            @if ($s['low_skus'] || $s['out_skus'])<li><a href="{{ route('admin.reports.inventory', array_merge($query, ['stock' => 'low'])) }}#stock-detail"><strong>{{ $s['low_skus'] }} low and {{ $s['out_skus'] }} out of stock</strong> at or below their reorder level.</a></li>@endif
        </ul>
    </section>
@endif

<section class="panel section-space" aria-labelledby="cat-title">
    <div class="section-heading"><h2 id="cat-title">Stock by category</h2></div>
    @if ($breakdown->isEmpty())
        <p class="empty-note">No inventory matches these filters.</p>
    @else
        <div class="table-scroll" role="region" aria-label="Stock by category" tabindex="0"><table class="data compact-cards"><thead><tr><th>Category</th><th class="num">SKUs</th><th class="num">Units</th><th class="num">At cost</th><th class="num">At retail</th><th>Cost coverage</th></tr></thead><tbody>
        @foreach ($breakdown as $c)
            <tr>
                <td><a href="{{ route('admin.reports.inventory', array_merge($query, ['category' => $c['category']])) }}#stock-detail">{{ $c['category'] }}</a></td>
                <td class="num">{{ $c['skus'] }}</td>
                <td class="num">{{ number_format($c['units']) }}</td>
                <td class="num {{ $c['units'] > 0 && ! $c['costed_units'] ? 'muted' : '' }}">{{ $c['units'] > 0 && ! $c['costed_units'] ? 'No costs recorded' : $m($c['cost_value']) }}</td>
                <td class="num">{{ $m($c['retail_value']) }}</td>
                <td>{{ $pct($c['coverage']) }}@if ($c['missing_cost_units'])<small class="cell-sub">{{ $c['missing_cost_units'] }} units without cost</small>@endif</td>
            </tr>
        @endforeach
        </tbody><tfoot><tr><th>Total</th><td class="num">{{ $s['skus'] }}</td><td class="num">{{ number_format($s['units']) }}</td><td class="num">{{ $m($s['cost_value']) }}</td><td class="num">{{ $m($s['retail_value']) }}</td><td>{{ $pct($s['coverage']) }}</td></tr></tfoot></table></div>
    @endif
</section>

<section class="panel" id="stock-detail" aria-labelledby="detail-title">
    <div class="section-heading"><h2 id="detail-title">Stock by SKU</h2><span class="badge">Lowest stock first</span></div>
    <div class="table-scroll" role="region" aria-label="Stock by SKU" tabindex="0"><table class="data compact-cards"><thead><tr><th>Item / barcode</th><th>Category</th><th>Size / color</th><th class="num">On hand</th><th class="num">Unit cost</th><th class="num">Extended cost</th><th class="num">Retail value</th><th>Flags</th></tr></thead><tbody>
    @forelse ($products as $p)
        <tr>
            <td><a href="{{ route('admin.reports.product', $p->id) }}"><strong>{{ $p->name }}</strong></a><small class="cell-sub">{{ $p->barcode }}</small></td>
            <td>{{ $p->category_label }}</td>
            <td>{{ $p->variant ?: '—' }}</td>
            <td class="num"><span class="badge {{ $p->quantity <= 0 ? 'bad' : ($p->low ? 'warn' : 'ok') }}">{{ $p->quantity }}</span><small class="cell-sub">reorder at {{ $p->reorder_level }}</small></td>
            <td class="num {{ $p->cost_missing ? 'muted' : '' }}">{{ $p->cost_missing ? 'Not recorded' : $m($p->cost_c) }}</td>
            <td class="num">{{ $p->extended_c === null ? '—' : $m($p->extended_c) }}</td>
            <td class="num">{{ $m($p->retail_c) }}</td>
            <td>
                @if ($p->cost_missing)<span class="badge warn">No cost</span>@endif
                @if ($p->cost_check)<span class="badge warn">Cost above price</span>@endif
                @if ($p->negative)<span class="badge bad">Negative</span>@elseif ($p->out)<span class="badge bad">Out</span>@elseif ($p->low)<span class="badge warn">Low</span>@endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty-note">No inventory matches these filters.</td></tr>
    @endforelse
    </tbody></table></div>
    @include('admin.reports.pagination', ['paginator' => $products])
</section>

<details class="panel formula-notes">
    <summary>How these numbers are worked out</summary>
    <ul>
        <li><strong>Extended cost</strong> = units on hand × unit cost, for SKUs with a recorded cost. <strong>Stock at cost</strong> adds these up.</li>
        <li><strong>Retail value</strong> = units on hand × current price. Only positive stock is valued.</li>
        <li>A unit cost of 0 means no cost was entered. Those SKUs are left out of the cost value and listed above, never counted as free.</li>
        <li><strong>Markup on costed stock</strong> = retail value − cost value for the same SKUs that have a cost. It is before discounts, tax and expenses, so it is not profit.</li>
        <li>This is a snapshot of current stock, prices and costs. For profit on past sales see Sales reports → Gross profit, which uses the cost recorded at the time of each sale.</li>
    </ul>
</details>
@endsection
