import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012';
if (base !== 'http://127.0.0.1:8012') throw Error('Use the isolated preview server on port 8012.');
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-daily-price-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
// Keep this QA tab stable while other workspace files are being edited.
await page.routeWebSocket(/127\.0\.0\.1:5173/, socket => socket.close());
const errors = [];
const requests = [];
page.on('pageerror', error => errors.push(error.message));
page.on('request', request => {
    if (request.method() !== 'POST' || !request.url().endsWith('/update')) return;
    requests.push(request.postDataJSON().components.map(component => ({
        name: JSON.parse(component.snapshot).memo.name,
        calls: component.calls.map(call => call.method),
        updates: Object.keys(component.updates),
    })));
});
fs.mkdirSync('docs/screenshots', { recursive: true });

async function action(run, method) {
    const response = page.waitForResponse(response => response.url().endsWith('/update')
        && response.request().method() === 'POST'
        && response.request().postDataJSON().components?.some(component => component.calls.some(call => call.method === method)));
    await Promise.all([response, run()]);
}
async function noOverflow() {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
}

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);
    let checks = 0;
    for (const width of [320, 390, 768, 1024, 1440, 1920]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const type of ['purchase', 'sale']) {
            const buy = type === 'purchase';
            const label = buy ? 'beli' : 'jual';
            const party = buy ? fixture.farmer : fixture.customer;
            await page.goto(`${base}/transaksi/${type}/baru`);
            await expect(page.getByRole('link', { name: 'Timbang & sortir rinci', exact: true })).toHaveCount(0);
            await page.getByRole('searchbox', { name: 'Cari nama', exact: true }).fill(party);
            await page.getByRole('button', { name: party, exact: true }).click();
            await page.getByRole('searchbox', { name: 'Cari sayur', exact: true }).fill(fixture.tomato);
            await page.getByRole('button', { name: `Pilih ${fixture.tomato}`, exact: true }).click();
            await page.getByRole('combobox', { name: `Kualitas ${fixture.tomato}`, exact: true }).selectOption(String(fixture.main));
            const quantity = page.getByRole('textbox', { name: `Berat ${fixture.tomato}`, exact: true });
            const price = page.getByRole('textbox', { name: `Harga ${fixture.tomato}`, exact: true });
            await quantity.fill('2');
            await expect(price).toBeEditable();
            await expect(page.getByRole('button', { name: 'Harga khusus', exact: true })).toHaveCount(0);
            const open = page.getByRole('button', { name: `Harga ${label} hari ini`, exact: true });
            await open.click();
            const dialog = page.getByRole('dialog', { name: `Harga ${label} hari ini`, exact: true });
            await expect(dialog).toBeVisible();
            await dialog.getByRole('searchbox', { name: 'Cari sayur atau kualitas', exact: true }).fill(fixture.tomato);
            await expect(dialog.locator('fieldset')).toHaveCount(1);
            await expect(dialog.getByRole('textbox', { name: `Harga ${buy ? 'jual' : 'beli'} ${fixture.tomato} Utama`, exact: true })).toHaveCount(0);
            const daily = dialog.getByRole('textbox', { name: `Harga ${label} ${fixture.tomato} Utama`, exact: true });
            await daily.fill(String((buy ? 5000 : 7000) + checks));
            await dialog.getByRole('textbox', { name: `Harga ${label} ${fixture.tomato} Kedua`, exact: true }).fill(buy ? '4000' : '6000');
            await noOverflow();
            if ([390, 1440].includes(width)) await page.screenshot({ path: `docs/screenshots/simple-${type}-prices-${width}.png` });
            await action(() => dialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click(), 'save');
            await expect(dialog).not.toBeVisible();
            await expect(price).toHaveValue(((buy ? 5000 : 7000) + checks).toFixed(2));
            await expect(quantity).toHaveValue('2');
            await expect(page.locator('.quick-selected strong')).toHaveText(party);
            await expect(open).toBeFocused();

            await price.fill(buy ? '4800' : '6800');
            const rowOpen = page.getByRole('button', { name: `Atur harga harian ${fixture.tomato}`, exact: true });
            await rowOpen.click();
            await expect(dialog).toBeVisible();
            await expect(dialog.getByRole('searchbox')).toHaveCount(0);
            await expect(dialog.getByRole('textbox', { name: `Harga ${label} ${fixture.cabbage} Utama`, exact: true })).toHaveCount(0);
            await daily.fill('salah');
            await action(() => dialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click(), 'save');
            await expect(dialog).toBeVisible();
            await expect(dialog.getByRole('alert')).toBeFocused();
            const updated = String((buy ? 5100 : 7100) + checks);
            await daily.fill(updated);
            await action(() => dialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click(), 'save');
            await expect(dialog).not.toBeVisible();
            await expect(price).toHaveValue(buy ? '4800' : '6800');
            await expect(quantity).toHaveValue('2');
            await action(() => page.getByRole('button', { name: 'Pakai harga harian', exact: true }).click(), 'useDailyPrice');
            await expect(price).toHaveValue(Number(updated).toFixed(2));
            await price.fill(buy ? '4800' : '6800');
            await expect(page.getByText('Harga nota ini', { exact: true })).toBeVisible();
            await noOverflow();
            if ([390, 1440].includes(width)) {
                await page.evaluate(() => scrollTo(0, 0));
                await page.screenshot({ path: `docs/screenshots/simple-${type}-${width}.png`, fullPage: true });
            }
            if (width === 1920) {
                await action(() => page.locator('.quick-actions button[type=submit]').click(), 'save');
                await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
            }
            checks++;
            console.log(JSON.stringify({ checked: checks, width, type }));
        }
    }

    const reportResponse = await page.goto(`${base}/laporan`);
    expect(reportResponse.status()).toBe(200);
    const group = page.locator('.nav-group').filter({ has: page.locator('a[href$="/tutup-buku"]') });
    expect(await group.locator('a').allTextContents()).toEqual(['Laporan', 'Tutup buku']);
    const reportTabs = await page.locator('main nav.tabs a').allTextContents();
    expect(reportTabs).toEqual(expect.arrayContaining(['Ringkasan', 'Nota', 'Rincian sayur', 'Stok', 'Kerugian']));
    expect(reportTabs).not.toContain('Jurnal');
    await page.screenshot({ path: 'docs/screenshots/simple-reports-1920.png', fullPage: true });
    await page.goto(`${base}/menu`);
    for (const type of ['transfer', 'opening', 'reversal']) await expect(page.locator(`main a[href$="/transaksi/${type}"]`)).toHaveCount(0);
    await page.goto(`${base}/master/prices?q=${fixture.suffix}`);
    await expect(page.getByRole('textbox', { name: `Harga beli ${fixture.tomato} Utama`, exact: true })).toHaveValue('5110.00');
    await expect(page.getByRole('textbox', { name: `Harga jual ${fixture.tomato} Utama`, exact: true })).toHaveValue('7111.00');
    const posted = JSON.parse(execFileSync('php', ['scripts/seed-daily-price-browser.php', 'verify', String(fixture.customerId)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(posted).toEqual({ total: '13600.00', price: '6800.00', customerRules: 1 });
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ ok: true, responsiveChecks: checks, dailyPricesInsideGoods: true, automaticReturn: true, customPricePreserved: true, validationAndRetry: true, formValuesPreserved: true, bookkeepingLinks: 2, reportTabs, posted, errors }));
} catch (error) {
    await page.screenshot({ path: 'docs/screenshots/simple-workflow-failure.png', fullPage: true });
    const forms = await page.locator('dialog form').evaluateAll(forms => forms.map(form => ({
        submit: form.getAttribute('wire:submit'),
        invalid: Array.from(form.elements).filter(field => field.validity && !field.validity.valid).map(field => field.getAttribute('aria-label')),
        component: form.closest('[wire\\:id]')?.getAttribute('wire:id'),
        buttons: Array.from(form.querySelectorAll('button')).map(button => ({ text: button.innerText, disabled: button.disabled, form: button.form === form })),
    })));
    console.error(JSON.stringify({ errors, requests: requests.slice(-8), forms }));
    throw error;
} finally {
    await browser.close();
}
