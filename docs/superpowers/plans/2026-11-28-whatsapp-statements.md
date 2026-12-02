# Pesan WhatsApp petani dan toke

Tujuan: admin/keuangan memilih petani atau toke, memeriksa rekap periode, mengedit teks dan nomor tujuan, lalu menyalin atau membuka WhatsApp untuk mengirim sendiri.

Keputusan implementasi: pakai tautan resmi click-to-chat, tanpa layanan pengiriman otomatis atau penyimpanan status terkirim. Rekap mengambil saldo awal/akhir dan perubahan dari jurnal yang sudah diposting, termasuk koreksi berdasarkan tanggal. Hak petani dan utang petani tetap terpisah. Nota pada periode memuat barang, pembayaran langsung/susulan, potongan, retur, dan catatan. Nomor lokal dinormalisasi; nomor tidak valid dan tautan terlalu panjang tetap menyediakan salin teks. Pratinjau tidak mengubah transaksi atau nomor tersimpan.

- [x] Uji gagal: saldo petani dua arah, cicilan/potongan toke, riwayat/koreksi/draft, saldo awal periode, izin/jenis pihak/tanggal, dan tautan masuk.
- [x] Implementasikan layanan rekap, controller baca saja, halaman pratinjau/edit/salin/WhatsApp, dan pintasan pada daftar serta buku besar.
- [x] Periksa browser HP/tablet/desktop, nomor lokal/internasional/tidak valid, teks edit/salin, dan panjang pesan tanpa mengirim pesan keluar.
- [x] Jalankan suite SQLite/MySQL uji, build, review, dan perbarui panduan serta hasil verifikasi.

Sumber format tautan: https://faq.whatsapp.com/5913398998672934/

Hasil: 13 tes fitur baru lulus; 35 tes regresi terkait lulus pada SQLite/MySQL. Browser lulus pada 8 pemeriksaan. Suite keseluruhan telah dijalankan, tetapi belum lulus pada modul prediksi/tanam-panen yang berubah bersamaan; rincian batas ada di docs/VERIFICATION.md.
