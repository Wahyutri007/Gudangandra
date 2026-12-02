# Gudang Sayur Andra

Aplikasi monolit Laravel 13 untuk gudang sayur pribadi. Menggunakan PHP 8.4+, MySQL 8, Livewire 4, Blade/Alpine, Tailwind 4 dan Chart.js. Pembukuan menggunakan jurnal berimbang dan persediaan FIFO per batch; nominal/berat dihitung dengan BCMath.

Modul: login dan peran pengguna; master dan harga harian; pembelian multi sayur, timbang dan sortir; penjualan, cicilan dan retur; kasbon petani/karyawan, pupuk dan utang vendor; catatan uang gudang; stok, opname, kerusakan dan penurunan nilai; ladang, biaya, gaji; buku besar, laporan CSV/XLSX/PDF; tutup buku dan recovery; nota thermal 58/80 mm; PWA; bukti privat dan backup terenkripsi.

## Mulai

**Harga per grade**: satu sayur boleh memiliki banyak grade. Papan harga fokus pada satu sayur; pilih grade atau semua grade, isi beli/jual masing-masing, lalu simpan bersama. Isian tetap tersimpan ketika pindah pilihan. Saat hari baru WIB, pemilik/keuangan memilih pakai harga sebelumnya, ubah harga, atau kosongkan dulu. Harga hari ini yang sudah diisi tidak tertimpa.

**Laporan**: bagian Gudang dan Ladang sendiri terpisah, dengan pilihan Harian/Bulanan/Rentang/Tahunan yang sama pada layar dan ekspor. Biaya gudang, gaji sesuai penanggung, biaya/hasil ladang dan panen dapat diperiksa per periode. Tutup buku langsung membuka laporan tanggal tersebut; riwayat penutupan menyediakan tautan laporan harian.

**Gaji karyawan** memakai satu halaman: pilih nama dan nominal, lalu **Simpan dulu / Bayar langsung / Bayar sebagian**. Pilih **Gaji gudang**, **Gaji ladang—ditanggung gudang**, atau **Gaji ladang—ditanggung ladang**, lalu pilih ladangnya bila diperlukan. Laporan **Gaji gudang / Gaji ladang** mengikuti penanggung biaya. Gaji yang belum diambil terkumpul otomatis; **Ambil gaji tersimpan** dapat membayar sebagian atau semua tanpa memilih nota. Kasbon tetap terpisah. Form operasional memakai uang gudang otomatis tanpa pilihan kas/rekening; catatan rekening historis tidak dipindahkan atau dihapus.

**Prediksi & panen** tersedia di /prediksi dan /tanam-petani. Riwayat pasokan dan urutan hasil panen terbentuk dari barang masuk, tanpa form musim tanam, desa, luas, koordinat, atau perkiraan hasil mendatang. Prediksi beli/jual memakai transaksi final dan hasil panen tercatat untuk 7, 30, 60, 90 dan 180 hari; kekurangan riwayat dan hasil pengujian ditandai jelas. Tabel aktivitas menampilkan arus barang dan stok nyata. Sumber luar dan isian acuan tambahan tidak digunakan.

Untuk menjalankan jadwal terus di Windows, termasuk saat browser ditutup:

    .\scripts\install-scheduler.ps1

Installer membuat shortcut Startup milik pengguna dan langsung menjalankan proses tersembunyi. Komputer harus menyala dan pengguna sudah masuk Windows. Penggunaan server Ubuntu mengikuti cron dalam docs/UBUNTU.md.

Proyek berada di `D:\laragon\www\GudangAndra\GudangAndra`.

Untuk workspace yang telah dipasang, jalankan PowerShell dari folder proyek:

```powershell
.\dev.ps1
```

Buka **http://127.0.0.1:8000**. Pada penggunaan pertama, pilih **Buat akun pemilik**. Tidak ada kata sandi bawaan. Isi master, lalu saldo awal sebelum mulai transaksi. Launcher menjalankan Laravel, Vite HMR, dan scheduler selama sesi pengembangan.

