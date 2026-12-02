import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8015';
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-forecast-browser.php'], {
    env: { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '' },
    encoding: 'utf8',
}));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('docs/screenshots', { recursive: true });
let responsiveChecks = 0;
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    const purchase = '/transaksi/purchase/baru?party=' + fixture.farmerId + '&product=' + fixture.productId;
    await page.goto(base + purchase);
    await expect(page.getByLabel('Musim tanam baris 1', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('combobox', { name: 'Pembayaran', exact: true })).toHaveValue('later');
    await page.getByLabel('Berat ' + fixture.product, { exact: true }).fill('25');
    await page.getByRole('button', { name: 'Harga khusus', exact: true }).click();
    await page.getByLabel('Harga ' + fixture.product, { exact: true }).fill('5500');
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('main')).toContainText('Tersimpan:');
    await page.goto(base + '/tanam-petani?party=' + fixture.farmerId);
    await expect(page.locator('main')).toContainText('125,000 kg');
    await expect(page.locator('main')).toContainText('2 nota');
    await page.goto(base + '/prediksi?grade=' + fixture.gradeId + '&side=buy');
    await page.getByRole('button', { name: 'Hitung sekarang', exact: true }).click();
    await expect(page.locator('main')).toContainText('Prediksi diperbarui');
    await expect(page.locator('main')).toContainText('Data belum cukup');
    await expect(page.locator('main')).not.toContainText('Acuan tambahan');
    await expect(page.locator('main')).not.toContainText('Cuaca dan status sumber tambahan');
    const routes = [
        ['forecast', '/prediksi?grade=' + fixture.gradeId + '&side=buy'],
        ['supply', '/tanam-petani?party=' + fixture.farmerId],
        ['harvest', '/tanam-petani/' + fixture.cropId],
        ['purchase', purchase],
    ];
    for (const width of [320, 390, 768, 1024, 1440, 1920]) {
        await page.setViewportSize({ width, height: width < 600 ? 844 : 1000 });
        for (const [name, path] of routes) {
            const response = await page.goto(base + path);
            expect(response.status(), path).toBe(200);
            await page.locator('main h1').waitFor();
            await page.evaluate(() => document.fonts.ready);
            const scroll = await page.evaluate(() => document.documentElement.scrollWidth);
            expect(scroll, name + ' at ' + width).toBeLessThanOrEqual(width + 1);
            responsiveChecks++;
            if ([390, 768, 1440].includes(width)) {
                await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); });
                await page.waitForFunction(() => window.scrollY === 0);
                await page.screenshot({ path: 'docs/screenshots/records-' + name + '-' + width + '.png' });
            }
        }
    }
    await page.goto(base + '/prediksi/acuan');
    await expect(page).toHaveURL(base + '/prediksi');
    await page.goto(base + '/tanam-petani/baru');
    await expect(page).toHaveURL(base + '/transaksi/purchase/baru');
    expect(errors).toEqual([]);
    const result = { responsiveChecks, widths: [320, 390, 768, 1024, 1440, 1920], defaultPayment: 'later', nativeReceiptKg: 125, noSeasonForm: true, noAdditionalInput: true, javascriptErrors: errors.length };
    fs.writeFileSync('.tools/records-browser.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
