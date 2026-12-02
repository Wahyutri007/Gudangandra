<div class="daily-price-row daily-price-column-headings" aria-hidden="true"><span>Kualitas sayur</span>@foreach($priceSides as $label)<span>{{ $label }} / kg (Rp)</span>@endforeach</div>
@forelse($grades->groupBy('product_id') as $productId=>$productGrades)
    <fieldset class="daily-price-product" wire:key="price-product-{{ $productId }}">
        <legend><strong>{{ $productGrades->first()->product->name }}</strong><span class="small muted">{{ $productGrades->count() }} grade</span></legend>
        @foreach($productGrades as $grade)
            <div class="daily-price-row" wire:key="daily-price-{{ $grade->id }}">
                <div class="daily-price-grade">{{ $grade->name }}</div>
                @foreach($priceSides as $priceSide=>$label)
                    <label class="field"><span class="daily-price-mobile-label">{{ $label }} / kg (Rp)</span><input wire:model="prices.{{ $grade->id }}.{{ $priceSide }}" inputmode="decimal" placeholder="Belum diisi" aria-label="Harga {{ mb_strtolower($label) }} {{ $grade->product->name }} {{ $grade->name }}" @error('prices.'.$grade->id.'.'.$priceSide) aria-invalid="true" @enderror>@error('prices.'.$grade->id.'.'.$priceSide)<span class="negative">{{ $message }}</span>@enderror</label>
                @endforeach
            </div>
        @endforeach
    </fieldset>
@empty<p class="muted daily-price-no-results">Tidak ada sayur atau grade yang cocok. Periksa pencarian atau daftar sayur.</p>@endforelse
