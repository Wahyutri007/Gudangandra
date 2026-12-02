<?php

namespace App\Support;

use App\Models\User;

class MenuCatalog
{
    private const TRANSACTIONS = [
        'purchase' => ['Sayur masuk', 'Catat sayur dari petani', 'in', 'Pencatatan'],
        'sale' => ['Kirim sayur', 'Catat sayur untuk pembeli', 'out', 'Pencatatan'],
        'return' => ['Sayur kembali', 'Catat sayur yang dikembalikan', 'in', 'Pencatatan'],
        'harvest' => ['Catat panen', 'Sayur dari ladang sendiri', 'leaf', 'Pencatatan'],
        'advance' => ['Kasbon petani', 'Catat uang pinjaman petani', 'wallet', 'Pembayaran'],
        'fertilizer' => ['Pupuk untuk petani', 'Catat pupuk dan utang petani', 'leaf', 'Pembayaran'],
        'customer_receipt' => ['Catat pembayaran pembeli', 'Terima pembayaran sayur', 'wallet', 'Pembayaran'],
        'farmer_payment' => ['Bayar petani', 'Bayar hasil panen petani', 'wallet', 'Pembayaran'],
        'farmer_repayment' => ['Pelunasan petani', 'Terima pembayaran kasbon', 'wallet', 'Pembayaran'],
        'vendor_payment' => ['Bayar toko pupuk', 'Bayar utang pembelian pupuk', 'wallet', 'Pembayaran'],
        'expense' => ['Biaya gudang', 'Catat pengeluaran usaha', 'wallet', 'Pembayaran'],
        'transfer' => ['Pindah uang', 'Pindahkan uang antar kas dan rekening', 'wallet', 'Pembayaran'],
        'loss' => ['Sayur rusak', 'Catat sayur yang tidak dapat dijual', 'box', 'Pencatatan'],
        'write_down' => ['Ubah nilai stok', 'Catat penurunan nilai sayur', 'box', 'Pencatatan'],
        'adjustment' => ['Perbaiki stok', 'Sesuaikan jumlah sayur di gudang', 'box', 'Pencatatan'],
        'farm_expense' => ['Biaya ladang', 'Catat kebutuhan ladang sendiri', 'leaf', 'Pembayaran'],
        'farm_close' => ['Selesaikan tanam', 'Tutup periode tanam ladang', 'leaf', 'Pencatatan'],
        'payroll' => ['Catat gaji', 'Hitung gaji karyawan', 'users', 'Pembayaran'],
        'payroll_payment' => ['Bayar gaji tersimpan', 'Bayarkan gaji yang belum diambil', 'wallet', 'Pembayaran'],
        'employee_advance' => ['Kasbon karyawan', 'Catat pinjaman karyawan', 'wallet', 'Pembayaran'],
        'employee_repayment' => ['Pelunasan karyawan', 'Terima pembayaran kasbon karyawan', 'wallet', 'Pembayaran'],
        'opening' => ['Saldo awal', 'Catat saldo sebelum memakai aplikasi', 'wallet', 'Pengaturan'],
        'reversal' => ['Koreksi catatan', 'Koreksi transaksi yang sudah dicatat', 'box', 'Pencatatan'],
    ];

