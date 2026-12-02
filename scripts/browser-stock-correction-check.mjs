import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '', APP_CONFIG_CACHE: 'storage/framework/stock-browser-config.php' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-stock-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const dir = '.impeccable/review/stock-correction';
fs.mkdirSync(dir, { recursive: true });
const stockPath = base + '/stok?product_grade_id=' + fixture.grade;
let responsiveChecks = 0;
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(stockPath);
        await page.getByRole('button', { name: 'Sesuaikan stok ' + fixture.name + ' Utama', exact: true }).click();
        const form = page.getByRole('region', { name: 'Sesuaikan stok', exact: true });
        await expect(form).toBeVisible();
        await expect(form.getByRole('combobox')).toHaveValue(String(fixture.grade));
        await form.getByLabel('Berat sebenarnya (kg)', { exact: true }).fill('27,5');
        await expect(form).toContainText('Berkurang 2,500 kg');
        await expect(form.getByLabel('Modal per kg (Rp)', { exact: true })).toHaveCount(0);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        responsiveChecks++;
        if ([390, 1440].includes(width)) {
            await form.evaluate(element => { document.activeElement?.blur(); element.scrollIntoView({ block: 'start' }); });
            await form.screenshot({ path: `${dir}/form-${width}.png` });
            await page.screenshot({ path: `${dir}/page-${width}.png` });
        }
    }
    const form = page.getByRole('region', { name: 'Sesuaikan stok', exact: true });
    await form.getByRole('button', { name: 'Simpan stok', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Stok sudah disesuaikan');
    await expect(page.locator(`[data-stock-grade="${fixture.grade}"] [data-label="Sisa gudang"]`)).toHaveText('27,500 kg');
    await page.goto(base + '/transaksi/adjustment/baru?grade=' + fixture.grade);
    await expect(page.getByLabel('Berat sebenarnya (kg)', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Simpan sementara', exact: true })).toHaveCount(0);
    await page.getByLabel('Berat sebenarnya (kg)', { exact: true }).fill('31');
    await expect(page.getByRole('region', { name: 'Sesuaikan stok', exact: true })).toContainText('Bertambah 3,500 kg');
    await page.getByRole('button', { name: 'Simpan stok', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Stok sudah disesuaikan');
    const verification = JSON.parse(execFileSync('php', ['scripts/seed-stock-browser.php', 'verify', String(fixture.purchase)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(verification.remaining_quantity).toBe('31.000');
    expect(verification.farmer_due).toBe('500000.00');
    expect(errors).toEqual([]);
    const result = { responsiveChecks, stockAfterDecrease: '27.500', stockAfterIncrease: '31.000', farmerDue: verification.farmer_due, pageErrors: errors };
    fs.writeFileSync(dir + '/verification.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
