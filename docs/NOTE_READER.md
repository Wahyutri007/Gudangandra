# Pembaca foto nota

Status 28 November 2026: alur unggah → periksa → isi form sudah dibuat dan diuji. Fitur belum diaktifkan pada `.env` usaha. Pilihan mesin pembaca masih menunggu keputusan setelah paket Rumahweb diketahui sebagai Unlimited L. Belum ada deployment atau uji model sungguhan.

## Cara kerja

Pemilik/keuangan membuka Sayur masuk atau Kirim sayur, memilih **Baca foto nota**, lalu mengunggah JPG/PNG/WebP maksimal 5 MB. Foto dibatasi 5000 × 5000 piksel dan diperkecil menjadi maksimal 1600 piksel untuk dibaca. Foto tidak masuk direktori publik.

Hasil pembacaan ditinjau di panel tersendiri. Nama dicocokkan tepat dengan petani/toke aktif; sayur/grade dicocokkan dengan katalog aktif. Nama yang tidak dikenali atau grade yang ambigu harus dipilih admin. Berat dan harga dengan satuan selain kg dikosongkan untuk diperiksa. Harga yang kosong memakai harga harian ketika dimasukkan ke form.

**Ganti isian form** mengganti nama, tanggal yang terbaca, serta daftar sayur. Catatan admin tetap. Pembayaran diatur ulang ke **Bayar nanti**, uang dibayar dan potongan menjadi nol; admin memilih ulang pembayaran. Harga terbaca hanya berlaku pada nota itu. Unggah dan pembacaan tidak membuat nota, stok, pembayaran, atau harga harian.

Mengganti foto membuang hasil foto sebelumnya. Pembacaan gagal/batal tidak mengubah isian transaksi. PDF belum didukung; gunakan foto halaman nota. Akurasi tulisan tangan, foto buram dan nota panjang belum diverifikasi.

## Paket hosting pengguna

Unlimited L adalah shared hosting. Spesifikasi Large yang dipublikasikan Rumahweb menyebut maksimal RAM 3 GB/CPU 2 core, dan AUP menyebut penggunaan berat dapat diturunkan ke resource yang digaransi (Large: RAM 2 GB). Ini bukan konfirmasi resource aktual akun; cPanel/dukungan Rumahweb tetap perlu diperiksa.

- [Spesifikasi resmi](https://www.rumahweb.com/promo-hosting-mantap/)
- [AUP resmi](https://www.rumahweb.com/acceptable-use-policy-aup/)

Menaruh Laravel dan model dalam satu repositori tidak mengurangi kebutuhan memori model. Paket VPS pada `compose.yaml` adalah rancangan untuk satu server yang bisa menjalankan Docker, bukan paket deploy untuk Unlimited L. Pilihan yang masih terbuka: OCR di browser pada hosting yang sekarang, API AI dari Laravel, atau model sendiri bersama aplikasi pada satu VPS. Tidak ada gambar yang dikirim ke API eksternal oleh implementasi saat ini.

## Model lokal / VPS jika dipilih

Model: [Qwen3-VL-2B-Instruct GGUF resmi Qwen](https://huggingface.co/Qwen/Qwen3-VL-2B-Instruct-GGUF), teks Q4_K_M 1.107.409.952 byte + proyektor F16 819.394.848 byte. Runtime Windows llama.cpp b12823 CUDA 12.4; unduhan diverifikasi SHA256. Runtime di `%LOCALAPPDATA%\GudangAndraAI`, model di `D:\GudangAndraModels`, di luar Git. Ini tetap dikelola dari skrip proyek yang sama.

```powershell
# Hanya jika pilihan model sendiri dilanjutkan:
.\scripts\setup-note-reader.ps1
.\scripts\start-all.ps1
# Untuk menghentikan mesin pembaca yang dimulai proyek:
.\scripts\stop-note-reader.ps1
```

Aktifkan `NOTE_READER_ENABLED=true` setelah model selesai diunduh dan diuji. Alamat default `http://127.0.0.1:11435/v1`. Server model hanya mendengarkan loopback. `-CpuOnly` tersedia pada `start-note-reader.ps1`.

Unduhan dihentikan setelah paket hosting dikonfirmasi: model teks baru sebagian (793.411.584 byte), proyektor belum diunduh. File sebagian dapat dilanjutkan oleh setup. **Model belum siap digunakan.** Pembersihan cache Gradle/Go/build/temp lama ditolak pemeriksaan izin otomatis; file pribadi, proyek, backup dan cache lama tidak dihapus. Penghapusan arsip hasil unduhan runtime sendiri dilakukan setelah ekstraksi dan verifikasi berhasil.

Untuk VPS, semua konfigurasi ada dalam proyek: aplikasi PHP 8.4, database, scheduler, HTTPS dan model internal. Jalankan hanya setelah menyiapkan VPS, domain, backup bila upgrade, Docker Engine + Compose, serta ruang/memori yang cukup:

```sh
sh scripts/deploy-vps.sh gudang.domainanda.com
docker compose --env-file .env.deploy exec app php artisan warehouse:owner
```

Skrip membuat `.env.deploy` dan kunci acak hanya saat file belum ada. Database/model/storage memakai volume persisten; database dan model tidak dipublikasikan ke internet. Jangan menghapus volume pada upgrade. Paket ini belum diuji dengan Docker Engine/server sungguhan; yang sudah diperiksa adalah sintaks shell dan validasi Compose. Perkiraan awal VPS RAM 8 GB perlu diuji dengan nota nyata sebelum dinyatakan memadai.

## Verifikasi

`php artisan test --compact tests/Feature/NoteImportTest.php tests/Feature/QuickEntryTest.php tests/Feature/SimpleWarehouseWorkflowTest.php`: 30 tes/321 assertion lulus. Suite penuh sebelum perbaikan hasil foto lama: 331 tes/2137 assertion lulus, satu pengujian kunci MySQL dilewati pada SQLite. `npm run build` lulus.

`node scripts/browser-note-import-check.mjs`: empat alur (sayur masuk/kirim × 390/1440 px), respons model tiruan, 0 transaksi dibuat dan 0 kesalahan JavaScript. Memeriksa unggahan tidak valid, panel kesalahan tetap terbuka, hasil ditinjau sebelum masuk ke form, koreksi berat dan pembayaran default. Pengujian ini memakai database `gudangandra_preview` dan server preview 8012; tidak mengukur akurasi model. Tidak menggunakan transaksi usaha.
