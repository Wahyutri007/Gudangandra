@if(config('warehouse.simulation'))
<div class="alert gap" role="note"><strong>SIMULASI — Payakumbuh</strong><p class="small">Orang, transaksi, harga, panen dan cuaca di lingkungan ini adalah data buatan untuk mencoba sistem. Angkanya bukan catatan usaha atau hasil survei.</p>@auth @can('reports')<a class="positive small" href="{{ route('simulation.download') }}">Unduh seluruh data simulasi (ZIP)</a>@endcan @endauth</div>
@endif
