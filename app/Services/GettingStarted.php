<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class GettingStarted
{
    public function steps(): array
    {
        $farmers = Party::where('type', 'farmer')->where('active', true)->count();
        $products = Product::where('active', true)->whereHas('grades', fn ($q) => $q->where('active', true))->count();
        $customers = Party::where('type', 'customer')->where('active', true)->count();
        $cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->count();
        $hasEntries = Document::whereNotNull('finalized_at')->exists();
        $zeroStart = DB::table('settings')->where('key', 'onboarding_zero_start')->value('value') === 'acknowledged';

        return [
            ['key' => 'suppliers', 'title' => 'Isi supplier / petani dahulu', 'description' => 'Daftarkan orang yang memasok sayur. Nama ini dipakai pada barang masuk dan pembayaran hak supplier.', 'done' => $farmers > 0, 'note' => $farmers.' supplier aktif', 'url' => route('master.index', 'farmers')],
            ['key' => 'products', 'title' => 'Periksa daftar sayur', 'description' => 'Sayur bawaan sudah disiapkan. Tambahkan jenis lain atau ganti foto bila perlu. Berat menggunakan kilogram.', 'done' => $products > 0, 'note' => $products.' jenis sayur siap dipilih', 'url' => route('master.index', 'products')],
            ['key' => 'customers', 'title' => 'Isi pembeli / toke', 'description' => 'Daftarkan orang yang membeli sayur. Nama ini dipakai untuk pengiriman, nota, dan tagihan.', 'done' => $customers > 0, 'note' => $customers.' pembeli aktif', 'url' => route('master.index', 'customers')],
            ['key' => 'cash', 'title' => 'Uang gudang', 'description' => 'Catatan uang gudang dipakai otomatis pada transaksi. Tidak perlu memilih kas atau rekening. Saldo awal tetap harus sesuai uang yang benar-benar ada.', 'done' => $cash > 0, 'note' => $cash > 0 ? 'Catatan uang siap dipakai' : 'Catatan uang belum aktif', 'url' => route('transactions.create', 'opening')],
            ['key' => 'balances', 'title' => 'Periksa uang, stok, dan tagihan awal', 'description' => 'Usaha yang sudah berjalan perlu memasukkan saldo sebenarnya agar uang, stok, utang, dan piutang tidak terhitung dua kali.', 'done' => $hasEntries || $zeroStart, 'note' => $hasEntries ? 'Sudah ada pembukuan; periksa kecocokan saldo' : ($zeroStart ? 'Dikonfirmasi mulai tanpa saldo lama' : 'Belum diperiksa'), 'url' => route('transactions.create', 'opening')],
        ];
    }

    public function summary(): array
    {
        $steps = collect($this->steps());

        return ['steps' => $steps->all(), 'done' => $steps->where('done', true)->count(), 'total' => $steps->count(), 'next' => $steps->firstWhere('done',false)];
    }
}
