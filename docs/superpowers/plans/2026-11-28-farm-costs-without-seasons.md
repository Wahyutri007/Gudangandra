# Biaya per ladang tanpa musim

Permintaan: hapus musim dari alur ladang; biaya bahan/kebutuhan seperti bibit dan pupuk dicatat per Ladang A/B/C. Gaji karyawan tetap biaya bersama, dicatat sekali per karyawan walaupun bekerja di banyak ladang.

Desain: formulir biaya ringkas memilih ladang, kategori khusus nonupah, nominal dan catatan opsional; satu aksi simpan. Panen ladang juga langsung memilih ladang. Menu musim hilang dan tautan lama diarahkan ke data ladang. Siapkan kategori bahan serta Ladang A/B/C jika master ladang masih kosong.

Kompatibilitas: pertahankan crop_cycles sebagai identitas pembukuan internal untuk catatan lama. Pilihan farm_id dipetakan otomatis ke penampung biaya internal. Panen dengan farm_id memakai sisa biaya seluruh penampung milik ladang yang sama, termasuk musim lama, tanpa meminjam biaya ladang lain. Tidak mengubah jurnal lama. Laporan menggabungkan seluruh penampung menjadi satu baris per ladang, disertai rincian kategori. Upah tetap OPEX/payroll umum.

1. [x] Tes gagal untuk biaya langsung per ladang, kategori nonupah, gaji bersama, konsumsi biaya lama antarpenampung, rekap/rekap kategori dan formulir tanpa musim.
2. [x] Service FarmCosts, integrasi Warehouse/TransactionForm, referensi kategori dan master awal melalui migration data yang tidak menghapus riwayat.
3. [x] Formulir ringkas, pilihan ladang pada panen, navigasi dan laporan per ladang, detail asal ladang.
4. [x] Backup sebelum migrasi lokal; migrasi usaha/preview/simulasi; tes penuh, Pint/build, browser ponsel/desktop, review akhir.

Keputusan: model akuntansi lama dipertahankan di belakang layar supaya penghapusan pilihan musim tidak menghapus biaya atau riwayat yang sudah dicatat.

Catatan pelaksanaan:

- Backup terenkripsi sebelum migrasi: `storage/app/private/backups/gudang-andra-20261128-085317-12d9d0d1.zip`. Migrasi referensi berhasil pada database usaha, preview, dan simulasi. Pengujian transaksi browser hanya menulis ke `gudangandra_preview` dan script memeriksa nama database sebelum menulis.
- Tujuh tes FarmCosts lulus (47 assertions): biaya/kategori per ladang, gaji bersama, penolakan kategori upah, konsumsi biaya lama, larangan mengambil biaya ladang lain, reversal, formulir, detail/nota, serta rekap dengan Rupiah.
- Rekap layar diringkas menjadi lima kolom; unduhan tetap menyertakan rincian panen dan hasil penjualan. Biaya produksi periode dan saldo biaya pada tanggal akhir diberi label berbeda.
- Browser lulus 12 pemeriksaan pada lebar 320/390/768/1440: biaya, panen, dan laporan tanpa overflow. Penyimpanan biaya Ladang A Rp25.000 dan Ladang B Rp40.000 terverifikasi; gaji bersama hanya satu catatan Rp100.000. Tidak ada pageerror. Bukti di `.impeccable/review/farm-costs/`.
- Build Vite dan Pint untuk file PHP baru/tes lulus. Review independen menyatakan `ship`, tanpa temuan material pada alokasi biaya, kompatibilitas jurnal lama, reversal, gaji, migrasi, atau formulir.
- Tes penuh setelah perapian rekap: 308 lulus, 1 dilewati, 1.903 assertions (64,13 detik).
