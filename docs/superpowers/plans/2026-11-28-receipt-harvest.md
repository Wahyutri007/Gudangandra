# Rencana panen tanpa musim

Spec: docs/superpowers/specs/2026-11-28-receipt-harvest-design.md

Ruling: jawaban pengguna mempertahankan panen dan menghapus formulir musim; lanjut implementasi dalam branch aktif, pertahankan perubahan aplikasi lain dan data usaha. Tidak ada reset database atau commit massal.

1. [x] Tes gagal HarvestReceiptsTest: dua penerimaan, beberapa grade, rangkaian otomatis tanpa metadata tanam, selesai/mulai baru, nomor invalid, rollback, draft/reversal, salah petani, izin.
   Implementasikan migration nullable metadata dan FarmerCrops::current(int,int), ::finish(User,FarmerCrop,array), perbarui ::validateItem. Jalankan tes fokus dan pembukuan.
2. [x] Tes UI gagal untuk nomor disarankan dan reset petani; tampilkan satu input nomor di semua formulir barang masuk. Rekap daftar/detail rangkaian, endpoint penyelesaian, nota dan buku petani tanpa formulir musim.
3. [x] Hubungkan snapshot gabungan dengan fitur panen aktual, bukan perkiraan musim lama. Uji idempotensi, pemisahan tanggal dan sumber opsional; pulihkan acuan pemilik serta jadwal sumber tanpa mewajibkannya pada petani.
4. [x] Full suite, Pint terarah, build, browser 320/390/768/1440, review independen. Backup terenkripsi sebelum migration tambahan; aktifkan ulang hitungan nyata dan pastikan autostart tetap berjalan. Perbarui panduan.

Review focus: nomor sama untuk multi-grade; tidak membentuk rangkaian dari draft; barang masuk tidak menautkan petani lain; penyelesaian tidak mengubah saldo; snapshot tidak memakai data masa depan atau semua arsip sekaligus.

## Ledger

- Klarifikasi pengguna diterima: "yg panen nya tetap yg hilangkan musim itu". Desain mempertahankan data panen aktual dan menghilangkan kewajiban metadata tanam. Eksekusi langsung meneruskan otorisasi sebelumnya.
- RED/GREEN: tujuh tes awal gagal pada grup/nomor/finish/UI yang belum ada, kemudian lulus. Tes kedelapan progress/snapshot gagal karena metode belum ada lalu lulus setelah integrasi. Tes nota cetak gagal tanpa nomor panen lalu lulus setelah penambahan label.
- Ruling: permintaan lama yang tidak mengirim kunci harvest_number diberi nomor berikutnya pada server; formulir baru mengirim kolom tersebut dan menolak kosong/tidak valid. Ini menjaga kompatibilitas tanpa membiarkan penerimaan baru kehilangan nomor.
- Ruling: satu lokasi cuaca per sayur dikelola opsional pemilik, terpisah dari petani; tidak memerlukan rekaman atau rencana musim. Perkiraan manual musim lama tidak dipakai sebagai pasokan masa depan dalam Forecasts.
- Backup terenkripsi sebelum migration tambahan: storage/app/private/backups/gudang-andra-20261128-022111-8f630697.zip. Migration 000002 berhasil tanpa reset/fixture pada database usaha.
- Full suite akhir: 241 passed, 1 skipped, 1424 assertions; satu tes concurrency khusus MySQL memerlukan database pengujian terpisah. Build Vite lulus. Pint hanya file scope fitur; parser PHP integrasi diperiksa.
- Browser preview terpisah: 20 pemeriksaan pada 320/390/768/1440, tidak ada page error; panen 100 kg/Rp500.000 + 25 kg/Rp137.500 = 125 kg/Rp637.500, selesai dan mulai kembali ke-1 lulus. Enam screenshot desktop/HP tersimpan pada .impeccable/review/forecast, tangkapan awal header HP diperbaiki dengan blur dan scroll ke atas.
- Runtime usaha: sinkron sumber selesai tanpa error (0 cuaca/0 harga karena belum ada lokasi/padanan). Forecast run #7 completed, 120 hasil seluruhnya insufficient, sesuai riwayat yang belum cukup. Tidak ada grup panen contoh dibuat pada database usaha. Log scheduler membuktikan eksekusi otomatis pukul 02:25 WIB; shortcut Startup tetap tersedia.
- Review independen akhir: disposition ship, enam screenshot valid, tidak ada temuan material backend/security/accounting. Reviewer menjalankan sembilan tes model (32 assertions) yang lulus. Batas model tanggal asal, snapshot per seri, sasaran matang dan pemisahan HTTP dari transaksi diperiksa ulang.
- Handoff: perubahan disimpan pada branch feat/harvest-forecasts dalam workspace aktif. Tidak ada merge, push, atau commit massal karena aplikasi awal berisi banyak perubahan pengguna yang belum dikomit. Scheduler usaha dibiarkan aktif.
