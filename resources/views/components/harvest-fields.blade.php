@props(['index', 'item', 'context'=>''])
<div class="harvest-fields gap" wire:key="harvest-picker-{{ $index }}-{{ $context }}-{{ $item['product_grade_id'] }}" x-data="{ number: $wire.entangle('form.items.{{ $index }}.harvest_number'), manual: @js((int)($item['harvest_number']??0)>15) }" x-effect="if (Number(number)>15) manual=true">
    <label class="field">Panen ke
        <select aria-label="Panen ke baris {{ $index+1 }}" :value="manual ? 'other' : String(number || '')" x-on:change="manual=$event.target.value==='other'; number=manual?'':$event.target.value">
            <option value="">Pilih nomor panen</option>
            @for($pick=1;$pick<=15;$pick++)<option value="{{ $pick }}">Panen ke-{{ $pick }}</option>@endfor
            <option value="other">Nomor lainnya (16+)</option>
        </select>
    </label>
    <label class="field" x-show="manual" x-cloak>Nomor panen manual
        <input type="number" min="16" max="65535" step="1" inputmode="numeric" x-model="number" aria-label="Nomor panen manual baris {{ $index+1 }}" placeholder="Contoh: 16 atau 17">
    </label>
    @error('form.items.'.$index.'.harvest_number')<p class="negative small">{{ $message }}</p>@enderror
    <p class="small muted">Panen yang sama, gunakan nomor yang sama.</p>
    @error('form.items.'.$index.'.farmer_crop_id')<p class="negative small">{{ $message }}</p>@enderror
</div>
