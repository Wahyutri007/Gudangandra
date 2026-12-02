# Harvest and Forecasts Implementation Plan

Status: kelanjutan aktif ada di docs/superpowers/plans/2026-11-28-receipt-harvest.md; pengguna mempertahankan panen dan menghapus formulir musim. Catatan di bawah adalah riwayat implementasi sebelum klarifikasi.

> For agentic workers: use executing-plans to implement task by task.

Goal: otomatisasi prediksi harga/pasokan dan pembukuan hasil panen berurutan milik petani.

Architecture: Warehouse menyimpan tautan panen per document item; FarmerCrops mengelola siklus dan rekap. Forecasts mengagregasi harga final, menguji model sederhana maju per horizon dan menyimpan hasil. ForecastSources menyinkronkan data publik di luar transaksi.

Tech Stack: Laravel 13, PHP 8.4, Livewire 4, Blade, MySQL/SQLite, existing Chart.js.

Spec: docs/superpowers/specs/2026-11-28-harvest-forecasts-design.md

## Global Constraints

- Pertahankan perubahan pengguna yang sudah ada; kerja di branch feat/harvest-forecasts tanpa commit massal.
- Migration tambahan, tanpa reset data.
- Tidak ada data contoh pada database usaha.
- Angka prediksi harus menyebut keterbatasan dan sumber; tidak ada bobot pengaruh/akurasi palsu.

## Review Focus

- Salah petani atau sayur tidak boleh mengaitkan pembelian ke musim milik pihak lain.
- Multi-grade satu panen harus direkap sekali tanpa menduplikasi uang atau perkiraan sisa.
- Draft dan transaksi dibalik tidak ikut pelatihan/hasil panen; prediksi lama tidak ditampilkan sebagai hasil baru.
- Harga acuan yang belum ada, data jarang, tanggal mendatang dan sumber gagal harus memiliki hasil yang jujur.
- Scheduler berulang tidak menambah prediksi duplikat atau menggantung transaksi.

## Task 1: Pencatatan musim dan panen

Files: migration baru; app/Models/FarmerCrop.php; app/Services/FarmerCrops.php; Warehouse.php; DocumentItem.php; tests/Feature/FarmerCropsTest.php.

Interfaces: FarmerCrops::save(User, array, ?FarmerCrop), ::summary(FarmerCrop, ?string), ::validateItem(Document, ProductGrade, array), ::supply(string, int).

- [x] Tulis dan jalankan tes gagal: ownership, grade, nomor panen, rekap final/reversal, musim selesai.
- [x] Tambahkan skema dan layanan; integrasikan finalisasi Warehouse dalam transaksi yang sama.
- [x] Jalankan tes fokus dan transaksi terkait.

## Task 2: Mesin prediksi dan sumber

Files: app/Services/Forecasts.php; app/Services/ForecastSources.php; app/Services/ForecastSignals.php; app/Support/PriceForecast.php; app/Support/SignalRegression.php; config/forecasting.php; routes/console.php; tests/Feature/ForecastsTest.php; tests/Feature/ForecastSourcesTest.php; tests/Feature/ForecastSignalsTest.php; tests/Unit/PriceForecastTest.php; tests/Unit/SignalRegressionTest.php.

Interfaces: Forecasts::refresh(bool), ::dashboard(array); ForecastSources::sync(); PriceForecast::predict(array, int, string).

- [x] Tulis dan jalankan tes gagal: backtest maju, data jarang, rentang, tanggal, idempotensi, cuaca gagal.
- [x] Implementasi model, agregasi, snapshot, status run dan sinkron hujan bulanan.
- [x] Jadwalkan refresh tiap lima menit dan sinkron tiap jam tanpa overlap.
- [x] Jalankan tes fokus.

## Task 3: Antarmuka terpadu

