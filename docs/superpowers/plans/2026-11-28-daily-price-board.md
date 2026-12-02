# Harga harian semua sayur dan grade

Tujuan: halaman Harga harian menampilkan semua sayur aktif beserta seluruh grade aktif, dua kolom beli/jual, tanggal, pencarian, dan satu simpan bersama. Harga khusus toke diputuskan pada baris nota penjualan; harga awal selalu harga umum harian.

Keputusan: pakai ulang DailyPriceSettings/DailyPrices dengan tampilan halaman dan dialog dari grid yang sama. Nilai kosong tetap belum ditetapkan, nol tetap angka eksplisit, konflik perubahan dan hari tertutup tetap ditolak. Riwayat harga umum tetap dapat dilihat. Riwayat harga khusus lama tetap tersimpan, tetapi tidak menjadi harga awal transaksi baru. Nota final lama tidak berubah. Harga khusus nota tidak disimpan sebagai harga umum atau aturan permanen toke.

- [x] Buktikan pengujian gagal untuk halaman semua grade, default umum meski ada harga khusus lama, harga khusus hanya di nota, dan penolakan pengaturan per toke pada endpoint master lama. Simpan bersama memakai layanan yang telah tersedia.
- [x] Implementasikan papan harga memakai layanan yang ada; pertahankan modal transaksi, pencarian, validasi, izin, dan riwayat.
- [x] Terapkan harga umum sebagai default semua formulir dan validasi penjualan; harga khusus tetap bisa diisi pemilik/keuangan di nota. Integrasikan katalog sayur/grade yang berubah bersamaan agar hanya mengatur harga umum.
- [x] Jalankan pengujian terfokus, suite penuh bila workspace stabil, build, browser beberapa ukuran, review, dan dokumentasi.

Hasil: 91 regresi / 401 assertions pada SQLite dan MySQL; empat ukuran browser; build, lint dan review lulus. Riwayat pemeriksaan suite penuh yang bertepatan dengan penambahan tes prediksi dicatat di VERIFICATION.md; tiga tes prediksi baru lulus saat diuji ulang sesudah kelas tersedia.
