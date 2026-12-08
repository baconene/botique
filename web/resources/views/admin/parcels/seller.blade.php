@extends('layouts.admin')
@section('title', $seller->name)
@php
    $k = $kpis;
    $L = \App\Support\Look::class;
    $canSend = auth('staff')->user()->hasPermission('stock.adjust');
    $pct = fn ($v) => $v === null ? '—' : (round($v) == $v ? (int) $v : round($v, 1)).'%';
    $d = fn ($date) => $date ? \Illuminate\Support\Carbon::parse($date)->format('M j, Y') : '—';
    $maxMonth = max(1, $monthly->max('sent'));
@endphp
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.sellers.index') }}">External sellers</a> @unless ($seller->active)· Inactive @endunless</span>
        <h1>{{ $seller->name }}</h1>
        <p class="muted">{{ $seller->platform ?: 'External seller' }} · {{ $k['parcels'] }} {{ $k['parcels'] === 1 ? 'parcel' : 'parcels' }} since {{ $d($k['first_sent']) }}</p>
    </div>
    <div class="report-actions">
        @include('admin.parcels.help')
    @if ($canSend)
            <a class="btn ghost" href="{{ route('admin.sellers.edit', $seller) }}">Edit details</a>
            @if ($seller->active)<a class="btn accent" href="{{ route('admin.parcels.create', ['seller' => $seller->id]) }}">Send a parcel</a>@endif
            <button type="button" class="btn ghost print-report">Print</button>
    @endif
    </div>
</div>

<div class="seller-layout">
<div class="seller-main">

<section class="metric-grid report-kpis kpi-4" aria-label="Key numbers">
    <div class="stat featured"><span>With {{ $seller->name }} now</span><strong>{{ number_format($k['holding']) }}</strong><small>Pieces sent, not returned</small></div>
    <div class="stat"><span>Pieces sent</span><strong>{{ number_format($k['sent']) }}</strong><small>{{ $k['designs'] }} {{ $k['designs'] === 1 ? 'design' : 'designs' }} · {{ $k['skus'] }} sizes/colours</small></div>
    <div class="stat"><span>Returned</span><strong>{{ number_format($k['returned']) }}</strong><small>Return rate {{ $pct($k['return_rate']) }}</small></div>
    <div class="stat"><span>Last parcel</span><strong>{{ $k['days_since'] === null ? '—' : ($k['days_since'] === 0 ? 'Today' : $k['days_since'].'d ago') }}</strong><small>{{ $d($k['last_sent']) }}</small></div>
</section>

<section class="panel section-space" aria-labelledby="month-title">
    <div class="section-heading"><div><span class="eyebrow">When we sent stock</span><h2 id="month-title">Pieces sent per month</h2></div><span class="badge">Last 12 months</span></div>
    @if ($k['sent'] === 0)
        <p class="empty-note">No parcels yet. Pieces sent will be charted here.</p>
    @else
        <div class="sales-chart month-chart" role="img" aria-label="Pieces sent per month for the last twelve months. Exact figures are listed below.">
            @foreach ($monthly as $mo)
                <div class="chart-column"><div class="chart-track">
                    <div class="chart-bar {{ $loop->last ? 'current' : '' }}" style="height: {{ $mo['sent'] > 0 ? max(3, $mo['sent'] / $maxMonth * 100) : 0 }}%" title="{{ $mo['long'] }}: {{ $mo['sent'] }} sent"></div>
                </div><span>{{ $mo['label'] }}</span>@if ($mo['sent'])<b>{{ $mo['sent'] }}</b>@endif</div>
            @endforeach
        </div>
        <details class="chart-data"><summary>View the figures</summary><div class="table-scroll"><table class="data"><thead><tr><th>Month</th><th class="num">Sent</th><th class="num">Returned from these</th></tr></thead><tbody>
            @foreach ($monthly as $mo)<tr><td>{{ $mo['long'] }}</td><td class="num">{{ $mo['sent'] }}</td><td class="num">{{ $mo['returned'] }}</td></tr>@endforeach
        </tbody></table></div></details>
    @endif
</section>

<section class="panel section-space" aria-labelledby="designs-title">
    <div class="section-heading"><div><span class="eyebrow">What they carry</span><h2 id="designs-title">Designs sent</h2></div><span class="badge">Most sent first</span></div>
    @if ($designs->isEmpty())
        <p class="empty-note">Nothing sent yet.</p>
    @else
        <div class="table-scroll" role="region" aria-label="Designs sent" tabindex="0"><table class="data compact-cards"><thead><tr><th>Design</th><th>Share of pieces</th><th class="num">Sent</th><th class="num">Returned</th><th class="num">With seller</th><th class="num">Parcels</th></tr></thead><tbody>
        @foreach ($designs as $g)
            <tr>
                <td><strong>{{ $g->key }}</strong></td>
                <td class="share-cell"><span class="bd-bar" aria-hidden="true"><span style="width: {{ round($g->share, 1) }}%"></span></span><small>{{ $pct($g->share) }}</small></td>
                <td class="num">{{ $g->sent }}</td>
                <td class="num">{{ $g->returned }}@if ($g->returned)<small class="cell-sub">{{ $pct($g->return_rate) }}</small>@endif</td>
                <td class="num"><span class="badge {{ $g->holding > 0 ? 'ok' : '' }}">{{ $g->holding }}</span></td>
                <td class="num">{{ $g->parcels }}</td>
            </tr>
        @endforeach
        </tbody></table></div>
    @endif
