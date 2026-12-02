# Pembayaran tanpa jadwal pada pencatatan sayur

Permintaan: hanya Bayar nanti, Bayar sebagian, Lunas. Sebagian menampilkan isian nominal; nanti tidak meminta jadwal. Terapkan pada form cepat dan form bertahap yang berbagi EasyEntry. Harga, stok, kas/rekening, potongan kasbon, dan perhitungan sisa tetap memakai validasi/posting yang ada.

Keputusan: hapus pilihan jadwal dari isian dan ringkasan; formulir barang selalu mengirim collection_plan dan due_date null, termasuk saat melanjutkan draft lama. Default jadwal toke tidak diterapkan otomatis. Riwayat nota final dan aturan penagihan lama tetap dapat dibaca. Form timbang rinci tidak menampilkan tanggal pembayaran barang. Tidak ada perubahan skema atau data operasional.

- [x] Buktikan tes gagal: tiga label, tanpa jadwal, seluruh kombinasi nanti/sebagian/lunas pada pembelian/penjualan, nominal dan saldo benar, serta draft lama tidak membawa jadwal tersembunyi.
- [x] Sesuaikan EasyEntry, tampilan QuickEntry, partial pembayaran/ringkasan, dan form rinci; pertahankan pembacaan jadwal historis melalui Collections.
- [x] Uji regresi pada SQLite/MySQL, browser HP/desktop, build, dan perbarui panduan.

Hasil: 67 regresi / 544 assertions pada kedua database; 12 pemeriksaan browser dan enam transaksi preview tanpa jadwal; build/lint/review lulus. Kegagalan suite penuh pada berkas prediksi/petani yang berubah bersamaan dicatat di VERIFICATION.md.

Pengarahan lanjutan: hapus Uang dari / Uang masuk ke pada pencatatan barang. EasyEntry memilih kas tunai aktif pertama menurut ID secara otomatis saat membuka form, memvalidasi pembayaran, dan menyimpan. Pilihan bank tersembunyi tidak boleh mengalihkan pembayaran. Tanpa kas aktif, bayar nanti/draft tetap boleh; pembayaran memerlukan kas aktif dan saldo cukup. Form uang lainnya dan riwayat tetap memakai rekening yang dipilih.

- [x] Buktikan regresi gagal untuk kolom yang dihapus, pemilihan kas melewati bank, saldo kas tetap diperiksa, serta transaksi nanti saat belum ada kas aktif.
- [x] Hapus kolom pada form cepat/bertahap dan otomatis pilih kas di server; uji alur, browser, dan panduan.

Lanjutan lulus: 39 tes inti / 438 assertions pada SQLite dan 69 regresi / 577 assertions pada MySQL; 12 pemeriksaan browser, enam pembayaran ke kas otomatis dan pergerakan bersih +Rp4.000 pada jurnal fixture preview.
