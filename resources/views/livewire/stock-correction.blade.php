<section class="card stock-correction" id="stock-correction" aria-label="Sesuaikan stok"
    x-data="{ expanded: @js(!$embedded) }" x-show="expanded" @if($embedded) x-cloak @endif
    x-on:stock-count-requested.window="expanded = true; $nextTick(() => $el.scrollIntoView({ block: 'start' }))"
    x-on:stock-count-ready.window="$nextTick(() => document.getElementById('stock-count-actual')?.focus())">
    <div class="section-title">
        <div><h2>Berat stok sebenarnya</h2><p class="small muted">Isi hasil timbang akhir. Selisih dan modal dihitung otomatis.</p></div>
        @if($embedded)<button type="button" class="btn ghost small" x-on:click="expanded = false">Tutup</button>@endif
    </div>
    @if($errors->any())<div class="alert error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form wire:submit="save">
        <div class="stock-correction-fields">
            <label class="field">Sayur / kualitas<select wire:model.live="form.product_grade_id" aria-label="Sayur / kualitas untuk penyesuaian"><option value="">Pilih sayur / grade</option>@foreach($grades as $grade)<option value="{{ $grade->id }}">{{ $grade->label }}</option>@endforeach</select></label>
            <label class="field">Berat sebenarnya (kg)<input id="stock-count-actual" inputmode="decimal" wire:model.live.debounce.300ms="form.actual_quantity" placeholder="Contoh: 97" autocomplete="off" wire:loading.attr="disabled" wire:target="selectGrade,form.product_grade_id"></label>
        </div>
        @if($form['product_grade_id'])
            <div class="stock-correction-result" aria-live="polite">
                <span>Stok tercatat <strong>{{ number_format((float)$expectedQuantity,3,',','.') }} kg</strong></span>
                @if($difference !== null)
                    <strong>{{ bccomp($difference,'0',3) === 0 ? 'Stok sudah sesuai' : (bccomp($difference,'0',3)>0 ? 'Bertambah ' : 'Berkurang ').number_format(abs((float)$difference),3,',','.').' kg' }}</strong>
                @endif
            </div>
        @endif
        @if($recordedUnitCost === null && $difference !== null && bccomp($difference,'0',3)>0)
            <label class="field stock-correction-cost">Modal per kg (Rp)<input inputmode="decimal" wire:model="form.unit_cost" placeholder="Contoh: 5000"></label>
            <p class="small muted">Belum ada riwayat modal untuk sayur ini. Cukup isi untuk stok tambahan pertama.</p>
        @endif
        <label class="field stock-correction-note">Catatan (opsional)<input wire:model="form.notes" maxlength="500" placeholder="Contoh: hasil timbang ulang pagi ini"></label>
        <div class="stock-correction-footer"><p class="small muted">Berlaku untuk stok hari ini, seluruh gudang. Catatan panen dan hak petani tetap.</p><button type="submit" class="btn" wire:loading.attr="disabled">Simpan stok</button></div>
        <p class="small muted" wire:loading wire:target="save" role="status">Menyimpan stok…</p>
    </form>
</section>
