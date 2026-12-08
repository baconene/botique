// Browser POS. Totals shown here are a preview; the server recalculates them (same rules as the
// Windows register) and the receipt prints the server's figures.
(function () {
    const root = document.getElementById('pos');
    if (!root) return;

    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const cur = root.dataset.currency;
    const taxRate = parseFloat(root.dataset.tax) || 0;
    const canDiscount = root.dataset.discount === '1';

    let cart = [];           // {product_id, barcode, name, size, color, price (cents), quantity, stock}
    let method = (document.querySelector('[data-m].on') || { dataset: { m: 'Cash' } }).dataset.m;
    let channel = (document.querySelector('[data-ch].on') || { dataset: { ch: '' } }).dataset.ch;
    let discFixed = 0;      // peso discount on the whole receipt (cents), e.g. a channel that paid short
    let discReason = '';
    const offStore = () => channel !== '' && channel !== 'In store';
    let clientRef = newRef(); // one per sale: a retried request can never charge twice
    let busy = false;
    const narrow = window.matchMedia('(max-width: 1000px)');

    function newRef() {
        return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'web-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }
    const cents = (v) => Math.round(parseFloat(String(v).replace(/[^0-9.\-]/g, '')) * 100) || 0;
    const money = (c) => cur + (c / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    const roundHalfAway = (x) => Math.sign(x) * Math.round(Math.abs(x));

    function say(text, kind) {
        // The drawer has its own line so checkout errors are never hidden behind it.
        const inDrawer = $('checkout').classList.contains('open');
        ['msg', 'checkout-msg'].forEach((id) => {
            const m = $(id);
            if (!m || (id === 'checkout-msg' && !inDrawer)) return;
            m.setAttribute('aria-live', kind === 'bad' ? 'assertive' : 'polite');
            m.textContent = text;
            m.className = 'pos-msg ' + (kind || '');
        });
    }

    async function getJson(url) {
        const r = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
        if (r.status === 401 || r.status === 419) { location.href = '/login'; throw new Error('Signed out'); }
        return r.json();
    }

    // ---------------- search / scan ----------------
    let timer = null;
    async function search(q, addIfExact) {
        q = q.trim();
        if (!q) { hideResults(); return; }
        const res = await getJson(root.dataset.search + '?q=' + encodeURIComponent(q));
        const items = res.data || [];
        if (addIfExact && (res.exact || items.length === 1)) {
            add(items[0]);
            $('scan').value = '';
            hideResults();
            return;
        }
        if (addIfExact && items.length === 0) { say('No item matches "' + q + '".', 'bad'); hideResults(); return; }
        showResults(items);
    }

    function showResults(items) {
        const box = $('results');
        if (!items.length) { hideResults(); return; }
        box.innerHTML = items.map((it, i) =>
            '<button type="button" data-i="' + i + '"><span><strong>' + esc(it.name) + '</strong> ' +
            '<span class="muted">' + esc([it.size, it.color].filter(Boolean).join(' / ')) + '</span></span>' +
            '<span>' + money(cents(it.price)) + ' <span class="badge ' + (it.quantity > 0 ? 'ok' : 'bad') + '">' + it.quantity + '</span></span></button>'
        ).join('');
        box.classList.add('show');
        box.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
            add(items[+b.dataset.i]);
            $('scan').value = '';
            hideResults();
            $('scan').focus();
        }));
    }
    function hideResults() { $('results').classList.remove('show'); $('results').innerHTML = ''; }

    $('scan').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); search($('scan').value, true); }
        if (e.key === 'Escape') hideResults();
    });
    $('scan').addEventListener('input', () => {
        clearTimeout(timer);
        const q = $('scan').value;
        if (q.trim().length < 2) { hideResults(); return; }
        timer = setTimeout(() => search(q, false), 250);
    });
    $('scan-go').addEventListener('click', () => search($('scan').value, true));

    // ---------------- cart ----------------
    function add(it) {
        const price = cents(it.price);
        const line = cart.find((l) => l.product_id === it.id && l.price === price);
        if (line) line.quantity++;
        else cart.push({ product_id: it.id, barcode: it.barcode, name: it.name, size: it.size, color: it.color, price: price, list: price, quantity: 1, stock: it.quantity });
        const inCart = cart.filter((l) => l.product_id === it.id).reduce((n, l) => n + l.quantity, 0);
        if (inCart > it.quantity) say('Added ' + it.name + ', but only ' + it.quantity + ' in stock.', 'bad');
        else say('Added ' + it.name + ' – ' + money(price), 'ok');
        const last = $('bar-last');
        if (last) {
            last.textContent = '+ ' + it.name + (it.size ? ' ' + it.size : '') + ' (×' + inCart + ')';
            last.classList.remove('pop'); void last.offsetWidth; last.classList.add('pop');
        }
        render(cart.findIndex((l) => l.product_id === it.id && l.price === price));
    }

    // Two steps in the sale panel so neither needs scrolling: 1 = items, 2 = payment.
    let step = 'items';
    let editing = -1;   // line whose price is being edited (shown as a box only while editing)
    function setStep(next, focus) {
        if (next === 'pay' && !cart.length) next = 'items';
        step = next;
        $('step-items').hidden = step !== 'items';
        $('step-pay').hidden = step !== 'pay';
        $('checkout').dataset.step = step;
        if (focus !== false) (step === 'pay' ? $('back-items') : $('to-pay')).focus({ preventScroll: true });
    }

    // Items in the sale: always in the sale panel (beside the grid on wide screens, in the drawer on phones).
    // + / − steppers change the quantity in one tap; the number can still be typed.
    function render(focusLine) {
        const list = $('cart');
        if (!cart.length) {
            list.innerHTML = '<li class="cart-empty">Tap an item or scan a barcode to start.</li>';
        } else {
            list.innerHTML = cart.map((l, i) => {
                const inCart = cart.filter((x) => x.product_id === l.product_id).reduce((n, x) => n + x.quantity, 0);
                const short = typeof l.stock === 'number' && inCart > l.stock;
                const variant = [l.size, l.color].filter(Boolean).join(' / ');
                return '<li class="cart-line' + (short ? ' is-short' : '') + '" data-line="' + i + '">' +
                    '<div class="cl-info"><strong>' + esc(l.name) + '</strong>' +
                    '<span class="cl-meta"><span class="cl-var">' + esc(variant || 'No size or colour') + '</span>' + (canDiscount
                        ? (editing === i
                            ? '<label class="cl-price">Off each<input data-off="' + i + '" value="' + (l.list > l.price ? ((l.list - l.price) / 100).toFixed(2) : '') + '" placeholder="₱ or %" inputmode="decimal" aria-label="Discount on each ' + esc(l.name) + ', in pesos or percent (e.g. 50 or 10%)"></label>'
                            : '<button type="button" class="cl-price-btn" data-edit="' + i + '" aria-label="Discount ' + esc(l.name) + ', now ' + money(l.price) + '">' + money(l.price) + (l.list && l.price < l.list ? ' <s>' + money(l.list) + '</s> <span class="cl-off">−' + money(l.list - l.price) + '</span>' : ' · discount') + ' ✎</button>')
                        : '<span class="cl-plain">' + money(l.price) + '</span>') +
                    '</span>' + (short ? '<em>Only ' + Math.max(0, l.stock) + ' in stock</em>' : '') + '</div>' +
                    '<div class="cl-qty" role="group" aria-label="Quantity of ' + esc(l.name) + '">' +
                    '<button type="button" data-dec="' + i + '" aria-label="One less">' + (l.quantity === 1 ? '🗑' : '−') + '</button>' +
                    '<input data-qty="' + i + '" type="number" min="1" max="999" value="' + l.quantity + '" inputmode="numeric" aria-label="Quantity">' +
                    '<button type="button" data-inc="' + i + '" aria-label="One more">+</button></div>' +
                    '<strong class="cl-total">' + money(l.price * l.quantity) + '</strong>' +
                    '<button type="button" class="cl-rm" data-rm="' + i + '" aria-label="Remove ' + esc(l.name) + ' ' + esc(variant) + '">✕</button></li>';
            }).join('');
            const box = list.querySelector('[data-off="' + editing + '"]');
            if (box) { box.focus(); box.select(); }
            if (typeof focusLine === 'number') {
                const li = list.querySelector('[data-line="' + focusLine + '"]');
                if (li) { li.classList.add('flash'); li.scrollIntoView({ block: 'nearest' }); }
            }
        }
        totals();
        syncPicks();
    }

    // One listener for the whole list (the rows are redrawn on every change).
    $('cart').addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (!b || busy) return;
        if (b.dataset.edit !== undefined) { editing = +b.dataset.edit; render(); return; }
        if (b.dataset.inc !== undefined) { cart[+b.dataset.inc].quantity = Math.min(999, cart[+b.dataset.inc].quantity + 1); render(+b.dataset.inc); }
        else if (b.dataset.dec !== undefined) { const i = +b.dataset.dec; if (cart[i].quantity > 1) { cart[i].quantity--; render(i); } else { cart.splice(i, 1); render(); } }
        else if (b.dataset.rm !== undefined) { cart.splice(+b.dataset.rm, 1); editing = -1; render(); }
    });
    $('cart').addEventListener('change', (e) => {
        const el = e.target;
        if (el.dataset.qty !== undefined) { const q = parseInt(el.value, 10); cart[+el.dataset.qty].quantity = q > 0 ? Math.min(q, 999) : 1; render(); }
        if (el.dataset.off !== undefined) {
            // Ignore the second "change" the browser fires when render() removes the focused box.
            if (+el.dataset.off !== editing) return;
            const l = cart[+el.dataset.off];
            const base = l.list || l.price;
            const v = el.value.trim();
            const off = v === '' ? 0 : v.endsWith('%') ? roundHalfAway(base * Math.min(100, Math.max(0, parseFloat(v) || 0)) / 100) : Math.max(0, cents(v) || 0);
            l.list = base;
            l.price = Math.max(0, base - off);
            editing = -1; render();
        }
    });
    $('cart').addEventListener('keydown', (e) => {
        if (e.target.dataset.off !== undefined && (e.key === 'Enter' || e.key === 'Escape')) {
            e.preventDefault();
            if (e.key === 'Enter') e.target.dispatchEvent(new Event('change', { bubbles: true })); else { editing = -1; render(); }
        }
    });
    $('cart').addEventListener('focusout', (e) => {
        if (e.target.dataset.off !== undefined) setTimeout(() => { if (editing === +e.target.dataset.off) { editing = -1; render(); } }, 150);
    });

    /** Takes one piece of a product off the sale (the − on its grid card). */
    function removeOne(productId) {
        for (let i = cart.length - 1; i >= 0; i--) {
            if (cart[i].product_id !== productId) continue;
            if (cart[i].quantity > 1) cart[i].quantity--; else cart.splice(i, 1);
            say('Removed one.', 'ok');
            render();
            return;
        }
    }

    // Show how many of each item are already in the cart on its grid card.
    function syncPicks() {
        document.querySelectorAll('.pick[data-id]').forEach((card) => {
            const n = cart.filter((l) => l.product_id === card.dataset.id).reduce((s, l) => s + l.quantity, 0);
            card.querySelector('.pick-count').textContent = n ? '×' + n : '';
            card.classList.toggle('in-cart', n > 0);
            const minus = card.parentElement && card.parentElement.querySelector('.pick-minus');
            if (minus) minus.hidden = n === 0;
        });
    }

    function totals() {
        const sub = cart.reduce((s, l) => s + l.price * l.quantity, 0);
        const pct = canDiscount ? Math.min(Math.max(parseFloat($('disc').value) || 0, 0), 100) : 0;
        const pctDisc = roundHalfAway(sub * pct / 100);
        const disc = pctDisc + Math.max(0, Math.min(canDiscount ? discFixed : 0, sub - pctDisc));
        const tax = roundHalfAway((sub - disc) * taxRate / 100);
        const total = sub - disc + tax;
        const listSub = cart.reduce((s, l) => s + (l.list || l.price) * l.quantity, 0);
        $('item-disc-row').hidden = listSub <= sub;
        $('itemDiscAmt').textContent = '−' + money(listSub - sub);
        $('disc-reason-row').hidden = !(discFixed > 0 && discReason);
        $('disc-reason').textContent = discReason;
        $('disc-badge').hidden = !(disc > 0 || listSub > sub);
        $('disc-badge').textContent = 'saved ' + money(disc + listSub - sub);
        $('sub').textContent = money(sub);
        $('discAmt').textContent = disc ? '−' + money(disc) : money(0);
        $('tax').textContent = money(tax);
        $('total').textContent = money(total);
        const count = cart.reduce((n, l) => n + l.quantity, 0);
        $('bar-count').textContent = count ? count + (count === 1 ? ' item' : ' items') : 'No items';
        $('bar-total').textContent = money(total);
        $('open-checkout').disabled = !count;
        $('bar-summary').disabled = !count;
        $('items-total').textContent = count ? money(total) : '–';
        $('to-pay').disabled = !count;
        $('to-pay').textContent = count ? 'Continue to payment · ' + money(total) : 'Add items to continue';
        $('back-count').textContent = count ? '(' + count + ')' : '';
        if (!count && step === 'pay') setStep('items', false);
        $('cart-count').textContent = count;
        $('clear-cart').disabled = !count;
        if (!count) $('bar-last').textContent = '';
        if (!count) closeCheckout();
        const t = $('tendered').value.trim();
        let short = 0;
        if ((method === 'Cash' || offStore()) && t) {
            const ch = cents(t) - total;
            short = ch < 0 ? -ch : 0;
            $('change').textContent = ch >= 0 ? money(method === 'Cash' ? ch : 0) : 'Short ' + money(-ch);
            $('change').style.color = ch >= 0 ? 'var(--ok)' : 'var(--bad)';
        } else { $('change').textContent = money(0); $('change').style.color = ''; }
        const hint = $('short-hint');
        hint.hidden = !(short > 0 && offStore() && canDiscount);
        if (!hint.hidden) hint.textContent = (channel || 'The channel') + ' paid ' + money(short) + ' less. Completing the sale will ask to record it as a discount.';
        updateButton(total, count);
        persist();
        return total;
    }

    $('disc').addEventListener('input', totals);
    $('disc-fixed').addEventListener('input', () => { discFixed = Math.max(0, cents($('disc-fixed').value) || 0); discReason = ''; totals(); });
    $('disc-clear').addEventListener('click', () => { discFixed = 0; discReason = ''; $('disc-fixed').value = ''; totals(); });
    // "Amount received": cash change for Cash; for online channels (TikTok, Shopee…) what the channel actually paid.
    function syncReceived() {
        const show = method === 'Cash' || offStore();
        $('cash-box').style.display = show ? '' : 'none';
        $('tendered-label').textContent = method === 'Cash' && !offStore() ? 'Cash received' : 'Amount received' + (offStore() ? ' from ' + channel : '');
    }
    $('tendered').addEventListener('input', totals);
    const pick = (selector, b) => document.querySelectorAll(selector).forEach((x) => {
        x.classList.toggle('on', x === b);
        x.setAttribute('aria-pressed', String(x === b));
    });
    document.querySelectorAll('[data-m]').forEach((b) => b.addEventListener('click', () => {
        method = b.dataset.m;
        pick('[data-m]', b);
        syncReceived();
        document.querySelectorAll('[data-tender-info]').forEach((el) => { el.hidden = el.dataset.tenderInfo !== method; });
        totals();
    }));
    document.querySelectorAll('[data-ch]').forEach((b) => b.addEventListener('click', () => {
        channel = b.dataset.ch;
        pick('[data-ch]', b);
        syncReceived();
        totals();
    }));
    document.querySelectorAll('[data-q]').forEach((b) => b.addEventListener('click', () => {
        const q = parseInt(b.dataset.q, 10);
        $('tendered').value = q === 0 ? (totals() / 100).toFixed(2) : q.toFixed(2);
        totals();
    }));

    // ---------------- tap-to-add grid: 25 at a time, more load as you scroll ----------------
    const shelf = $('shelf');
    if (shelf) {
        const grid = $('shelf-grid');
        const form = $('shelf-filters');
        let category = '';
        let next = shelf.dataset.next ? parseInt(shelf.dataset.next, 10) : null;
        let loading = false;
        let generation = 0; // a newer filter change wins over an older, slower request

        grid.addEventListener('click', (e) => {
            const minus = e.target.closest('.pick-minus');
            if (minus) { removeOne(minus.dataset.minus); return; }
            const card = e.target.closest('.pick[data-item]');
            if (!card) return;
            add(JSON.parse(card.dataset.item));
            card.classList.remove('bump'); void card.offsetWidth; card.classList.add('bump');
        });

        function filters() {
            const p = new URLSearchParams(new FormData(form));
            Array.from(p.keys()).forEach((k) => { if (!p.get(k)) p.delete(k); });
            if (category) p.set('category', category);
            p.set('seed', shelf.dataset.seed);
            return p;
        }
        function activeCount() {
            const d = new FormData(form);
            return ['size', 'color', 'brand', 'min', 'max'].filter((k) => d.get(k)).length + (d.get('sort') && d.get('sort') !== 'random' ? 1 : 0);
        }
        async function load(page, replace) {
            if (loading && !replace) return;
            const mine = replace ? ++generation : generation;
            loading = true;
            shelf.classList.add('is-loading');
            try {
                const p = filters(); p.set('page', page);
                const res = await getJson(shelf.dataset.items + '?' + p.toString());
                if (mine !== generation) return;
                if (replace) grid.innerHTML = '';
                grid.insertAdjacentHTML('beforeend', res.html || '');
                next = res.next;
                $('shelf-count').textContent = res.total + (res.total === 1 ? ' item' : ' items') + (activeCount() || category ? ' match' : ' in stock');
                $('shelf-empty').hidden = res.total > 0;
                syncPicks();
            } catch (e) {
                if (mine === generation) $('shelf-count').textContent = 'Could not load items. Check the connection and try again.';
            } finally {
                if (mine === generation) { loading = false; shelf.classList.remove('is-loading'); }
                if (mine === generation && next && nearBottom()) load(next, false);
            }
        }
        const more = $('shelf-more');
        const nearBottom = () => more.getBoundingClientRect().top < window.innerHeight + 600;
        if ('IntersectionObserver' in window) {
            new IntersectionObserver((entries) => {
                if (entries.some((en) => en.isIntersecting) && next && !loading) load(next, false);
            }, { rootMargin: '600px 0px' }).observe(more);
        }
        function restart() { next = null; load(1, true); }

        document.querySelectorAll('.shelf-cats button').forEach((chip) => chip.addEventListener('click', () => {
            category = chip.dataset.cat;
            document.querySelectorAll('.shelf-cats button').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
            chip.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
            restart();
        }));
        $('filters-toggle').addEventListener('click', () => {
            form.hidden = !form.hidden;
            $('filters-toggle').setAttribute('aria-expanded', String(!form.hidden));
        });
        function labelToggle() {
            const n = activeCount();
            $('filters-toggle').textContent = n ? 'Filters (' + n + ')' : 'Filters';
        }
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            labelToggle();
            if (narrow.matches) { form.hidden = true; $('filters-toggle').setAttribute('aria-expanded', 'false'); }
            restart();
        });
        const clear = () => { form.reset(); labelToggle(); restart(); };
        $('filters-clear').addEventListener('click', clear);
        $('empty-clear').addEventListener('click', () => {
            category = '';
            document.querySelectorAll('.shelf-cats button').forEach((c) => c.setAttribute('aria-pressed', String(c.dataset.cat === '')));
            clear();
        });
    }

    // ---------------- wide screens: the sale panel always ends at the bottom of the window ----------------
    // It sits below the page header until you scroll, then sticks to the top. Its height follows the space that is
    // actually visible, so "Continue to payment" and "Complete sale" are always on screen without scrolling.
    const salePanel = $('checkout');
    let fitQueued = false;
    function fitPanel() {
        fitQueued = false;
        if (narrow.matches) { salePanel.style.removeProperty('--sale-h'); return; }
        const top = Math.max(16, salePanel.getBoundingClientRect().top);
        salePanel.style.setProperty('--sale-h', Math.max(360, Math.floor(window.innerHeight - top - 16)) + 'px');
    }
    const queueFit = () => { if (!fitQueued) { fitQueued = true; requestAnimationFrame(fitPanel); } };
    window.addEventListener('scroll', queueFit, { passive: true });
    window.addEventListener('resize', queueFit);
    narrow.addEventListener('change', queueFit);
    fitPanel();

    // ---------------- checkout drawer (phones / small tablets) ----------------
    const drawer = $('checkout');
    function openCheckout() {
        if (!narrow.matches || !cart.length) return;
        $('checkout-msg').textContent = '';
        drawer.classList.add('open');
        drawer.setAttribute('role', 'dialog');
        drawer.setAttribute('aria-modal', 'true');
        $('checkout-backdrop').hidden = false;
        requestAnimationFrame(() => $('checkout-backdrop').classList.add('show'));
        document.body.classList.add('drawer-open');
        $('open-checkout').setAttribute('aria-expanded', 'true');
        $('close-checkout').focus();
    }
    function closeCheckout(restoreFocus) {
        if (!drawer.classList.contains('open')) return;
        drawer.classList.remove('open');
        drawer.removeAttribute('role');
        drawer.removeAttribute('aria-modal');
        $('checkout-backdrop').classList.remove('show');
        $('checkout-backdrop').hidden = true;
        document.body.classList.remove('drawer-open');
        $('open-checkout').setAttribute('aria-expanded', 'false');
        if (restoreFocus !== false) $('open-checkout').focus();
    }
    $('open-checkout').addEventListener('click', openCheckout);
    $('bar-summary').addEventListener('click', openCheckout);
    $('clear-cart').addEventListener('click', () => $('new-sale').click());
    $('to-pay').addEventListener('click', () => setStep('pay'));
    $('back-items').addEventListener('click', () => setStep('items'));
    $('close-checkout').addEventListener('click', () => closeCheckout());
    $('checkout-backdrop').addEventListener('click', () => closeCheckout());
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeCheckout(); });
    narrow.addEventListener('change', () => { if (!narrow.matches) closeCheckout(false); });

    // ---------------- saving a sale: once, and only once ----------------
    // Each sale has one client_ref. It is kept with the cart in this tab's storage, so a double tap, a timeout,
    // a lost connection or a page reload all ask the server about the SAME sale instead of ringing it up again.
    const STORE = 'pos.sale.' + (root.dataset.staff || '');
    let attempted = false;   // a request for this client_ref was sent and its outcome is unknown (or failed)
    let saved = false;       // this client_ref is recorded; only "New sale" moves on
    let lastFocus = null;

    function persist() {
        try {
            if (saved || (!cart.length && !attempted)) { sessionStorage.removeItem(STORE); return; }
            sessionStorage.setItem(STORE, JSON.stringify({ ref: clientRef, cart: cart, method: method, channel: channel,
                disc: $('disc').value, discFixed: discFixed, discReason: discReason, tendered: $('tendered').value, attempted: attempted, at: Date.now() }));
        } catch (e) { /* storage unavailable: retry protection still works while this page stays open */ }
    }
    function forget() { try { sessionStorage.removeItem(STORE); } catch (e) { /* ignore */ } }

    function updateButton(total, count) {
        const btn = $('complete');
        const state = busy ? 'saving' : saved ? 'saved' : !count ? 'empty' : attempted ? 'retry' : 'ready';
        btn.dataset.state = state;
        btn.setAttribute('aria-busy', String(state === 'saving'));
        // aria-disabled (not disabled) keeps keyboard focus on the button while it saves.
        btn.setAttribute('aria-disabled', String(state === 'empty' || state === 'saving' || state === 'saved'));
        $('complete-label').textContent = { empty: 'Add items to check out', ready: 'Complete sale', saving: 'Saving sale…', retry: 'Try again', saved: 'Sale saved' }[state];
        $('complete-total').textContent = state === 'ready' || state === 'retry' ? money(total) : '';
        $('open-checkout').setAttribute('aria-label', count ? 'Checkout, ' + count + (count === 1 ? ' item, ' : ' items, ') + money(total) : 'Checkout, no items yet');
    }

    // Nothing in the sale can change while it is being saved.
    function setLocked(on) {
        root.classList.toggle('is-saving', on);
        root.querySelectorAll('#cart input, #cart button, [data-m], [data-ch], [data-q], #disc, #disc-fixed, #tendered, #scan, #scan-go, .pick, .pick-minus, #clear-cart, .shelf-cats button')
            .forEach((el) => {
                if (on) { el.dataset.wasDisabled = el.disabled ? '1' : ''; el.disabled = true; }
                else if (el.dataset.wasDisabled !== '1') { el.disabled = false; }
            });
        $('new-sale').disabled = on;
    }

    function openDone() {
        lastFocus = document.activeElement;
        $('done').classList.add('show');
        $('done-new').focus();
    }
    $('done').addEventListener('keydown', (e) => {   // keep keyboard focus inside the dialog
        if (e.key !== 'Tab') return;
        const first = $('done-receipt'), last = $('done-new');
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });

    function finish(s, receiptUrl, replayed) {
        saved = true;
        attempted = false;
        forget();
        $('done-total').textContent = money(cents(s.total));
        $('done-detail').textContent = 'Receipt ' + s.code + ' · ' + (s.channel ? s.channel + ' · ' : '') + s.payment_method +
            (s.payment_method === 'Cash' && cents(s.change_due) > 0 ? ' · Change due ' + money(cents(s.change_due)) : '');
        $('done-receipt').href = receiptUrl;
        $('done-replay').hidden = !replayed;
        closeCheckout(false);
        totals();
        openDone();
        say('Sale ' + s.code + ' saved.' + (replayed ? ' It had already been saved, so nothing was charged twice.' : ''), 'ok');
    }

    // The same client_ref was already saved with a different cart: say so, and let the cashier choose to start
    // a fresh receipt for these items (a deliberate second sale, never an automatic one).
    function conflict(message) {
        say(message, 'bad');
        ['msg', 'checkout-msg'].forEach((id) => {
            const m = $(id);
            if (!m || !m.textContent) return;
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn small ghost msg-action';
            b.textContent = 'Ring up these items as a new sale';
            b.addEventListener('click', () => {
                clientRef = newRef();
                attempted = false;
                totals();
                say('New receipt started for these items. Press Complete sale when ready.', 'ok');
                $('complete').focus();
            });
            m.appendChild(document.createTextNode(' '));
            m.appendChild(b);
        });
    }

    async function complete() {
        if (busy || saved || $('done').classList.contains('show')) return;
        if (!cart.length) { say('Add at least one item first.', 'bad'); return; }
        const tIn = $('tendered').value.trim();
        if (!attempted && tIn && offStore() && canDiscount) {
            const due = totals();
            const got = cents(tIn);
            if (got >= 0 && got < due) { askShort(due, got); return; }
        }
        const payload = {
            client_ref: clientRef,
            payment_method: method,
            channel: channel,
            discount_percent: canDiscount ? (parseFloat($('disc').value) || 0) : 0,
            discount_fixed: canDiscount && discFixed > 0 ? (discFixed / 100).toFixed(2) : undefined,
            discount_reason: canDiscount && discFixed > 0 ? (discReason || 'Discount') : undefined,
            lines: cart.map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_price: (l.price / 100).toFixed(2) })),
        };
        const t = $('tendered').value.trim();
        if (method === 'Cash' && t) payload.amount_tendered = (cents(t) / 100).toFixed(2);

        const retrying = attempted;
        busy = true;
        attempted = true;          // from here until the server answers, the outcome is unknown
        setLocked(true);
        totals();                  // shows "Saving sale…" and stores the ref with the cart
        say(retrying ? 'Trying again with the same sale…' : 'Saving sale…');
        const ctl = new AbortController();
        const timer = setTimeout(() => ctl.abort(), 20000);
        try {
            const r = await fetch(root.dataset.sale, {
                method: 'POST', credentials: 'same-origin', signal: ctl.signal,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(payload),
            });
            const body = await r.json().catch(() => ({}));
            if (r.status === 401 || r.status === 419) { say('Your session ended. Sign in again in another tab, then press Try again. This sale will not be charged twice.', 'bad'); return; }
            if (r.status === 409) { conflict(body.message || 'This sale was already recorded with different items.'); return; }
            if (r.status === 403 || r.status === 422) {
                const first = body.errors ? Object.values(body.errors)[0][0] : null;
                say(first || body.message || 'The sale was not saved. Check the cart and try again.', 'bad');
                return;
            }
            if (!r.ok) throw new Error('HTTP ' + r.status);
            finish(body.data, body.receipt_url, body.replayed === true);
        } catch (e) {
            say((e.name === 'AbortError' ? 'The server is taking too long.' : 'Could not reach the server.') +
                ' Your cart is kept. Press Try again: it will not be charged twice.', 'bad');
        } finally {
            clearTimeout(timer);
            busy = false;
            setLocked(false);
            totals();
        }
    }
    $('complete').addEventListener('click', complete);

    // ---------------- short payment from an online channel → discount (asks first) ----------------
    /** Receipt discount that makes the total exactly what was received (tax is added on top of the discounted subtotal). */
    function fixedFor(received) {
        const sub = cart.reduce((s, l) => s + l.price * l.quantity, 0);
        const pct = Math.min(Math.max(parseFloat($('disc').value) || 0, 0), 100);
        const pctDisc = roundHalfAway(sub * pct / 100);
        const totalOf = (taxable) => taxable + roundHalfAway(taxable * taxRate / 100);
        let best = 0;
        const guess = Math.floor(received / (1 + taxRate / 100));
        for (let x = guess - 3; x <= guess + 3; x++) { if (x >= 0 && x <= sub - pctDisc && totalOf(x) <= received && x >= best) best = x; }
        return Math.max(0, sub - pctDisc - best);
    }
    function askShort(due, got) {
        const dlg = $('short-dialog');
        $('short-channel').textContent = channel;
        $('short-paid').textContent = money(got);
        $('short-total').textContent = money(due);
        $('short-amount').textContent = money(due - got);
        dlg.showModal();
        $('short-yes').focus();
    }
    $('short-yes').addEventListener('click', () => {
        const got = cents($('tendered').value.trim());
        discFixed = fixedFor(got);
        discReason = 'Short payment from ' + channel;
        $('disc-fixed').value = (discFixed / 100).toFixed(2);
        $('short-dialog').close();
        totals();
        say('Recorded ' + money(discFixed) + ' as a ' + channel + ' discount.', 'ok');
        complete();
    });
    $('short-no').addEventListener('click', () => { $('short-dialog').close(); $('tendered').focus(); });

    function reset() {
        cart = [];
        clientRef = newRef();
        saved = false;
        attempted = false;
        forget();
        $('disc').value = 0;
        discFixed = 0; discReason = ''; $('disc-fixed').value = '';
        $('tendered').value = '';
        $('done').classList.remove('show');
        editing = -1;
        render();
        setStep('items', false);
        say('Ready for the next customer.');
        if (!narrow.matches) $('scan').focus();
    }
    $('done-new').addEventListener('click', reset);
    $('new-sale').addEventListener('click', () => {
        if (!cart.length && !attempted) { reset(); return; }
        const msg = attempted
            ? 'The last attempt to save this sale may have gone through. Check Sales reports before ringing it up again.\n\nClear this sale anyway?'
            : 'Clear this sale?';
        if (confirm(msg)) reset();
    });
    // Ctrl + Enter (Cmd + Enter on a Mac) completes the sale. F12 is left to the browser.
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); if (step === 'items' && cart.length && !attempted) setStep('pay'); else complete(); }
    });

    // After a reload: bring back the sale in progress, and if it was being saved, ask the server whether it went through.
    async function restore() {
        let st = null;
        try { st = JSON.parse(sessionStorage.getItem(STORE) || 'null'); } catch (e) { st = null; }
        if (!st || !st.ref || Date.now() - (st.at || 0) > 12 * 3600 * 1000) { forget(); render(); return; }
        clientRef = st.ref;
        cart = Array.isArray(st.cart) ? st.cart : [];
        attempted = !!st.attempted;
        $('disc').value = st.disc || 0;
        discFixed = +st.discFixed || 0; discReason = st.discReason || '';
        $('disc-fixed').value = discFixed ? (discFixed / 100).toFixed(2) : '';
        $('tendered').value = st.tendered || '';
        const mb = Array.from(document.querySelectorAll('[data-m]')).find((b) => b.dataset.m === st.method);
        if (mb) mb.click();
        const cb = Array.from(document.querySelectorAll('[data-ch]')).find((b) => b.dataset.ch === st.channel);
        if (cb) cb.click();
        render();
        if (attempted) setStep('pay', false);
        if (!attempted) { if (cart.length) say('Restored the sale in progress.'); return; }
        say('Checking whether the last attempt went through…');
        try {
            const res = await getJson(root.dataset.status + '?ref=' + encodeURIComponent(clientRef));
            if (res.recorded) finish(res.data, res.receipt_url, true);
            else say('The last attempt did not go through. Your cart is restored: press Try again.', 'bad');
        } catch (e) {
            say('Could not check the last attempt. Press Try again: it will not be charged twice.', 'bad');
        }
    }

    restore();
})();
