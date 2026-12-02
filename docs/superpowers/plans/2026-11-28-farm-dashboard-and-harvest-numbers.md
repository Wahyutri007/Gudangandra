# Dashboard ladang dan nomor panen

> Pelaksanaan langsung memakai executing-plans; pengguna sudah meminta proses singkat dan pelaksanaan, tanpa konfirmasi tambahan.

**Goal:** jenis tanaman disimpan saat membuat/edit ladang; dashboard dan laporan per ladang/semua ladang dengan tanggal, pengeluaran, panen, penjualan, selisih, dan laba/rugi; pilihan nomor panen 1–15 serta isian manual 16+ pada panen sendiri dan sayur masuk.

**Architecture:** tambah tabel relasi farm_products tanpa mengubah jurnal lama. Gunakan document_items.harvest_number yang sudah ada untuk panen sendiri juga. Dashboard memakai perhitungan Reports::farms yang sudah menelusuri asal stok, bukan menganggap nilai transfer panen sebagai pendapatan. Gaji bersama diambil dari jurnal payroll/reversal dan dikurangkan sekali pada ringkasan seluruh ladang; per ladang tetap sebelum gaji bersama. Semua catatan gaji yang dipakai diperjelas di layar.

**Tech Stack:** Laravel 13, Livewire 4, Blade/Alpine, MySQL, BCMath, Playwright.

## Batasan dan keputusan

- Tidak mengembalikan formulir musim. Satu ladang boleh memiliki beberapa jenis sayur.
- Nomor panen per baris barang; beberapa grade/kiriman boleh memakai nomor yang sama. Pilihan 1–15, opsi nomor lainnya menampilkan isian 16–65535 (batas kolom database). Nomor saran mengikuti ladang/sayur atau petani/sayur, tetap bisa diubah.
- Tanggal transaksi tetap satu tanggal nota, berlaku pada seluruh baris, terlihat langsung pada formulir utama. Pembatas tanggal final berurutan yang sudah ada tetap berlaku.
- Laba/rugi = penjualan asal ladang − modal barang terjual − kerugian stok. Selisih penjualan dan pengeluaran bahan ditampilkan terpisah karena biaya tanaman yang belum terjual masih aset. Gaji bersama tidak dialokasikan ke setiap ladang.
- Filter nomor panen membatasi rincian panen, bukan mengalokasikan biaya bahan ke nomor panen secara buatan. Layar menyatakan cakupan ini.
- Seluruh perubahan data usaha aditif; backup sebelum migrasi. Transaksi pengujian hanya pada database preview/test.
- Pertahankan perubahan kerja lain dan cabang saat ini; tidak melakukan commit gabungan pada workspace yang berisi pekerjaan lain.

## Task 1 — Tanaman saat membuat ladang

Files: migration farm_products, MasterController, warehouse/farms.blade.php, FarmDashboardTest.

- [x] RED: simpan ladang dengan dua tanaman, edit mengubah relasi tanpa menghapus jurnal, tolak produk invalid; render pilihan tanaman dan laporan per ladang.
- [x] GREEN: relasi FK unik, save/sync/audit atomik dalam business lock; formulir khusus ladang berisi nama/lokasi/checkbox tanaman; tampilkan tanaman pada daftar.

## Task 2 — Pilihan nomor panen

Files: FarmCosts, FarmerCrops, TransactionForm, harvest-fields, transaction-form, detail/receipt; HarvestNumberPickerTest.

- [x] RED: panen sendiri nomor 1/15/16/17 tersimpan, saran berikutnya benar, nomor invalid rollback; purchase manual 16+ tetap terhubung ke petani; render picker terlihat dengan 15 pilihan dan input lainnya.
- [x] GREEN: validasi own harvest pada jalur item yang sama; saran per ladang/sayur; komponen Alpine berbagi nilai harvest_number dengan Livewire, error terlihat, data draft/saran >15 bertahan. Nota/detail menampilkan nomor panen tanpa mensyaratkan farmer_crop_id.

## Task 3 — Dashboard dan laporan

Files: FarmDashboard service/controller/view, Reports, ReportController, routes/navigation, farm dashboard CSS; FarmDashboardTest.

- [x] RED: dua ladang dengan biaya, panen, penjualan sebagian, kerugian dan gaji bersama; pastikan margin benar, filter ladang/tanggal konsisten, gaji dihitung sekali, reversal mengurangi nilai, filter nomor hanya rincian panen, ekspor tidak bocor ladang lain, role akses benar.
- [x] GREEN: halaman /ladang, ringkasan/perbandingan, rincian pengeluaran dan panen berpaginasi dengan tanggal/no.panennya; filter semua/satu ladang dan tanggal; grafik perbandingan terhubung data yang sama; unduh laporan mengikuti filter.

