<x-layout title="Laporan">
@php
    $isPayroll=in_array($mode,['payroll_warehouse','payroll_farm']);
    $isFarm=in_array($mode,['farms','harvests','payroll_farm']);
    $title=match($mode){'farms'=>'Biaya & hasil ladang','harvests'=>'Panen ladang','operations'=>'Biaya operasional gudang','payroll_warehouse'=>'Gaji gudang','payroll_farm'=>'Gaji ladang',default=>'Laporan gudang'};
    $dates=request()->only('period','day','month','year','from','to');
    if(!$dates) $dates=['period'=>'day','day'=>$f['from']];
    $tabs=$isFarm?['farms'=>'Biaya & hasil','harvests'=>'Panen','payroll_farm'=>'Gaji ladang']:['financial'=>'Ringkasan','operations'=>'Biaya gudang','transactions'=>'Nota','stock'=>'Stok','items'=>'Rincian sayur','loss'=>'Kerugian','payroll_warehouse'=>'Gaji gudang'];
@endphp
<x-page-header :title="$title">
    <div class="row no-print"><a class="btn secondary" aria-label="Unduh Excel" href="{{ route('reports.export',['format'=>'xlsx']+request()->except('page')) }}"><x-icon name="download"/>Excel</a><a class="btn secondary" aria-label="Cetak laporan" href="{{ route('reports.export',['format'=>'pdf','print'=>1]+request()->except('page','print','format')) }}" target="_blank" rel="noopener"><x-icon name="print"/>Cetak</a></div>
</x-page-header>
<nav class="report-groups no-print" aria-label="Bagian laporan"><a @class(['active'=>!$isFarm]) href="{{ route('reports',['mode'=>'financial']+$dates) }}"><x-icon name="box"/>Gudang</a><a @class(['active'=>$isFarm]) href="{{ route('reports',['mode'=>'farms']+$dates) }}"><x-icon name="leaf"/>Ladang sendiri</a></nav>
<nav class="tabs no-print" aria-label="Jenis laporan">@foreach($tabs as $key=>$label)<a @class(['tab','active'=>$mode===$key]) href="{{ route('reports',['mode'=>$key]+request()->except('mode','page')) }}" @if($mode===$key) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
<x-report-filters :f="$f" :mode="$mode"/>
<div class="report-period-caption"><strong>{{ $f['period']==='day'?\Carbon\Carbon::parse($f['from'])->translatedFormat('l, d F Y'):($f['period']==='month'?\Carbon\Carbon::parse($f['from'])->translatedFormat('F Y'):\Carbon\Carbon::parse($f['from'])->format('d/m/Y').' – '.\Carbon\Carbon::parse($f['to'])->format('d/m/Y')) }}</strong><span class="muted small">{{ $isFarm?'Ladang sendiri':'Gudang' }}</span></div>
@if(config('warehouse.simulation'))<p class="print-only"><strong>SIMULASI — Payakumbuh. Data buatan, bukan catatan usaha nyata.</strong></p>@endif
@if($isPayroll)
<div class="summary-grid report-summary"><x-stat label="Gaji dicatat" :value="'Rp '.number_format((float)$payrollSummary['accrued'],0,',','.')" note="Dalam periode terpilih" icon="wallet"/><x-stat label="Gaji dibayar" :value="'Rp '.number_format((float)$payrollSummary['paid'],0,',','.')" note="Langsung dan pengambilan gaji tersimpan" icon="out"/><x-stat label="Belum diambil" :value="'Rp '.number_format((float)$payrollSummary['due'],0,',','.')" :note="'Hak karyawan sampai '.\Carbon\Carbon::parse($f['to'])->format('d/m/Y')" icon="users"/></div>
<p class="small muted gap">{{ $mode==='payroll_warehouse'?'Termasuk gaji pekerja ladang yang ditanggung gudang.':'Hanya gaji yang ditanggung ladang sendiri.' }} Uang pembayaran tetap dari gudang.</p>
@elseif($mode==='operations')
<div class="card report-operating-total"><div><span class="muted small">Total biaya gudang</span><h2>@rupiah($operatingTotal)</h2></div><p class="muted small">Termasuk gaji yang ditanggung gudang.</p></div>
@elseif(!$isFarm)
<div class="summary-grid"><x-stat label="Penjualan bersih" :value="'Rp '.number_format((float)$summary['revenue'],2,',','.')" note="Setelah retur dan koreksi" icon="out"/><x-stat label="Modal sayur terjual" :value="'Rp '.number_format((float)$summary['cogs'],2,',','.')" note="Harga beli sayur yang sudah terjual" icon="box"/><x-stat label="Kerugian stok" :value="'Rp '.number_format((float)$summary['loss'],2,',','.')" note="Sayur rusak atau tidak bisa dijual" icon="chart"/><x-stat :label="$f['product_grade_id']?'Kontribusi produk':'Laba bersih'" :value="'Rp '.number_format((float)$summary['net_profit'],2,',','.')" note="Setelah modal, kerugian, dan biaya" icon="wallet" :negative="bccomp($summary['net_profit'],'0',2)<0"/></div>
@endif
@if($mode==='farms')<p class="small muted gap">Biaya kebutuhan dan gaji yang ditanggung ladang dicatat per ladang. Gaji yang ditanggung gudang masuk biaya operasional gudang.</p>@endif
<div class="print-only"><h2>{{ \Illuminate\Support\Facades\DB::table('settings')->where('key','warehouse_name')->value('value') }}</h2><p>{{ $f['from'] }} s.d. {{ $f['to'] }} · Dicetak {{ now()->format('d/m/Y H:i') }} WIB</p></div>
<section class="card flush report-results">
    <div class="card-header"><h2>{{ $mode==='financial'?'Ringkasan keuangan':($mode==='farms'?'Rekap per ladang':'Rincian laporan') }}</h2><span class="muted small">{{ $rows->total() }} baris</span></div>
    @if($rows->isEmpty())<x-empty title="Belum ada catatan pada periode ini" description="Pilih tanggal atau bulan lainnya untuk memeriksa laporan."/>
    @elseif($mode==='farms')<x-farm-cost-report :rows="$rows"/>
    @elseif($isPayroll)<x-payroll-report :rows="$rows" :head="$head"/>
    @else<div class="table-wrap"><table class="report-table responsive-table"><thead><tr>@foreach($head as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>@foreach($rows as $row)<tr>@foreach($row as $value)@php($money=str_contains($head[$loop->index]??'','(Rp)'))<td data-label="{{ $head[$loop->index]??'' }}" @class(['numeric'=>$money])>@if($money && is_numeric($value))@rupiah($value)@else{{ $value??'—' }}@endif</td>@endforeach</tr>@endforeach</tbody></table></div>@endif
    <div class="pagination no-print">{{ $rows->links() }}</div>
</section>
<details class="entry-disclosure report-explanation"><summary>Tentang perhitungan</summary><p class="muted small">{{ $isPayroll?'Gaji dicatat mengikuti periode; saldo belum diambil sampai tanggal akhir. Catatan lama ditandai sebelum pemisahan.':($mode==='financial'?'Laba mengikuti periode. Saldo uang, stok, utang dan piutang adalah posisi akhir tanggal terpilih. Uang tersedia tetap satu sumber.':($mode==='operations'?'Gaji dihitung saat dicatat, termasuk yang belum diambil. Catatan final dan koreksi mengikuti tanggalnya. Draft tidak dihitung sebagai biaya.':'Catatan final dan koreksi mengikuti tanggalnya. Draft tidak dihitung sebagai biaya atau laba.')) }}</p></details>
</x-layout>
