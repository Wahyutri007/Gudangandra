# Hasil verifikasi

## 28 November 2026 — tampilan kerja HP, tablet dan desktop

- Public Sans variable disimpan lokal bersama lisensi OFL; satu font 26,6 kB menggantikan Poppins. Teks bersama lebih terbaca, isian HP 16px, angka tetap tabular.
- HP memakai satu judul di bilah atas, Kembali/Riwayat pada form, serta satu bilah total/simpan tanpa navigasi bawah yang bertumpuk. Pilihan sayur memakai dua kolom ringkas; harga harian menjadi bottom sheet. Tablet memakai drawer berlabel lengkap, desktop tetap sidebar dan kolom kerja.
- Beranda, menu dan laporan diringkas: narasi berulang dan salinan saldo Rp0 yang tidak membantu dihilangkan, informasi perhitungan laporan bisa dibuka bila perlu. Biaya ladang dan form lanjutan mendapat tombol simpan tetap; validasi menggulirkan fokus ke masalah. Perhitungan harga, stok, kas dan gaji tidak diubah.
- Browser pada **gudangandra_priceflow_preview**: **74 pemeriksaan** untuk 12 halaman pada 320/375/430/768/1366/1920, validasi barang/panen, profil iPhone 13 dan Pixel 7, drawer/Escape/fokus, perpindahan Livewire, serta viewport keyboard pendek. Tidak ada overflow dokumen atau error JavaScript. Alur simpan barang masuk, penjualan sebagian, gaji tersimpan, ambil sebagian gaji, dan biaya ladang berhasil. Editor harga mempertahankan berat 5 kg.
- Suite penuh terakhir: **349 lulus / 2.353 assertions / 1 tes penguncian khusus MySQL dilewati**. Build Vite, Pint terfokus, sintaks PHP/JS dan diff check lulus. Pemindai desain: 0 temuan utama, 96 advisori variasi ukuran huruf yang ditinjau bersama render.
- Server Vite lokal yang berhenti dipulihkan pada 5173. Seluruh fixture hanya pada database preview, tanpa migrasi atau perubahan transaksi usaha. Pemeriksaan perangkat memakai emulasi browser; perangkat fisik/printer tidak diuji.

Pratinjau: [beranda HP](screenshots/adaptive-home-375.png), [barang masuk HP](screenshots/adaptive-purchase-375.png), [biaya ladang HP](screenshots/adaptive-farm-expense-375.png), [laporan HP](screenshots/adaptive-reports-375.png), [form desktop](screenshots/adaptive-purchase-1366.png).

## 28 November 2026 — harga per grade, pembuka hari, laporan harian/bulanan

- Papan Harga harian fokus satu sayur dengan dropdown sayur dan grade. Semua grade/sayur tetap tersedia untuk pengisian sekaligus. Isian yang belum disimpan dipertahankan saat pindah pilihan atau mencari; grade dari sayur lain ditolak. Satu sayur dengan tiga grade dan harga beli/jual berbeda diuji melalui browser.
- Popup muncul bagi pemilik/keuangan pada hari baru WIB, dengan **Pakai harga sebelumnya / Ubah beberapa harga / Kosongkan dulu**. Dua pilihan pertama menyiapkan harga terakhir; pilihan kedua langsung membuka editor untuk mengganti beberapa harga saja. Satu keputusan per tanggal usaha, dilindungi business lock. Salin hanya grade aktif dan harga umum terakhir yang belum diisi hari ini; harga khusus, harga hari ini yang sudah tersimpan, dan nota final tidak tertimpa. Grade tanpa harga lama boleh tetap kosong. Kosong tidak menjadi nol. Pengingat boleh ditunda per sesi, dan memeriksa pergantian hari setiap satu menit selama layar aktif.
- Semua mode laporan memakai Harian/Bulanan/Rentang/Tahunan yang sama untuk layar, CSV, Excel dan PDF. Laporan baru dimulai dari hari ini. Gudang dan Ladang sendiri dikelompokkan terpisah; **Biaya gudang** hanya OPEX termasuk gaji sesuai penanggung, **Panen** memakai catatan panen ladang. Filter gaji per ladang mengikuti nota asal. Koreksi biaya menunjukkan alasan dan nilai bertanda sesuai tanggalnya.
- Tutup manual langsung membuka laporan harian tanggal yang ditutup. Riwayat penutupan menyediakan tautan Gudang/Ladang dengan tanggal tepat. Identitas periode ladang yang sudah dipilih tetap terbawa ke ekspor, dan konteks riwayat ditampilkan tanpa mengubah data bisnis.
- RED/GREEN pada pemilih grade, tujuh skenario persiapan harga, periode semua mode, pemisahan gudang/ladang, biaya/reversal, tutup buku dan filter gaji ladang. Tambahan membuktikan pilihan ubah menyalin dasar harga sebelumnya, cukup mengganti satu harga, mempertahankan harga hari ini yang sudah ada, dan tidak mewajibkan grade tanpa harga. Suite penuh terakhir: **349 lulus / 2.353 assertions / 1 tes penguncian khusus MySQL dilewati**.
- Browser pada database terpisah **gudangandra_priceflow_preview**: **32 pemeriksaan** di 320/375/430/768/1366/1920 serta profil iPhone 13 dan Pixel 7, **0 overflow / 0 error JavaScript**. Tiga pilihan pembuka hari, berat transaksi tetap utuh ketika harga dibuka, pengisian tiga grade, biaya gudang Rp25.000, biaya ladang Rp17.000, filter bulanan, dan tautan tutup buku berhasil. Papan harga yang dipadatkan diuji kembali pada 375/768/1366.
- Migrasi price_days diterapkan secara aditif. Dependensi farm_periods yang tertunda di database utama ditinjau, dibuat cadangan terenkripsi **gudang-andra-20261128-101318-668f6700.zip**, lalu diterapkan. Sidik nilai finansial dokumen dan jurnal lama tetap sama; tidak ada fixture yang ditulis ke database usaha.
- Build Vite, Pint terfokus, sintaks PHP/JS lulus. Pengujian perangkat fisik/printer tidak dilakukan. Kebijakan cache tetap private/no-store, termasuk tambahan no-cache dari komponen Livewire.

Pratinjau: [harga HP](screenshots/priceflow-prices-375.png), [popup hari baru](screenshots/priceflow-start-375.png), [biaya gudang HP](screenshots/priceflow-warehouse-375.png), [laporan ladang tablet](screenshots/priceflow-farm-768.png).

## 28 November 2026 — penanggung biaya gaji gudang dan ladang

- Catat gaji memiliki tiga pilihan: **Gaji gudang**, **Gaji ladang — ditanggung gudang**, dan **Gaji ladang — ditanggung ladang**. Gaji ladang wajib memilih ladang aktif. Uang tetap memakai kas gudang otomatis; tidak menambah pilihan rekening atau tahap pengambilan.
- Penanggung dicatat per nota, sehingga karyawan yang sama dapat bekerja di tempat berbeda. Dua pilihan ditanggung gudang masuk OPEX; ditanggung ladang masuk FARM_WIP dan biaya panen ladang tersebut. Hak gaji AP_PAYROLL, gaji tersimpan, pembayaran langsung/sebagian, kasbon dan idempotensi tetap terpisah.
- **Laporan gaji gudang** berisi warehouse + farm_warehouse; **Laporan gaji ladang** hanya farm. Kedua laporan tidak tumpang tindih. Pengambilan berikutnya mengikuti alokasi FIFO ke nota awal. Saldo awal, gaji periode, pembayaran, potongan dan saldo akhir memperhitungkan tanggal serta koreksi. Ringkasan memakai seluruh hasil filter, termasuk saat membuka halaman kedua. Excel/CSV/PDF memakai data yang sama.
- Catatan final lama tidak ditulis ulang dan ditandai **Sebelum pemisahan / Belum dipisahkan**, tanpa menebak tempat kerja. Detail nota dan cetakan menampilkan penanggung gaji baru.
- Integrasi dashboard ladang: gaji baru yang ditanggung gudang tidak dipotong lagi dari hasil ladang; gaji ladang sudah melalui biaya produksi. Total ladang tanpa biaya dimulai dari nol, bukan menyalin total berjalan. Perlakuan gaji bersama historis tetap dipertahankan dengan keterangan catatan lama.
- RED sebelum implementasi, lalu regresi terarah gaji, ladang, laporan dan pembayaran **58 lulus / 373 assertions**. Sembilan kasus PayrollAllocation menguji pembebanan, validasi, draft, idempotensi, potongan, FIFO lintas penanggung, historis/reversal, ekspor, paginasi dan biaya panen. Regresi dashboard/pemilih panen bersama sesi lain **14 lulus / 137 assertions**.
- Browser MySQL khusus preview: **26 pemeriksaan** pada 320/375/430/768/1366/1920 serta profil iPhone 13 dan Pixel 7. Menyimpan gaji Rp100.000 gudang, Rp60.000 ladang ditanggung gudang (dibayar Rp10.000), Rp90.000 ditanggung ladang (dibayar Rp30.000), lalu mengambil Rp180.000 menghasilkan biaya gudang Rp160.000, biaya ladang Rp90.000, uang keluar Rp220.000, dan gaji tersimpan Rp30.000. Terverifikasi satu kas gudang, **0 overflow / 0 error JavaScript**. Tidak ada fixture yang ditulis ke database usaha.
- Build Vite, Pint berkas terfokus, sintaks PHP/JS dan render laporan/nota lulus. Pengujian perangkat fisik tidak dilakukan.
- Suite penuh pada workspace bersama: **323 lulus / 5 gagal / 1 dilewati**; kelima kegagalan berasal dari NoteImport yang baru ditulis sesi lain saat suite berjalan. Uji ulang impor setelah komponen/metode/view tersedia: 4 lulus, 1 masih gagal pada validasi impor. Tidak mengubah atau menonaktifkan pekerjaan impor tersebut; pemeriksaan pemisahan gaji dan laporan lulus.

