# Sisa gudang harian

**Goal:** Memperlihatkan perbandingan sayur masuk dan penjualan per hari, agar sisa dapat dijual berikutnya atau dicatat rugi saat tidak bisa dijual.

**Keputusan pengguna:** Sisa tetap stok; tandai rugi jika akhirnya tidak bisa dijual. Penutupan hari tidak otomatis membuang stok.

**Pendekatan:** Perluas Beranda dan Stok gudang yang sudah ada. Gunakan pergerakan stok final sebagai sumber, bukan selisih uang beli/jual atau jumlah nota. Pencatatan penjualan dan kerugian tetap melalui formulir dan layanan FIFO yang sudah ada. Tidak perlu tabel atau dependensi baru.

**Perhitungan:** Stok awal + penerimaan − penjualan bersih − kerusakan + retur/koreksi lain = stok akhir. Nilai sisa memakai modal batch; kerugian memakai modal FIFO. Draft tidak dihitung. Posisi tanggal lama tidak berubah ketika sisa terjual pada hari berikutnya. Supplier tetap berhak atas nilai pembelian semula.

**Files:** `app/Services/Reports.php`, `app/Http/Controllers/WarehouseController.php`, `app/Livewire/TransactionForm.php`, `app/Livewire/EasyEntry.php`, `resources/views/components/stock-day.blade.php`, `resources/views/warehouse/dashboard.blade.php`, `resources/views/warehouse/inventory.blade.php`, `resources/views/livewire/transaction-form.blade.php`, `resources/css/workflow.css`, `tests/Feature/StockDayTest.php`.

- [x] Tulis dan jalankan tes gagal: masuk 100 kg, jual 70 kg, sisa 30 kg; tutup hari tidak membuat rugi.
- [x] Uji sisa dijual/dibuang hari berikutnya, stok bawaan, retur, reversal, filter dan draft.
- [x] Tambahkan laporan harian dari pergerakan stok; tampilkan ringkasan di Beranda dan perbandingan per sayur di Stok gudang.
- [x] Tambahkan tautan jual/catat rugi untuk posisi hari ini, dengan sayur/grade dan berat terisi; alasan kerugian tetap wajib dan hak akses tetap berlaku.
- [x] Jalankan suite SQLite/MySQL, build, pemeriksaan browser 320/390/768/1280 px dan peninjauan kode.
- [x] Perbarui panduan dan catatan pengujian dengan hasil aktual.

Hasil: 10 tes baru / 79 assertions; suite gabungan SQLite 110 lulus + 1 skip,
MySQL 111 lulus. Browser memverifikasi jual 20 kg dari sisa 30 kg dan rugi 10 kg
bernilai Rp50.000; hak petani tetap Rp500.000. Posisi lama hanya untuk dilihat;
tindakan menggunakan stok hari ini, dengan pemeriksaan FIFO kembali saat final.
