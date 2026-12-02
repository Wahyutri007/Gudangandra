# Prediksi harga dan panen petani

Status: bagian musim digantikan oleh klarifikasi pengguna dan docs/superpowers/specs/2026-11-28-receipt-harvest-design.md. Jangan mengembalikan formulir musim tanam.

Pengguna meminta seluruh gagasan prediksi dikerjakan langsung, otomatis berulang, dengan barang masuk yang mencatat musim tanam petani dan panen pertama, kedua, hingga selesai. Python diperbolehkan, bukan persyaratan.

## Hasil

- Musim tanam per petani dan sayur: lokasi, koordinat opsional, luas, tanggal tanam, awal/akhir perkiraan panen, perkiraan hasil yang masuk gudang, interval petik, kondisi dan status.
- Setiap baris pembelian dapat mengacu ke musim tanam dan nomor panen. Petani yang memiliki musim aktif untuk sayur tersebut wajib memilihnya; pembelian dari pedagang atau petani tanpa data tanam tetap didukung dan ditandai belum terlacak.
- Rekap panen berdasarkan transaksi final yang belum dibalik, per nomor panen, kilogram layak/reject/susut dan nilai hak petani. Nilai hasil tidak disamakan dengan kas yang dibayar.
- Prediksi beli/jual per grade untuk 7, 30, 60, 90 dan 180 hari; harga, rentang empiris jika cukup pengujian, arah, alasan, mutu data, kesalahan historis dan pembanding harga terakhir.
- Pasokan mendatang berasal dari jadwal petik dan sisa perkiraan hasil. Panen yang sudah masuk tidak dihitung lagi. Musim selesai/gagal tidak memproyeksikan sisa.
- Acuan harga pasar menurut produk/wilayah/tingkat pasar, catatan permintaan dan gangguan, serta kalender faktor yang diketahui pemilik.
- Sinkron hujan bulanan BMKG melalui layanan publik Si-PERDITAN Kementan berdasarkan titik kebun, dengan periode, sumber, rentang curah hujan dan waktu pengambilan. Data tidak tersedia atau kedaluwarsa dinyatakan jelas.
- Scheduler memperbarui prediksi tiap lima menit ketika data berubah dan pemeriksaan harian; sinkron sumber tiap jam. Halaman aktif memuat hasil terbaru otomatis. Server dan scheduler harus tetap berjalan.

## Pendekatan

1. Statistik internal saja: cepat tetapi tidak mencakup kondisi lapangan.
2. Statistik teruji ditambah sinyal tanam/cuaca/pasar: dipilih untuk memenuhi permintaan lengkap dan menjelaskan bukti.
3. Layanan Python/ML terpisah: belum diperlukan. Laravel menjalankan model statistik sehingga tidak menambah proses yang harus dirawat.

Model harga dipilih dengan pengujian maju berdasarkan tanggal, tanpa menggunakan harga masa depan. Snapshot harian per grade/horizon menyimpan sinyal pasokan, cuaca, tingkat harga pasar yang cocok, permintaan, kondisi tanaman, susut dan ongkos angkut. Ridge regression mempelajari perubahan log harga dari sedikitnya 60 sasaran matang; ia bersaing dengan model sederhana pada asal pengujian yang sama dan periode pemilihan yang dipisahkan dari evaluasi. Sinyal yang belum punya cukup riwayat evaluasi ditampilkan sebagai konteks, tidak dipaksakan sebagai pengaruh persentase harga yang seolah sudah terbukti. Probabilitas kenaikan tidak dibuat tanpa kalibrasi. Kekurangan data tidak diganti angka contoh.

## Batasan

Laravel 13 / PHP 8.4 / Livewire 4 / Blade dan desain hijau yang sudah ada. Migration tambahan, tanpa reset data. FIFO, hak petani, potongan, idempotensi dan aturan tanggal tetap memakai layanan Warehouse. Efek prediksi berjalan setelah transaksi selesai, bukan HTTP jaringan di dalam transaksi pembukuan. Pengaturan dan perubahan master hanya pemilik; laporan juga keuangan; pencatatan barang mengikuti izin yang ada.

## Verifikasi

Uji transaksi multi-grade dan multi-petani, salah pemilik/sayur, draft dan pembalikan, musim selesai, pasokan tanpa hitung ganda, tanggal masa depan, backtest tanpa kebocoran, sumber gagal/kedaluwarsa, pengulangan scheduler, otorisasi dan tampilan HP/desktop. Data browser memakai database preview terpisah.
