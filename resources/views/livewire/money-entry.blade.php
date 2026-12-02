<form wire:submit="save('final')" class="money-entry quick-entry-root" x-data x-on:party-selected.window="$nextTick(() => { $refs.amount.focus({preventScroll:true}); $refs.amount.select(); $refs.amount.scrollIntoView({block:'center',behavior:'instant'}); })" x-on:party-cleared.window="$nextTick(() => $refs.peopleSearch?.focus({preventScroll:true}))">
    @php
        $partyLabel = match($this->partyType()) { 'farmer'=>'Supplier / petani', 'employee'=>'Karyawan', default=>'Pembeli' };
        $isPayroll = $type==='payroll';
        $hasBalance = in_array($type,['customer_receipt','farmer_payment','farmer_repayment','payroll_payment','employee_repayment']);
        $saveLabel = ['customer_receipt'=>'Simpan uang diterima','farmer_payment'=>'Simpan pembayaran petani','expense'=>'Simpan pengeluaran','advance'=>'Simpan kasbon','farmer_repayment'=>'Simpan pelunasan','payroll'=>'Simpan gaji','payroll_payment'=>'Simpan pengambilan gaji','employee_advance'=>'Simpan kasbon karyawan','employee_repayment'=>'Simpan pelunasan karyawan'][$type];
        $due = match($type) { 'farmer_repayment'=>$farmerDebt, 'employee_repayment'=>$employeeDebt, default=>\App\Support\Decimal::sum($invoices->map(fn($invoice)=>$collections->due($invoice))) };
        $discount = '0.00';
        try { $discount = $type==='customer_receipt' ? \App\Support\Decimal::input($form['deduction'] ?: '0') : '0.00'; } catch (\Illuminate\Validation\ValidationException $error) {}
        $remaining = bcsub(bcsub($due,$total,2),$discount,2);
        $payrollDeduction = '0.00'; $payrollPaid = '0.00';
        if ($isPayroll) {
            try {
                $payrollDeduction = \App\Support\Decimal::input($form['deduction'] ?: '0');
                $payrollPaid = match($paymentChoice) { 'now'=>bcsub($total,$payrollDeduction,2), 'part'=>\App\Support\Decimal::input($form['paid'] ?: '0'), default=>'0.00' };
            } catch (\Illuminate\Validation\ValidationException $error) {}
        }
        $savedWage = bcsub(bcsub(bcadd($due,$total,2),$payrollPaid,2),$payrollDeduction,2);
    @endphp
    @if($errors->any())<div class="alert error" role="alert" tabindex="-1" x-init="$nextTick(() => { $el.focus({preventScroll:true}); $el.scrollIntoView({block:'start',behavior:'instant'}); })"><strong>Periksa isian.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div @class(['money-workspace','without-party'=>!$this->partyType()])>
        @if($this->partyType()) @include('livewire.entry-party') @endif
        <section class="card money-fields">
            <div class="money-fields-grid">
                <label class="field money-amount">{{ $isPayroll ? 'Jumlah gaji (Rp)' : 'Jumlah uang (Rp)' }}<input x-ref="amount" wire:model.live.debounce.250ms="form.amount" aria-label="{{ $isPayroll ? 'Jumlah gaji (Rp)' : 'Jumlah uang (Rp)' }}" inputmode="decimal" placeholder="0" @error('form.amount') aria-invalid="true" aria-describedby="money-amount-error" @enderror>@error('form.amount')<span class="negative" id="money-amount-error">{{ $message }}</span>@enderror</label>
                @if($type==='expense')<label class="field">Untuk keperluan apa?<select wire:model="form.category_id" @error('form.category_id') aria-invalid="true" @enderror><option value="">Pilih keperluan</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select>@error('form.category_id')<span class="negative">{{ $message }}</span>@enderror</label><label class="field">Tanggal transaksi<input type="date" wire:model.live="form.operational_date" max="{{ today()->toDateString() }}"></label>@endif
            </div>
            @if($isPayroll)
                <div class="money-fields-grid gap">
                    <label class="field">Jenis gaji & penanggung biaya<select wire:model.live="form.payroll_allocation" aria-label="Jenis gaji & penanggung biaya">@foreach(\App\Services\Payrolls::ALLOCATIONS as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                    @if(($form['payroll_allocation']??'warehouse')!=='warehouse')<label class="field">Ladang tempat bekerja<select wire:model.live="form.farm_id" aria-label="Ladang tempat bekerja" @error('form.farm_id') aria-invalid="true" @enderror><option value="">Pilih ladang</option>@foreach($payrollFarms as $farm)<option value="{{ $farm->id }}">{{ $farm->name }}</option>@endforeach</select>@error('form.farm_id')<span class="negative">{{ $message }}</span>@enderror</label>@endif
                </div>
                <label class="field gap">Pembayaran gaji<select wire:model.live="paymentChoice"><option value="later">Simpan dulu</option><option value="now">Bayar langsung</option><option value="part">Bayar sebagian</option></select></label>
                @if($paymentChoice==='part')<label class="field gap">Dibayar sekarang (Rp)<input wire:model.live.debounce.250ms="form.paid" inputmode="decimal" placeholder="0"></label>@endif
                @if($selectedParty)<div class="money-balance">
                    @if(bccomp($due,'0',2)>0)<div><span>Gaji belum diambil</span><strong>@rupiah($due)</strong><a class="text-action" href="{{ route('transactions.create',['type'=>'payroll_payment','party'=>$selectedParty->id]) }}">Ambil gaji tersimpan</a></div>@endif
                    @if($paymentChoice!=='later')<div><span>Dibayar sekarang</span><strong>@rupiah($payrollPaid)</strong></div>@endif
                    <div class="money-remaining"><span>Gaji tersimpan setelah dicatat</span><strong>@rupiah($savedWage)</strong></div>
                </div>@endif
                @if(bccomp($employeeDebt,'0',2)>0 || $form['deduction'] || $errors->has('form.deduction'))
                    <details class="entry-disclosure" @if(bccomp($payrollDeduction,'0',2)!==0 || $errors->has('form.deduction')) open @endif><summary>Potongan kasbon (jika disepakati)</summary><p class="small muted">Sisa kasbon karyawan: @rupiah($employeeDebt). Potongan tidak otomatis.</p><label class="field">Potongan kasbon (Rp)<input wire:model.live.debounce.250ms="form.deduction" inputmode="decimal" placeholder="0"></label></details>
                @endif
            @endif
            @if($hasBalance && $selectedParty)
                <div class="money-balance">
                    <div><span>{{ ['customer_receipt'=>'Pembeli belum bayar','farmer_payment'=>'Belum dibayar ke petani','farmer_repayment'=>'Sisa kasbon','payroll_payment'=>'Gaji belum diambil','employee_repayment'=>'Sisa kasbon karyawan'][$type] }}</span><strong>@rupiah($due)</strong><button type="button" class="text-action" wire:click="payFull">{{ $type==='payroll_payment'?'Ambil semua':'Isi jumlah pelunasan' }}</button></div>
                    @if($type==='customer_receipt' && bccomp($discount,'0',2)>0)<div><span>Potongan toke</span><strong>@rupiah($discount)</strong></div>@endif
                    <div @class(['money-remaining','negative'=>bccomp($remaining,'0',2)<0])><span>{{ $type==='payroll_payment'?'Sisa gaji tersimpan':'Sisa setelah pembayaran' }}</span><strong>@rupiah($remaining)</strong></div>
                </div>
                @if($invoices->isNotEmpty())<details class="entry-disclosure"><summary>{{ $invoices->count() }} nota belum lunas</summary><div class="money-invoices">@foreach($invoices as $invoice)<div class="total-row small"><a class="positive" href="{{ route('documents.show',$invoice) }}" target="_blank" rel="noopener">{{ $invoice->number }}</a><strong>@rupiah($collections->due($invoice))</strong></div>@endforeach</div></details>@endif
            @endif
            @if($type==='employee_advance' && $selectedParty)<p class="small muted gap">Kasbon karyawan saat ini: @rupiah($employeeDebt). Gaji tersimpan tetap terpisah.</p>@endif
            @if($type==='customer_receipt')
                <details class="entry-disclosure" @if(bccomp($discount,'0',2)!==0 || $errors->has('form.deduction')) open @endif><summary>Potongan toke</summary><div class="stack"><label class="field">Potongan toke (Rp)<input wire:model.live.debounce.250ms="form.deduction" inputmode="decimal" placeholder="0"></label><p class="muted small">Uang diterima + potongan mengurangi tagihan. Potongan tidak menambah kas.</p></div></details>
            @endif
            @if(in_array($type,['expense','advance']))
                @if($type==='advance')<details class="entry-disclosure" @if($form['category_id']) open @endif><summary>Keperluan kasbon (opsional)</summary><label class="field"><span class="sr-only">Keperluan kasbon</span><select wire:model="form.category_id"><option value="">Tidak diisi</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label></details>@endif
                @can('manage')<details class="entry-disclosure" @if($errors->has('newCategory')) open @endif><summary>Tambah keperluan lainnya</summary><div class="money-new-category"><label class="field">Nama keperluan baru<input wire:model="newCategory" maxlength="150" placeholder="Contoh: beli goni"></label><button type="button" class="btn secondary" wire:click="createCategory" wire:loading.attr="disabled">Tambah keperluan</button></div></details>@endcan
            @endif
            <details class="entry-disclosure" @if(trim((string)($form['notes']??''))!=='' || bccomp($discount,'0',2)>0) open @endif><summary>Catatan tambahan</summary><label class="field"><span class="sr-only">{{ $type==='customer_receipt'?'Alasan potongan / catatan (opsional)':'Catatan' }}</span><textarea wire:model="form.notes" maxlength="2000" placeholder="Catatan transaksi (opsional)"></textarea></label></details>
        </section>
    </div>
    <x-entry-actions :save-label="$saveLabel" :total="$total" class="money-actions"/>
</form>
