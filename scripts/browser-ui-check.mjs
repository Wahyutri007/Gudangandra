import { chromium, expect } from '@playwright/test';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8015';
if (!/^http:\/\/127\.0\.0\.1:8015$/.test(base)) throw new Error('Use the dedicated preview server on port 8015.');
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const screenshotDir = 'docs/screenshots';
fs.mkdirSync(screenshotDir, { recursive: true });
const paths = ['/', '/transaksi/purchase/baru', '/transaksi/sale/baru', '/transaksi/purchase', '/stok', '/jemput-uang', '/master/products', '/laporan', '/pengaturan', '/panduan', '/mulai', '/transaksi/expense/baru', '/transaksi/purchase/baru?mode=detail', '/transaksi/customer_receipt/baru', '/transaksi/farmer_payment/baru', '/transaksi/advance/baru', '/transaksi/farmer_repayment/baru'];
const widths = [1440, 1920, 320, 390, 768, 1024];
let responsiveChecks = 0;

async function noOverflow(label) {
    const size = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    if (size.scroll > size.width + 1) throw new Error(`Horizontal overflow at ${label}: ${size.scroll}/${size.width}`);
}
async function livewireAction(action, matches) {
    const response = page.waitForResponse(response => {
        if (!response.url().endsWith('/update') || response.request().method() !== 'POST') return false;
        const request = response.request().postDataJSON();
        return request.components?.some(component => matches(component));
    });
    await action();
    await response;
}
async function goods(quantity, price) {
    await page.getByRole('button', { name: 'Pilih Tomat', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Berat Tomat', exact: true })).toBeFocused();
    const input = page.getByRole('textbox', { name: 'Harga Tomat', exact: true });
    if (await input.getAttribute('readonly') !== null) {
        await livewireAction(() => page.getByRole('button', { name: 'Harga khusus', exact: true }).click(), component => component.calls.some(call => call.method === 'useSpecialPrice'));
        await expect(input).toBeEditable();
    }
    await livewireAction(() => input.fill(price), component => Object.keys(component.updates).some(key => key.endsWith('.price')));
    await livewireAction(() => page.getByRole('textbox', { name: 'Berat Tomat', exact: true }).fill(quantity), component => Object.keys(component.updates).some(key => key.endsWith('.quantity')));
}
async function addParty(name) {
    await page.getByPlaceholder('Ketik nama supplier atau pembeli').fill(name);
    await page.getByRole('button', { name: 'Tambah & pilih nama', exact: true }).click();
    await expect(page.locator('.quick-selected')).toContainText(name);
}
async function snapshot(name, fullPage = false) {
    await page.evaluate(async () => { window.scrollTo(0, 0); await document.fonts.ready; await new Promise(requestAnimationFrame); });
    await page.screenshot({ path: `${screenshotDir}/${name}.png`, fullPage });
}

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);

    for (const width of widths) {
        await page.setViewportSize({ width, height: width < 768 ? 844 : 1000 });
        for (const path of paths) {
            const response = await page.goto(base + path);
            if (!response.ok()) throw new Error(`${path}: HTTP ${response.status()}`);
            await noOverflow(`${width}: ${path}`);
            responsiveChecks++;
        }
        await page.goto(`${base}/transaksi/purchase/baru`);
        await expect(page.getByRole('combobox', { name: 'Pembayaran', exact: true })).toHaveValue('later');
        if (width < 768) {
            await page.getByRole('button', { name: 'Buka menu navigasi', exact: true }).click();
            await expect(page.locator('.sidebar')).toHaveClass(/is-open/);
            await page.getByRole('button', { name: 'Tutup menu navigasi', exact: true }).click({ position: { x: width - 10, y: 100 } });
            await expect(page.locator('.sidebar')).not.toHaveClass(/is-open/);
        }
        await page.getByPlaceholder('Ketik nama supplier atau pembeli').fill('Pak Ahmad');
        await page.locator('.quick-person').filter({ hasText: 'Pak Ahmad' }).first().click();
        if (width <= 1023) await expect(page.locator('.quick-person-list')).toBeHidden();
        await goods('12,5', '5000');
        await expect(page.locator('.quick-grand-total')).toHaveText('Rp 62.500,00');
        await livewireAction(() => page.getByRole('combobox', { name: 'Pembayaran', exact: true }).selectOption('part'), component => component.updates.paymentChoice === 'part');
        await livewireAction(() => page.getByLabel('Uang dibayar (Rp)', { exact: true }).fill('20000'), component => 'form.paid' in component.updates);
        await expect(page.locator('.quick-balance')).toContainText('42.500');
        await livewireAction(() => page.getByRole('combobox', { name: 'Pembayaran', exact: true }).selectOption('later'), component => component.updates.paymentChoice === 'later');
        await expect(page.locator('.quick-balance')).toContainText('62.500');
        await noOverflow(`${width}: populated entry`);
        if ([390, 768, 1440].includes(width)) {
            await snapshot(`ui-purchase-${width}`);
            await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            const rect = await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).boundingBox();
            const height = page.viewportSize().height;
            if (!rect || rect.y < 0 || rect.y + rect.height > height) throw new Error(`Save action not reachable at ${width}`);
            await page.goto(`${base}/`);
            await snapshot(`ui-dashboard-${width}`, width >= 1440);
        }
        console.log(`Responsive checks completed at ${width}px.`);
    }

    await page.setViewportSize({ width: 390, height: 844 });
    const suffix = Date.now();
    const farmer = `Petani desain ${suffix}`;
    const customer = `Pembeli desain ${suffix}`;
    await page.goto(`${base}/transaksi/purchase/baru`);
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Pilih supplier');
    await expect(page.getByRole('alert')).toBeFocused();
    await addParty(farmer);
    await goods('10', '5000');
    await expect(page.locator('.quick-grand-total')).toHaveText('Rp 50.000,00');
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
    await expect(page.locator('.quick-line')).toHaveCount(0);
    await expect(page.getByRole('combobox', { name: 'Pembayaran', exact: true })).toHaveValue('later');

    await page.goto(`${base}/transaksi/sale/baru`);
    await addParty(customer);
    await goods('4', '7000');
    await expect(page.locator('.quick-grand-total')).toHaveText('Rp 28.000,00');
    await page.getByRole('button', { name: 'Simpan pengiriman', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
    await page.goto(`${base}/jemput-uang?q=${encodeURIComponent(customer)}`);
    await expect(page.locator('.collection-grid')).toContainText('28.000');
    await page.getByRole('link', { name: 'Catat uang diterima', exact: true }).click();
    await expect(page.getByLabel('Jumlah uang (Rp)', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Lanjut:/ })).toHaveCount(0);
    await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('20000');
    await page.getByRole('button', { name: 'Simpan uang diterima', exact: true }).click();
    await page.waitForURL(/\/nota\/\d+$/);
    await page.goto(`${base}/jemput-uang?q=${encodeURIComponent(customer)}`);
    await expect(page.locator('.collection-grid')).toContainText('8.000');

    await page.goto(`${base}/transaksi/purchase/baru`);
    await page.getByPlaceholder('Ketik nama supplier atau pembeli').fill(farmer);
    await page.locator('.quick-person').filter({ hasText: farmer }).first().click();
    await goods('1,5', '5000');
    await expect(page.locator('.quick-grand-total')).toHaveText('Rp 7.500,00');
    await page.getByRole('button', { name: 'Simpan sementara', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Catatan sementara tersimpan');
    await page.getByRole('link', { name: 'Lanjutkan catatan', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Berat Tomat', exact: true })).toHaveValue('1,5');
    await expect(page.getByRole('combobox', { name: 'Pembayaran', exact: true })).toHaveValue('later');
    await noOverflow('resumed draft');
    if (errors.length) throw new Error(errors.join('\n'));
    console.log(JSON.stringify({ ok: true, responsiveChecks, widths, workflow: '10 kg received; 4 kg shipped; Rp20,000 received; Rp8,000 outstanding; draft resumed', defaultPayment: 'later', javascriptErrors: 0, screenshotDir }));
} finally {
    await browser.close();
}
