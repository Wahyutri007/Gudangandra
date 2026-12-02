<x-layout title="Riwayat panen petani">
<x-page-header title="Rekap hasil panen" :description="$crop->party->name.' · '.$crop->product->name">
    <a class="btn" href="{{ route('transactions.create',['type'=>'purchase','party'=>$crop->party_id,'product'=>$crop->product_id]) }}">Catat sayur masuk</a>
</x-page-header>
<div class="row gap"><span class="badge {{ $crop->status==='finished'?'neutral':'success' }}">{{ $crop->status==='finished'?'Panen selesai':($crop->status==='failed'?'Panen gagal':'Panen berjalan') }}</span><span class="small muted">{{ $crop->name }} · #{{ $crop->id }}</span><a class="positive" href="{{ route('crops.index',['party'=>$crop->party_id]) }}">Semua hasil masuk petani</a></div>
@if(session('success'))<p class="alert gap" role="status">{{ session('success') }}</p>@endif
@if($errors->any())<p class="alert error gap" role="alert">{{ $errors->first() }}</p>@endif
@can('manage')
@if(in_array($crop->status, \App\Services\FarmerCrops::ACTIVE,true))
<details class="card gap"><summary>Selesaikan rangkaian panen</summary><p class="small muted gap">Gunakan setelah seluruh panen sayur ini selesai. Barang masuk berikutnya tetap dicatat sesuai tanggal transaksi.</p>
    <form class="filters gap" method="POST" action="{{ route('crops.finish',$crop) }}">@csrf
        <label class="field">Tanggal selesai<input type="date" name="finished_on" value="{{ old('finished_on',today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>
        <button class="btn secondary" type="submit">Tandai panen selesai</button>
    </form>
</details>
@else<p class="small muted gap">Selesai {{ $crop->finished_on?->format('d/m/Y') }}. Hasil dan nota pada rangkaian ini tetap tersimpan.</p>@endif
@endcan
<div class="summary-grid gap">
    <x-stat label="Hasil masuk tercatat" :value="number_format((float)$summary['quantity'],1,',','.').' kg'" :note="$summary['days']->count().' tanggal barang masuk dari nota final yang belum dibalik.'"/>
    <x-stat label="Nilai hak hasil panen" :value="'Rp '.number_format((float)$summary['value'],0,',','.')" note="Nilai barang pada nota, sebelum pembayaran dan potongan kasbon. Bukan kas yang sudah diterima."/>
    <x-stat label="Layak jual" :value="number_format((float)$summary['saleable_kg'],1,',','.').' kg'" :note="'Reject dan susut: '.number_format((float)bcsub($summary['quantity'],$summary['saleable_kg'],3),1,',','.').' kg.'"/>
</div>
<section class="card flush gap"><div class="card-header"><h2>Hasil per tanggal</h2></div><div class="table-wrap"><table class="responsive-table"><thead><tr><th>Tanggal masuk</th><th>Jumlah nota</th><th class="numeric">Berat seluruh hasil</th><th class="numeric">Layak jual</th><th class="numeric">Nilai hasil</th><th class="numeric">Harga rata-rata / kg</th></tr></thead><tbody>
@forelse($summary['days'] as $pick)<tr><td><strong>{{ \Carbon\Carbon::parse($pick->operational_date)->format('d/m/Y') }}</strong></td><td data-label="Jumlah nota">{{ $pick->receipt_count }} nota</td><td class="numeric" data-label="Berat">{{ number_format((float)$pick->quantity,3,',','.') }} kg</td><td class="numeric" data-label="Layak jual">{{ number_format((float)$pick->saleable_kg,3,',','.') }} kg</td><td class="numeric" data-label="Nilai hasil">@rupiah($pick->value)</td><td class="numeric" data-label="Harga rata-rata">@rupiah((float)$pick->value/(float)$pick->quantity)</td></tr>
@empty<tr><td colspan="6"><x-empty title="Belum ada hasil pada arsip ini" description="Lihat riwayat pasokan untuk seluruh barang masuk petani."/></td></tr>@endforelse
</tbody></table></div></section>
<section class="card flush gap"><div class="card-header"><h2>Nota sumber hasil panen</h2></div><div class="table-wrap"><table class="responsive-table"><thead><tr><th>Nota / tanggal</th><th>Tanggal masuk</th><th>Hasil</th><th class="numeric">Berat</th><th class="numeric">Nilai</th></tr></thead><tbody>
@forelse($summary['documents'] as $line)<tr><td><a class="positive" href="{{ route('documents.show',$line->id) }}">{{ $line->number }}</a><p class="small muted">{{ $line->operational_date }}</p></td><td data-label="Tanggal masuk">{{ \Carbon\Carbon::parse($line->operational_date)->format('d/m/Y') }}</td><td data-label="Hasil">{{ ['saleable'=>'Layak jual','reject'=>'Reject','shrink'=>'Susut'][$line->disposition] ?? $line->disposition }}</td><td class="numeric" data-label="Berat">{{ $line->quantity }} kg</td><td class="numeric" data-label="Nilai">@rupiah($line->total)</td></tr>@empty<tr><td colspan="5" class="muted">Belum ada nota final pada arsip ini.</td></tr>@endforelse
</tbody></table></div></section>
@if($crop->notes)<p class="gap">{{ $crop->notes }}</p>@endif
</x-layout>
