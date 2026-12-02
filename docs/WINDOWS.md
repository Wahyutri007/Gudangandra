# Menjalankan di Windows / Laragon

Kebutuhan: PHP **8.4.1+**, MySQL **8**, Node **22.12+**, Composer 2.
Ekstensi PHP: bcmath, pdo_mysql, mbstring, intl, fileinfo, gd, dom, xml,
xmlreader, xmlwriter, zip, openssl. SQLite/pdo_sqlite hanya untuk unit test lokal.

Direktori aplikasi sebenarnya adalah `GudangAndra/GudangAndra`.
Jangan arahkan document root web server ke folder induk; gunakan `public`.

## Proyek baru

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
# Buat database MySQL kosong dan sesuaikan DB_* pada .env
php artisan migrate
php artisan db:seed
npm ci
npm run build
.\dev.ps1
```

Seeder mengisi kategori biaya dan jenis sayur beserta kualitas awal, serta menyalin nama supplier lama menjadi petani tanpa membawa saldo. Tidak membuat akun dengan kata sandi bawaan,
saldo, maupun transaksi fiktif. Buka `/setup` pada lingkungan `local` untuk
membuat pemilik pertama, atau jalankan `php artisan warehouse:owner`.
Fasilitas setup lokal ditutup setelah pemilik pertama ada.

## Memperbarui proyek lama

Pertahankan `.env`, APP_KEY, dan database. Buat backup sebelum memperbarui.
Jangan menjalankan `migrate:fresh`, `db:wipe`, atau `key:generate` pada data usaha.

```powershell
composer install
npm ci
npm run build
php artisan route:clear
php artisan view:clear
php artisan config:clear
php artisan migrate
php artisan db:seed
```

Migration baru bersifat penambahan. Prasyarat legacy memperbaiki urutan nama
migration lama tanpa menghapus tabel. Arsip supplier/barang masuk/harga lama
tersedia di Pengaturan → Arsip; cocokkan arsip dan masukkan saldo awal secara
sadar agar transaksi lama tidak dihitung dua kali. Akun lama tetap ada dengan
peran petugas; buat pemilik pertama melalui setup lokal jika belum ada pemilik.

## PHP dan Node yang dipakai

Pilih PHP 8.4.1 atau lebih baru pada Laragon. Aktifkan `extension=zip` dan `extension=bcmath`
di php.ini yang dipakai web server, lalu restart Laragon. `dev.ps1` otomatis
menambahkan zip jika ekstensi belum aktif. Periksa `php -v`, `php -m`, `node -v`.
Jika npm Laragon masih memilih Node 18, gunakan npm-cli.js dengan Node 22 atau
perbaiki PATH; build sudah membutuhkan Node 22.12+.

Jika `php artisan serve` melaporkan PHP 8.2.23, terminal masih memilih PHP lama
dari PATH. Jalankan `./dev.ps1` dari direktori aplikasi; launcher memakai PHP
8.4.7 Laragon secara langsung, mengaktifkan zip, dan menjalankan scheduler.
Untuk memakai perintah `php` biasa pada sesi PowerShell yang sedang terbuka:

```powershell
$env:Path = 'D:\laragon\bin\php\php-8.4.7-Win32-vs17-x64;' + $env:Path
php -v
php -d extension=zip artisan serve
```

Perubahan PATH ini hanya berlaku pada terminal tersebut. Untuk memilih runtime
Laragon secara permanen, pilih PHP 8.4.7 pada menu PHP Laragon, lalu sesuaikan
PATH Windows agar direktori PHP tersebut mendahului direktori PHP lama.
Buka terminal baru dan periksa `where.exe php` serta `php -v`.

Jika PATH sistem dilindungi Administrator dan tetap mendahulukan PHP lama,
profil PowerShell pengguna dapat mendahulukan PHP 8.4.7 saat terminal dibuka.
Pada komputer ini pengaturan tersebut ada di `$PROFILE.CurrentUserAllHosts`.
Untuk memuatnya di terminal yang sudah terbuka, jalankan:

```powershell
. $PROFILE.CurrentUserAllHosts
php -v
```

Gunakan `PHP_CLI_SERVER_WORKERS=1` pada `.env` untuk server pengembangan Windows.
Nilai ini menghindari peringatan worker saat menjalankan `php artisan serve`.

Jika migration menampilkan `SQLSTATE[HY000] [2002]` dengan koneksi ditolak di
`127.0.0.1:3306`, jalankan MySQL melalui tombol **Start All** atau menu MySQL
di Laragon. Setelah MySQL aktif, jalankan `php artisan migrate`. Pesan
`Nothing to migrate` berarti seluruh migration sudah diterapkan.

`dev.ps1 -Port 8001 -Php 'C:\lokasi\php.exe'` memilih runtime lain. Launcher
menjalankan Vite pada `127.0.0.1:5173` dan scheduler tersembunyi. Proses yang
dibuat launcher dihentikan ketika server dihentikan; sesi Vite proyek yang
sudah berjalan dipakai kembali. Gunakan `-VitePort 5174` jika perlu port lain.
Log Vite ada di `storage/logs/vite-local.log` dan `vite-local-error.log`.

Simpan CSS/JavaScript untuk melihat HMR tanpa reload dokumen. Perubahan
komponen PHP/Blade memperbarui Livewire; perubahan layout memakai navigasi
Livewire dan menginisialisasi ulang isian halaman. Untuk memakai aset build,
hentikan Vite, jalankan `npm run build`, lalu `dev.ps1 -NoVite`.
`-NoScheduler` tersedia untuk sesi pengujian yang tidak menjalankan tugas jadwal.
Seeder dan migration tidak dijalankan otomatis saat file disimpan.

Ini server pengembangan. Untuk Laragon Apache/Nginx, gunakan document root
`public`, jalankan `npm run dev` dan `php artisan schedule:work` di terminal terpisah, atau
buat Task Scheduler yang menjalankan `php artisan schedule:run` setiap menit.

## Pengujian

```powershell
php artisan test
# Jika sqlite dan zip belum diaktifkan pada php.ini:
php -d extension=pdo_sqlite -d extension=sqlite3 -d extension=zip vendor/pestphp/pest/bin/pest
```

Uji MySQL harus memakai database khusus dengan akhiran `_qa` atau `_test`.
TestCase menolak nama database lain sebelum melakukan reset test.

```powershell
$env:DB_CONNECTION='mysql'
$env:DB_DATABASE='gudangandra_qa'
php -d extension=zip vendor/pestphp/pest/bin/pest
```

Hapus variabel lingkungan tersebut dari terminal pengujian sebelum menjalankan
server operasional. Uji dua proses bersamaan hanya berjalan di MySQL.

## Backup dan pemulihan

Unduh dari Pengaturan atau `php artisan warehouse:backup`. Arsip ZIP berisi
database dan lampiran yang dienkripsi memakai APP_KEY; `.env` tidak disertakan.
Simpan APP_KEY secara aman di tempat terpisah dan uji pemulihan berkala.

Pemulihan: siapkan **database baru**, arahkan `.env` ke database tersebut,
gunakan APP_KEY yang sama, jalankan `php artisan migrate` tanpa seed, kemudian:

```powershell
php artisan warehouse:restore 'C:\backup\gudang-andra-....zip'
```

Restore menolak database yang sudah berisi pengguna/data operasional. Setelah
berhasil, cocokkan kas, piutang, kewajiban, stok, dan bukti sebelum mengganti
konfigurasi server utama. Jangan menimpa database lama untuk mencoba restore.

## Prediksi otomatis meskipun browser ditutup

Dari folder proyek:

    .\scripts\install-scheduler.ps1

Installer menjalankan proses PowerShell tersembunyi sekarang dan memasang shortcut **Gudang Andra Scheduler** di folder Startup pengguna Windows saat ini. Tidak membutuhkan kata sandi atau hak administrator. Proses memanggil artisan schedule:run tiap menit; prediksi dari catatan gudang diperiksa tiap lima menit. Tidak perlu isian kebun atau sinkron sumber luar. Kunci berkas mencegah dua salinan service ini berjalan bersamaan.

Komputer harus menyala dan pengguna sudah masuk Windows. Menutup browser atau launcher web tidak menghentikan service. Setelah pindah folder proyek/PHP, jalankan installer kembali dari folder yang benar. Untuk deployment tanpa pengguna masuk, gunakan server Ubuntu dengan cron.

Periksa storage/logs/scheduler-service.log atau jalankan php artisan schedule:list. Log service diputar setelah 5 MB. Perhitungan prediksi tidak mengubah transaksi keuangan.

    php artisan warehouse:forecast --force
    .\scripts\install-scheduler.ps1 -Remove

Perintah terakhir menghapus autostart; proses yang sudah berjalan berakhir ketika pengguna keluar dari Windows. Jika menjalankan dev.ps1 bersamaan dengan service ini, gunakan -NoScheduler agar hanya satu pelaksana jadwal yang dipakai.
