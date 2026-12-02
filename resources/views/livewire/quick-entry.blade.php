<div class="quick-entry-root" wire:poll.5s.visible="refreshDailyPrices">
@if(config('note-reader.enabled')) @can('set-prices')<livewire:note-import :type="$type" :key="'note-import-'.$type" />@endcan @endif
@if($noteFilled)<div class="alert" role="status">Isian dari nota sudah masuk. Pembayaran diatur ulang ke Bayar nanti. Periksa isian, pilih pembayaran yang sesuai, lalu simpan.</div>@endif
<form wire:submit="save('final')" class="quick-entry" novalidate x-data="{ productsExpanded: false }" x-on:quick-entry-saved.window="productsExpanded = false; $nextTick(() => { $refs.products.focus({preventScroll:true}); $refs.products.scrollIntoView({block:'center',behavior:'instant'}); })" x-on:party-cleared.window="$nextTick(() => $refs.peopleSearch?.focus({preventScroll:true}))" x-on:product-selected.window="productsExpanded = false; $nextTick(() => { const input = $el.querySelector('[data-weight-index=&quot;' + $event.detail.index + '&quot;]') || $el.querySelectorAll('[data-weight-input]')[$event.detail.index]; if (input) { input.focus({preventScroll:true}); input.scrollIntoView({block:'center', behavior:'instant'}); } })">
    @php
        $isPurchase = $type === 'purchase';
        $partyLabel = $isPurchase ? 'Petani' : 'Pembeli';
        $saveLabel = $isPurchase ? 'Simpan sayur masuk' : 'Simpan pengiriman';
        $deduction = '0.00'; $paid = '0.00';
        try { $deduction = $isPurchase ? \App\Support\Decimal::input($form['deduction'] ?: '0') : '0.00'; } catch (\Illuminate\Validation\ValidationException $e) {}
        try { $paid = match ($paymentChoice) { 'now' => bccomp($total,$deduction,2) >= 0 ? bcsub($total,$deduction,2) : '0.00', 'part' => \App\Support\Decimal::input($form['paid'] ?: '0'), default => '0.00' }; } catch (\Illuminate\Validation\ValidationException $e) {}
        $remaining = bcsub(bcsub($total,$deduction,2),$paid,2);
    @endphp
    @if($isPurchase)<nav class="entry-master-shortcuts" aria-label="Master penerimaan">@can('manage')<a wire:navigate href="{{ route('master.index','farmers') }}"><x-icon name="users"/>Data petani</a>@endcan @can('set-prices')<a wire:navigate href="{{ route('master.index','products') }}"><x-icon name="leaf"/>Data sayur</a>@endcan</nav>@endif
    @if($lastSavedId)
    <div class="quick-saved" role="status"><div><strong>Tersimpan: {{ $lastSavedNumber }}</strong><p>{{ $lastSavedStatus === 'draft' ? 'Catatan sementara tersimpan. Stok dan uang belum berubah.' : 'Siap mencatat transaksi berikutnya.' }}</p></div><div class="row"><a class="btn secondary small" href="{{ route('documents.show',$lastSavedId) }}" target="_blank" rel="noopener">Lihat nota</a>@if($lastSavedStatus==='final')<a class="btn secondary small" href="{{ route('documents.print',$lastSavedId) }}" target="_blank" rel="noopener"><x-icon name="print"/> Cetak nota</a>@else<a class="btn secondary small" href="{{ route('documents.edit',$lastSavedId) }}">Lanjutkan catatan</a>@endif</div></div>
    @endif
    @if($errors->any())<div class="alert error" role="alert" tabindex="-1" x-init="$nextTick(() => { $el.focus({preventScroll:true}); $el.scrollIntoView({block:'start',behavior:'instant'}); })"><strong>Periksa isian sebelum menyimpan.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="quick-workspace">
        @include('livewire.entry-party')
        <section class="quick-goods" data-testid="quick-goods" aria-labelledby="quick-goods-title">
            <div class="quick-panel-heading quick-goods-heading"><div><h2 id="quick-goods-title">Pilih sayur</h2></div><label class="field quick-product-search"><span class="sr-only">Cari sayur</span><input type="search" wire:model.live.debounce.200ms="productSearch" x-on:input="productsExpanded = false" placeholder="Cari sayur…"></label>@can('set-prices')<button type="button" class="btn secondary small quick-daily-prices" aria-label="Harga {{ $isPurchase ? 'beli' : 'jual' }} hari ini" x-on:click="$dispatch('open-daily-prices', { date: $wire.form.operational_date, side: '{{ $isPurchase ? 'buy' : 'sell' }}' })"><x-icon name="edit"/>Harga</button>@endcan</div>
            <div class="quick-products" id="quick-product-options" :class="{ 'is-expanded': productsExpanded || $wire.productSearch.trim() !== '' }" x-ref="products" tabindex="-1" aria-label="Pilihan sayur">
            @forelse($visibleProducts as $product)
                @php
                    $selected=collect($form['items'])->contains(fn($item)=>$product->grades->contains('id',$item['product_grade_id']));
                @endphp
                <button type="button" @class(['quick-product','is-selected'=>$selected]) wire:click="selectProduct({{ $product->id }})" wire:key="quick-product-{{ $product->id }}" aria-label="Pilih {{ $product->name }}" aria-pressed="{{ $selected?'true':'false' }}"><img src="{{ $product->image_url }}" alt="" width="48" height="48" loading="lazy"><span><strong>{{ $product->name }}</strong><small>{{ number_format((float)$product->grades->sum(fn($g)=>$stocks[$g->id]??0),2,',','.') }} kg</small></span></button>
            @empty<p class="small muted">Sayur tidak ditemukan. Coba nama lain.</p>@endforelse
            </div>
            @if($visibleProducts->count()>6)<button type="button" class="quick-catalog-toggle text-action" x-show="$wire.productSearch.trim() === ''" x-on:click="productsExpanded = !productsExpanded" :aria-expanded="productsExpanded" aria-controls="quick-product-options" x-text="productsExpanded ? 'Tampilkan lebih sedikit' : 'Lihat semua sayur ({{ $visibleProducts->count() }})'">Lihat semua sayur ({{ $visibleProducts->count() }})</button>@endif
            <div class="quick-lines">
            <div class="quick-order-heading"><h2>{{ $isPurchase?'Rincian sayur masuk':'Rincian pengiriman' }}</h2>@if(count($form['items']))<span class="small muted">{{ count($form['items']) }} baris</span>@endif</div>
            @if($isPurchase)
                @include('livewire.quick-receiving-items')
            @else
            @if(count($form['items']))<div class="quick-lines-heading" aria-hidden="true"><span>Sayur / kualitas</span><span>Berat (kg)</span><span>Harga / kg</span><span>Jumlah</span><span></span></div>@endif
            @forelse($form['items'] as $index=>$item)
                @php
                    $grade=$grades->get($item['product_grade_id']); $subtotal='0.00';
                    try { $subtotal=\App\Support\Decimal::total(\App\Support\Decimal::input($item['quantity'],3),\App\Support\Decimal::input($item['price'])); } catch (\Illuminate\Validation\ValidationException $e) {}
                @endphp
                <div class="quick-line" wire:key="quick-line-{{ $index }}">
                    <div class="quick-line-name"><strong>{{ $grade?->product->name ?? 'Sayur nonaktif' }}</strong>@if($grade && $grade->product->grades->count()>1)<label class="field"><span class="sr-only">Kualitas {{ $grade->product->name }}</span><select wire:model.live="form.items.{{ $index }}.product_grade_id">@foreach($grade->product->grades as $choice)<option value="{{ $choice->id }}">{{ $choice->name }}</option>@endforeach</select></label><button type="button" class="text-action" wire:click="selectProduct({{ $grade->product_id }},true)">Tambah kualitas lain</button>@else<span class="small muted">{{ $grade?->name }}</span>@endif
                        @if($isPurchase)<label class="field quick-weight-mode"><span class="sr-only">Jenis berat {{ $grade?->product->name }}</span><select wire:model.live="form.items.{{ $index }}.weight_mode"><option value="net">Berat bersih</option><option value="gross">Berat kotor</option></select></label>@error('form.items.'.$index.'.weight_mode')<span class="negative">{{ $message }}</span>@enderror @endif
                    </div>
                    <div class="quick-line-weight">
                        @if($isPurchase && ($item['weight_mode']??'net')==='gross')
                        <label class="field"><span>Kotor (kg)</span><input data-weight-input wire:model.live.debounce.250ms="form.items.{{ $index }}.gross_quantity" inputmode="decimal" placeholder="0" aria-label="Berat kotor {{ $grade?->product->name }}" @error('form.items.'.$index.'.gross_quantity') aria-invalid="true" @enderror>@error('form.items.'.$index.'.gross_quantity')<span class="negative">{{ $message }}</span>@enderror</label>
                        @endif
                        <label class="field"><span @class(['quick-input-label'=>!$isPurchase || ($item['weight_mode']??'net')!=='gross'])>{{ $isPurchase?'Bersih (kg)':'Berat (kg)' }}</span><input @if(!$isPurchase || ($item['weight_mode']??'net')!=='gross') data-weight-input @endif wire:model.live.debounce.250ms="form.items.{{ $index }}.quantity" inputmode="decimal" placeholder="{{ $isPurchase && ($item['weight_mode']??'net')==='gross'?'Wajib diisi':'0' }}" aria-label="{{ $isPurchase && ($item['weight_mode']??'net')==='gross'?'Berat bersih':'Berat' }} {{ $grade?->product->name }}" @error('form.items.'.$index.'.quantity') aria-invalid="true" @enderror>@error('form.items.'.$index.'.quantity')<span class="negative">{{ $message }}</span>@enderror</label>
                    </div>
                    <div class="quick-line-price"><label class="field"><span class="quick-input-label">Harga / kg (Rp)</span><input wire:model.live.debounce.250ms="form.items.{{ $index }}.price" inputmode="decimal" placeholder="Isi harga" aria-label="Harga {{ $grade?->product->name }}" @cannot('set-prices') readonly @endcannot @error('form.items.'.$index.'.price') aria-invalid="true" @enderror>@error('form.items.'.$index.'.price')<span class="negative">{{ $message }}</span>@enderror</label>@can('set-prices')<div class="quick-price-actions">@if($grade)<button type="button" class="text-action quick-inline-price" title="Harga harian" x-on:click="$dispatch('open-daily-prices', { date: $wire.form.operational_date, side: '{{ $isPurchase ? 'buy' : 'sell' }}', productId: {{ $grade->product_id }} })" aria-label="Atur harga harian {{ $grade->product->name }}"><x-icon name="calendar"/></button>@endif @if(($item['price_mode']??'daily')==='custom')<span class="quick-custom-price">Harga nota ini</span><button type="button" class="text-action" wire:click="useDailyPrice({{ $index }})">Pakai harga harian</button>@endif</div>@endcan</div>
                    <div class="quick-line-total"><span class="small muted">Jumlah</span><strong>@rupiah($subtotal)</strong></div>
                    <button type="button" class="btn ghost quick-remove" wire:click="removeItem({{ $index }})" aria-label="Hapus {{ $grade?->product->name }}"><x-icon name="trash"/></button>
                    @if($isPurchase && ($item['weight_mode']??'net')==='gross')
                    <div class="quick-weight-summary" data-testid="weight-summary-{{ $index }}" aria-live="polite">
                        @if(($weightDifferences[$index]??null)!==null)
                            @if(bccomp($weightDifferences[$index],'0',3)>=0)<span>Selisih kotor − bersih</span><strong>{{ number_format((float)$weightDifferences[$index],3,',','.') }} kg</strong><small>Stok dan nilai beli memakai berat bersih.</small>
                            @else<span class="negative">Berat bersih tidak boleh melebihi berat kotor.</span>@endif
                        @else<span>Lengkapi berat kotor dan bersih.</span><small>Bisa simpan sementara jika berat bersih belum diketahui.</small>@endif
                    </div>
                    @endif
                </div>
            @empty<div class="quick-empty"><x-icon name="box"/><p>Belum ada sayur dipilih.<br>Pilih sayur di atas, lalu isi berat dan harga.</p></div>@endforelse
            @endif
            </div>
            <div class="quick-settlement">
                <div class="quick-payment-fields"><label class="field quick-payment-method">Pembayaran<select wire:model.live="paymentChoice">@foreach(['later'=>'Bayar nanti','part'=>'Bayar sebagian','now'=>'Lunas'] as $choice=>$text)<option value="{{ $choice }}">{{ $text }}</option>@endforeach</select></label>
                    <div class="quick-payment-inputs">
                        @if($paymentChoice==='part')<label class="field">Uang {{ $isPurchase?'dibayar':'diterima' }} (Rp)<input wire:model.live.debounce.250ms="form.paid" inputmode="decimal" placeholder="Contoh: 50000"></label>@endif
                        @if($isPurchase && $selectedParty && bccomp($farmerDebt,'0',2)>0)<label class="field">Potongan kasbon (Rp)<input wire:model.live.debounce.250ms="form.deduction" inputmode="decimal"><span class="muted">Sisa kasbon @rupiah($farmerDebt)</span></label>@endif
                    </div>
                    <details class="quick-notes" @if(trim((string)($form['notes']??''))!=='') open @endif><summary>Catatan tambahan</summary><label class="field"><span class="sr-only">Catatan</span><textarea wire:model="form.notes" placeholder="Catatan transaksi (opsional)"></textarea></label></details>
                </div>
                <div class="quick-totals"><div><span>Total nota</span><strong class="quick-grand-total">@rupiah($total)</strong></div>@if($paymentChoice!=='later' || bccomp($deduction,'0',2)>0)<div><span>{{ $isPurchase?'Dibayar':'Diterima' }}</span><strong>@rupiah($paid)</strong></div>@if(bccomp($deduction,'0',2)>0)<div><span>Potongan kasbon</span><strong>@rupiah($deduction)</strong></div>@endif<div class="quick-balance"><span>{{ $isPurchase?'Sisa hak petani':'Sisa tagihan' }}</span><strong>@rupiah($remaining)</strong></div>@endif</div>
            </div>
            <x-entry-actions :save-label="$saveLabel" :total="$total"/>
        </section>
    </div>
</form>
</div>
