/* Colour field in the item editor: one row per colour, each with a colour picker. Writes "Black, Red" into #color
   and color_hex[Black]=#1d1b1f fields, which are saved to the shop's colour swatches. */
(() => {
    'use strict';
    document.querySelectorAll('[data-color-field]').forEach((field) => {
        const text = field.querySelector('#color');
        const chips = field.querySelector('[data-color-chips]');
        const add = field.querySelector('[data-color-add]');
        const known = JSON.parse(field.querySelector('[data-color-hexes]').textContent || '{}');
        const toHex = (c) => {   // browsers' colour inputs need #rrggbb
            if (/^#[0-9a-f]{6}$/i.test(c)) return c.toLowerCase();
            const cv = document.createElement('canvas').getContext('2d');
            cv.fillStyle = '#000'; cv.fillStyle = c;
            return /^#[0-9a-f]{6}$/i.test(cv.fillStyle) ? cv.fillStyle : '#888888';
        };
        const hexFor = (name) => toHex(known[name.trim().toLowerCase()] || '#888888');
        const form = field.closest('form');
        const sync = () => {
            const rows = [...chips.querySelectorAll('.color-row')];
            const names = rows.map((r) => r.querySelector('[data-name]').value.trim()).filter(Boolean);
            text.value = names.join(', ');
            form.querySelectorAll('input[data-hex-out]').forEach((i) => i.remove());
            rows.forEach((r) => {
                const n = r.querySelector('[data-name]').value.trim();
                if (!n) return;
                const h = document.createElement('input');
                h.type = 'hidden'; h.name = 'color_hex[' + n + ']'; h.value = r.querySelector('[data-pick]').value; h.dataset.hexOut = '1';
                form.appendChild(h);
            });
            const long = text.value.length > 60;
            field.classList.toggle('too-long', long);
            text.setCustomValidity(long ? 'Colours can be up to 60 characters in total.' : '');
        };
        const row = (name) => {
            const r = document.createElement('div');
            r.className = 'color-row';
            const i = chips.children.length + 1;
            r.innerHTML = '<input type="color" data-pick aria-label="Shade of colour ' + i + '">' +
                '<input type="text" data-name list="colors" maxlength="60" placeholder="Colour name, e.g. Black" aria-label="Colour ' + i + ' name">' +
                '<button type="button" class="btn small ghost" data-remove aria-label="Remove colour ' + i + '">✕</button>';
            const nm = r.querySelector('[data-name]'), pk = r.querySelector('[data-pick]');
            nm.value = name || ''; pk.value = hexFor(name || '');
            let picked = false;
            pk.addEventListener('input', () => { picked = true; known[nm.value.trim().toLowerCase()] = pk.value; sync(); });
            nm.addEventListener('input', () => { if (!picked && known[nm.value.trim().toLowerCase()]) pk.value = hexFor(nm.value); sync(); });
            r.querySelector('[data-remove]').addEventListener('click', () => { r.remove(); if (!chips.children.length) chips.appendChild(row('')); sync(); });
            return r;
        };
        const names = text.value.split(/\s*[,&+]\s*/).map((s) => s.trim()).filter(Boolean);
        (names.length ? names : ['']).forEach((n) => chips.appendChild(row(n)));
        text.type = 'hidden';
        chips.hidden = false; add.hidden = false;
        add.addEventListener('click', () => { const r = row(''); chips.appendChild(r); r.querySelector('[data-name]').focus(); });
        form.addEventListener('submit', sync);
        sync();
    });
})();
