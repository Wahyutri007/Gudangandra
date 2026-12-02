# Data simulasi Payakumbuh

Pengguna memilih data realistis yang ditandai simulasi, dengan daerah Payakumbuh. Otorisasi ini menggantikan permintaan awal yang menyebut data nyata buatan sendiri.

Sediakan database lokal gudangandra_simulation terpisah dari usaha, situs port 8014 dengan cookie berbeda, serta label SIMULASI pada halaman, nota dan paket ekspor. Akun pemilik yang ada dapat dipakai masuk; kredensial tidak ditampilkan dalam ekspor. Tidak ada penyalinan transaksi usaha atau pengiriman data ke luar.

Generator deterministik membuat 730 hari hingga hari ini: 12 sayur, dua kualitas, 24 petani fiktif, pembeli, kas, pemasok, karyawan, pembelian bertimbang dengan nomor panen, penutupan rangkaian, penjualan FIFO, pembayaran sebagian/lunas, kasbon/pupuk, ongkos serta gaji. Semua transaksi memakai Warehouse sehingga jurnal, persediaan dan hak petani konsisten. Harga dan hasil bervariasi menurut skenario musiman, pasokan serta tren; angka tersebut bukan hasil survei Payakumbuh. Data hujan, pasar dan faktor masa depan juga diberi sumber simulasi; sinkron eksternal dilewati pada mode ini.

Setiap hari disimpan dalam satu transaksi beserta checkpoint agar proses bisa dilanjutkan tanpa duplikasi. Target database harus tepat; database berisi transaksi tanpa manifest simulasi ditolak. Setelah data selesai, jalankan mesin prediksi yang sama dan verifikasi jurnal berimbang, stok tidak negatif, keterlacakan panen, serta seluruh horizon. Jangan membuat hasil uji/akurasi atau snapshot historis yang seolah sudah diamati: model gabungan tetap membutuhkan riwayat snapshot yang sungguh terkumpul pada lingkungan tersebut.

Hasil disediakan melalui situs simulasi dan paket ZIP berisi CSV beserta manifest/provenans tanpa pengguna, password, sesi, atau token. Peluncur Windows dapat menjalankan server dan jadwal simulasi dengan kunci terpisah; autostart usaha tetap berjalan.
