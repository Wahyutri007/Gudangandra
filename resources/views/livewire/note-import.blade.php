<details class="note-import" wire:ignore.self x-data x-on:note-form-filled.window="$el.open=false" @if($preview) open @endif>
    <summary><strong>Baca foto nota</strong><span class="small muted">Isi form dari foto, lalu periksa sebelum simpan.</span></summary>
    <div class="note-import-body">
        <div class="note-upload-row">
            <label class="field">Foto nota<input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp"><span class="small muted">JPG, PNG, WebP · maks. 5 MB. Untuk PDF, gunakan foto halamannya.</span></label>
            <button type="button" class="btn secondary" wire:click="read" wire:loading.attr="disabled" wire:target="photo,read"><span wire:loading.remove wire:target="read">Baca nota</span><span wire:loading wire:target="read">Sedang membaca…</span></button>
        </div>
        <p class="small muted" role="status" wire:loading wire:target="photo">Mengunggah foto…</p>
        <p class="small muted" role="status" wire:loading wire:target="read">Sedang membaca foto. Tunggu sampai hasilnya muncul; nota belum disimpan.</p>
        @if($errors->any())<div class="alert error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
        @if($preview)
            <div class="note-review" x-init="$nextTick(() => $el.focus({preventScroll:true}))" tabindex="-1">
                <div><h3>Periksa hasil pembacaan</h3><p class="small muted">Cocokkan nama, berat bersih, dan harga per kg dengan foto. Isian kosong belum terbaca.</p></div>
                <div class="note-review-heading">
                    <label class="field">{{ $type==='purchase'?'Supplier / petani':'Pembeli' }}<select wire:model="preview.party_id"><option value="">Pilih nama yang sesuai</option>@foreach($parties as $party)<option value="{{ $party->id }}">{{ $party->name }}</option>@endforeach</select><small class="muted">Terbaca: {{ $source['party_name'] ?: 'Nama tidak terbaca' }}</small></label>
                    <label class="field">Tanggal nota<input type="date" wire:model="preview.operational_date" max="{{ today()->toDateString() }}"><small class="muted">Kosong: gunakan tanggal pada form.</small></label>
                </div>
                <div class="note-review-lines">
                    @foreach($preview['items'] as $index=>$row)
                        <div class="note-review-line" wire:key="note-review-{{ $index }}">
                            <label class="field">Sayur & kualitas<select wire:model="preview.items.{{ $index }}.product_grade_id" aria-label="Sayur & kualitas baris {{ $index+1 }}"><option value="">Pilih sayur & kualitas</option>@foreach($grades as $grade)<option value="{{ $grade->id }}">{{ $grade->product->name }} · {{ $grade->name }}</option>@endforeach</select><small class="muted">Terbaca: {{ $source['items'][$index]['product_name'] ?? '' }} {{ $source['items'][$index]['grade_name'] ?? '' }}</small></label>
                            <label class="field">Bersih (kg)<input wire:model="preview.items.{{ $index }}.quantity" inputmode="decimal" placeholder="Isi berat kg" aria-label="Bersih (kg) baris {{ $index+1 }}"><small class="muted">Terbaca: {{ $source['items'][$index]['quantity'] ?? '' }} {{ $source['items'][$index]['unit'] ?? '' }}</small></label>
                            <label class="field">Harga / kg (Rp)<input wire:model="preview.items.{{ $index }}.price" inputmode="decimal" placeholder="Harga harian" aria-label="Harga per kg baris {{ $index+1 }}"><small class="muted">Kosong: gunakan harga harian.</small></label>
                        </div>
                        @if($source['items'][$index]['needs_kg'] ?? false)<p class="small negative">Baris {{ $index+1 }}: satuan kg belum jelas. Isi berat bersih dalam kg dan periksa harga per kg.</p>@endif
                    @endforeach
                </div>
                <div class="note-review-footer"><p class="small muted">Nama, tanggal, dan sayur di form akan diganti. Pembayaran diatur ulang ke Bayar nanti, tanpa uang dibayar atau potongan. Pilih ulang pembayaran setelah memeriksa form. Catatan tetap tersimpan; transaksi belum disimpan.</p><div class="row"><button type="button" class="btn secondary" wire:click="discard" wire:loading.attr="disabled">Batal</button><button type="button" class="btn" wire:click="apply" wire:loading.attr="disabled">Ganti isian form</button></div></div>
            </div>
        @endif
    </div>
</details>
