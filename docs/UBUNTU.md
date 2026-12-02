# Deployment Ubuntu dengan Nginx

Gunakan PHP 8.4+ FPM/CLI dengan bcmath, mysql, mbstring, intl, gd, xml, curl,
zip; MySQL 8; Composer 2; Node 22.12+. Gunakan akun OS aplikasi dan pengguna
database khusus. Deployment ke production tidak dijalankan oleh agen.

1. Salin source tanpa `.env`, node_modules, vendor pengembangan, log, atau data
   preview. Buat database dan akun MySQL dengan izin pada satu database itu.
2. Isi `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`,
   koneksi MySQL, `APP_LOCALE=id`, `SESSION_SECURE_COOKIE=true`,
   `SESSION_ENCRYPT=true`, `QUEUE_CONNECTION=sync`.
3. Untuk pemasangan baru saja, buat APP_KEY. Untuk upgrade/restore, pertahankan
   kunci lama. Backup database dan file privat sebelum perubahan.

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan db:seed --force
php artisan warehouse:owner
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Berikan izin tulis hanya pada `storage` dan `bootstrap/cache`. File bukti dan
backup tetap di storage privat; tidak memerlukan `storage:link`. Kredensial
database dan APP_KEY tidak boleh masuk Git atau document root publik.

Contoh konfigurasi server Nginx (sesuaikan socket dan domain):

```nginx
server {
    listen 443 ssl;
    server_name gudang.example.com;
    root /var/www/gudang-andra/public;
    index index.php;
    client_max_body_size 6m;
    # ssl_certificate dan ssl_certificate_key dari sertifikat HTTPS Anda
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /service-worker.js { add_header Cache-Control "no-cache"; }
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

Tambahkan server HTTP yang mengalihkan ke HTTPS. Aktifkan sertifikat dengan
prosedur server Anda. PWA membutuhkan HTTPS (localhost dikecualikan browser).

## Scheduler wajib

Crontab akun aplikasi:

```cron
* * * * * cd /var/www/gudang-andra && /usr/bin/php artisan schedule:run >> storage/logs/scheduler.log 2>&1
```

Jadwal aplikasi memakai Asia/Jakarta, menutup hari sebelumnya pukul 00:00 WIB,
serta memulihkan setiap jam. Login/akses aplikasi juga memicu recovery yang
dibatasi sekali per menit. Kunci database dan nomor periode unik mencegah
penutupan maupun transaksi ganda. Tidak memerlukan queue worker.

Cron di atas juga memeriksa prediksi setiap lima menit tanpa browser atau queue worker. Prediksi memakai transaksi dan hasil panen yang sudah tercatat; tidak perlu mengisi musim, lokasi, luas kebun, atau acuan tambahan. Sinkron sumber luar tidak dijalankan. Pemeriksaan manual: php artisan warehouse:forecast --force.

Pantau log scheduler/Laravel, ruang disk, dan halaman Tutup Buku. Jadwalkan
backup melalui `php artisan warehouse:backup` dan salin ke tempat terpisah.
Atur retensi di server; aplikasi tidak otomatis menghapus backup. Pastikan
jumlah backup tidak memenuhi disk. Panduan pemulihan ada di WINDOWS.md dan
berlaku juga di Linux dengan penyesuaian path.

Sebelum dipakai operasional, jalankan pengujian di database test terpisah,
isi saldo awal terverifikasi, uji cetak pada printer fisik, periksa HTTPS/PWA,
dan uji pemulihan backup pada database baru. Tidak ada integrasi Bluetooth,
timbangan digital, atau ESC/POS khusus pada versi ini.
