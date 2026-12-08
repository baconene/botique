@extends('layouts.admin')
@section('title', 'Send a parcel')
@php($L = \App\Support\Look::class)
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.parcels.index') }}">Parcels</a></span>
        <h1>Send a parcel</h1>
        <p class="muted">Choose the seller, then enter how many pieces of each item go in the box. They are taken out of shop stock when you save.</p>
    </div>
    <div class="report-actions">@include('admin.parcels.help')</div>
</div>

@if ($sellers->isEmpty())
    <div class="panel empty-state"><h2>Add a seller first</h2><p class="muted">Parcels are sent to an external seller profile.</p><a class="btn accent" href="{{ route('admin.sellers.create') }}">+ Add seller</a></div>
@else
<form method="post" action="{{ route('admin.parcels.store') }}" class="parcel-form" data-parcel-form>
    @csrf
    <section class="panel section-space">
        <div class="form-grid">
            <div class="field"><label for="seller_id">Send to *</label>
                <select id="seller_id" name="seller_id" required>
                    <option value="">Choose a seller…</option>
                    @foreach ($sellers as $s)<option value="{{ $s->id }}" @selected((int) old('seller_id', $selected) === $s->id)>{{ $s->name }}{{ $s->platform ? ' · '.$s->platform : '' }}</option>@endforeach
                </select>
                @error('seller_id')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field"><label for="sent_on">Date sent *</label><input id="sent_on" type="date" name="sent_on" value="{{ old('sent_on', now()->toDateString()) }}" required>@error('sent_on')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="courier">Courier</label><input id="courier" name="courier" value="{{ old('courier') }}" maxlength="100" placeholder="e.g. J&T, LBC, Lalamove, hand-carried" list="couriers">
                <datalist id="couriers"><option>J&amp;T Express</option><option>LBC</option><option>Lalamove</option><option>Grab Express</option><option>Ninja Van</option><option>Hand-carried</option></datalist></div>
            <div class="field"><label for="tracking_no">Tracking number</label><input id="tracking_no" name="tracking_no" value="{{ old('tracking_no') }}" maxlength="100"></div>
            <div class="field full"><label for="note">Note</label><input id="note" name="note" value="{{ old('note') }}" maxlength="500" placeholder="Optional"></div>
        </div>
    </section>

    <section class="panel section-space">
        <div class="section-heading">
            <div><h2>Items in this parcel</h2><p class="muted" style="margin:0">Only items with stock on hand are listed.</p></div>
            <div class="parcel-tally" aria-live="polite"><strong data-parcel-pieces>0</strong> pieces · <span data-parcel-items>0</span> items</div>
        </div>
        @error('items')<div class="flash bad" role="alert">{{ $message }}</div>@enderror
        <div class="parcel-picker-tools">
            <input type="search" placeholder="Filter by name, size, colour or barcode" aria-label="Filter items" data-parcel-filter>
            <label class="tb-toggle"><input type="checkbox" data-parcel-only> Show only items in the parcel</label>
        </div>
        @if ($products->isEmpty())
            <p class="empty-note">No items have stock on hand.</p>
        @else
            <div class="table-scroll parcel-picker" role="region" aria-label="Items to send" tabindex="0"><table class="data keep-table"><thead><tr><th>Item</th><th class="hide-narrow">Size / colour</th><th class="num">On hand</th><th class="num">Send</th></tr></thead><tbody>
            @foreach ($products->groupBy('category') as $category => $items)
                <tr class="picker-group"><th colspan="4">{{ $category ?: 'Uncategorised' }}</th></tr>
                @foreach ($items as $p)
                    <tr data-parcel-row data-search="{{ mb_strtolower($p->name.' '.$p->size.' '.$p->color.' '.$p->barcode) }}">
                        <td><div class="item-cell"><span class="dot" style="background: {{ $L::swatch($p->color) }}"></span><div><strong>{{ $p->name }}</strong><small class="cell-sub"><span class="show-narrow">{{ trim($p->size.' / '.$p->color, ' /') }} · </span>{{ $p->barcode }}</small></div></div></td>
                        <td class="hide-narrow">{{ trim($p->size.' / '.$p->color, ' /') ?: '—' }}</td>
                        <td class="num">{{ $p->quantity }}</td>
                        <td class="num"><input class="qty-input" type="number" name="qty[{{ $p->id }}]" value="{{ old('qty.'.$p->id) }}" min="0" max="{{ $p->quantity }}" inputmode="numeric" placeholder="0" aria-label="Pieces of {{ $p->name }} {{ $p->size }} {{ $p->color }} to send"></td>
                    </tr>
                @endforeach
            @endforeach
            </tbody></table></div>
        @endif
    </section>

    <div class="form-actions sticky-actions">
        <button class="btn accent" type="submit">Record parcel and take out of stock</button>
        <a class="btn ghost" href="{{ url()->previous() }}">Cancel</a>
    </div>
</form>
@push('scripts')
<script src="{{ asset('js/parcels.js') }}?v=1" defer></script>
@endpush
@endif
@endsection
