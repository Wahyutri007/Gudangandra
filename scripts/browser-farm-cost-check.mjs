import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '', APP_CONFIG_CACHE: 'storage/framework/farm-browser-config.php' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-farm-cost-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const dir = '.impeccable/review/farm-costs';
fs.mkdirSync(dir, { recursive: true });
let responsiveChecks = 0;
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(base + '/transaksi/farm_expense/baru');
        await expect(page.getByRole('combobox', { name: 'Ladang', exact: true })).toBeVisible();
        await expect(page.locator('main')).not.toContainText('musim');
        const options = await page.getByRole('combobox', { name: 'Kategori biaya', exact: true }).textContent();
        expect(options).toContain('Bibit');
        expect(options).toContain('Pupuk');
        expect(options).not.toMatch(/upah|gaji/i);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        responsiveChecks++;
        if ([390, 1440].includes(width)) {
            await page.getByRole('combobox', { name: 'Ladang', exact: true }).selectOption(String(fixture.farms[0].id));
            await page.getByRole('combobox', { name: 'Kategori biaya', exact: true }).selectOption(String(fixture.bibit));
            await page.getByLabel('Nominal (Rp)', { exact: true }).fill('25000');
            await page.evaluate(() => { document.activeElement?.blur(); scrollTo(0, 0); });
            await page.screenshot({ path: `${dir}/form-${width}.png`, fullPage: true });
        }
    }
    for (const [index, category, amount] of [[0, fixture.bibit, '25000'], [1, fixture.pupuk, '40000']]) {
        await page.goto(base + '/transaksi/farm_expense/baru');
        await page.getByRole('combobox', { name: 'Ladang', exact: true }).selectOption(String(fixture.farms[index].id));
        await page.getByRole('combobox', { name: 'Kategori biaya', exact: true }).selectOption(String(category));
        await page.getByLabel('Nominal (Rp)', { exact: true }).fill(amount);
        await page.getByRole('button', { name: 'Simpan biaya', exact: true }).click();
        await page.waitForURL(/\/nota\/\d+$/);
        await expect(page.locator('main')).toContainText(fixture.farms[index].name);
    }
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const path of ['/transaksi/harvest/baru', '/laporan?mode=farms']) {
            await page.goto(base + path);
            await expect(page.locator('main')).not.toContainText('Musim tanam');
            expect(await page.evaluate(() => document.documentElement.scrollWidth), `${path} at ${width}`).toBeLessThanOrEqual(width + 1);
            responsiveChecks++;
            if (path.startsWith('/laporan') && [390, 1440].includes(width)) await page.screenshot({ path: `${dir}/report-${width}.png`, fullPage: true });
        }
    }
    const verification = JSON.parse(execFileSync('php', ['scripts/seed-farm-cost-browser.php', 'verify', JSON.stringify(fixture.farms.map(f => f.name)), String(fixture.employee)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(verification.farms.find(f => f.farm === fixture.farms[0].name).production).toBe('25000.00');
    expect(verification.farms.find(f => f.farm === fixture.farms[1].name).production).toBe('40000.00');
    expect(verification.salary_records).toBe(1);
    expect(verification.salary_due).toBe('-100000.00');
    expect(errors).toEqual([]);
    const result = { responsiveChecks, farmACost: '25000', farmBCost: '40000', sharedSalaryRecords: 1, sharedSalaryDue: '100000', pageErrors: errors };
    fs.writeFileSync(`${dir}/verification.json`, JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
