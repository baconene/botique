@extends('layouts.admin')
@section('title', 'Point of sale')

@section('content')
<div class="page-head pos-page-head">
    <img class="ny-pos-logo" src="{{ asset('images/nycah-mark.jpg') }}" alt="{{ $store['StoreName'] }}" width="64" height="64">
    <div>
        <span class="eyebrow">Register · {{ auth('staff')->user()->cashierName() }}</span>
        <h1>Point of sale</h1>
    </div>
    <button class="btn ghost small" type="button" id="new-sale">New sale</button>
</div>

<div class="pos" id="pos"
     data-search="{{ route('admin.pos.search') }}"
     data-sale="{{ route('admin.pos.sale') }}"
     data-status="{{ route('admin.pos.status') }}"
     data-staff="{{ auth('staff')->id() }}"
     data-tax="{{ $store['TaxRatePercent'] }}"
     data-currency="{{ config('pos.currency_symbol') }}"
     data-discount="{{ $canDiscount ? '1' : '0' }}">
    <div>
        <div class="panel">
            <div class="pos-scan">
                <input id="scan" type="search" autocomplete="off" enterkeyhint="search" aria-label="Find an item"
                       placeholder="Find an item…">
                <button class="btn" type="button" id="scan-go">Find</button>
            </div>
            <div class="results" id="results"></div>
            <div class="pos-msg" id="msg" role="status"></div>
        </div>
        @if ($picks['total'] > 0)
            <section class="panel shelf" aria-labelledby="shelf-title" id="shelf"
                     data-items="{{ route('admin.pos.items') }}" data-seed="{{ $seed }}" data-next="{{ $picks['more'] ? 2 : '' }}">
                <div class="shelf-head">
                    <h2 id="shelf-title">Tap to add</h2>
                    <button class="btn small ghost" type="button" id="filters-toggle" aria-expanded="false" aria-controls="shelf-filters">Filters</button>
                </div>
                <div class="shelf-cats" role="group" aria-label="Show category">
                    <button type="button" data-cat="" aria-pressed="true">All</button>
                    @foreach ($shelf['categories'] as $cat)<button type="button" data-cat="{{ $cat }}" aria-pressed="false">{{ $cat }}</button>@endforeach
                </div>
                <form class="shelf-filters" id="shelf-filters" hidden>
                    <div class="field"><label for="f-size">Size</label><select id="f-size" name="size"><option value="">Any size</option>@foreach ($shelf['sizes'] as $o)<option>{{ $o }}</option>@endforeach</select></div>
                    <div class="field"><label for="f-color">Color</label><select id="f-color" name="color"><option value="">Any color</option>@foreach ($shelf['colors'] as $o)<option>{{ $o }}</option>@endforeach</select></div>
                    <div class="field"><label for="f-brand">Brand</label><select id="f-brand" name="brand"><option value="">Any brand</option>@foreach ($shelf['brands'] as $o)<option>{{ $o }}</option>@endforeach</select></div>
                    <div class="field"><label for="f-sort">Sort by</label><select id="f-sort" name="sort">
                        <option value="random">Shuffle</option><option value="newest">Newest first</option>
                        <option value="price_asc">Lowest price</option><option value="price_desc">Highest price</option><option value="name">Name A–Z</option>
                    </select></div>
                    <div class="field"><label for="f-min">Price from</label><input id="f-min" name="min" type="number" min="0" step="1" inputmode="decimal" placeholder="0"></div>
                    <div class="field"><label for="f-max">Price to</label><input id="f-max" name="max" type="number" min="0" step="1" inputmode="decimal" placeholder="Any"></div>
                    <div class="shelf-filter-actions"><button class="btn accent" type="submit">Show items</button><button class="btn ghost" type="button" id="filters-clear">Clear filters</button></div>
                </form>
                <p class="shelf-count muted" id="shelf-count" aria-live="polite">{{ $picks['total'] }} {{ $picks['total'] === 1 ? 'item' : 'items' }} in stock</p>
                <div class="shelf-grid" id="shelf-grid">@include('partials.picks', ['items' => $picks['items']])</div>
                <p class="shelf-empty muted" id="shelf-empty" hidden>No items match these filters. <button type="button" class="text-link" id="empty-clear">Clear filters</button></p>
                <div class="shelf-more" id="shelf-more" aria-hidden="true"></div>
            </section>
        @endif
    </div>

    <div class="panel summary" id="checkout" aria-labelledby="checkout-title">
        <div class="drawer-head">
            <span class="drawer-handle" aria-hidden="true"></span>
            <button class="drawer-close" type="button" id="close-checkout" aria-label="Close the sale">✕</button>
        </div>
        {{-- Step 1: the items. Step 2: payment. Each step fits on one screen. --}}
        <section class="sale-step step-items" id="step-items" aria-labelledby="checkout-title">
            <div class="cart-head">
                <h2 id="checkout-title">Current sale <span class="badge" id="cart-count">0</span></h2>
                <button class="btn small ghost" type="button" id="clear-cart" disabled>Clear</button>
            </div>
            <ul class="cart-lines" id="cart" aria-label="Items in this sale">
                <li class="cart-empty">Tap an item or scan a barcode to start.</li>
            </ul>
            <div class="step-foot">
                <div class="step-total"><span>Total <small>incl. {{ rtrim(rtrim(number_format((float) $store['TaxRatePercent'], 3), '0'), '.') }}% tax</small></span><strong id="items-total">–</strong></div>
                <button class="btn accent block to-pay" type="button" id="to-pay" disabled>Add items to continue</button>
            </div>
        </section>

        <section class="sale-step step-pay" id="step-pay" aria-label="Payment" hidden>
            <div class="pay-head">
                <button class="btn small ghost" type="button" id="back-items">← Items <span id="back-count"></span></button>
                <span class="pay-step-label">Step 2 of 2 · Payment</span>
            </div>
            <details class="pay-total">
                <summary><span>Total <em class="disc-badge" id="disc-badge" hidden></em></span><strong id="total">–</strong></summary>
                <div class="row"><span>Subtotal</span><strong id="sub">–</strong></div>
                <div class="row">
                    <label for="disc">Discount %</label>
                    <input id="disc" type="number" min="0" max="100" step="0.5" value="0" @disabled(!$canDiscount)
                           title="{{ $canDiscount ? '' : 'Your role does not allow discounts' }}">
                </div>
                <div class="row">
                    <label for="disc-fixed">Discount {{ config('pos.currency_symbol') }}</label>
                    <input id="disc-fixed" inputmode="decimal" placeholder="0.00" @disabled(!$canDiscount) aria-describedby="disc-reason">
                </div>
                <div class="row disc-reason-row" id="disc-reason-row" hidden><small id="disc-reason"></small><button type="button" class="btn small ghost" id="disc-clear">Remove</button></div>
                <div class="row"><span>Receipt discount</span><span id="discAmt">–</span></div>
                <div class="row" id="item-disc-row" hidden><span>Item discounts <small>(in the prices)</small></span><span id="itemDiscAmt">–</span></div>
                <div class="row"><span>Tax ({{ rtrim(rtrim(number_format((float) $store['TaxRatePercent'], 3), '0'), '.') }}%)</span><span id="tax">–</span></div>
            </details>
        @php($firstTender = in_array('Cash', $tenders, true) ? 'Cash' : $tenders[0])
        <span class="choice-label" id="channel-label">Sold via</span>
        <div class="paymethods channels" role="group" aria-labelledby="channel-label">
            @foreach ($channels as $i => $ch)
                <button type="button" data-ch="{{ $ch }}" class="{{ $i === 0 ? 'on' : '' }}" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}">{{ $ch }}</button>
            @endforeach
        </div>
        <span class="choice-label" id="tender-label">Payment</span>
        <div class="paymethods" role="group" aria-labelledby="tender-label">
            @foreach ($tenders as $m)
                <button type="button" data-m="{{ $m }}" class="{{ $m === $firstTender ? 'on' : '' }}" aria-pressed="{{ $m === $firstTender ? 'true' : 'false' }}">{{ $m }}</button>
            @endforeach
        </div>
        @foreach ($tenderDetails as $tname => $td)
            @if ($td['qr'] || $td['account_number'] || $td['instructions'])
                <div class="tender-info" data-tender-info="{{ $tname }}" @if ($tname !== $firstTender) hidden @endif>
                    @if ($td['qr'])<img src="{{ route('media.tender', $td['qr']) }}" alt="{{ $tname }} QR code for the customer to scan" width="180" height="180">@endif
                    <div>
                        <strong>Pay with {{ $tname }}</strong>
                        @if ($td['account_name'])<span>{{ $td['account_name'] }}</span>@endif
                        @if ($td['account_number'])<span class="tender-acct">{{ $td['account_number'] }}</span>@endif
                        @if ($td['instructions'])<small>{{ $td['instructions'] }}</small>@endif
                        @if ($td['qr'])<button type="button" class="btn small ghost" data-qr-zoom>Show big for the customer</button>@endif
                    </div>
                </div>
            @endif
        @endforeach
        <div id="cash-box" @if ($firstTender !== 'Cash') style="display:none" @endif>
            <label for="tendered" id="tendered-label">Cash received</label>
            <input id="tendered" inputmode="decimal" placeholder="Leave blank for exact amount">
            <div class="quick">
                <button class="btn small ghost" type="button" data-q="0">Exact</button>
                <button class="btn small ghost" type="button" data-q="500">{{ config('pos.currency_symbol') }}500</button>
                <button class="btn small ghost" type="button" data-q="1000">{{ config('pos.currency_symbol') }}1,000</button>
            </div>
            <div class="row"><span>Change due</span><strong id="change">–</strong></div>
            <p class="short-hint" id="short-hint" hidden></p>
        </div>
        <p class="pos-msg" id="checkout-msg" role="status"></p>
        <button class="btn ok block complete-btn" type="button" id="complete" data-state="empty" aria-describedby="complete-hint">
            <span class="cb-spinner" aria-hidden="true"></span>
            <span class="cb-text"><span class="cb-label" id="complete-label">Add items to check out</span><span class="cb-total" id="complete-total"></span></span>
        </button>
        <p class="complete-hint" id="complete-hint">Saved once, even if you tap twice. <span class="kbd-hint"><kbd>Ctrl</kbd> + <kbd>Enter</kbd></span></p>
        <p class="muted summary-note" style="font-size:.8rem; margin-top:.8em">The server calculates the final total, tax and stock, exactly like the in-store register.</p>
        </section>
    </div>
