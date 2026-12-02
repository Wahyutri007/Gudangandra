# Pemisahan gaji gudang dan ladang

> **For agentic workers:** Use executing-plans to implement this plan task-by-task.

**Goal:** Pilih penanggung biaya saat mencatat gaji; pisahkan laporan sesuai penanggung biaya tanpa memisahkan sumber uang.

**Architecture:** Simpan payroll_allocation (warehouse, farm_warehouse, farm) dan farm_id pada payload nota gaji. Gunakan OPEX untuk gudang dan gaji ladang ditanggung gudang; FARM_WIP untuk gaji ditanggung ladang. Pengambilan gaji tetap memakai alokasi nota awal dan kas gudang yang sama. Laporan mengikuti tanggal pencatatan, pengambilan, dan koreksi. Gaji gudang mencakup warehouse dan farm_warehouse; gaji ladang hanya farm, sehingga total kedua laporan tidak tumpang tindih.

**Stack:** Laravel, Livewire, Blade, PHPUnit. Tidak ada migrasi/rekening/form musim baru.
**Spec:** Persetujuan pengguna 28 Nov 2026: pilih penanggung biaya saat mencatat gaji.

## Batasan
- Karyawan dapat bekerja di gudang dan ladang pada hari berbeda.
- Catatan lama tetap dipertahankan sebagai gaji sebelum pemisahan; tidak menebak lokasi kerja.
- Pilihan ladang wajib aktif; abaikan ladang lama saat kembali memilih gudang.
- Simpan gaji, bayar langsung/sebagian, potongan kasbon dan idempotensi tetap bekerja.
- Sesi editor lain berjalan; jangan menimpa pekerjaan di luar fitur ini.

## Pengerjaan
- [x] Uji gagal: tiga pembebanan, validasi ladang, draft, pengambilan lintas pembebanan, laporan historis/koreksi dan biaya ladang.
- [x] Implementasikan klasifikasi dan jurnal di Warehouse; bidang ringkas di EasyEntry/money-entry.
- [x] Tambahkan layanan Payrolls untuk label dan rekap hak gaji; integrasikan laporan web/Excel/CSV/PDF dan rincian nota.
- [x] Uji regresi terarah, seluruh suite, build, tampilan HP/tablet/desktop; perbarui panduan.

## Pemeriksaan
- PayrollAllocationTest: sembilan kasus, RED sebelum implementasi. Menguji jurnal tiga pilihan, ladang wajib/aktif, draft, idempotensi, pengambilan FIFO lintas penanggung, potongan kasbon, laporan historis/reversal, paginasi/ekspor, serta biaya gaji masuk stok panen sekali.
- Regresi gaji/ladang/laporan/pembayaran: 58 tes lulus, 373 assertions.
- Browser MySQL preview: 26 pemeriksaan pada 320/375/430/768/1366/1920 serta profil iPhone 13 dan Pixel 7. Uang keluar Rp220.000; biaya gudang Rp160.000, biaya ladang Rp90.000, hak belum diambil Rp30.000; satu kas gudang. Tidak ada overflow/pageerror.
- Integrasi dashboard ladang dari sesi lain: gaji berklasifikasi gudang tidak dipotong dari hasil ladang. Gaji bersama lama tetap terpisah; saldo ladang kosong memakai nilai nol, bukan total berjalan. Regresi panen diperbarui mengikuti pilihan nomor panen yang kini tampil langsung, tanpa mengubah perilaku produksi.
- Build Vite, Pint terfokus, dan sintaks PHP/JS lulus. Seluruh fixture hanya di database preview/test.
- Suite penuh terakhir: 323 lulus, 1 tes kunci MySQL dilewati, 5 kegagalan berasal dari NoteImport yang baru ditulis sesi lain saat suite berjalan. Uji ulang NoteImport setelah komponen, metode, dan view muncul: 4 lulus, 1 masih gagal pada validasi impor. Tidak mengubah fitur impor atau menonaktifkan tesnya. Fitur pemisahan gaji lulus semua pemeriksaan terarah dan browser.

