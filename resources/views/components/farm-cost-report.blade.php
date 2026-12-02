@props(['rows'])
<div class="table-wrap">
    <table class="report-table responsive-table">
        <thead><tr><th>Ladang</th><th>Rincian kategori</th><th>Biaya ladang periode</th><th>Dipakai untuk panen</th><th>Sisa biaya ladang</th></tr></thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td data-label="Ladang"><strong>{{ $row[0] }}</strong></td>
                    <td data-label="Rincian kategori">@if($row[1])@foreach(explode('; ', $row[1]) as $category)<div>{{ $category }}</div>@endforeach @else Belum ada biaya pada periode ini @endif</td>
                    <td data-label="Biaya ladang periode" class="numeric">Rp {{ number_format((float)$row[2],2,',','.') }}</td>
                    <td data-label="Dipakai untuk panen" class="numeric">Rp {{ number_format((float)$row[4],2,',','.') }}</td>
                    <td data-label="Sisa biaya ladang" class="numeric"><strong>Rp {{ number_format((float)$row[10],2,',','.') }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="muted small" style="padding: 16px 24px">Sisa biaya adalah posisi akhir tanggal terpilih. Rincian panen dan penjualan asal ladang tersedia pada unduhan Excel.</p>
