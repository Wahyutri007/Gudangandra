import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8014';
const password = randomBytes(24).toString('hex');
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_URL: '', APP_CONFIG_CACHE: 'storage/framework/simulation-browser-config.php', DB_DATABASE: 'gudangandra_simulation', WAREHOUSE_SIMULATION: 'true', SIMULATION_QA_PASSWORD: password };
const fixture = action => execFileSync('php', ['scripts/simulation-browser-user.php', action], { env: fixtureEnv, encoding: 'utf8' });
fixture('create');
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('.impeccable/review/forecast', { recursive: true });
let responsiveChecks = 0;
let forecastChecks = 0;
try {
    await page.goto(base + '/login');
    await expect(page.locator('main')).toContainText('SIMULASI');
    await page.getByLabel('Email', { exact: true }).fill('browser-simulation@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    const archive = await page.request.get(base + '/simulasi/unduh');
    expect(archive.status()).toBe(200);
    expect(archive.headers()['content-disposition']).toContain('SIMULASI-payakumbuh.zip');
    expect((await archive.body()).subarray(0, 2).toString()).toBe('PK');
    for (const side of ['buy', 'sell']) {
        for (const days of [7, 30, 60, 90, 180]) {
            await page.goto(base + '/prediksi?side=' + side + '&horizon=' + days);
            await expect(page.locator('main')).toContainText('SIMULASI');
            await expect(page.locator('.forecast-table tbody tr')).toHaveCount(24);
            await expect(page.locator('.forecast-table')).toContainText('Pengujian tersedia');
            forecastChecks++;
        }
    }
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const path of ['/', '/prediksi?grade=1&side=buy', '/tanam-petani', '/stok', '/prediksi/acuan']) {
            await page.goto(base + path);
            await expect(page.locator('main')).toContainText('SIMULASI');
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
            expect(overflow, path + ' at ' + width).toBe(false);
            responsiveChecks++;
            if (path.startsWith('/prediksi?') && [390, 1440].includes(width)) {
                await page.evaluate(() => { document.activeElement?.blur(); scrollTo(0, 0); });
                await page.screenshot({ path: '.impeccable/review/forecast/simulation-' + (width === 390 ? 'mobile' : 'desktop') + '.png', fullPage: true });
            }
        }
    }
    expect(errors).toEqual([]);
    const result = { responsiveChecks, forecastChecks, simulationLabels: 'passed', archiveDownload: 'passed', pageErrors: errors };
    fs.writeFileSync('.impeccable/review/forecast/simulation-browser-check.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
    fixture('delete');
}
