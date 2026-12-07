// Send-a-parcel form: filter the item list, show only picked items, and keep a running total.
(() => {
    'use strict';
    const form = document.querySelector('[data-parcel-form]');
    if (!form) return;
    const rows = [...form.querySelectorAll('[data-parcel-row]')];
    const groups = [...form.querySelectorAll('.picker-group')];
    const filter = form.querySelector('[data-parcel-filter]');
    const only = form.querySelector('[data-parcel-only]');
    const piecesOut = form.querySelector('[data-parcel-pieces]');
    const itemsOut = form.querySelector('[data-parcel-items]');
    const qty = (row) => Math.max(0, parseInt(row.querySelector('input').value, 10) || 0);

    const refresh = () => {
        const words = (filter.value || '').toLowerCase().split(/\s+/).filter(Boolean);
        let pieces = 0, items = 0;
        rows.forEach((row) => {
            const q = qty(row);
            if (q > 0) { pieces += q; items += 1; }
            row.classList.toggle('is-picked', q > 0);
            const matches = words.every((w) => row.dataset.search.includes(w));
            row.hidden = !matches || (only.checked && q === 0);
        });
        // Hide a category heading when none of its rows are visible.
        groups.forEach((g) => {
            let next = g.nextElementSibling, visible = false;
            while (next && !next.classList.contains('picker-group')) { if (!next.hidden) visible = true; next = next.nextElementSibling; }
            g.hidden = !visible;
        });
        piecesOut.textContent = pieces;
        itemsOut.textContent = items;
    };

    form.addEventListener('input', refresh);
    only.addEventListener('change', refresh);
    form.addEventListener('submit', (e) => {
        const pieces = rows.reduce((s, r) => s + qty(r), 0);
        const seller = form.querySelector('#seller_id');
        if (pieces === 0) { e.preventDefault(); alert('Add at least one item to the parcel.'); return; }
        const name = seller.options[seller.selectedIndex] ? seller.options[seller.selectedIndex].text : 'the seller';
        if (!confirm(`Send ${pieces} piece${pieces === 1 ? '' : 's'} to ${name}? They will be taken out of shop stock.`)) e.preventDefault();
    });
    refresh();
})();
