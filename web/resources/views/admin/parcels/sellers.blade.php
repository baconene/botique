@extends('layouts.admin')
@section('title', 'External sellers')
@php($canSend = auth('staff')->user()->hasPermission('stock.adjust'))
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow">Parcel tracking</span>
        <h1>External sellers</h1>
        <p class="muted">Partners who sell Nycah pieces for us. Stock sent to them is tracked per parcel, without a price.</p>
    </div>
    <div class="report-actions">
        @include('admin.parcels.help')
    @if ($canSend)
            <a class="btn ghost" href="{{ route('admin.sellers.create') }}">+ Add seller</a>
            @if ($sellers->count())<a class="btn accent" href="{{ route('admin.parcels.create') }}">Send a parcel</a>@endif
    @endif
    </div>
</div>
@include('admin.parcels.nav')

<section class="metric-grid report-kpis kpi-4" aria-label="Consignment totals">
    <div class="stat featured"><span>With sellers now</span><strong>{{ number_format($overall->holding) }}</strong><small>Pieces sent and not returned</small></div>
    <div class="stat"><span>Pieces sent</span><strong>{{ number_format($overall->sent) }}</strong><small>All parcels, cancelled left out</small></div>
    <div class="stat"><span>In transit</span><strong>{{ number_format($overall->in_transit) }}</strong><small>Parcels not marked delivered yet</small></div>
    <div class="stat"><span>Active sellers</span><strong>{{ number_format($overall->sellers) }}</strong><small>&nbsp;</small></div>
</section>

@php($sellerFilters = (($filters['q'] ?? '') !== '' ? 1 : 0) + (($filters['show'] ?? 'active') === 'all' ? 1 : 0))
<details class="panel filter-fold" @if ($sellerFilters) open @endif>
    <summary><span>Filters</span>@if ($sellerFilters)<span class="badge">{{ $sellerFilters }} on</span>@else<span class="muted">Search, show inactive</span>@endif</summary>
    <form class="fold-row" method="get">
        <div class="field"><label for="q">Find a seller</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, contact, platform or address" maxlength="150"></div>
        <div class="field"><label for="show">Show</label><select id="show" name="show"><option value="active">Active sellers</option><option value="all" @selected(($filters['show'] ?? '') === 'all')>All, including inactive</option></select></div>
        <div class="fold-actions"><button class="btn accent">Show</button><a class="btn ghost" href="{{ route('admin.sellers.index') }}">Reset</a></div>
    </form>
</details>

@if ($sellers->isEmpty())
    <div class="panel empty-state">
        <h2>No external sellers yet</h2>
        <p class="muted">Add a seller profile, then record each parcel you send them. Their dashboard shows what they received, when, and what they still hold.</p>
        <div class="form-actions" style="justify-content:center">@if ($canSend)<a class="btn accent" href="{{ route('admin.sellers.create') }}">+ Add the first seller</a>@endif<button type="button" class="btn ghost" data-help-open>See how it works</button></div>
    </div>
@else
    <div class="seller-grid">
        @foreach ($sellers as $s)
            @php($t = $totals->get($s->id))
            <a class="panel seller-card {{ $s->active ? '' : 'is-inactive' }}" href="{{ route('admin.sellers.show', $s) }}">
                <div class="seller-card-head">
                    <span class="seller-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}</span>
                    <div><strong>{{ $s->name }}</strong><small>{{ $s->platform ?: ($s->contact_person ?: 'No platform set') }}</small></div>
                    @unless ($s->active)<span class="badge">Inactive</span>@endunless
                </div>
                <dl class="seller-card-stats">
                    <div><dt>With them</dt><dd>{{ number_format($t->holding ?? 0) }}</dd></div>
                    <div><dt>Sent</dt><dd>{{ number_format($t->sent ?? 0) }}</dd></div>
                    <div><dt>Parcels</dt><dd>{{ $t->parcels ?? 0 }}</dd></div>
                </dl>
                <small class="seller-card-foot">
                    @if ($t && $t->last_sent)Last parcel {{ \Illuminate\Support\Carbon::parse($t->last_sent)->format('M j, Y') }}@else No parcels yet @endif
                    @if ($t && $t->in_transit) · <span class="badge warn">{{ $t->in_transit }} in transit</span>@endif
                </small>
            </a>
        @endforeach
    </div>
@endif
@include('admin.parcels.mobile-actions')
@endsection