</div>

{{-- Phones and small tablets: the sale panel above (items + payment) becomes a bottom drawer opened from this bar. --}}
<div class="drawer-backdrop" id="checkout-backdrop" hidden></div>
<div class="checkout-bar" id="checkout-bar">
    <button class="checkout-bar-sum" type="button" id="bar-summary" aria-controls="checkout" disabled>
        <span id="bar-count">No items</span><strong id="bar-total">–</strong><span class="bar-last" id="bar-last" aria-live="polite"></span>
    </button>
    <button class="btn accent" type="button" id="open-checkout" aria-controls="checkout" aria-expanded="false" disabled>Review &amp; pay</button>
</div>

<dialog class="short-dialog" id="short-dialog" aria-labelledby="short-title">
    <h2 id="short-title"><span id="short-channel"></span> paid less than the total</h2>
    <dl class="short-sum">
        <div><dt>Total</dt><dd id="short-total"></dd></div>
        <div><dt>Received</dt><dd id="short-paid"></dd></div>
        <div class="short-gap"><dt>Short</dt><dd id="short-amount"></dd></div>
    </dl>
    <p>Record the short amount as a discount on this receipt? The total becomes what was received, and the discount shows in Reports → Discounts under this channel.</p>
    <div class="short-actions">
        <button type="button" class="btn ghost" id="short-no">No, change the amount</button>
        <button type="button" class="btn accent" id="short-yes">Yes, record discount and complete</button>
    </div>
