{{-- Receipt details loaded into the Sales report drawer (ReportController@receipt). --}}
@php($L = \App\Support\Look::class)
@php($units = $sale->lines->sum('quantity'))
<div class="rd" data-title="Receipt {{ $sale->code }}">
    <div class="rd-head">
        <div>
            <strong class="rd-total">{{ $L::money($sale->total) }}</strong>
            <span class="muted">{{ $sale->sale_date->format('D, M j, Y · g:i A') }}</span>
        </div>
        <span class="badge {{ $sale->refunded ? 'bad' : 'ok' }}">{{ $sale->refunded ? ($cancellation ? 'Cancelled' : 'Refunded') : 'Paid' }}</span>
    </div>
    @if ($sale->refunded && $sale->refund_date)
        <p class="rd-note bad">{{ $cancellation ? 'Cancelled' : 'Refunded' }} on {{ $sale->refund_date->format('M j, Y · g:i A') }}@if ($cancellation) by {{ $cancellation->staff_name ?: 'staff' }}@if ($cancellation->reason !== '') · “{{ $cancellation->reason }}”@endif @endif. It is not counted in sales; the ledger keeps the sale and a cancellation entry.</p>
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
    @if ($sale->refunded && auth('staff')->user()->hasPermission('settings.manage'))
        <details class="rd-cancel">
            <summary class="btn block danger">Delete this cancelled order</summary>
            <form method="post" action="{{ route('admin.sales.destroy', $sale->code) }}" onsubmit="return confirm('Delete {{ $sale->code }}? The receipt and its cancellation are removed. A full copy is kept in the change history.')">
                @csrf @method('DELETE')
                <label for="delete-reason-{{ $sale->number }}">Reason (kept in the change history)</label>
                <input id="delete-reason-{{ $sale->number }}" name="reason" required maxlength="500" placeholder="e.g. test sale">
                <button class="btn block danger" type="submit">Delete order</button>
                <small class="muted">The money does not change: the sale and its cancellation cancel each other out. Stock was already put back.</small>
            </form>
        </details>
    @endif
    @if (! $sale->refunded && auth('staff')->user()->hasPermission('refund'))
        <details class="rd-cancel">
            <summary class="btn block danger">Cancel this order</summary>
            <form method="post" action="{{ route('admin.sales.cancel', $sale->code) }}" onsubmit="return confirm('Cancel order {{ $sale->code }}? Its items go back into stock and {{ $L::money($sale->total) }} is taken off the ledger today. The receipt is kept.')">
                @csrf
                <input type="hidden" name="client_ref" value="{{ \Illuminate\Support\Str::uuid() }}">
                <label for="cancel-reason-{{ $sale->number }}">Reason (kept on the ledger)</label>
                <input id="cancel-reason-{{ $sale->number }}" name="reason" required maxlength="500" placeholder="e.g. customer returned the items">
                <button class="btn block danger" type="submit">Confirm cancellation</button>
                <small class="muted">Nothing is deleted: the sale stays, a cancellation entry of −{{ $L::money($sale->total) }} is added.</small>
            </form>
        </details>
    @endif
</div>
