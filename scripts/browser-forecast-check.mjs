import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-forecast-browser.php'], {
    env: { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' },
    encoding: 'utf8',
}));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
let responsiveChecks = 0;
fs.mkdirSync('.impeccable/review/forecast', { recursive: true });
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    await page.goto(base + '/transaksi/purchase/baru?party=' + fixture.farmerId + '&product=' + fixture.productId);
    await expect(page.getByLabel('Musim tanam baris 1', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Panen ke baris 1', { exact: true })).toHaveValue('2');
    await page.getByLabel('Berat ' + fixture.product, { exact: true }).fill('25');
    await page.getByRole('button', { name: 'Harga khusus', exact: true }).click();
    await expect(page.getByLabel('Harga ' + fixture.product, { exact: true })).toBeEditable();
    await page.getByLabel('Harga ' + fixture.product, { exact: true }).fill('5500');
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('main')).toContainText('Tersimpan:');
    await page.goto(base + '/tanam-petani/' + fixture.cropId);
    await expect(page.locator('main')).toContainText('125,0 kg');
    await expect(page.locator('main')).toContainText('637.500');
    await expect(page.locator('main')).toContainText('Panen ke-2');
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const path of [
            '/prediksi?grade=' + fixture.gradeId + '&side=buy',
            '/tanam-petani/' + fixture.cropId,
            '/tanam-petani?party=' + fixture.farmerId,
            '/prediksi/acuan',
            '/transaksi/purchase/baru?party=' + fixture.farmerId + '&product=' + fixture.productId,
        ]) {
            await page.goto(base + path);
            await page.locator('main h1').waitFor();
            await page.evaluate(() => document.fonts.ready);
            const dimensions = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
            expect(dimensions.scroll, path + ' at ' + width).toBeLessThanOrEqual(width + 1);
            responsiveChecks++;
            const shot = path.startsWith('/prediksi?') ? 'forecast' : path === '/tanam-petani/' + fixture.cropId ? 'crop' : path.startsWith('/transaksi/') ? 'purchase' : null;
            if (shot && [390, 1440].includes(width)) {
                await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); });
                await page.waitForFunction(() => window.scrollY === 0);
                await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                await page.screenshot({ path: '.impeccable/review/forecast/' + shot + '-' + (width === 390 ? 'mobile' : 'desktop') + '.png', fullPage: true });
            }
        }
    }
    await page.goto(base + '/tanam-petani/' + fixture.cropId);
    await page.getByText('Selesaikan rangkaian panen', { exact: true }).click();
    await page.getByLabel('Tanggal selesai', { exact: true }).fill(fixture.date);
    await page.getByRole('button', { name: 'Tandai panen selesai', exact: true }).click();
    await page.waitForURL(base + '/tanam-petani/' + fixture.cropId);
    await expect(page.locator('main')).toContainText('Panen selesai');
    await page.goto(base + '/transaksi/purchase/baru?party=' + fixture.farmerId + '&product=' + fixture.productId);
    await expect(page.getByLabel('Panen ke baris 1', { exact: true })).toHaveValue('1');
    await page.goto(base + '/prediksi?grade=' + fixture.gradeId + '&side=buy');
    await expect(page.getByRole('combobox', { name: 'Perkiraan ke depan', exact: true })).toHaveValue('30');
    await page.getByRole('button', { name: 'Hitung sekarang', exact: true }).click();
    await expect(page.locator('main')).toContainText('Prediksi diperbarui');
    await expect(page.locator('main')).toContainText('Data belum cukup');
    expect(errors).toEqual([]);
    const result = { responsiveChecks, harvestSequence: 'passed', noSeasonForm: 'passed', finishAndRestart: 'passed', pageErrors: errors, fixture };
    fs.writeFileSync('.impeccable/review/forecast/browser-check.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} catch (error) {
    console.error(JSON.stringify({ url: page.url(), title: await page.title(), content: (await page.locator('main').innerText().catch(() => '')).slice(0, 800) }));
    throw error;
} finally {
    await browser.close();
}
