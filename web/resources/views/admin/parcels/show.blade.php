@extends('layouts.admin')
@section('title', 'Parcel '.$parcel->code)
@php
    $canSend = auth('staff')->user()->hasPermission('stock.adjust');
    $pieces = $parcel->lines->sum('quantity');
    $back = $parcel->lines->sum('returned');
    $holding = $parcel->isCancelled() ? 0 : $pieces - $back;
    $badge = ['in_transit' => 'warn', 'delivered' => 'ok', 'cancelled' => 'bad'][$parcel->status] ?? '';
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.parcels.index') }}">Parcels</a> · <a href="{{ route('admin.sellers.show', $parcel->seller) }}">{{ $parcel->seller->name }}</a></span>
        <h1>{{ $parcel->code }} <span class="badge {{ $badge }} title-badge">{{ $parcel->statusLabel() }}</span></h1>
        <p class="muted">Sent {{ $parcel->sent_on->format('l, M j, Y') }} by {{ $parcel->staff_name ?: 'staff' }}@if ($parcel->delivered_on) · delivered {{ $parcel->delivered_on->format('M j, Y') }}@endif @if ($parcel->cancelled_at) · cancelled {{ $parcel->cancelled_at->format('M j, Y') }}@endif</p>
    </div>
    <div class="report-actions">@include('admin.parcels.help')<button type="button" class="btn ghost print-report">Print packing list</button></div>
</div>

<section class="metric-grid report-kpis kpi-4" aria-label="Parcel totals">
    <div class="stat featured"><span>Pieces sent</span><strong>{{ $pieces }}</strong><small>{{ $parcel->lines->count() }} {{ $parcel->lines->count() === 1 ? 'item' : 'items' }} · {{ $parcel->lines->pluck('name')->unique()->count() }} designs</small></div>
    <div class="stat"><span>Returned</span><strong>{{ $back }}</strong><small>{{ $parcel->isCancelled() ? 'Put back when cancelled' : 'Back in shop stock' }}</small></div>
    <div class="stat"><span>With seller</span><strong>{{ $holding }}</strong><small>Sent − returned</small></div>
    <div class="stat"><span>Courier</span><strong class="stat-text">{{ $parcel->courier ?: '—' }}</strong><small>{{ $parcel->tracking_no ?: 'No tracking number' }}</small></div>
</section>

<div class="seller-layout">
<div class="seller-main">
<section class="panel section-space" aria-labelledby="lines-title">
    <div class="section-heading"><h2 id="lines-title">Packing list</h2></div>
    <form method="post" action="{{ route('admin.parcels.returns', $parcel) }}">
        @csrf
        <div class="table-scroll" role="region" aria-label="Items in parcel" tabindex="0"><table class="data compact-cards"><thead><tr><th>Item</th><th>Size / colour</th><th class="num">Sent</th><th class="num">Returned</th><th class="num">With seller</th>@if ($canSend && ! $parcel->isCancelled() && $holding > 0)<th class="num">Record return</th>@endif</tr></thead><tbody>
        @foreach ($parcel->lines->sortBy(fn ($l) => $l->name.'|'.$l->color.'|'.str_pad((string) \App\Services\Pos\Reports\SellerInsights::sizeRank((string) $l->size), 3, '0', STR_PAD_LEFT)) as $l)
            <tr>
                <td><a href="{{ route('admin.reports.product', $l->product_id) }}"><strong>{{ $l->name }}</strong></a><small class="cell-sub">{{ $l->barcode }}</small></td>
                <td>{{ $l->variant() ?: '—' }}</td>
                <td class="num">{{ $l->quantity }}</td>
                <td class="num">{{ $l->returned }}</td>
                <td class="num">{{ $parcel->isCancelled() ? 0 : $l->withSeller() }}</td>
                @if ($canSend && ! $parcel->isCancelled() && $holding > 0)
                    <td class="num">@if ($l->withSeller() > 0)<input class="qty-input" type="number" name="returned[{{ $l->id }}]" min="0" max="{{ $l->withSeller() }}" placeholder="0" aria-label="Pieces of {{ $l->name }} {{ $l->variant() }} returned">@endif</td>
                @endif
            </tr>
        @endforeach
        </tbody><tfoot><tr><th colspan="2">Total</th><td class="num">{{ $pieces }}</td><td class="num">{{ $back }}</td><td class="num">{{ $holding }}</td>@if ($canSend && ! $parcel->isCancelled() && $holding > 0)<td></td>@endif</tr></tfoot></table></div>
        @error('returns')<div class="flash bad" role="alert">{{ $message }}</div>@enderror
        @if ($canSend && ! $parcel->isCancelled() && $holding > 0)
            <div class="form-actions"><button class="btn" type="submit">Save returns and put back in stock</button><span class="muted">Use this when the seller sends unsold pieces back.</span></div>
        @endif
    </form>