Pratinjau: [catat gaji tablet](screenshots/payroll-allocation-payroll-768.png), [laporan gaji ladang HP](screenshots/payroll-allocation-farm-report-375.png), [laporan gaji gudang desktop](screenshots/payroll-allocation-warehouse-report-1366.png).


## 28 November 2026 — alur gudang kecil dan harga langsung dari nota

- Harga pada baris sayur masuk/keluar langsung dapat diketik pemilik/keuangan, tanpa tombol pembuka harga khusus. Perubahan itu berlaku pada nota; harga umum tetap dapat dipakai kembali. Tombol **Harga beli hari ini / Harga jual hari ini** membuka pengaturan dari transaksi. Tombol pada baris menyaring sayur terkait dan menampilkan semua grade-nya. Sidebar **Harga harian** tetap mengatur kedua sisi semua sayur.
- Pengaturan transaksi hanya menyimpan sisi beli/jual dan sayur yang dipilih. Snapshot harga, izin, hari tertutup, konflik perubahan dan layanan DailyPrices tetap berlaku. Setelah berhasil, dialog kembali otomatis; nama, berat dan harga khusus nota tetap utuh. Kesalahan membuka pesan yang menerima fokus dan tidak menutup dialog.
- Menu kegiatan langsung membuka form, riwayat tersedia dari form, dan tombol pemilihan form rinci dihilangkan dari alur utama. Rincian panen otomatis diringkas dalam bagian opsional; bagian itu terbuka jika isian perlu diperbaiki. Tidak mengubah perhitungan panen atau catatan usaha.
- **Pembukuan** hanya Laporan/Tutup buku. Transfer, saldo awal, koreksi generik dan jurnal dikeluarkan dari daftar kegiatan; persiapan awal dan koreksi dari nota tetap dapat dipakai. Laporan memakai nama sederhana, Excel, dan Cetak laporan. Cetak membuka PDF lengkap sesuai filter, tanpa nomor halaman tabel; unduhan PDF lama tetap tersedia. Tab biaya ladang dari perubahan lain dipertahankan.
- Regresi menu, isian harga langsung, konteks beli/jual, cetak, dan rincian panen dibuktikan RED lalu GREEN. Suite penuh SQLite terakhir: **309 lulus / 1.910 assertions**, satu tes khusus kunci MySQL dilewati. Regresi MySQL pada database QA terpisah: **62 lulus / 478 assertions**. Regresi rincian panen/timbang/UI: **38 lulus / 265 assertions**. Build Vite, sintaks PHP/JS, Pint berkas terfokus, pemeriksaan layout dan review terfokus lulus.
- `scripts/browser-simple-workflow-check.mjs`: **12 pemeriksaan** (masuk/keluar × 320/390/768/1024/1440/1920), pengaturan semua/satu sayur, semua grade, simpan/kembali otomatis, salah input/ulang, harga khusus, perpindahan kembali ke harga umum, nota final, dan dua menu pembukuan berhasil. **0 overflow / 0 error JavaScript**. `browser-daily-price-check.mjs` juga lulus pada empat ukuran, termasuk pencarian lintas isian, harga khusus nota Rp13.600, dan default transaksi berikutnya. Pemeriksaan tambahan 390/1440 membuktikan rincian panen tertutup secara default dan otomatis terbuka saat nomor tidak valid; tidak ada nota tersimpan pada penolakan.
- Seluruh fixture browser hanya di `gudangandra_preview`; pengujian HP/printer fisik tetap belum dilakukan. Pengujian awal sempat membaca perubahan berkas ladang/laporan yang belum selesai; kasus tersebut dan suite penuh terakhir sudah diuji ulang dan lulus. Tab QA memblokir WebSocket Vite agar perubahan berkas lain tidak memuat ulang form saat pemeriksaan.

Pratinjau: [harga dari pengiriman HP](screenshots/simple-sale-prices-390.png), [form masuk desktop](screenshots/simple-purchase-collapsed-1440.png), [pembukuan ringkas](screenshots/simple-reports-1920.png).

## 28 November 2026 — gaji tersimpan dan uang gudang otomatis

- Pilihan kas/rekening dihilangkan dari form operasional cepat maupun rinci. Server menentukan kas tunai gudang yang aktif, termasuk bila state form diubah. Rekening, saldo dan nota final historis tetap disimpan; tidak ada penggabungan saldo atau transaksi contoh pada database usaha.
- Gaji, pengambilan gaji, kasbon dan pelunasan karyawan memakai satu halaman. Pilih karyawan, tanggal, nominal, lalu Simpan dulu/Bayar langsung/Bayar sebagian. Gaji tersimpan ditampilkan per karyawan; pengambilan sebagian/semua mengalokasikan nota tertua otomatis. Catatan periode/metode tidak wajib. Potongan kasbon bersifat opsional dan tidak otomatis.
- Gaji disimpan pada AP_PAYROLL dan dibebankan sekali saat dicatat. Pengambilan mengurangi hak tersimpan tanpa membebankan biaya kedua. Batas saldo uang/gaji/kasbon, otorisasi, tanggal, draft, idempotensi dan bukti historis tetap memakai Warehouse/Ledger. Draft rinci lama mempertahankan pembayaran sebagian ketika dilanjutkan di form sederhana.
- Nama input nominal tetap dapat ditemukan setelah pesan validasi muncul; pesan kesalahan terhubung melalui aria-describedby. Daftar dan buku karyawan menampilkan gaji belum diambil serta sisa kasbon secara terpisah.
- Regresi baru SimpleEmployeePayTest dibuktikan RED sebelum implementasi, kemudian lulus. Pemeriksaan terfokus terkait gaji/uang/persiapan: **72 lulus / 632 assertions**. Suite aplikasi terakhir: **308 lulus / 1.897 assertions**, satu tes penguncian khusus MySQL dilewati pada SQLite. Kegagalan sementara dari pekerjaan harga/menu/ladang pada sesi lain sudah lulus pada pengujian terakhir.
- Browser pada gudangandra_preview: **66 pemeriksaan** pada 320/390/768/1024/1440/1920 px, tanpa overflow/error JavaScript. Skenario menyimpan Rp50.000 + Rp60.000, mengambil Rp30.000, gaji langsung Rp40.000, kasbon Rp10.000 dan pelunasan Rp4.000, lalu mengambil sisa gaji Rp80.000 menghasilkan gaji tersimpan Rp0, kasbon Rp6.000, biaya gaji Rp150.000, serta uang keluar bersih Rp156.000. Verifikasi dibatasi pada jurnal karyawan fixture agar tidak terpengaruh sesi lain.
- Browser operasional umum juga lulus: **6 pemeriksaan navigasi** dan lima aktivitas uang langsung, termasuk potongan toke Rp200, pembayaran petani, kasbon, pelunasan dan keperluan pengeluaran baru. Tidak ada pilihan rekening atau error JavaScript.
- Build Vite, pemeriksaan sintaks PHP/JS, kompilasi Blade dan format PHP terfokus dijalankan. Panduan aplikasi dan README mengikuti alur baru.

Pratinjau: [gaji di HP](screenshots/employee-payroll-390.png), [ambil gaji di tablet](screenshots/employee-payroll_payment-768.png), [gaji desktop](screenshots/employee-payroll-1440.png).

## 28 November 2026 — susunan katalog sayur lebih ringkas

