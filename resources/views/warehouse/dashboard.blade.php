<x-layout title="Beranda">
<section class="pos-welcome" aria-labelledby="home-title">
    <div><h1 id="home-title">Hari ini</h1><p>{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p></div>
    <span class="pos-person">{{ auth()->user()->name }}</span>
</section>
<div class="pos-home-grid">
    <div class="pos-home-main">
        <livewire:favorite-menus :compact="true"/>
        @can('reports')
        <section class="pos-money" aria-label="Ringkasan uang">
            <div class="pos-money-heading"><h2>Uang tersedia</h2><a wire:navigate href="{{ route('reports') }}" aria-label="Lihat laporan keuangan">Laporan <x-icon name="chevron"/></a></div>
            <p class="pos-money-value">{{ 'Rp '.number_format((float)$summary['cash_balance'], 0, ',', '.') }}</p>
            <p class="pos-money-help">Total uang di kas dan rekening usaha</p>
            <dl class="pos-money-today">
                @foreach(['revenue' => 'Penjualan hari ini', 'purchases' => 'Pembelian hari ini'] as $key => $label)<div><dt>{{ $label }}</dt><dd>{{ 'Rp '.number_format((float)$summary[$key], 0, ',', '.') }}</dd></div>@endforeach
            </dl>
        </section>
        <a class="pos-unpaid" wire:navigate href="{{ route('collections') }}"><span>Pembeli belum bayar</span><strong>{{ 'Rp '.number_format((float)$summary['customer_receivable'], 0, ',', '.') }}</strong><x-icon name="chevron"/></a>
        @endcan
        @cannot('reports')<p class="pos-cashier-note">Pilih menu untuk mencatat sayur masuk, pengiriman, pengembalian, atau panen.</p>@endcannot
    </div>
    <div class="pos-home-side">
        @can('reports')
        <section class="card home-chart" aria-labelledby="home-chart-title">
            <div class="app-section-heading"><h2 id="home-chart-title">Penjualan dan keuntungan</h2><span class="small muted">7 hari terakhir</span></div>
            <div class="chart-wrap"><canvas data-business-chart data-values="{{ json_encode($chart) }}" aria-label="Grafik penjualan dan keuntungan 7 hari" role="img" aria-describedby="home-chart-data"></canvas></div>
            @if(!collect($chart)->contains(fn($point) => (float)$point['revenue'] !== 0.0 || (float)$point['profit'] !== 0.0))<p class="pos-chart-note">Belum ada transaksi dalam 7 hari ini.</p>@endif
            <div class="sr-only" id="home-chart-data"><table><caption>Penjualan dan keuntungan dari pembukuan, 7 hari terakhir</caption><thead><tr><th>Tanggal</th><th>Penjualan</th><th>Keuntungan</th></tr></thead><tbody>@foreach($chart as $point)<tr><th>{{ $point['label'] }}</th><td>@rupiah($point['revenue'])</td><td>@rupiah($point['profit'])</td></tr>@endforeach</tbody></table></div>
        </section>
        @if(bccomp($summary['farmer_payable'], '0', 2) !== 0 || $unverified)
        <section class="card pos-follow-ups"><h2>Perlu diselesaikan</h2><div class="menu-list">
            @if(bccomp($summary['farmer_payable'], '0', 2) !== 0)<a wire:navigate href="{{ route('collections',['direction'=>'farmer']) }}"><span>Belum dibayar ke petani</span><strong>{{ 'Rp '.number_format((float)$summary['farmer_payable'], 0, ',', '.') }}</strong></a>@endif
            @if($unverified)<a wire:navigate href="{{ route('closings') }}"><span>Catatan harian belum diperiksa</span><strong>{{ $unverified }}</strong></a>@endif
        </div></section>
        @endif
        @endcan
        @if($drafts)<div class="pos-draft-note"><strong>{{ $drafts }} transaksi belum selesai</strong><p>Buka riwayat untuk melanjutkan:</p><ul>@foreach($draftCounts as $type => $count)<li><a wire:navigate href="{{ route('transactions.index', $type) }}">{{ config('warehouse.types.'.$type) }} ({{ $count }})</a></li>@endforeach</ul></div>@endif
        @can('manage')@if($setup['next'])<details class="pos-setup"><summary>Lengkapi data awal <x-icon name="chevron"/></summary><div><p>{{ $setup['next']['title'] }}</p><a class="text-action" wire:navigate href="{{ route('getting-started') }}">Buka persiapan</a></div></details>@endif @endcan
    </div>
</div>
<section class="card flush pos-recent"><div class="card-header"><h2>Transaksi terbaru</h2><div class="pos-history-links"><a wire:navigate href="{{ route('transactions.index','purchase') }}">Riwayat masuk</a><a wire:navigate href="{{ route('transactions.index','sale') }}">Riwayat kirim</a></div></div><x-document-table :documents="$recent->take(5)"/></section>
</x-layout>
