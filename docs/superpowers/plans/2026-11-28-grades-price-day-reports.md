# Grade, persiapan harga, dan laporan harian

> **For agentic workers:** Use executing-plans to implement this plan task-by-task.

**Goal:** Kelola harga per sayur/grade; mulai hari dengan keputusan harga singkat; semua laporan punya filter harian/bulanan dan kelompok gudang/ladang.

**Spec:** Permintaan pengguna 28 November 2026; HP/tablet utama, langkah singkat, grade berbeda di bawah sayur yang sama, pilihan harga sama/berubah/kosong pada hari baru.

**Architecture:** Gunakan Product/ProductGrade, DailyPrices, dan Reports yang ada. Tambahkan pilihan sayur/grade pada DailyPriceSettings tanpa menghapus isian tersembunyi. Simpan satu keputusan persiapan harga per tanggal WIB di tabel price_days, dengan business lock dan audit; penyalinan harga terakhir hanya mengisi sisi/grade aktif yang belum diisi hari ini. ReportController dan Reports memakai satu normalisasi periode untuk layar dan ekspor. Tambahkan mode biaya operasional gudang dan panen ladang, kelompok tab terpisah, serta tautan laporan dari tutup buku.

**Stack:** Laravel 13, Livewire 4, Alpine, Blade, BCMath, PHPUnit, Playwright.

## Batasan
- Tidak membuat duplikat sayur untuk tiap grade; tidak mengarang grade/harga baru pada data usaha.
- Kosong tidak sama dengan nol. Harga nota final, harga khusus dan tanggal tertutup tidak boleh berubah.
- Hanya pemilik/keuangan dapat menyiapkan harga; keputusan berlaku satu kali per tanggal usaha untuk semua perangkat.
- Popup ditampilkan saat membuka aplikasi dan memeriksa pergantian hari. Dapat ditunda tanpa menghapus isian transaksi.
- Biaya gaji tetap sesuai penanggung biaya sebelumnya; sumber uang gudang sama.
- Jangan menimpa pekerjaan sesi lain; semua fixture hanya preview/test.

## Tahap
- [x] RED/GREEN: pilihan sayur/grade, simpan lintas pilihan, penolakan grade dari sayur lain, harga khusus dan konflik tetap aman.
- [x] RED/GREEN: price_days dan popup tiga pilihan, penyalinan semua grade aktif, pertahankan harga hari ini, kosong, hak akses, tanggal tertutup, idempotensi dan pergantian hari.
- [x] RED/GREEN: filter day/month/range/year untuk seluruh mode/ekspor, kelompok gudang/ladang, biaya gudang dan panen, tautan laporan pada tutup buku.
- [x] Jalankan regresi, build/Pint, browser HP/tablet/desktop; terapkan migrasi aditif setelah meninjau status database; perbarui panduan.

## Hasil
- Tes RED/GREEN untuk pemilih grade, keputusan harga, filter seluruh mode, pemisahan biaya, koreksi dan tutup buku. Harga khusus dan isian di sayur/grade lain dipertahankan.
- Suite penuh terakhir: 348 lulus, 2.339 assertions; satu tes penguncian khusus MySQL dilewati pada SQLite. Alasan dan nilai koreksi biaya diuji.
- Browser MySQL terpisah gudangandra_priceflow_preview: 32 pemeriksaan, 320/375/430/768/1366/1920 serta profil iPhone 13/Pixel 7; 0 overflow / 0 pageerror. Tiga pilihan harga, satu sayur tiga grade, berat transaksi tetap utuh, biaya gudang Rp25.000 dan ladang Rp17.000, filter bulanan, serta tautan penutupan berhasil.
- Papan harga fokus satu sayur diuji lagi pada 375/768/1366 setelah perapian tampilan.
- Migrasi price_days hanya menambah metadata keputusan hari. Dependensi farm_periods dari sesi lain ternyata belum diterapkan pada database utama; dibuat backup terenkripsi gudang-andra-20261128-101318-668f6700.zip, migrasi ditinjau dan diterapkan, nilai finansial dokumen/jurnal lama diverifikasi tidak berubah.
- Build Vite, Pint terfokus dan sintaks PHP/JS lulus; fixture hanya preview/test.

## Penyesuaian: cukup ubah beberapa harga
- Pilihan awal **Ubah beberapa harga** menyalin harga terakhir yang belum tersedia hari ini lalu membuka editor sayur/grade. Tidak mewajibkan semua baris; grade tanpa harga lama tetap boleh kosong. Tombol papan harga menjadi **Simpan perubahan**.
- RED/GREEN membuktikan satu grade diubah tanpa mengubah harga grade lain atau harga yang sudah diisi hari ini. Suite penuh 349 lulus / 2.353 assertions, satu tes khusus MySQL dilewati. Pint dan sintaks PHP/JS lulus.
- Browser preview diperbarui: tiga pilihan awal, salin dasar harga saat memilih ubah, ganti satu grade, harga grade lain tetap sama, berat 5 kg tetap ada. Seluruh 32 pemeriksaan lulus tanpa error JavaScript; papan harga diperiksa lagi pada 375/768/1366.

