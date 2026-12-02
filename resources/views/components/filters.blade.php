@props(['f','extended'=>false,'scope'=>'all'])
@php($isPayroll=in_array($scope,['payroll_warehouse','payroll_farm']))
<form class="filters" method="GET">
@foreach(request()->only('mode') as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
@if($scope==='farms' && !empty($f['farm_period_id']))<input type="hidden" name="farm_period_id" value="{{ $f['farm_period_id'] }}">@endif
<label class="field">Dari tanggal<input type="date" name="from" value="{{ $f['from'] }}" required></label><label class="field">Sampai tanggal<input type="date" name="to" value="{{ $f['to'] }}" required></label>
@if($isPayroll)<label class="field">Karyawan<select name="party_id"><option value="">Semua karyawan</option>@foreach(\App\Models\Party::where('type','employee')->orderBy('name')->get() as $p)<option value="{{ $p->id }}" @selected($f['party_id']==$p->id)>{{ $p->name }}</option>@endforeach</select></label>@endif
@if($extended && !$isPayroll)
<label class="field">Bulan<input type="month" name="month" value="{{ request('month') }}"></label>
<label class="field">Tahun (opsional)<input type="number" inputmode="numeric" min="2000" max="2100" name="year" value="{{ request('year') }}" placeholder="2026"></label>
@if($scope!=='farms')
<label class="field">Petani / toke<select name="party_id"><option value="">Semua pihak</option>@foreach(\App\Models\Party::orderBy('name')->get() as $p)<option value="{{ $p->id }}" @selected($f['party_id']==$p->id)>{{ $p->name }}</option>@endforeach</select></label>
<label class="field">Sayur / kualitas<select name="product_grade_id"><option value="">Semua kualitas</option>@foreach(\App\Models\ProductGrade::with('product')->get() as $g)<option value="{{ $g->id }}" @selected($f['product_grade_id']==$g->id)>{{ $g->label }}</option>@endforeach</select></label>
<label class="field">Jenis transaksi<select name="type"><option value="">Semua jenis</option>@foreach(config('warehouse.types') as $key=>$label)<option value="{{ $key }}" @selected($f['type']===$key)>{{ $label }}</option>@endforeach</select></label>
@endif
@endif
@if($scope==='farms')<label class="field">Ladang<select name="farm_id" onchange="if(this.form.elements.farm_period_id)this.form.elements.farm_period_id.value='';"><option value="">Seluruh ladang</option>@foreach(\Illuminate\Support\Facades\DB::table('farms')->orderBy('name')->get() as $farm)<option value="{{ $farm->id }}" @selected(($f['farm_id']??null)==$farm->id)>{{ $farm->name }}</option>@endforeach</select></label>@endif
<label class="field">Cari<input type="search" name="q" value="{{ $f['q'] }}" placeholder="{{ $isPayroll?'Nama karyawan atau ladang':'Nomor, nama, catatan' }}"></label>
@unless($isPayroll)<label class="field">Urutkan<select name="sort"><option value="date" @selected($f['sort']==='date')>Tanggal</option><option value="number" @selected($f['sort']==='number')>Nomor</option><option value="total" @selected($f['sort']==='total')>Nilai</option></select></label>
<label class="field">Arah<select name="direction"><option value="desc" @selected($f['direction']==='desc')>Terbaru / terbesar</option><option value="asc" @selected($f['direction']==='asc')>Terlama / terkecil</option></select></label>@endunless<button class="btn secondary">Terapkan</button>
</form>
