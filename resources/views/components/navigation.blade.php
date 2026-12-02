@php
    $menuGroups = collect(\App\Support\MenuCatalog::forUser(auth()->user()))->groupBy('group');
    $isActive = fn($url) => request()->url() === strtok($url, '?') && (!parse_url($url, PHP_URL_QUERY) || request()->getQueryString() === parse_url($url, PHP_URL_QUERY));
@endphp
<nav aria-label="Kelompok pekerjaan">
    <a href="{{ route('dashboard') }}" wire:navigate @class(['nav-link', 'active' => request()->routeIs('dashboard')])><x-icon name="dashboard"/><span>Beranda</span></a>
    <a href="{{ route('favorites') }}" wire:navigate @class(['nav-link', 'active' => request()->routeIs('favorites')])><x-icon name="star"/><span>Menu favorit</span></a>
    @foreach($menuGroups as $label => $menus)
    <details class="nav-group" @if($menus->contains(fn($menu) => $isActive($menu['url']))) open @endif>
        <summary><x-icon :name="$menus->first()['icon']"/><span>{{ $label }}</span><x-icon name="chevron" class="nav-chevron"/></summary>
        <div class="nav-submenu">@foreach($menus as $menu)<a wire:navigate href="{{ $menu['url'] }}" @class(['nav-link', 'active' => $isActive($menu['url'])])>{{ $menu['label'] }}</a>@endforeach</div>
    </details>
    @endforeach
</nav>
