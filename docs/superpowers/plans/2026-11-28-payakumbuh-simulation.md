# Rencana data simulasi Payakumbuh

Spec: docs/superpowers/specs/2026-11-28-payakumbuh-simulation-design.md

1. [x] RED/GREEN SimulationDataTest: guard mode/database, transaksi/rangkaian/hak petani, keseimbangan jurnal, stok, checkpoint/idempotensi. Implementasikan app/Services/SimulationData.php dengan seed(User,int,?callable):array dan export(string):string.
2. [x] Tambahkan script setup database terpisah, penyalinan akun pemilik tanpa mengekspos kredensial, migrate/seed/perhitungan/export; target literal dan manifest diperiksa sebelum penulisan. Buat 730 hari data dengan progress, verifikasi ringkasan.
3. [x] Tes penanda halaman/nota dan sinkron tanpa HTTP; tambahkan config mode, banner, sumber simulasi dan launcher port8014/cookie serta scheduler terpisah. Pertahankan mode usaha.
4. [x] Full tests/build/Pint, cek browser berisi data dan semua horizon, review independen, ZIP/manifest dan tautan situs, dokumentasi menjalankan ulang.

Review focus: tidak menulis database usaha, label buatan jelas, semua transaksi lewat Warehouse, transaksi harian atomik/resumable, tidak menampilkan metrik validasi buatan, tidak mengekspor autentikasi.

## Ledger

- Ruling: data realistis tetap bernama SIMULASI sesuai pilihan eksplisit pengguna. Lokasi adalah Payakumbuh dan sekitarnya sebagai skenario, tanpa klaim survei harga, kebun, orang, atau cuaca nyata.
- Ruling: gunakan database terpisah dan port berbeda karena data sintetis tidak boleh tercampur dengan pembukuan usaha. Tidak ada reset atau penggantian .env usaha.
- Data selesai: 2024-11-29–2026-11-28, 9.962 dokumen, 2.116 rangkaian panen, 35.040 harga harian, 17.520 harga pasar buatan, 366 hari transaksi sayur, dan 729 hari tutup buku. Sumber luar tidak diambil. Hasil prediksi terbaru 240 berstatus ready, dengan pengujian dihitung pada transaksi simulasi.
- Final: fixed guard koneksi setelah parsing DB_URL — test_resolved_database_url_cannot_bypass_the_simulation_guard RED→GREEN; launcher memakai APP_CONFIG_CACHE tersendiri, URL dinonaktifkan untuk mode simulasi dan koneksi diperiksa sebelum serve. Runtime localhost:8014 terverifikasi.
- Final: fixed resume melintasi pergantian hari — test_resume_continues_after_a_committed_checkpoint_without_repeating_prices RED→GREEN; batas tanggal manifest dipertahankan.
- Final: fixed penanda cetak/ekspor yang bergantung nama gudang — test_printed_reports_keep_simulation_provenance_when_the_warehouse_name_changes dan pemeriksaan nota pada test_seed_creates_consistent_traceable_records_and_can_resume_without_duplicates RED→GREEN. Label ditentukan mode, bukan pengaturan nama.
- Ekspor: 24 CSV, manifest.json dan verification.json; kategori, daftar akun, serta metadata proses prediksi turut diekspor. Tes ZIP memastikan akun pengguna/sesi tidak disertakan. Ukuran hasil akhir 3.531.102 byte; seluruh pemeriksaan keuangan bernilai true.
- Validasi final: php artisan test --compact = 251 passed, 1 skipped, 1.511 assertions; npm run build dan Pint lulus. Browser simulasi: 20 pemeriksaan responsif, 10 kombinasi beli/jual × horizon, unduhan HTTP ZIP lulus, tanpa pageerror. Artefak .impeccable/review/forecast/simulation-browser-check.json.
- Runtime: port8014 dan autostart Gudang Andra Simulasi.lnk aktif, log membuktikan warehouse:forecast berjalan. Usaha gudangandra pada pemeriksaan terakhir mempunyai 1 dokumen dan 0 dokumen bertanda SIMULASI Payakumbuh; tidak direset atau ditimpa. Seluruh 9.962 dokumen simulasi berada di gudangandra_simulation.
- Permintaan lanjutan tampilan stok ditangani dalam docs/superpowers/specs/2026-11-28-stock-readability.md; tidak membatalkan penyelesaian dataset.
