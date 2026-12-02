# Aset antarmuka

Font Poppins (Indian Type Foundry) disimpan lokal di `public/fonts/poppins` dengan bobot 400, 500, 600, dan 700. Sumber: Google Fonts, lisensi SIL Open Font License 1.1; salinan lisensi berada di `public/fonts/poppins/OFL.txt`. Vite membundel empat berkas Latin yang digunakan antarmuka agar tampilan tidak bergantung pada layanan font eksternal.

## Gambar katalog sayur

Gambar dibuat dengan **Imagegen bawaan** pada 11 November 2026. Tidak memakai CLI/API key. Aset akhir berada di `public/images/products/*.webp` (480 px, kualitas 86). Total 12 gambar sekitar 250 KB. File ini menjadi daftar prompt akhir dan pemetaan aset.

Template prompt: `Use case: product-mockup. Asset type: square thumbnail for an Indonesian vegetable warehouse POS catalog. Subject: [subject]. Clean photorealistic studio product photograph, very pale warm white background, centered composition with generous margin, soft natural light and gentle shadow, crisp recognizable whole vegetables. No text, logos, labels, borders or watermark.`

| Aset | Subject |
|---|---|
| `tomat.webp` | three fresh ripe red tomatoes, one with green calyx |
| `lalap.webp` | a small bunch of fresh curly green leaf lettuce, Indonesian selada lalap |
| `terong-hijau.webp` | three fresh slender bright green eggplants with green calyxes, Indonesian terong hijau |
| `terong-ungu.webp` | three long slender glossy purple Asian eggplants with green calyxes, Indonesian terong ungu |
| `jagung.webp` | two fresh yellow sweetcorn cobs with partially peeled green husks |
| `buncis.webp` | a small pile of fresh short green French beans, Indonesian buncis |
| `timun.webp` | three small fresh green cucumbers, Indonesian timun |
| `cabai.webp` | a small pile of fresh long curly red chili peppers, Indonesian cabai merah |
| `wortel.webp` | three fresh orange carrots with a little green foliage |
| `kol.webp` | one fresh round light green cabbage, whole |
| `sawi.webp` | two heads of fresh green choy sum mustard greens, Indonesian sawi hijau |

Prompt akhir `kacang-panjang.webp`: `Use case: product-mockup. Square catalog photograph: a neatly arranged long bundle of fresh green yardlong beans, Indonesian kacang panjang, very long thin green pods, visibly much longer than ordinary French beans. Centered on a pale warm white background with generous margin. Clean photorealistic studio vegetable photography, soft natural light, gentle shadow. No text, logo, labels, border, or watermark.`

`sayur.svg` adalah ikon cadangan untuk jenis lain yang belum memiliki foto. Lalap menggunakan contoh selada; pemilik dapat mengganti dengan foto produk sebenarnya. Unggahan tersimpan privat dalam `storage/app/private/product-images`, dibaca melalui rute autentikasi dan ikut dalam backup. Foto bawaan disertakan dalam sumber aplikasi.
