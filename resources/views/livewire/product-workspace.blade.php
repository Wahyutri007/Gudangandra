<div @class(['product-workspace', 'is-editing' => $editing]) data-testid="product-workspace" data-selected-product="{{ $productId }}"
    x-data="{ focusEditor(name = false) { this.$nextTick(() => requestAnimationFrame(() => { if (name || matchMedia('(max-width: 899px)').matches) { const target = this.$el.querySelector(name ? '[data-product-name]' : '[data-editor-heading]'); target?.focus({ preventScroll: true }); target?.scrollIntoView({ block: 'nearest' }); } })); } }"
    x-on:catalog-editor-opened.window="focusEditor($event.detail.focusName)"
    x-on:catalog-list-opened.window="$nextTick(() => $el.querySelector('[data-catalog-search]')?.focus())"
    x-on:catalog-grade-added.window="$nextTick(() => $el.querySelector('[data-grade-name=&quot;' + $event.detail.index + '&quot;]')?.focus())">
    <aside class="catalog-picker" aria-label="Daftar sayur">
        <div class="catalog-picker-tools">
            <label class="field"><span class="sr-only">Cari sayur atau kualitas</span><input type="search" wire:model.live.debounce.250ms="search" placeholder="Cari sayur / kualitas" maxlength="100" data-catalog-search></label>
            @can('manage')<button type="button" class="btn secondary small" wire:click="newProduct"><x-icon name="plus"/> Tambah sayur</button>@endcan
        </div>
        <div class="catalog-picker-list">
            @forelse($products as $product)
            <button type="button" @class(['catalog-choice', 'is-selected' => $productId === $product->id]) wire:click="selectProduct({{ $product->id }})" wire:key="catalog-product-{{ $product->id }}" aria-pressed="{{ $productId === $product->id ? 'true' : 'false' }}" aria-label="Atur {{ $product->name }}">
                <img src="{{ $product->image_url }}" alt="" width="40" height="40" loading="lazy"><span><strong>{{ $product->name }}</strong><small>{{ $product->grades_count }} kualitas · {{ $product->active ? 'Aktif' : 'Nonaktif' }}</small></span>
            </button>
            @empty
            <div class="catalog-search-empty"><p>Sayur tidak ditemukan.</p><button type="button" class="text-action" wire:click="$set('search', '')">Tampilkan semua sayur</button></div>
            @endforelse
        </div>
        @if($products->hasPages())
        <nav class="catalog-pagination" aria-label="Halaman daftar sayur">
            <button type="button" class="btn secondary small" wire:click="previousPage('catalogPage')" @disabled($products->onFirstPage()) aria-label="Halaman sayur sebelumnya"><x-icon name="chevron"/></button>
            <span>{{ $products->currentPage() }} / {{ $products->lastPage() }}</span>
            <button type="button" class="btn secondary small" wire:click="nextPage('catalogPage')" @disabled(!$products->hasMorePages()) aria-label="Halaman sayur berikutnya"><x-icon name="chevron"/></button>
        </nav>
        @endif
        @can('manage')<button type="button" class="text-action catalog-prepare" wire:click="prepareCatalog" wire:loading.attr="disabled">Lengkapi sayur bawaan</button>@endcan
    </aside>

    <section class="catalog-editor" aria-label="Pengaturan sayur">
        <button type="button" class="btn secondary catalog-back" wire:click="showList"><x-icon name="chevron"/> Daftar sayur</button>
        @if($notice)<div @class(['alert', 'success' => !$warning]) role="status">{{ $notice }}</div>@endif
        @if($errors->any())<div class="alert error" role="alert" tabindex="-1" x-init="$nextTick(() => $el.focus())"><strong>Periksa kembali isian.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if(!$selectedProduct && !auth()->user()->can('manage'))
            <x-empty title="Daftar sayur belum tersedia" description="Minta pemilik menambahkan sayur dan kualitas terlebih dahulu."/>
        @else
        <form wire:submit="save" class="catalog-form" novalidate>
            <section class="catalog-product-details">
                <div class="catalog-photo">
                    @if($photo)<img src="{{ $photo->temporaryUrl() }}" alt="Pratinjau foto sayur" width="64" height="64">
                    @elseif($selectedProduct)<img src="{{ $selectedProduct->image_url }}" alt="{{ $selectedProduct->name }}" width="64" height="64">
                    @else<div class="catalog-photo-empty"><x-icon name="leaf"/></div>@endif
                </div>
                <div class="catalog-product-fields">
                    <div class="catalog-section-title"><h2 tabindex="-1" data-editor-heading>{{ $productId ? 'Rincian sayur' : 'Sayur baru' }}</h2><span class="small muted">Satuan kg</span></div>
                    <label class="field">Nama sayur<input wire:model="details.name" maxlength="150" placeholder="Contoh: Tomat" data-product-name @cannot('manage') readonly @endcannot @error('details.name') aria-invalid="true" @enderror></label>
                </div>
            </section>

            <section class="catalog-grades" aria-label="Kualitas dan harga">
                <div class="catalog-grade-toolbar">
                    <div><h2>Kualitas & harga</h2><a class="text-action catalog-price-link" href="{{ route('master.index', 'prices') }}">Isi harga semua sayur <span aria-hidden="true">→</span></a></div>
                    <label class="field catalog-date">Tanggal harga<input type="date" wire:model.live="date" max="{{ today()->toDateString() }}"></label>
                </div>
                <div class="catalog-grade-actions"><p>Rp per kg. Harga kosong berarti belum ditetapkan.</p>@can('manage')<button type="button" class="btn secondary small" wire:click="addGrade"><x-icon name="plus"/> Tambah kualitas</button>@endcan</div>
                <div class="catalog-grade-list">
                    <div class="catalog-grade-head" aria-hidden="true"><span>Nama kualitas</span><span>Beli / kg (Rp)</span><span>Jual / kg (Rp)</span><span>Aktif</span><span></span></div>
                    @foreach($grades as $index => $grade)
                    <div @class(['catalog-grade-row', 'is-focused' => $grade['id'] && $focusedGradeId === $grade['id']]) wire:key="catalog-grade-{{ $productId ?? 'new' }}-{{ $grade['id'] ?? 'new-'.$index }}">
                        <label class="field"><span class="catalog-mobile-label">Nama kualitas</span><input wire:model="grades.{{ $index }}.name" maxlength="150" placeholder="Contoh: Utama / A / B" aria-label="Nama kualitas {{ $index+1 }}" data-grade-name="{{ $index }}" @cannot('manage') readonly @endcannot @error('grades.'.$index.'.name') aria-invalid="true" @enderror></label>
                        <label class="field"><span class="catalog-mobile-label">Beli / kg (Rp)</span><input wire:model="grades.{{ $index }}.buy" inputmode="decimal" placeholder="Belum diisi" aria-label="Harga beli kualitas {{ $index+1 }}" @if(!$details['active'] || !$grade['active']) disabled @endif @error('grades.'.$index.'.buy') aria-invalid="true" @enderror></label>
                        <label class="field"><span class="catalog-mobile-label">Jual / kg (Rp)</span><input wire:model="grades.{{ $index }}.sell" inputmode="decimal" placeholder="Belum diisi" aria-label="Harga jual kualitas {{ $index+1 }}" @if(!$details['active'] || !$grade['active']) disabled @endif @error('grades.'.$index.'.sell') aria-invalid="true" @enderror></label>
                        <label class="catalog-check"><input type="checkbox" wire:model.live="grades.{{ $index }}.active" aria-label="Kualitas {{ $index+1 }} aktif" @cannot('manage') disabled @endcannot><span class="catalog-mobile-label">Aktif</span></label>
                        @if($grade['id'] === null && count($grades) > 1)@can('manage')<button type="button" class="btn ghost" wire:click="removeNewGrade({{ $index }})" aria-label="Hapus kualitas baru {{ $index+1 }}"><x-icon name="trash"/></button>@endcan @else<span></span>@endif
                    </div>
                    @endforeach
                </div>
                <p class="catalog-scope-note">Harga khusus toke dapat diubah saat jual sayur.</p>
            </section>

            <details class="catalog-settings" wire:key="catalog-settings-{{ $productId ?? 'new' }}" @if($errors->has('details.aging_days') || $errors->has('details.active') || $errors->has('photo')) open @endif>
                <summary>Foto, stok & status <x-icon name="chevron"/></summary>
                <div class="catalog-settings-fields">
                    @can('manage')
                    <div class="field catalog-photo-input"><span>Foto sayur</span><label class="btn secondary small catalog-upload"><input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" aria-label="Foto sayur" class="sr-only"><x-icon name="plus"/> Pilih gambar</label><small>JPG, PNG, WebP · maks. 3 MB</small><span class="small muted" wire:loading wire:target="photo">Mengunggah gambar…</span></div>
                    @endcan
                    <label class="field">Peringatan umur stok (hari)<input type="number" wire:model="details.aging_days" min="1" max="90" @cannot('manage') readonly @endcannot @error('details.aging_days') aria-invalid="true" @enderror></label>
                    <label class="catalog-check"><input type="checkbox" wire:model.live="details.active" @cannot('manage') disabled @endcannot> Sayur aktif</label>
                </div>
            </details>
            <div class="catalog-save-bar"><span class="small muted">Perubahan disimpan sekaligus.</span><div class="row"><button type="button" class="btn secondary" wire:click="cancelChanges" wire:loading.attr="disabled">Batalkan perubahan</button><button type="submit" class="btn" wire:loading.attr="disabled" wire:target="save,photo"><span wire:loading.remove wire:target="save">{{ $productId ? 'Simpan perubahan' : 'Tambah sayur' }}</span><span wire:loading wire:target="save">Menyimpan…</span></button></div></div>
        </form>
        @endif
    </section>
</div>
