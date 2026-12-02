import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-stock-browser.php'], {
    env: { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '', APP_CONFIG_CACHE: 'storage/framework/stock-browser-config.php' }, encoding: 'utf8',
}));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const dir = '.impeccable/review/stock';
fs.mkdirSync(dir, { recursive: true });
let checks = 0;
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const state of ['populated', 'advanced', 'empty']) {
            const query = new URLSearchParams({ from: fixture.date, to: fixture.date, q: state === 'empty' ? 'Tidak-ditemukan-qa' : fixture.name });
            await page.goto(base + '/stok?' + query);
            await page.evaluate(() => document.fonts.ready);
            await expect(page.getByRole('heading', { name: 'Perbandingan sayur harian', exact: true })).toBeVisible();
            if (state === 'advanced') await page.locator('.inventory-filter-advanced summary').click();
            if (state === 'empty') await expect(page.getByRole('heading', { name: 'Tidak ada stok yang sesuai filter' })).toBeVisible();
            else {
                await expect(page.locator(`[data-stock-grade="${fixture.grade}"] [data-label="Sisa gudang"]`)).toHaveText('30,000 kg');
                await expect(page.locator('.stock-day-metrics dd').first()).toHaveText('100,000 kg');
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth), `${state} at ${width}`).toBeLessThanOrEqual(width + 1);
            checks++;
            if ([390, 1440].includes(width) && state !== 'advanced') {
                await page.screenshot({ path: `${dir}/${state}-${width}.png`, fullPage: true });
                await page.locator('.stock-day-full').screenshot({ path: `${dir}/summary-${state}-${width}.png` });
            }
        }
    }
    await page.goto(base + '/stok');
    await page.getByLabel('Sayur / grade', { exact: true }).selectOption(String(fixture.grade));
    await page.getByLabel('Dari tanggal', { exact: true }).fill(fixture.date);
    await page.getByLabel('Sampai tanggal', { exact: true }).fill(fixture.date);
    await page.getByLabel('Cari stok', { exact: true }).fill(fixture.name);
    await page.locator('.inventory-filter-advanced summary').click();
    await page.getByLabel('Jenis transaksi', { exact: true }).selectOption('purchase');
    await page.getByRole('button', { name: 'Terapkan filter', exact: true }).click();
    await expect(page.locator('.inventory-filter-advanced')).toHaveAttribute('open', '');
    await expect(page.getByLabel('Jenis transaksi', { exact: true })).toHaveValue('purchase');
    await expect(page.locator('[data-stock-grade]')).toHaveCount(1);
    await expect(page.locator(`[data-stock-grade="${fixture.grade}"] [data-label="Masuk"]`)).toHaveText('100,000 kg');
    await page.getByRole('link', { name: 'Reset', exact: true }).click();
    await expect(page.getByLabel('Sayur / grade', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Cari stok', { exact: true })).toHaveValue('');
    await expect(page.locator('.inventory-filter-advanced')).not.toHaveAttribute('open', '');
    expect(errors).toEqual([]);
    const result = { responsiveChecks: checks, filterSubmission: 'passed', reset: 'passed', pageErrors: errors };
    fs.writeFileSync(dir + '/verification.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
