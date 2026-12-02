# Keterbacaan halaman stok

Permintaan: rapikan halaman stok pada gambar agar mudah dibaca. Pertahankan identitas hijau/Poppins, fitur pembukuan, nomor panen, serta data yang ada.

Susunan: judul dan tindakan, filter tanggal/sayur/pihak, pencarian dan tombol penerapan/reset, lalu filter tambahan melalui details native. Ringkasan harian menampilkan empat angka sejajar dengan satuan kg dan penekanan sisa gudang. Rumus tersedia melalui details, modal sisa tetap terlihat. Tabel mengikuti ringkasan, batch, lalu riwayat.

Pada ponsel tanggal berdampingan, pilihan sayur/pihak mengisi lebar, ringkasan dua kolom, dan tabel menjadi baris berlabel. Teks sekunder 12px, kontrol 44px, kontrol seluler 16px. Pada desktop tabel tetap rapat dan angka sejajar.

Temuan implementasi: riwayat stok sebelumnya mengabaikan filter. Terapkan grade, pihak, pencarian, jenis dan urutan pada riwayat, pertahankan parameter saat berpindah halaman. Buktikan melalui tes gagal sebelum perbaikan, tes regresi, dan pengujian filter di browser.

Validasi: browser 320/390/768/1440 pada keadaan terisi, kosong, dan filter tambahan; periksa satuan, overflow, penerapan/reset, galat halaman, dan screenshot. Tinjau hasil render secara langsung.

## Hasil

Filter utama dan tambahan, ringkasan bersatuan kg, penekanan sisa, tabel per grade/batch, dan pesan kosong sesuai filter diterapkan. Tes riwayat yang mengikuti filter dan pesan kosong dibuktikan RED→GREEN. Review independen menemukan pesan kosong yang menyesatkan; perbaikan telah diverifikasi tes serta screenshot final, tanpa minor yang ditunda.

Browser: 12 pemeriksaan responsif lulus, penerapan/reset filter lulus, tanpa galat halaman. Bukti berada di `.impeccable/review/stock/verification.json`, `populated-1440.png`, `populated-390.png`, dan `empty-1440.png`. Ringkasan dekat dapat diperiksa pada `summary-populated-1440.png` dan `summary-populated-390.png`.

Pemeriksaan akhir bersama fitur simulasi: 251 tes lulus, 1 tes dilewati, 1.511 assertions; build dan Pint lulus. Halaman berjalan pada `/stok` di situs usaha maupun simulasi.
