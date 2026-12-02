import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012';
if (base !== 'http://127.0.0.1:8012') throw Error('Daily price QA requires the isolated preview server on port 8012.');
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-daily-price-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
await page.routeWebSocket(/127\.0\.0\.1:5173/, socket => socket.close());
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('docs/screenshots', { recursive: true });
const boardUrl = `${base}/master/prices?q=${fixture.suffix}`;
const buy = (name, grade) => page.getByRole('textbox', { name: `Harga beli ${name} ${grade}`, exact: true });
const sell = (name, grade) => page.getByRole('textbox', { name: `Harga jual ${name} ${grade}`, exact: true });
async function noOverflow() {
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(await page.evaluate(() => innerWidth + 1));
}

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);
    let responsiveChecks = 0;
    for (const width of [320, 390, 768, 1280]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(boardUrl);
        await expect(sell(fixture.tomato, 'Utama')).toHaveValue('7000.00');
        await expect(buy(fixture.tomato, 'Kedua')).toBeVisible();
        await expect(sell(fixture.cabbage, 'Utama')).toBeVisible();
        await expect(sell(fixture.tomato, 'Nonaktif')).toHaveCount(0);
        await expect(page.locator('[wire\\:model="customerId"]')).toHaveCount(0);
        await noOverflow();
        await page.screenshot({ path: `docs/screenshots/daily-price-board-${width}.png`, fullPage: true });
        responsiveChecks++;
    }
    await sell(fixture.tomato, 'Kedua').fill('6000');
    await buy(fixture.tomato, 'Kedua').fill('4000');
    await page.getByRole('searchbox', { name: 'Cari sayur atau kualitas', exact: true }).fill(fixture.cabbage);
    await expect(sell(fixture.tomato, 'Kedua')).toHaveCount(0);
    await sell(fixture.cabbage, 'Utama').fill('3000');
    await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Harga harian tersimpan');
    await page.goto(boardUrl);
    await expect(sell(fixture.tomato, 'Kedua')).toHaveValue('6000.00');
    await expect(buy(fixture.tomato, 'Kedua')).toHaveValue('4000.00');
    await expect(sell(fixture.cabbage, 'Utama')).toHaveValue('3000.00');

    await page.goto(`${base}/transaksi/sale/baru`);
    await page.getByRole('searchbox', { name: 'Cari nama', exact: true }).fill(fixture.customer);
    await page.getByRole('button', { name: fixture.customer, exact: true }).click();
    await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill(fixture.tomato);
    await page.getByRole('button', { name: `Pilih ${fixture.tomato}`, exact: true }).click();
    await page.getByRole('combobox', { name: `Kualitas ${fixture.tomato}`, exact: true }).selectOption(String(fixture.main));
    const price = page.getByRole('textbox', { name: `Harga ${fixture.tomato}`, exact: true });
    await expect(price).toHaveValue('7000.00');
    await page.getByRole('textbox', { name: `Berat ${fixture.tomato}`, exact: true }).fill('2');
    await expect(price).toBeEditable();
    await price.fill('6800');
    await page.getByRole('button', { name: 'Harga jual hari ini', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Harga jual hari ini' });
    await expect(dialog).toBeVisible();
    await dialog.getByRole('textbox', { name: `Harga jual ${fixture.tomato} Utama`, exact: true }).fill('7500');
    await dialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click();
    await expect(dialog).not.toBeVisible();
    await expect(price).toHaveValue('6800');
    await page.getByRole('button', { name: /^Simpan pengiriman/ }).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
    await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill(fixture.tomato);
    await page.getByRole('button', { name: `Pilih ${fixture.tomato}`, exact: true }).click();
    await page.getByRole('combobox', { name: `Kualitas ${fixture.tomato}`, exact: true }).selectOption(String(fixture.main));
    await expect(price).toHaveValue('7500.00');
    await page.goto(boardUrl);
    await sell(fixture.tomato, 'Utama').fill('8000');
    await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Harga harian tersimpan');
    const posted = JSON.parse(execFileSync('php', ['scripts/seed-daily-price-browser.php', 'verify', String(fixture.customerId)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(posted).toEqual({ total: '13600.00', price: '6800.00', customerRules: 1 });
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ ok: true, responsiveChecks, bulkSaveAcrossSearch: true, generalDefaultDespiteLegacyRule: true, specialPricePreserved: true, nextSaleUsesDailyPrice: true, postedSnapshot: posted, consoleErrors: 0 }, null, 2));
} finally {
    await browser.close();
}
