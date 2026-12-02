@props(['f','mode'])
@php
    $isPayroll=in_array($mode,['payroll_warehouse','payroll_farm']);
    $isFarm=in_array($mode,['farms','harvests','payroll_farm']);
    $hasAdvanced=$f['q'] || $f['party_id'] || $f['product_grade_id'] || $f['type'] || ($f['farm_id']??null);
@endphp
<form method="GET" class="card report-filter no-print" x-data="{ period: @js($f['period']) }">
    <input type="hidden" name="mode" value="{{ $mode }}">
    @if($isFarm && !empty($f['farm_period_id']))<input type="hidden" name="farm_period_id" value="{{ $f['farm_period_id'] }}">@endif
    <div class="report-period-fields">
        <label class="field">Periode<select name="period" x-model="period" aria-label="Periode"><option value="day">Harian</option><option value="month">Bulanan</option><option value="range">Rentang tanggal</option><option value="year">Tahunan</option></select></label>
        <label class="field" x-show="period==='day'" x-cloak>Tanggal<input type="date" name="day" value="{{ $f['from'] }}" :disabled="period!=='day'" required></label>
        <label class="field" x-show="period==='month'" x-cloak>Bulan<input type="month" name="month" value="{{ substr($f['from'],0,7) }}" :disabled="period!=='month'" required></label>
        <label class="field" x-show="period==='year'" x-cloak>Tahun<input type="number" name="year" min="2000" max="2100" value="{{ substr($f['from'],0,4) }}" :disabled="period!=='year'" required></label>
        <label class="field" x-show="period==='range'" x-cloak>Dari tanggal<input type="date" name="from" value="{{ $f['from'] }}" :disabled="period!=='range'" required></label>
        <label class="field" x-show="period==='range'" x-cloak>Sampai tanggal<input type="date" name="to" value="{{ $f['to'] }}" :disabled="period!=='range'" required></label>
        <button type="submit" class="btn">Tampilkan laporan</button>
    </div>
    <details class="report-extra-filters" @if($hasAdvanced) open @endif>
        <summary>Filter lainnya</summary>
        <div class="report-detail-fields">
            @if($isFarm)<label class="field">Ladang<select name="farm_id" onchange="if(this.form.elements.farm_period_id)this.form.elements.farm_period_id.value='';"><option value="">Semua ladang</option>@foreach(\Illuminate\Support\Facades\DB::table('farms')->orderBy('name')->get() as $farm)<option value="{{ $farm->id }}" @selected(($f['farm_id']??null)==$farm->id)>{{ $farm->name }}</option>@endforeach</select></label>@endif
            @unless(in_array($mode,['farms','harvests']))<label class="field">{{ $isPayroll?'Karyawan':'Pihak' }}<select name="party_id"><option value="">Semua {{ $isPayroll?'karyawan':'pihak' }}</option>@foreach(\App\Models\Party::when($isPayroll,fn($q)=>$q->where('type','employee'))->orderBy('name')->get() as $party)<option value="{{ $party->id }}" @selected($f['party_id']==$party->id)>{{ $party->name }}</option>@endforeach</select></label>@endunless
            @if(in_array($mode,['financial','transactions','items','stock','sorting','loss','ledger']))<label class="field">Sayur / kualitas<select name="product_grade_id"><option value="">Semua kualitas</option>@foreach(\App\Models\ProductGrade::with('product')->orderBy('product_id')->get() as $grade)<option value="{{ $grade->id }}" @selected($f['product_grade_id']==$grade->id)>{{ $grade->label }}</option>@endforeach</select></label>@endif
            @if($mode==='transactions')<label class="field">Jenis kegiatan<select name="type"><option value="">Semua kegiatan</option>@foreach(config('warehouse.types') as $key=>$label)<option value="{{ $key }}" @selected($f['type']===$key)>{{ $label }}</option>@endforeach</select></label>@endif
            <label class="field">Cari<input type="search" name="q" value="{{ $f['q'] }}" maxlength="100" placeholder="{{ $isFarm?'Nama ladang, sayur, atau nomor':'Nama, nomor, atau catatan' }}"></label>
            @unless($isPayroll || $mode==='farms' || $mode==='harvests')<label class="field">Urutkan<select name="sort"><option value="date" @selected($f['sort']==='date')>Tanggal</option><option value="number" @selected($f['sort']==='number')>Nomor</option><option value="total" @selected($f['sort']==='total')>Nilai</option></select></label><label class="field">Arah<select name="direction"><option value="desc" @selected($f['direction']==='desc')>Terbaru / terbesar</option><option value="asc" @selected($f['direction']==='asc')>Terlama / terkecil</option></select></label>@endunless
        </div>
    </details>
</form>
