# Ringkas pencatatan harian

Permintaan: kurangi langkah dan keramaian tampilan, utamakan HP/tablet, pertahankan seluruh proses bisnis.

Pendekatan: gunakan formulir satu halaman untuk terima uang, bayar petani, kasbon, pelunasan kasbon, dan pengeluaran. Nama, jumlah, rekening, dan ringkasan bisa diperiksa sekaligus sebelum satu tombol simpan. Wizard tidak lagi menjadi penghalang pada kegiatan tersebut. Form barang tetap satu halaman; ringkas bagian orang, tanggal, dan pembayaran. Rincian opsional dapat dibuka, nilai yang sudah diisi tetap terlihat saat perlu.

Alternatif mempertahankan wizard hanya mengganti tampilan tidak mengurangi langkah. Menyatukan semua jenis transaksi ke satu form besar justru menambah pilihan. Gunakan halaman per kegiatan yang sudah tersedia, komponen dan layanan yang ada, tanpa dependensi baru.

## Rencana

1. Buktikan form uang/pengeluaran belum menampilkan nama/jumlah/simpan sekaligus dengan tes terarah.
2. Buat tampilan uang ringkas untuk EasyEntry. Tetap panggil save('final') yang memeriksa semua validasi dan layanan Warehouse yang sama. Pertahankan draft, tanggal, rekening, potongan, cicilan, kategori baru, catatan, dan asal nota.
3. Gunakan pemilih orang bersama pada form uang dan barang. Padatkan orang terpilih dan tanggal, tampilkan pilihan baru secara wajar tanpa penjelasan berulang.
4. Padatkan header barang dan pembayaran; tetap sediakan bayar nanti/lunas/sebagian, janji bayar, kasbon, berat kotor/bersih, kualitas, dan harga khusus.
5. Bangun aset, jalankan tes terkait dan suite aplikasi, lalu uji langsung di browser pada HP, tablet, desktop termasuk error, potongan tanpa kas, bayar sebagian, draft, dan pengeluaran.

## Batas yang harus tetap terjaga

Stok FIFO, jumlah dan harga presisi BCMath, tanggal transaksi, hak akses, saldo rekening, batas pelunasan, potongan kasbon/toke, pembayaran nota terlama, jurnal berimbang, idempotensi, dan status draft/final tetap mengikuti backend. Data browser hanya pada database preview. Jangan menimpa pekerjaan sesi lain.

## Fokus pemeriksaan

Nama yang sudah ada tidak terdaftar ulang; pilih/ganti nama tidak menghilangkan barang; tanggal lama memperbarui tagihan yang sesuai; isian opsional pada draft tetap muncul; nilai tidak valid tetap dapat diperbaiki pada halaman yang sama; tombol simpan tidak menutupi isian di HP.