</section>

<div class="two-col section-space">
    <section class="panel" aria-labelledby="sizes-title">
        <div class="section-heading"><h2 id="sizes-title">Size mix</h2></div>
        @forelse ($sizes as $g)
            <div class="mix-row"><span>{{ $g->key }}</span><span class="bd-bar" aria-hidden="true"><span style="width: {{ round($g->share, 1) }}%"></span></span><strong>{{ $g->sent }}</strong><small>{{ $g->holding }} held</small></div>
        @empty<p class="empty-note">No sizes yet.</p>@endforelse
    </section>
    <section class="panel" aria-labelledby="colors-title">
        <div class="section-heading"><h2 id="colors-title">Colour mix</h2></div>
        @forelse ($colors as $g)
            <div class="mix-row"><span><i class="dot" style="background: {{ $L::swatch($g->key) }}"></i>{{ $g->key }}</span><span class="bd-bar" aria-hidden="true"><span style="width: {{ round($g->share, 1) }}%"></span></span><strong>{{ $g->sent }}</strong><small>{{ $g->holding }} held</small></div>
        @empty<p class="empty-note">No colours yet.</p>@endforelse
        @if ($categories->count() > 1)
            <h3 class="mix-sub">By category</h3>
            @foreach ($categories as $g)<div class="mix-row"><span>{{ $g->key }}</span><span class="bd-bar" aria-hidden="true"><span style="width: {{ round($g->share, 1) }}%"></span></span><strong>{{ $g->sent }}</strong><small>{{ $pct($g->share) }}</small></div>@endforeach
        @endif
    </section>
</div>

<section class="panel section-space" aria-labelledby="holding-title">
    <div class="section-heading"><div><span class="eyebrow">Consignment on hand</span><h2 id="holding-title">What {{ $seller->name }} holds now</h2></div><span class="badge ok">{{ $k['holding'] }} pieces</span></div>
    @if ($holding->isEmpty())
        <p class="empty-note">They hold no Nycah stock right now.</p>
    @else
        <div class="table-scroll" role="region" aria-label="Pieces held" tabindex="0"><table class="data compact-cards"><thead><tr><th>Item</th><th>Size / colour</th><th class="num">Sent</th><th class="num">Returned</th><th class="num">Holding</th></tr></thead><tbody>
        @foreach ($holding as $h)
            <tr>
                <td>@if ($h->exists)<a href="{{ route('admin.reports.product', $h->product_id) }}">{{ $h->name }}</a>@else{{ $h->name }} <small class="muted">(item deleted)</small>@endif<small class="cell-sub">{{ $h->barcode }}</small></td>
                <td>{{ $h->variant ?: '—' }}</td>
                <td class="num">{{ $h->sent }}</td>
                <td class="num">{{ $h->returned }}</td>
                <td class="num"><strong>{{ $h->holding }}</strong></td>
            </tr>
        @endforeach
        </tbody></table></div>
        @if ($k['retail_held'] > 0 || $k['unpriced_held'])
            <p class="report-note">At current shop prices these pieces are worth {{ $L::money($k['retail_held']) }}@if ($k['unpriced_held']) ({{ $k['unpriced_held'] }} {{ $k['unpriced_held'] === 1 ? 'piece has' : 'pieces have' }} no price yet)@endif. Consignment has no price, so this is for reference only.</p>
        @endif
    @endif
</section>

