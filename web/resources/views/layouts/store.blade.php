<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $store['StoreName'] ?? 'Nycah Clothing')</title>
    <meta name="description" content="{{ config('pos.tagline') }}">
    <meta name="theme-color" content="#050608">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">
    <meta property="og:image" content="{{ asset('images/nycah-icon-512.jpg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=4">
    <link rel="stylesheet" href="{{ asset('css/storefront.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/nycah.css') }}?v=1">
    <script src="{{ asset('js/storefront.js') }}?v=2" defer></script>
</head>
<body class="storefront nycah">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <header class="boutique-header">
        <div class="wrap header-inner">
            <a class="brandmark ny-brand" href="{{ route('home') }}">
                <img src="{{ asset('images/nycah-mark.jpg') }}" alt="" width="52" height="52">
                <span class="ny-brand-text">{{ $store['StoreName'] }}<span>WEAR YOUR STORY</span></span>
            </a>
            <nav class="desktop-nav" aria-label="Main navigation">
                <a href="{{ route('shop') }}" @if(request()->routeIs('shop') && !request('category') && !request('sort')) aria-current="page" @endif>Shop all</a>
                <a href="{{ route('shop', ['category' => "Ladies' Crop Tops"]) }}" @if(request('category') === "Ladies' Crop Tops") aria-current="page" @endif>Crop tops</a>
                <a href="{{ route('shop', ['category' => 'Unisex T-Shirts']) }}" @if(request('category') === 'Unisex T-Shirts') aria-current="page" @endif>Unisex tees</a>
                <a href="{{ route('home') }}#visit">Visit us</a>
            </nav>
            <details class="header-search">
                <summary>Search</summary>
                <form action="{{ route('shop') }}" method="get" role="search">
                    <label for="store-search">Find your next tee</label>
                    <div class="search-row"><input id="store-search" type="search" name="q" maxlength="100" placeholder="Try Signature, Moss Green, Rust…" value="{{ request('q') }}"><button class="btn accent" type="submit">Search</button></div>
                </form>
            </details>
            <details class="mobile-navigation">
                <summary>Menu</summary>
                <nav aria-label="Mobile navigation">
                    <a href="{{ route('shop') }}">Shop all</a>
                    <a href="{{ route('shop', ['category' => "Ladies' Crop Tops"]) }}">Crop tops</a>
                    <a href="{{ route('shop', ['category' => 'Unisex T-Shirts']) }}">Unisex tees</a>
                    <a href="{{ route('home') }}#visit">Visit us</a>
                </nav>
            </details>
        </div>
    </header>
    <main id="main-content">
        @if (session('status'))
            <div class="wrap"><div class="flash">{{ session('status') }}</div></div>
        @endif
        @yield('content')
    </main>
    <footer class="boutique-footer ny-footer">
        <div class="wrap footer-inner">
            <div class="ny-footer-brand">
                <img src="{{ asset('images/nycah-mark.jpg') }}" alt="" width="64" height="64">
                <div><a class="brandmark" href="{{ route('home') }}">{{ $store['StoreName'] }}</a><p>{{ config('pos.tagline') }}</p></div>
            </div>
            <nav aria-label="Footer navigation"><a href="{{ route('shop') }}">Shop the collection</a><a href="{{ route('home') }}#visit">Contact us</a>
                @if (auth('staff')->check())<a href="{{ route('admin.dashboard') }}">Back office</a>@else<a href="{{ route('login') }}">Staff login</a>@endif
            </nav>
            <p class="copyright">&copy; {{ date('Y') }} {{ $store['StoreName'] }}</p>
        </div>
    </footer>
</body>
</html>
