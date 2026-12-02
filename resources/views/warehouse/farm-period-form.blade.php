<x-layout title="Mulai tanam baru">
    <x-page-header title="Mulai tanam baru" :description="$farm->name.' · Pilih tanggal mulai dan tanaman untuk periode berikutnya.'"><a class="btn secondary" href="{{ route('master.index','farms') }}">Kembali ke ladang</a></x-page-header>
    <section class="card farm-period-form"><form method="POST" action="{{ route('farms.periods.start',$farm->id) }}" class="stack">
        @csrf<input type="hidden" name="farm_name" value="{{ $farm->name }}"><input type="hidden" name="plants_present" value="1">
        <h2>{{ $farm->name }}</h2>
        <label class="field">Tanggal mulai tanam<input type="date" name="started_on" value="{{ old('started_on',today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>
        <x-farm-plants :products="$products"/>
        <p class="small muted">Nomor panen dimulai dari 1. Catatan tanaman dan biaya periode sebelumnya tetap tersimpan.</p>
        <button class="btn">Mulai periode tanam</button>
    </form></section>
</x-layout>