</dialog>
<div class="modal" id="done" role="dialog" aria-modal="true" aria-labelledby="done-title" aria-describedby="done-detail">
    <div class="box">
        <h2 class="eyebrow" id="done-title">Sale complete</h2>
        <div class="big" id="done-total">–</div>
        <p id="done-detail" class="muted"></p>
        <p id="done-replay" class="done-replay" hidden>This sale had already been saved, so it was not charged twice.</p>
        <div style="display:flex; gap:10px; justify-content:center; margin-top: 16px">
            <a class="btn ghost" id="done-receipt" href="#" target="_blank">Print receipt</a>
            <button class="btn accent" type="button" id="done-new">New sale</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/pos.js') }}?v=12"></script>
<script>
// Tender QR: match the selected tender after a restored sale, and enlarge the QR for the customer.
(() => {
    const sync = () => { const on = document.querySelector('[data-m].on'); document.querySelectorAll('[data-tender-info]').forEach((el) => { el.hidden = !on || el.dataset.tenderInfo !== on.dataset.m; }); };
    setTimeout(sync, 0);
    document.addEventListener('click', (e) => {
        const zoom = e.target.closest('[data-qr-zoom]');
        const box = document.querySelector('.qr-zoom');
        if (box && (e.target === box || e.target.closest('.qr-zoom button'))) { box.remove(); return; }
        if (!zoom) return;
        const img = zoom.closest('[data-tender-info]').querySelector('img');
        const d = document.createElement('div');
        d.className = 'qr-zoom'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-label', 'QR code');
        d.innerHTML = '<figure><img alt=""><figcaption></figcaption><button type="button" class="btn">Close</button></figure>';
        d.querySelector('img').src = img.src;
        d.querySelector('figcaption').textContent = zoom.closest('[data-tender-info]').querySelector('strong').textContent;
        document.body.appendChild(d);
        d.querySelector('button').focus();
    });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { const b = document.querySelector('.qr-zoom'); if (b) b.remove(); } });
})();
</script>
@endpush
