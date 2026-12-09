<div class="parcel-mobile-actions" aria-label="Parcel actions">
    @if ($canSend)
        @if ($sellers->count())
            <a class="btn accent" href="{{ route('admin.parcels.create') }}">Send a parcel</a>
        @else
            <a class="btn accent" href="{{ route('admin.sellers.create') }}">+ Add seller</a>
        @endif
    @endif
    <details class="parcel-more">
        <summary class="btn ghost">More <span aria-hidden="true">⋯</span></summary>
        <div class="parcel-more-menu">
            @if ($canSend && $sellers->count())<a class="btn ghost" href="{{ route('admin.sellers.create') }}">+ Add seller</a>@endif
            <button type="button" class="btn ghost" data-help-open aria-haspopup="dialog" aria-controls="parcel-help">How it works</button>
        </div>
    </details>
</div>