Navigasi utama memakai Livewire Navigate. Form transaksi diperbarui tanpa reload
dokumen; harga dan stok pada layar transaksi cepat diperiksa setiap 5 detik saat
terlihat, dengan mempertahankan orang, berat, dan harga khusus yang sedang diisi.
CSS/JavaScript berubah lewat Vite HMR. Perubahan kelas/tampilan komponen PHP
memperbarui komponen Livewire; perubahan layout/halaman memakai navigasi Livewire
ke alamat yang sama. Perubahan layout menginisialisasi kembali isian halaman.

Jika Laravel sudah berjalan melalui Laragon, cukup jalankan `npm run dev` di
terminal terpisah. `npm run build` dipakai untuk aset production, sedangkan
`.\dev.ps1 -NoVite` menjalankan aset hasil build tanpa HMR. Seeder, migration,
dan perubahan konfigurasi tetap memerlukan perintah Artisan yang sesuai;
menyimpan kode seeder tidak otomatis mengubah database.

Sidebar memiliki submenu berdasarkan pekerjaan: sayur/stok, petani, toke, operasional, gaji, ladang, pembukuan, dan pengaturan. Pengeluaran mendukung keperluan baru yang diketik admin. Data petani memperlihatkan hak yang belum dibayar dan utang petani secara terpisah, dengan rincian nota serta alasan kasbon opsional. Pembayaran toke dapat diselesaikan dengan uang dan potongan tambahan yang disepakati; kas dan pendapatan dicatat sesuai nilainya. Lihat [panduan kegiatan harian](docs/PANDUAN.md).

Pemilik/keuangan dapat menyiapkan pesan WhatsApp untuk petani dan toke dari daftar orang, daftar pembayaran, atau rincian saldo. Pilih periode, periksa/edit teks dan nomor, lalu salin atau buka WhatsApp untuk mengirim sendiri. Rekap memisahkan hak petani dari utangnya dan menyertakan cicilan, potongan, retur, serta koreksi sesuai tanggal.

Pembayaran barang masuk/keluar hanya **Bayar nanti**, **Bayar sebagian**, dan **Lunas**. Sebagian meminta nominal; lunas menghitung penuh otomatis. Kas tunai dipakai otomatis, tanpa kolom sumber/tujuan uang atau jadwal pembayaran. Sisa tetap tercatat dan dapat dibayar kemudian.

## Pemakaian sederhana seperti POS

Mulai dari **Mulai & urutan** (`/mulai`). Halaman ini memeriksa data dasar dan menyarankan bagian yang belum tersedia dalam urutan supplier/petani → jenis sayur → pembeli/toke → uang gudang → saldo awal. Supplier dan pembeli pertama bisa ditambahkan langsung dari halaman ini; setelah disimpan pengguna diarahkan ke bagian berikutnya. Konfirmasi mulai tanpa saldo lama memerlukan pernyataan pemilik dan tidak membuat saldo/transaksi contoh.

Beranda menampilkan pintasan barang masuk/keluar, ringkasan saldo, stok harian, dan transaksi terbaru. Katalog sayur tersedia pada bagian yang dapat dibuka di bawahnya. Klik **Sayur masuk** untuk menerima dari petani, **Kirim sayur** untuk penjualan, lalu **Jemput uang** untuk mencatat pembayaran pembeli. Form sayur memakai **satu layar** yang mengutamakan HP dan tablet: nama dipilih di atas, lalu sayur, berat, harga, dan pembayaran. Daftar nama meringkas setelah dipilih, pilihan sayur langsung memfokuskan kolom berat, dan tombol simpan tetap tersedia di bawah layar. Pada desktop, nama berada di kiri dan rincian barang di kanan. Font Public Sans disimpan lokal. Pada HP, form memakai judul dan riwayat di atas serta satu bilah total/simpan di bawah; navigasi bawah kembali muncul di halaman utama. Setelah simpan, isian barang dikosongkan untuk transaksi berikutnya; orang dan tanggal tetap dipilih. Nota dan cetak tersedia tanpa meninggalkan layar kerja. Pembayaran/cicilan, kasbon, pelunasan, dan pengeluaran juga memakai satu halaman: isi jumlah uang, periksa sisa saldo, lalu simpan. Potongan, rincian nota, dan catatan dapat dibuka bila perlu. Nama baru bisa ditambahkan langsung oleh pemilik. Pembayaran bisa lunas, sebagian, atau belakangan; sisa tagihan tersimpan otomatis dan cicilan dialokasikan ke nota terlama.

