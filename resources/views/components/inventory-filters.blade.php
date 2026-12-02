@props(['f'])
@php
    $advanced = request()->filled('month') || request()->filled('year') || filled($f['type'])
        || $f['sort'] !== 'date' || $f['direction'] !== 'desc';
@endphp
<form class="inventory-filters card" method="GET" aria-label="Filter stok">
    <details class="inventory-filter-disclosure" @if($errors->any()) open @endif>
    <summary class="inventory-filter-summary"><span><x-icon name="search"/><strong>Filter stok</strong></span><small>{{ \Carbon\Carbon::parse($f['from'])->format('d/m/Y') }}@if($f['from'] !== $f['to']) – {{ \Carbon\Carbon::parse($f['to'])->format('d/m/Y') }}@endif</small><x-icon name="chevron"/></summary>
    <div class="inventory-filter-body">
    <div class="inventory-filter-fields">
        <label class="field">Dari tanggal<input type="date" name="from" value="{{ $f['from'] }}" required></label>
        <label class="field">Sampai tanggal<input type="date" name="to" value="{{ $f['to'] }}" required></label>
        <label class="field">Sayur / kualitas
            <select name="product_grade_id" aria-label="Sayur / kualitas"><option value="">Semua sayur / grade</option>
                @foreach(\App\Models\ProductGrade::with('product')->get() as $grade)
                    <option value="{{ $grade->id }}" @selected($f['product_grade_id']==$grade->id)>{{ $grade->label }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">Petani / toke
            <select name="party_id" aria-label="Petani / toke"><option value="">Semua pihak</option>
                @foreach(\App\Models\Party::orderBy('name')->get() as $party)
                    <option value="{{ $party->id }}" @selected($f['party_id']==$party->id)>{{ $party->name }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <div class="inventory-filter-toolbar">
        <label class="field">Cari stok<input type="search" name="q" value="{{ $f['q'] }}" placeholder="Sayur, nomor nota, atau nama pihak"></label>
        <div class="inventory-filter-actions"><a class="btn secondary" href="{{ route('inventory') }}">Reset</a><button class="btn" type="submit">Terapkan filter</button></div>
    </div>
    <details class="inventory-filter-advanced" @if($advanced) open @endif>
        <summary>Filter lainnya @if($advanced)<span class="badge neutral">Aktif</span>@endif</summary>
        <div class="inventory-filter-options">
            <label class="field">Bulan<input type="month" name="month" value="{{ request('month') }}"></label>
            <label class="field">Tahun (opsional)<input type="number" inputmode="numeric" min="2000" max="2100" name="year" value="{{ request('year') }}" placeholder="Contoh: 2026"></label>
            <label class="field">Jenis transaksi<select name="type" aria-label="Jenis transaksi"><option value="">Semua jenis</option>@foreach(config('warehouse.types') as $key=>$label)<option value="{{ $key }}" @selected($f['type']===$key)>{{ $label }}</option>@endforeach</select></label>
            <label class="field">Urutkan<select name="sort"><option value="date" @selected($f['sort']==='date')>Tanggal</option><option value="number" @selected($f['sort']==='number')>Nomor</option><option value="total" @selected($f['sort']==='total')>Nilai</option></select></label>
            <label class="field">Arah<select name="direction"><option value="desc" @selected($f['direction']==='desc')>Terbaru / terbesar</option><option value="asc" @selected($f['direction']==='asc')>Terlama / terkecil</option></select></label>
        </div>
    </details>
    </div>
    </details>
</form>
