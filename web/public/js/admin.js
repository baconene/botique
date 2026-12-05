(() => {
    const toggle = document.querySelector('.mobile-nav-toggle');
    const nav = document.querySelector('#admin-nav');
    if (toggle && nav) {
        toggle.hidden = false;
        const mobile = window.matchMedia('(max-width: 800px)');
        const update = () => {
            nav.hidden = mobile.matches;
            toggle.setAttribute('aria-expanded', String(!nav.hidden));
        };
        update();
        mobile.addEventListener('change', update);
        toggle.addEventListener('click', () => {
            nav.hidden = !nav.hidden;
            toggle.setAttribute('aria-expanded', String(!nav.hidden));
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && mobile.matches && !nav.hidden) {
                nav.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
                toggle.focus();
            }
        });
    }
    // Responsive tables: give every cell its column name so narrow screens can show rows as cards.
    const labelCells = (table) => {
        const heads = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
        table.querySelectorAll('tbody tr, tfoot tr').forEach(row => {
            let col = 0;
            Array.from(row.cells).forEach(cell => {
                const head = cell.colSpan > 1 ? '' : heads[col];
                if (head) cell.setAttribute('data-label', head); else cell.removeAttribute('data-label');
                col += cell.colSpan || 1;
            });
        });
    };
    document.querySelectorAll('table.data').forEach(table => {
        labelCells(table);
        // The POS cart is redrawn by pos.js; label the new rows as they arrive.
        Array.from(table.tBodies).forEach(body => new MutationObserver(() => labelCells(table)).observe(body, { childList: true }));
    });
    // Inventory rows: "More" (Variant, Delete) is a small menu when rows show as cards, and stays open
    // (buttons in the row) when they show as a table. The layout depends on the list's width, so check the button.
    const isMenu = (d) => getComputedStyle(d.querySelector('summary')).display !== 'none';
    const syncMore = () => document.querySelectorAll('details.row-more').forEach(d => { d.open = !isMenu(d); });
    syncMore();
    window.addEventListener('resize', () => { clearTimeout(syncMore.t); syncMore.t = setTimeout(syncMore, 150); });
    document.addEventListener('click', (event) => {
        document.querySelectorAll('details.row-more[open]').forEach(d => { if (isMenu(d) && !d.contains(event.target)) d.open = false; });
    });
    // Details drawer (Sales ledger): a row or receipt link loads the receipt and its products into a panel.
    const drawer = document.getElementById('detail-drawer');
    if (drawer) {
        const body = document.getElementById('detail-body');
        const title = document.getElementById('detail-title');
        const backdrop = document.getElementById('detail-backdrop');
        let opener = null;
        let request = 0;
        const close = () => {
            if (drawer.hidden) return;
            drawer.classList.remove('open');
            backdrop.classList.remove('show');
            document.body.classList.remove('detail-open');
            setTimeout(() => { drawer.hidden = true; backdrop.hidden = true; }, 280);
            if (opener) opener.focus();
        };
        const open = async (url, from) => {
            opener = from;
            const mine = ++request;
            drawer.hidden = false; backdrop.hidden = false;
            requestAnimationFrame(() => { drawer.classList.add('open'); backdrop.classList.add('show'); });
            document.body.classList.add('detail-open');
            title.textContent = 'Loading…';
            body.classList.add('loading');
            drawer.querySelector('[data-detail-close]').focus();
            try {
                const r = await fetch(url, { headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (r.status === 401 || r.status === 419) { location.href = '/login'; return; }
                if (!r.ok) throw new Error(r.status);
                const html = await r.text();
                if (mine !== request) return;
                body.innerHTML = html;
                const first = body.querySelector('[data-title]');
                title.textContent = first ? first.dataset.title : 'Details';
            } catch (e) {
                if (mine !== request) return;
                title.textContent = 'Details';
                body.innerHTML = '<p class="empty-note">Could not load these details. Check the connection and try again.</p>';
            } finally {
                if (mine === request) body.classList.remove('loading');
            }
        };
        document.addEventListener('click', (event) => {
            const link = event.target.closest('[data-detail-url]');
            if (!link || event.metaKey || event.ctrlKey || event.shiftKey) return;
            // A tap on the row opens details, but its own controls (stock change, buttons, menus) keep working.
            if (link.tagName === 'TR' && event.target.closest('input, button, select, textarea, label, summary, details, form, a')) return;
            event.preventDefault();
            open(link.dataset.detailUrl, link.tagName === 'A' ? link : link.querySelector('a') || link);
        });
        drawer.querySelector('[data-detail-close]').addEventListener('click', close);
        backdrop.addEventListener('click', close);
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') close();
            if (event.key === 'Tab' && !drawer.hidden) {   // keep focus inside the open drawer
                const items = Array.from(drawer.querySelectorAll('a[href], button:not([disabled])'));
                if (!items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
    }
    // Delete all data: the button unlocks once the phrase and a password are typed, then asks once more.
    const resetForm = document.getElementById('reset-form');
    if (resetForm) {
        const button = document.getElementById('reset-submit');
        const ready = () => document.getElementById('reset-confirm').value.trim() === button.dataset.phrase && document.getElementById('reset-password').value !== '';
        const sync = () => button.setAttribute('aria-disabled', String(!ready()));
        resetForm.addEventListener('input', sync);
        sync();
        resetForm.addEventListener('submit', (event) => {
            if (!ready()) { event.preventDefault(); document.getElementById(document.getElementById('reset-confirm').value.trim() === button.dataset.phrase ? 'reset-password' : 'reset-confirm').focus(); return; }
            if (!confirm('Delete all items, sales and stock history now? Staff accounts are kept. This cannot be undone.')) { event.preventDefault(); return; }
            button.setAttribute('aria-disabled', 'true');
            button.textContent = 'Deleting…';
        });
    }
    // Filters tucked into <details> on phones start open on wider screens.
    if (window.matchMedia('(min-width: 801px)').matches) {
        document.querySelectorAll('details.inv-more').forEach(d => { d.open = true; });
    }
    document.querySelectorAll('.print-report').forEach(button => button.addEventListener('click', () => window.print()));
})();
