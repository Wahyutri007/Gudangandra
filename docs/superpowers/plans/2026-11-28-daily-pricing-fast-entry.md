# Harga harian dan pencatatan cepat — implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox syntax for tracking.

**Goal:** Mempercepat pencatatan gudang dengan orang di kiri, barang di kanan, dan harga harian yang mempunyai pengecualian eksplisit.

**Architecture:** QuickEntry memakai kembali EasyEntry dan layanan Warehouse. Penyelesaian harga belum diketahui mengikuti jawaban pengguna sebelum logika keuangan diubah.

**Tech Stack:** Laravel 13, Livewire 4, Blade, CSS, BCMath, MySQL/SQLite.

**Spec:** `docs/superpowers/specs/2026-11-28-daily-pricing-fast-entry-design.md`.

## Global constraints

- Jangan mengubah saldo/nota final lama atau database operasional sebagai fixture.
- Tetap gunakan BCMath, FIFO, otorisasi, kunci transaksi, dan idempotensi.
- Jangan commit perubahan sesi lain atau mengganti konfigurasi operasional.

## Review focus

- Dua penyimpanan berurutan menghasilkan dua nota dan dua kunci idempotensi.
- Kegagalan validasi mempertahankan orang dan barang yang sedang diisi.
- Harga khusus satu nota tidak menjadi harga umum tanpa tindakan eksplisit.
- Draft dilanjutkan memakai nota yang sama dan tidak mencatat stok dua kali.
- Layar 320 piksel tidak terpotong dan kontrol tetap bisa disentuh.

## Task 1: Layar transaksi cepat

**Files:** `app/Livewire/QuickEntry.php`, `app/Livewire/EasyEntry.php`, `resources/views/livewire/quick-entry.blade.php`, `resources/views/warehouse/form.blade.php`, `resources/css/quick-entry.css`, `tests/Feature/QuickEntryTest.php`.

**Interfaces:** `QuickEntry::mount(string $type, ?int $documentId = null): void`; `QuickEntry::render()` mengonsumsi data tampilan EasyEntry. `EasyEntry::afterSaved(Document $document, string $status): void` mengisolasi navigasi setelah penyimpanan.

- [x] Tulis tes layar dua kolom, simpan berulang, harga khusus, stok kurang, dan lanjut draft.
- [x] Jalankan tes dan pastikan kegagalan berasal dari fitur yang belum ada.
- [x] Tambahkan komponen, hook navigasi, tampilan dua kolom, dan CSS responsif.
- [x] Jalankan ulang tes terarah dan suite lama; periksa browser pada empat ukuran.

## Task 2: Aturan harga harian

- [x] Tambahkan pengaturan harga umum beli/jual yang boleh kosong, dengan riwayat dan audit.
- [x] Terapkan harga harian pada isian baru/draft, sediakan pengecualian per nota, dan pertahankan nota final.
- [x] Lindungi perubahan dua layar dengan baseline terkunci dan deteksi konflik; kunci transaksi sebelum mengambil harga ketika finalisasi.
- [ ] Lengkapi desain dari jawaban pengguna tentang barang yang belum mempunyai harga.
- [ ] Tentukan tes penerapan harga umum, harga khusus, pembaruan harga, FIFO, dan penutupan.
- [ ] Jalankan siklus tes gagal, implementasi, tes lulus untuk aturan yang disepakati.

## Task 3: Verifikasi

- [x] Jalankan suite, format PHP yang berubah, dan `npm run build`.
- [x] Periksa browser, simpan bukti, dan perbarui dokumentasi pemakaian/verifikasi.

## Progress

Task 1: complete. Pengaturan harga umum/khusus selesai; 21 tes terarah lulus di
MySQL terpisah (163 assertions). Peninjauan independen menemukan tiga masalah
yang direproduksi dengan tes gagal dan diperbaiki: sumber harga dari tautan stok,
perubahan harga tepat sebelum posting, dan perubahan harga bersamaan di dua
dialog. Suite SQLite akhir: 114 lulus, 1 khusus MySQL dilewati, 696 assertions.
Penyelesaian modal barang tanpa harga yang harus langsung bisa dijual masih
menunggu jawaban pengguna; status itu tidak disamakan dengan harga nol.
