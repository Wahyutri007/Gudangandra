# Periode tanam ladang dan pilihan panen sesuai tanaman

Goal: dropdown panen hanya tanaman yang dipilih pada ladang/periode aktif; tutup periode dengan tanggal, simpan durasi dan riwayatnya, lalu mulai periode baru dengan tanggal dan tanaman baru. Nomor panen kembali 1 per periode/sayur. Permintaan terbaru menggantikan larangan periode pada alur lama; tidak ada menu musim terpisah.

Architecture: farm_periods menyimpan nomor/tanggal mulai/selesai per ladang, farm_period_products menyimpan snapshot jenis sayur. crop_cycles tetap identitas jurnal, ditautkan ke farm_period_id agar jurnal/asal stok lama tidak diubah. Migrasi mengelompokkan penampung lama tiap ladang sebagai periode awal dan menyalin pilihan tanaman yang sudah ada. Penutupan menyimpan akhir/durasi dan mencatat sisa FARM_WIP sebagai LOSS melalui farm_close; tidak menambah kas keluar. Periode baru membuat penampung biaya baru dan tidak mengambil saldo periode lama. Stok lama tetap boleh terjual dengan laba tercatat pada periode asal.

Constraints: hanya pemilik mengelola periode; kunci business_locks yang sama melindungi transaksi, edit tanaman, penutupan dan periode baru. Tidak menulis ulang jurnal lama. Formulir panen aktif memfilter timbang dan grade, validasi server menolak tanaman di luar snapshot meskipun request diubah. Produk historis dan periode selesai tetap tampil di laporan; tanggal akhir tidak boleh mendahului aktivitas periode. Saldo biaya akhir ditampilkan sebelum tombol tutup; penutupan finansial mengikuti aturan tanggal terbuka/berurutan yang sudah ada. Hanya satu periode aktif per ladang. Pilihan farm_period_id di laporan harus cocok dengan ladang.

- [x] RED: tanaman per ladang tersaring dan pilihan lama dibersihkan saat pindah ladang; server menolak produk salah; mulai/tutup/mulai lagi menyimpan snapshot/durasi dan mereset nomor; biaya dan laporan antarperiode tidak tercampur; sisa biaya ditutup sekali; replay/otorisasi/tanggal salah tidak mengubah data.
- [x] GREEN data: migration tabel periode/snapshot dan FK nullable, backfill konservatif; FarmPeriods service memulai, mengubah tanaman sebelum dipakai, menutup dan mencatat biaya akhir atomik; integrasi master, FarmCosts, Warehouse.
- [x] GREEN UI: panen memakai tanaman aktif untuk grade dan timbang; master menampilkan periode aktif + penutupan + mulai baru; dashboard riwayat periode dan filter snapshot/biaya/panen/hasil.
- [x] Verify: tes terkait/full, Pint/build; backup+migrasi usaha/preview/simulasi; browser mobile/desktop start→harvest→close→replant dan snapshot laporan; review akhir.

Ledger: pertahankan caller pembukuan lama tanpa periode pada data lama (legacy), tetapi formulir user wajib memiliki periode/tanaman. Ladang yang sudah memiliki periode selesai tidak otomatis dibuka oleh transaksi baru. Tutup membutuhkan tanggal final terbuka sesuai aturan aplikasi dan menampilkan nilai biaya akhir sebelum disimpan.

## Verifikasi 30 November 2026

- Semua tes: 354 lulus, 1 dilewati, 2.399 assertion. Tes ladang/periode/biaya: 22 lulus, 208 assertion. Pint lulus untuk service/controller/migrasi/tes/fixture periode baru; file lama yang masih memiliki masalah format di luar perubahan ini tidak diformat ulang secara massal.
- Build Vite lulus. Penyebab tampilan tanpa gaya adalah public/hot yang masih menunjuk port5173 setelah server Vite berhenti. File sementara tersebut dihapus setelah koneksinya diverifikasi mati; halaman8000 kini memuat CSS hasil build dengan HTTP200.
- Browser preview: 30 pemeriksaan lebar320/390/768/1024/1440 untuk Data ladang, panen, tutup, tanam baru, dashboard dan periode lama; tanpa overflow halaman atau galat JavaScript. Siklus panen15→tutup→tanam sayur baru mereset nomor ke1. Snapshot tanaman dan biaya periode lama tetap terpisah. Laporan mempertahankan filter periode saat diterapkan/drilldown.
- Browser tiga tab membuktikan formulir panen dan biaya yang dibuka sebelum pergantian periode ditolak setelah tutup→tanam sayur sama pada hari sama. Saldo produksi periode baru tetap Rp50.000 dan tidak ada stok tambahan. Pilihan ladang biaya memakai wire:model.live agar periode dipasangkan saat dipilih.
- Hasil browser dan gambar: .impeccable/review/farm-period/verification.json, stale-verification.json dan PNG. Data QA hanya di gudangandra_preview; tidak ada transaksi QA pada database usaha.
- Migrasi000005 berstatus Ran pada usaha, preview dan simulasi. Backup usaha: storage/app/private/backups/gudang-andra-20261130-215028-daee8f01.zip.
- Review menutup kasus lama: snapshot kosong dapat dilengkapi sekali dengan semua sayur panen historis; periode pertama mengadopsi penampung biaya lama; farm_close tidak dapat dibuka sebagai transaksi umum; nama ladang/nomor periode terlihat pada halaman tutup di HP.
