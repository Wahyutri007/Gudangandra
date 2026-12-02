import { chromium, devices, expect } from '@playwright/test';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8017';
// Start this dedicated server with DB_DATABASE=gudangandra_preview, never the business database.
const output = '.impeccable/review/mobile-masters';
fs.mkdirSync(output, { recursive: true });
const suffix = Date.now().toString(36);
const farmer = `Petani Mobile QA ${suffix}`;
const vegetable = `Sayur Mobile QA ${suffix}`;
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext({ viewport: { width: 375, height: 812 } });
const page = await context.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const settle = () => page.evaluate(async () => {
    await document.fonts.ready;
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const transitions = [...document.querySelectorAll('.sidebar')].flatMap(element => element.getAnimations());
    await Promise.allSettled(transitions.map(transition => transition.finished));
});
const checkLayout = async label => {
    await settle();
    const state = await page.evaluate(() => ({
        viewport: innerWidth, width: document.documentElement.scrollWidth,
        font: getComputedStyle(document.body).fontFamily,
        icons: [...document.querySelectorAll('.topbar .icon, .bottom-nav .icon')].map(icon => icon.getBoundingClientRect().width),
    }));
    expect(state.width, label).toBeLessThanOrEqual(state.viewport + 1);
    expect(state.font, label).toContain('Inter');
    expect(state.icons.every(width => width <= 32), label).toBe(true);
};
const login = async target => {
    await target.goto(base + '/login');
    await target.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await target.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await target.getByRole('button', { name: 'Masuk', exact: true }).click();
    await target.waitForURL(base + '/');
};
let checks = 0;
try {
    await login(page);
    await expect(page.locator('.price-day-dialog[open]')).toHaveCount(0);
    await page.goto(base + '/menu');
    await expect(page.getByRole('link', { name: /Data petani/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /Data sayur/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /Harga sayur/ })).toBeVisible();

    await page.goto(base + '/master/farmers');
    const farmerForm = page.locator('form[action$="/master/farmers"]');
    await farmerForm.locator('input[name="name"]').fill(farmer);
    await farmerForm.getByRole('button').click();
    await expect(page.locator('.workspace')).toContainText(farmer);

    await page.goto(base + '/master/products');
    await page.locator('.catalog-picker').getByRole('button', { name: 'Tambah sayur', exact: true }).click();
    await page.locator('[data-product-name]').fill(vegetable);
    await expect(page.getByRole('textbox', { name: 'Nama kualitas 1', exact: true })).toHaveValue('A');
    await expect(page.getByRole('textbox', { name: 'Nama kualitas 2', exact: true })).toHaveValue('B');
    await page.getByRole('textbox', { name: 'Harga beli kualitas 1', exact: true }).fill('5000');
    await page.getByRole('textbox', { name: 'Harga beli kualitas 2', exact: true }).fill('4000');
    await page.locator('.catalog-form button[type="submit"]').click();
    await expect(page.locator('.catalog-editor [role="status"]')).toContainText('Tersimpan');

    await page.goto(base + '/transaksi/purchase/baru');
    await page.getByRole('searchbox', { name: 'Cari nama', exact: true }).fill(farmer);
    await page.getByRole('button', { name: farmer, exact: true }).click();
    await expect(page.locator('.quick-date > span')).toBeVisible();
    expect((await page.locator('.quick-date input').boundingBox()).width).toBeGreaterThan(250);
    await page.screenshot({ path: `${output}/receiving-person-selected-375.png` });
    await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill(vegetable);
    await page.getByRole('button', { name: 'Pilih ' + vegetable, exact: true }).click();
    await page.getByRole('textbox', { name: `Berat ${vegetable} grade A`, exact: true }).fill('10');
    await page.getByRole('button', { name: 'Tambah kualitas', exact: true }).click();
    await page.getByRole('textbox', { name: `Berat ${vegetable} grade B`, exact: true }).fill('5');
    await expect(page.locator('.receiving-grade-row')).toHaveCount(2);
    await expect(page.locator('.quick-grand-total')).toHaveText('Rp 70.000,00');
    await expect(page.getByRole('combobox', { name: /Panen ke/ })).toHaveCount(0);
    const priceInputs = await page.locator('input').evaluateAll(inputs => inputs.filter(input =>
        [...input.attributes].some(attribute => attribute.name.startsWith('wire:model') && /\.price$/.test(attribute.value))).length);
    expect(priceInputs).toBe(0);
    for (const width of [320, 375, 430, 768, 1366, 1920]) {
        await page.setViewportSize({ width, height: 900 });
        await checkLayout(`filled receiving ${width}`);
        checks++;
    }
    await page.setViewportSize({ width: 375, height: 812 });
    await settle();
    await page.locator('.receiving-card').evaluate(element => document.activeElement?.blur());
    await page.locator('.receiving-card').scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${output}/receiving-filled-375.png` });
    await page.locator('.receiving-card').screenshot({ path: `${output}/receiving-grade-card-375.png` });
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
    const receipt = await page.locator('.quick-saved a').filter({ hasText: 'Lihat nota' }).getAttribute('href');
    await page.goto(receipt);
    await expect(page.locator('.workspace')).toContainText('70.000');
    await expect(page.locator('.workspace')).not.toContainText('Panen ke-');

    const paths = ['/', '/menu', '/master/farmers', '/master/products', '/master/prices', '/transaksi/purchase/baru', '/transaksi/sale/baru', '/stok', '/laporan', '/tanam-petani'];
    for (const [width, height] of [[320, 568], [375, 812], [430, 932], [768, 1024], [1366, 768], [1920, 1080]]) {
        await page.setViewportSize({ width, height });
        for (const path of paths) {
            const response = await page.goto(base + path);
            expect(response.ok(), `${path}: HTTP ${response.status()}`).toBe(true);
            await checkLayout(`${path} ${width}`);
            if (width === 375 && ['/', '/menu', '/master/farmers', '/master/products', '/master/prices', '/transaksi/purchase/baru'].includes(path)) {
                await page.evaluate(() => window.scrollTo(0, 0));
                await settle();
                await page.screenshot({ path: `${output}/${path.replaceAll('/', '-') || 'home'}-375.png`, fullPage: true });
                await page.screenshot({ path: `${output}/${path.replaceAll('/', '-') || 'home'}-viewport-375.png` });
            }
            checks++;
        }
    }
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto(base + '/');
    await page.getByRole('button', { name: 'Buka menu navigasi', exact: true }).click();
    await expect(page.locator('.sidebar')).toHaveClass(/is-open/);
    await page.keyboard.press('Escape');
    await expect(page.locator('.sidebar')).not.toHaveClass(/is-open/);
    await page.locator('.bottom-nav').getByRole('link', { name: 'Menu', exact: true }).click();
    await expect(page).toHaveURL(base + '/menu');
    await expect(page.getByRole('link', { name: /Data petani/ })).toBeVisible();

    for (const name of ['iPhone 13', 'Pixel 7']) {
        const deviceContext = await browser.newContext({ ...devices[name], storageState: await context.storageState() });
        const devicePage = await deviceContext.newPage();
        await devicePage.goto(base + '/transaksi/purchase/baru');
        await devicePage.evaluate(() => document.fonts.ready);
        const dimensions = await devicePage.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
        expect(dimensions.scroll, name).toBeLessThanOrEqual(dimensions.width + 1);
        await expect(devicePage.getByRole('searchbox', { name: 'Cari nama', exact: true })).toBeVisible();
        await deviceContext.close();
        checks++;
    }
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ ok: true, checks, createdInPreview: { farmer, vegetable }, receipt, screenshots: output }, null, 2));
} finally {
    await browser.close();
}
