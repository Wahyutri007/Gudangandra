@props(['title' => 'Dashboard'])
@php
    $isEntry = request()->routeIs('transactions.create', 'documents.edit');
    $isHome = request()->routeIs('dashboard');
    $backUrl = $isEntry && request()->route('type') ? route('transactions.index', request()->route('type')) : route('dashboard');
    $primaryArea = match (true) {
        $isHome => 'dashboard',
        request()->is('transaksi/purchase*') => 'purchase',
        request()->is('transaksi/sale*') => 'sale',
        request()->routeIs('favorites') => 'favorites',
        default => 'menu',
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}"><meta name="theme-color" content="#187a50">
    <meta name="description" content="Kelola stok sayur, transaksi petani, dan keuangan Gudang Andra.">
    <title>{{ $title }} · Gudang Andra</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}"><link rel="icon" href="{{ asset('icons/app.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js']) @livewireStyles
</head>
<body @class(['warehouse-ui', 'app-shell', 'pos-app', 'entry-screen' => $isEntry, 'home-screen' => $isHome])
    x-data="{ navigationOpen: false, navigationOpener: null, drawerMode: window.innerWidth < 1200 }"
    x-init="$watch('navigationOpen', open => $nextTick(() => { if (open) { navigationOpener = document.activeElement; $refs.mainNavigation.querySelector('button, a')?.focus() } else { navigationOpener?.focus() } }))"
    x-on:keydown.escape.window="navigationOpen = false"
    x-on:resize.window="drawerMode = window.innerWidth < 1200; if (!drawerMode) navigationOpen = false"
    :class="{ 'navigation-open': navigationOpen }">
    <a class="sr-only" href="#content" :inert="navigationOpen">Lewati ke konten</a>
    <button type="button" class="nav-scrim" x-show="navigationOpen" x-on:click="navigationOpen = false" aria-label="Tutup menu navigasi" x-cloak></button>
    <aside class="sidebar" id="main-navigation" x-ref="mainNavigation" :class="{ 'is-open': navigationOpen }" :inert="drawerMode && !navigationOpen" aria-label="Navigasi utama">
        <button type="button" class="drawer-close" x-on:click="navigationOpen = false" aria-label="Tutup menu"><x-icon name="close"/></button>
        <a wire:navigate class="brand" href="{{ route('dashboard') }}"><span class="brand-mark"><x-icon name="leaf"/></span><span class="brand-name">Gudang Andra<small>Kelola usaha sayur</small></span></a>
        <x-navigation/>
        <div class="sidebar-footer"><div class="row"><span class="avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><div class="user-info"><strong>{{ auth()->user()->name }}</strong><div class="small muted">{{ auth()->user()->roleLabel() }}</div></div><form method="POST" action="{{ route('logout') }}">@csrf<button class="btn ghost" aria-label="Keluar" title="Keluar"><x-icon name="logout"/></button></form></div></div>
    </aside>
    <div class="app-main" :inert="navigationOpen">
        <header class="topbar">
            <div class="topbar-location">
                @if($isEntry)<a wire:navigate class="mobile-back" href="{{ $backUrl }}" aria-label="Kembali"><x-icon name="arrow"/></a>
                @else<button type="button" class="navigation-toggle" x-on:click="navigationOpen = !navigationOpen" :aria-expanded="navigationOpen" aria-controls="main-navigation" aria-label="Buka menu navigasi"><x-icon name="menu"/></button>@endif
                <span class="mobile-brand"><strong>{{ $isHome ? 'Gudang Andra' : $title }}</strong></span>
                <span class="desktop-breadcrumb"><a wire:navigate href="{{ route('dashboard') }}">Gudang Andra</a><x-icon name="chevron"/><strong>{{ $title }}</strong></span>
            </div>
            <div class="topbar-tools">
                <span class="topbar-date"><x-icon name="calendar"/><span>{{ now()->locale('id')->translatedFormat('d M Y') }}</span></span>
                <div class="mobile-header-actions">{{ $mobileActions ?? '' }}</div>
                @if($isHome)<a class="header-role" wire:navigate href="{{ route('menu') }}#akun">{{ auth()->user()->roleLabel() }}</a>@endif
            </div>
        </header>
        <main class="workspace" id="content">
            @foreach(['success' => 'success', 'warning' => '', 'error' => 'error'] as $message => $variant)@if(session($message))<div class="alert {{ $variant }}" role="status">{{ session($message) }}</div>@endif @endforeach
            @if($errors->any())<div class="alert error" role="alert"><strong>Periksa kembali isian Anda.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <x-simulation-notice/>
            {{ $slot }}
        </main>
    </div>
    <nav class="bottom-nav" :inert="navigationOpen" aria-label="Navigasi cepat">
        @foreach([['dashboard', 'Beranda', 'dashboard', route('dashboard')], ['purchase', 'Masuk', 'in', route('transactions.create', 'purchase')], ['sale', 'Kirim', 'out', route('transactions.create', 'sale')], ['favorites', 'Favorit', 'star', route('favorites')], ['menu', 'Menu', 'menu', route('menu')]] as [$key, $label, $icon, $url])
            <a href="{{ $url }}" wire:navigate @class(['active' => $primaryArea === $key]) @if($primaryArea === $key) aria-current="page" @endif><span class="bottom-nav-icon"><x-icon :name="$icon"/></span><span>{{ $label }}</span></a>
        @endforeach
    </nav>
    @can('set-prices')<livewire:daily-price-settings/>@endcan
    @livewireScripts
</body>
</html>
