{{-- Tap-to-add cards for the web POS grid (first page in admin/pos, later pages from PosController@items). --}}
@php($L = \App\Support\Look::class)
@foreach ($items as $it)
<div class="pick-wrap">
    <button type="button" class="pick" data-id="{{ $it['id'] }}" data-item="{{ json_encode($it) }}"
            aria-label="Add {{ $it['name'] }}{{ trim(' '.$it['size'].' '.$it['color']) }}, {{ $L::money($it['price']) }}">
        @include('partials.art', ['category' => $it['category'], 'color' => $it['color'], 'image' => $it['image'], 'width' => 320, 'alt' => ''])
        <span class="pick-count" aria-hidden="true"></span>
        <span class="pick-name">{{ $it['name'] }}</span>
        <span class="pick-meta">{{ trim($it['size'].' '.$it['color']) ?: ' ' }}</span>
        <strong class="pick-price">{{ $L::money($it['price']) }}</strong>
    </button>
    <button type="button" class="pick-minus" data-minus="{{ $it['id'] }}" aria-label="Remove one {{ $it['name'] }}{{ trim(' '.$it['size'].' '.$it['color']) }} from the sale" hidden>−</button>
</div>
@endforeach
