{{-- "How it works" for parcel tracking: a button and an animated, step-by-step walkthrough in a dialog. --}}
<button type="button" class="btn ghost help-btn" data-help-open aria-haspopup="dialog" aria-controls="parcel-help">
    <span class="help-q" aria-hidden="true">?</span> How it works
</button>

<dialog class="help-dialog" id="parcel-help" aria-labelledby="help-title">
    <div class="help-top">
        <div><span class="eyebrow">Parcel tracking</span><h2 id="help-title">How external sellers work</h2></div>
        <button type="button" class="help-x" data-help-close aria-label="Close">✕</button>
    </div>

    <div class="help-stage" aria-live="polite">
        {{-- 1. Add a seller --}}
        <section class="help-scene is-active" data-scene="1" aria-label="Step 1 of 6">
            <div class="hs-art hs-profile" aria-hidden="true">
                <div class="hs-card">
                    <span class="hs-avatar">K</span>
                    <div class="hs-lines"><i style="--w:70%"></i><i style="--w:45%"></i><i style="--w:58%"></i></div>
                    <span class="hs-chip">Shopee</span>
                </div>
                <span class="hs-plus">+</span>
            </div>
            <div class="hs-text"><span class="hs-step">Step 1</span><h3>Add the seller once</h3>
                <p>Go to <strong>External sellers → + Add seller</strong>. Save their name, contact, where they sell and their delivery address. It becomes their profile.</p></div>
        </section>

        {{-- 2. Pack the parcel --}}
        <section class="help-scene" data-scene="2" aria-label="Step 2 of 6">
            <div class="hs-art hs-pack" aria-hidden="true">
                <div class="hs-tees"><span class="hs-tee t1"></span><span class="hs-tee t2"></span><span class="hs-tee t3"></span></div>
                <div class="hs-box"><span class="hs-lid"></span><span class="hs-count">3</span></div>
            </div>
            <div class="hs-text"><span class="hs-step">Step 2</span><h3>Pack a parcel</h3>
                <p>Tap <strong>Send a parcel</strong>, pick the seller, then type how many of each design and size go in the box. No price needed: it's consignment.</p></div>
        </section>

        {{-- 3. Stock leaves the shop --}}
        <section class="help-scene" data-scene="3" aria-label="Step 3 of 6">
            <div class="hs-art hs-move" aria-hidden="true">
                <div class="hs-place hs-shop"><span class="hs-icon">🏪</span><span class="hs-num"><b class="n-from">10</b><b class="n-to">7</b></span><small>In shop</small></div>
                <div class="hs-road"><span class="hs-parcel">📦</span></div>
                <div class="hs-place hs-seller"><span class="hs-icon">🛍️</span><span class="hs-num"><b class="n-from">0</b><b class="n-to">3</b></span><small>With seller</small></div>
            </div>
            <div class="hs-text"><span class="hs-step">Step 3</span><h3>Stock leaves the shop</h3>
                <p>Saving the parcel takes those pieces out of shop stock and logs <strong>"Sent to seller · PCL-00001"</strong> in each item's history, so you always know where it went.</p></div>
        </section>

        {{-- 4. Track delivery --}}
        <section class="help-scene" data-scene="4" aria-label="Step 4 of 6">
            <div class="hs-art hs-track" aria-hidden="true">
                <div class="hs-timeline">
                    <span class="hs-dot d1">✓</span><span class="hs-bar"><i></i></span><span class="hs-dot d2">🚚</span><span class="hs-bar"><i></i></span><span class="hs-dot d3">✓</span>
                </div>
                <div class="hs-pills"><span class="hs-pill p1">In transit</span><span class="hs-pill p2">Delivered</span></div>
            </div>
            <div class="hs-text"><span class="hs-step">Step 4</span><h3>Track the delivery</h3>
                <p>Add the courier and tracking number. When it arrives, open the parcel and set <strong>Delivered</strong> with the date.</p></div>
        </section>

        {{-- 5. Returns --}}
        <section class="help-scene" data-scene="5" aria-label="Step 5 of 6">
            <div class="hs-art hs-move hs-back" aria-hidden="true">
                <div class="hs-place hs-shop"><span class="hs-icon">🏪</span><span class="hs-num"><b class="n-from">7</b><b class="n-to">8</b></span><small>In shop</small></div>
                <div class="hs-road"><span class="hs-parcel">📦</span></div>
                <div class="hs-place hs-seller"><span class="hs-icon">🛍️</span><span class="hs-num"><b class="n-from">3</b><b class="n-to">2</b></span><small>With seller</small></div>
            </div>
            <div class="hs-text"><span class="hs-step">Step 5</span><h3>Unsold pieces come back</h3>
                <p>On the parcel, enter how many came back under <strong>Record return</strong>. They go straight back into shop stock. Cancelling a parcel returns everything the seller still has.</p></div>
        </section>

        {{-- 6. Dashboard --}}
        <section class="help-scene" data-scene="6" aria-label="Step 6 of 6">
            <div class="hs-art hs-dash" aria-hidden="true">
                <div class="hs-kpi"><small>With seller now</small><b>25</b></div>
                <div class="hs-bars"><i style="--h:45%"></i><i style="--h:70%"></i><i style="--h:35%"></i><i style="--h:90%"></i><i style="--h:60%"></i></div>
            </div>
            <div class="hs-text"><span class="hs-step">Step 6</span><h3>Read the seller's dashboard</h3>
                <p>Open a seller to see what they hold right now, pieces sent per month, top designs, sizes and colours, and every parcel. Product reports show the same per item.</p></div>
        </section>
    </div>

    <div class="help-controls">
        <button type="button" class="btn ghost small" data-help-prev>← Back</button>
        <div class="help-dots" role="tablist" aria-label="Steps">
            @for ($i = 1; $i <= 6; $i++)<button type="button" role="tab" data-help-go="{{ $i }}" aria-label="Step {{ $i }}" @if ($i === 1) aria-selected="true" @endif><span></span></button>@endfor
        </div>
        <button type="button" class="btn ghost small" data-help-pause aria-pressed="false">Pause</button>
        <button type="button" class="btn accent small" data-help-next>Next →</button>
    </div>
    <p class="help-tip">Tip: deleting a parcel or seller puts back any pieces still with them, and a copy is kept in Financials → Change history.</p>
