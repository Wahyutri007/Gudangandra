# Pembaca foto nota lokal

**Tujuan:** Foto nota mengisi form sayur masuk/kirim untuk ditinjau admin, tanpa menyimpan transaksi otomatis.

**Pilihan:** Qwen3-VL-2B-Instruct Q4_K_M resmi Qwen, llama.cpp lokal dengan CUDA 12.4 untuk GTX 1650. Model dan mesin di luar Git; HTTP hanya loopback atau jaringan internal Compose. Integrasi memakai Laravel HTTP karena endpoint lokal mendukung JSON schema dan gambar, tanpa paket AI tambahan. Sesuai arahan terbaru, aplikasi dan AI disediakan dalam satu proyek dan paket deploy pada satu VPS. Tidak menggunakan endpoint AI eksternal.

- [x] Ukur ruang dan catat kandidat cache yang dapat dibuat ulang. Penghapusan cache lama ditolak pemeriksaan otomatis; tidak dilakukan.
- [ ] Unduh model dan runtime resmi, periksa SHA256, sediakan skrip setup/start/stop dan uji baca gambar sungguhan.
- [x] Tulis tes gagal untuk unggahan, respons rusak/offline, pencocokan ambigu, izin dan pengisian tanpa perubahan stok/uang.
- [x] Tambahkan pembaca nota dan panel ringkas pada QuickEntry. Cocokkan nama secara pasti, jangan menebak ID. Admin meninjau hasil sebelum menerapkannya; nama/grade yang belum cocok harus dipilih.
- [x] Harga terbaca hanya harga nota; izin harga, validasi transaksi, pembayaran manual dan pemeriksaan stok tetap berlaku. Isian lama tidak berubah saat pembacaan gagal/batal. Saat hasil disetujui, pembayaran diatur ulang ke Bayar nanti agar dipilih lagi.
- [ ] Jalankan tes, build, browser desktop/HP, serta dokumentasikan penggunaan dan batas hasil OCR.
- [ ] Siapkan Compose untuk aplikasi, database, scheduler, HTTPS dan AI internal pada satu server; uji konfigurasi dan sebutkan batas verifikasi jika Docker tidak tersedia.

Format pertama: satu foto JPG/PNG/WebP maksimal 5 MB, maksimal 30 baris. PDF diminta difoto/diekspor menjadi gambar. Tanggal, pihak, sayur, grade, kg, harga/kg dibaca; pembayaran tetap dipilih admin.

**Keputusan terbaru:** Paket aktual Unlimited L shared hosting. Unduhan model dihentikan sebagian; backend belum diaktifkan pada `.env` usaha. Pilihan OCR browser / API AI / model sendiri pada VPS masih ditanyakan. Core form dan uji terpisah selesai; detail dan batas verifikasi ada di `docs/NOTE_READER.md`. Jangan menyebut fitur model atau deploy sudah selesai.
