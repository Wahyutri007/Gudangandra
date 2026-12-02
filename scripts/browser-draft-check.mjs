import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012';
if (base !== 'http://127.0.0.1:8012') throw Error('Use the dedicated preview server on port 8012.');
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-simple-payment-browser.php'], {
    env: { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' }, encoding: 'utf8',
}));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('docs/screenshots', { recursive: true });
let rejectedSaves = 0;
let resumableDrafts = 0;

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);
    for (const width of [390, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        for (const type of ['purchase', 'sale']) {
            await page.goto(`${base}/transaksi/${type}/baru`);
            await page.getByRole('button', { name: 'Simpan sementara', exact: true }).click();
            await expect(page.getByRole('alert')).toContainText('sebelum menyimpan sementara');
            await expect(page.locator('.quick-saved')).toHaveCount(0);
            await expect(page.getByRole('alert')).toBeFocused();
            await page.screenshot({ path: `docs/screenshots/empty-draft-${type}-${width}.png` });
            rejectedSaves++;
            await page.getByRole('button', { name: type === 'purchase' ? /^Simpan sayur masuk/ : /^Simpan pengiriman/ }).click();
            await expect(page.getByRole('alert')).toContainText('Pilih');
            await expect(page.locator('.quick-saved')).toHaveCount(0);
            rejectedSaves++;
            const party = type === 'purchase' ? fixture.farmer : fixture.customer;
            await page.goto(`${base}/transaksi/${type}/baru?party=${party}`);
            await page.getByRole('button', { name: 'Simpan sementara', exact: true }).click();
            await expect(page.getByRole('alert')).toContainText('Pilih minimal satu sayur');
            await expect(page.locator('.quick-saved')).toHaveCount(0);
            rejectedSaves++;
            await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill(fixture.name);
            await page.getByRole('button', { name: `Pilih ${fixture.name}`, exact: true }).click();
            await expect(page.getByRole('textbox', { name: `Berat ${fixture.name}`, exact: true })).toHaveValue('');
            await page.getByRole('button', { name: 'Simpan sementara', exact: true }).click();
            await expect(page.locator('.quick-saved')).toContainText('Catatan sementara tersimpan');
            await page.getByRole('link', { name: 'Lanjutkan catatan', exact: true }).click();
            await page.waitForURL(/\/nota\/\d+\/edit$/);
            await expect(page.getByRole('textbox', { name: `Berat ${fixture.name}`, exact: true })).toHaveValue('');
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
            resumableDrafts++;
        }
    }
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ ok: true, rejectedSaves, resumableDrafts, widths: [390, 1280], consoleErrors: 0 }, null, 2));
} finally {
    await browser.close();
}
