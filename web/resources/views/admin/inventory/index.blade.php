@extends('layouts.admin')
@section('title', 'Inventory')
@php($L = \App\Support\Look::class)
@php($me = auth('staff')->user())
@php($canEdit = $me->hasPermission('inventory.edit'))
@php($canAdjust = $me->hasPermission('stock.adjust'))

@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Online inventory</span>
        <h1>Inventory</h1>
        <p class="muted" style="margin:0">{{ $totals['items'] }} items · {{ $totals['units'] }} units on hand · retail value {{ $L::money($totals['retail']) }} · {{ $totals['low'] }} low or out of stock</p>
    </div>
    @if ($canEdit)<a class="btn accent" href="{{ route('admin.inventory.create') }}">+ Add item</a>@endif
</div>

@php($invFilters = (($filters['q'] ?? '') !== '' ? 1 : 0) + (($filters['category'] ?? '') !== '' ? 1 : 0) + (!empty($filters['low']) ? 1 : 0))
<details class="filter-fold inv-fold" @if ($invFilters) open @endif>
    <summary><span>Search &amp; filters</span>@if ($invFilters)<span class="badge">{{ $invFilters }} on</span>@else<span class="muted">Name, barcode, category, low stock</span>@endif</summary>
<form class="toolbar inv-toolbar" method="get" action="{{ route('admin.inventory.index') }}" role="search">
    <div class="tb-search">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search name, barcode, brand, size, color" aria-label="Search inventory" enterkeyhint="search">
        <button class="btn small" type="submit">Search</button>
    </div>
    <div class="tb-filters">
        <select name="category" aria-label="Category" onchange="this.form.submit()">
            <option value="">All categories</option>
            @foreach ($categories as $c)<option @selected(($filters['category'] ?? '') === $c)>{{ $c }}</option>@endforeach
        </select>
        <label class="tb-toggle">
            <input type="checkbox" name="low" value="1" @checked(!empty($filters['low'])) onchange="this.form.submit()"> Low stock only
        </label>
    </div>
</form>
</details>

<div class="panel table-panel" style="padding: 0">
    <table class="data inv-list">
        <thead>
        <tr><th>Barcode</th><th>Item</th><th>Category</th><th>Size / color</th><th class="num">Price</th><th class="num">On hand</th><th><span class="visually-hidden">Actions</span></th></tr>
        </thead>
        <tbody>
        @forelse ($products as $p)
            @php($stock = $p->quantity <= 0 ? 'bad' : ($p->quantity <= $p->reorder_level ? 'warn' : 'ok'))
            @php($detail = route('admin.inventory.details', $p))
            <tr class="inv-row" data-detail-url="{{ $detail }}">
                <td class="c-code"><code>{{ $p->barcode }}</code></td>
                <td class="c-item">
                    <div class="item-cell">
                        <div class="thumb">@include('partials.art', ['category' => $p->category, 'color' => $p->color, 'image' => $p->imageUrl(), 'width' => 120, 'alt' => $p->name])</div>
                        <div><a class="inv-name" href="{{ $detail }}" data-detail-url="{{ $detail }}" aria-label="{{ $p->name }}{{ trim(' '.$p->size.' '.$p->color) }}: stock history and details"><strong>{{ $p->name }}</strong></a>@if ($p->brand)<span class="c-brand muted">{{ $p->brand }}</span>@endif</div>
                    </div>
                </td>
                <td class="c-cat">{{ $p->category ?: '—' }}</td>
                <td class="c-var">@if ($p->color)<i class="dot" style="background: {{ \App\Support\Look::swatch($p->color) }}" title="{{ $p->color }}"></i>@endif{{ trim($p->size.' / '.$p->color, ' /') ?: '—' }}</td>
                <td class="num c-price">{{ $L::money($p->price) }}</td>
                <td class="num c-stock">
                    <span class="badge {{ $stock }}">{{ $p->quantity }}</span>
                    <small class="c-stock-note">{{ $p->quantity < 0 ? 'below zero' : ($p->quantity === 0 ? 'out of stock' : ($stock === 'warn' ? 'low stock' : 'on hand')) }}</small>
                </td>
                <td class="c-act">
                    <div class="actions">
                        <a class="btn small ghost" href="{{ route('admin.reports.product', $p) }}" title="Sales, parcels and stock history of this item">Report</a>
                        @if ($canAdjust)
                            <form class="adjust" method="post" action="{{ route('admin.inventory.adjust', $p) }}" title="Receive (+) or remove (−) stock">
                                @csrf
                                <input type="number" name="delta" placeholder="± qty" required aria-label="Stock change for {{ $p->name }} (use − to remove)">
                                <input type="hidden" name="reason" value="web adjust">
                                <button class="btn small ghost" type="submit">Adjust</button>
                            </form>
                        @endif
                        @if ($canEdit)
                            <a class="btn small ghost" href="{{ route('admin.inventory.edit', $p) }}">Edit</a>
                            <details class="row-more">
                                <summary class="btn small ghost" aria-label="More actions for {{ $p->name }}">More</summary>
                                <div class="row-more-menu">
                                    <a class="btn small ghost" href="{{ route('admin.inventory.create', ['from' => $p->id]) }}" title="Same item in another size or color">+ Variant</a>
                                    <form method="post" action="{{ route('admin.inventory.destroy', $p) }}" onsubmit="return confirm('Delete {{ addslashes($p->name) }} ({{ $p->barcode }})? Past sales keep their records.')">
                                        @csrf @method('DELETE')
                                        <button class="btn small danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted" style="padding: 32px; text-align:center">No items match. @if ($canEdit)<a href="{{ route('admin.inventory.create') }}">Add the first one</a>.@endif</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@if ($products->hasPages())
    <div class="pagination">
        @if ($products->previousPageUrl())<a href="{{ $products->previousPageUrl() }}">&larr; Previous</a>@endif
        <span class="current">Page {{ $products->currentPage() }} of {{ $products->lastPage() }}</span>
        @if ($products->nextPageUrl())<a href="{{ $products->nextPageUrl() }}">Next &rarr;</a>@endif
    </div>
@endif
@include('admin.reports.detail-drawer')
@endsection
