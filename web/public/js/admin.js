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
        table.querySelectorAll('tbody tr').forEach(row => {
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
    document.querySelectorAll('.print-report').forEach(button => button.addEventListener('click', () => window.print()));
})();
