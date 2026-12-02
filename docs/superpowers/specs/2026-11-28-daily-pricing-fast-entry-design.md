# Harga harian dan pencatatan cepat

## Kebutuhan pengguna

Gudang membutuhkan pencatatan cepat dalam satu halaman: supplier atau pembeli
di kiri, barang di kanan. Berat, harga, pembayaran, dan simpan tersedia bersamaan.
Setelah simpan, tetap pada layar kerja untuk transaksi berikutnya.

Harga beli dan jual ditetapkan per hari, boleh belum diketahui ketika gudang
dibuka. Harga umum berlaku otomatis; harga khusus pada barang/pihak tertentu
harus dipertahankan ketika harga umum diubah.

## Keputusan implementasi layar

Gunakan komponen QuickEntry yang memakai kembali validasi dan penyimpanan
EasyEntry. Pertahankan alur rinci untuk timbang/sortir dan kompatibilitas draft.
Identitas visual dan komponen dasar yang ada tetap dipakai. Desktop memakai
dua kolom; layar kecil menyusun orang dan barang secara vertikal dalam halaman
yang sama. Hasil simpan tampil bersama tautan nota/cetak; stok/jurnal tetap
diproses atomik oleh Warehouse. Harga khusus tidak otomatis menjadi harga umum.

Pendekatan yang dipertimbangkan: menampilkan semua langkah wizard sekaligus
membawa banyak tombol urutan yang tidak dibutuhkan; membangun ulang transaksi
dari awal menduplikasi pembukuan. Komponen tipis yang menggunakan layanan
sekarang memberikan tampilan cepat dengan kontrak pembukuan yang sama.

## Pertanyaan harga yang masih terbuka

Apakah barang tanpa harga harus langsung masuk stok dan bisa dijual, atau
disimpan sementara sampai harganya diisi? Pertanyaan sudah dikirim ke pengguna.
Pilihan ini menentukan pencatatan modal barang yang sudah terjual dan cara
penyelesaian sebelum tutup buku. Pekerjaan layar tidak bergantung pada jawaban.

## Batas dan pengujian

- Jangan mengubah saldo/nota final lama atau database operasional sebagai fixture.
- Tetap gunakan BCMath, FIFO, otorisasi, kunci transaksi, dan idempotensi.
- Buktikan simpan berulang tanpa pindah halaman, draft, dan penolakan stok kurang.
- Periksa tampilan dan transaksi di browser pada 320, 390, 768, dan 1280 piksel.
