<x-layout title="Riwayat pasokan & panen">
<x-page-header title="Riwayat pasokan & panen" description="Otomatis dari barang masuk dan hasil panen yang sudah disimpan final.">
    <a class="btn" href="{{ route('transactions.create', 'purchase') }}"><x-icon name="plus"/> Barang masuk</a>
    <a class="btn secondary" href="{{ route('forecasts') }}">Lihat prediksi</a>
</x-page-header>
<form class="filters gap" method="GET">
    <label class="field">Petani<select name="party"><option value="">Semua petani</option>@foreach($farmers as $farmer)<option value="{{ $farmer->id }}" @selected(($filters['party']??'')==$farmer->id)>{{ $farmer->name }}</option>@endforeach</select></label>
    <label class="field">Sayur<select name="product"><option value="">Semua sayur</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(($filters['product']??'')==$product->id)>{{ $product->name }}</option>@endforeach</select></label>
    <button class="btn secondary">Tampilkan</button>
</form>
<section class="card flush gap"><div class="card-header"><div><h2>Barang masuk per petani</h2><p class="small muted">Buka rekap untuk melihat berat dan nilai barang masuk pada setiap tanggal.</p></div></div>
<div class="table-wrap"><table class="responsive-table"><thead><tr><th>Petani / sayur</th><th>Terakhir masuk</th><th class="numeric">Total hasil</th><th class="numeric">Nilai hasil</th><th>Status / rekap</th></tr></thead><tbody>
@forelse($harvests as $harvest)<tr><td><strong>{{ $harvest->party->name }}</strong><p class="small muted">{{ $harvest->product->name }} · #{{ $harvest->id }}</p></td>
<td data-label="Terakhir masuk">{{ \Carbon\Carbon::parse($harvest->last_received_on)->format('d/m/Y') }}</td><td class="numeric" data-label="Total hasil">{{ number_format((float)$harvest->quantity,3,',','.') }} kg</td><td class="numeric" data-label="Nilai hasil">@rupiah($harvest->value)</td>
<td data-label="Status / rekap"><span class="badge neutral">{{ $harvest->status==='finished'?'Panen selesai':($harvest->status==='failed'?'Panen gagal':'Panen berjalan') }}</span><p class="small gap"><a class="positive" href="{{ route('crops.show',$harvest) }}">Lihat rekap panen</a></p></td></tr>
@empty<tr><td colspan="5"><x-empty title="Belum ada rangkaian panen" description="Rekap terbentuk otomatis dari tanggal barang masuk. Nota lama tetap tersimpan pada ringkasan di bawah."/></td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $harvests->links() }}</div></section>
<section class="card flush gap"><div class="table-wrap"><table class="responsive-table"><thead><tr><th>Asal barang</th><th>Sayur</th><th class="numeric">Total diterima</th><th class="numeric">Layak jual</th><th>Nota / terakhir masuk</th></tr></thead><tbody>
@forelse($receipts as $receipt)
    <tr><td>@if($receipt->party_id)<a class="positive" href="{{ route('parties.show',$receipt->party_id) }}"><strong>{{ $receipt->farmer }}</strong></a>@else<strong>Panen sendiri</strong>@endif</td>
    <td data-label="Sayur">{{ $receipt->product }}</td>
    <td class="numeric" data-label="Total diterima">{{ number_format((float)$receipt->quantity,3,',','.') }} kg</td>
    <td class="numeric" data-label="Layak jual">{{ number_format((float)$receipt->saleable_kg,3,',','.') }} kg</td>
    <td data-label="Nota / terakhir masuk">{{ $receipt->receipt_count }} nota<p class="small muted">{{ \Carbon\Carbon::parse($receipt->last_received_on)->format('d/m/Y') }}</p><a class="positive small" href="{{ route('transactions.index', ['type'=>$receipt->type, 'party_id'=>$receipt->party_id, 'from'=>'2000-01-01', 'to'=>today()->toDateString()]) }}">Riwayat {{ $receipt->type==='harvest'?'panen':'petani' }}</a></td></tr>
@empty<tr><td colspan="5"><x-empty title="Belum ada hasil masuk" description="Catat barang masuk seperti biasa. Riwayat hasil terkumpul otomatis setelah nota disimpan final."/></td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $receipts->links() }}</div></section>
</x-layout>