- Menu/tab yang mengulang editor digabung menjadi **Sayur & grade**, dengan **Harga harian** sebagai papan pengisian semua sayur. Tautan grade lama tetap membuka sayur dan grade yang dituju.
- Desktop memakai daftar dengan pencarian/paginasi di kiri dan form di kanan. Foto/nama dipadatkan, tabel grade dan harga menjadi bagian utama, tanggal berada di sebelah judul, dan pengaturan foto/stok/status dapat dibuka. Simpan tetap terjangkau saat grade banyak.
- Pada lebar di bawah 900 px daftar dan editor tampil bergantian. Kembali ke daftar mempertahankan isian; memilih sayur yang sama membukanya kembali. Penolakan perubahan belum disimpan pada pilih/tambah/lengkapi katalog membuka editor dan memindahkan fokus. Input grade baru menerima fokus. Isian salah di pengaturan yang tertutup membuka bagian tersebut; pesan error menerima fokus, lalu penyimpanan ulang dapat dilakukan.
- Empat regresi state/fokus dibuktikan gagal sebelum perbaikan. `ProductWorkspaceTest`: **14 lulus / 74 assertions**. Regresi katalog/harga/navigasi pada MySQL `gudangandra_test`: **36 lulus / 173 assertions**. Suite penuh SQLite terakhir: **276 lulus / 1.689 assertions**, satu tes kunci khusus MySQL dilewati. Build Vite, sintaks PHP/JS, Pint tes, pemeriksaan mekanis layout, dan review terfokus lulus.
- `scripts/browser-catalog-check.mjs`: **320/390/768/1024/1440/1920 px**, pencarian kosong/pemulihan, paginasi, tambah, dua grade/harga, fokus, kembali, seluruh penolakan perubahan belum disimpan, batal, unggah foto, validasi/pengulangan, pengaturan tertutup, dan nilai sesudah reload berhasil. Nama panjang/delapan grade diperiksa pada empat ukuran. Tidak ada overflow atau error JavaScript; input terakhir tidak tertutup tombol simpan.
- Fixture browser hanya di `gudangandra_preview`. Tidak ada migrasi atau perubahan perhitungan usaha dari penataan katalog ini. Pengujian HP fisik tetap belum dilakukan.

Pratinjau: [desktop](screenshots/catalog-after-1440.png), [editor HP](screenshots/catalog-after-390.png), [daftar HP](screenshots/catalog-list-390.png).

## 28 November 2026 — menolak catatan barang yang masih kosong

- Penyebab terkonfirmasi: tombol Simpan sementara melewati pemeriksaan isian final, sementara Warehouse sebelumnya mengizinkan header draft pembelian/penjualan tanpa pihak atau barang. Pemeriksaan baca-saja menemukan draft kosong; tidak ada data operasional yang dihapus atau diubah saat investigasi.
- Warehouse sekarang menolak draft/menunggu bila belum memilih petani/toke aktif dan minimal satu sayur/grade aktif. Penolakan terjadi sebelum menulis dokumen, periode harian, jurnal atau audit. Berat/harga tetap boleh kosong agar penimbangan yang belum lengkap bisa dilanjutkan. Aturan berlaku pada form cepat, bertahap, rinci, dan pemanggilan layanan langsung. Error lama pada form rinci dibersihkan saat mencoba menyimpan ulang isian yang sudah diperbaiki.
- **10 kasus regresi baru terbukti gagal sebelum perbaikan**, lalu lulus. Suite SQLite: **261 lulus / 1.615 assertions**, satu tes penguncian khusus MySQL dilewati. Regresi draft, form cepat/bertahap, navigasi, timbang, dan pembayaran pada MySQL `gudangandra_test`: **70 lulus / 674 assertions**. Sintaks PHP/JS, Pint tes baru, dan review terfokus lulus.
- `scripts/browser-draft-check.mjs`: **12 upaya simpan tanpa pilihan ditolak** dan **4 draft berisi nama/sayur tanpa berat berhasil dilanjutkan** pada 390/1280 px. Error menerima fokus; tidak ada status sukses untuk penolakan, overflow, atau error JavaScript. Fixture hanya di `gudangandra_preview`.

Pratinjau: [peringatan pada HP](screenshots/empty-draft-purchase-390.png), [peringatan pada desktop](screenshots/empty-draft-purchase-1280.png).

## 28 November 2026 — pembayaran barang memakai kas otomatis

- Kolom **Uang dari / Uang masuk ke** dihapus dari form barang cepat dan bertahap. EasyEntry memilih kas tunai aktif pertama menurut ID saat membuka, memeriksa, dan menyimpan form barang. Pilihan bank tersembunyi/draft lama tidak mengalihkan pembayaran. Form uang lainnya tetap memakai rekening yang dipilih.
- Jumlah, hak petani/piutang toke, potongan kasbon, saldo menurut tanggal, dan pemeriksaan kas saat posting tetap berlaku. Bayar nanti/draft tanpa kas aktif tetap dapat disimpan; pembayaran membutuhkan kas aktif dengan pesan yang dapat ditindaklanjuti. Saldo bank tidak dipakai untuk menutupi kekurangan kas tunai.
- Tes pemilihan kas dan saldo dibuktikan gagal sebelum perubahan. Regresi inti pembayaran: **39 lulus / 438 assertions pada SQLite**. Regresi pembayaran, riwayat, dan harga: **69 lulus / 577 assertions pada MySQL `gudangandra_test`**. Sintaks PHP/JS, Pint fixture, serta review terfokus lulus.
- `scripts/browser-simple-payment-check.mjs`: **12 pemeriksaan 390/1280 px**, kolom sumber/tujuan uang tidak tampil, dan enam transaksi final memakai kas otomatis. Pergerakan kas keenam nota tepat **+Rp4.000**, seluruh jadwal null, tanpa overflow atau error JavaScript. Fixture hanya pada `gudangandra_preview`; jumlah kas dihitung dari jurnal nota fixture agar tidak terpengaruh kegiatan QA lain.

Pratinjau: [pembayaran HP](screenshots/simple-payment-390.png), [pembayaran desktop](screenshots/simple-payment-1280.png).

## 28 November 2026 — prediksi dari catatan gudang

- Form musim tanam petani dihentikan. Tautan lama menuju barang masuk atau arsip hasil; rangkaian hasil terbentuk otomatis dari nota. Tidak ada permintaan desa, luas, koordinat, tanggal tanam atau perkiraan hasil mendatang. Nomor panen tetap dapat disesuaikan untuk beberapa kiriman dari hasil petik yang sama.
- Riwayat pasokan, hasil tiap petik dan stok mengikuti catatan nyata. Draft dan nota dibalik tidak dihitung sebagai hasil masuk aktif. Tautan riwayat petani memakai filter pihak dan rentang seluruh catatan.
- Prediksi memakai harga transaksi final dan sinyal hasil panen/arus barang/susut dari gudang. Snapshot lama disaring ke sinyal tersebut. Perkiraan musim, pasar luar, cuaca dan faktor manual tidak memengaruhi perhitungan. Riwayat tipis menghasilkan **Data belum cukup**, tanpa angka panen mendatang buatan.
- Form acuan tambahan dialihkan ke prediksi; endpoint tulis lama mengembalikan 410 setelah memeriksa hak pemilik. Sinkron sumber luar tidak dijadwalkan. Data historis tetap disimpan.
- Regresi dibuktikan RED lalu GREEN. Pemeriksaan mencakup barang masuk dengan arsip musim lama, validasi pihak, draft/reversal, riwayat aktual, sumber tanpa HTTP, hak akses dan tautan lama. Build Vite, Pint, kompilasi Blade dan sintaks skrip lulus.
- `scripts/browser-records-check.mjs`: **24 pemeriksaan** pada 320/390/768/1024/1440/1920 px, tanpa overflow atau error JavaScript. Pembayaran awal **Bayar nanti**; kiriman 25 kg menambah fixture 100 kg menjadi 125 kg dari dua nota. Fixture hanya di `gudangandra_preview`.
- Hasil operasional dihitung ulang tanpa mengubah transaksi: run #9 selesai, 120 hasil. Jadwal aktif hanya penutupan hari dan prediksi setiap lima menit.
- Suite penuh terakhir: **247 lulus / 1.465 assertions**, satu tes penguncian khusus MySQL dilewati pada SQLite. Dua kegagalan sementara saat berkas simulasi berubah sudah diperiksa ulang; keduanya dan suite penuh berikutnya lulus.

Pratinjau: [prediksi HP](screenshots/records-forecast-390.png), [barang masuk HP](screenshots/records-purchase-390.png), [riwayat tablet](screenshots/records-supply-768.png).

## 28 November 2026 — tiga pilihan pembayaran tanpa jadwal

