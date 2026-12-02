<section class="card farm-expense-form">
    @if($errors->any())<div class="alert error" role="alert" tabindex="-1" x-init="$nextTick(() => { $el.focus({preventScroll:true}); $el.scrollIntoView({block:'start'}); })"><strong>Biaya belum tersimpan.</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form wire:submit="save('final')" class="stack">
        <div class="form-grid">
            <label class="field">Ladang<select wire:model.live="form.farm_id" aria-label="Ladang"><option value="">Pilih ladang</option>@foreach($farms as $farm)<option value="{{ $farm->id }}">{{ $farm->name }}</option>@endforeach</select></label>
            <label class="field">Kategori biaya<select wire:model="form.category_id" aria-label="Kategori biaya"><option value="">Pilih kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
            <label class="field">Tanggal<input type="date" wire:model="form.operational_date" max="{{ today()->toDateString() }}"></label>
            <label class="field">Nominal (Rp)<input inputmode="decimal" wire:model="form.amount" placeholder="Contoh: 250000" autocomplete="off"></label>
            <label class="field full">Catatan (opsional)<input wire:model="form.notes" maxlength="2000" placeholder="Contoh: pupuk untuk Ladang A"></label>
        </div>
        <div class="farm-expense-footer"><a href="{{ route('transactions.create','payroll') }}" class="positive">Catat upah karyawan</a><div class="farm-expense-actions"><button type="submit" class="btn" wire:loading.attr="disabled">Simpan biaya</button></div></div>
        <p class="small muted" wire:loading wire:target="save" role="status">Menyimpan biaya…</p>
    </form>
    @if($farms->isEmpty())<p class="small gap">Tambahkan ladang melalui <a href="{{ route('master.index','farms') }}" class="positive">Data ladang</a>.</p>@endif
    <div class="farm-expense-links"><a href="{{ route('farms.dashboard') }}">Lihat rekap biaya per ladang</a>@can('manage')<a href="{{ route('master.index','farms') }}">Atur ladang</a><a href="{{ route('master.index','categories') }}">Atur kategori</a>@endcan</div>
</section>
