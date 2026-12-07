{{-- Product details loaded into the inventory drawer (InventoryController@details). --}}
@php
    $L = \App\Support\Look::class;
    $me = auth('staff')->user();
    $canEdit = $me->hasPermission('inventory.edit');
    $canAdjust = $me->hasPermission('stock.adjust');
    $stock = $product->quantity <= 0 ? 'bad' : ($product->quantity <= $product->reorder_level ? 'warn' : 'ok');
    $soldUnits = $byChannel->sum('units');
    $variant = trim($product->size.' / '.$product->color, ' /');
@endphp
<div class="rd pd" data-title="Item details">
    <div class="pd-hero">
        <div class="thumb pd-thumb">@include('partials.art', ['category' => $product->category, 'color' => $product->color, 'image' => $product->imageUrl(), 'width' => 240, 'alt' => $product->name])</div>
        <div class="pd-id">
            @if ($product->brand)<span class="muted">{{ $product->brand }}</span>@endif
            <strong>{{ $product->name }}</strong>
            <span>{{ $variant ?: 'No size or color' }}@if ($product->category) · {{ $product->category }}@endif</span>
            <code>{{ $product->barcode }}</code>
        </div>
    </div>

    <dl class="rd-facts">
        <div><dt>Price</dt><dd>{{ $L::money($product->price) }}</dd></div>
        <div><dt>Unit cost</dt><dd class="{{ (float) $product->cost > 0 ? '' : 'muted' }}">{{ (float) $product->cost > 0 ? $L::money($product->cost) : 'Not recorded' }}</dd></div>
        <div><dt>On hand</dt><dd><span class="badge {{ $stock }}">{{ $product->quantity }}</span> {{ $product->quantity < 0 ? 'below zero' : ($product->quantity === 0 ? 'out of stock' : ($stock === 'warn' ? 'low stock' : '')) }}</dd></div>
        <div><dt>Reorder at</dt><dd>{{ $product->reorder_level }}</dd></div>
    </dl>

    <div class="pd-flow" aria-label="Stock in and out, all recorded changes">
        <div><span>Stock in</span><strong class="pd-in">+{{ number_format($stockIn) }}</strong></div>
        <div><span>Stock out</span><strong class="pd-out">−{{ number_format($stockOut) }}</strong></div>
        <div><span>Changes</span><strong>{{ number_format($moves) }}</strong></div>
    </div>

    <h3 class="rd-h">Where it sold</h3>
    @if ($byChannel->isEmpty())
        <p class="muted pd-empty">Not sold yet.</p>
    @else
        <ul class="pd-channels">
            @foreach ($byChannel as $c)
                <li>
                    <span class="pd-ch-name">{{ $c->channel }}<small>Last sold {{ \Illuminate\Support\Carbon::parse($c->last_sold)->format('M j, Y') }}</small></span>
                    <span class="pd-ch-units">{{ $c->units }} {{ $c->units === 1 ? 'unit' : 'units' }}<small>{{ $L::money($c->revenue) }}</small></span>
                    <span class="bd-bar" aria-hidden="true"><span style="width: {{ round($c->units / max(1, $soldUnits) * 100, 1) }}%"></span></span>
                </li>
            @endforeach
        </ul>
        <p class="pd-note">Refunded sales left out. Register sales with no channel count as In store. Amounts are before receipt discounts and tax.</p>
    @endif

    <h3 class="rd-h">Stock in and out</h3>
    @if ($history->isEmpty())
        <p class="muted pd-empty">No stock changes recorded yet.</p>
    @else
        <ol class="pd-history">
            @foreach ($history as $m)
                <li>
                    <strong class="pd-qty {{ $m->change_qty > 0 ? 'pd-in' : 'pd-out' }}" aria-label="{{ $m->change_qty > 0 ? 'In' : 'Out' }} {{ abs($m->change_qty) }}">{{ $m->change_qty > 0 ? '+' : '−' }}{{ abs($m->change_qty) }}</strong>
                    <span class="pd-what">
                        {{ $m->label }}@if ($m->parcel_code) · <a href="{{ route('admin.parcels.show', $m->parcel_code) }}">{{ $m->parcel_code }}</a>@endif @if ($m->sale_code) · <a href="{{ route('admin.pos.receipt', $m->sale_code) }}" target="_blank" rel="noopener">{{ $m->sale_code }}</a>@endif
                        @if ($m->channel)<span class="badge pd-ch">{{ $m->channel }}</span>@endif
                        <small>{{ \Illuminate\Support\Carbon::parse($m->created)->format('M j, Y · g:i A') }}@if (trim((string) $m->terminal) !== '') · {{ $m->terminal }}@endif</small>
                    </span>
                </li>
            @endforeach
        </ol>
        @if ($moves > $history->count())<p class="pd-note">Showing the latest {{ $history->count() }} of {{ number_format($moves) }} changes.</p>@endif
    @endif

    @if (trim((string) $product->notes) !== '')
        <h3 class="rd-h">Notes</h3>
        <p class="pd-notes">{{ $product->notes }}</p>
    @endif
    <p class="pd-note">Added {{ $product->created?->format('M j, Y') }} · Last changed {{ $product->updated?->format('M j, Y g:i A') }}</p>

    <div class="pd-actions">
        @if ($canAdjust)
            <form class="adjust pd-adjust" method="post" action="{{ route('admin.inventory.adjust', $product) }}">
                @csrf
                <label for="pd-delta" class="visually-hidden">Stock change for {{ $product->name }}</label>
                <input id="pd-delta" type="number" name="delta" placeholder="± qty" required inputmode="numeric">
                <input type="hidden" name="reason" value="web adjust">
                <button class="btn" type="submit">Adjust stock</button>
            </form>
        @endif
        <a class="btn ghost" href="{{ route('admin.reports.product', $product) }}">Full product report</a>
        @if ($canEdit)<a class="btn ghost" href="{{ route('admin.inventory.edit', $product) }}">Edit item</a>@endif
    </div>
</div>
