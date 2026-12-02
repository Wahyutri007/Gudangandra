# Panen berurutan tanpa formulir musim

Pengguna mengklarifikasi: panen tetap dicatat, yang dihilangkan adalah musim tanam. Ini menggantikan kewajiban formulir musim pada spesifikasi sebelumnya. Otorisasi implementasi langsung tetap berlaku.

Barang masuk menampilkan nomor panen yang disarankan per petani dan sayur. Rangkaian panen terbentuk otomatis pada nota final pertama; lokasi, luas, tanggal tanam dan perkiraan akhir musim tidak diwajibkan atau diisi dengan data rekaan. Kualitas berbeda/pengiriman terpisah boleh memakai nomor sama. Pengguna dapat menyelesaikan rangkaian dari rekap; penerimaan berikutnya membuka rangkaian baru. Nomor tersimpan pada item transaksi sehingga nota, kilogram dan nilai hak petani dapat ditelusuri. Draft dan pembalikan tidak dihitung. Nilai hasil tetap berbeda dari kas dibayar.

Pilihan implementasi: pakai relasi farmer_crops yang sudah ada sebagai kelompok penerimaan; jadikan metadata tanam nullable melalui migration tambahan. Ini menjaga tautan nota lama dan menghindari tabel kedua dengan fungsi sama. Formulir musim tetap tidak tersedia. Pengelompokan dan penutupan mengikuti kunci transaksi bisnis yang sama dengan pembukuan untuk mencegah rangkaian ganda.

Prediksi otomatis tetap berjalan tiap lima menit. Riwayat panen aktual menjadi snapshot sinyal per grade/sisi/horizon; model gabungan baru layak setelah cukup sasaran aktual dan pengujian maju. Cuaca/pasar tetap acuan opsional pemilik, tidak membebani pencatatan petani. Rencana tanam/jumlah produksi wilayah yang tidak diketahui tetap dinyatakan tidak diketahui. Perkiraan lama musim tidak menjadi pasokan masa depan pada alur baru.

Verifikasi: pengelompokan otomatis, nomor wajib/valid pada formulir, beberapa grade satu panen, petani/sayur berbeda, draft, transaksi dibalik, penyelesaian dan mulai baru, penolakan tautan rangkaian selesai, izin, rekap nilai, snapshot, scheduler, serta browser HP/desktop.
