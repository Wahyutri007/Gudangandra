# Mobile and tablet application redesign

> Implement inline with executing-plans. Preserve the shared working tree and unrelated changes; no mass commit.

Goal: Replace the rejected administrative mobile layout with a coherent green application for daily warehouse work on phones and tablets.

Architecture: Keep Laravel/Livewire and all business services. Replace the adaptive-workspace layer with one app-shell stylesheet. Recompose the shared shell, home and menu, then style the existing transaction, master, stock and report components consistently. No database change or business-data seeding.

User constraints: green theme; business processes remain; receiving uses date, farmer, vegetable and grade weights; central prices persist; no harvest-number inputs; existing payroll allocation, farm periods, accounting, permissions and drafts remain intact. User explicitly requests execution and delegates design choices. Figma reference returned HTTP 403 through both web and browser, so no claim of reproducing its unseen contents.

Approach: A native-style web application with a green home header, flat grouped lists, one touch control system, bottom navigation on mobile/tablet, and a contextual save dock on entry forms. CSS-only restyling would retain the rejected home hierarchy; a frontend rewrite would risk Livewire state and accounting. Shared Blade recomposition plus a replacement adaptive layer provides the required change with existing behavior.

## Direction contract

THESIS: Daily work starts with receiving or dispatching, with finances and physical stock clearly separated. Prioritize touch and reading over desktop density.

OWN-WORLD: Manrope hosted locally, forest green #187a50, green-tinted neutral canvas, white 16px-radius surfaces, 48px fields, 44px minimum actions, outlined 20–24px SVG icons. One shared vocabulary for fields, lists, tabs and sheets.

STORY: Identify today's work, start a transaction, select a person and vegetables, enter weights, then save. Secondary setup and unfinished reminders follow the primary work area.

FIRST VIEWPORT: Branded green header; clear date and day title; paired receiving/dispatch buttons; grouped financial summary and daily stock. Bottom navigation remains separated from content by safe-area padding. Entry forms use one save dock instead of navigation. Tablet uses deliberate two-column regions, never a scaled desktop sidebar.

FORM: Code-led operating application; seed: none (pinned), user asks "full ... tampilan aplikasi mobiel ... tablet", "tema nya tetap hijau", "proses bisnis nya tetap sama". The inaccessible Figma link is inspiration only.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance.

## Work and verification

- [x] Shell and home: replace header, navigation, home hierarchy and reminders. Verify real amounts, permissions, current navigation semantics and drawer interaction.
- [x] Shared styles: local Manrope, green palette, fields/buttons/tabs/lists, deliberate mobile tables, tablet working columns. Remove adaptive-workspace import rather than stacking another version over it.
- [x] Entry workspace: person/date, vegetable picker, grouped grade rows, sales price, payment and dock; retain Livewire wire models/actions and error focus. Test A/B save, draft resume, validation, gross/net and date.
- [x] Masters, menu, stock and reports: consistent list/section hierarchy, touch controls and filters; all existing links remain reachable.
- [x] Browser: 320, 375/390, 430, 768, 1024, 1366, 1920; check fonts, real text, overflow, control size, drawer, sheet, validation, populated/empty states and footer clearance. Capture viewport screenshots and inspect them.
- [x] Build, full test suite, scoped PHP lint/format, manual final review, update PRODUCT.md and replace DESIGN.md with the shipped system.

Review focus: long product/farmer names; large amounts; open keyboard and save dock; modal scrolling; tablet portrait and landscape; draft and active tab state after navigation; warehouse role visibility.

Progress: complete. Existing business database stays untouched; browser writes only gudangandra_preview. No migrations, business-service changes or data seeding were needed for this redesign.

## Shipped changes

The shared app shell now uses local Manrope, a green home header, a full-label drawer below 1200px, and bottom navigation with one current-page marker. Entry pages replace that navigation with one compact save dock. Home separates financial amounts from physical stock and moves setup/draft reminders after the primary work. Tablet layouts use deliberate columns.

Farmer records expose name, balances and main actions; a native details control contains secondary actions. Stock filters open on demand so daily quantities appear first. Forms, central price sheets, menus, reports, farm actions and login share the same spacing, typography and touch controls. Existing routes, wire actions, permissions and accounting remain in place.

Rendered inspection exposed two inherited layout rules: selected farmers changed the date to a narrow column and hid its caption, and the old home grid made payment content overflow on narrow phones. Both are overridden in app-shell.css and covered by browser checks. Large financial amounts use container-relative sizing; supporting text and action colors were adjusted to exceed 4.5:1 against white.

## Verification evidence

- New MobileApplicationTest was observed failing before implementation, then passed with 23 assertions. It checks navigation semantics, primary dashboard actions/data and warehouse-role visibility.
- Full PHP suite: **384 passed, 1 skipped, 2589 assertions**. Log: storage/logs/mobile-app-final-suite.log. Existing draft, pricing, weight, farm and accounting tests remain included.
- npm run build passed. Final CSS asset: app-DPYqnmnl.css, 185.11 kB (33.97 kB gzip); local Manrope font 24.53 kB. No public/hot file was introduced.
- Browser redesign audit: **105 successful checks**, including 14 pages at seven widths (320, 390, 430, 768, 1024, 1366, 1920), plus drawer/inert/Escape, validation, sheet, stock queries, farmer actions, login and iPhone/Pixel emulation. Log: storage/logs/mobile-app-browser-final2.log.
- Receiving/master audit: **68 successful checks**, including preview-only farmer/product creation, central A/B prices, date caption after selecting a farmer, 10 kg A + 5 kg B = Rp70,000, final save and receipt. Log: storage/logs/mobile-app-receiving-final.log. Preview receipt: /nota/360.
- A subsequent focused interaction run passed **7 checks**, including explicit focus return to the drawer opener. Log: storage/logs/mobile-app-focus-check.log. The script now stores focused results separately from full layout results.
- Viewport captures were inspected in .impeccable/review/app-redesign and .impeccable/review/mobile-masters. Checks cover browser/device emulation; a physical-device keyboard was not exercised.
- PRODUCT.md and DESIGN.md now describe the shipped system. Manrope provenance/license is recorded in DESIGN.md and public/fonts/manrope/OFL.txt. Existing vegetable imagery is reused; no new shipping raster was generated.

## Final review

Independent read-only frontend review returned **ship**, persistence pass, fidelity faithful and no material findings. It confirmed the home hierarchy and data/permission gates, drawer focus, selected-person date, save dock, filter query preservation, farmer actions and login. Figma fidelity was not assessed because the supplied file returned HTTP 403. Business services were preserved and covered by the suite rather than re-audited in this frontend review.

No commit or branch-wide cleanup was performed because this shared working tree contains substantial earlier authorized work.
