# Penyesuaian stok langsung

Permintaan pengguna: persingkat proses bisnis stok, hilangkan kerumitan opname. Implementasi mengikuti aplikasi Laravel/Livewire yang ada.

Desain: di halaman stok, buka Sesuaikan stok, pilih grade dan isi berat fisik akhir. Arah serta selisih dihitung server. Modal otomatis dari stok saat ini atau batch terakhir; input modal hanya jika belum ada dasar. Catatan tambahan opsional, alasan timbang dan angka sebelum/sesudah otomatis dicatat. Satu tombol Simpan stok, tanpa tahapan draft/finalisasi. Tautan opname lama membuka formulir sederhana yang sama. Draft opname lama tetap bisa dilanjutkan melalui formulir sebelumnya.

Keamanan pembukuan: semua koreksi tetap melalui Warehouse::submit, kunci bisnis, stok diperiksa ulang agar perubahan bersamaan tidak tertimpa, dan idempotensi mencegah kirim ganda. Hasil panen, nomor panen, serta hak petani tidak diedit. Koreksi hanya tanggal hari ini yang terbuka; filter tanggal/pihak pada halaman tidak mengubah cakupan hitungan fisik per grade.

1. [x] Tes RED: isi berat akhir, tambah/kurang otomatis, modal otomatis/bersyarat, stok berubah bersamaan, hak petani tetap, izin dan kirim ganda.
2. [x] Service penyesuaian dan komponen Livewire; gunakan pembukuan yang ada.
3. [x] Formulir langsung pada halaman stok dan rute lama, label sederhana, tombol per grade.
4. [x] Tes fokus/full, browser 320/390/768/1440, build/Pint, review akhir.

## Ledger

- Keputusan implementasi: fokus alur stok yang sedang dibahas. Pemisahan catatan panen dan stok dilakukan otomatis agar pengguna tidak perlu memikirkan jurnal atau arah koreksi.
- Form create adjustment kini memakai StockCorrection, sedangkan draft lama tetap TransactionForm. Sidebar bernama Sesuaikan stok; aksi per grade membuka formulir langsung di halaman stok. Angka hitung adalah berat fisik akhir seluruh gudang hari ini, tidak mengikuti filter pihak atau tanggal lama.
- Hasil RED→GREEN: absolute count, tambahan otomatis dengan modal tercatat, modal pertama bersyarat, hitungan nol, replay UUID, snapshot kedaluwarsa dan refresh/retry, hak petani, izin owner, serta injeksi public form terhadap properti server.
- Final: fixed modal yang berasal dari pembelian reversed — test_reversed_purchases_cannot_supply_the_cost_of_extra_stock RED (9000 dibanding 5000)→GREEN, mencakup riwayat sah dan tidak ada riwayat sah. Batch sumber final/finalized saja dipakai untuk fallback.
- UI: scroll-margin96px menjaga judul dan tombol Tutup terlihat di bawah header sticky. Screenshot diperiksa pada .impeccable/review/stock-correction/form-390.png, form-1440.png, page-390.png, page-1440.png.
- Browser preview 320/390/768/1440 lulus tanpa pageerror: kurangi 30→27,5 kg lalu tambah menjadi31 kg, hak petani tetap Rp500.000. Artefak verification.json berada pada folder review yang sama. Tidak menyimpan transaksi uji pada database usaha.
- Validasi akhir: php artisan test --compact 276 passed, 1 skipped, 1.689 assertions (54,20 detik); npm run build dan Pint lulus. Review independen disposition ship, tanpa temuan material tersisa atau minor ditunda.
