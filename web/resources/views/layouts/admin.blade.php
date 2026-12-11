@php($me = auth('staff')->user())
@php($canInventory = $me->hasPermission('inventory.view') || $me->hasPermission('inventory.edit') || $me->hasPermission('stock.adjust'))
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'Back office') – {{ app(\App\Services\Pos\PosSettings::class)->get('StoreName') }}</title>
<link href="https://fonts.googleapis.com/css2?family=Anton&family=Cormorant+Garamond:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v=16">
<link rel="stylesheet" href="{{ asset('css/nycah-admin.css') }}?v=19">
<link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
<script src="{{ asset('js/admin.js') }}?v=8" defer></script>
</head>
<body class="admin-body{{ request()->routeIs('admin.reports.*') ? ' reports-page' : '' }}{{ request()->routeIs('admin.dashboard') ? ' overview-page' : '' }}{{ request()->routeIs('admin.sellers.index', 'admin.parcels.index') ? ' parcel-list-page' : '' }}">
<a class="skip-link" href="#admin-content">Skip to content</a>
<div class="admin">
<aside class="sidebar" aria-label="Boutique navigation">
<a class="logo ny-admin-logo" href="{{ route('admin.dashboard') }}"><img src="{{ asset('images/nycah-mark.jpg') }}" alt="" width="48" height="48"><span class="ny-admin-name">{{ app(\App\Services\Pos\PosSettings::class)->get('StoreName') }}<span>BACK OFFICE</span></span></a>
<button type="button" class="mobile-nav-toggle btn" aria-controls="admin-nav" aria-expanded="true" hidden><img src="{{ asset('icons/list.svg') }}" alt="">Menu</button>
<nav id="admin-nav" class="admin-nav">
<span class="nav-caption">WORKSPACE</span>
<a class="nav-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif href="{{ route('admin.dashboard') }}"><img src="{{ asset('icons/grid-1x2.svg') }}" alt="">Overview</a>
@if($me->hasPermission('sell'))<a class="nav-item {{ request()->routeIs('admin.pos*') ? 'active' : '' }}" href="{{ route('admin.pos') }}"><img src="{{ asset('icons/bag.svg') }}" alt="">Point of sale</a>@endif
@if($canInventory)<a class="nav-item {{ request()->routeIs('admin.inventory*') ? 'active' : '' }}" href="{{ route('admin.inventory.index') }}"><img src="{{ asset('icons/boxes.svg') }}" alt="">Inventory</a>@endif
@if($me->hasPermission('sales.view'))<a class="nav-item {{ request()->routeIs('admin.finance.*') ? 'active' : '' }}" href="{{ route('admin.finance.summary') }}"><img src="{{ asset('icons/wallet.svg') }}" alt="">Financials</a>@endif
@if($canInventory)<a class="nav-item {{ request()->routeIs('admin.parcels*') || request()->routeIs('admin.sellers*') ? 'active' : '' }}" href="{{ route('admin.sellers.index') }}"><img src="{{ asset('icons/send.svg') }}" alt="">Parcels &amp; sellers</a>@endif
@if($me->hasPermission('sales.view') || $canInventory)<a class="nav-item {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route($me->hasPermission('sales.view') ? 'admin.reports.sales' : 'admin.reports.inventory') }}"><img src="{{ asset('icons/bar-chart.svg') }}" alt="">Reports</a>@endif
<span class="nav-caption nav-secondary">YOUR BOUTIQUE</span>
@if($me->hasPermission('settings.manage') || $me->hasPermission('users.manage'))<a class="nav-item {{ request()->routeIs('admin.settings*') ? 'active' : '' }}" href="{{ route('admin.settings') }}"><img src="{{ asset('icons/sliders.svg') }}" alt="">Settings</a>@endif
<a class="nav-item" href="{{ route('home') }}" target="_blank" rel="noopener"><img src="{{ asset('icons/arrow-up-right.svg') }}" alt="">View storefront</a>
</nav>
<div class="sidebar-note"><span class="eyebrow">A little perspective</span><p>Wear your story.<br>Track every piece.</p></div>
<div class="who"><div class="avatar" aria-hidden="true">{{ mb_substr($me->cashierName(),0,1) }}</div><div><strong>{{ $me->cashierName() }}</strong><span>{{ $me->role?->name }}</span></div><form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form></div>
</aside>
<main class="main" id="admin-content">
@php($topSearch = $canInventory && !request()->routeIs('admin.pos*'))
<header class="admin-topbar {{ $topSearch ? '' : 'no-search' }}"><span>Workspace <span class="muted">/ @yield('title', 'Overview')</span></span>
@if($topSearch)<form class="admin-search" method="get" action="{{ route('admin.inventory.index') }}"><img src="{{ asset('icons/search.svg') }}" alt=""><input aria-label="Search inventory" name="q" placeholder="Find a piece, barcode, brand…" maxlength="200"><button type="submit">Search</button></form>@endif
</header>
@if(session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="flash bad" role="alert"><strong>Please check your changes.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')
<footer class="admin-footer">Nycah Clothing · POS &amp; inventory</footer>
</main></div>
@stack('scripts')
</body></html>
