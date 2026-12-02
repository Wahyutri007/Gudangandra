<p class="receiving-intro">Pilih kualitas dan isi berat. Harga otomatis mengikuti Harga sayur pada tanggal transaksi.</p>
<div class="receiving-cards">
    @forelse($receivingGroups as $productId => $rows)
        @php
            $product = $products->firstWhere('id', $productId);
            $usedGrades = $rows->pluck('item.product_grade_id')->map(fn ($id) => (int) $id);
            $hasAnotherGrade = $product?->grades->contains(fn ($choice) => ! $usedGrades->contains($choice->id));
        @endphp
        <article class="receiving-card" wire:key="receiving-product-{{ $productId }}" data-testid="receiving-product-{{ $productId }}" aria-label="{{ $product?->name ?? 'Sayur nonaktif' }}">
            <div class="receiving-card-heading">
                @if($product)<img src="{{ $product->image_url }}" width="40" height="40" alt="">@endif
                <div><h3>{{ $product?->name ?? 'Sayur nonaktif' }}</h3><span class="small muted">{{ $rows->count() }} grade</span></div>
            </div>
            <div class="receiving-grade-rows">
                @foreach($rows as $row)
                    @php
                        $index = $row['index'];
                        $item = $row['item'];
                        $grade = $grades->get($item['product_grade_id']);
                        $isGross = ($item['weight_mode'] ?? 'net') === 'gross';
                        $subtotal = '0.00';
                        try { $subtotal = \App\Support\Decimal::total(\App\Support\Decimal::input($item['quantity'], 3), \App\Support\Decimal::input($item['price'])); } catch (\Illuminate\Validation\ValidationException $e) {}
                    @endphp
                    <div class="receiving-grade-row" wire:key="receiving-line-{{ $index }}-{{ $item['product_grade_id'] }}">
                        <label class="field receiving-grade-field">
                            <span>Grade</span>
                            <select wire:model.live="form.items.{{ $index }}.product_grade_id" aria-label="Grade {{ $product?->name }} baris {{ $index + 1 }}" @error('form.items.'.$index.'.product_grade_id') aria-invalid="true" @enderror>
                                @if(!$grade)<option value="{{ $item['product_grade_id'] }}">Grade nonaktif</option>@endif
                                @foreach($product?->grades ?? [] as $choice)
                                    @if($choice->id == $item['product_grade_id'] || !$usedGrades->contains($choice->id))<option value="{{ $choice->id }}">{{ $choice->name }}</option>@endif
                                @endforeach
                            </select>
                            @error('form.items.'.$index.'.product_grade_id')<span class="negative">{{ $message }}</span>@enderror
                        </label>
                        <div class="receiving-weight-fields">
                            @if($isGross)
                                <label class="field"><span>Kotor (kg)</span><input data-weight-input data-weight-index="{{ $index }}" wire:model.live.debounce.250ms="form.items.{{ $index }}.gross_quantity" inputmode="decimal" placeholder="0" aria-label="Berat kotor {{ $product?->name }} grade {{ $grade?->name }}" @error('form.items.'.$index.'.gross_quantity') aria-invalid="true" @enderror>@error('form.items.'.$index.'.gross_quantity')<span class="negative">{{ $message }}</span>@enderror</label>
                            @endif
                            <label class="field"><span>{{ $isGross ? 'Bersih (kg)' : 'Berat (kg)' }}</span><input @if(!$isGross) data-weight-input data-weight-index="{{ $index }}" @endif wire:model.live.debounce.250ms="form.items.{{ $index }}.quantity" inputmode="decimal" placeholder="{{ $isGross ? 'Wajib diisi' : '0' }}" aria-label="{{ $isGross ? 'Berat bersih' : 'Berat' }} {{ $product?->name }} grade {{ $grade?->name }}" @error('form.items.'.$index.'.quantity') aria-invalid="true" @enderror>@error('form.items.'.$index.'.quantity')<span class="negative">{{ $message }}</span>@enderror</label>
                        </div>
                        <div class="receiving-row-actions">
                            <label class="field quick-weight-mode"><span class="sr-only">Jenis berat {{ $product?->name }} grade {{ $grade?->name }}</span><select wire:model.live="form.items.{{ $index }}.weight_mode" aria-label="Jenis berat {{ $product?->name }} grade {{ $grade?->name }}"><option value="net">Berat bersih</option><option value="gross">Berat kotor</option></select></label>
                            <button type="button" class="btn ghost quick-remove" wire:click="removeItem({{ $index }})" aria-label="Hapus {{ $product?->name }} grade {{ $grade?->name }}"><x-icon name="trash"/></button>
                            @error('form.items.'.$index.'.weight_mode')<span class="negative">{{ $message }}</span>@enderror
                        </div>
                        <div class="receiving-auto-price">
                            @if(trim((string) $item['price']) !== '')
                                <span class="small muted">{{ ($item['price_mode'] ?? 'daily') === 'custom' ? 'Harga nota tersimpan' : 'Harga otomatis' }} · @rupiah($item['price']) / kg</span><strong>@rupiah($subtotal)</strong>
                                @if(($item['price_mode'] ?? 'daily') === 'custom')<button type="button" class="text-action" wire:click="useDailyPrice({{ $index }})">Pakai harga dari Harga sayur</button>@endif
                            @else
                                <span class="negative">Harga beli belum diatur.</span>
                                @can('set-prices')<button type="button" class="text-action" x-on:click="$dispatch('open-daily-prices', { date: $wire.form.operational_date, side: 'buy', productId: {{ $product?->id ?? 0 }} })">Atur Harga sayur</button>@else<span class="small muted">Minta pemilik / keuangan mengisi Harga sayur.</span>@endcan
                            @endif
                            @error('form.items.'.$index.'.price')<span class="negative">{{ $message }}</span>@enderror
                        </div>
                        @if($isGross)
                            <div class="quick-weight-summary" data-testid="weight-summary-{{ $index }}" aria-live="polite">
                                @if(($weightDifferences[$index] ?? null) !== null)
                                    @if(bccomp($weightDifferences[$index], '0', 3) >= 0)<span>Selisih kotor − bersih</span><strong>{{ number_format((float) $weightDifferences[$index], 3, ',', '.') }} kg</strong><small>Stok dan nilai beli memakai berat bersih.</small>@else<span class="negative">Berat bersih tidak boleh melebihi berat kotor.</span>@endif
                                @else<span>Lengkapi berat kotor dan bersih.</span><small>Bisa simpan sementara jika berat bersih belum diketahui.</small>@endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            @if($hasAnotherGrade)<button type="button" class="btn secondary receiving-add-grade" wire:click="selectProduct({{ $product->id }},true)"><x-icon name="plus"/>Tambah kualitas</button>@endif
        </article>
    @empty
        <div class="quick-empty"><x-icon name="box"/><p>Belum ada sayur dipilih.<br>Pilih sayur di atas, lalu isi grade dan berat.</p></div>
    @endforelse
</div>
@if(count($form['items']))<button type="button" class="btn secondary receiving-add-vegetable" x-on:click="productsExpanded = true; $nextTick(() => { $refs.products.scrollIntoView({block:'start', behavior:'smooth'}); $refs.products.focus({preventScroll:true}); })"><x-icon name="plus"/>Tambah sayur</button>@endif