- Form barang masuk/keluar hanya menawarkan **Bayar nanti / Bayar sebagian / Lunas**. Sebagian menampilkan nominal; lunas menghitung nilai penuh (dikurangi kasbon yang disepakati pada pembelian). Kas/rekening dan pemeriksaan saldo tetap dipakai bila ada pergerakan uang. Jadwal dihapus dari form cepat, tahap pembayaran, ringkasan, dan tanggal pembayaran barang pada form rinci.
- Form mengirim `collection_plan=null` dan `due_date=null`, termasuk saat melanjutkan draft lama; nominal pembayaran sebagian tetap dipertahankan. Default penagihan toke tidak lagi mengisi jadwal secara diam-diam. Nota final historis dan pembacaan jadwal lamanya tetap tersedia.
- Tes dibuktikan gagal sebelum perubahan: tiga label/tanpa jadwal dan draft lama. Regresi `UnscheduledPaymentsTest`, `QuickEntryTest`, `EasyWorkflowTest`, `CollectionHistoryTest`, `CompactEntryTest`, `DailyPricesTest`, `DailyPricePageTest`: **67 lulus / 544 assertions pada SQLite dan MySQL `gudangandra_test`**. Termasuk enam kombinasi pembelian/penjualan dengan nanti/sebagian/lunas dan enam kasus draft cepat/bertahap/rinci. Angka kas, pembayaran, dan sisa diverifikasi.
- `scripts/browser-simple-payment-check.mjs`: **12 pemeriksaan** (2 jenis × 3 pilihan × 2 ukuran 390/1280 px), **6 transaksi final** hanya di `gudangandra_preview`. Semua jadwal null; kas fixture berakhir Rp504.000 sesuai pembayaran; tanpa overflow atau error JavaScript. Build Vite, sintaks PHP/JS, Pint dua berkas baru, dan review terfokus lulus.
- **Batas suite penuh pada pemeriksaan ini:** 219 tes lulus, 10 gagal, satu tes kunci MySQL dilewati. Berkas prediksi/tanam-panen dan halaman rincian petani berubah bersamaan; kegagalan mencakup kontrak tanam/prediksi serta sintaks Blade pada `warehouse/party.blade.php`. Kedua tes operasional yang merender halaman itu juga gagal pada MySQL. Perubahan tersebut tidak ditimpa; regresi pembayaran terfokus di atas lulus pada kedua database.

Pratinjau: [pembayaran HP](screenshots/simple-payment-390.png), [pembayaran desktop](screenshots/simple-payment-1280.png).

## 28 November 2026 — papan harga harian dan harga khusus pada nota

- `/master/prices` menampilkan seluruh sayur/grade aktif, dikelompokkan per sayur, dengan isian beli dan jual serta satu **Simpan semua harga**. Pencarian mempertahankan harga sayur yang disembunyikan dan seluruh isian tetap ikut disimpan. Riwayat perubahan harga umum tersedia di bagian bawah. Dialog pada transaksi memakai grid yang sama.
- Harga awal semua formulir penjualan dan standar validasi server memakai harga umum harian. Harga khusus dipilih pada baris nota; perubahan harga harian tidak menimpa baris khusus, transaksi berikutnya kembali memakai harga umum, dan nota final mempertahankan snapshot. Riwayat khusus toke lama tetap tersimpan tanpa dipakai otomatis. Master lama dan layanan katalog menolak pembuatan aturan per toke; layar katalog hanya mengatur harga umum.
- **8 tes baru** meliputi semua grade, simpan lintas sayur, pencarian tanpa kehilangan isian, rollback isian tidak valid, default umum meski ada aturan lama, harga khusus hanya pada nota, endpoint lama, dan izin. Regresi `DailyPricePageTest`, `ProductWorkspaceTest`, `DailyPricesTest`, `WarehouseTest`, `OperationsWorkflowTest`: **91 lulus / 401 assertions pada SQLite dan MySQL `gudangandra_test`**. Validasi hari tertutup, konflik editor, kosong/nol, dan posting tetap diuji.
- `scripts/browser-daily-price-check.mjs`: **4 ukuran layar (320/390/768/1280 px)** tanpa overflow atau error JavaScript. Simpan beberapa sayur/grade melintasi pencarian bertahan sesudah reload. Harga umum Rp7.000 tetap dipakai meski ada aturan lama Rp6.800. Nota khusus 2 kg × Rp6.800 tetap Rp13.600 ketika harga umum berubah menjadi Rp7.500 lalu Rp8.000; transaksi berikutnya mengikuti harga harian. Tidak ada aturan toke baru. Semua fixture hanya pada `gudangandra_preview`.
- Build Vite, sintaks PHP/JS, Pint empat berkas terfokus, dan review baca-saja lulus. Suite penuh SQLite sempat lulus **212 tes / 1.225 assertions**, satu tes kunci MySQL dilewati. Pengulangan SQLite/MySQL ketika tiga tes `SignalRegressionTest` baru dibuat mencatat kelas belum tersedia; sesudah kelas muncul, ketiga tes tersebut diuji ulang dan **lulus / 5 assertions**. Hasil regresi harga di atas berasal dari pengujian terakhir pada kedua database.

Pratinjau: [harga pada HP](screenshots/daily-price-board-390.png), [harga pada desktop](screenshots/daily-price-board-1280.png).

## 28 November 2026 — alur pencatatan lebih ringkas

- Terima uang/cicilan, bayar petani, kasbon, pelunasan kasbon, dan pengeluaran
  memakai satu halaman dan satu tombol simpan. Validasi tanggal, pihak,
  rekening, saldo, batas pelunasan, serta posting Warehouse tetap digunakan.
- Pemilih orang dipakai bersama form barang dan uang. Orang terpilih/tanggal
  diringkas pada HP/tablet. Telepon, rincian nota, potongan, dan catatan dibuka
  bila perlu; nilai catatan/potongan yang sudah diisi tetap terlihat. Form
  pembayaran tidak memuat data katalog/stok yang tidak diperlukan.
- Pada barang masuk/keluar, header dan pembayaran dipadatkan. Total terlihat
  pada tombol simpan HP, pilihan awal tetap Bayar nanti, harga harian/khusus,
  timbang kotor/bersih, potongan kasbon, janji bayar, dan draft dipertahankan.
- Enam tes regresi baru dibuktikan gagal sebelum perubahan terkait, lalu lulus.
  Suite aplikasi SQLite: **192 lulus / 1.128 assertions**, satu tes row locking
  MySQL dilewati. Build Vite lulus.
- `scripts/browser-ui-check.mjs`: **102 pemeriksaan halaman** pada lebar
  320/390/768/1024/1440/1920 px; penerimaan, pengiriman, cicilan, default
  pembayaran, dan draft lulus tanpa overflow/error JavaScript.
- `scripts/browser-operations-check.mjs`: pengeluaran dengan keperluan baru,
  potongan toke, dan lima jenis form uang langsung disimpan. Pembayaran petani
  Rp10.000 menyisakan hak Rp40.000; kasbon Rp1.000 lalu pelunasan Rp2.000
  menyisakan utang Rp14.000 pada fixture. Potongan Rp200 melunasi tagihan toke
  dengan kas yang benar. Data seluruhnya pada database preview.
- Pesan gagal simpan menerima fokus dan digulirkan ke layar; perilaku ini
  dibuktikan gagal sebelum perubahan dan lulus setelahnya. Pesan nama yang
  belum dipilih dibersihkan sesudah nama valid dipilih.
- Pratinjau: [barang di HP](screenshots/flow-purchase-390.png),
  [uang di HP](screenshots/flow-customer_receipt-390.png),
  [pengeluaran di HP](screenshots/flow-expense-390.png), dan
  [uang di desktop](screenshots/flow-customer_receipt-1440.png).

## 28 November 2026 — menyiapkan pesan WhatsApp petani dan toke

