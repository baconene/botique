(() => {
    'use strict';

    // Header floats over the page: keep the page offset equal to its height, and frost it once the page scrolls.
    const header = document.querySelector('.boutique-header');
    if (header) {
        const root = document.documentElement;
        const size = () => root.style.setProperty('--hdr-h', header.offsetHeight + 'px');
        const frost = () => header.classList.toggle('scrolled', window.scrollY > 8 || header.querySelector('details[open]') !== null);
        size(); frost();
        window.addEventListener('resize', size);
        window.addEventListener('scroll', frost, { passive: true });
        header.addEventListener('toggle', frost, true);
    }

    // Native disclosures remain functional when JavaScript is unavailable.
    const headerDisclosures = [...document.querySelectorAll('.boutique-header details')];
    headerDisclosures.forEach((disclosure) => {
        disclosure.addEventListener('toggle', () => {
            if (disclosure.open) {
                headerDisclosures.forEach((other) => { if (other !== disclosure) other.open = false; });
            }
        });
        disclosure.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && disclosure.open) {
                disclosure.open = false;
                disclosure.querySelector('summary').focus();
            }
        });
        disclosure.querySelectorAll('nav a').forEach((link) => {
            link.addEventListener('click', () => { disclosure.open = false; });
        });
    });
    document.addEventListener('click', (event) => {
        headerDisclosures.forEach((disclosure) => {
            if (disclosure.open && !disclosure.contains(event.target)) disclosure.open = false;
        });
    });

    // ---- Product photos: make a plain white or black backdrop transparent so the shirt sits on the Nycah card. ----
    // Flood-fills from the picture's edges, so a white shirt on a white backdrop keeps its body (it is enclosed by its outline).
    const cutout = (img) => {
        if (img.dataset.cut) return;
        img.dataset.cut = 'checking';
        try {
            const max = 900;
            const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
            const w = Math.round(img.naturalWidth * scale), h = Math.round(img.naturalHeight * scale);
            if (!w || !h) return;
            const cv = document.createElement('canvas'); cv.width = w; cv.height = h;
            const cx = cv.getContext('2d', { willReadFrequently: true });
            cx.drawImage(img, 0, 0, w, h);
            const im = cx.getImageData(0, 0, w, h), d = im.data;
            // 1) what colour is the border? count near-white and near-black edge pixels
            let white = 0, black = 0, n = 0;
            const lum = (i) => (d[i] * 299 + d[i + 1] * 587 + d[i + 2] * 114) / 1000;
            const spread = (i) => Math.max(d[i], d[i + 1], d[i + 2]) - Math.min(d[i], d[i + 1], d[i + 2]);
            const edge = (x, y) => { const i = (y * w + x) * 4; n++; if (spread(i) < 18) { const l = lum(i); if (l > 232) white++; else if (l < 26) black++; } };
            for (let x = 0; x < w; x += 2) { edge(x, 0); edge(x, h - 1); }
            for (let y = 0; y < h; y += 2) { edge(0, y); edge(w - 1, y); }
            // Plain backdrop = most of the border is one flat colour (a shirt may still touch an edge).
            const mode = white / n > 0.55 && white > black * 4 ? 'white' : black / n > 0.55 && black > white * 4 ? 'black' : '';
            if (!mode) { img.dataset.cut = 'photo'; return; }
            // A white shirt on a white backdrop (or black on black) can't be separated safely: keep the photo as it is.
            const tones = (img.dataset.tones || '').split(' ');
            if ((mode === 'white' && tones.includes('light')) || (mode === 'black' && tones.includes('dark'))) { img.dataset.cut = 'same-tone'; return; }
            // 2) flood fill from the edges through pixels close to the backdrop
            const near = mode === 'white' ? (i) => spread(i) < 22 && lum(i) > 222 : (i) => spread(i) < 22 && lum(i) < 34;
            const seen = new Uint8Array(w * h), stack = [];
            const push = (p) => { if (!seen[p] && near(p * 4)) { seen[p] = 1; stack.push(p); } };
            for (let x = 0; x < w; x++) { push(x); push((h - 1) * w + x); }
            for (let y = 0; y < h; y++) { push(y * w); push(y * w + w - 1); }
            while (stack.length) {
                const p = stack.pop(), x = p % w;
                if (x > 0) push(p - 1); if (x < w - 1) push(p + 1);
                if (p >= w) push(p - w); if (p < w * (h - 1)) push(p + w);
            }
            // Safety net: if the fill ate most of the picture, it leaked into the shirt; keep the photo.
            let cleared = 0; for (let p = 0; p < w * h; p++) cleared += seen[p];
            if (cleared / (w * h) > 0.8) { img.dataset.cut = 'leak'; return; }
            // 3) clear the backdrop, softening the rim so edges don't look jagged
            for (let p = 0; p < w * h; p++) {
                if (seen[p]) { d[p * 4 + 3] = 0; continue; }
                const x = p % w;
                const touches = (x > 0 && seen[p - 1]) || (x < w - 1 && seen[p + 1]) || (p >= w && seen[p - w]) || (p < w * (h - 1) && seen[p + w]);
                if (touches) d[p * 4 + 3] = 150;
            }
            cx.putImageData(im, 0, 0);
            cv.toBlob((blob) => {
                if (!blob) return;
                img.dataset.cut = mode;
                img.src = URL.createObjectURL(blob);
                img.classList.add('cut');
                img.closest('.art')?.classList.add('is-cut');
            }, 'image/png');
        } catch (e) { img.dataset.cut = 'skip'; }   // e.g. a picture from another site the browser won't let us read
    };
    const prepare = (img) => {
        if (img.complete && img.naturalWidth) cutout(img);
        else img.addEventListener('load', () => cutout(img), { once: true });
    };
    document.querySelectorAll('.art.has-photo img').forEach(prepare);

    // ---- Item page: choosing a colour shows that colour's photo, its sizes in stock and its rows. ----
    const picker = document.querySelector('[data-item-picker]');
    if (picker) {
        const art = picker.querySelector('[data-item-art]');
        const sizes = JSON.parse((picker.querySelector('[data-color-sizes]') || {}).textContent || '{}');
        const choose = (color, push) => {
            const tpl = [...picker.querySelectorAll('template[data-art-for]')].find((t) => t.dataset.artFor === color);
            if (!tpl) return;
            art.replaceChildren(tpl.content.cloneNode(true));
            const img = art.querySelector('.art.has-photo img');
            if (img) prepare(img);
            picker.querySelectorAll('[data-color]').forEach((a) => a.setAttribute('aria-checked', String(a.dataset.color === color)));
            const name = picker.querySelector('[data-color-name]');
            if (name) name.textContent = color || '—';
            const inStock = sizes[color] || [];
            picker.querySelectorAll('[data-size]').forEach((s) => s.classList.toggle('out', !inStock.includes(s.dataset.size)));
            picker.querySelectorAll('[data-row-color]').forEach((r) => r.classList.toggle('other-color', r.dataset.rowColor !== color));
            if (push) {
                const u = new URL(location.href); u.searchParams.set('color', color);
                history.replaceState(null, '', u);
            }
        };
        picker.querySelectorAll('[data-color]').forEach((a) => {
            a.addEventListener('click', (e) => { e.preventDefault(); choose(a.dataset.color, true); });
            a.addEventListener('keydown', (e) => {   // arrow keys move between colours, like a radio group
                if (!['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp'].includes(e.key)) return;
                e.preventDefault();
                const all = [...picker.querySelectorAll('[data-color]')];
                const next = all[(all.indexOf(a) + (e.key === 'ArrowRight' || e.key === 'ArrowDown' ? 1 : all.length - 1)) % all.length];
                next.focus(); choose(next.dataset.color, true);
            });
        });
    }

    const studio = document.querySelector('[data-style-studio]');
    if (studio) {
        const choices = [...studio.querySelectorAll('[data-style-choice]')];
        const panels = [...studio.querySelectorAll('[data-style-panel]')];
        const chooseStyle = (selected) => {
            choices.forEach((choice) => choice.setAttribute('aria-pressed', String(choice.dataset.styleChoice === selected)));
            panels.forEach((panel) => { panel.hidden = panel.dataset.stylePanel !== selected; });
        };
        chooseStyle('everyday');
        studio.querySelector('.style-choices').hidden = false;
        choices.forEach((choice) => choice.addEventListener('click', () => chooseStyle(choice.dataset.styleChoice)));
    }

    const filters = document.querySelector('[data-collection-filters]');
    if (filters) {
        const cards = [...document.querySelectorAll('[data-featured-category]')];
        const count = document.querySelector('[data-collection-count]');
        filters.hidden = false;
        filters.querySelectorAll('button').forEach((button) => {
            button.addEventListener('click', () => {
                const category = button.dataset.category;
                let shown = 0;
                cards.forEach((card) => {
                    card.hidden = Boolean(category) && card.dataset.featuredCategory !== category;
                    if (!card.hidden) shown++;
                });
                filters.querySelectorAll('button').forEach((choice) => choice.setAttribute('aria-pressed', String(choice === button)));
                count.textContent = `${shown} featured ${shown === 1 ? 'style' : 'styles'}${category ? ` in ${category}` : ''}`;
            });
        });
    }
})();
