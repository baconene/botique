@extends('layouts.store')

@php
    $L = \App\Support\Look::class;
@endphp

@section('content')
<div class="ny-home">

{{-- ============ HERO: the logo, on black with mint and purple spray ============ --}}
<section class="ny-hero" aria-labelledby="hero-title">
    <div class="wrap ny-hero-grid">
        <div class="ny-hero-copy">
            <span class="ny-tag">New drops · {{ $styleCount }} {{ \Illuminate\Support\Str::plural('design', $styleCount) }} in stock</span>
            <h1 id="hero-title" class="ny-title">{{ $store['StoreName'] }}</h1>
            <p class="ny-lead">{{ config('pos.tagline') }} Find your fit online, then message or visit us to make it yours.</p>
            <div class="ny-cta">
                <a class="ny-btn" href="{{ route('shop') }}">Shop the collection <span aria-hidden="true">→</span></a>
                <a class="ny-btn ghost" href="#visit">Message us</a>
            </div>
            <dl class="ny-stats">
                <div><dt>Designs</dt><dd>{{ $styleCount }}</dd></div>
                <div><dt>Sizes</dt><dd>XS–3XL</dd></div>
                <div><dt>Fits</dt><dd>Crop &amp; unisex</dd></div>
            </dl>
        </div>
        <figure class="ny-hero-logo">
            <picture>
                <source srcset="{{ asset('images/nycah-logo.webp') }}" type="image/webp">
                <img src="{{ asset('images/nycah-logo.jpg') }}" alt="{{ $store['StoreName'] }} logo" width="900" height="900" fetchpriority="high">
            </picture>
        </figure>
    </div>
</section>

<div class="ny-marquee" aria-hidden="true"><div>
    @for ($i = 0; $i < 2; $i++)<span>Semi-crop tees</span><span>Unisex graphic tees</span><span>XS to 3XL</span><span>Wear your story</span>@endfor
</div></div>

{{-- ============ CATEGORIES ============ --}}
<section class="ny-section" aria-labelledby="cats-title">
    <div class="wrap">
        <div class="ny-head"><div><span class="ny-kicker">Shop by fit</span><h2 id="cats-title">Pick your cut</h2></div></div>
        @if ($categories->count())
            <div class="ny-cats">
                @foreach ($categories as $cat)
                    <a class="ny-cat" href="{{ route('shop', ['category' => $cat['name']]) }}">
                        <span class="ny-cat-name">{{ $cat['name'] }}</span>
                        <span class="ny-cat-count">{{ $cat['count'] }} {{ \Illuminate\Support\Str::plural('design', $cat['count']) }}</span>
                        <span class="ny-cat-go" aria-hidden="true">↗</span>
                    </a>
                @endforeach
            </div>
        @else
            <p class="ny-muted">Categories show up here as soon as the collection is online.</p>
        @endif
    </div>
</section>

{{-- ============ FEATURED ============ --}}
<section id="collection" class="ny-section ny-featured" aria-labelledby="collection-title">
    <div class="wrap">
        <div class="ny-head">
            <div><span class="ny-kicker">In stock now</span><h2 id="collection-title">Fresh drops</h2></div>
            <a class="ny-link" href="{{ route('shop') }}">View everything ↗</a>
        </div>
        @if ($featured->count())
            <div class="grid featured-grid">
                @foreach ($featured as $style)
                    <div>@include('partials.card', ['style' => $style])</div>
                @endforeach
            </div>
        @else
            <div class="ny-empty">
                <h3>The collection is loading up.</h3>
                <p>New pieces are on the way. Message us to ask about designs, colours and sizes.</p>
            </div>
        @endif
    </div>
</section>

{{-- ============ JUST ARRIVED ============ --}}
@if ($newest->count())
<section class="ny-section ny-new" aria-labelledby="new-title">
    <div class="wrap ny-new-grid">
        <div>
            <span class="ny-kicker">Just arrived</span>
            <h2 id="new-title">Latest from<br>the shop</h2>
            <p class="ny-muted">Stock on this site comes straight from our register, so sold-out sizes disappear as they sell.</p>
        </div>
        <ol class="ny-new-list">
            @foreach ($newest as $n)
                <li>
                    <a href="{{ route('shop.item', $n['id']) }}">
                        <span class="ny-new-num">0{{ $loop->iteration }}</span>
                        <span class="ny-new-name">{{ $n['name'] }}<small>{{ implode(' · ', $n['colors']) }}</small></span>
                        <span class="ny-new-price">{{ $L::priceRange($n['price_min'], $n['price_max']) }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </div>
</section>
@endif

{{-- ============ VISIT ============ --}}
<section id="visit" class="ny-section ny-visit" aria-labelledby="visit-title">
    <div class="wrap ny-visit-grid">
        <div>
            <span class="ny-kicker">Get yours</span>
            <h2 id="visit-title">Found your size?<br>Let's talk.</h2>
            <p>This site is our live catalogue. Message us or drop by to reserve your size and pay. We'll confirm stock right away.</p>
        </div>
        <div class="ny-contact">
            <h3>{{ $store['StoreName'] }}</h3>
            @if ($store['Address'])<p>{{ $store['Address'] }}</p>@endif
            @if ($store['Phone'])<a class="ny-phone" href="tel:{{ preg_replace('/[^0-9+]/', '', $store['Phone']) }}">{{ $store['Phone'] }}</a>@endif
            @if ($store['Address'])<a class="ny-btn" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($store['Address']) }}" target="_blank" rel="noopener noreferrer">Get directions <span aria-hidden="true">↗</span><span class="sr-only"> (opens in a new tab)</span></a>@endif
            @if (!$store['Address'] && !$store['Phone'])<p>Contact details will be shared here soon.</p>@endif
        </div>
    </div>
</section>

<section class="ny-section ny-faq" aria-labelledby="faq-title">
    <div class="wrap ny-faq-grid">
        <div><span class="ny-kicker">Good to know</span><h2 id="faq-title">Quick answers</h2></div>
        <div>
            <details><summary>Can I buy online?</summary><p>Not yet. Browse here, then message us or visit to order and pay.</p></details>
            <details><summary>What sizes do you carry?</summary><p>Semi-crop tees run S to 3XL. Unisex tees run XS to 3XL. Each product page shows which sizes are in stock.</p></details>
            <details><summary>Is what I see really in stock?</summary><p>Yes. Stock updates live from our register, so sold-out sizes are crossed out as they sell.</p></details>
        </div>
    </div>
</section>

</div>
@endsection
