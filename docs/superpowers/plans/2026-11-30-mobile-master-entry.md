# Mobile Master and Entry Implementation Plan

> **For agentic workers:** implement focused tasks with tests, using the existing workspace and preserving all current uncommitted work.

**Goal:** Make mobile receiving use farmer/product masters, grade quantities, automatic persistent prices, and transaction dates.

**Architecture:** Reuse Laravel 13, Livewire 4, Blade and the current ledger/inventory services. Keep master tables and append-only price history. No data migrations or replacement of business data.

**Spec:** `docs/superpowers/specs/2026-11-30-mobile-master-entry-design.md`

## Global constraints

- User confirmed latest price remains active until changed.
- No editable price or harvest-number field in farmer receiving.
- Existing desktop, authorization, draft, FIFO and historical transactions remain valid.
- Test databases only: SQLite :memory: or dedicated preview connection. Never migrate/reset the business database.
- Work in the active checkout because the app and all existing uncommitted application files are here; do not reset/stash/commit other work.

## Tasks and ownership

- [ ] Pricing: change `Warehouse::price()` to resolve the latest effective date <= transaction date, newest id on ties; adapt `DailyPrices`, `DailyPriceSettings` and price editor to inherited values with optimistic concurrency; update affected pricing tests. Pricing code/views/tests owned by pricing implementer.
- [ ] Receiving: change `QuickEntry` and its view to quantity/grade rows, add rows/grades, automatic shared prices and no harvest fields for purchases. Retain useful net/gross weight support. Write focused Livewire regression tests and adapt tests with intentionally changed UI expectations. Receiving component/view/tests owned by receiving implementer.
- [ ] Mobile UI/master access: make masters visible on Menu/navigation, refine master layouts and shared mobile typography/cards/controls; remove active daily-price decision popup. UI implementer owns shared layouts, navigation, master/menu views and CSS; no edits to price or receiving views/classes.
- [ ] Integration: inspect master create/update validations and field labels, ensure dates are used and no farmer receipt still asks harvest number; update product constraints/documentation, resolve regression failures, build assets, inspect all primary mobile routes, capture screenshots and review the combined result.

## Review focus

- Missing price remains missing and blocks finalization clearly; explicit zero keeps its existing meaning.
- Editing one grade does not overwrite other inherited or concurrently changed prices.
- Selected farmer, date and entered weights survive adding/removing lines and updating prices.
- Historical final receipts retain amounts and dates after global price updates.
- Small screens retain readable totals, reachable controls and a single unobstructed action bar.

## Verification commands

`php artisan test --compact` (SQLite in-memory through phpunit.xml); `node --test scripts/test-service-worker.mjs`; `npm run build`; focused Pint; browser checks against isolated preview server on 8013 and HTTPS static assets through the existing ngrok tunnel.
