import { chromium, expect, devices } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const fixtureBytes = fs.readFileSync('.tools/priceflow-fixture.json');
const fixture = JSON.parse(fixtureBytes.toString(fixtureBytes[0] === 255 && fixtureBytes[1] === 254 ? 'utf16le' : 'utf8').replace(/^\uFEFF/, ''));
const base = 'http://127.0.0.1:8016';
const warehousePath = '/laporan?mode=operations&q=' + encodeURIComponent('Goni priceflow ' + fixture.suffix);
const farmPath = '/laporan?mode=farms&q=' + encodeURIComponent('Kebun priceflow ' + fixture.suffix);
const env = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_priceflow_preview', DB_URL: '' };
const helper = mode => JSON.parse(execFileSync('php', ['scripts/prepare-priceflow-preview.php', mode, fixture.suffix], { env, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext({ viewport: { width: 375, height: 812 } });
const page = await context.newPage();
await page.routeWebSocket(/127\.0\.0\.1:5173/, socket => socket.close());
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const dayDialog = page.getByRole('dialog', { name: 'Harga hari ini bagaimana?' });
const priceDialog = page.locator('dialog.daily-price-dialog');
const open = path => page.goto(base + path);
const save = async name => {
    await page.getByRole('button', { name, exact: true }).click();
    await page.waitForURL(/\/nota\/\d+$/);
};
let responsiveChecks = 0;
try {
    await open('/login');
    await page.getByLabel('Email', { exact: true }).fill('priceflow-browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-priceflow-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    await expect(dayDialog).toBeVisible();
    for (const [width,height] of [[320,568],[375,812],[430,932],[768,1024],[1366,768],[1920,1080]]) {
        await page.setViewportSize({width,height});
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        const box = await dayDialog.boundingBox();
        expect(box.x).toBeGreaterThanOrEqual(0);
        expect(box.x + box.width).toBeLessThanOrEqual(width + 1);
        if ([375,768,1366].includes(width)) await page.screenshot({path:'docs/screenshots/priceflow-start-' + width + '.png'});
        responsiveChecks++;
    }
    await page.setViewportSize({width:375,height:812});
    await dayDialog.getByRole('button', { name: /^Kosongkan dulu/ }).click();
    await expect(dayDialog).not.toBeVisible();
    expect(helper('verify').choice).toBe('blank');
    await open('/transaksi/purchase/baru?party=' + fixture.farmerId + '&product=' + fixture.productId);
    await page.getByLabel('Berat ' + fixture.product, { exact: true }).fill('5');
    await expect(page.getByLabel('Harga ' + fixture.product, { exact: true })).toHaveValue('');
    helper('reset-day');
    await page.evaluate(async () => {
        const root = [...document.querySelectorAll('[wire\\:id]')].find(el => el.querySelector('.price-day-dialog'));
        await window.Livewire.find(root.getAttribute('wire:id')).call('checkDay');
    });
    await expect(dayDialog).toBeVisible();
    await dayDialog.getByRole('button', { name: /^Ubah beberapa harga/ }).click();
    await expect(priceDialog).toBeVisible();
    await priceDialog.getByRole('combobox', { name: 'Pilih sayur untuk harga', exact: true }).selectOption(String(fixture.productId));
    await priceDialog.getByRole('combobox', { name: 'Pilih grade untuk harga', exact: true }).selectOption(String(fixture.grades.B));
    await expect(priceDialog.getByLabel('Harga beli ' + fixture.product + ' B', { exact: true })).toHaveValue('4000.00');
    await priceDialog.getByLabel('Harga beli ' + fixture.product + ' B', { exact: true }).fill('4200');
    await priceDialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click();
    await expect(priceDialog).not.toBeVisible();
    await expect(page.getByLabel('Berat ' + fixture.product, { exact: true })).toHaveValue('5');
    helper('reset-day');
    await page.evaluate(async () => {
        const root = [...document.querySelectorAll('[wire\\:id]')].find(el => el.querySelector('.price-day-dialog'));
        await window.Livewire.find(root.getAttribute('wire:id')).call('checkDay');
    });
    await dayDialog.getByRole('button', { name: /^Pakai harga sebelumnya/ }).click();
    await expect(dayDialog).not.toBeVisible();
    await expect(page.getByLabel('Harga ' + fixture.product, { exact: true })).toHaveValue('5000.00');
    await expect(page.getByLabel('Berat ' + fixture.product, { exact: true })).toHaveValue('5');
    await open('/master/prices');
    await expect(dayDialog).not.toBeVisible();
    const board = page.locator('.price-board');
    await board.getByRole('combobox', { name: 'Pilih sayur untuk harga' }).selectOption(String(fixture.productId));
    await board.getByRole('combobox', { name: 'Pilih grade untuk harga' }).selectOption(String(fixture.grades.A));
    await expect(board.getByLabel('Harga beli ' + fixture.product + ' A', { exact: true })).toHaveValue('5000.00');
    await expect(board.getByLabel('Harga jual ' + fixture.product + ' A', { exact: true })).toHaveValue('7000.00');
    await board.getByLabel('Harga jual ' + fixture.product + ' A', { exact: true }).fill('7100');
    await board.getByRole('combobox', { name: 'Pilih grade untuk harga' }).selectOption(String(fixture.grades.C));
    await expect(board.getByLabel('Harga beli ' + fixture.product + ' C', { exact: true })).toHaveValue('3000.00');
    await expect(board.getByLabel('Harga jual ' + fixture.product + ' C', { exact: true })).toHaveValue('5000.00');
    await board.getByLabel('Harga jual ' + fixture.product + ' C', { exact: true }).fill('5100');
    await board.getByRole('combobox', { name: 'Pilih grade untuk harga' }).selectOption('');
    await expect(board.getByLabel('Harga jual ' + fixture.product + ' A', { exact: true })).toHaveValue('7100');
    await board.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    await expect(board.getByRole('status')).toContainText('tersimpan');
    await open('/master/products');
    await page.getByRole('button', { name: 'Tambah sayur', exact: true }).click();
    await page.getByLabel('Nama sayur', { exact: true }).fill('Sayur tiga grade QA ' + fixture.suffix);
    await page.getByLabel('Nama kualitas 1', { exact: true }).fill('A');
    for (const [index, name] of [[2,'B'],[3,'C']]) {
        await page.getByRole('button', { name: 'Tambah kualitas', exact: true }).click();
        await page.getByLabel('Nama kualitas ' + index, { exact: true }).fill(name);
    }
    for (let index = 1; index <= 3; index++) {
        await page.getByLabel('Harga beli kualitas ' + index, { exact: true }).fill(String(6000 - index * 1000));
        await page.getByLabel('Harga jual kualitas ' + index, { exact: true }).fill(String(8000 - index * 1000));
    }
    await page.getByRole('button', { name: 'Tambah sayur', exact: true }).last().click();
    await expect(page.getByRole('status')).toContainText('Tersimpan');
    await open('/transaksi/expense/baru');
    await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('25000');
    await page.getByRole('combobox', { name: /Untuk keperluan apa/ }).selectOption(String(fixture.expenseCategory));
    await save('Simpan pengeluaran');
    await open('/transaksi/farm_expense/baru');
    await page.getByRole('combobox', { name: 'Ladang', exact: true }).selectOption(String(fixture.farmId));
    await page.getByRole('combobox', { name: 'Kategori biaya', exact: true }).selectOption(String(fixture.farmCategory));
    await page.getByLabel('Nominal (Rp)', { exact: true }).fill('17000');
    await save('Simpan biaya');
    await open(warehousePath);
    await expect(page.locator('main')).toContainText('Rp 25.000,00');
    await page.getByLabel('Periode', { exact: true }).selectOption('month');
    await page.getByLabel('Bulan', { exact: true }).fill(fixture.month);
    await page.getByRole('button', { name: 'Tampilkan laporan', exact: true }).click();
    await page.waitForURL(url => url.searchParams.get('period') === 'month');
    expect(new URL(page.url()).searchParams.has('day')).toBe(false);
    await page.getByRole('navigation', { name: 'Bagian laporan' }).getByRole('link', { name: 'Ladang sendiri', exact: true }).click();
    await expect(page.locator('main')).toContainText('Rp 17.000,00');
    expect(new URL(page.url()).searchParams.get('period')).toBe('month');
    const paths = [
        ['prices', '/master/prices'],
        ['warehouse', warehousePath + '&period=day&day=' + fixture.today],
        ['farm', farmPath + '&period=month&month=' + fixture.month],
        ['harvest', '/laporan?mode=harvests&period=day&day=' + fixture.today],
    ];
    for (const [width, height] of [[320,568],[375,812],[430,932],[768,1024],[1366,768],[1920,1080]]) {
        await page.setViewportSize({ width, height });
        for (const [name,path] of paths) {
            const response = await open(path);
            expect(response.status()).toBe(200);
            await page.locator('main h1').waitFor();
            await page.evaluate(() => document.fonts.ready);
            expect(await page.evaluate(() => document.documentElement.scrollWidth), name + ' at ' + width).toBeLessThanOrEqual(width + 1);
            if ([375,768,1366].includes(width)) await page.screenshot({ path: 'docs/screenshots/priceflow-' + name + '-' + width + '.png', fullPage: true });
            responsiveChecks++;
        }
    }
    await open('/tutup-buku');
    await page.getByLabel('Tutup manual tanggal', { exact: true }).fill(fixture.yesterday);
    page.once('dialog', dialog => dialog.accept());
    await page.getByRole('button', { name: 'Tutup buku', exact: true }).click();
    await page.waitForURL(url => url.pathname === '/laporan' && url.searchParams.get('day') === fixture.yesterday);
    await open('/tutup-buku');
    await page.getByRole('link', { name: 'Laporan ladang', exact: true }).first().click();
    expect(new URL(page.url()).searchParams.get('day')).toBe(fixture.yesterday);
    for (const device of ['iPhone 13','Pixel 7']) {
        const mobile = await browser.newContext({ ...devices[device], storageState: await context.storageState() });
        const p = await mobile.newPage();
        p.on('pageerror', error => errors.push(error.message));
        await p.goto(base + '/laporan?mode=operations&period=day&day=' + fixture.today);
        expect(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
        await mobile.close();
        responsiveChecks++;
    }
    const verified = helper('verify');
    expect(Number(verified.operatingCost)).toBe(25000);
    expect(verified.productsWithThreeGrades['Sayur tiga grade QA ' + fixture.suffix]).toBe(3);
    expect(errors).toEqual([]);
    const result = { responsiveChecks, startupChoices: 'passed', threeGradesOneProduct: 'passed', preservedUnsavedQuantity: 'passed', reportsAndClosing: 'passed', pageErrors: errors };
    fs.writeFileSync('.tools/priceflow-browser.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} catch (error) {
    await page.screenshot({ path: '.tools/priceflow-failure.png', fullPage: true });
    console.log('Page errors:', JSON.stringify(errors));
    throw error;
} finally {
    await browser.close();
}