</dialog>

@once
@push('scripts')
<script>
// Parcel help: a six-step walkthrough that plays on its own (6 s a step), with Back / Next, dots, pause and arrow keys.
(() => {
    const dlg = document.getElementById('parcel-help');
    if (!dlg) return;
    const scenes = [...dlg.querySelectorAll('.help-scene')];
    const dots = [...dlg.querySelectorAll('[data-help-go]')];
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let at = 0, timer = null, paused = still;

    const show = (i) => {
        at = (i + scenes.length) % scenes.length;
        scenes.forEach((s, n) => {
            s.classList.toggle('is-active', n === at);
            s.hidden = n !== at;
            if (n === at) { s.classList.remove('play'); void s.offsetWidth; s.classList.add('play'); }   // restart its animation
        });
        dots.forEach((d, n) => { d.setAttribute('aria-selected', String(n === at)); d.classList.toggle('done', n < at); });
        dlg.querySelector('[data-help-next]').textContent = at === scenes.length - 1 ? 'Done' : 'Next →';
        dlg.style.setProperty('--step-ms', paused ? '0ms' : '6000ms');
        dots[at].querySelector('span').style.animation = 'none'; void dots[at].offsetWidth; dots[at].querySelector('span').style.animation = '';
        schedule();
    };
    const schedule = () => { clearTimeout(timer); if (!paused && dlg.open && at < scenes.length - 1) timer = setTimeout(() => show(at + 1), 6000); };
    const setPaused = (p) => {
        paused = p;
        const b = dlg.querySelector('[data-help-pause]');
        b.textContent = p ? 'Play' : 'Pause'; b.setAttribute('aria-pressed', String(p));
        dlg.classList.toggle('is-paused', p);
        schedule();
    };

    document.querySelectorAll('[data-help-open]').forEach((b) => b.addEventListener('click', () => {
        try { localStorage.setItem('parcelHelpSeen', '1'); } catch (e) {}
        document.querySelectorAll('[data-help-open]').forEach((x) => x.classList.remove('nudge'));
        dlg.showModal(); setPaused(still); show(0);
    }));
    dlg.querySelector('[data-help-close]').addEventListener('click', () => dlg.close());
    dlg.addEventListener('close', () => clearTimeout(timer));
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });   // click outside the box
    dlg.querySelector('[data-help-prev]').addEventListener('click', () => show(at - 1));
    dlg.querySelector('[data-help-next]').addEventListener('click', () => (at === scenes.length - 1 ? dlg.close() : show(at + 1)));
    dlg.querySelector('[data-help-pause]').addEventListener('click', () => setPaused(!paused));
    dots.forEach((d, n) => d.addEventListener('click', () => show(n)));
    dlg.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight') { e.preventDefault(); show(at + 1); }
        if (e.key === 'ArrowLeft') { e.preventDefault(); show(at - 1); }
    });
    // First visit: a gentle pulse on the help button until it has been opened once.
    try { if (!localStorage.getItem('parcelHelpSeen')) document.querySelectorAll('[data-help-open]').forEach((b) => b.classList.add('nudge')); } catch (e) {}
})();
</script>
@endpush
@endonce
