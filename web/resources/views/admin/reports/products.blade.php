@extends('layouts.admin')
@section('title', 'Product reports')
@php
    $L = \App\Support\Look::class;
    $sorts = \App\Http\Controllers\Web\ProductReportController::SORTS;
    $productFilters = (($filters['q'] ?? '') !== '' ? 1 : 0) + (($filters['category'] ?? '') !== '' ? 1 : 0);
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Reports</span>
        <h1>Products</h1>
        <p class="muted">Each item's sales, parcels to external sellers and stock. Choose an item for its full report.</p>
    </div>
    <div class="report-actions"><button type="button" class="btn ghost print-report">Print</button></div>
</div>
@include('admin.reports.nav')

<details class="panel filter-fold" @if ($productFilters) open @endif>
    <summary><span>Filters</span>@if ($productFilters)<span class="badge">{{ $productFilters }} on</span>@else<span class="muted">Search, category</span>@endif</summary>
    <form class="fold-row" method="get">
        <input type="hidden" name="sort" value="{{ $filters['sort'] ?? 'sold' }}">
        <div class="field"><label for="q">Find an item</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, barcode, size or colour" maxlength="200"></div>
        <div class="field"><label for="category">Category</label><select id="category" name="category"><option value="">All categories</option>@foreach ($categories as $c)<option @selected(($filters['category'] ?? '') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="fold-actions"><button class="btn accent">Show</button><a class="btn ghost" href="{{ route('admin.reports.products') }}">Reset</a></div>
    </form>
</details>

<nav class="chip-row" aria-label="Sort products">
    @foreach ($sorts as $key => $label)
        <a href="{{ route('admin.reports.products', array_merge(request()->except('page'), ['sort' => $key])) }}" @if (($filters['sort'] ?? 'sold') === $key) aria-current="true" @endif>{{ $label }}</a>
    @endforeach
</nav>

<div class="panel table-panel" style="padding:0">
    <div class="table-scroll" role="region" aria-label="Product totals" tabindex="0"><table class="data compact-cards"><thead><tr><th>Item</th><th>Size / colour</th><th class="num">On hand</th><th class="num">Sold</th><th class="num">Sales</th><th class="num">Sent to sellers</th><th class="num">With sellers</th><th><span class="visually-hidden">Report</span></th></tr></thead><tbody>
    @forelse ($products as $p)
        <tr>
            <td><a href="{{ route('admin.reports.product', $p) }}"><strong>{{ $p->name }}</strong></a><small class="cell-sub">{{ $p->barcode }} · {{ $p->category ?: 'Uncategorised' }}</small></td>
            <td>{{ trim($p->size.' / '.$p->color, ' /') ?: '—' }}</td>
            <td class="num"><span class="badge {{ $p->quantity <= 0 ? 'bad' : ($p->quantity <= $p->reorder_level ? 'warn' : 'ok') }}">{{ $p->quantity }}</span></td>
            <td class="num">{{ (int) $p->sold_units }}</td>
            <td class="num">{{ (float) $p->sold_amount > 0 ? $L::money($p->sold_amount) : '—' }}</td>
            <td class="num">{{ (int) $p->sent_units }}</td>
            <td class="num">{{ (int) $p->held_units }}</td>
            <td class="num"><a class="btn small ghost" href="{{ route('admin.reports.product', $p) }}">Report</a></td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty-note">No items match these filters.</td></tr>
    @endforelse
    </tbody></table></div>
</div>
@include('admin.reports.pagination', ['paginator' => $products])
<p class="report-note">Sold = units on receipts that were not refunded. Sales are before receipt discounts and tax. Sent and with sellers leave out cancelled parcels.</p>
@endsection