Files: FarmerCropController.php; ForecastController.php; routes/web.php; views/warehouse/crops/*; views/warehouse/forecasts/*; shared harvest-fields; QuickEntry/EasyEntry/TransactionForm; navigasi, detail nota dan buku petani.

- [x] Tulis dan jalankan tes gagal: izin dan render, pemilihan panen pada transaksi cepat, pergantian petani, nomor berikutnya.
- [x] Bangun formulir musim, riwayat panen, prediksi dan acuan tambahan; gunakan komponen/desain aplikasi.
- [x] Integrasikan input per baris, nota, menu dan buku petani.
- [ ] Jalankan tes fokus dan cek browser pada HP/desktop.

## Task 4: Aktivasi dan verifikasi

Files: docs/PANDUAN.md, docs/WINDOWS.md, docs/UBUNTU.md, README.md; scripts/browser-forecast-check.mjs.

- [ ] Full test, format file yang berubah, build, route/schedule list.
- [x] Periksa status migration tambahan, buat backup terenkripsi, lalu jalankan perhitungan nyata tanpa fixture.
- [x] Pastikan scheduler aktif dan dokumentasikan cara menjalankannya terus.
- [ ] Review independen, perbaiki temuan penting dan verifikasi ulang pada keadaan akhir workspace.

## Execution ledger

- Baseline: 134 passed, 1 skipped (MySQL concurrency requires dedicated database), 801 assertions.
- Ruling: gunakan branch baru dalam checkout aktif karena keseluruhan aplikasi operasional masih berupa perubahan lokal; worktree baru akan kehilangan konteks tersebut.
- Ruling: persetujuan langsung pengguna untuk semua fitur adalah otorisasi implementasi; lanjut tanpa permintaan persetujuan tambahan.
- Migration tambahan ditemukan sudah diterapkan (batch 6) ketika pemeriksaan status; tidak ada reset database. Backup terenkripsi dibuat sebelum aktivasi perhitungan dan autostart.
- Ruling: sumber publik disinkronkan tiap jam dengan maksimal sepuluh titik kebun bergilir; kegagalan parsial mempertahankan data dan dicatat dalam status sumber.
- Uji jaringan nyata pada database preview: tujuh baris hujan bulanan dan dua belas harga produsen, tanpa kesalahan. Sumber tidak diisi dengan angka contoh pada database usaha.
- Alur browser manual: panen pertama 100 kg / Rp500.000 dan panen kedua 25 kg / Rp137.500 direkap menjadi 125 kg / Rp637.500 pada fixture preview.
- Review independen: UI ship pada empat tangkapan 1440/390 piksel. Dua temuan P2 (kelayakan model musiman dan penutupan musim dengan master nonaktif) direproduksi melalui tes gagal, diperbaiki, dan dinilai resolved oleh reviewer.
- Log service membuktikan scheduler menjalankan prediksi otomatis pukul 01:50 dan 01:55 WIB. Shortcut Startup pengguna telah dipasang; proses tetap memerlukan Windows menyala dan pengguna masuk.
- Browser sebelum perubahan bersamaan: 16 pemeriksaan lebar 320/390/768/1440, panen berurutan dan penutupan musim lulus tanpa page error. Bukti ini tidak memverifikasi antarmuka yang kemudian diganti proses lain.
- Review model gabungan: tanggal asal wajib sama dengan observasi harga terakhir; jika tidak, kandidat gabungan dilewati. Snapshot dimuat lewat SQL per grade/sisi/horizon agar tidak menahan seluruh arsip tiga tahun dalam memori. Kedua masalah direproduksi tes gagal, diperbaiki, lalu reviewer menilai resolved. Sebelas tes fokus lulus (42 assertions).
- Konflik workspace sekitar 02:00–02:09 WIB: proses lain menambahkan RecordBasedForecastTest, menghapus input musim/nomor panen, mengalihkan formulir ke transaksi, menonaktifkan sumber luar dan melepas integrasi signals dari Forecasts. Perubahan tersebut bertentangan dengan scope yang diminta pada percakapan ini; tidak ditimpa. Klarifikasi dua pilihan dikirim ke pengguna melalui request_user_input_async.
- Verifikasi terakhir saat perubahan bersamaan masih berjalan: build Vite lulus; full suite 222 passed, 8 failed, 1 skipped (1323 assertions). Kegagalan mencakup perbedaan scope dan Blade party yang sedang berubah; hasil ini bukan persetujuan rilis. Jangan mengklaim seluruh fitur selesai sebelum scope dikonfirmasi, integrasi akhir ditetapkan dan tes/browser diulang.