</section>
</div>

<aside class="seller-side">
    @if ($canSend && ! $parcel->isCancelled())
        <section class="panel">
            <h2>Delivery status</h2>
            <form method="post" action="{{ route('admin.parcels.update', $parcel) }}" class="stack-form">
                @csrf @method('PUT')
                <div class="field"><label for="status">Status</label><select id="status" name="status"><option value="in_transit" @selected($parcel->status === 'in_transit')>In transit</option><option value="delivered" @selected($parcel->status === 'delivered')>Delivered</option></select></div>
                <div class="field"><label for="delivered_on">Delivered on</label><input id="delivered_on" type="date" name="delivered_on" value="{{ $parcel->delivered_on?->toDateString() ?? now()->toDateString() }}"></div>
                <div class="field"><label for="courier">Courier</label><input id="courier" name="courier" value="{{ $parcel->courier }}" maxlength="100"></div>
                <div class="field"><label for="tracking_no">Tracking number</label><input id="tracking_no" name="tracking_no" value="{{ $parcel->tracking_no }}" maxlength="100"></div>
                <div class="field"><label for="note">Note</label><input id="note" name="note" value="{{ $parcel->note }}" maxlength="500"></div>
                <button class="btn accent block" type="submit">Save</button>
            </form>
        </section>
        <section class="panel danger-zone">
            <h2>Cancel parcel</h2>
            <p class="muted">For a parcel that never went out or came back whole. The {{ $holding }} {{ $holding === 1 ? 'piece' : 'pieces' }} still with the seller go back into shop stock.</p>
            <form method="post" action="{{ route('admin.parcels.cancel', $parcel) }}" onsubmit="return confirm('Cancel {{ $parcel->code }} and put {{ $holding }} pieces back in stock?')">
                @csrf
                <button class="btn danger block" type="submit">Cancel parcel</button>
            </form>
        </section>
    @else
        <section class="panel"><h2>Details</h2><dl class="profile-list">
            <div><dt>Courier</dt><dd>{{ $parcel->courier ?: '—' }}</dd></div>
            <div><dt>Tracking</dt><dd>{{ $parcel->tracking_no ?: '—' }}</dd></div>
            <div><dt>Note</dt><dd>{{ $parcel->note ?: '—' }}</dd></div>
        </dl></section>
    @endif
    @if (auth('staff')->user()->hasPermission('settings.manage'))
        <section class="panel danger-zone">
            <h2>Delete parcel</h2>
            <p class="muted">Removes {{ $parcel->code }} completely. @if ($holding) The {{ $holding }} {{ $holding === 1 ? 'piece' : 'pieces' }} still with the seller go back into shop stock. @endif A full copy is kept in Financials → Change history.</p>
            <form method="post" action="{{ route('admin.parcels.destroy', $parcel->code) }}" class="stack-form" onsubmit="return confirm('Delete {{ $parcel->code }}?{{ $holding ? ' '.$holding.' pieces go back into stock.' : '' }}')">
                @csrf @method('DELETE')
                <div class="field"><label for="del-reason">Reason</label><input id="del-reason" name="reason" required maxlength="500" placeholder="e.g. recorded by mistake"></div>
                @error('reason')<div class="error">{{ $message }}</div>@enderror
                <button class="btn danger block" type="submit">Delete parcel</button>
            </form>
        </section>
    @endif
    <section class="panel seller-profile compact">
        <h2><a href="{{ route('admin.sellers.show', $parcel->seller) }}">{{ $parcel->seller->name }}</a></h2>
        <dl class="profile-list">
            <div><dt>Contact</dt><dd>{{ $parcel->seller->contact_person ?: '—' }}</dd></div>
            <div><dt>Phone</dt><dd>{{ $parcel->seller->phone ?: '—' }}</dd></div>
            <div><dt>Address</dt><dd>{{ $parcel->seller->address ?: '—' }}</dd></div>
        </dl>
    </section>
</aside>
</div>
@endsection
