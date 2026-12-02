import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const dir = '.impeccable/review/mobile-transactions';
fs.mkdirSync(dir, { recursive: true });
const env = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '', APP_CONFIG_CACHE: 'storage/framework/mobile-orders-config.php' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-mobile-order-browser.php'], { env, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
const errors = [];
const checks = [];
page.on('pageerror', error => errors.push(error.message));
const settle = async () => {
    await page.mouse.move(0, 0);
    await page.evaluate(async () => {
    document.activeElement?.blur();
    scrollTo({ top: 0, behavior: 'instant' });
    await document.fonts.ready;
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    await Promise.all(document.querySelector('.sidebar').getAnimations().map(animation => animation.finished.catch(() => {})));
    });
};
const capture = async name => {
    await settle();
    await page.screenshot({ path: `${dir}/${name}.png` });
};
const layout = async (name, width, height) => {
    await settle();
    const metrics = await page.evaluate(() => {
        const header = document.querySelector('.topbar').getBoundingClientRect();
        const date = document.querySelector('.quick-date input').getBoundingClientRect();
        return { width: document.documentElement.scrollWidth, dateTop: date.top, headerBottom: header.bottom,
            controls: [...document.querySelectorAll('.quick-entry input:not([type="hidden"]), .quick-entry select, .quick-entry textarea')]
                .filter(el => el.getBoundingClientRect().width > 0).map(el => ({ x: el.getBoundingClientRect().x, right: el.getBoundingClientRect().right, height: el.getBoundingClientRect().height, font: parseFloat(getComputedStyle(el).fontSize) })) };
    });
    expect(metrics.width, name + ' page width').toBeLessThanOrEqual(width + 1);
    for (const control of metrics.controls) {
        expect(control.x, name + ' control left').toBeGreaterThanOrEqual(0);
        expect(control.right, name + ' control right').toBeLessThanOrEqual(width + 1);
        if (width < 768) {
            expect(control.height).toBeGreaterThanOrEqual(44);
            expect(control.font).toBeGreaterThanOrEqual(16);
        }
    }
    if (width < 768) {
        expect(metrics.dateTop, name + ' date clear of header').toBeGreaterThanOrEqual(metrics.headerBottom);
        const dateLabel = await page.locator('.quick-date > span').boundingBox();
        expect(dateLabel.width, name + ' readable date label').toBeGreaterThan(80);
        expect(dateLabel.height, name + ' readable date label').toBeGreaterThanOrEqual(15);
        await expect(page.getByRole('heading', { name: 'Pilih sayur', exact: true })).toBeVisible();
        const picker = await page.locator('.quick-products').evaluate(el => ({ h: el.clientHeight, content: el.scrollHeight }));
        expect(picker.content, name + ' picker does not clip').toBeLessThanOrEqual(picker.h + 1);
        const footer = await page.locator('.quick-actions').boundingBox();
        expect(footer.x).toBe(0);
        expect(footer.y + footer.height).toBeLessThanOrEqual(height + 1);
        await expect(page.locator('.quick-actions .entry-label-full').last()).toBeVisible();
    }
    checks.push({ name, width, height });
};
const choosePerson = async person => {
    await page.getByRole('searchbox', { name: 'Cari nama', exact: true }).fill(person.name);
    await page.getByRole('button', { name: person.name, exact: true }).click();
    await expect(page.locator('.quick-selected')).toContainText(person.name);
};
const addProduct = async (name, quantity, price) => {
    await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill(name);
    await page.getByRole('button', { name: 'Pilih ' + name, exact: true }).click();
    await page.getByLabel('Berat ' + name, { exact: true }).fill(quantity);
    await page.getByLabel('Harga ' + name, { exact: true }).fill(price);
    await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill('');
};
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    await page.goto(base + '/transaksi/sale/baru');
    await expect(page.getByRole('heading', { name: 'Pilih sayur', exact: true })).toBeInViewport();
    await expect(page.getByRole('heading', { name: 'Rincian pengiriman', exact: true })).toBeVisible();
    const picker = page.locator('.quick-products');
    const metrics = await picker.evaluate(el => ({ height: el.clientHeight, content: el.scrollHeight }));
    expect(metrics.content).toBeLessThanOrEqual(metrics.height + 1);
    await expect(page.locator('.quick-product:visible')).toHaveCount(6);
    await page.getByRole('button', { name: /Lihat semua sayur/ }).click();
    expect(await page.locator('.quick-product:visible').count()).toBeGreaterThan(6);
    await page.getByRole('button', { name: 'Tampilkan lebih sedikit', exact: true }).click();
    await expect(page.locator('.quick-product:visible')).toHaveCount(6);
    for (const [width, height] of [[320, 568], [375, 667], [390, 844], [430, 932], [768, 1024], [1440, 900]]) {
        await page.setViewportSize({ width, height });
        for (const type of ['sale', 'purchase']) {
            await page.goto(`${base}/transaksi/${type}/baru`);
            await layout(`${type}-empty`, width, height);
            if ([390, 1440].includes(width)) await capture(`${type}-empty-${width}`);
        }
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/transaksi/sale/baru');
    await page.getByRole('button', { name: 'Simpan pengiriman', exact: true }).click();
    await expect(page.locator('.quick-entry [role="alert"]')).toBeVisible();
    await capture('sale-errors-390');
    await choosePerson(fixture.customer);
    await expect(page.getByRole('button', { name: 'Ganti nama', exact: true })).toContainText('Ganti nama');
    await addProduct('Tomat', '2', '10000');
    await addProduct('Timun', '1', '5000');
    await expect(page.locator('.quick-grand-total')).toHaveText('Rp 25.000,00');
    await page.getByRole('combobox', { name: 'Pembayaran', exact: true }).selectOption('part');
    await page.getByLabel('Uang diterima (Rp)', { exact: true }).fill('5000');
    await expect(page.locator('.quick-balance')).toContainText('20.000');
    for (const [width, height] of [[320, 568], [375, 667], [390, 480], [390, 844], [430, 932], [844, 390], [1440, 900]]) {
        await page.setViewportSize({ width, height });
        await layout('sale-filled', width, height);
        if ([390, 1440].includes(width) && height > 800) await capture(`sale-filled-${width}`);
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await settle();
    await page.locator('.quick-order-heading').evaluate(el => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
    await page.screenshot({ path: `${dir}/sale-details-390.png` });
    await page.locator('.quick-lines').screenshot({ path: `${dir}/sale-lines-390.png` });
    await page.getByRole('button', { name: 'Simpan sementara', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Catatan sementara tersimpan');
    await addProduct('Tomat', '1', '10000');
    await page.getByRole('button', { name: 'Simpan pengiriman', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Siap mencatat transaksi berikutnya');
    await page.goto(base + '/transaksi/purchase/baru');
    await choosePerson(fixture.farmer);
    await addProduct('Tomat', '1', '5000');
    await page.getByRole('combobox', { name: 'Panen ke baris 1', exact: true }).selectOption('other');
    await page.getByLabel('Nomor panen manual baris 1', { exact: true }).fill('17');
    await expect(page.locator('.quick-grand-total')).toHaveText('Rp 5.000,00');
    await layout('purchase-filled', 390, 844);
    await capture('purchase-filled-390');
    await page.locator('.quick-order-heading').evaluate(el => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
    await page.screenshot({ path: `${dir}/purchase-details-390.png` });
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Siap mencatat transaksi berikutnya');
    expect(errors).toEqual([]);
    fs.writeFileSync(`${dir}/verification.json`, JSON.stringify({ checks, catalogueExpansionWorks: true, headingsVisible: true, staleLayoutRemoved: true, draftSaved: true, shipmentSaved: true, purchaseHarvest17Saved: true, errors }, null, 2));
    console.log(JSON.stringify({ responsiveChecks: checks.length, draftSaved: true, shipmentSaved: true, purchaseHarvest17Saved: true, errors }));
} finally {
    await page.screenshot({ path: `${dir}/last-page.png` }).catch(() => {});
    await browser.close();
}
