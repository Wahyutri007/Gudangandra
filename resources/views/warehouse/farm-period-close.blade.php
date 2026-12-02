<x-layout title="Selesaikan panen">
    <x-page-header title="Selesaikan panen" :description="$farm->name.' · Periode '.$period->number"><a class="btn secondary" href="{{ route('master.index','farms') }}">Kembali ke ladang</a></x-page-header>
    <section class="card farm-period-form"><form method="POST" action="{{ route('farms.periods.close',[$farm->id,$period->id]) }}" class="stack">
        @csrf<input type="hidden" name="expected_wip" value="{{ $amount }}">
        <div><h2>{{ $farm->name }}</h2><p class="small muted">Periode {{ $period->number }}</p></div>
        <p>Mulai tanam: <strong>{{ \Carbon\Carbon::parse($period->started_on)->format('d/m/Y') }}</strong></p>
        <label class="field">Tanggal selesai panen<input type="date" name="ended_on" value="{{ old('ended_on',today()->toDateString()) }}" min="{{ $period->started_on }}" max="{{ today()->toDateString() }}" required></label>
        <div class="total-row"><span>Sisa biaya produksi</span><strong>@rupiah($amount)</strong></div>
        <p class="small muted">Saat ditutup, sisa biaya produksi @rupiah($amount) dicatat sebagai biaya akhir periode. Stok hasil panen tetap bisa dijual dan hasil penjualannya mengikuti periode asal.</p>
        <p class="small muted">Tanggal mulai, tanggal selesai, lama periode, tanaman, biaya, dan hasil panen tersimpan dalam riwayat. Untuk menanam lagi, pilih Mulai tanam baru.</p>
        <button class="btn">Tutup panen periode ini</button>
    </form></section>
</x-layout>
