@props(['products','selected'=>[]])
<fieldset class="farm-plants" x-data="{search:''}"><legend>Tanaman di ladang</legend><p class="small muted">Bisa pilih lebih dari satu sayur untuk periode ini.</p>
    @if(count($products))<label class="field">Cari tanaman<input type="search" x-model="search" placeholder="Ketik nama sayur" autocomplete="off"></label>@endif
    <div class="farm-plant-options">
        @foreach($products as $product)<label x-show="@js(mb_strtolower($product->name)).includes(search.toLowerCase())"><input type="checkbox" name="product_ids[]" value="{{ $product->id }}" @checked(in_array($product->id,old('product_ids',old('plants_present')?[]:$selected)))> {{ $product->name }}{{ $product->active?'':' (nonaktif)' }}</label>@endforeach
    </div>
    @if(!count($products))<p class="small">Tambahkan jenis sayur pada <a href="{{ route('master.index','products') }}">Sayur & grade</a>.</p>@endif
</fieldset>
