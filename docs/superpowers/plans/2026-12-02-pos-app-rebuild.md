# Admin and cashier mobile application rebuild

User explicitly replaces the earlier home/design direction: restore favorite menus, use everyday Indonesian, remove today's stock summary from home, rebuild all feature surfaces, retain business workflows, and expose only Admin and Kasir. Kasir focuses vegetable recording; Admin manages the business. The New Kasikoo Figma file is the requested visual reference. The direct link remains inaccessible; the Figma plugin was offered and is not yet connected. Do not claim unseen pixel fidelity. Continue independent authorized work.

Approach: a green POS application with a compact identity/role header, a personal favorite grid as the main launcher, a plain-language admin money summary, a seven-day sales/profit chart, and recent transactions. Kasir gets the launcher and recording history without finance/master/report controls. Five mobile destinations are Beranda, Masuk, Kirim, Favorit, Menu. Tablet uses working columns; desktop retains a readable sidebar. Use one local Inter type family and one shared control/icon/spacing vocabulary across all existing Blade/Livewire screens. Existing pricing, weights, payroll, farms, stock accounting and draft workflows remain.

Roles and personal favorites are independent backend tasks delegated under dispatching-parallel-agents. Main implementation owns shared shell, home/menu/navigation, typography, copy and all-feature styling. No reset/commit of this shared tree, no business-data seeding. Legacy role values remain compatible; new UI/user choices expose Admin/Kasir only. User preferences need one nullable JSON column, migrated safely after testing.

- [x] Two-role helpers, direct HTTP authorization, legacy compatibility, last-admin protection; RED/GREEN tests.
- [x] Allowed-menu catalog and personal persisted favorites with safe defaults and editable page; RED/GREEN tests.
- [x] New app shell/home/menu and shared visual system; plain language across feature pages.
- [x] Preview migration, rendered phone/tablet inspection, populated forms, permission and favorites browser flows.
- [x] Full suite/build/scoped formatting, final review, durable product/design docs, actual non-destructive preference migration.

No approval pause is needed: the user requests execution and delegates the redesign. An exact Figma match remains contingent on access to that file; no substitute will be represented as that design.

## Continuation after session limit

Recovered the user's final request and partial implementation from the local session on 2 December 2026. The role and favorite implementations pass 53 focused tests (429 assertions). The first full continuation run found six obsolete expectations: the retired crop form redirects to receiving, grade/return labels use simpler language, home no longer includes stock, and the report group now contains all report destinations. Updated those expectations while retaining accounting, input persistence, stock actions and authorization coverage.

Ruling: use this existing plan as the continuation ledger and preserve the shared dirty branch without a new checkout or bulk commit; it contains the interrupted work and earlier unrelated changes.

Ruling: favorites lead the home page as requested; the chart remains expanded and rendered below them on narrow phones rather than being forced into the first viewport. Verify scrolling, painting, data and navigation instead of the superseded first-viewport position.

Figma fidelity remains unverified because the prior session could not access the reference. Do not describe the result as a 100% match.

Final review: independent read-only reviewer found no material authorization or favorites defect. Reclassified its draft-navigation finding as important: a counted return/harvest/expense could not be found using either offered history link. Added a failing HTTP test reproducing this for Admin and Kasir; group unfinished links by permitted transaction type. Reclassified stale help text as an incomplete part of the requested plain-language/two-role change, and aligned it with current menus. No re-review required after the focused regression and final suite.

Ruling: retain the Admin catalog's available advanced operations under the latest all-feature requirement. Exact Figma fidelity and physical-device behavior remain unverified; historical accounting was covered by regression tests rather than re-audited.

## Completion evidence

- Full PHP suite: **436 passed, 1 skipped, 3006 assertions**. The skipped test needs MySQL locking; this suite used SQLite in memory. Log: storage/logs/pos-final-suite.log.
- New unfinished-work regression: failed with purchase/sale links instead of expense/return/harvest, then passed for Admin and Kasir after grouping links by permitted draft type.
- Browser layout and interaction audit: **106 successful checks**, including 14 pages at 320, 390, 430, 768, 1024, 1366 and 1920px. Log: storage/logs/pos-resume-browser2.log.
- Populated receiving/master flow: **68 successful checks**, creating preview-only data and receipt /nota/361. Log: storage/logs/pos-receiving-browser.log.
- Admin/Kasir/favorites browser audit: **18 successful checks**, including reload persistence, empty favorites, account isolation, direct HTTP denials, all four cashier entry pages, and favorites at 320/390/768/1024px. Log: storage/logs/pos-roles-favorites-final.log.
- Visual inspection found global icon sizing collapsed favorite-editor SVG content to zero width inside padding. A browser measurement reproduced the failure; scoped sizing now leaves at least 18px drawable space. Search input borders were also normalized. Final captures in .impeccable/review/pos-app were inspected.
- npm run build passed: app-Mni0edpH.css (189.48 kB, 34.50 kB gzip), app-C93Wu0QG.js (246.86 kB, 86.42 kB gzip), local Inter asset 48.26 kB.
- Scoped Pint checks cover User, FavoriteMenus, MenuCatalog, favorite migration, role/favorite/mobile tests and preview fixture. WarehouseController syntax and git diff --check pass.
- Operating migration was previewed as only `alter table users add favorite_menus json null`, then applied. Verified the column exists and operating counts stayed unchanged: 1 user, 1 document, 0 journal entries. No business seeding, deletion or role rewrite.
- PRODUCT.md and DESIGN.md now document Inter, favorites, Admin/Kasir, navigation and chart order. Guide text follows the new role/menu language.
- No commit, reset or branch-wide cleanup. All earlier shared changes remain in place. No external messages or deployment were performed.

Remaining limits: the requested exact Figma match cannot be verified without reference access; physical devices and printers were not tested. No deferred reviewer findings remain after the draft-link and help-copy fixes.
