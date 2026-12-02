@props(['day', 'compact' => false])
@php
    $hasOpening = $day['rows']->contains(fn($row) => bccomp($row->opening_quantity,'0',3)!==0);
    $hasOther = $day['rows']->contains(fn($row) => bccomp($row->other_quantity,'0',3)!==0);
@endphp
<section @class(['card stock-day gap', 'stock-day-full' => !$compact]) aria-label="Sisa gudang harian">
    <div class="section-title">
        <div>
            <h2>{{ $compact ? 'Sisa gudang hari ini' : 'Perbandingan sayur harian' }}</h2>
            @unless($compact)<p class="small muted">Posisi {{ \Carbon\Carbon::parse($day['date'])->format('d/m/Y') }} · transaksi yang sudah final.</p>@endunless
        </div>
        @if($compact)<a class="btn secondary small" href="{{ route('inventory') }}" aria-label="Lihat sisa per sayur">Rincian</a>@endif
        @unless($compact)<span class="stock-position-date"><x-icon name="calendar"/>{{ \Carbon\Carbon::parse($day['date'])->translatedFormat('d M Y') }}</span>@endunless
    </div>
    <dl class="stock-day-metrics">
        @foreach(['received_quantity' => 'Masuk', 'sold_quantity' => 'Terjual', 'lost_quantity' => 'Dicatat rugi', 'remaining_quantity' => 'Sisa gudang'] as $key => $label)
            <div @class(['stock-metric-remaining' => $key === 'remaining_quantity'])>
                <dt class="small muted">{{ $label }}</dt>
                <dd @class(['positive' => $key === 'remaining_quantity'])>
                    @if($compact)
                        {{ number_format((float)$day['totals'][$key], 3, ',', '.') }} kg
                    @else
                        {{ number_format((float)$day['totals'][$key], 3, ',', '.') }} <span class="stock-unit">kg</span>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    @unless($compact)<details class="stock-calculation"><summary>Cara menghitung sisa gudang</summary>
        <p class="small muted">Sisa awal {{ number_format((float)$day['totals']['opening_quantity'], 3, ',', '.') }} kg + masuk − terjual − rugi + retur/koreksi {{ number_format((float)$day['totals']['other_quantity'], 3, ',', '.') }} kg = sisa gudang.</p>
        <p class="small muted">Ringkasan harian memakai tanggal Sampai pada filter di atas.</p></details>
    <div class="total-row gap stock-remaining-value"><span>Modal sayur yang masih tersisa</span><strong>@rupiah($day['totals']['remaining_value'])</strong></div>
    @if(bccomp($day['totals']['loss_value'], '0', 2) !== 0)<div class="total-row"><span>Kerugian stok tanggal ini</span><strong class="negative">@rupiah($day['totals']['loss_value'])</strong></div>@endif
    <p class="small muted gap">Sisa masih bisa dijual besok. Catat rugi hanya untuk sayur yang akhirnya tidak bisa dijual; nilainya dihitung dari modal stok.</p>
    @endunless
    @unless($compact)
        @if($day['rows']->isEmpty())
            <x-empty title="Tidak ada stok yang sesuai filter" description="Ubah tanggal atau reset filter untuk melihat data lainnya.">
                <a class="btn secondary" href="{{ route('inventory') }}">Reset filter</a>
            </x-empty>
        @else
            <div class="table-wrap gap"><table class="responsive-table stock-day-table">
                <caption class="sr-only">Perbandingan masuk, terjual, kerugian, dan sisa setiap sayur</caption>
                <thead><tr><th>Sayur / kualitas</th>@if($hasOpening)<th class="numeric">Sisa awal</th>@endif<th class="numeric">Masuk</th><th class="numeric">Terjual</th><th class="numeric">Rugi</th>@if($hasOther)<th class="numeric">Retur / koreksi</th>@endif<th class="numeric">Sisa gudang</th><th class="numeric">Nilai stok tersisa</th><th>Tindakan</th></tr></thead>
                <tbody>@foreach($day['rows'] as $row)
                    <tr data-stock-grade="{{ $row->product_grade_id }}">
                        <td><strong>{{ $row->product }}</strong><p class="small muted">{{ $row->grade }}</p></td>
                        @foreach(['opening_quantity'=>'Sisa awal','received_quantity'=>'Masuk','sold_quantity'=>'Terjual','lost_quantity'=>'Rugi','other_quantity'=>'Retur / koreksi','remaining_quantity'=>'Sisa gudang'] as $key=>$label)
                            @continue(($key==='opening_quantity' && !$hasOpening) || ($key==='other_quantity' && !$hasOther))
                            <td class="numeric" data-label="{{ $label }}">{{ number_format((float)$row->$key,3,',','.') }} kg</td>
                        @endforeach
                        <td class="numeric" data-label="Nilai stok tersisa">@rupiah($row->remaining_value)</td>
                        <td data-label="Tindakan">
                            @if(!$row->product_active || !$row->grade_active)
                                <span class="small muted">Sayur / kualitas nonaktif</span>
                            @elseif($day['date'] === today()->toDateString() && bccomp($row->remaining_quantity,'0',3)>0)
                                <div class="stock-day-actions">
                                    @can('transact','sale')<a class="btn secondary small" aria-label="Jual sisa {{ $row->product }} {{ $row->grade }}" href="{{ route('transactions.create',['type'=>'sale','grade'=>$row->product_grade_id,'quantity'=>$row->remaining_quantity]) }}">Jual sisa</a>@endcan
                                    @can('transact','loss')<a class="btn ghost small" aria-label="Catat rugi {{ $row->product }} {{ $row->grade }}" href="{{ route('transactions.create',['type'=>'loss','grade'=>$row->product_grade_id,'quantity'=>$row->remaining_quantity]) }}">Catat rugi</a>@endcan
                                    @can('transact','adjustment')<button type="button" class="btn ghost small" aria-label="Sesuaikan stok {{ $row->product }} {{ $row->grade }}" x-on:click="$dispatch('stock-count-requested', { grade: {{ $row->product_grade_id }} })">Sesuaikan</button>@endcan
                                </div>
                            @else<span class="small muted">{{ bccomp($row->remaining_quantity,'0',3)<=0 ? 'Tidak ada sisa' : 'Lihat stok hari ini untuk mencatat' }}</span>@endif
                        </td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        @endif
    @endunless
</section>
