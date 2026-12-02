import { chromium, expect } from '@playwright/test';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8011';
if (new URL(base).hostname !== '127.0.0.1' || new URL(base).port !== '8011') {
    throw Error('Quick-entry QA requires the isolated preview server on 127.0.0.1:8011.');
}
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
let responsiveChecks = 0;
const suffix = Date.now();
const farmer = `Supplier cepat ${suffix}`;
const customer = `Pembeli cepat ${suffix}`;
const purchasePath = '/transaksi/purchase/baru';
const salePath = '/transaksi/sale/baru';

async function noOverflow(label) {
    const dimensions = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    if (dimensions.scroll > dimensions.width + 1) throw Error(`Overflow ${label}: ${dimensions.scroll}/${dimensions.width}`);
}

async function newParty(name) {
    await page.getByRole('searchbox', { name: 'Cari nama', exact: true }).fill(name);
    await page.getByRole('button', { name: 'Tambah & pilih nama', exact: true }).click();
    await expect(page.locator('.quick-selected')).toContainText(name);
}

async function tomato(quantity) {
    await page.getByRole('button', { name: 'Pilih Tomat', exact: true }).click();
    await page.getByRole('textbox', { name: 'Berat Tomat', exact: true }).fill(quantity);
}

async function setTomatoDailyPrices(buy, sell) {
    await page.getByRole('button', { name: 'Harga harian', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Harga umum harian' });
    await expect(dialog).toBeVisible();
    const inputs = dialog.locator('input[aria-label^="Harga beli Tomat "]');
    await expect(inputs.first()).toBeVisible();
    for (const input of await inputs.all()) await input.fill(buy);
    for (const input of await dialog.locator('input[aria-label^="Harga jual Tomat "]').all()) await input.fill(sell);
    await dialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click();
    await expect(dialog.getByRole('status')).toBeVisible();
    await dialog.getByRole('button', { name: 'Kembali ke transaksi', exact: true }).click();
    await expect(dialog).not.toBeVisible();
}

try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    fs.mkdirSync('docs/screenshots', { recursive: true });

    for (const width of [320, 390, 768, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        for (const path of [purchasePath, salePath]) {
            await page.goto(base + path);
            await expect(page.getByTestId('quick-people')).toBeVisible();
            await expect(page.getByTestId('quick-goods')).toBeVisible();
            await expect(page.locator('.wizard-steps')).toHaveCount(0);
            await tomato('1,5');
            await noOverflow(`${width} ${path}`);
            if (width >= 768) {
                const people = await page.getByTestId('quick-people').boundingBox();
                const goods = await page.getByTestId('quick-goods').boundingBox();
                if (people.x + people.width > goods.x + 1) throw Error(`Panels are not left/right at ${width}px`);
            }
            await page.getByRole('button', { name: 'Harga harian', exact: true }).click();
            const dialog = page.getByRole('dialog', { name: 'Harga umum harian' });
            await expect(dialog).toBeVisible();
            await noOverflow(`${width} price dialog`);
            await dialog.getByRole('button', { name: 'Kembali ke transaksi', exact: true }).click();
            await page.screenshot({ path: `docs/screenshots/quick-${path.includes('purchase') ? 'purchase' : 'sale'}-${width}.png`, fullPage: true });
            responsiveChecks++;
        }
    }

    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto(base + purchasePath);
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Pilih supplier');
    await newParty(farmer);
    await tomato('10');
    await setTomatoDailyPrices('5000', '7000');
    const price = page.getByRole('textbox', { name: 'Harga Tomat', exact: true });
    await expect(price).toHaveValue('5000.00');
    await page.getByRole('button', { name: 'Harga khusus', exact: true }).click();
    await price.fill('5300');
    await setTomatoDailyPrices('5200', '7000');
    await expect(price).toHaveValue('5300');
    await page.getByRole('button', { name: 'Pakai harga harian', exact: true }).click();
    await expect(price).toHaveValue('5200.00');
    await expect(page.locator('.quick-grand-total')).toContainText('52.000');
    await page.screenshot({ path: 'docs/screenshots/quick-filled-1280.png', fullPage: true });
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
    await expect(page).toHaveURL(base + purchasePath);
    await expect(page.locator('.quick-line')).toHaveCount(0);
    const firstNumber = await page.locator('.quick-saved strong').innerText();
    await tomato('1');
    await expect(price).toHaveValue('5200.00');
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('.quick-saved strong')).not.toHaveText(firstNumber);
    await expect(page).toHaveURL(base + purchasePath);

    await page.goto(base + salePath);
    await newParty(customer);
    await tomato('4');
    await expect(page.getByRole('textbox', { name: 'Harga Tomat', exact: true })).toHaveValue('7000.00');
    await page.getByRole('button', { name: 'Simpan pengiriman', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
    await expect(page).toHaveURL(base + salePath);
    await page.goto(base + '/jemput-uang?q=' + encodeURIComponent(customer));
    await expect(page.locator('.collection-grid')).toContainText('28.000');

    await page.goto(base + purchasePath);
    await newParty(`Draft cepat ${suffix}`);
    await tomato('1,5');
    await page.getByRole('button', { name: 'Simpan sementara', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Catatan sementara');
    await page.getByRole('link', { name: 'Lanjutkan catatan', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Berat Tomat', exact: true })).toHaveValue('1,5');
    await page.getByRole('button', { name: 'Hapus Tomat', exact: true }).click();
    await expect(page.locator('.quick-line')).toHaveCount(0);
    if (errors.length) throw Error(errors.join('\n'));
    console.log(JSON.stringify({ ok: true, responsiveChecks, consoleErrors: errors.length, workflow: 'daily prices; custom exception preserved; two purchases without navigation; sale; resumable draft' }, null, 2));
} finally {
    await browser.close();
}
