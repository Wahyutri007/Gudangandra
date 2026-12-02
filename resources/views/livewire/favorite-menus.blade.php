<div @class(['favorite-menu-panel', 'is-compact' => $compact]) x-data="{ query: '' }">
    <div class="favorite-menu-heading">
        <div><h2>{{ $compact ? 'Menu favorit' : 'Atur favorit' }}</h2>@unless($compact)<p>Tekan bintang pada menu yang ingin ditampilkan di beranda.</p>@endunless</div>
        @if($compact)<a class="favorite-manage" wire:navigate href="{{ route('favorites') }}">Ubah <x-icon name="chevron"/></a>@endif
    </div>
    @if($notice)<p class="favorite-notice" role="status">{{ $notice }}</p>@endif
    @error('menu')<p class="alert error" role="alert">{{ $message }}</p>@enderror
    @if($compact)
    <div class="favorite-grid">
        @forelse($favoriteMenus as $menu)
            <div class="favorite-item" wire:key="favorite-{{ $menu['id'] }}"><a class="favorite-open" wire:navigate href="{{ $menu['url'] }}"><x-icon :name="$menu['icon']"/><span><strong>{{ $menu['label'] }}</strong></span></a></div>
        @empty
            <div class="favorite-empty"><p>Belum ada menu favorit.</p><a class="favorite-manage" wire:navigate href="{{ route('favorites') }}">Pilih menu</a></div>
        @endforelse
    </div>
    @else
        @if(empty($favoriteMenus))<p class="favorite-empty">Belum ada menu favorit.</p>@endif
        <label class="pos-menu-search"><x-icon name="search"/><input type="search" x-model="query" aria-label="Cari menu favorit" placeholder="Cari menu"></label>
        @foreach($menuGroups as $group => $menus)
            <section class="favorite-menu-group" aria-labelledby="favorite-group-{{ $loop->index }}" x-show="{{ Js::from($menus->pluck('label')->values()) }}.some(label => label.toLowerCase().includes(query.toLowerCase()))">
                <h3 id="favorite-group-{{ $loop->index }}">{{ $group }}</h3>
                <div class="favorite-grid">
                    @foreach($menus as $menu)
                        @php($selected = in_array($menu['id'], $selectedIds, true))
                        <div @class(['favorite-item', 'is-selected' => $selected]) wire:key="choice-{{ $menu['id'] }}" x-show="{{ Js::from(mb_strtolower($menu['label'])) }}.includes(query.toLowerCase())">
                            <a class="favorite-open" wire:navigate href="{{ $menu['url'] }}"><x-icon :name="$menu['icon']"/><span><strong>{{ $menu['label'] }}</strong><small>{{ $menu['description'] }}</small></span></a>
                            <button @class(['favorite-pin', 'is-selected' => $selected]) type="button" wire:click="toggle('{{ $menu['id'] }}')" wire:loading.attr="disabled" wire:target="toggle" aria-label="{{ $selected ? 'Hapus '.$menu['label'].' dari favorit' : 'Tambah '.$menu['label'].' ke favorit' }}" aria-pressed="{{ $selected ? 'true' : 'false' }}"><x-icon name="star"/></button>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif
</div>
