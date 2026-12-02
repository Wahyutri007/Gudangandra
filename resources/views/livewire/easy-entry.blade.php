<form wire:submit="submitCurrentStep" class="easy-form guided-form" x-data x-on:wizard-step-changed.window="$nextTick(() => { const heading = document.getElementById('wizard-title'); heading?.focus({preventScroll:true}); heading?.scrollIntoView({behavior:'smooth',block:'start'}); })">
    @php
        $isGoods = in_array($type,['purchase','sale']);
        $isPurchase = $type==='purchase';
        $partyLabel = $this->partyType()==='farmer' ? 'supplier / petani' : 'pembeli / toke';
        $steps = $this->steps(); $finalStep = count($steps); $isReview = $wizardStep===$finalStep;
        $saveLabel = ['purchase'=>'Simpan sayur masuk','sale'=>'Simpan pengiriman','customer_receipt'=>'Simpan uang diterima','farmer_payment'=>'Simpan pembayaran petani','expense'=>'Simpan pengeluaran','advance'=>'Simpan kasbon','farmer_repayment'=>'Simpan pelunasan'][$type];
        $deductionAmount='0'; $paidAmount='0';
        try { $deductionAmount = $isPurchase ? \App\Support\Decimal::input($form['deduction'] ?: '0') : '0'; } catch (\Illuminate\Validation\ValidationException $e) {}
        try { $paidAmount = $paymentChoice==='now' ? (bccomp($total,$deductionAmount,2)>=0 ? bcsub($total,$deductionAmount,2) : '0') : ($paymentChoice==='part' ? \App\Support\Decimal::input($form['paid'] ?: '0') : '0'); } catch (\Illuminate\Validation\ValidationException $e) {}
        $remaining=bcsub(bcsub($total,$paidAmount,2),$deductionAmount,2);
        $hints = $isGoods ? [
            1=>$isPurchase ? 'Mulai dari siapa sayur diterima. Pilih supplier yang sudah ada atau tambahkan nama baru.' : 'Pilih siapa yang menerima kiriman agar nota dan tagihannya masuk ke orang yang benar.',
            2=>'Pilih satu atau beberapa sayur dari gambarnya. Berat dan harga diisi sesudah ini.',
            3=>'Isi berat bersih setiap sayur, lalu harga per kilogram. Jumlah uang dihitung otomatis.',
            4=>$isPurchase ? 'Catat pembayaran yang benar-benar diberikan kepada supplier.' : 'Catat uang yang diterima. Sisanya akan masuk ke daftar Tagih pembeli.',
            5=>'Periksa nama, barang, dan pembayaran sekali lagi. Stok dan uang baru dicatat setelah Anda menyimpan.',
        ] : [1=>$this->partyType() ? 'Pilih nama yang sesuai sebelum mencatat uang.' : 'Isi jumlah uang dan keperluannya.', 2=>$this->partyType() ? 'Isi uang yang benar-benar diterima atau diserahkan, lalu pilih kas atau rekening.' : 'Periksa jumlah uang sebelum disimpan.', 3=>'Periksa nama dan jumlah uang. Pembayaran akan mengurangi tagihan yang sesuai.'];
    @endphp
    <nav class="wizard-steps" aria-label="Urutan pencatatan">
        @foreach($steps as $index=>$label)
        <button type="button" wire:click="goToStep({{ $index+1 }})" wire:loading.attr="disabled" @disabled($index+1>$lastStep) @class(['wizard-step','current'=>$wizardStep===$index+1,'visited'=>$index+1<$wizardStep]) aria-current="{{ $wizardStep===$index+1 ? 'step' : 'false' }}"><span class="wizard-number">@if($index+1<$wizardStep)<x-icon name="check"/>@else{{ $index+1 }}@endif</span><span>{{ $label }}</span></button>
        @endforeach
    </nav>
    <section class="card wizard-panel" aria-labelledby="wizard-title">
        <div class="wizard-heading"><div class="eyebrow">Langkah {{ $wizardStep }} dari {{ $finalStep }}</div><h2 id="wizard-title" tabindex="-1">{{ $steps[$wizardStep-1] }}</h2><p class="muted">{{ $hints[$wizardStep] }}</p><div class="wizard-progress" role="progressbar" aria-label="Kemajuan pengisian" aria-valuemin="1" aria-valuemax="{{ $finalStep }}" aria-valuenow="{{ $wizardStep }}"><span style="width:{{ round($wizardStep/$finalStep*100) }}%"></span></div></div>
        @if($errors->any())<div class="alert error" role="alert"><strong>Lengkapi bagian ini dulu.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="wizard-body" wire:key="wizard-stage-{{ $wizardStep }}">
            @if($wizardStep===1 && $this->partyType())
                @include('livewire.easy.party')
            @elseif($isGoods && $wizardStep===2)
                @include('livewire.easy.products')
            @elseif($isGoods && $wizardStep===3)
                @include('livewire.easy.items')
            @elseif($isGoods && $wizardStep===4)
                @include('livewire.easy.payment')
            @elseif($isReview)
                @include('livewire.easy.review')
            @else
                @include('livewire.easy.amount')
            @endif
        </div>
        <div class="wizard-actions">
            @if($wizardStep>1)<button type="button" class="btn secondary" wire:click="previousStep" wire:loading.attr="disabled">← Kembali</button>@else<a class="btn secondary" href="{{ route('dashboard') }}">Ke beranda</a>@endif
            <button type="submit" class="btn wizard-next" wire:loading.attr="disabled"><span wire:loading.remove wire:target="submitCurrentStep">{{ $isReview ? $saveLabel : 'Lanjut: '.$steps[$wizardStep] }} @if(!$isReview)<span aria-hidden="true">→</span>@endif</span><span wire:loading wire:target="submitCurrentStep">{{ $isReview ? 'Menyimpan…' : 'Memeriksa…' }}</span></button>
        </div>
    </section>
    <div class="wizard-footnote"><p>Pengisian belum mengubah stok atau uang sampai tombol <strong>{{ $saveLabel }}</strong> ditekan pada langkah terakhir.</p><button type="button" class="btn ghost small" wire:click="save('draft')" wire:loading.attr="disabled">Simpan sementara & lanjut nanti</button></div>
</form>