    private const PAGES = [
        'inventory' => ['Stok sayur', 'Lihat sayur yang masih tersedia', 'box', 'Pencatatan', 'inventory', [], null],
        'farmers' => ['Data petani', 'Nama dan kontak petani', 'users', 'Data usaha', 'master.index', ['kind' => 'farmers'], 'manage'],
        'customers' => ['Data pembeli', 'Nama dan kontak pembeli', 'users', 'Data usaha', 'master.index', ['kind' => 'customers'], 'manage'],
        'vendors' => ['Data toko pupuk', 'Nama dan kontak toko pupuk', 'users', 'Data usaha', 'master.index', ['kind' => 'vendors'], 'manage'],
        'employees' => ['Data karyawan', 'Nama dan kontak karyawan', 'users', 'Data usaha', 'master.index', ['kind' => 'employees'], 'manage'],
        'products' => ['Data sayur', 'Jenis sayur dan kualitasnya', 'leaf', 'Data usaha', 'master.index', ['kind' => 'products'], 'set-prices'],
        'grades' => ['Kualitas sayur', 'Kelompok kualitas setiap sayur', 'leaf', 'Data usaha', 'master.index', ['kind' => 'grades'], 'set-prices'],
        'prices' => ['Harga sayur', 'Atur harga beli dan jual', 'wallet', 'Data usaha', 'master.index', ['kind' => 'prices'], 'set-prices'],
        'cash' => ['Kas dan rekening', 'Tempat menyimpan uang usaha', 'wallet', 'Data usaha', 'master.index', ['kind' => 'cash'], 'manage'],
        'farms' => ['Data ladang', 'Ladang dan tanaman milik sendiri', 'leaf', 'Data usaha', 'master.index', ['kind' => 'farms'], 'manage'],
        'categories' => ['Jenis biaya', 'Kelompok pengeluaran usaha', 'wallet', 'Data usaha', 'master.index', ['kind' => 'categories'], 'manage'],
        'reports' => ['Laporan', 'Lihat hasil usaha dan keuangan', 'chart', 'Laporan', 'reports', [], 'reports'],
        'farm-reports' => ['Laporan ladang', 'Biaya dan hasil ladang sendiri', 'chart', 'Laporan', 'farms.dashboard', [], 'reports'],
        'forecasts' => ['Perkiraan harga', 'Lihat perkiraan dari catatan gudang', 'chart', 'Laporan', 'forecasts', [], 'reports'],
        'crops' => ['Riwayat panen', 'Hasil panen petani dan ladang sendiri', 'leaf', 'Laporan', 'crops.index', [], 'reports'],
        'closings' => ['Tutup buku', 'Periksa dan tutup catatan harian', 'wallet', 'Laporan', 'closings', [], 'reports'],
        'collections' => ['Tagih pembeli', 'Lihat pembayaran yang belum diterima', 'wallet', 'Pembayaran', 'collections', [], 'reports'],
        'farmer-payments' => ['Hak petani', 'Lihat hasil panen yang belum dibayar', 'wallet', 'Pembayaran', 'collections', ['direction' => 'farmer'], 'reports'],
        'users' => ['Akun pengguna', 'Atur admin dan kasir', 'users', 'Pengaturan', 'master.index', ['kind' => 'users'], 'manage'],
        'settings' => ['Pengaturan', 'Printer dan cadangan data', 'settings', 'Pengaturan', 'settings', [], 'manage'],
        'legacy' => ['Arsip lama', 'Lihat data aplikasi sebelumnya', 'box', 'Pengaturan', 'legacy', [], 'manage'],
        'getting-started' => ['Persiapan gudang', 'Siapkan data awal usaha', 'settings', 'Bantuan', 'getting-started', [], 'manage'],
        'guide' => ['Cara pakai', 'Panduan memakai aplikasi', 'box', 'Bantuan', 'guide', [], null],
    ];

    public static function forUser(User $user): array
    {
        if (! $user->active || (! $user->isAdmin() && ! $user->isCashier())) {
            return [];
        }

        $menus = [];
        foreach (self::TRANSACTIONS as $id => [$label, $description, $icon, $group]) {
            if ($user->can('transact', $id)) {
                $menus[] = compact('id', 'label', 'description', 'icon', 'group') + ['url' => route('transactions.create', $id)];
            }
        }
        foreach (self::PAGES as $id => [$label, $description, $icon, $group, $route, $parameters, $ability]) {
            if ($ability === null || $user->can($ability)) {
                $menus[] = compact('id', 'label', 'description', 'icon', 'group') + ['url' => route($route, $parameters)];
            }
        }

        return $menus;
    }

    public static function favorites(User $user): array
    {
        $menus = array_column(self::forUser($user), null, 'id');
        $preferences = $user->favorite_menus ?? ($user->can('reports')
            ? ['purchase', 'sale', 'farmers', 'products', 'prices', 'reports', 'farms', 'payroll']
            : ['purchase', 'sale', 'return', 'harvest']);
        $favorites = [];
        foreach (is_array($preferences) ? $preferences : [] as $id) {
            if (is_string($id) && isset($menus[$id])) {
                $favorites[$id] = $menus[$id];
            }
        }

        return array_values($favorites);
    }
}
