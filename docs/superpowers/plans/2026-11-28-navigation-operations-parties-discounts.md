# Navigasi, operasional, saldo petani, dan potongan toke

**Goal:** Membuat menu sesuai kelompok pekerjaan dan memperjelas kewajiban serta penyelesaian pembayaran.

**Architecture:** Gunakan Blade dan layanan pembukuan yang sudah ada. Submenu membuka kelompok halaman aktif; biaya memakai kategori yang dapat ditambahkan pemilik. Saldo petani berasal dari jurnal, tanpa mempertemukan utang dan hak petani secara otomatis. Potongan toke mengurangi piutang serta pendapatan saat diterima, sedangkan kas bertambah hanya sebesar uang yang diterima.

**Constraints:** Pertahankan Laravel 13, Livewire 4, FIFO, izin pengguna, transaksi atomik, urutan tanggal, dan data operasional. Tidak menjalankan seed atau migrasi pada database operasional.

Alternatif yang dipilih sebagai keputusan implementasi: gunakan submenu dan formulir yang sudah ada; tidak membuat modul keuangan paralel atau mengubah nota penjualan final. Alasan kasbon petani opsional, termasuk kasbon pupuk.

- [x] Tulis dan jalankan pengujian gagal untuk potongan pembayaran (cicilan, pelunasan tanpa kas, batas tagihan, alokasi grade, koreksi, riwayat tanggal), kategori biaya, rincian petani, dan navigasi sesuai izin.
- [x] Tambahkan potongan toke di layanan, formulir, detail, dan cetak; buktikan kas, piutang, pendapatan, stok, dan hak petani tetap sesuai.
- [x] Tambahkan kategori keperluan langsung di pengeluaran serta catatan tujuan kasbon opsional; pertahankan pembatasan akses pemilik.
- [x] Kelompokkan sidebar dan tab data; tampilkan gaji/kasbon karyawan, pembelian kebutuhan gudang, serta saldo dan asal utang petani.
- [x] Jalankan pengujian penuh SQLite/MySQL uji, build, pemeriksaan browser beberapa ukuran, dan review terfokus. Perbarui panduan hasil akhir.

Review focus: uang nol dengan potongan penuh; potongan sesudah cicilan; saldo/nota historis; pembulatan alokasi antar-grade; menu dan tindakan untuk petugas gudang vs keuangan.
