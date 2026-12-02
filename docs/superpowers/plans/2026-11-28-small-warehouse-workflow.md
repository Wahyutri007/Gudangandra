# Alur sederhana untuk gudang kecil

Permintaan pengguna: pencatatan harian tidak berbelit, harga bisa diatur dari sayur masuk/keluar serta sidebar, dan bagian pembukuan cukup Laporan/Tutup buku. Implementasi langsung pada Laravel/Livewire yang ada, tanpa migrasi atau penghapusan catatan usaha.

Keputusan: pakai satu form harian. Harga nota langsung dapat diketik oleh pemilik/keuangan. Pengaturan harga harian pada transaksi menampilkan harga beli atau jual sesuai kegiatan, bisa dibuka untuk semua sayur atau sayur di baris itu, dan kembali otomatis setelah berhasil. Harga khusus tetap berlaku hanya pada nota. Papan sidebar tetap mengisi beli/jual semua grade. Layanan DailyPrices tetap menjaga tanggal, hak akses, angka, transaksi, dan konflik editor.

Menu Kas & pembukuan hanya Laporan dan Tutup buku. Keluarkan transfer, saldo awal, rekening, koreksi generik, dan jurnal dari daftar kegiatan utama. Persiapan awal tetap tersedia melalui panduan persiapan; koreksi nota tetap dari nota terkait. Ringkas tombol pilihan form rinci serta jargon laporan. Fitur petani, toke, kebutuhan gudang, gaji, stok, pembayaran dan histori tetap berfungsi.

- [x] Buktikan regresi menu, pengeditan harga langsung, cakupan harga beli/jual dari transaksi, penolakan dan konflik.
- [x] Susun ulang kontrol harga serta dialog yang dipakai bersama; pangkas pilihan/menu yang berulang dan pembukuan rinci.
- [x] Uji simpan/ulang/transaksi tanpa kehilangan isian, harga khusus, peran, tampilan HP/desktop, build dan regresi aplikasi. Perbarui panduan.

Periksa khusus: pengaturan harga tidak menyimpan nota, tidak mengganti harga khusus, tidak menulis sisi/sayur di luar konteks, tidak menutup dialog ketika gagal, dan tidak menghapus data historis.
