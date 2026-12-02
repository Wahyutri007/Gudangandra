# Payment validation implementation plan

> **For agentic workers:** Execute inline with `executing-plans`; use failing regression tests before changing behavior.

**Goal:** Help users correct payment amounts and accounts before reaching the final review.

**Architecture:** Extend the existing `EasyEntry` validation and reuse `Ledger::balance`. The warehouse service retains its atomic final checks.

**Tech Stack:** Laravel 13, Livewire 4, BCMath, PHPUnit/Pest.

**Spec:** `docs/IMPLEMENTATION.md`, financial policies 14–15, and the existing guided workflow in `README.md`.

## Global constraints

- Preserve business data, existing credentials, and legacy archives.
- Use SQLite in-memory and dedicated preview/test databases for verification.
- Add no dependencies, migrations, or new application layers.

## Review focus

- Cash must belong to the selected account and be available on the transaction date.
- Incoming payments must work when the receiving account has zero balance.
- Loan deductions must reduce the cash required for a purchase.
- Returning to an earlier date must update the suggested farmer repayment and displayed debt.
- Saving must revalidate cash if another transaction consumed it after review.

## Task 1: Validate outgoing cash before review

Files: `app/Livewire/EasyEntry.php`, `tests/Feature/EasyWorkflowTest.php`.

- [x] Add regression tests for purchases, expenses, advances, farmer payments, and a balance change after review.
- [x] Run the focused tests and confirm they fail because insufficient cash reaches review.
- [x] Extend `validateCash` to accept the outgoing amount; check the selected account through the transaction date.
- [x] Run focused workflow tests and confirm success, including existing incoming-payment tests.

## Task 2: Keep farmer repayment consistent with its date

Files: `app/Livewire/EasyEntry.php`, `tests/Feature/EasyWorkflowTest.php`.

- [x] Add a test with farmer opening debt on two dates and change the repayment date.
- [x] Confirm that the suggested amount and displayed debt incorrectly include the later entry.
- [x] Apply the transaction date to the existing repayment, deduction, and displayed-debt queries.
- [x] Run the regression and full SQLite suite; build assets and check browser workflows.

## Verification and handoff

- [x] Review the changed code and tests.
- [x] Record current results in `docs/VERIFICATION.md` and clarify payment behavior in `docs/PANDUAN.md`.
- [x] Report software verification separately from physical printer/phone and production deployment checks.

Final verification: SQLite 83 passed / 1 MySQL-only skip (454 assertions);
MySQL 84 passed (464 assertions); Vite build passed. Browser: 68 responsive page
checks, 20 wizard checks, 3 payment checks in the full workflow, and 4 additional
outgoing-payment checks without saving transactions. Separate code review found
no Critical/Important blockers. Full MySQL testing also exposed and verified a
test-isolation correction in `ConcurrencyTest::tearDown()`; it resets Laravel's
migration marker after the concurrency fixture rebuild.

Historical previews retain their dated amounts. One reviewer suggested also limiting them to the current balance after later spending. That would mix dates; `Warehouse::submit` already rejects final dates before the latest finalized entry. The chronological finalization rule remains authoritative, so an older preview may still be rejected when finalized out of order.

An additional isolated MySQL run used `gudangandra_payment_qa` and `TEST_TOKEN=payment_mysql`: 84 passed, 464 assertions. SQLite with `TEST_TOKEN=payment_sqlite`: 83 passed, 1 MySQL-only skip, 454 assertions. Distinct tokens isolate `Storage::fake` so concurrent sessions cannot delete each other's backup test archives. Other-session changes were retained throughout.
