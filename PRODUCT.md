# Gudang Andra

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users and operating context

Pemilik dan petugas gudang sayur mencatat banyak barang masuk dan keluar sepanjang hari. HP dan tablet adalah perangkat utama; komputer tetap didukung. Kecepatan memilih orang, memasukkan berat, dan menyimpan transaksi lebih penting daripada tampilan dekoratif.

## Product purpose

Mencatat penerimaan, pengiriman, stok, dan pembayaran dengan saldo serta pembukuan yang benar. Form transaksi cepat tetap dalam satu layar dan siap dipakai untuk transaksi berikutnya setelah disimpan.

## Constraints

- Gudang kecil: kegiatan langsung membuka form. Barang masuk petani memakai tanggal, sayur, grade dan berat, tanpa isian harga atau nomor panen. Harga diatur terpusat melalui Harga sayur. Panen ladang baru juga dicatat menurut tanggal; nomor panen arsip tetap disimpan. Menu Master petani dan Master sayur mudah dijangkau dari HP.
- Laravel 13, Livewire 4, Blade, Alpine, Tailwind 4; gunakan komponen dan layanan yang sudah tersedia.
- Gunakan Inter lokal. Pada HP dan tablet, satu judul di bilah atas dan satu bilah tindakan bawah: Beranda, Masuk, Kirim, Favorit, Menu pada halaman utama; simpan pada form. Desktop mempertahankan sidebar dan kolom data; di bawah 1200px navigasi lengkap memakai drawer.
- Hanya dua peran yang ditampilkan dan dapat dipilih: Admin dan Kasir. Admin mengelola usaha; Kasir mencatat sayur masuk, kirim, pengembalian dan panen. Peran lama owner/finance tetap kompatibel sebagai Admin, warehouse sebagai Kasir. Laporan, harga, master dan pengaturan hanya untuk Admin.
- Menu favorit disimpan per akun, dapat ditambah atau dihapus dengan bintang, dan boleh dikosongkan. Beranda mendahulukan favorit. Ringkasan uang dan grafik hanya untuk Admin; ringkasan stok harian berada di halaman Stok sayur.
- Pembayaran transaksi baru dimulai dengan Bayar nanti; lunas dan sebagian tetap tersedia.
- Form operasional memakai uang gudang otomatis tanpa pilihan kas/rekening. Rekening dan transaksi historis tidak dipindahkan atau dihapus.
- Gaji memakai karyawan, tanggal, nominal dan penanggung biaya (gudang / ladang ditanggung gudang / ladang ditanggung ladang). Untuk gaji ladang pilih ladang tempat bekerja. Laporan mengikuti penanggung biaya; uang tetap dari gudang. Pilihan pembayaran: Simpan dulu, Bayar langsung atau Bayar sebagian. Gaji belum diambil terkumpul per orang dan dapat diambil sebagian/semua. Kasbon tetap terpisah; potongan hanya sesuai isian yang disepakati.
- Satu sayur memiliki beberapa grade dengan harga beli/jual masing-masing. Papan harga fokus pada sayur dan dropdown grade; pengisian semua grade tetap tersedia, tanpa kehilangan isian saat pindah pilihan.
- Harga beli/jual terakhir per grade berlaku sampai diubah. Harga untuk suatu transaksi memakai tanggal berlaku terbaru yang tidak melewati tanggal transaksi. Tidak ada popup atau pengisian ulang wajib pada hari baru; harga kosong tidak dianggap nol.
- Semua laporan memiliki Harian/Bulanan/Rentang/Tahunan, dikelompokkan Gudang dan Ladang. Layar, unduhan, dan tautan tutup buku memakai rentang tanggal yang sama.
- Harga harian, harga khusus, stok FIFO, draft, otorisasi, dan aturan tanggal final harus dipertahankan.
- Data usaha dan transaksi tidak boleh diganti dengan angka contoh untuk mendesain tampilan.
- Prediksi otomatis memakai catatan transaksi, stok, dan hasil panen yang sudah ada. Tidak ada form musim tanam petani atau permintaan desa, luas tanah, koordinat, maupun perkiraan produksi yang tidak diketahui.

## Brand commitments

Gudang Andra, tema sayur dan hijau. Aplikasi mengutamakan HP dan tablet, susunan sejelas katalog, ikon yang membantu memilih tindakan, dan bahasa sehari-hari. Permintaan terbaru mengembalikan menu favorit dan menghapus ringkasan stok dari beranda. Gunakan label Uang tersedia, Pembeli belum bayar, Data petani, Data sayur, dan Kualitas. Grafik tujuh hari tetap terbuka; pada HP letaknya setelah favorit dan ringkasan uang. Pengguna meminta gaya dan susunan sedekat mungkin dengan Figma New Kasikoo, sambil mempertahankan proses bisnis. Tautan referensi belum dapat diakses pada sesi implementasi, sehingga kesamaan 100% belum dapat diverifikasi.
