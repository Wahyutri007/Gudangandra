# Data simulasi Payakumbuh

Seluruh orang, harga, transaksi, hasil panen, dan cuaca adalah **SIMULASI** yang dibuat dengan rumus. Lokasi Payakumbuh menjadi konteks skenario; angka ini bukan survei harga atau prakiraan cuaca resmi.

Situs: http://127.0.0.1:8014. Masuk menggunakan akun pemilik yang tersedia saat pembuatan simulasi. Situs usaha tetap memakai database dan sesi terpisah. Jangan mengganti `.env` usaha untuk membuka simulasi.

Dataset dibuat untuk 29 November 2024–28 November 2026:

- 12 sayur, 24 grade, 24 petani buatan, dan 6 pembeli buatan.
- 9.962 dokumen melalui proses pembukuan aplikasi: pembelian, penjualan, kasbon, pembayaran, pupuk, biaya, gaji, kerugian, dan hasil ladang internal.
- 2.116 rangkaian panen dengan nomor panen, jumlah, nilai, hak petani dan status selesai.
- 35.040 catatan harga serta 17.520 acuan pasar buatan. Harga tersedia tiap hari; transaksi sayur setiap hari pada 180 hari pertama, kemudian setiap tiga hari dan tanggal akhir, total 366 hari observasi transaksi.
- Cuaca bulanan buatan, faktor permintaan dan distribusi, serta prediksi beli/jual untuk 7, 30, 60, 90, dan 180 hari. Pengujian model dihitung dari transaksi simulasi, sehingga bukan bukti ketepatan di pasar nyata.

Unduh CSV dari 24 tabel data, manifest asumsi, dan hasil pemeriksaan dari penanda SIMULASI di aplikasi, atau buka `http://127.0.0.1:8014/simulasi/unduh` setelah masuk. Berkas lokal berada di `storage/app/private/simulation/simulasi-payakumbuh.zip`. Paket mencakup kategori, daftar akun pembukuan, dan metadata proses prediksi; tidak memuat akun pengguna, kata sandi, atau sesi. Paket adalah snapshot saat pembuatan; hasil prediksi terbaru tersedia di aplikasi.

Untuk menyiapkan ulang atau melanjutkan proses terputus tanpa menggandakan data:

```powershell
php scripts/seed-payakumbuh-simulation.php
```

Script membaca akun pemilik dari aplikasi usaha, membuat target tetap `gudangandra_simulation`, menjalankan migrasi, mengisi data, menghitung prediksi, menutup hari historis, lalu mengekspor ZIP. Database berisi transaksi tanpa manifest simulasi ditolak. Saat melanjutkan pada hari berikutnya, rentang tanggal asli tetap dipakai. Jangan memakai `migrate:fresh` pada database usaha.

Jalankan situs dan scheduler simulasi tersembunyi beserta autostart saat masuk Windows:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/install-simulation.ps1
```

Prediksi dihitung setiap lima menit selama Windows dan layanan berjalan. Sumber eksternal tidak disinkronkan ke simulasi. Launcher memakai port, cookie, lock, dan jalur cache konfigurasi sendiri serta memeriksa database yang benar-benar dipakai sebelum membuka situs. Tidak mengubah `.env` atau konfigurasi cache aplikasi usaha.

Hapus autostart simulasi (layanan yang sedang berjalan selesai saat keluar Windows):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/install-simulation.ps1 -Remove
```

Log: `storage/logs/simulation-web.log`, `simulation-web-error.log`, dan `simulation-scheduler.log`.
