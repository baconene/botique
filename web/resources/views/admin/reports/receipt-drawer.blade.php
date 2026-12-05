{{-- Receipt details loaded into the Sales report drawer (ReportController@receipt). --}}
@php($L = \App\Support\Look::class)
@php($units = $sale->lines->sum('quantity'))
<div class="rd" data-title="Receipt {{ $sale->code }}">
    <div class="rd-head">
        <div>
            <strong class="rd-total">{{ $L::money($sale->total) }}</strong>
            <span class="muted">{{ $sale->sale_date->format('D, M j, Y · g:i A') }}</span>
        </div>
        <span class="badge {{ $sale->refunded ? 'bad' : 'ok' }}">{{ $sale->refunded ? 'Refunded' : 'Paid' }}</span>
    </div>
    @if ($sale->refunded && $sale->refund_date)
        <p class="rd-note bad">Refunded on {{ $sale->refund_date->format('M j, Y · g:i A') }}. It is not counted in sales.</p>
    @endif

    <dl class="rd-facts">
        <div><dt>Paid by</dt><dd>{{ $sale->payment_method ?: 'Not recorded' }}</dd></div>
        <div><dt>Sales channel</dt><dd>{{ \App\Services\Pos\CheckoutOptions::label($sale->channel) }}</dd></div>
        <div><dt>Recorded by</dt><dd class="{{ trim((string) $sale->cashier) === '' ? 'muted' : '' }}">{{ trim((string) $sale->cashier) !== '' ? $sale->cashier : 'Not recorded' }}</dd></div>
        <div><dt>Recorded at</dt><dd class="{{ trim((string) $sale->terminal) === '' ? 'muted' : '' }}">{{ trim((string) $sale->terminal) !== '' ? $sale->terminal : 'Not recorded' }}</dd></div>
    </dl>

    <h3 class="rd-h">{{ $units }} {{ $units === 1 ? 'item' : 'items' }} purchased</h3>
    <ul class="rd-lines">
        @foreach ($sale->lines as $l)
            @php($p = $l->product_id !== '' ? $products->get($l->product_id) : null)
            <li>
                <div class="thumb">@include('partials.art', ['category' => $p?->category ?? '', 'color' => $l->color, 'image' => $p?->imageUrl(), 'width' => 120, 'alt' => ''])</div>
                <div class="rd-line-main">
                    <strong>{{ $l->name ?: 'Item' }}</strong>
                    <span class="muted">{{ trim($l->size.' / '.$l->color, ' /') ?: ($l->product_id === '' ? 'Custom charge' : '—') }}@if ($l->barcode) · {{ $l->barcode }}@endif</span>
                    <span class="rd-qty">{{ $l->quantity }} × {{ $L::money($l->unit_price) }}</span>
                </div>
                <strong class="rd-line-total">{{ $L::money($l->unit_price * $l->quantity) }}</strong>
            </li>
        @endforeach
    </ul>

    <dl class="rd-sums">
        <div><dt>Subtotal</dt><dd>{{ $L::money($sale->subtotal) }}</dd></div>
        @if ((float) $sale->discount_amount > 0)
            <div><dt>Discount ({{ rtrim(rtrim((string) $sale->discount_percent, '0'), '.') }}%)</dt><dd>−{{ $L::money($sale->discount_amount) }}</dd></div>
        @endif
        <div><dt>Tax ({{ rtrim(rtrim((string) $sale->tax_rate, '0'), '.') }}%)</dt><dd>{{ $L::money($sale->tax) }}</dd></div>
        <div class="rd-grand"><dt>Total</dt><dd>{{ $L::money($sale->total) }}</dd></div>
        @if ($sale->payment_method === 'Cash')
            <div><dt>Cash received</dt><dd>{{ $L::money($sale->amount_tendered) }}</dd></div>
            <div><dt>Change</dt><dd>{{ $L::money($sale->change_due) }}</dd></div>
        @endif
    </dl>
    @if (trim((string) $sale->note) !== '')<p class="rd-note">Note: {{ $sale->note }}</p>@endif

    <a class="btn block" href="{{ route('admin.pos.receipt', $sale->code) }}" target="_blank" rel="noopener">Open printable receipt</a>
</div>
