<x-layout title="Acuan tambahan">
<x-page-header title="Acuan tambahan" description="Opsional untuk pemilik. Barang masuk cukup mencatat nomor panen; tidak memerlukan formulir musim tanam.">
    <a class="btn secondary" href="{{ route('forecasts') }}">Kembali ke prediksi</a>
</x-page-header>
@if(session('success'))<p class="alert gap" role="status">{{ session('success') }}</p>@endif
@if($errors->any())<div class="alert error gap" role="alert"><strong>Periksa isian berikut</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="stack gap">
<section class="card"><h2>Padanan harga produsen nasional</h2><p class="small muted gap">Pilih jenis yang benar-benar sama. Sinkron berjalan setiap jam; harga nasional merupakan pembanding, bukan harga jual gudang.</p>
@if(!$commodities)<p class="small gap">Daftar komoditas belum tersedia. Tunggu sinkron sumber berikutnya; harga transaksi gudang tetap dapat dihitung.</p>@endif
@foreach($products as $product)<form class="forecast-mapping gap" method="POST" action="{{ route('forecasts.mapping') }}">@csrf<input type="hidden" name="product_id" value="{{ $product->id }}">
<label class="field">{{ $product->name }}<select name="market_commodity"><option value="">Tidak dipadankan</option>@foreach($commodities as $name)<option value="{{ $name }}" @selected($product->market_commodity===$name)>{{ $name }}</option>@endforeach</select></label><button class="btn secondary small" type="submit">Simpan padanan</button></form>@endforeach
</section>
<details class="card" @if($errors->hasAny(['latitude','longitude','location'])) open @endif><summary>Lokasi acuan cuaca per sayur</summary><p class="small muted gap">Isi satu titik daerah pemasok yang diketahui untuk membaca prakiraan hujan bulanan BMKG. Tidak perlu mengisi lokasi setiap petani.</p>
<form class="filters gap" method="POST" action="{{ route('forecasts.weather-location') }}">@csrf
<label class="field">Sayur<select name="product_id" required>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></label>
<label class="field">Nama daerah<input name="location" value="{{ old('location') }}" maxlength="255" required></label>
<label class="field">Lintang<input name="latitude" value="{{ old('latitude') }}" inputmode="decimal" placeholder="Contoh: -6.9" required></label>
<label class="field">Bujur<input name="longitude" value="{{ old('longitude') }}" inputmode="decimal" placeholder="Contoh: 107.6" required></label><button class="btn secondary" type="submit">Simpan lokasi cuaca</button>
</form>
@foreach($weatherPoints as $id=>$point)<form class="total-row gap" method="POST" action="{{ route('forecasts.weather-location') }}">@csrf<input type="hidden" name="product_id" value="{{ $id }}"><input type="hidden" name="remove" value="1"><p class="small">{{ $products->firstWhere('id',$id)?->name ?? 'Sayur' }} · {{ $point['location'] }} ({{ $point['latitude'] }}, {{ $point['longitude'] }})</p><button class="btn ghost small" type="submit">Hapus lokasi</button></form>@endforeach
</details>
<details class="card" @if($errors->hasAny(['observed_on','price','source','region','level'])) open @endif><summary>Catat harga pasar lokal</summary>
<form class="filters gap" method="POST" action="{{ route('forecasts.market') }}">@csrf
<label class="field">Sayur<select name="product_id" required>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></label>
<label class="field">Tanggal harga<input type="date" name="observed_on" value="{{ old('observed_on',today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>
<label class="field">Sumber<input name="source" value="{{ old('source') }}" maxlength="120" required></label><label class="field">Wilayah pasar<input name="region" value="{{ old('region') }}" maxlength="120" required></label>
<label class="field">Tingkat pasar<select name="level">@foreach(\App\Services\ForecastInputs::LEVELS as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
<label class="field">Harga per kg (Rp)<input name="price" value="{{ old('price') }}" inputmode="decimal" required></label><label class="field">Tautan sumber (opsional)<input type="url" name="source_url" value="{{ old('source_url') }}"></label><button class="btn secondary" type="submit">Simpan harga pasar</button>
</form>
</details>
<details class="card" @if($errors->hasAny(['starts_on','ends_on','quantity_kg','cost_per_kg'])) open @endif><summary>Pesanan, hari besar, dan kondisi lapangan</summary>
<form class="filters gap" method="POST" action="{{ route('forecasts.factor') }}">@csrf
<label class="field">Sayur<select name="product_id"><option value="">Semua sayur</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></label>
<label class="field">Jenis acuan<select name="kind">@foreach(\App\Services\ForecastInputs::KINDS as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
<label class="field">Keterangan<input name="name" value="{{ old('name') }}" maxlength="200" required></label>
<label class="field">Mulai<input type="date" name="starts_on" value="{{ old('starts_on',today()->toDateString()) }}" required></label><label class="field">Sampai<input type="date" name="ends_on" value="{{ old('ends_on',today()->toDateString()) }}" required></label>
<label class="field">Jumlah pesanan (kg, opsional)<input name="quantity_kg" inputmode="decimal" value="{{ old('quantity_kg') }}"></label><label class="field">Ongkos angkut per kg (Rp, opsional)<input name="cost_per_kg" inputmode="decimal" value="{{ old('cost_per_kg') }}"></label><button class="btn secondary" type="submit">Simpan acuan lapangan</button>
</form>
@foreach($factors as $factor)<form class="total-row gap" method="POST" action="{{ route('forecasts.factor-delete',$factor->id) }}">@csrf<div><strong class="small">{{ $factor->name }}</strong><p class="small muted">{{ $factor->starts_on }} sampai {{ $factor->ends_on }}</p></div><button class="btn ghost small" type="submit">Hapus acuan</button></form>@endforeach
</details>
<section class="card flush"><div class="card-header"><h2>Harga pasar terbaru</h2></div><div class="table-wrap"><table class="responsive-table"><thead><tr><th>Sayur / tanggal</th><th>Sumber / tingkat</th><th class="numeric">Harga / kg</th></tr></thead><tbody>
@forelse($marketPrices as $price)<tr><td>{{ $price->product }}<p class="small muted">{{ $price->observed_on }}</p></td><td data-label="Sumber / tingkat">{{ $price->source }}<p class="small muted">{{ $price->region }} · {{ \App\Services\ForecastInputs::LEVELS[$price->level] ?? $price->level }}</p></td><td class="numeric" data-label="Harga / kg">@rupiah($price->price)</td></tr>
@empty<tr><td colspan="3"><x-empty title="Belum ada harga pasar tambahan" description="Acuan ini opsional. Pencatatan panen dan prediksi dari transaksi tetap berjalan."/></td></tr>@endforelse
</tbody></table></div></section>
</div>
</x-layout>
