---
name: Gudang Andra
description: Green mobile and tablet application for vegetable recording and business administration.
colors:
  primary: "#187a50"
  primary-hover: "#10603d"
  primary-soft: "#eaf5ee"
  canvas: "#f5f7f8"
  surface: "#ffffff"
  text: "#172b24"
  muted: "#60716b"
  border: "#e2eae5"
typography:
  family: "Inter, Segoe UI, sans-serif"
  body: "14px / 1.55 / 400"
  title: "20-22px / 1.25 / 600"
  section: "16px / 1.4 / 600"
  field: "16px / 1.4 / 400"
  label: "13px / 1.5 / 600"
rounded:
  control: "12px"
  panel: "16px"
---

# Gudang Andra application design

The latest design replaces the earlier Manrope home. It prioritizes personal favorite menus, simple Indonesian, and two visible roles: Admin and Kasir. This is an operating application for recording vegetables, weights and payments on phones and tablets. Preserve business workflows, date rules, accounting, prices and drafts.

The requested New Kasikoo Figma file was inaccessible to the implementation session. This green POS direction follows the stated requirements; exact visual fidelity is unverified and must not be claimed.

## Typography and assets

Inter is local: public/fonts/inter/inter-latin.woff2 (48,256 bytes), declared weights 400-700, swap loading. Its bundled SIL Open Font License identifies The Inter Project Authors and https://github.com/rsms/inter. Previous font assets remain for older uses; app shell and charts use Inter.

Use regular, medium and semibold weights. Body is 14px; touch fields are 16px/48px. Section headings are 16px, page titles 20-22px, supporting copy 12-13px, navigation labels 11px inside large touch targets. Amounts use tabular numbers and wrap. Use the colors above, pale green text on green surfaces, 12px controls, 16px panels, thin separators and authored outline SVG icons. Existing vegetable photographs are reused; no new raster illustration was generated.

## Shell and navigation

At 1200px and above retain the desktop sidebar. Below that use a full-label drawer with scrim, inert closed navigation, inert main content while open, Escape dismissal and focus return. Touch toolbar height is 60px. Home has a green toolbar and Admin/Kasir account link. Its date appears in the introduction.

Bottom destinations: Beranda, Masuk, Kirim, Favorit, Menu. Exactly one destination has aria-current. Entry forms replace navigation with a save dock containing total, temporary save and final save. Keep fields clear of the dock and device safe areas.

## Home and favorites

Home starts with Hari ini, date and account name, then the personal favorite grid (four columns on phones). Ubah opens the editor. Stars add/remove favorites, save immediately and announce success. Choices belong to the current user, are filtered by current permissions, and an explicitly empty list stays empty. The empty home offers Pilih menu. Editor search filters grouped choices; stars are at least 44px. Padded SVG icons must retain at least 18px of drawable space.

Admin defaults: Sayur masuk, Kirim sayur, Data petani, Data sayur, Harga sayur, Laporan, Data ladang, Catat gaji. Kasir defaults: Sayur masuk, Kirim sayur, Sayur kembali, Catat panen.

Admin home shows Uang tersedia (cash and bank funds), today's sales/purchases and Pembeli belum bayar. The expanded seven-day Penjualan dan keuntungan chart uses real ledger data, signed profit, straight lines and an accessible data table. It follows favorites and money on phones, so it may be below the first viewport. Tablet and desktop use deliberate two-column layouts. Do not fabricate values or trends.

Kasir sees recording shortcuts and recent permitted transactions, without financial summary/chart. Today's stock is absent from home; Stok sayur is reachable through Menu and can be favorited. Unfinished work links to the actual permitted transaction types.

## Feature pages and roles

Menu groups recording, payments, business data, reports, settings and help, filtered by account access. Search matches menu names. All pages share Inter, green actions, touch controls and spacing. Receiving retains date/person, vegetables, quality/weight, central prices, payment and save. New receiving uses dates rather than harvest numbers; selected people keep a readable date field. Admin can adjust sales prices; Kasir uses Admin prices. Gross/net, draft resume, error focus and accounting remain.

Farmer directories retain main actions with secondary actions in a disclosure. Stock filters expand on demand and retain their query. Reports, farm periods, payroll allocations, predictions, closing and print retain existing flows. Price editing is a bottom sheet on phones and centered dialog on larger screens. Login uses the same local font and green identity.

Only Admin/Kasir appear in new account choices. Legacy owner/finance values map to Admin, warehouse to Kasir. Backend HTTP/Livewire authorization protects the same boundaries. The last active Admin cannot be disabled or demoted. Nullable JSON users.favorite_menus stores choices: null means defaults, [] means intentionally empty.

## Verification and continuation

Ledger: docs/superpowers/plans/2026-12-02-pos-app-rebuild.md. Browser writes only gudangandra_preview; captures are in .impeccable/review/app-redesign, .impeccable/review/pos-app and .impeccable/review/mobile-masters. Validate phone/tablet layouts plus desktop, permissions, persistence and populated transactions. Physical-device keyboards and exact Figma fidelity remain unverified.