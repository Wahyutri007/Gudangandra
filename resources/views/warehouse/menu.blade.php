@php($menuGroups = collect(\App\Support\MenuCatalog::forUser(auth()->user()))->groupBy('group'))
<x-layout title="Semua menu">
    <x-page-header title="Semua menu"><a wire:navigate class="btn secondary" href="{{ route('favorites') }}"><x-icon name="star"/> Atur favorit</a></x-page-header>
    <div class="pos-menu" x-data="{ query: '' }">
        <label class="pos-menu-search"><x-icon name="search"/><input type="search" x-model="query" aria-label="Cari menu" placeholder="Cari menu yang ingin dibuka"></label>
        <div class="pos-menu-groups">
        @foreach($menuGroups as $group => $menus)
            <section class="pos-menu-group" x-show="{{ Js::from($menus->pluck('label')->values()) }}.some(label => label.toLowerCase().includes(query.toLowerCase()))">
                <h2>{{ $group }}</h2>
                <div class="pos-menu-links">@foreach($menus as $menu)<a wire:navigate href="{{ $menu['url'] }}" x-show="{{ Js::from(mb_strtolower($menu['label'])) }}.includes(query.toLowerCase())"><span class="pos-menu-icon"><x-icon :name="$menu['icon']"/></span><span><strong>{{ $menu['label'] }}</strong><small>{{ $menu['description'] }}</small></span><x-icon name="chevron"/></a>@endforeach</div>
            </section>
        @endforeach
        </div>
    </div>
    <section class="pos-account" id="akun"><div><h2>{{ auth()->user()->name }}</h2><p>{{ auth()->user()->roleLabel() }}</p></div><form method="POST" action="{{ route('logout') }}">@csrf<button class="btn secondary"><x-icon name="logout"/> Keluar</button></form></section>
</x-layout>
