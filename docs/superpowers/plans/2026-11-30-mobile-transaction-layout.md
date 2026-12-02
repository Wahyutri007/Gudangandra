# Susunan transaksi di HP

Perbaiki Kirim sayur dan Sayur masuk mengikuti foto keluhan pengguna. Pertahankan tema, harga, pembayaran, draft, stok dan otorisasi. Susunan satu kolom: pembeli/petani dan tanggal dengan label utuh; pilih sayur dengan pencarian; rincian berat/harga; pembayaran. Pilihan sayur tampil enam tombol utuh, dapat diperluas atau dicari, tanpa potongan baris dan area gulir kecil. Bilah simpan mempunyai total serta tombol berlabel lengkap. Isi halaman harus dapat digulir melewati bilah bawah. Desktop dan formulir uang memakai perilaku semula.

Pilihan implementasi: memperbesar area gulir lama tetap menyisakan gulir bersarang dan tidak menjelaskan hierarki. Gunakan aliran halaman biasa dengan enam pilihan awal dan tombol lihat semua; ruang bertambah menurut konten dan pembaca melihat kelompok formulir dengan jelas.

- [x] Reproduksi foto pada lebar HP; browser RED untuk judul tersembunyi dan katalog terpotong.
- [x] Rapikan Blade dan aturan mobile transaksi cepat; hindari perubahan pembukuan.
- [x] Browser empty/selected/multiple products/payment/error/save, lebar320–1440 dan tinggi layar kecil; inspeksi visual sebelum/sesudah.
- [x] Tes transaksi terkait dan build; dokumentasikan hasil.

Hasil: judul Pilih sayur dan Rincian pengiriman terlihat; tanggal satu baris penuh dengan label yang tetap terlihat setelah pembeli dipilih; pencarian nama membuka pilihan ketika diisi. Enam sayur awal tampil utuh dan katalog dapat diperluas/dicari dengan gulir halaman biasa. Baris sayur memisahkan nama/grade, berat, harga, dan jumlah. Bilah bawah menampilkan total serta label lengkap Simpan sementara dan Simpan pengiriman/Simpan sayur masuk. Total juga terbaca pembaca layar.

Verifikasi: 54 tes terkait lulus (458 assertion). Browser20 pemeriksaan pada320x568,375x667,390x844,430x932,768x1024,1440x900 serta390x480 dan844x390 untuk isian terisi. Tidak ada overflow halaman, kontrol keluar sisi layar, label tanggal terpotong, atau galat JavaScript; isian sentuh minimal44px/font16px. Perluasan/pencarian sayur, dua sayur, pembayaran sebagian, error wajib, draft, pengiriman final, dan sayur masuk dengan nomor panen17 berhasil. Build Vite dan Pint fixture lulus.

Artefak: .impeccable/review/mobile-transactions/verification.json dan PNG empty/filled/details/error. Reproduksi awal tersimpan di .impeccable/review/mobile-sale-before.png. Data QA hanya di gudangandra_preview dengan guard nama database; tidak mengisi transaksi usaha. CLI Impeccable terpasang tidak mendukung subperintah scan; pemeriksaan mekanis dilakukan melalui browser serta inspeksi visual hasil render.