Pemilik/keuangan membuka **Sayur & stok → Harga harian** untuk mengisi harga beli dan jual seluruh sayur/grade sekaligus lalu **Simpan semua harga**. Pencarian mempertahankan isian sayur lain. Dialog harga juga tersedia dari layar barang masuk/keluar. Kolom boleh kosong saat harga pasar belum diketahui; kosong tidak disimpan sebagai harga nol. Harga awal penjualan selalu memakai harga umum harian. Harga pada baris nota langsung dapat diketik untuk kesepakatan khusus. Tombol **Harga beli hari ini / Harga jual hari ini** mengatur harga harian dari transaksi dan otomatis kembali ke nota setelah simpan; nama serta berat tetap terisi. Perubahan harga umum tidak menimpa harga khusus. Harga khusus hanya berlaku pada nota itu, tanpa aturan permanen per toke. Nota final mempertahankan harga yang sudah tercatat. Catatan tanpa harga dapat disimpan sementara, dan belum memengaruhi stok atau pembukuan.

Pemilik mengelola katalog pada **Sayur & stok → Sayur & grade**: pilih sayur di kiri desktop, ubah seluruh grade/harga di kanan, lalu simpan. Pada HP daftar dan form tampil bergantian; kembali ke daftar mempertahankan isian. Pengaturan foto, umur stok, dan status diringkas dalam bagian yang dapat dibuka. Tombol simpan tetap terjangkau ketika grade banyak.

Pada **Sayur masuk**, setiap baris dapat memakai **Berat bersih** atau **Berat
kotor**. Pilihan bersih langsung menjadi berat barang yang dibeli. Pilihan kotor
menampilkan dua kolom: kotor terlebih dahulu, lalu bersih; selisihnya terlihat
langsung. Berat bersih wajib positif dan tidak boleh melebihi kotor saat final.
Jika baru mengetahui kotor, gunakan **Simpan sementara**, kemudian lanjutkan
catatan tersebut setelah berat bersih tersedia. Stok dan nilai pembelian selalu
mengikuti berat bersih, dan riwayat timbang menyimpan kotor serta selisihnya.

Tersedia 12 jenis bawaan bergambar: tomat, lalap, terong hijau/ungu, jagung, kacang panjang, buncis, timun, cabai merah, wortel, kol, dan sawi hijau. Jenis lain dari arsip tetap dipertahankan. Lalap menggunakan gambar selada yang bisa diganti sesuai produk sebenarnya. Tambah sayur dan ganti foto lewat **Daftar sayur & orang**. Foto bawaan tersimpan lokal, tanpa ketergantungan URL gambar pihak lain.

Panduan interaktif ada di **Cara pakai** (`/panduan`). Untuk keranjang, tara, reject/susut, dan sortir grade, pilih **Timbang & sortir rinci**. Draft lama tetap dibuka dengan formulir asal agar rincian penimbangannya terjaga. Simpan sementara belum memengaruhi stok/kas. Pembukuan FIFO, pembatasan peran, validasi stok/kas, dan tutup buku tetap berlaku pada kedua cara pencatatan.

Untuk pemasangan baru: `composer install`, siapkan `.env` dan MySQL, `php artisan key:generate` (hanya baru), `php artisan migrate`, `php artisan db:seed`, `npm ci`, `npm run build`. Pada upgrade, pertahankan `.env`/APP_KEY dan backup dahulu. **Jangan menjalankan migrate:fresh pada database usaha.**

## Dokumentasi

- [Windows dan Laragon](docs/WINDOWS.md)
- [Deployment Ubuntu/Nginx, HTTPS dan scheduler](docs/UBUNTU.md)
- [Panduan pengguna](docs/PANDUAN.md)
- [Aturan bisnis, ERD dan acceptance criteria](docs/IMPLEMENTATION.md)
- [Hasil verifikasi aktual](docs/VERIFICATION.md)

