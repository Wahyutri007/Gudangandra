# Home hierarchy and typography refinement

User direction: follow the clarity of the vegetable catalog, fix the typography/arrangement/icons, show the graph, and remove elements that only make the application busy. Keep the green identity and all business processes. Implementation choices are delegated by the ongoing request.

Approach: refine the existing app shell and home instead of replacing the Livewire application. A smaller toolbar/title/action group leads to compact finances and an always-visible seven-day chart. Daily stock, actionable balances, recent records and the existing vegetable catalog follow. Remove the duplicate master shortcut strip and decorative calendar/account icons from home. The same local font uses regular, semibold and bold weights throughout; inputs keep 16px touch text. Chart text inherits that font and uses the current app palette.

No migrations, new data, or changes to pricing, accounting, farm periods, payroll, or permissions. Actual chart values continue to come from Reports. Necessary reminders and all destinations remain reachable.

- [x] Reproduce the hidden chart with a focused test.
- [x] Simplify home structure, type, spacing and nonessential icons.
- [x] Match chart typography/palette; retain true data and signed profit.
- [x] Build and inspect phone/tablet/desktop renders plus chart after navigation.
- [x] Run relevant tests, update DESIGN.md and record final evidence.

Scope is a focused refinement of the existing world; no new imagery or independent visual direction is needed. Previous Figma access remains unavailable.

## Result and verification

Complete. The home chart is no longer behind a disclosure or recent-record list. The white 56px phone toolbar shows the date once; 48px transaction actions lead into compact finances and the chart. Tablet columns pair finances/chart with stock and follow-up tasks. Duplicate master shortcuts, the home account shortcut, decorative calendar/brand/chevron icons and repeated customer balance were removed. Destinations remain available through Menu. Follow-up tasks render only when there is something to act on. The vegetable catalog remains available below recent records.

The shared local font now uses regular/semibold/bold instead of heavy weight variations, with a 14px base, 16px section headings/inputs, and a 20px phone home title. Chart axes and legend use 12px Manrope. Chart.js previously fell back to Helvetica for axes even though the app used Manrope; chart defaults now read the body font and colors. Straight graph segments avoid introducing curve overshoot between recorded values. Data still comes from the existing seven Reports summaries, including negative profit.

- RED: the new feature test reproduced the chart being hidden in a closed disclosure (storage/logs/home-simplification-red.log). GREEN: MobileApplicationTest has 3 passing tests/27 assertions, also rerun after the final markup fix. Warehouse-role finance/chart visibility remains restricted.
- Browser RED also reproduced the date being hidden by a later phone rule. Final shared-shell rule restores the home date.
- The first broad browser pass caught an intrinsic-width overflow from the screen-reader chart table on 320/390px. Moving the table into a clipped, visually hidden div preserves its accessible values and contains its width.
- Final browser pass: **106 successful checks**, 14 routes at seven widths (320, 390, 430, 768, 1024, 1366, 1920), plus iPhone/Pixel emulation and interaction checks. Chart checks prove visible placement, painted content, seven points, the actual Manrope canvas font, and recreation after Livewire navigation. Log: storage/logs/home-simplification-browser-final2.log. layout-findings.json is empty.
- Full suite: **385 passed, 1 skipped, 2593 assertions**, 67.79s. Log: storage/logs/home-simplification-final-suite.log.
- npm run build passed: app-D5XnoFTA.css 183.64 kB (33.64 kB gzip), app-1nRdViO-.js 246.79 kB (86.40 kB gzip). JS syntax, scoped Pint and git diff --check pass; existing CRLF notices do not report whitespace defects.
- Manually inspected home 390/768, chart tooltip after navigation, receiving, vegetable catalog, stock and Menu captures. Final screenshots are in .impeccable/review/app-redesign. All figures shown there are from the QA preview database. Main business data was not modified.

Final refinement review: ready within this scope. The graph is findable, type hierarchy is restrained, useful master/transaction controls remain, and removed decoration does not remove a business action. PRODUCT.md and DESIGN.md record the final direction. No new shipping raster, library, migration, business-service change or commit was introduced. Device checks use browser emulation rather than physical hardware.
