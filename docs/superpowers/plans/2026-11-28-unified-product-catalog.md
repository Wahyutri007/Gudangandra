# Data sayur dalam satu halaman

Satukan sayur/gambar, grade, harga harian umum, dan harga jual toke khusus pada
layar Livewire. Daftar sayur di kiri; detail dan tabel grade/harga di kanan.
Satu tombol menyimpan rincian, grade, gambar opsional, dan harga secara atomik.
Tautan lama produk/grade/harga tetap membuka layar ini dengan pilihan sesuai.

- [ ] Tes gagal: rute lama, tambah sayur/grade/harga, edit grade tanpa berpindah,
  batas peran, grade milik sayur lain, harga khusus, konflik harga, tanggal
  tertutup, gambar, serta isian belum disimpan saat beralih sayur/tanggal/toke.
- [ ] Pakai DailyPrices untuk pencatatan harga. Pertahankan histori, harga nota
  final, BCMath, audit dan kunci transaksi. Data lama tidak dihapus.
- [ ] Bangun layanan simpan atomik dan komponen Livewire, pencarian/paginasi,
  pesan validasi/sukses, pilihan nonaktif, dan akses tautan grade lama.
- [ ] Gabungkan navigasi produk/grade/harga menjadi satu tujuan. Verifikasi
  Laravel, Vite, dan browser desktop/HP dengan database preview terpisah.
