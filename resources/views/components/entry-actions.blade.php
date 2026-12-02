@props(['saveLabel', 'total'])
<div {{ $attributes->class(['quick-actions']) }}>
    <div class="entry-action-total"><span>Total</span><strong>@rupiah($total)</strong></div>
    <button type="button" class="btn secondary" wire:click="save('draft')" wire:loading.attr="disabled" aria-label="Simpan sementara"><span class="entry-label-full">Simpan sementara</span><span class="entry-label-short" aria-hidden="true">Sementara</span></button>
    <button type="submit" class="btn" wire:loading.attr="disabled" aria-label="{{ $saveLabel }}"><span wire:loading.remove wire:target="save"><span class="entry-label-full">{{ $saveLabel }}</span><span class="entry-label-short" aria-hidden="true">Simpan</span></span><span wire:loading wire:target="save">Menyimpan…</span></button>
</div>
