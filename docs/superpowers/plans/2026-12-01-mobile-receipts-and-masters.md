# Penerimaan per grade dan master di HP

Goal: Master petani/sayur mudah dibuka; harga terakhir terus berlaku dan dapat diubah terpusat; penerimaan per tanggal memakai baris sayur dengan kilogram tiap grade, tanpa mengetik harga atau nomor panen. Tata letak HP konsisten dan bisa digulir.

Architecture: QuickEntry memakai partial quick-receiving-items untuk penerimaan per produk dan grade; struktur item Warehouse tetap. Harga berasal dari Warehouse::price menurut tanggal dan diperiksa ulang dalam kunci transaksi. Mode harvest_tracking=date menyimpan nomor null tanpa mengubah arsip bernomor. Menu master dan halaman petani memakai controller master yang ada; produk/grade dan harga memakai editor yang ada.

Constraints: tidak menulis ulang nota/jurnal final; harga kosong tetap belum ditetapkan, tidak menjadi nol; otorisasi master/harga tetap; penerimaan final atomik, draft dapat dilanjutkan; data QA hanya database preview. Permintaan terbaru menggantikan picker nomor panen dan keputusan harga harian manual. Harga otomatis berarti meneruskan harga gudang terakhir, bukan menciptakan harga pasar baru. Tidak melakukan commit massal pada workspace dengan perubahan lain.

- [x] Harga berkelanjutan dan pencatatan panen menurut tanggal, tanpa merusak histori.
- [x] Penerimaan per produk/grade: tambah/hapus/ganti baris, validasi grade/kuantitas, harga server, draft/resume/save.
- [x] Menu master/petani dan akses dari form/navigasi; font dan target sentuh HP diperiksa.
- [x] Browser master, harga, penerimaan A/B, final dan halaman utama; draft/resume serta penggantian baris dibuktikan tes Livewire.
- [x] Tes keseluruhan/build/format dan pemeriksaan akhir; bukti di bawah.

Ruling: memakai QuickEntry dan partial penerimaan yang sudah tersedia saat melanjutkan workspace; komponen baru tidak diperlukan. Harga khusus penjualan dan draft pembelian lama tetap berlaku. Nomor panen historis tetap disimpan, input baru memakai tanggal. Risiko utama adalah kompatibilitas draft; tes khusus membuktikan harga serta nomor arsip tidak hilang.

Progress: regresi pencatatan tanggal sebelumnya gagal karena nomor 1/2 masih dibuat, lalu lulus setelah harvest_tracking=date diterapkan. Pergantian farmer_crop_id semula masih membuat nomor otomatis; tes ForecastUiTest gagal lalu lulus setelah pembaruan form mengikuti mode tanggal dan mengganti petani membersihkan tautan lama. Tes kontrak lama diperbarui ke permintaan terbaru; nomor manual pada layanan/arsip lama dan harga khusus penjualan tetap diuji.

Verification 2026-12-02:
- php artisan test --compact --no-ansi: 382 lulus, 1 dilewati, 2566 assertions. Log storage/logs/mobile-final-suite.log.
- node scripts/browser-mobile-master-check.mjs: 68 pemeriksaan lulus, 320/375/430/768/1366/1920 px serta emulasi iPhone 13/Pixel 7. Data hanya gudangandra_preview. Log storage/logs/mobile-master-qa-final.log.
- Pemeriksaan tambahan master petani setelah perbaikan CSS: 6 ukuran tanpa overflow; pada 320/375/430 px huruf input/nama 16px, input 48px, tombol tindakan 44px. Screenshot .impeccable/review/mobile-masters/master-farmer-polished-375.png.
- npm run build lulus; CSS app-DVaB--md.css. public/hot tidak ada. PHP lint untuk layanan/form yang berubah lulus; Pint dua tes penerimaan/master baru lulus.
- git diff --check bersih selain pemberitahuan normalisasi CRLF pada file lama.

Final review: pemeriksaan mandiri terhadap kontrak harga efektif, batas akses, harga server sebelum final, draft lama, tanggal/nomor arsip, pembukuan atomik, markup dan screenshot HP. Reviewer terpisah telah diminta tetapi gagal karena batas penggunaan layanan, sehingga tidak ada hasil review independen. Tidak ada masalah penting tersisa yang ditemukan pada pemeriksaan mandiri; keterbatasan ini tetap dicatat.

Tidak ada migrasi atau pengisian data usaha. Tidak ada commit massal pada perubahan workspace yang lebih luas.
