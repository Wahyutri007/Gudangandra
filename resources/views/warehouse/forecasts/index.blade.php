<x-layout title="Prediksi gudang">
    <x-page-header title="Prediksi gudang" description="Otomatis dari harga transaksi, barang masuk, penjualan, dan hasil panen yang tercatat.">
        <a class="btn secondary" href="{{ route('crops.index') }}">Riwayat pasokan & panen</a>
    </x-page-header>
    <livewire:forecast-dashboard/>
</x-layout>