## Task 4 — Verifikasi dan penerapan

- [x] Pint file PHP baru/tes, Vite build, tes terfokus lalu tes penuh.
- [x] Backup dan migrasi aditif pada usaha/preview/simulasi.
- [x] Browser 320/390/768/1440: master tanaman, dashboard semua/satu ladang, panen sendiri dan purchase picker 15/16/17, tanggal terlihat, tanpa overflow/pageerror; periksa screenshot hasil.
- [x] Review independen hasil akhir, perbaiki temuan material, catat bukti di bawah.

## Ledger

Ruling: gunakan perhitungan asal stok yang sudah ada, dengan perincian dan dashboard baru — menjaga retur, diskon dan reversal yang sudah didukung — kesalahan cakupan gaji dicegah dengan label seluruh catatan gaji dan tidak mengalikannya per ladang.

Ruling: selama implementasi terdapat perubahan paralel payroll_allocation. Pertahankan pembagian penanggung biaya yang baru: payroll `farm` dikapitalisasi ke FARM_WIP dan mengikuti biaya stok; `warehouse` / `farm_warehouse` masuk biaya gudang. `shared_wages` dashboard hanya legacy OPEX payroll tanpa kategori tersebut. Label menjelaskan cakupan. Tes memakai legacy Rp30.000 dan warehouse Rp99.000 untuk membuktikan biaya gudang tidak ikut dikurangkan. Tidak membagi gaji otomatis ke beberapa ladang.

Task 1–3 complete: migration hanya menambah farm_products, save/sync/audit atomik; master ladang punya checkbox beberapa tanaman dan pencarian dengan daftar bergulir; dashboard menampilkan perbandingan, pengeluaran, panen bernomor, penjualan, selisih, laba/rugi serta filter tanggal/ladang. Pilihan nomor pada purchase dan harvest terlihat langsung; panen sendiri cukup Simpan panen.

Verifikasi sementara:

- FarmDashboardTest: 6 lulus, 69 assertions. Regresi terkait biaya/panen/berat/pengiriman/laporan/gaji: 71 lulus, 572 assertions. Vite build dan Pint file baru/tes lulus.
- Browser MySQL preview: 20 pemeriksaan responsive pada 320/390/768/1440. Dua tanaman tersimpan di Ladang A; purchase panen17, own harvest15/16/17 terverifikasi di database. Ladang A: pengeluaran400000, panen12kg, penjualan60000, modalterjual30000, rugi10000, laba20000, WIP280000; pageErrors kosong. Skrip menolak database selain gudangandra_preview.
- Backup usaha sebelum migrasi: `storage/app/private/backups/gudang-andra-20261128-091731-c595de1c.zip`; migration000004 berhasil diterapkan pada usaha, preview, simulasi. Transaksi QA tidak ditulis ke database usaha.
- Perbaikan akurasi: reject saat harvest sebelumnya belum mengurangi hasil ladang; tes RED→GREEN membuktikan loss20000 dan reversal mengembalikannya. Penambahan ladang tanpa transaksi memakai saldo nol, bukan akumulasi baris sebelumnya.
- Review menemukan pergantian grade pada satu baris mengulang saran semua nomor manual: tes RED→GREEN, sekarang hanya baris terkait berubah. Picker memakai key farm/petani+grade+index agar perpindahan nomor17 ke saran1 mengganti mode manual dengan benar. Browser membuktikan perpindahan petani tidak menyisakan inputmin16 bernilai1.
- Bukti render dan JSON: `.impeccable/review/farm-dashboard/`; dashboard seluruh/satu ladang, master tanaman, formulir harvest, dan picker manual di desktop/HP. Capture dilakukan setelah respons Livewire selesai.
- Verifikasi akhir tes penuh: **331 lulus, 1 dilewati, 2.136 assertions, 60,69 detik**, exit0. Dua kegagalan sementara pada NoteImportTest dari perubahan paralel telah selesai; kelas tersebut 7 lulus/58 assertions dan suite penuh terbaru hijau. Syntax lint pada controller master, FarmerCrops, TransactionForm, Reports dan routes lulus.
- Review akhir independen: **ship**, tidak ada temuan material tersisa. Kedua isu reset nomor/mode telah diperbaiki dan diverifikasi. Capture master, dashboard terpilih, own harvest dan picker18 diperiksa pada 390/1440; 20 pemeriksaan responsive utama lulus dan pageErrors kosong.
