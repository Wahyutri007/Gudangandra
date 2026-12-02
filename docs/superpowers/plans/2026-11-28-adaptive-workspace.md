# Tampilan kerja HP dan desktop

**Goal:** Tampilan HP terasa seperti aplikasi gudang, desktop tetap berupa ruang kerja dengan navigasi dan tabel yang jelas.

**Spec:** Permintaan pengguna: ganti font, hapus teks dan susunan yang tidak membantu, ringkas tanpa mengurangi proses bisnis. HP/tablet utama, desktop tetap nyaman.

**Direction:** Public Sans lokal, teks utama 14–16 px, hijau hanya untuk tindakan dan pilihan. HP memakai satu judul pada bilah atas, navigasi bawah pada halaman utama, serta satu bilah simpan pada form. Desktop mempertahankan sidebar, baris data, dan dua kolom form.

**Architecture:** Blade/Livewire/Alpine yang ada. Perubahan hanya penyajian, navigasi dan pengungkapan teks bantuan; layanan harga, stok, transaksi, gaji, otorisasi dan jurnal tetap memakai kontrak yang ada.

## Tahap
- [x] Rekam tampilan awal pada HP dan desktop; periksa halaman beranda, barang, gaji, harga, menu, laporan.
- [x] Ganti font lokal dan rapikan skala teks serta kontrol bersama.
- [x] Susun header dan bilah simpan sesuai perangkat; pastikan konten di atas keyboard/safe area tetap terjangkau.
- [x] Ringkas beranda, menu dan teks form; pertahankan informasi penting, pilihan pembayaran, gaji dan biaya ladang.
- [x] Uji alur, drawer, harga/grade, validasi dan simpan pada data QA terpisah; periksa 320/375/430/768/1366/1920, iPhone/Pixel dan desktop keyboard.
- [x] Build dan tes regresi yang relevan, tinjau screenshot, perbarui DESIGN dan panduan.

## Risiko yang diperiksa
- Bilah bawah menutup input terakhir atau modal.
- Font/angka besar dan nama panjang menyebabkan overflow.
- Navigasi ponsel hilang setelah perpindahan Livewire.
- Form lama/lanjutan masih bisa dipakai dengan aturan yang sama.
- Bantuan disembunyikan tetapi peringatan, validasi dan informasi biaya tetap tersedia.

## Hasil
- 74 pemeriksaan browser pada database preview terpisah; 12 halaman di enam ukuran, dua profil HP, validasi, navigasi keyboard, editor harga, dan viewport keyboard pendek lulus tanpa overflow atau pageerror.
- Barang masuk, penjualan sebagian, gaji tersimpan, penarikan gaji sebagian, dan biaya ladang disimpan melalui UI. Validasi panen menerima fokus tanpa menutup input terakhir.
- Suite penuh 349 lulus / 2.353 assertions, satu tes penguncian MySQL dilewati. Build Vite dan pemeriksaan sintaks/format lulus.
- Screenshot akhir berada di docs/screenshots/adaptive-*.png. DESIGN, PRODUCT, README, dan panduan disesuaikan. Tidak ada perubahan layanan bisnis, migrasi, atau data usaha.
