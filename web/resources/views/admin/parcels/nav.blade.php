{{-- Tabs shared by the parcel tracking pages. --}}
<nav class="section-tabs nycah-tabs" aria-label="Parcel tracking">
    <a href="{{ route('admin.sellers.index') }}" @if(request()->routeIs('admin.sellers*')) aria-current="page" @endif>External sellers</a>
    <a href="{{ route('admin.parcels.index') }}" @if(request()->routeIs('admin.parcels*')) aria-current="page" @endif>Parcels</a>
</nav>
