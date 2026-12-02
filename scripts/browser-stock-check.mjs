import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012';
if (!/^http:\/\/127\.0\.0\.1:801[12]$/.test(base)) throw Error('Use the isolated preview server.');
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-stock-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const stockPath = `${base}/stok?from=${fixture.date}&to=${fixture.date}&q=${encodeURIComponent(fixture.name)}`;
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
page.on('dialog', dialog => dialog.accept());
const row = page.locator(`[data-stock-grade="${fixture.grade}"]`);

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);
    await expect(page.getByRole('heading', { name: 'Sisa gudang hari ini', exact: true })).toBeVisible();
    fs.mkdirSync('docs/screenshots', { recursive: true });
    let responsiveChecks = 0;
    for (const width of [320, 390, 768, 1280]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(stockPath);
        await expect(row.locator('[data-label="Sisa gudang"]')).toHaveText('30,000 kg');
        await expect(row.locator('[data-label="Masuk"]')).toHaveText('100,000 kg');
        await expect(row.locator('[data-label="Terjual"]')).toHaveText('70,000 kg');
        await page.locator('.stock-day').screenshot({ path: `docs/screenshots/stock-day-${width}.png` });
        const layout = await page.evaluate(() => ({
            width: innerWidth, scroll: document.documentElement.scrollWidth,
            overflowing: [...document.querySelectorAll('body *')].filter(element => element.getBoundingClientRect().right > innerWidth + 1)
                .slice(0, 12).map(element => ({ tag: element.tagName, class: element.className, right: element.getBoundingClientRect().right, overflow: getComputedStyle(element).overflowX, parent: element.parentElement.className })),
        }));
        expect(layout.scroll, JSON.stringify(layout)).toBeLessThanOrEqual(layout.width + 1);
        responsiveChecks++;
    }

    await page.setViewportSize({ width: 390, height: 1000 });
    await row.getByRole('link', { name: /^Jual sisa/ }).click();
    await page.getByPlaceholder('Ketik nama supplier atau pembeli').fill(fixture.customer);
    await page.getByRole('button', { name: fixture.customer, exact: true }).click();
    await expect(page.getByRole('textbox', { name: `Berat ${fixture.name}`, exact: true })).toHaveValue('30.000');
    await page.getByRole('textbox', { name: `Berat ${fixture.name}`, exact: true }).fill('20');
    await page.getByRole('button', { name: 'Simpan pengiriman', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan:');

    await page.goto(stockPath);
    await expect(row.locator('[data-label="Sisa gudang"]')).toHaveText('10,000 kg');
    await row.getByRole('link', { name: /^Catat rugi/ }).click();
    await expect(page.getByLabel('Berat (kg)', { exact: true })).toHaveValue('10.000');
    await expect(page.getByRole('combobox', { name: 'Sayur / grade', exact: true })).toHaveValue(String(fixture.grade));
    await expect(page.getByText('Modal stok dihitung otomatis', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Simpan transaksi', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Alasan kerugian/opname wajib diisi.');
    await page.getByLabel('Catatan / alasan transaksi', { exact: true }).fill('Sisa tidak laku dan sudah busuk; khusus pengujian browser.');
    await page.getByRole('button', { name: 'Simpan transaksi', exact: true }).click();
    await page.waitForURL(/\/nota\/\d+$/);
    await page.goto(stockPath);
    await expect(row.locator('[data-label="Sisa gudang"]')).toHaveText('0,000 kg');
    await expect(row.locator('[data-label="Rugi"]')).toHaveText('10,000 kg');
    await expect(row.locator('[data-label="Terjual"]')).toHaveText('90,000 kg');

    const final = JSON.parse(execFileSync('php', ['scripts/seed-stock-browser.php', 'verify', String(fixture.purchase)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(final.remaining_quantity).toBe('0.000');
    expect(final.loss_value).toBe('50000.00');
    expect(final.farmer_due).toBe('500000.00');
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ ok: true, responsiveChecks, received: '100 kg', sold: '70 + 20 kg', lost: '10 kg', lossValue: final.loss_value, farmerDue: final.farmer_due, consoleErrors: errors.length }, null, 2));
} finally {
    await browser.close();
}
