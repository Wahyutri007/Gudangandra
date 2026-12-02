<x-layout title="Data ladang">
    <x-page-header title="Data ladang" description="Catat nama ladang dan semua sayur yang ditanam di sana."><a class="btn secondary" href="{{ route('farms.dashboard') }}">Laporan ladang</a><a class="btn" href="#farm-editor"><x-icon name="plus"/>Tambah ladang</a></x-page-header>
    <div class="form-layout farm-master-layout">
        <section class="card flush">
            <form method="GET" class="catalog-toolbar"><label class="field grow">Cari ladang<input type="search" name="q" value="{{ request('q') }}" placeholder="Nama ladang"></label><button class="btn secondary">Cari</button></form>
            @if($rows->isEmpty())<x-empty title="Belum ada ladang" description="Tambahkan ladang dan pilih tanamannya melalui formulir."/>
            @else<div class="table-wrap"><table class="responsive-table farm-master-table"><thead><tr><th>Ladang</th><th>Tanaman di ladang</th><th>Periode tanam</th><th>Tindakan</th></tr></thead><tbody>
                @foreach($rows as $farm)<tr>
                    <td data-label="Ladang"><strong>{{ $farm->name }}</strong><p class="small muted">{{ $farm->location ?: 'Lokasi belum diisi' }}</p></td>
                    <td data-label="Tanaman di ladang">{{ ($plants[$farm->id]??collect())->pluck('name')->implode(', ') ?: 'Belum diisi' }}</td>
                    <td data-label="Periode tanam">@if($currentPeriods[$farm->id]??null) Periode {{ $currentPeriods[$farm->id]->number }} · Berjalan<p class="small muted">Mulai {{ \Carbon\Carbon::parse($currentPeriods[$farm->id]->started_on)->format('d/m/Y') }}</p>@else Panen selesai / belum dimulai @endif</td><td><div class="row"><a class="btn secondary small" href="{{ route('master.edit',['farms',$farm->id]) }}">Edit</a><a class="btn secondary small" href="{{ route('farms.dashboard',['farm_id'=>$farm->id]) }}">Lihat laporan</a>@if($farm->active)@if($currentPeriods[$farm->id]??null)<a class="btn secondary small" href="{{ route('farms.periods.finish',[$farm->id,$currentPeriods[$farm->id]->id]) }}">Selesaikan panen</a>@else<a class="btn secondary small" href="{{ route('farms.periods.create',$farm->id) }}">Mulai tanam baru</a>@endif @endif<form method="POST" action="{{ route('master.toggle',['farms',$farm->id]) }}">@csrf<button class="btn ghost small">{{ $farm->active?'Nonaktifkan':'Aktifkan' }}</button></form></div></td>
                </tr>@endforeach
            </tbody></table></div>@endif
            <div class="pagination">{{ $rows->links() }}</div>
        </section>
        <aside class="card" id="farm-editor" tabindex="-1"><h2>{{ $editing?'Edit ladang':'Tambah ladang' }}</h2>
            <form method="POST" action="{{ route('master.save',array_filter(['farms',$editing?->id])) }}" class="stack gap">
                @csrf @if($canEditPlants)<input type="hidden" name="plants_present" value="1">@endif
                <label class="field">Nama ladang<input name="name" value="{{ old('name',$editing?->name) }}" required maxlength="150" placeholder="Contoh: Ladang A"></label>
                <label class="field">Lokasi (opsional)<input name="location" value="{{ old('location',$editing?->location) }}" maxlength="1000" placeholder="Contoh: Payakumbuh"></label>
                @if($canEditPlants)
                @if(!$editingPeriod)<label class="field">Tanggal mulai tanam<input type="date" name="started_on" value="{{ old('started_on',today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>@endif
                <x-farm-plants :products="$products" :selected="($plants[$editing?->id]??collect())->pluck('id')->all()"/>
                @else<p class="small muted">Tanaman periode yang sudah dipakai tetap tersimpan. Selesaikan panen, lalu mulai tanam baru untuk mengganti tanaman.</p>@endif
                <button class="btn">{{ $editing?'Simpan perubahan':'Tambah ladang' }}</button>
                @if($editing)<a class="btn secondary" href="{{ route('master.index','farms') }}">Batal edit</a>@endif
            </form>
        </aside>
    </div>
</x-layout>
