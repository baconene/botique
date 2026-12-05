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
        render();
    }

    function render() {
        const body = $('cart');
        if (!cart.length) {
            body.innerHTML = '<tr><td colspan="6" class="muted" style="text-align:center; padding: 28px">No items yet.</td></tr>';
        } else {
            body.innerHTML = cart.map((l, i) =>
                '<tr><td><strong>' + esc(l.name) + '</strong></td>' +
                '<td>' + esc([l.size, l.color].filter(Boolean).join(' / ') || '—') + '</td>' +
                '<td class="num">' + (canDiscount
                    ? '<input data-price="' + i + '" value="' + (l.price / 100).toFixed(2) + '" inputmode="decimal">'
                    : money(l.price)) + '</td>' +
                '<td class="num"><input data-qty="' + i + '" type="number" min="1" max="999" value="' + l.quantity + '"></td>' +
                '<td class="num">' + money(l.price * l.quantity) + '</td>' +
                '<td><button class="btn small danger" type="button" data-rm="' + i + '" aria-label="Remove ' + esc(l.name) + '">Remove</button></td></tr>'
            ).join('');
            body.querySelectorAll('[data-qty]').forEach((el) => el.addEventListener('change', () => {
                const q = parseInt(el.value, 10);
                cart[+el.dataset.qty].quantity = q > 0 ? Math.min(q, 999) : 1;
                render();
            }));
            body.querySelectorAll('[data-price]').forEach((el) => el.addEventListener('change', () => {
                const c = cents(el.value);
                cart[+el.dataset.price].price = c >= 0 ? c : cart[+el.dataset.price].price;
                render();
            }));
            body.querySelectorAll('[data-rm]').forEach((el) => el.addEventListener('click', () => {
                cart.splice(+el.dataset.rm, 1);
                render();
            }));
        }
        totals();
        syncPicks();
    }

    // Show how many of each item are already in the cart on its grid card.
    function syncPicks() {
        document.querySelectorAll('.pick[data-id]').forEach((card) => {
            const n = cart.filter((l) => l.product_id === card.dataset.id).reduce((s, l) => s + l.quantity, 0);
            card.querySelector('.pick-count').textContent = n ? '×' + n : '';
            card.classList.toggle('in-cart', n > 0);
        });
    }

    function totals() {
        const sub = cart.reduce((s, l) => s + l.price * l.quantity, 0);
        const pct = canDiscount ? Math.min(Math.max(parseFloat($('disc').value) || 0, 0), 100) : 0;
        const disc = roundHalfAway(sub * pct / 100);
        const tax = roundHalfAway((sub - disc) * taxRate / 100);
        const total = sub - disc + tax;
        $('sub').textContent = money(sub);
        $('discAmt').textContent = disc ? '−' + money(disc) : money(0);
        $('tax').textContent = money(tax);
        $('total').textContent = money(total);
        const count = cart.reduce((n, l) => n + l.quantity, 0);
        $('bar-count').textContent = count ? count + (count === 1 ? ' item' : ' items') : 'No items';
        $('bar-total').textContent = money(total);
        $('open-checkout').disabled = !count;
        if (!count) closeCheckout();
        const t = $('tendered').value.trim();
        if (method === 'Cash' && t) {
            const ch = cents(t) - total;
            $('change').textContent = ch >= 0 ? money(ch) : 'Short ' + money(-ch);
            $('change').style.color = ch >= 0 ? 'var(--ok)' : 'var(--bad)';
        } else { $('change').textContent = money(0); $('change').style.color = ''; }
        return total;
    }

    $('disc').addEventListener('input', totals);
    $('tendered').addEventListener('input', totals);
    const pick = (selector, b) => document.querySelectorAll(selector).forEach((x) => {
        x.classList.toggle('on', x === b);
        x.setAttribute('aria-pressed', String(x === b));
    });
    document.querySelectorAll('[data-m]').forEach((b) => b.addEventListener('click', () => {
        method = b.dataset.m;
        pick('[data-m]', b);
        $('cash-box').style.display = method === 'Cash' ? '' : 'none';
        totals();
    }));
    document.querySelectorAll('[data-ch]').forEach((b) => b.addEventListener('click', () => {
        channel = b.dataset.ch;
        pick('[data-ch]', b);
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
    $('close-checkout').addEventListener('click', () => closeCheckout());
    $('checkout-backdrop').addEventListener('click', () => closeCheckout());
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeCheckout(); });
    narrow.addEventListener('change', () => { if (!narrow.matches) closeCheckout(false); });

    // ---------------- complete ----------------
    async function complete() {
        if (busy) return;
        if (!cart.length) { say('Add at least one item first.', 'bad'); return; }
        const payload = {
            client_ref: clientRef,
            payment_method: method,
            channel: channel,
            discount_percent: canDiscount ? (parseFloat($('disc').value) || 0) : 0,
            lines: cart.map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_price: (l.price / 100).toFixed(2) })),
        };
        const t = $('tendered').value.trim();
        if (method === 'Cash' && t) payload.amount_tendered = (cents(t) / 100).toFixed(2);

        busy = true;
        $('complete').disabled = true;
        say('Saving sale…');
        try {
            const r = await fetch(root.dataset.sale, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(payload),
            });
            const body = await r.json().catch(() => ({}));
            if (r.status === 401 || r.status === 419) { say('Your session ended. Sign in again.', 'bad'); return; }
            if (!r.ok) {
                const first = body.errors ? Object.values(body.errors)[0][0] : null;
                say(first || body.message || ('Sale not saved (HTTP ' + r.status + ').'), 'bad');
                return;
            }
            const s = body.data;
            $('done-total').textContent = money(cents(s.total));
            $('done-detail').textContent = 'Receipt ' + s.code + ' · ' + (s.channel ? s.channel + ' · ' : '') + s.payment_method +
                (s.payment_method === 'Cash' && cents(s.change_due) > 0 ? ' · Change due ' + money(cents(s.change_due)) : '');
            $('done-receipt').href = body.receipt_url;
            closeCheckout(false);
            $('done').classList.add('show');
            say('Sale ' + s.code + ' saved.', 'ok');
        } catch (e) {
            say('Could not reach the server. Your cart is kept; press Complete sale again (it will not be charged twice).', 'bad');
        } finally {
            busy = false;
            $('complete').disabled = false;
        }
    }
    $('complete').addEventListener('click', complete);

    function reset() {
        cart = [];
        clientRef = newRef();
        $('disc').value = 0;
        $('tendered').value = '';
        $('done').classList.remove('show');
        render();
        say('Ready for the next customer.');
        if (!narrow.matches) $('scan').focus();
    }
    $('done-new').addEventListener('click', reset);
    $('new-sale').addEventListener('click', () => { if (!cart.length || confirm('Clear this sale?')) reset(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'F12') { e.preventDefault(); complete(); } });

    render();
})();
