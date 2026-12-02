# Master data dan pencatatan dari HP

## Kebutuhan pengguna

Petugas memakai HP untuk mencatat barang masuk dengan cepat: pilih petani, tanggal, sayur, grade A/B dan berat. Baris dapat ditambah. Harga diatur terpusat dan tidak diketik pada baris barang masuk. Nomor panen tidak diminta; tanggal transaksi menjadi acuan. Master petani dan sayur harus jelas dan mudah dijangkau. Pengguna menegaskan harga terakhir berlaku sampai diubah.

## Pendekatan

Gunakan master, riwayat harga, Livewire dan layanan transaksi yang sudah ada. Halaman master terpisah dipertahankan dan diberi akses jelas pada menu HP; tidak menduplikasi tabel petani/sayur. Harga dicari dari tanggal berlaku terakhir sebelum/tepat tanggal transaksi, bukan disalin menjadi harga baru setiap hari. Ini mempertahankan riwayat dan transaksi lama serta tidak membutuhkan isian harian.

## Perilaku

- Menu Master data berisi Master petani dan Master sayur; Harga sayur mudah diakses oleh pemilik/keuangan.
- Harga beli/jual per grade berlaku sampai ada perubahan yang lebih baru. Harga masa depan dan harga khusus pihak tidak dipakai sebagai harga umum. Simpan tanpa perubahan tidak membuat riwayat baru. Konflik antar layar tetap ditolak.
- Popup keputusan harga pada pergantian hari dihapus dari tata letak aktif.
- Barang masuk: pilih petani, tanggal, tambah sayur/grade dan berat; tambah baris untuk grade lain tanpa mengulang harga. Harga terpusat dipakai otomatis saat penyimpanan. Jika belum ada harga, tampilkan arahan ke menu Harga, bukan menganggapnya nol.
- Tidak ada isian nomor panen pada barang masuk petani; data historis dan pelacakan internal tetap dipertahankan.
- Tampilan HP: ukuran isian 16px dan tinggi minimum 44px, ikon konsisten, judul dan navigasi ringkas, angka uang tidak terpotong, satu bilah simpan pada form, tabel/kartu dapat dibaca pada 320px.
- Akses, validasi, transaksi atomik, idempotensi, FIFO, draft dan tanggal final dipertahankan. Tidak mengubah data usaha untuk pengujian.

## Verifikasi

Tes regresi harga berlanjut lintas tanggal, perubahan per grade, konflik antar layar, final barang masuk tanpa isian harga/nomor panen, serta penambahan grade/baris. Periksa master, harga, beranda, transaksi dan stok pada 320/375/430/768/1366/1920px dengan data preview terpisah, termasuk drawer dan perpindahan Livewire. Build aset dan suite PHP dijalankan setelah integrasi.
