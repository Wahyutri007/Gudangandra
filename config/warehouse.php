<?php

return [
    'simulation' => (bool) env('WAREHOUSE_SIMULATION', false),
    'types' => [
        'purchase' => 'Sayur masuk', 'sale' => 'Kirim sayur',
        'advance' => 'Kasbon petani', 'fertilizer' => 'Kasbon pupuk',
        'customer_receipt' => 'Pembayaran pembeli', 'farmer_payment' => 'Bayar petani',
        'farmer_repayment' => 'Terima pelunasan petani', 'vendor_payment' => 'Bayar toko pupuk',
        'expense' => 'Pengeluaran gudang', 'transfer' => 'Transfer kas / bank',
        'loss' => 'Kerugian barang', 'write_down' => 'Penurunan nilai stok',
        'adjustment' => 'Sesuaikan stok', 'return' => 'Sayur kembali',
        'farm_expense' => 'Biaya ladang', 'harvest' => 'Panen ladang sendiri',
        'farm_close' => 'Biaya akhir periode ladang',
        'payroll' => 'Catat gaji', 'payroll_payment' => 'Ambil gaji tersimpan',
        'employee_advance' => 'Kasbon karyawan', 'employee_repayment' => 'Pelunasan karyawan',
        'opening' => 'Saldo awal', 'reversal' => 'Koreksi / pembatalan',
    ],
    'party_types' => ['farmer' => 'Petani', 'customer' => 'Pembeli', 'vendor' => 'Toko pupuk', 'employee' => 'Karyawan'],
    'owner_types' => ['opening', 'reversal', 'loss', 'write_down', 'adjustment', 'farm_close'],
    'warehouse_types' => ['purchase', 'sale', 'return', 'harvest'],
];
