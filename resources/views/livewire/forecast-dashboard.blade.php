<div class="forecast-dashboard stack" wire:poll.30s.visible>
    <div class="forecast-status" role="status">
        <div><strong>Perhitungan otomatis setiap 5 menit</strong>
        <p class="small muted">@if($run)Hasil terakhir {{ $run->finished_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.@else Belum ada hasil prediksi. Perhitungan pertama berjalan melalui jadwal otomatis.@endif Halaman ini memperbarui hasil saat terbuka.</p></div>
        <button class="btn secondary small" wire:click="refreshForecast" wire:loading.attr="disabled"><span wire:loading.remove wire:target="refreshForecast">Hitung sekarang</span><span wire:loading wire:target="refreshForecast">Menghitung…</span></button>
    </div>
    @if(session('success'))<p class="alert" role="status">{{ session('success') }}</p>@endif
    @if($latestRun && $latestRun->status !== 'completed')<p class="alert" role="status">Perhitungan terbaru {{ ['running'=>'sedang berjalan','failed'=>'gagal','superseded'=>'menunggu data stabil'][$latestRun->status] ?? $latestRun->status }}. {{ $latestRun->message }}</p>@endif
    @if($run && $run->finished_at->lt(today()))<p class="alert error" role="status">Hasil di bawah berasal dari hari sebelumnya. Periksa jadwal otomatis atau gunakan Hitung sekarang.</p>@endif
    <div class="filters">
        <label class="field">Perkiraan ke depan<select wire:model.live="horizon">@foreach(config('forecasting.horizons') as $days)<option value="{{ $days }}">{{ $days }} hari</option>@endforeach</select></label>
        <label class="field">Harga yang dilihat<select wire:model.live="side"><option value="sell">Jual gudang</option><option value="buy">Beli petani</option></select></label>
        <label class="field">Sayur / kualitas<select wire:model.live="grade"><option value="">Semua sayur</option>@foreach($grades as $choice)<option value="{{ $choice->id }}">{{ $choice->label }}</option>@endforeach</select></label>
    </div>
    <section class="card flush">
        <div class="card-header"><div><h2>Potensi perubahan harga</h2><p class="small muted">Diurutkan dari perubahan terbesar. Arah adalah hasil model; tingkat keyakinan belum dinyatakan sebagai probabilitas.</p></div></div>
        <div class="table-wrap"><table class="responsive-table forecast-table"><thead><tr><th>Sayur / kualitas</th><th class="numeric">Harga terakhir / kg</th><th class="numeric">Perkiraan / kg</th><th>Arah / status</th><th>Bukti & acuan</th></tr></thead><tbody>
        @forelse($rows as $row)
            @php($labels=['insufficient'=>'Data belum cukup','stale'=>'Harga sudah lama','limited'=>'Belum cukup teruji','ready'=>'Pengujian tersedia'])
            <tr wire:key="forecast-{{ $row->id }}"><td><strong>{{ $row->product }}</strong><p class="small muted">{{ $row->grade_name }}</p><p class="small muted">{{ $row->observation_days }} hari bertransaksi</p></td>
            <td class="numeric" data-label="Harga terakhir">@if($row->current_price!==null)@rupiah($row->current_price)@else — @endif<p class="small muted">{{ $row->details['last_observed_on']??'Belum ada transaksi' }}</p></td>
            <td class="numeric" data-label="Perkiraan">@if($row->predicted_price!==null)<strong>@rupiah($row->predicted_price)</strong>@if($row->lower_price!==null)<p class="small muted">Rentang @rupiah($row->lower_price)<br>sampai @rupiah($row->upper_price)</p>@else<p class="small muted">Rentang belum teruji</p>@endif @else<span class="muted">Belum tersedia</span>@endif</td>
            <td data-label="Arah / status">@if($row->change_pct!==null)<span class="badge {{ (float)$row->change_pct>0 ? 'success' : 'neutral' }}">{{ (float)$row->change_pct>0 ? 'Naik' : ((float)$row->change_pct<0 ? 'Turun' : 'Tetap') }} {{ number_format(abs((float)$row->change_pct),1,',','.') }}%</span>@endif<p class="small muted">{{ $labels[$row->status]??$row->status }}</p><p class="small muted">Target {{ $row->details['target_on'] }}</p></td>
            <td data-label="Bukti & acuan"><details><summary>Alasan & hasil uji</summary><ul class="forecast-reasons">@foreach($row->details['reason']??[] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                @if($row->mae!==null)<p class="small">Rata-rata selisih prediksi: @rupiah($row->mae)/kg dari {{ $row->backtest_count }} pengujian. Pembanding harga terakhir: @rupiah($row->baseline_mae)/kg.</p>@else<p class="small muted">Riwayat belum cukup untuk menguji horizon ini. Gunakan sebagai perkiraan awal.</p>@endif
                <p class="small muted">{{ $row->details['interval_note'] }}</p>
                @if(isset($row->details['flow']['incoming_kg']))<p class="small">30 hari: masuk {{ number_format($row->details['flow']['incoming_kg'],1,',','.') }} kg, terjual {{ number_format($row->details['flow']['sold_kg'],1,',','.') }} kg, rugi {{ number_format($row->details['flow']['loss_kg'],1,',','.') }} kg.</p>@endif
            </details></td></tr>
        @empty<tr><td colspan="5"><x-empty title="Belum ada hasil prediksi" description="Catat transaksi final, lalu tunggu jadwal otomatis atau pilih Hitung sekarang. Riwayat yang masih sedikit akan ditandai dengan jelas."/></td></tr>@endforelse
        </tbody></table></div>
    </section>
    <section class="card flush">
        <div class="card-header"><div><h2>Aktivitas, panen & stok nyata</h2><p class="small muted">Barang masuk, penjualan, dan susut selama 30 hari terakhir. Stok adalah sisa saat ini.</p></div></div>
        <div class="table-wrap"><table class="responsive-table"><thead><tr><th>Sayur</th><th class="numeric">Masuk</th><th class="numeric">Terjual</th><th class="numeric">Susut / rusak</th><th class="numeric">Stok saat ini</th></tr></thead><tbody>
        @forelse($activity as $item)<tr><td><a class="positive" href="{{ route('crops.index',['product'=>$item['product_id']]) }}">{{ $productNames[$item['product_id']]??'Sayur' }}</a>
            @if(($item['harvest']['active_count']??0)>0)<p class="small muted">{{ $item['harvest']['farmer_count'] }} petani · rata-rata panen ke-{{ number_format($item['harvest']['mean_pick'],1,',','.') }}</p>@endif
            @if(($item['harvest']['pick_change_pct']??null)!==null)<p class="small muted">Hasil petik terakhir {{ $item['harvest']['pick_change_pct']>0?'+':'' }}{{ number_format($item['harvest']['pick_change_pct'],1,',','.') }}% dari sebelumnya.</p>@endif
        </td>
            <td class="numeric" data-label="Masuk">{{ number_format((float)($item['incoming_kg']??0),3,',','.') }} kg @if(($item['harvest_kg']??0)>0)<p class="small muted">Termasuk panen sendiri {{ number_format($item['harvest_kg'],3,',','.') }} kg</p>@endif</td>
            <td class="numeric" data-label="Terjual">{{ number_format((float)($item['sold_kg']??0),3,',','.') }} kg</td>
            <td class="numeric" data-label="Susut / rusak">{{ number_format((float)($item['loss_kg']??0),3,',','.') }} kg</td>
            <td class="numeric" data-label="Stok saat ini"><strong>{{ number_format((float)$item['stock_kg'],3,',','.') }} kg</strong></td></tr>
        @empty<tr><td colspan="5"><x-empty title="Belum ada aktivitas barang" description="Ringkasan terisi otomatis dari transaksi gudang yang sudah final."/></td></tr>@endforelse
        </tbody></table></div>
    </section>
    <details class="card"><summary>Cara membaca prediksi</summary>
        <p class="small gap">Harga dihitung dari transaksi final yang belum dibalik. Sistem membandingkan harga terakhir, rata-rata, tren, dan pola tahun sebelumnya melalui pengujian riwayat.</p>
        <p class="small gap">Jika riwayat belum cukup, perkiraan ditandai belum tersedia. Jumlah panen mendatang belum dapat dipastikan dari catatan gudang; tabel aktivitas menampilkan barang yang benar-benar sudah diterima.</p>
        <p class="small gap">Nomor panen, perubahan hasil petik, arus barang, dan susut disimpan dari catatan gudang. Model Acuan harian gabungan memerlukan sedikitnya 60 sasaran dengan harga aktual pembanding dan pengujian maju yang cukup sebelum dapat dipilih. Sampai saat itu, acuan tidak diberi bobot harga buatan.</p>
    </details>
</div>