- Pemilik/keuangan membuka pratinjau dari daftar petani/toke, daftar pembayaran, atau rincian saldo. Periode dapat dipilih; saldo awal sebelum periode tetap diperhitungkan. Barang, nomor/tanggal nota, pembayaran langsung dan susulan, potongan, alokasi nota, kasbon/pupuk, keperluan, retur, pengembalian uang, dan koreksi dijelaskan di teks. Hak panen dan utang petani tidak saling diperjumpakan otomatis.
- Rekap mengambil transaksi yang sudah mempunyai jurnal dan saldo sesuai tanggal. Nota lunas serta retur tunai tetap terlihat walaupun tidak mengubah piutang. Koreksi berlaku sejak tanggalnya, draft tidak masuk rekap, dan data pihak lain tidak masuk pesan.
- Teks dan nomor tujuan dapat diedit tanpa menulis transaksi atau mengubah nomor tersimpan. Nomor lokal/internasional dinormalisasi. Salin mendukung Clipboard API dan fallback pemilihan/penyalinan. Nomor tidak valid, teks kosong, dan tautan terlalu panjang tidak membuka chat; salin tetap tersedia untuk pesan panjang. Periode di atas 500 transaksi ditolak dengan petunjuk memperpendek periode, tanpa memangkas rekap diam-diam.
- Tombol WhatsApp memakai [format click-to-chat resmi](https://faq.whatsapp.com/5913398998672934/). Pesan tetap dikirim sendiri dari WhatsApp; tidak ada pengiriman otomatis, status terkirim palsu, layanan sidecar, atau token integrasi.
- **13 pengujian baru / 92 assertions lulus**. Regresi terfokus WhatsApp, operasional, dan riwayat pembayaran: **35 lulus / 208 assertions pada SQLite dan MySQL `gudangandra_test`**. Build Vite, sintaks PHP/JS, Pint empat berkas PHP baru, serta review terfokus selesai.
- `scripts/browser-whatsapp-check.mjs`: **8 pemeriksaan responsif** (petani+toke pada 320/390/768/1280), edit teks, salin Clipboard API/fallback, lima format nomor, lima nomor tidak valid, teks kosong/panjang, dan tautan dari daftar berhasil. **0 error JavaScript, 0 permintaan ke WhatsApp**. Pengujian memakai fixture `gudangandra_preview`; tidak ada seed/migrasi pada database operasional.
- **Batas verifikasi keseluruhan:** suite penuh sempat dijalankan ketika berkas modul prediksi/tanam-panen berubah bersamaan. Hasil belum dinyatakan lulus: view `warehouse.forecasts.index` belum tersedia pada pemeriksaan `ForecastUiTest`; proses MySQL sebelumnya juga melihat variabel `harvestCrops` belum tersedia saat tampilan berubah. Pemeriksaan terfokus fitur WhatsApp dan regresi pembayarannya lulus pada kedua database sesudahnya. Tidak mengubah implementasi prediksi yang sedang dikerjakan.

Pratinjau: [petani pada HP](screenshots/whatsapp-farmer-390.png), [toke pada desktop](screenshots/whatsapp-customer-1280.png).

## 28 November 2026 — pilihan berat kotor dan bersih

- Barang masuk menyediakan pilihan berat per baris. Bersih menjadi netto
  langsung; kotor menampilkan kolom kotor dan bersih serta selisih Livewire.
  Final mensyaratkan kedua berat positif, maksimal 3 desimal, dan bersih tidak
  melebihi kotor. Selisih tidak dicatat sebagai kerusakan atau beban tersendiri.
- Catatan kotor tanpa bersih dapat disimpan sementara dan dilanjutkan pada nota
  yang sama. Stok, pembayaran langsung, nilai beli, dan hak petani memakai netto.
  Kotor/netto/selisih tersimpan pada riwayat timbang. Mode bisa dicampur antar
  baris; nilai timbang digabung per produk. Draft dan form Livewire lama tetap
  memakai mode bersih jika metadata pilihan belum tersedia.
- **141 tes terkait transaksi lulus, 869 assertions**, termasuk 17 kasus baru
  untuk berat, draft/final, nilai pembayaran, masukan salah, grade campuran, serta
  kompatibilitas form yang sudah terbuka. Pint untuk QuickEntry/model timbang/
  tes baru, sintaks file PHP terkait, dan `npm run build` lulus.
- `scripts/browser-receiving-weights-check.mjs` lulus pada **320/390/768/1280 px**:
  selisih dan nominal langsung berubah, batas bersih divalidasi, draft kotor
  dibuka dan difinalisasi, penjualan tetap memakai netto, **0 reload dokumen
  saat simpan dan 0 error JavaScript**. Gambar baris HP dan desktop diperiksa.
  Seluruh transaksi QA berada pada database preview.
- Uji suite penuh saat sesi lain masih menulis fitur prediksi/WhatsApp mencatat
  15 gagal, 162 lulus, 1 dilewati; kegagalan berupa kelas/route/tampilan fitur
  tersebut yang belum tersedia. Tidak diklaim sebagai suite penuh lulus.
- Fitur berat tidak menambahkan migration. Migration petani/prediksi yang sudah
  ada dari sesi lain perlu diterapkan agar penyimpanan barang masuk berjalan.
  Migration itu telah diterapkan ke preview dan database lokal. Backup lokal
  terenkripsi dibuat dahulu di
  `storage/app/private/backups/gudang-andra-20261128-013410-6b450c55.zip`.
  Tidak ada transaksi percobaan yang dibuat pada database operasional.

Pratinjau: [HP](screenshots/receiving-weights-390.png),
[desktop](screenshots/receiving-weights-1280.png).

## 28 November 2026 — tampilan HP, tablet, dan desktop

- Antarmuka memakai Poppins lokal, panel putih, latar dingin, dan aksen hijau.
  Beranda mendahulukan tindakan masuk/kirim, saldo, stok harian, dan catatan
  terbaru. Katalog tersedia pada bagian yang dapat dibuka.
- Form cepat meringkas pilihan orang pada HP/tablet tegak. Memilih sayur
  langsung memfokuskan kolom berat; perilaku ini dibuktikan gagal sebelum
  handler ditambahkan dan lulus sesudahnya. Tombol simpan tetap tersedia pada
  layar sempit. Pembayaran awal dan setelah simpan tetap **Bayar nanti**.
- `npm run build` lulus. Suite SQLite: **134 lulus, 801 assertions**;
  satu tes konkurensi dengan row locking dilewati karena membutuhkan MySQL.
  Termasuk **31 tes** form cepat, stok harian, dan harga harian yang lulus.
- `scripts/browser-ui-check.mjs` lulus **78 pemeriksaan halaman** pada lebar
  **320, 390, 768, 1024, 1440, dan 1920 px**, tanpa halaman melebar keluar
  viewport dan tanpa error JavaScript. Pengujian memakai server preview
  `http://127.0.0.1:8015` dengan database `gudangandra_preview` terpisah.
- Browser membuktikan penerimaan 10 kg × Rp5.000, pengiriman 4 kg × Rp7.000,
  penerimaan cicilan Rp20.000 dengan sisa Rp8.000, perpindahan bayar
  sebagian/kembali bayar nanti, validasi isian, reset setelah simpan, dan
  draft yang bisa dilanjutkan. Data tersebut adalah data uji preview.
- Pratinjau: [form HP](screenshots/ui-purchase-390.png),
  [form tablet](screenshots/ui-purchase-768.png),
  [form desktop](screenshots/ui-purchase-1440.png), dan
  [beranda desktop](screenshots/ui-dashboard-1440.png).
- Setelah koreksi keterbacaan HP dan ikon navigasi, interaksi form diperiksa
  kembali pada keenam lebar layar tanpa overflow/error JavaScript. Label
  operasional HP berukuran 12 px, angka stok pendukung 11 px, dan input berat
  serta harga 16 px. Review akhir atas dua koreksi tersebut: **ship**.

## 28 November 2026 — submenu, operasional, saldo petani, dan potongan toke

- Sidebar dibagi menjadi kelompok pekerjaan dengan submenu. Kelompok aktif terbuka otomatis, pilihan mengikuti izin, dan data master memakai tab dalam kelompoknya. HP/tablet memakai drawer yang dapat dibuka/ditutup; navigasi antarsubmenu dan penutupan drawer setelah navigasi diperiksa.
- Biaya gudang mendukung penambahan keperluan langsung oleh pemilik, memakai ulang nama yang sudah ada, dan mencatat audit. Pilihan tetap tersedia untuk transaksi berikutnya. Kebutuhan serta nota asal pembayaran terlihat di detail, dan kategori terlihat di riwayat biaya.
- Daftar petani memisahkan hak yang harus dibayar dari utang petani. Rincian menyajikan saldo sampai tanggal pilihan, nota belum lunas historis, serta asal perubahan saldo berikut keperluan/alasan opsional. Kasbon pupuk tanpa catatan tetap dapat diposting.
- Pembayaran toke mendukung uang + potongan, termasuk cicilan dan penyelesaian seluruh tagihan dengan potongan tanpa kas. Nominal melebihi tagihan ditolak. Alokasi pendapatan mengikuti nilai barang setelah retur dan asal FIFO/ladang, dengan pembulatan sen serta koreksi yang berimbang. Stok/modal barang dan hak petani tidak dikurangi oleh potongan toke. Retur sesudah pembayaran berpotongan mensyaratkan koreksi pembayaran itu dahulu agar tidak mengembalikan uang berlebih.
- Pengujian penuh terakhir: **134 lulus, 1 konkurensi MySQL dilewati, 801 assertions (SQLite)**; **135 lulus, 811 assertions (MySQL `gudangandra_test`)**. Pengujian perilaku baru ditulis gagal dahulu. Build Vite, pemeriksaan sintaks PHP/JavaScript, Pint untuk dua berkas uji baru, dan review terfokus selesai.
- `scripts/browser-operations-check.mjs` lulus: **6 ukuran** (320/390/768/1024/1440/1920), submenu terbaca tanpa overflow, saldo/rincian petani, akses gaji melalui drawer, penambahan biaya goni/peti, serta uang Rp69.800 + potongan Rp200 melunasi Rp70.000. **0 error JavaScript**. Fixture hanya di `gudangandra_preview`; tanpa seed/migrasi pada data operasional.

Pratinjau: [sidebar desktop](screenshots/operations-navigation-1440.png), [drawer tablet](screenshots/operations-navigation-768.png), [rincian petani](screenshots/operations-farmer-detail.png), [pembayaran berpotongan](screenshots/operations-toke-discount.png).

## 28 November 2026 — Livewire dan Vite tanpa reload dokumen

- Navigasi utama, tombol kegiatan beranda/menu, dan pengalihan hasil formulir
  Livewire memakai Navigate. Layar transaksi cepat memperbarui harga/stok setiap
  5 detik saat terlihat. Nama, berat, dan harga khusus yang sedang diisi tetap
  dipertahankan pada pembaruan komponen dan polling.
- Vite HMR memperbarui CSS/JavaScript. Watcher PHP lokal memanggil `$refresh`
  untuk komponen, atau Navigate untuk layout/halaman. Perubahan layout
  menginisialisasi ulang isian. Timestamp HMR tidak lagi memicu mekanisme reload
  aset deployment Livewire; mekanisme production tetap aktif.
- `scripts/browser-reactive-check.mjs` lulus dengan **0 reload dokumen dan
  0 error JavaScript**: navigasi, HMR CSS dan JavaScript, perubahan PHP,
  pembaruan harga dari tab lain, isian yang dipertahankan, dan grafik setelah
  kembali ke beranda. Seluruh perubahan harga berada di database preview.
- Suite SQLite: **133 lulus, 1 tes konkurensi MySQL dilewati, 794 assertions**.
  Empat tes regresi baru dibuktikan gagal sebelum perubahan terkait. Build Vite,
  pemeriksaan sintaks PHP/JS/PowerShell, dan Pint tes baru lulus. Pemeriksaan
  Pint global masih melaporkan format lama pada file di luar fitur ini.
- Launcher Windows berhasil menjalankan Laravel dan Vite tanpa scheduler dalam
  sesi QA. Ctrl+C menghentikan proses miliknya dan membersihkan `public/hot`.
  Scheduler tetap aktif secara default. Seeder/migration tidak dijalankan saat
  menyimpan kode. Form master dan operasi HTTP biasa belum diubah seluruhnya
  menjadi komponen Livewire; polling otomatis berlaku pada transaksi cepat.

## 28 November 2026 — transaksi satu layar dan harga harian

- Barang masuk/keluar memakai `QuickEntry`: orang di kiri, barang dan pembayaran
  di kanan. Setelah simpan, layar tetap terbuka, barang dibersihkan, nama/tanggal
  dipertahankan, dan kunci idempotensi diperbarui. Nota/cetak tersedia dari hasil
  simpan. Draft sederhana dilanjutkan pada layar yang sama; timbang rinci tetap
  memakai formulir rinci.
- Harga umum beli/jual dapat diatur dari dialog pada layar transaksi. Kolom
  kosong tidak menghasilkan harga nol. Baris yang mengikuti harga harian
  diperbarui setelah pengaturan disimpan, ketika draft dibuka, dan saat transaksi
  disimpan. Harga khusus per nota tetap dipertahankan; aturan khusus toke lama
  menjadi arsip sesuai perubahan kebijakan pada papan Harga harian;
  penetapan harga umum tidak mengubah nota final lama.
- Perubahan dua dialog pada kolom berbeda tidak saling menimpa. Perubahan
  bersamaan pada kolom yang sama ditolak dengan petunjuk membuka ulang harga.
  Harga diambil sesudah kunci transaksi diperoleh, sehingga nilai saat posting
  mengikuti harga harian terbaru. Tautan stok menginisialisasi harga sebagai
  harga harian, bukan pengecualian.
- Suite SQLite gabungan: **114 lulus, 1 khusus konkurensi MySQL dilewati,
  696 assertions**. Tes layar cepat/harga: **21 lulus, 163 assertions** di MySQL
  sementara terpisah berakhiran `_qa`, lalu database tersebut dibersihkan.
- `npm run build`, Pint untuk kelima file PHP baru/berubah dalam fitur ini,
  serta pemeriksaan mekanis desain pada kedua tampilan dan CSS baru lulus.
- `scripts/browser-quick-check.mjs`: **8 pemeriksaan responsif** untuk barang
  masuk/keluar pada 320/390/768/1280 px; dialog harga, pengecualian harga khusus,
  dua penerimaan tanpa navigasi, pengiriman, dan lanjut/hapus draft berhasil
  tanpa overflow atau error JavaScript. Seluruh transaksi browser di preview.
- Aturan barang tanpa harga yang perlu langsung dijual masih menunggu jawaban
  pengguna. Saat ini catatan tanpa harga dapat disimpan sebagai draft dan belum
  menambah stok/jurnal. Tidak ada migration atau perubahan data operasional
  dari fitur ini.

Pratinjau: [Layar terisi desktop](screenshots/quick-filled-1280.png),
[Layar HP](screenshots/quick-purchase-390.png). Panduan pengguna dan README
telah mengikuti layar cepat; `browser-easy-check.mjs` mencatat alur wizard lama.

## 28 November 2026 — sisa gudang harian

- Beranda menampilkan ringkasan sisa. Stok gudang membandingkan stok bawaan,
  barang masuk, terjual, kerugian, retur/koreksi, sisa, serta modal sisa per
  sayur/grade. Filter sumber, petani, grade, dan pencarian mengikuti laporan stok.
- Sesuai pilihan pengguna, sisa tetap tersedia untuk dijual hari berikutnya.
  Tutup hari tidak otomatis membentuk kerugian. Tombol **Jual sisa** dan
  **Catat rugi** membuka formulir dengan grade dan berat terisi; tidak langsung
  mencatat transaksi. Pemilik wajib mengisi alasan sebelum memfinalisasi rugi.
- Sepuluh tes regresi lulus (**79 assertions**), mencakup masuk 100 kg, jual
  70 kg, sisa 30 kg setelah tutup hari; penjualan/kerusakan hari berikutnya;
  FIFO, draft, retur, reversal, filter, hak akses, grade nonaktif, serta berat
  pecahan 0,3 − 0,1 − 0,2 kg tanpa stok semu. Posisi tanggal lama tetap utuh.
- Suite gabungan SQLite: **110 lulus, 1 uji konkurensi MySQL dilewati,
  679 assertions**. Suite MySQL `gudangandra_qa`: **111 lulus, 689 assertions**.
  Build produksi Vite, format berkas tes/fixture baru, dan pemeriksaan mekanis
  UI lulus. Peninjauan kode terpisah tidak menemukan masalah penghambat.
- Browser Chrome pada **320/390/768/1280 px**: perbandingan 100 kg masuk,
  70 kg terjual, 30 kg sisa; tombol jual mengisi berat 30 kg, kemudian penjualan
  20 kg menyisakan 10 kg. Catat rugi menolak alasan kosong, lalu membuang 10 kg
  dengan kerugian **Rp50.000**; hak petani tetap **Rp500.000**. Tidak ada overflow
  dokumen atau error JavaScript. Tabel lebar dapat digeser di dalam halaman.
- Seluruh fixture/transaksi browser ada di `gudangandra_preview`, bukan database
  operasional. Tidak ada migration atau perubahan data transaksi usaha.

Pratinjau: [HP](screenshots/stock-day-390.png), [desktop](screenshots/stock-day-1280.png).
Ulangi dengan `node scripts/browser-stock-check.mjs` pada server preview port
8012; skrip fixture menolak database selain `gudangandra_preview`.

## 28 November 2026 — pemeriksaan kas sebelum ringkasan

- Form pembelian, pengeluaran, kasbon, dan pembayaran petani memeriksa saldo
  rekening yang dipilih pada tanggal transaksi sebelum melanjutkan ke ringkasan.
  Pembelian dengan potongan kasbon memerlukan uang sebesar sisa pembayaran;
  potongan penuh tidak memerlukan kas. Penerimaan uang tetap bisa memakai kas
  bersaldo nol. Penyimpanan memeriksa kembali saldo yang mungkin telah dipakai
  transaksi lain setelah ringkasan dibuka.
- Jumlah pelunasan kasbon otomatis, saldo yang ditampilkan, dan batas potongan
  mengikuti tanggal transaksi. Aturan urutan tanggal final tetap berlaku.
- Suite SQLite: **83 lulus, 1 khusus konkurensi MySQL dilewati, 454 assertions**.
  Suite MySQL `gudangandra_qa`: **84 lulus, 464 assertions**, tanpa tes dilewati.
  Tes konkurensi mengosongkan penanda migrasi Laravel pada teardown agar fixture
  bertanggal hari ini tidak tertinggal untuk kelas pengujian berikutnya.
- `npm run build` berhasil. Pemeriksaan sintaks PHP tes konkurensi dan kedua
  skrip browser berhasil. Peninjauan terpisah tidak menemukan masalah penting.
- `scripts/browser-payment-check.mjs` lulus **4 pemeriksaan kekurangan saldo**
  pada lebar 390 px; pembelian belum dibayar tetap dapat mencapai ringkasan.
  Tidak ada transaksi yang disimpan oleh skrip ini dan tidak ada error JavaScript.
  Browser memakai server terpisah port 8012 dengan database `gudangandra_preview`.
- `scripts/browser-easy-check.mjs` lulus **68 pemeriksaan halaman, 20 pemeriksaan
  langkah, dan 3 pemeriksaan pembayaran** pada 320/390/768/1280 px, tanpa overflow
  atau error JavaScript. Alur melalui UI menerima 10 kg, mengirim 4 kg, menerima
  Rp20.000 dari tagihan Rp28.000, dan menyisakan Rp8.000. Simpan/lanjutkan draft
  serta pemeliharaan nilai saat kembali ke langkah sebelumnya juga berhasil.
- Tidak ada perubahan skema atau data transaksi operasional dari pekerjaan ini.
  Printer, HP fisik, dan deployment tetap memerlukan pengujian perangkat tujuan.

## 28 November 2026 — riwayat tagihan sesuai tanggal transaksi

- `Collections::invoices()` menghitung pembayaran, kredit retur, dan reversal
  pembayaran hanya sampai tanggal yang dipilih. Nota yang baru lunas pada hari
  berikutnya tetap muncul ketika memeriksa hari sebelumnya.
- Pembatalan nota berlaku sejak tanggal koreksi final. Sebelum tanggal itu,
  nota tetap tampil sesuai saldo pada saat tersebut. Draft koreksi tidak
  menghilangkan tagihan.
- Jumlah pelunasan otomatis pada form pembayaran mengikuti riwayat yang sama.
  Aturan finalisasi berurutan tetap berlaku; melihat tanggal lama tidak
  mengizinkan finalisasi sebelum transaksi final terbaru.
- Lima skenario reproduksi gagal sebelum perbaikan dan lulus sesudahnya.
  Ditambah pemeriksaan draft koreksi: **6 tes, 29 assertions**, lulus pada
  SQLite in-memory dan MySQL. MySQL memakai database sementara terpisah
  berakhiran `_qa`, yang dibersihkan setelah pengujian.
- Suite gabungan workspace: `php artisan test --compact` menghasilkan
  **83 lulus, 1 uji konkurensi khusus MySQL dilewati, 454 assertions**.
  `php vendor/bin/pint --test app/Services/Collections.php tests/Feature/CollectionHistoryTest.php`
  lulus. Tidak ada migration atau perubahan data operasional dari perbaikan ini.

## Verifikasi 11 November 2026

Source akhir: `D:\laragon\www\GudangAndra\GudangAndra`.
Runtime: Laravel 13.42.0, Livewire 4.4.8, PHP 8.4.7, MySQL 8.0.30,
Node 22.13.1, Tailwind 4, Chart.js, Dompdf, PhpSpreadsheet.

## Urutan terpandu dan persiapan awal

- Setelah membuat akun pertama, pemilik langsung masuk ke **Mulai & urutan** (`/mulai`). Daftar periksa membaca data aktif yang sebenarnya: supplier/petani → sayur → pembeli/toke → kas/rekening → saldo awal. Form supplier/pembeli pertama menyimpan nama dan mengarahkan ke bagian berikutnya yang belum diisi.
- Form sayur menampilkan satu tahap setiap kali dalam lima langkah. Pembayaran/cicilan memakai tiga langkah; pengeluaran memakai dua. Tombol Kembali mempertahankan isian, draft dapat disimpan pada tahap mana pun, dan finalisasi hanya ada pada ringkasan terakhir.
- Isian wajib diperiksa sebelum maju: supplier, pilihan sayur, berat/harga, stok kirim, kas aktif, jumlah pembayaran, dan janji bayar. Simpan final tetap memvalidasi semua tahap di server sebelum proses stok/jurnal berjalan.
- Browser Chrome: **68 pemeriksaan halaman dan 20 pemeriksaan langkah** pada lebar 320/390/768/1280 px, tanpa overflow atau error JavaScript. Alur nyata melalui UI berhasil dari supplier hingga penerimaan cicilan. Kolom kosong dicegah, tombol Kembali mempertahankan nilai, dan draft dapat dilanjutkan.
- Build produksi Vite berhasil. Tes tambahan memastikan urutan, pencegahan lompat tahap, nilai tetap ada saat kembali, ringkasan belum mencatat uang/stok, rekomendasi persiapan, serta konfirmasi tanpa saldo lama yang dibatasi untuk pemilik dan tidak membuat angka keuangan contoh.
- Suite SQLite akhir: **69 lulus, 1 uji kunci baris khusus MySQL dilewati, 364 assertions**. Sesudah perapian terakhir, interaksi browser dijalankan ulang dengan `SKIP_RESPONSIVE=1` dan berhasil tanpa error JavaScript.
- Tidak ada perubahan skema atau isi transaksi pada database operasional untuk pembaruan ini. Semua transaksi browser berada di database preview terpisah.

Pratinjau: [Supplier dahulu di desktop](screenshots/wizard-supplier-1280.png), [Supplier dahulu di HP](screenshots/wizard-supplier-390.png), [Ringkasan HP](screenshots/wizard-review-390.png), [Persiapan awal](screenshots/setup-390.png). Petunjuk lengkap ada di `/panduan` dan [PANDUAN.md](PANDUAN.md).

## Pemeriksaan mode sederhana sebelum alur terpandu

- Melanjutkan pekerjaan sebelumnya: menghubungkan `EasyEntry` ke halaman transaksi, menambahkan beranda katalog, 12 foto sayur lokal, pencarian, foto unggahan, daftar tagihan pembeli/hak petani, serta panduan di dalam aplikasi.
- Suite SQLite terbaru: **61 lulus, 1 khusus kunci baris MySQL dilewati, 263 assertions**. Delapan tes alur baru mencakup penerimaan, pengiriman, cicilan, stok tidak cukup, berat koma, pelunasan langsung, tiga kiriman, draft, hak akses, katalog berulang, serta foto dan backup. Mode timbang/sortir juga dipastikan benar-benar dirender.
- Browser alur sederhana: **64 pemeriksaan pada 320/390/768/1280 px**, semua foto katalog dapat dibuka, tidak ada overflow atau error JavaScript. Melakukan transaksi melalui UI: masuk 10 kg, kirim 4 kg, terima Rp20.000 dari Rp28.000, menyisakan tagihan Rp8.000. Draft disimpan, dilanjutkan, dan baris dihapus melalui UI.
- Browser mode rinci: tambah/hapus timbang, simpan/lanjutkan draft, final pembelian 1,5 kg = Rp7.500, unduhan Excel, serta fallback offline berhasil setelah pemisahan mode. Pemeriksaan interaksi ini dijalankan dengan `SKIP_RESPONSIVE=1` karena pemeriksaan lebar layar sudah dijalankan terpisah.
- Build Vite berhasil. Migration `2026_11_11_000003` diterapkan secara aditif dan seeder dijalankan tanpa menghapus transaksi lama. Backup terenkripsi dibuat sebelum migration di `storage/app/private/backups/gudang-andra-20261111-124853-8a4f2b3f.zip`.
- Data transaksi uji tetap berada di database `gudangandra_preview`. Database operasional hanya menerima pembaruan skema serta katalog/nama petani, tanpa harga, saldo, atau transaksi contoh. `.env` dan APP_KEY dipertahankan.
- Foto unggahan disimpan privat, divalidasi JPEG/PNG/WebP maksimal 3 MB, dan ikut backup. Lalap memakai gambar contoh selada dan dapat diganti pemilik.

Pratinjau mode sederhana: [Desktop](screenshots/pos-dashboard-1280.png), [HP](screenshots/pos-dashboard-390.png), [Form HP](screenshots/pos-entry-390.png), [Jemput uang HP](screenshots/pos-collections-390.png). [Prompt dan lokasi aset Imagegen](ASSETS.md).

## Pemeriksaan sesi sebelumnya

| Pemeriksaan | Hasil |
|---|---|
| Suite lengkap SQLite in-memory | **53 lulus, 1 dilewati, 200 assertions** |
| Suite lengkap MySQL `gudangandra_qa` | **54 lulus, 210 assertions**, tanpa dilewati |
| Dua proses serentak, kunci sama | Satu penjualan/jurnal; kedua permintaan menerima nota yang sama |
| Dua penjualan berbeda atas stok sama | Satu berhasil, satu ditolak; stok tidak negatif |
| Backup dan restore SQLite | Pulih ke koneksi baru; nilai stok, piutang dan jumlah nota sesuai |
| Backup dan restore MySQL | Pulih ke database test baru; nilai stok, piutang dan jumlah nota sesuai |
| Paginasi 1.000 nota | Halaman 30 nota; ekspor tetap memuat 1.000 nota |
| Browser Chrome, 320/390/768/1280 px | **92 pemeriksaan halaman**, tidak ada overflow dokumen atau error JavaScript |
| Livewire di browser | Tambah/hapus timbang, simpan/lanjutkan draft, final pembelian 1,5 kg × Rp5.000 = Rp7.500 |
| Ekspor | CSV/XLSX/PDF menghasilkan berkas; nilai Excel dibaca ulang dan cocok dengan sumber laporan |
| Unduhan Excel melalui browser | Berhasil |
| Cetak | HTML nota 58/80 mm dan tes cetak berhasil dirender |
| PWA | Service worker aktif, fallback offline tampil, halaman transaksi/keuangan tidak berada di cache |
| Build produksi Vite | Berhasil |
| Cache route dan Blade | Berhasil |
| Composer validate dan audit | Valid; tidak ditemukan advisory pada pemeriksaan dependensi |
| Launcher `dev.ps1` | Server dan scheduler berhasil berjalan; login, setup, manifest dan ikon memberi HTTP 200 |
| Scheduler | Jadwal 00:00 WIB dan pemulihan per jam terdaftar |

Satu pengujian SQLite yang dilewati adalah locking dua proses, karena pengujian
tersebut membutuhkan MySQL. Seluruh 54 skenario berjalan pada MySQL.
Pengujian menolak database selain SQLite in-memory atau nama berakhiran
`_qa`/`_test`. Uji restore MySQL memakai database sementara dengan nama acak,
kemudian membersihkan hanya database sementara tersebut. Akun MySQL pengujian
membutuhkan hak membuat/menghapus database sementara untuk skenario restore.

## Cakupan bisnis yang diperiksa

- Timbang berulang, tara, kesetaraan sortir, beberapa grade dan grade tunggal.
- Harga umum sebagai default dan harga khusus per nota, termasuk snapshot nota lama.
- Kasbon melebihi panen, potongan penuh/sebagian, pembayaran langsung, pupuk
  dan pelunasan vendor tanpa pengeluaran ganda.
- Cicilan, alokasi beberapa nota, penolakan alokasi ke pihak yang salah.
- FIFO, stok tidak negatif, idempotensi, diskon dan margin negatif.
- Retur, pengembalian kas, penolakan retur berlebih, pembulatan retur berulang,
  serta reversal dan pencatatan ulang retur.
- Contoh wajib: beli 100 kg × Rp5.000, jual 70 kg × Rp7.000, buang 30 kg:
  **omzet Rp490.000, HPP Rp350.000, kerugian Rp150.000, rugi Rp10.000**.
  Hak petani tetap Rp500.000.
- Reject berbayar/tidak berbayar, penurunan nilai, asal batch pada laporan
  kerugian, serta saldo persediaan terhadap ledger.
- Filter jurnal per grade pada satu nota dengan banyak grade.
- Ladang: kapitalisasi biaya, panen internal, HPP dan kerugian menurut asal
  batch, biaya per kg, kontribusi usaha tanpa utang petani.
- Gaji, kasbon dan potongan karyawan, pembayaran susulan tanpa beban kedua.
- Kas dan transfer antar rekening, saldo tidak cukup, jurnal seimbang.
- Tutup buku berulang, pemulihan periode kosong, draft tetap tersimpan,
  pemindahan draft ke tanggal terbuka, periode terkunci, reversal berjejak,
  saldo kas fisik yang berbeda ditandai untuk pemeriksaan.
- Login/peran/nonaktif, master nonaktif, lampiran privat dan tipe unggahan,
  halaman buku besar keempat jenis pihak.
- Filter bulan saat tanggal sistem 31, filter tahun, batas nominal database,
  ekspor dan pembacaan ulang nilai Excel.

## Tahap implementasi

| Tahap | File utama | Verifikasi |
|---|---|---|
| 1. Fondasi dan UI | AuthController, DocumentPolicy, config/warehouse.php, tokens.css, components/layout.blade.php, MasterController | Login, peran, master, halaman dan 4 lebar layar |
| 2. Pembelian/sortir | Livewire/TransactionForm, Services/Warehouse, Models/Document/WeighingEntry | Timbang, grade, harga, potongan, stok, draft/final |
| 3. Penjualan/keuangan | Services/Ledger, Warehouse, journal_entries/journal_lines/payment_allocations | Piutang, cicilan, kasbon/pupuk, kas dan jurnal |
| 4. Stok/kerugian | InventoryLot/InventoryMovement, Reports::stock/losses | FIFO, retur, kerugian, penurunan nilai dan rekonsiliasi |
| 5. Operasional | farms/crop_cycles, payroll/farm_expense/harvest documents, Reports::farms | Biaya dan hasil ladang, gaji dan pembayaran |
| 6. Laporan/tutup buku | Services/Reports/Closing, ReportController, routes/console.php | Filter, ekspor, koreksi, recovery dan pemeriksaan kas |
| 7. Finishing | print/*, service-worker.js, manifest, Services/Backup, dev.ps1, docs/* | Print HTML, PWA, backup/restore, launcher dan dokumentasi |

## Migration pada database operasional lokal

- `2025_01_01_000001_prepare_legacy_dependencies`: membuat prasyarat lama hanya
  bila belum ada; tidak menghapus tabel yang ada.
- Migration lama barang masuk/detail yang masih pending diselesaikan dengan
  penjagaan `hasTable` agar tabel yang sudah ada tetap aman.
- `2026_11_11_000001_create_warehouse_system`: tabel master, transaksi, timbang,
  stok, alokasi pembayaran, jurnal, tutup buku, audit dan pengaturan; menambah
  peran/status aktif pengguna.
- `2026_11_11_000002_add_grade_to_journal_lines`: dimensi grade untuk filter
  laporan keuangan yang akurat pada nota beberapa grade.
- Seeder hanya mengisi kategori biaya. Tidak membuat akun/password bawaan
  ataupun transaksi contoh pada database operasional.

Backup sebelum upgrade tersimpan pada
`storage/app/backups/pre-laravel13-upgrade.sql` (17.093 byte). Jumlah master
lama sebelum dan setelah upgrade sama: **2 supplier dan 6 harga grade**.
Pada saat verifikasi migrasi, database operasional berisi 0 pengguna dan
0 transaksi baru; pengguna membuat akun pemilik serta saldo awal sendiri.
`.env` dan APP_KEY proyek asli dipertahankan. Data browser ada di database
`gudangandra_preview` terpisah.

## Pratinjau aktual

- [Desktop 1280 px](screenshots/dashboard-1280.png)
- [Tablet 768 px](screenshots/dashboard-768.png)
- [HP 390 px](screenshots/dashboard-390.png)
- [HP 320 px](screenshots/dashboard-320.png)

Gambar memakai data uji dari database preview, termasuk transaksi yang dibuat
melalui browser. Data uji tersebut tidak dimasukkan ke database operasional.

## Batas verifikasi dan kebijakan operasional

- Printer thermal fisik, driver perangkat, pemasangan pada HP fisik, dan
  deployment Ubuntu/HTTPS belum diuji pada perangkat/server pengguna.
- Volume uji paginasi: 1.000 nota. Pengujian beban produksi besar dan backup
  dengan volume lampiran besar belum dilakukan.
- Jadwal tengah malam diuji melalui waktu/tanggal pengujian dan deklarasi
  Laravel Scheduler. Operasional membutuhkan launcher/scheduler tetap berjalan;
  periode yang terlewat dipulihkan saat proses kembali aktif.
- Nota final mengikuti urutan tanggal. Pembetulan tanggal lama melalui reversal
  pada tanggal terbuka; histori penutupan lama tidak diubah.
- Tidak ada adapter timbangan digital, Bluetooth, atau ESC/POS khusus.
  Printer dasar memakai dialog browser. Transaksi membutuhkan jaringan/server.
- Saldo awal lama perlu direkonsiliasi oleh pemilik. Harga per grade merupakan
  biaya grade tersebut; biaya ladang/umum tidak dialokasikan secara diam-diam.
- XLSX menyimpan angka sebagai teks presisi; batas PDF/XLSX 5.000 baris,
  sedangkan CSV dialirkan. Backup memakai APP_KEY yang harus disimpan terpisah.
