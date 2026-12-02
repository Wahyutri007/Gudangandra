<div wire:poll.60s="checkDay" x-data="{ sync() { if ($wire.pending) { if (!$refs.dayDialog.open) $refs.dayDialog.showModal() } else { $refs.dayDialog.close() } } }" x-init="$nextTick(() => sync()); $watch('$wire.pending', () => $nextTick(() => sync()))" x-on:price-day-chosen.window="$refs.dayDialog.close(); if ($event.detail.edit) $dispatch('open-daily-prices', {date: $event.detail.date})">
    @if($needsPrices && !$pending)<div class="price-day-reminder no-print"><span>Harga hari ini belum disiapkan.</span><button type="button" class="text-action" wire:click="reopen">Siapkan harga</button></div>@endif
    <dialog x-ref="dayDialog" wire:ignore.self class="price-day-dialog" aria-labelledby="price-day-title" aria-describedby="price-day-description" x-on:cancel.prevent="$wire.defer()">
        <div class="price-day-heading"><div><p class="small muted">{{ \Carbon\Carbon::parse($date)->translatedFormat('l, d F Y') }}</p><h2 id="price-day-title">Harga hari ini bagaimana?</h2></div><button type="button" class="btn ghost" aria-label="Siapkan harga nanti" wire:click="defer"><x-icon name="close"/></button></div>
        <p id="price-day-description" class="muted">Pilih sekali untuk gudang hari ini. Harga setiap sayur dan grade tetap terpisah.</p>
        @if($errors->any())<div class="alert error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <div class="price-day-choices">
            <button type="button" wire:click="choose('carry')" wire:loading.attr="disabled"><x-icon name="check"/><span><strong>Pakai harga sebelumnya</strong><small>Salin harga terakhir. Harga hari ini yang sudah diisi tetap dipakai.</small></span></button>
            <button type="button" wire:click="choose('change')" wire:loading.attr="disabled"><x-icon name="edit"/><span><strong>Ubah beberapa harga</strong><small>Harga sebelumnya dipakai. Cukup ubah sayur atau grade yang berubah.</small></span></button>
            <button type="button" wire:click="choose('blank')" wire:loading.attr="disabled"><x-icon name="clock"/><span><strong>Kosongkan dulu</strong><small>Yang belum diisi tetap kosong. Bisa dilengkapi nanti.</small></span></button>
        </div>
        <p class="small muted">Nota yang sudah disimpan tidak berubah. Harga kosong bukan Rp0.</p>
    </dialog>
</div>