Data supplier, harga, dan barang masuk lama tetap di database dan tersedia sebagai arsip. Data tersebut tidak otomatis menjadi saldo pembukuan baru; rekonsiliasikan sebelum memasukkan saldo awal.

## Ketentuan perhitungan

Beranda dan **Stok gudang** menyediakan perbandingan harian: stok bawaan + masuk
− terjual − rugi + retur/koreksi = sisa gudang. Sisa tetap bisa dijual pada hari
berikutnya. Tombol **Jual sisa** atau **Catat rugi** mengisi sayur, grade, dan
berat; kerugian baru terbentuk setelah pemilik mengisi alasan dan memfinalisasi.


- Finalisasi harus mengikuti urutan tanggal; koreksi dilakukan pada tanggal terbuka terbaru.
- Draft tidak membentuk stok/jurnal dan tidak otomatis difinalisasi saat tutup buku.
- Pembelian membentuk persediaan/kewajiban; cicilan, kasbon dan transfer bukan omzet.
- FIFO memakai biaya sisa batch dengan pembulatan yang dihabiskan pada pengambilan terakhir.
- Kerusakan setelah dibeli menjadi beban gudang dan tidak mengurangi hak petani.
- Tutup buku otomatis berstatus belum diperiksa hingga kas fisik/rekening diverifikasi.
- Laporan utama mengikuti jurnal; filter grade menunjukkan kontribusi sebelum biaya umum yang belum dialokasikan. Laporan ladang mengikuti asal batch.

## Pengujian

```powershell
php artisan test
```

Test default memakai SQLite in-memory. Uji MySQL harus memakai database khusus berakhiran `_qa` atau `_test`; pengaman menolak database lainnya. Ekstensi zip, SQLite/pdo_sqlite dan bcmath dibutuhkan untuk rangkaian lengkap. Lihat Windows.md untuk perintah alternatif jika ekstensi belum aktif.

Browser QA menggunakan `scripts/browser-check.mjs`, Chrome lokal, dan database fixture terpisah `gudangandra_preview`. Fixture tidak dipasang pada database usaha.

QA layar transaksi cepat: `node scripts/browser-quick-check.mjs`, dengan server khusus port 8011 yang menggunakan `gudangandra_preview`. Skrip memeriksa harga umum/khusus, dua penyimpanan tanpa pindah layar, pengiriman, serta draft pada empat ukuran layar. Skrip membuat transaksi hanya pada database preview. [Asal gambar dan prompt](docs/ASSETS.md).

QA papan harga: `node scripts/browser-daily-price-check.mjs`, dengan server khusus port 8012 yang memakai `gudangandra_preview` dan akun QA dari `scripts/seed-browser.php`. Memeriksa empat ukuran layar, semua grade, simpan lintas pencarian, harga khusus nota, transaksi berikutnya, serta snapshot nota final.

QA pesan kekurangan saldo: `node scripts/browser-payment-check.mjs`. Skrip ini memeriksa pembelian, pengeluaran, kasbon, dan pembayaran petani tanpa menyimpan transaksi. Kedua skrip menerima `BROWSER_BASE_URL=http://127.0.0.1:8012` jika port preview 8011 sedang dipakai; server tersebut harus tetap memakai database `gudangandra_preview`.

QA Livewire/Vite: jalankan Vite dan server preview 8011, lalu
`node scripts/browser-reactive-check.mjs`. Skrip memeriksa navigasi tanpa reload
dokumen, HMR CSS/JavaScript, pembaruan komponen PHP, dan harga dari tab lain.
Skrip hanya mengubah harga pada database preview dan membersihkan file probe.

Printer fisik dan deployment production harus diverifikasi pada perangkat/server tujuan. Tidak ada integrasi Bluetooth/ESC-POS khusus atau timbangan digital. Tidak ada sinkronisasi transaksi offline.
## Data simulasi Payakumbuh

Dataset buatan berlabel SIMULASI tersedia di situs terpisah `http://127.0.0.1:8014`, lengkap dengan unduhan CSV/ZIP. Cara menjalankan, asumsi, dan pemisahan data dijelaskan dalam [panduan simulasi](docs/SIMULASI-PAYAKUMBUH.md).
