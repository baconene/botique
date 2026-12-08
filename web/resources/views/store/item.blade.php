@extends('layouts.store')
@section('title', $style['name'].' – '.$store['StoreName'])
@php $L = \App\Support\Look::class; @endphp

@section('content')
@php
    // One entry per colour: its own photo (or a tinted drawing), sizes in stock and pieces left.
    $byColor = $style['variants']->groupBy(fn ($v) => (string) $v->color);
    $wanted = (string) request('color', '');
    $current = $byColor->has($wanted) ? $wanted : (string) ($selected->color ?? '');
    if (! $byColor->has($current)) { $current = (string) $byColor->keys()->first(); }
    $colorData = $byColor->map(function ($g, $c) use ($style) {
        $withPhoto = $g->first(fn ($v) => $v->image);
        return [
            'image' => $withPhoto?->imageUrl(),
            'sizes' => $g->where('quantity', '>', 0)->pluck('size')->filter()->values()->all(),
            'left' => (int) $g->sum(fn ($v) => max(0, $v->quantity)),
        ];
    });
@endphp
<div class="wrap item-layout" data-item-picker>
    <div class="item-art" data-item-art>
        @include('partials.art', [
            'category' => $style['category'], 'color' => $current ?: $style['color'],
            'image' => $colorData[$current]['image'] ?? ($current === '' ? $style['image'] : null), 'width' => 1000,
            'alt' => trim($style['brand'].' '.$style['name'].' in '.($current ?: $style['color']), ' in'),
            'tag' => $style['in_stock'] <= 0 ? 'Sold out' : null,
        ])
    </div>
    {{-- Pictures for the other colours, swapped in by storefront.js when a colour is chosen. --}}
    @foreach ($colorData as $c => $d)
        <template data-art-for="{{ $c }}">@include('partials.art', [
            'category' => $style['category'], 'color' => $c ?: $style['color'], 'image' => $d['image'], 'width' => 1000,
            'alt' => trim($style['brand'].' '.$style['name'].' in '.$c, ' in'),
            'tag' => $d['left'] <= 0 ? 'Sold out' : ($d['left'] <= 2 ? 'Only '.$d['left'].' left' : null),
        ])</template>
    @endforeach
    <script type="application/json" data-color-sizes>@json($colorData->map(fn ($d) => $d['sizes']))</script>
    <div>
        <a class="muted" href="{{ route('shop', ['category' => $style['category']]) }}">&larr; {{ $style['category'] ?: 'Shop' }}</a>
        @if ($style['brand'])<p class="eyebrow" style="margin: 18px 0 6px">{{ $style['brand'] }}</p>@endif
        <h1 style="font-size: 3rem">{{ $style['name'] }}</h1>
        <p style="font-size: 1.4rem; font-weight: 600">{{ $L::priceRange($style['price_min'], $style['price_max']) }}</p>

        @if ($byColor->keys()->filter()->count())
            <span class="picker-label" id="color-label">Color: <strong data-color-name>{{ $current ?: '—' }}</strong></span>
            <div class="color-picker" role="radiogroup" aria-labelledby="color-label">
                @foreach ($byColor->keys()->filter() as $c)
                    <a class="color-pick {{ $colorData[$c]['left'] <= 0 ? 'out' : '' }}" href="{{ route('shop.item', $selected->id) }}?color={{ urlencode($c) }}" data-color="{{ $c }}"
                       role="radio" aria-checked="{{ $c === $current ? 'true' : 'false' }}" aria-label="{{ $c }}{{ $colorData[$c]['left'] <= 0 ? ', sold out' : '' }}" title="{{ $c }}">
                        <span class="swatch" style="background: {{ $L::swatch($c) }}"></span>
                    </a>
                @endforeach
            </div>
        @endif

        @if (count($style['sizes']))
            <span class="picker-label">Size</span>
            <div class="size-picker" data-size-picker>
                @foreach ($style['sizes'] as $s)
                    <span data-size="{{ $s }}" class="{{ in_array($s, $colorData[$current]['sizes'] ?? [], true) ? '' : 'out' }}">{{ $s }}</span>
                @endforeach
            </div>
        @endif

        @if ($style['in_stock'] > 0)
            <span class="badge {{ $style['low'] ? 'warn' : 'ok' }}">{{ $style['low'] ? 'Only '.$style['in_stock'].' left in store' : 'In stock in our boutique' }}</span>
        @else
            <span class="badge bad">Sold out — ask us about restocks</span>
        @endif

        <div class="note">
            <strong>Reserve in store.</strong> Online checkout is coming soon. Call us at {{ $store['Phone'] ?: 'the boutique' }}
            or visit {{ $store['Address'] ?: 'our store' }} and we'll hold your size.
        </div>

        <table class="variant-table">
            <thead><tr><th>Size</th><th>Color</th><th>Price</th><th>Availability</th></tr></thead>
            <tbody>
            @foreach ($style['variants'] as $v)
                <tr data-row-color="{{ $v->color }}" @if ((string) $v->color !== $current && $byColor->count() > 1) class="other-color" @endif>
                    <td data-label="Size">{{ $v->size ?: '—' }}</td>
                    <td data-label="Color">{{ $v->color ?: '—' }}</td>
                    <td data-label="Price">{{ $v->price > 0 ? $L::money($v->price) : 'Ask us' }}</td>
                    <td data-label="Availability">
                        @if ($v->quantity <= 0)<span class="badge bad">Sold out</span>
                        @elseif ($v->quantity <= 2)<span class="badge warn">Last {{ $v->quantity }}</span>
                        @else<span class="badge ok">Available</span>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($related->count())
<section class="block" style="padding-top: 0">
    <div class="wrap">
        <div class="section-head"><h2>You may also like</h2></div>
        <div class="grid">
            @foreach ($related as $r)
                @include('partials.card', ['style' => $r])
            @endforeach
        </div>
    </div>
</section>
@endif
@endsection
