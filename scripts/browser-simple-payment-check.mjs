import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012';
if (base !== 'http://127.0.0.1:8012') throw Error('Use the dedicated preview server on port 8012.');
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-simple-payment-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('docs/screenshots', { recursive: true });
let responsiveChecks = 0;
const expectedPayments = [];

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);
    for (const width of [390, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        for (const type of ['purchase', 'sale']) {
            const party = type === 'purchase' ? fixture.farmer : fixture.customer;
            const amountLabel = type === 'purchase' ? 'Uang dibayar (Rp)' : 'Uang diterima (Rp)';
            const total = type === 'purchase' ? 10000 : 14000;
            await page.goto(`${base}/transaksi/${type}/baru?party=${party}&product=${fixture.product}`);
            await page.getByRole('textbox', { name: `Berat ${fixture.name}`, exact: true }).fill('2');
            const payment = page.getByRole('combobox', { name: 'Pembayaran', exact: true });
            await expect(payment.locator('option')).toHaveText(['Bayar nanti', 'Bayar sebagian', 'Lunas']);
            for (const choice of ['later', 'part', 'now']) {
                await payment.selectOption(choice);
                await expect(page.getByLabel('Janji pembayaran', { exact: true })).toHaveCount(0);
                await expect(page.getByLabel('Tanggal janji bayar', { exact: true })).toHaveCount(0);
                if (choice === 'part') {
                    await page.getByLabel(amountLabel, { exact: true }).fill('3000');
                } else {
                    await expect(page.getByLabel(amountLabel, { exact: true })).toHaveCount(0);
                }
                await expect(page.getByRole('combobox', { name: 'Uang dari', exact: true })).toHaveCount(0);
                await expect(page.getByRole('combobox', { name: 'Uang masuk ke', exact: true })).toHaveCount(0);
                const paid = choice === 'now' ? total : choice === 'part' ? 3000 : 0;
                await expect(page.locator('.quick-balance')).toContainText((total - paid).toLocaleString('id-ID') + ',00');
                expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
                if (choice === 'part' && type === 'sale') {
                    await page.locator('.quick-settlement').scrollIntoViewIfNeeded();
                    await page.screenshot({ path: `docs/screenshots/simple-payment-${width}.png` });
                }
                responsiveChecks++;
                if (width === 1280) {
                    await page.getByRole('button', { name: type === 'purchase' ? /^Simpan sayur masuk/ : /^Simpan pengiriman/ }).click();
                    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
                    await expect(payment).toHaveValue('later');
                    expectedPayments.push({ type, choice, paid: `${paid}.00`, plan: null, due: null, cashAccount: Number(fixture.cash) });
                    if (choice !== 'now') {
                        await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill(fixture.name);
                        await page.getByRole('button', { name: `Pilih ${fixture.name}`, exact: true }).click();
                        await page.getByRole('textbox', { name: `Berat ${fixture.name}`, exact: true }).fill('2');
                    }
                }
            }
        }
    }
    const result = JSON.parse(execFileSync('php', ['scripts/seed-simple-payment-browser.php', 'verify', String(fixture.cash), String(fixture.farmer), String(fixture.customer)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(result.payments).toEqual(expectedPayments);
    expect(result.cashMovement).toBe('4000.00');
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ ok: true, responsiveChecks, postedTransactions: 6, allSchedulesNull: true, cashSelectedAutomatically: true, cashMovement: result.cashMovement, consoleErrors: 0 }, null, 2));
} finally {
    await browser.close();
}
