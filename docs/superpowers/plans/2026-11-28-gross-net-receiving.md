# Pilihan berat kotor dan bersih pada barang masuk

**Tujuan:** Pada setiap baris barang masuk, pengguna memilih bersih (bawaan)
atau kotor. Mode kotor menerima berat kotor lebih dahulu dan wajib dilengkapi
berat bersih positif, maksimal berat kotor, sebelum final. Selisih terlihat
melalui Livewire. Catatan sementara boleh belum lengkap dan belum membentuk
stok/jurnal. Nilai beli, pembayaran, dan stok menggunakan berat bersih.

**Pendekatan:** Pertahankan `quantity` sebagai netto; simpan `weight_mode` dan
`gross_quantity` di payload item. Saat final, gabungkan kotor dan selisih per
produk ke tabel timbang yang ada. Pakai BCMath/Decimal dan validasi server.
Draft lama dianggap bersih. Penjualan dan timbang/sortir rinci tetap mengikuti
alur yang sudah tersedia. Tidak memerlukan migration atau perubahan data lama.

- [x] Tulis tes gagal untuk kotor→draft→bersih→final, stok/nilai, bobot tidak
  valid, beberapa sayur/grade, dan pilihan bersih/penjualan yang tetap sesuai.
- [x] Tambah state/validasi di QuickEntry dan perluas pembentukan timbang di
  EasyEntry tanpa mengubah perhitungan persediaan/jurnal Warehouse.
- [x] Tambah pilihan dan selisih pada baris barang masuk; jaga ukuran HP serta
  isian selama polling/navigasi Livewire.
- [x] Jalankan tes, build, dan browser QA terpisah; dokumentasikan hasil.

Hasil: 141 tes transaksi lulus, 869 assertions. QA browser empat ukuran lulus
tanpa reload saat simpan atau error JS. Suite penuh masih memiliki kegagalan
fitur prediksi/WhatsApp yang sedang dikerjakan sesi lain; rincian dan backup
sebelum migration tambahan tercatat di `docs/VERIFICATION.md`.
