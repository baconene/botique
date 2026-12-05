{{-- Shell for the details drawer: side panel on desktop, bottom sheet on phones. Filled by admin.js. --}}
<div class="detail-backdrop" id="detail-backdrop" hidden></div>
<aside class="detail-drawer" id="detail-drawer" role="dialog" aria-modal="true" aria-labelledby="detail-title" hidden>
    <div class="detail-head">
        <span class="detail-handle" aria-hidden="true"></span>
        <h2 id="detail-title">Details</h2>
        <button type="button" class="detail-close" data-detail-close aria-label="Close details">✕</button>
    </div>
    <div class="detail-body" id="detail-body" aria-live="polite"></div>
</aside>
