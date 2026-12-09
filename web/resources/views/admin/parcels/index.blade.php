@extends('layouts.admin')
@section('title', 'Parcels')
@php($canSend = auth('staff')->user()->hasPermission('stock.adjust'))
@php($badge = ['in_transit' => 'warn', 'delivered' => 'ok', 'cancelled' => 'bad'])
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Parcel tracking</span>
        <h1>Parcels</h1>
        <p class="muted">Every shipment of stock to an external seller. Sending takes the pieces out of shop stock.</p>
    </div>
    <div class="report-actions">@include('admin.parcels.help')@if ($canSend && $sellers->count())<a class="btn accent" href="{{ route('admin.parcels.create') }}">Send a parcel</a>@endif</div>
</div>
@include('admin.parcels.nav')

@php($parcelFilters = count(array_filter($filters)))
<details class="panel filter-fold" @if ($parcelFilters) open @endif>
    <summary><span>Filters</span>@if ($parcelFilters)<span class="badge">{{ $parcelFilters }} on</span>@else<span class="muted">Seller, status, parcel code or tracking number</span>@endif</summary>
    <form class="fold-row" method="get">
        <div class="field"><label for="q">Parcel or tracking no.</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="PCL-00012, tracking number, courier" maxlength="100"></div>
        <div class="field"><label for="seller">Seller</label><select id="seller" name="seller"><option value="">All sellers</option>@foreach ($sellers as $s)<option value="{{ $s->id }}" @selected((int) ($filters['seller'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="field"><label for="status">Status</label><select id="status" name="status"><option value="">Any status</option>@foreach (\App\Models\Pos\Parcel::STATUSES as $k => $label)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="fold-actions"><button class="btn accent">Show</button><a class="btn ghost" href="{{ route('admin.parcels.index') }}">Reset</a></div>
    </form>
</details>

<div class="panel table-panel" style="padding:0">
    <div class="table-scroll" role="region" aria-label="Parcels" tabindex="0"><table class="data compact-cards"><thead><tr><th>Parcel</th><th>Seller</th><th>Sent</th><th>Status</th><th>Courier / tracking</th><th class="num">Pieces</th><th class="num">Returned</th><th class="num">With seller</th></tr></thead><tbody>
    @forelse ($parcels as $p)
        <tr class="{{ $p->isCancelled() ? 'is-cancelled' : '' }}">
            <td><a href="{{ route('admin.parcels.show', $p) }}"><strong>{{ $p->code }}</strong></a><small class="cell-sub">by {{ $p->staff_name ?: '—' }}</small></td>
            <td>@if ($p->seller)<a href="{{ route('admin.sellers.show', $p->seller) }}">{{ $p->seller->name }}</a>@else — @endif</td>
            <td>{{ $p->sent_on->format('M j, Y') }}</td>
            <td><span class="badge {{ $badge[$p->status] ?? '' }}">{{ $p->statusLabel() }}</span></td>
            <td>{{ $p->courier ?: '—' }}@if ($p->tracking_no)<small class="cell-sub">{{ $p->tracking_no }}</small>@endif</td>
            <td class="num">{{ (int) $p->pieces }}</td>
            <td class="num">{{ (int) $p->back }}</td>
            <td class="num">{{ $p->isCancelled() ? '—' : (int) $p->pieces - (int) $p->back }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty-note">No parcels match. @if ($canSend && $sellers->count())<a href="{{ route('admin.parcels.create') }}">Send the first parcel</a>.@elseif ($canSend)<a href="{{ route('admin.sellers.create') }}">Add a seller</a> first.@endif</td></tr>
    @endforelse
    </tbody></table></div>
</div>
@include('admin.reports.pagination', ['paginator' => $parcels])
@include('admin.parcels.mobile-actions')
@endsection
