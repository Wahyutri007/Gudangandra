<div @class(['daily-price-settings', 'has-one-side' => $side !== null]) x-data="{ opener: null }" x-on:open-daily-prices.window="opener = document.activeElement; $wire.loadDate($event.detail.date, $event.detail.side ?? null, $event.detail.productId ?? null).then(() => { if ($refs.priceDialog &amp;&amp; !$refs.priceDialog.open) $refs.priceDialog.showModal() })" x-on:daily-prices-saved.window="$refs.priceDialog?.close()">
    @php($priceSides = $side ? [$side => $side === 'buy' ? 'Beli' : 'Jual'] : ['buy' => 'Beli', 'sell' => 'Jual'])
    @if($standalone)
        <form wire:submit="save" class="card price-board">
            <div class="price-board-toolbar">
                <label class="field">Berlaku mulai<input type="date" value="{{ $date }}" wire:change="loadDate($event.target.value)" max="{{ today()->toDateString() }}" required></label>
                <details class="price-search-disclosure" @if($search!=='') open @endif><summary>Cari sayur / grade</summary><label class="field"><span class="sr-only">Cari sayur atau grade</span><input type="search" wire:model.live.debounce.200ms="search" maxlength="100" placeholder="Ketik nama sayur atau grade"></label></details>
                <p class="small muted">{{ $gradeCount }} grade aktif · Cukup ubah harga yang perlu.</p>
            </div>
            @include('livewire.partials.price-picker')
            <p class="small muted price-board-help">Rp per kg. Harga terakhir tetap berlaku sampai diubah. Harga kosong berarti belum ditetapkan.</p>
            @if($notice)<div class="alert success" role="status">{{ $notice }}</div>@endif
            @if($errors->any())<div class="alert error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <div class="price-board-grid">@include('livewire.partials.daily-price-grid')</div>
            <div class="price-board-footer"><p class="small muted">Perubahan berlaku mulai {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }} sampai diubah lagi. Nota final tetap memakai harga saat disimpan.</p><button class="btn" type="submit" wire:loading.attr="disabled"><span wire:loading.remove wire:target="save">Simpan perubahan</span><span wire:loading wire:target="save">Menyimpan…</span></button></div>
        </form>
    @else
        <dialog x-ref="priceDialog" class="daily-price-dialog" wire:ignore.self aria-labelledby="daily-price-title" x-on:click.self="$refs.priceDialog.close()" x-on:close="opener?.focus({preventScroll: true})">
            <form wire:submit="save">
                <div class="daily-price-heading"><div><h2 id="daily-price-title">{{ match($side) { 'buy' => 'Harga beli', 'sell' => 'Harga jual', default => 'Harga sayur' } }}</h2><p>Berlaku mulai {{ \Carbon\Carbon::parse($date)->translatedFormat('l, d F Y') }}</p></div><button type="button" class="btn ghost" x-on:click="$refs.priceDialog.close()" aria-label="Tutup pengaturan harga"><x-icon name="close"/></button></div>
                <p class="daily-price-intro">Cukup ubah harga yang perlu. Harga terakhir tetap berlaku sampai diubah; harga kosong belum ditetapkan.</p>
                @if($productId === null)<label class="field daily-price-search">Cari sayur atau grade<input type="search" wire:model.live.debounce.200ms="search" maxlength="100" placeholder="Cari sayur…"></label>@endif
                @include('livewire.partials.price-picker')
                @if($notice)<div class="alert success" role="status">{{ $notice }}</div>@endif
                @if($errors->any())<div class="alert error" role="alert" tabindex="-1" x-init="$nextTick(() => $el.focus())"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                <div class="daily-price-rows">@include('livewire.partials.daily-price-grid')</div>
                <div class="daily-price-footer"><button type="button" class="btn secondary" x-on:click="$refs.priceDialog.close()">Batal</button><button class="btn" type="submit" wire:loading.attr="disabled"><span wire:loading.remove wire:target="save">Simpan perubahan</span><span wire:loading wire:target="save">Menyimpan…</span></button></div>
            </form>
        </dialog>
    @endif
</div>
