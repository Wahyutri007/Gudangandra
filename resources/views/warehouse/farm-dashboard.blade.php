<x-layout title="Dashboard ladang">
    <x-page-header title="Dashboard ladang" description="Pengeluaran, hasil panen, dan keuntungan dari satu ladang atau seluruh ladang.">
        <div class="row no-print"><a class="btn secondary" href="{{ route('reports.export',['format'=>'xlsx','mode'=>'farms','from'=>$filters['from'],'to'=>$filters['to'],'farm_id'=>$filters['farm_id']??null,'farm_period_id'=>$filters['farm_period_id']??null]) }}">Unduh laporan</a><button type="button" class="btn secondary" onclick="window.print()"><x-icon name="print"/> Cetak</button>@can('manage')<a class="btn" href="{{ route('master.index','farms') }}">Data & tanaman ladang</a>@endcan</div>
    </x-page-header>
    <form method="GET" class="card farm-dashboard-filters no-print">
        <label class="field">Ladang<select name="farm_id" aria-label="Filter ladang" onchange="if(this.form.elements.farm_period_id) this.form.elements.farm_period_id.value=''"><option value="">Seluruh ladang</option>@foreach($farms as $farm)<option value="{{ $farm->id }}" @selected(($filters['farm_id']??null)==$farm->id)>{{ $farm->name }}{{ $farm->active?'':' (nonaktif)' }}</option>@endforeach</select></label>
        <label class="field">Periode tanam<select name="farm_period_id" aria-label="Filter periode tanam" onchange="if(this.selectedOptions[0].dataset.start){this.form.elements.from.value=this.selectedOptions[0].dataset.start;this.form.elements.to.value='{{ today()->toDateString() }}';}"><option value="">Seluruh periode</option>@foreach($periods as $period)<option value="{{ $period->id }}" data-start="{{ $period->started_on }}" @selected(($filters['farm_period_id']??null)==$period->id)>{{ $period->farm }} · Periode {{ $period->number }}{{ $period->ended_on?' · Selesai':' · Berjalan' }}</option>@endforeach</select></label>
        <label class="field">Dari tanggal<input type="date" name="from" value="{{ $filters['from'] }}" required></label>
        <label class="field">Sampai tanggal<input type="date" name="to" value="{{ $filters['to'] }}" required></label>
        <button class="btn">Tampilkan</button>
    </form>
    @php($selectedFarmPeriod=($periods??collect())->firstWhere('id',(int)($filters['farm_period_id']??0)))
    @if($selectedFarmPeriod)<div class="alert gap"><strong>{{ $selectedFarmPeriod->farm }} · Periode {{ $selectedFarmPeriod->number }}</strong><p>{{ \Carbon\Carbon::parse($selectedFarmPeriod->started_on)->format('d/m/Y') }} – {{ $selectedFarmPeriod->ended_on?\Carbon\Carbon::parse($selectedFarmPeriod->ended_on)->format('d/m/Y'):'sekarang' }} · {{ $selectedFarmPeriod->days }} hari</p><p class="small">{{ $selectedFarmPeriod->plants }}</p></div>@endif
    <p class="muted small gap">{{ \Carbon\Carbon::parse($filters['from'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($filters['to'])->format('d/m/Y') }} · {{ ($filters['farm_id']??null) ? $farms->firstWhere('id',$filters['farm_id'])?->name : 'Seluruh ladang' }} · Transaksi yang sudah tersimpan final, termasuk koreksi.</p>
    <div class="summary-grid gap">
        <x-stat label="Pengeluaran ladang" :value="'Rp '.number_format((float)$totals['production'],2,',','.')" note="Kebutuhan yang dicatat pada periode ini" icon="wallet"/>
        <x-stat label="Hasil panen layak jual" :value="number_format((float)$totals['harvest'],3,',','.').' kg'" note="Hasil yang masuk ke stok gudang" icon="box"/>
        <x-stat label="Penjualan asal ladang" :value="'Rp '.number_format((float)$totals['revenue'],2,',','.')" note="Setelah retur dan potongan penjualan" icon="out"/>
        <x-stat label="Laba / rugi sebelum gaji bersama" :value="'Rp '.number_format((float)$totals['profit'],2,',','.')" :negative="bccomp($totals['profit'],'0',2)<0" note="Penjualan − modal terjual − kerugian stok" icon="chart"/>
    </div>
    <section class="card gap farm-result-summary">
        <div><h2>Ringkasan {{ empty($filters['farm_id'])?'seluruh ladang':'ladang terpilih' }}</h2><p class="small muted">Biaya yang belum dipanen atau stok yang belum terjual tetap menjadi aset. Nilai panen masuk gudang merupakan pemindahan biaya, bukan pendapatan penjualan.</p></div>
        <dl>
            <div><dt>Selisih penjualan − pengeluaran ladang</dt><dd @class(['negative'=>bccomp($totals['difference'],'0',2)<0])>@rupiah($totals['difference'])</dd></div>
            <div><dt>Sisa biaya belum dipakai untuk panen</dt><dd>@rupiah($totals['wip'])</dd></div>
            <div><dt>Gaji bersama periode ini</dt><dd>@rupiah($shared_wages)</dd></div>
            @if($after_wages!==null)<div class="farm-net"><dt>Hasil seluruh ladang setelah gaji bersama</dt><dd @class(['negative'=>bccomp($after_wages,'0',2)<0,'positive'=>bccomp($after_wages,'0',2)>=0])>@rupiah($after_wages)</dd></div>@endif
        </dl>
        <p class="small muted">Gaji bersama hanya mencakup catatan lama sebelum pemisahan penanggung biaya. Gaji baru yang ditanggung gudang masuk laporan gudang. Gaji yang ditanggung ladang sudah masuk biaya produksi dan tidak dikurangkan lagi. Biaya operasional selain gaji belum dikurangkan. Pada satu ladang, gaji bersama ditampilkan sebagai informasi dan tidak dibagi secara otomatis.</p>
    </section>
    <section class="card flush gap" id="periode">
        <div class="card-header"><h2>Riwayat periode tanam</h2><span class="small muted">Tanaman, tanggal, dan lama setiap periode tetap tersimpan.</span></div>
        @if($periods->isEmpty())<x-empty title="Periode tanam belum diisi" description="Pilih tanaman dan tanggal mulai melalui Data ladang."/>
        @else<div class="table-wrap"><table class="responsive-table report-table farm-period-history"><thead><tr><th>Ladang / periode</th><th>Tanaman</th><th>Mulai – selesai</th><th>Lama periode</th><th>Status / laporan</th></tr></thead><tbody>
            @foreach($periods as $period)<tr><td data-label="Ladang / periode"><strong>{{ $period->farm }}</strong><p class="small muted">Periode {{ $period->number }}</p></td><td data-label="Tanaman">{{ $period->plants ?: 'Catatan tanaman lama belum diisi' }}</td><td data-label="Mulai – selesai">{{ \Carbon\Carbon::parse($period->started_on)->format('d/m/Y') }} – {{ $period->ended_on?\Carbon\Carbon::parse($period->ended_on)->format('d/m/Y'):'sekarang' }}</td><td data-label="Lama periode">{{ $period->days }} hari</td><td data-label="Status / laporan"><span class="badge {{ $period->ended_on?'neutral':'' }}">{{ $period->ended_on?'Selesai':'Berjalan' }}</span><a class="btn secondary small" href="{{ route('farms.dashboard',['farm_period_id'=>$period->id]) }}">Lihat periode {{ $period->number }}</a></td></tr>@endforeach
        </tbody></table></div>@endif
    </section>
    <section class="card gap">
        <div class="section-title"><div><h2>Perbandingan per ladang</h2><p class="small muted">Pengeluaran dan penjualan pada rentang tanggal yang sama.</p></div></div>
        @php($maximum=max(1,...array_map(fn($row)=>max(abs((float)$row['production']),abs((float)$row['revenue'])),$rows)))
        <div class="farm-comparison">
            @forelse($rows as $row)<div class="farm-comparison-row"><div><strong>{{ $row['farm'] }}</strong><p class="small muted">{{ $row['plants'] ?: 'Tanaman belum diisi' }}</p></div><div class="farm-comparison-bars">
                <div><span>Pengeluaran</span><meter min="0" max="{{ $maximum }}" value="{{ abs((float)$row['production']) }}" aria-label="Pengeluaran {{ $row['farm'] }}"></meter><strong>@rupiah($row['production'])</strong></div>
                <div><span>Penjualan</span><meter class="farm-revenue-meter" min="0" max="{{ $maximum }}" value="{{ abs((float)$row['revenue']) }}" aria-label="Penjualan {{ $row['farm'] }}"></meter><strong>@rupiah($row['revenue'])</strong></div>
            </div></div>@empty<x-empty title="Belum ada ladang" description="Tambahkan ladang agar biaya dan hasil panen dapat dibandingkan."/>@endforelse
        </div>
    </section>
    <section class="card flush gap">
        <div class="card-header"><h2>Laporan per ladang</h2><span class="small muted">Klik nama ladang untuk melihat satu ladang</span></div>
        @if(count($rows))<div class="table-wrap"><table class="responsive-table report-table farm-financial-table"><thead><tr><th>Ladang / tanaman</th><th>Pengeluaran</th><th>Panen layak jual</th><th>Penjualan</th><th>Selisih penjualan − pengeluaran</th><th>Laba / rugi sebelum gaji bersama</th></tr></thead><tbody>
            @foreach($rows as $row)<tr>
                <td data-label="Ladang / tanaman"><a class="positive" href="{{ route('farms.dashboard',['farm_id'=>$row['farm_id'],'farm_period_id'=>$filters['farm_period_id']??null,'from'=>$filters['from'],'to'=>$filters['to']]) }}"><strong>{{ $row['farm'] }}</strong></a><p class="small muted">{{ $row['plants'] ?: 'Tanaman belum diisi' }}</p><details class="small gap"><summary>Rincian biaya & modal</summary><p>{{ $row['categories'] ?: 'Belum ada pengeluaran pada periode ini.' }}</p><p>Biaya panen masuk stok: @rupiah($row['transferred'])</p><p>Modal terjual: @rupiah($row['cogs'])</p><p>Kerugian stok: @rupiah($row['loss'])</p><p>Sisa biaya belum dipanen: @rupiah($row['wip'])</p></details></td>
                <td data-label="Pengeluaran">@rupiah($row['production'])</td><td data-label="Panen layak jual">{{ number_format((float)$row['harvest'],3,',','.') }} kg</td><td data-label="Penjualan">@rupiah($row['revenue'])</td><td data-label="Selisih penjualan − pengeluaran" @class(['negative'=>bccomp($row['difference'],'0',2)<0])>@rupiah($row['difference'])</td><td data-label="Laba / rugi sebelum gaji bersama" @class(['negative'=>bccomp($row['profit'],'0',2)<0,'positive'=>bccomp($row['profit'],'0',2)>=0])><strong>@rupiah($row['profit'])</strong></td>
            </tr>@endforeach
            <tr class="farm-total-row"><td data-label="Jumlah"><strong>Total pilihan</strong></td><td data-label="Pengeluaran">@rupiah($totals['production'])</td><td data-label="Panen">{{ number_format((float)$totals['harvest'],3,',','.') }} kg</td><td data-label="Penjualan">@rupiah($totals['revenue'])</td><td data-label="Selisih">@rupiah($totals['difference'])</td><td data-label="Laba / rugi">@rupiah($totals['profit'])</td></tr>
        </tbody></table></div>@else<x-empty/>@endif
    </section>
    <section class="card flush gap" id="panen">
        <div class="card-header"><div><h2>Rincian hasil panen</h2><p class="small muted">Hasil panen mengikuti pilihan ladang, periode, dan tanggal di atas.</p></div><a class="btn secondary small no-print" href="{{ route('transactions.create','harvest') }}">Catat panen</a></div>
        @if($harvests->isEmpty())<x-empty title="Belum ada panen pada pilihan ini" description="Ubah tanggal atau ladang untuk melihat catatan lainnya."/>@else<div class="table-wrap"><table class="responsive-table report-table"><thead><tr><th>Tanggal / nota</th><th>Ladang</th><th>Sayur</th><th>Layak jual</th><th>Reject / susut</th><th>Biaya masuk stok & reject</th></tr></thead><tbody>
            @foreach($harvests as $harvest)<tr><td data-label="Tanggal / nota"><a class="positive" href="{{ route('documents.show',$harvest->id) }}">{{ \Carbon\Carbon::parse($harvest->operational_date)->format('d/m/Y') }}</a><p class="small muted">{{ $harvest->number }}{{ $harvest->type==='reversal'?' · Koreksi':'' }}</p></td><td data-label="Ladang">{{ $harvest->farm }}@if($harvest->period_number)<p class="small muted">Periode {{ $harvest->period_number }}</p>@endif</td><td data-label="Sayur">{{ $harvest->product }}</td><td data-label="Layak jual">{{ number_format((float)$harvest->quantity,3,',','.') }} kg</td><td data-label="Reject / susut">{{ number_format((float)$harvest->rejected,3,',','.') }} kg</td><td data-label="Biaya panen">@rupiah($harvest->cost)</td></tr>@endforeach
        </tbody></table></div>@endif<div class="pagination no-print">{{ $harvests->fragment('panen')->links() }}</div>
    </section>
    <section class="card flush gap" id="pengeluaran">
        <div class="card-header"><h2>Rincian pengeluaran ladang</h2><a class="btn secondary small no-print" href="{{ route('transactions.create','farm_expense') }}">Catat biaya</a></div>
        @if($expenses->isEmpty())<x-empty title="Belum ada pengeluaran pada pilihan ini"/>@else<div class="table-wrap"><table class="responsive-table report-table"><thead><tr><th>Tanggal / nota</th><th>Ladang</th><th>Kategori / catatan</th><th>Pengeluaran</th></tr></thead><tbody>
            @foreach($expenses as $expense)<tr><td data-label="Tanggal / nota"><a class="positive" href="{{ route('documents.show',$expense->id) }}">{{ \Carbon\Carbon::parse($expense->operational_date)->format('d/m/Y') }}</a><p class="small muted">{{ $expense->number }}{{ $expense->type==='reversal'?' · Koreksi':'' }}</p></td><td data-label="Ladang">{{ $expense->farm }}</td><td data-label="Kategori / catatan">{{ $expense->category }}<p class="small muted">{{ $expense->notes }}</p></td><td data-label="Pengeluaran">@rupiah($expense->amount)</td></tr>@endforeach
        </tbody></table></div>@endif<div class="pagination no-print">{{ $expenses->fragment('pengeluaran')->links() }}</div>
    </section>
</x-layout>
