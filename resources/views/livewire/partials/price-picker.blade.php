<div class="price-picker">
    <label class="field">Pilih sayur<select wire:model.live="selectedProduct" aria-label="Pilih sayur untuk harga" @if($productId !== null) disabled @endif><option value="">Semua sayur</option>@foreach($priceProducts as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></label>
    <label class="field">Pilih kualitas<select wire:model.live="selectedGrade" aria-label="Pilih kualitas untuk harga"><option value="">Semua kualitas</option>@foreach($selectableGrades as $grade)<option value="{{ $grade->id }}">{{ $selectedProduct===''?$grade->product->name.' · ':'' }}{{ $grade->name }}</option>@endforeach</select>@error('selectedGrade')<span class="negative">{{ $message }}</span>@enderror</label>
</div>