<section class="panel" aria-labelledby="parcels-title">
    <div class="section-heading"><div><span class="eyebrow">Delivery history</span><h2 id="parcels-title">Parcels</h2></div>@if ($canSend && $seller->active)<a class="text-link" href="{{ route('admin.parcels.create', ['seller' => $seller->id]) }}">+ New parcel</a>@endif</div>
    @if ($parcels->isEmpty())
        <p class="empty-note">No parcels sent to {{ $seller->name }} yet.</p>
    @else
        <div class="table-scroll" role="region" aria-label="Parcels" tabindex="0"><table class="data compact-cards"><thead><tr><th>Parcel</th><th>Sent</th><th>Status</th><th>Courier / tracking</th><th class="num">Items</th><th class="num">Pieces</th><th class="num">Returned</th></tr></thead><tbody>
        @foreach ($parcels as $p)
            <tr class="{{ $p->isCancelled() ? 'is-cancelled' : '' }}">
                <td><a href="{{ route('admin.parcels.show', $p) }}"><strong>{{ $p->code }}</strong></a></td>
                <td>{{ $p->sent_on->format('M j, Y') }}</td>
                <td><span class="badge {{ ['in_transit' => 'warn', 'delivered' => 'ok', 'cancelled' => 'bad'][$p->status] ?? '' }}">{{ $p->statusLabel() }}</span>@if ($p->delivered_on)<small class="cell-sub">{{ $p->delivered_on->format('M j') }}</small>@endif</td>
                <td>{{ $p->courier ?: '—' }}@if ($p->tracking_no)<small class="cell-sub">{{ $p->tracking_no }}</small>@endif</td>
                <td class="num">{{ $p->lines_count }}</td>
                <td class="num">{{ (int) $p->pieces }}</td>
                <td class="num">{{ (int) $p->back }}</td>
            </tr>
        @endforeach
        </tbody></table></div>
    @endif
</section>
</div>

<aside class="seller-side" aria-label="Seller details">
    <section class="panel seller-profile">
        <span class="seller-avatar big" aria-hidden="true">{{ mb_strtoupper(mb_substr($seller->name, 0, 1)) }}</span>
        <h2>{{ $seller->name }}</h2>
        <dl class="profile-list">
            <div><dt>Contact</dt><dd>{{ $seller->contact_person ?: '—' }}</dd></div>
            <div><dt>Phone</dt><dd>@if ($seller->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $seller->phone) }}">{{ $seller->phone }}</a>@else — @endif</dd></div>
            <div><dt>Email</dt><dd>@if ($seller->email)<a href="mailto:{{ $seller->email }}">{{ $seller->email }}</a>@else — @endif</dd></div>
            <div><dt>Sells on</dt><dd>{{ $seller->platform ?: '—' }}</dd></div>
            <div><dt>Address</dt><dd>{{ $seller->address ?: '—' }}</dd></div>
            <div><dt>Partner since</dt><dd>{{ $seller->created_at?->format('M j, Y') }}</dd></div>
        </dl>
        @if (trim((string) $seller->notes) !== '')<p class="profile-notes">{{ $seller->notes }}</p>@endif
    </section>
    @if (auth('staff')->user()->hasPermission('settings.manage'))
        <details class="panel danger-zone seller-delete">
            <summary><h2>Delete seller</h2></summary>
            <p class="muted">Removes {{ $seller->name }}@if ($parcels->count()) and their {{ $parcels->count() }} {{ $parcels->count() === 1 ? 'parcel' : 'parcels' }}@endif. @if ($k['holding']) The {{ $k['holding'] }} {{ $k['holding'] === 1 ? 'piece' : 'pieces' }} they still hold go back into shop stock. @endif To keep their history instead, edit the seller and untick "Active". Copies are kept in Financials → Change history.</p>
            <form method="post" action="{{ route('admin.sellers.destroy', $seller->id) }}" class="stack-form" onsubmit="return confirm('Delete {{ addslashes($seller->name) }}{{ $parcels->count() ? ' and '.$parcels->count().' parcels' : '' }}?')">
                @csrf @method('DELETE')
                <div class="field"><label for="seller-del-reason">Reason</label><input id="seller-del-reason" name="reason" required maxlength="500" placeholder="e.g. no longer a partner"></div>
                @error('reason')<div class="error">{{ $message }}</div>@enderror
                <button class="btn danger block" type="submit">Delete seller</button>
            </form>
        </details>
    @endif
    <section class="panel insight-list" aria-labelledby="insight-title">
        <h2 id="insight-title">Quick insights</h2>
        <ul>
            <li><span>Parcels in transit</span><strong>{{ $k['in_transit'] }}</strong></li>
            <li><span>Delivered</span><strong>{{ $k['delivered'] }}</strong></li>
            <li><span>Average pieces per parcel</span><strong>{{ $k['avg_per_parcel'] === null ? '—' : round($k['avg_per_parcel'], 1) }}</strong></li>
            <li><span>Top design</span><strong>{{ $designs->first()->key ?? '—' }}</strong></li>
            <li><span>Most sent size</span><strong>{{ $sizes->sortByDesc('sent')->first()->key ?? '—' }}</strong></li>
            <li><span>Most sent colour</span><strong>{{ $colors->first()->key ?? '—' }}</strong></li>
            <li><span>Still holding</span><strong>{{ $k['sent'] ? $pct($k['holding'] / $k['sent'] * 100) : '—' }}</strong></li>
        </ul>
        <p class="report-note">Counts leave out cancelled parcels. "Holding" = sent − returned.</p>
    </section>
</aside>
</div>
@endsection
