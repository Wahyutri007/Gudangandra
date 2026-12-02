<x-layout title="Data sayur">
    <x-page-header title="Data sayur" description="Kelola nama sayur, kualitas, dan harga yang berlaku."/>
    <x-master-tabs :kind="request()->route('kind')"/>
    <livewire:product-workspace :product-id="$productId" :grade-id="$gradeId" :search="$search"/>
</x-layout>
