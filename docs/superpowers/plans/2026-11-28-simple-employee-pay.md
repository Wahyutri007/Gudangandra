# Gaji sederhana dan uang gudang

Permintaan pengguna: hilangkan pilihan kas/rekening; karyawan boleh menyimpan gaji beberapa hari atau dibayar langsung. Gunakan satu halaman dan data yang benar-benar diperlukan. Ini melanjutkan izin untuk langsung mengerjakan penyederhanaan.

Pendekatan: perluas EasyEntry yang sudah dipakai pembayaran menjadi form gaji, ambil gaji, kasbon dan pelunasan karyawan. Pertahankan Warehouse/Ledger sebagai satu jalur posting. Gaji tersimpan adalah AP_PAYROLL; pengambilan mengurangi saldo tersebut tanpa membebankan biaya dua kali. Tidak perlu tabel tabungan baru, otomatis membuat transaksi uang, atau form periode/metode wajib.

- [x] Buktikan RED: simpan gaji beberapa hari, bayar langsung/sebagian, pengambilan sebagian/lunas, kasbon terpisah, saldo/pihak/izin/draft/idempotensi, dan tanpa pilihan kas/rekening.
- [x] Gunakan kas tunai gudang otomatis pada form operasional. Pertahankan saldo, rekening historis dan backend transfer; keluarkan pengelolaan rekening dari menu kerja harian. Jangan menggabungkan atau menghapus saldo lama.
- [x] Form gaji satu halaman: karyawan, tanggal, nominal, Simpan dulu/Bayar langsung/Bayar sebagian. Potongan kasbon dan catatan opsional. Form ambil gaji menampilkan saldo dan mengalokasikan nota tertua otomatis.
- [x] Perbarui buku karyawan, label menu serta panduan. Hilangkan instruksi pilih rekening pada form umum.
- [x] Jalankan tes terfokus dan suite aplikasi, build/Pint, lalu periksa HP/tablet/desktop dan skenario uang melalui database preview terpisah.

Risiko yang harus tetap terjaga: saldo gaji per orang, kasbon tidak dipotong otomatis, batas nominal dan uang keluar, urutan tanggal serta hari terkunci, draft tanpa jurnal, final tidak berubah, submit berulang tidak menggandakan biaya. Sesi lain berjalan di proyek yang sama; baca ulang sebelum mengedit dan jangan menimpa perubahan lain.
