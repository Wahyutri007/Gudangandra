# Gudang Andra — keputusan dan kriteria penerimaan

## Kondisi awal
Laravel 12.33, PHP 8.4 tersedia, MySQL lokal aktif. Modul lama: supplier,
harga grade, barang masuk. Tabel lama dipertahankan sebagai arsip dan tidak
dianggap otomatis sebagai saldo awal pembukuan baru. Belum ada login/ledger.

## Pedoman yang dibaca
- [Karpathy](https://github.com/multica-ai/andrej-karpathy-skills/blob/main/CLAUDE.md).
- [Ponytail FULL](https://github.com/DietrichGebert/ponytail/blob/main/skills/ponytail/SKILL.md).
- [Design system](https://github.com/nextlevelbuilder/ui-ux-pro-max-skill/blob/main/.claude/skills/design-system/SKILL.md)
  dan tujuh referensi token, komponen, state, serta Tailwind.
- Sites: alur lokal; hosting PHP/MySQL tetap mengikuti target Ubuntu pengguna.

## Kebijakan keuangan
1. Waktu operasional Asia/Jakarta; hari yang ditutup berakhir 23:59:59.
2. Uang DECIMAL(18,2), berat DECIMAL(15,3); hitung menggunakan BCMath,
   pembulatan half-up per baris ke dua desimal. Input desimal memakai titik
   (keyboard numerik; koma dinormalisasi di form).
3. Pembelian per grade sesuai harga yang disepakati. Biaya grade = berat ×
   harga grade; total tidak dialokasikan lagi. Reject yang dibayar menjadi
   kerugian gudang pada finalisasi; reject/susut tanpa harga tidak menjadi utang.
4. Jumlah sortir harus sama persis dengan netto timbang per produk.
5. FIFO menurut tanggal penerimaan, lalu ID batch. Biaya pengambilan prorata
   nilai sisa batch; pengambilan terakhir menghabiskan sisa biaya pembulatan.
6. Pembelian: Dr persediaan/kerugian, Cr utang petani. Potongan: Dr utang
   petani, Cr piutang petani. Pembayaran: Dr utang, Cr kas.
7. Penjualan: Dr piutang, Cr pendapatan; Dr HPP, Cr persediaan.
   Cicilan: Dr kas, Cr piutang. Pembayaran tidak menambah omzet.
8. Pupuk: Dr piutang petani, Cr utang vendor; pelunasan toko tidak mengubah
   piutang petani dan tidak menjadi biaya kedua.
9. Retur masuk kembali ke batch asal pada HPP asli, mengurangi pendapatan
   dan piutang; bagian yang sudah dibayar dikembalikan melalui kas.
10. Kerugian stok tidak mengubah kewajiban petani. Belum laku tetap stok.
11. Biaya ladang dikapitalisasi ke WIP; panen mentransfer biaya yang ditentukan
    dari WIP ke persediaan tanpa utang eksternal. Biaya tersisa tampak di WIP.
12. Saldo awal memakai lawan akun modal; tidak menambah pendapatan.
13. Final tidak diedit. Koreksi pemilik memakai reversal dengan alasan,
    referensi dan audit pada tanggal terbuka; reversal ditolak jika transaksi
    sudah mempunyai pembayaran/retur atau stoknya telah dipakai.
14. Semua mutasi diserialisasi dengan kunci database, dijalankan atomik,
    dan mempunyai kunci idempotensi unik serta pemeriksaan isi permintaan.
15. Kas tercatat harus cukup untuk pengeluaran. Verifikasi fisik terpisah
    dari tutup buku; selisih tidak disembunyikan.
16. Harga harian merupakan harga umum per tanggal dan grade. Seluruh sayur/grade
    aktif dapat diisi beli/jual dan disimpan bersama secara atomik. Harga awal
    penjualan selalu harga umum; kesepakatan khusus toke dicatat hanya pada
    baris nota. Aturan khusus lama tetap menjadi arsip, tanpa dipakai otomatis
    pada transaksi baru. Nota final mempertahankan snapshot harga semula.

## ERD ringkas
```mermaid
erDiagram
    USERS ||--o{ DOCUMENTS : records
    PARTIES ||--o{ DOCUMENTS : trades
    PRODUCTS ||--o{ PRODUCT_GRADES : has
    PRODUCT_GRADES ||--o{ DOCUMENT_ITEMS : classifies
    DOCUMENTS ||--o{ DOCUMENT_ITEMS : contains
    DOCUMENTS ||--o{ WEIGHING_ENTRIES : weighs
    DOCUMENT_ITEMS ||--o{ INVENTORY_LOTS : receives
    INVENTORY_LOTS ||--o{ INVENTORY_MOVEMENTS : moves
    DOCUMENTS ||--o{ INVENTORY_MOVEMENTS : posts
    DOCUMENTS ||--o{ PAYMENT_ALLOCATIONS : settles
    DOCUMENTS ||--o{ JOURNAL_ENTRIES : journals
    JOURNAL_ENTRIES ||--o{ JOURNAL_LINES : contains
    LEDGER_ACCOUNTS ||--o{ JOURNAL_LINES : balances
    PARTIES ||--o{ JOURNAL_LINES : subledger
    CASH_ACCOUNTS ||--o{ JOURNAL_LINES : cashbook
    FARMS ||--o{ CROP_CYCLES : seasons
    CROP_CYCLES ||--o{ DOCUMENTS : costs
    DAILY_CLOSINGS ||--o{ DOCUMENTS : date
```

`documents` menyatukan header dan audit transaksi, dengan jenis eksplisit;
`document_items`, timbang, alokasi pembayaran, lot dan jurnal tetap relasional.
Tidak ada saldo yang dihitung dari mockup atau dari nilai frontend.

## Tahapan dan acceptance criteria
1. Fondasi: Laravel 13/Livewire 4, login dibatasi, otorisasi server, master
   nonaktif, token tiga lapis, navigasi responsif 320/768/1200.
2. Pembelian: draft/tunggu sortir/final, multi timbang, beberapa produk/grade,
   harga snapshot, netto cocok, stok dan kewajiban hanya terbentuk sekali.
3. Keuangan: sale/cicilan/utang/pupuk, kas dan seluruh jurnal seimbang.
4. Stok: FIFO, retur, rugi dan opname, tidak negatif, nilai sisa konsisten.
5. Operasional: ladang, biaya, gaji dan kasbon karyawan tanpa biaya ganda.
6. Laporan: rentang/filter, nilai layar sama dengan CSV/XLSX/PDF,
   penutupan idempoten dan recovery, koreksi tercatat.
7. Finishing: print 58/80/A4, PWA hanya aset publik, backup/restore aman,
   dokumentasi Windows/Ubuntu dan panduan pengguna.

Status verifikasi aktual dicatat di [VERIFICATION.md](VERIFICATION.md).
Jurnal persediaan, penjualan, HPP dan kerugian menyimpan dimensi grade, sehingga
filter satu grade pada nota campuran tidak mengambil seluruh nilai nota.
