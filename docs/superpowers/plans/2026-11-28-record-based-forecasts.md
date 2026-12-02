# Prediksi hanya dari catatan gudang

Keputusan pengguna: otomatis dari barang masuk, penjualan, stok, dan hasil panen yang sudah tercatat. Tidak perlu form musim tanam, desa, luas tanah, koordinat, jadwal petik, atau perkiraan produksi yang tidak diketahui. Keputusan ini menggantikan kebutuhan input musim/sumber luar pada rencana prediksi sebelumnya.

- [x] Buktikan transaksi tetap dapat disimpan tanpa musim walaupun ada catatan musim lama; UI tidak lagi meminta data tersebut.
- [x] Hentikan form musim dan acuan luar. Alihkan menu panen menjadi riwayat pasokan dari nota final, dengan tautan nota asal. Pertahankan catatan lama sebagai arsip, tanpa mengubah transaksi/jurnal.
- [x] Pertahankan mesin prediksi harga yang sudah memakai harga transaksi final. Hapus ketergantungan isian musim, cuaca, pasar luar, dan faktor manual dari fingerprint, alasan, serta dashboard. Rangkaian hasil dari nota dapat terbentuk otomatis; nomor panen tetap tersedia untuk beberapa kiriman dari petik yang sama. Tampilkan pasokan aktual dan stok; jangan mengarang jadwal atau jumlah panen mendatang.
- [x] Hentikan sinkron sumber luar otomatis dan perintah sinkron lama. Tidak ada migrasi penghapusan data.
- [x] Jalankan tes transaksi/prediksi dan suite aplikasi. Periksa form barang serta prediksi di HP/tablet/desktop dan hitung ulang hasil dari catatan usaha yang sudah ada.

Validasi hak akses, presisi, FIFO, tanggal, draft, reversal, dan hubungan nota lama tetap berlaku. Riwayat harga yang belum cukup menghasilkan status belum cukup, bukan angka atau akurasi buatan.
