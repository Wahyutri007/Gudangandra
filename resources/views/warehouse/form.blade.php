@php
    $easy = in_array($type, \App\Livewire\EasyEntry::TYPES, true)
        && (in_array($type,['payroll','payroll_payment','employee_advance','employee_repayment']) || ($document ? ($document->payload['entry_mode'] ?? '') === 'simple' : request('mode') !== 'detail'));
    $label = ['purchase'=>'Sayur masuk','sale'=>'Kirim sayur','customer_receipt'=>'Terima uang pembeli','farmer_payment'=>'Bayar petani','expense'=>'Catat pengeluaran','advance'=>'Kasbon petani','farmer_repayment'=>'Terima pelunasan petani'][$type] ?? config('warehouse.types.'.$type);
    $quick = $easy && in_array($type, ['purchase','sale'], true);
    $stockCount = $type === 'adjustment' && !$document;
    if ($stockCount) $label = 'Sesuaikan stok';
@endphp
<x-layout :title="$label">
    <x-slot:mobileActions><a wire:navigate class="mobile-history" href="{{ route('transactions.index', $type) }}">Riwayat</a></x-slot:mobileActions>
    <x-page-header :title="($document ? 'Lanjutkan: ' : '').$label" :description="$type === 'farm_expense' ? 'Pilih ladang, kategori, lalu isi biaya yang dikeluarkan.' : ($stockCount ? 'Pilih sayur, isi berat sebenarnya, lalu simpan.' : ($easy ? '' : 'Penimbangan, sortir, dan rincian transaksi.'))">
        <a wire:navigate class="btn secondary" href="{{ route('transactions.index', $type) }}">Riwayat</a>
    </x-page-header>
    @if($stockCount)
        <livewire:stock-correction/>
    @elseif($quick)
        <livewire:quick-entry :type="$type" :document-id="$document?->id"/>
    @elseif($easy)
        <livewire:easy-entry :type="$type" :document-id="$document?->id"/>
    @else
        <livewire:transaction-form :type="$type" :document-id="$document?->id"/>
    @endif
</x-layout>
