import { chromium, expect } from '@playwright/test';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8011';
if (new URL(base).origin !== 'http://127.0.0.1:8011') throw Error('Reactive QA requires the isolated preview server on port 8011.');
const hot = fs.readFileSync('public/hot', 'utf8').trim();
if (new URL(hot).hostname !== '127.0.0.1') throw Error('Use the local Vite development server.');
const suffix = Date.now();
const cssFile = `resources/css/reactive-probe-${suffix}.css`;
const phpFile = `app/Livewire/ReactiveProbe${suffix}.php`;
const pageFile = `resources/views/warehouse/reactive-probe-${suffix}.blade.php`;
const ownedFiles = [];
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
const page = await context.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
let documentRequests = 0;
let componentRefreshes = 0;
let jsUpdates = 0;
page.on('console', message => {
    if (message.text().includes('hot updated: /resources/js/app.js')) jsUpdates++;
});
page.on('request', request => {
    if (request.resourceType() === 'document') documentRequests++;
    if (request.method() === 'POST' && request.postData()?.includes('"method":"$refresh"')) componentRefreshes++;
});
function createProbe(path, contents) {
    fs.writeFileSync(path, contents, { flag: 'wx' });
    ownedFiles.push(path);
}
async function keepDocument() {
    expect(documentRequests).toBe(0);
    expect(await page.evaluate(() => window.reactiveSentinel)).toBe(suffix);
}

try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    await page.evaluate(value => { window.reactiveSentinel = value; }, suffix);
    documentRequests = 0;
    await page.getByRole('link', { name: 'Sayur masuk', exact: true }).filter({ visible: true }).first().click();
    await page.waitForURL(base + '/transaksi/purchase/baru');
    await expect(page.getByTestId('quick-people')).toBeVisible();
    await keepDocument();

    await page.locator('.quick-person').first().click();
    const selectedPerson = await page.locator('.quick-selected strong').innerText();
    await page.getByRole('button', { name: 'Pilih Tomat', exact: true }).click();
    const quantity = page.getByRole('textbox', { name: 'Berat Tomat', exact: true });
    const price = page.getByRole('textbox', { name: 'Harga Tomat', exact: true });
    await quantity.fill('12,5');
    await page.getByRole('button', { name: 'Harga khusus', exact: true }).click();
    await price.fill('5300');

    createProbe(cssFile, ':root { --reactive-probe: before; }');
    await page.evaluate(url => import(/* @vite-ignore */ url), `${hot}/${cssFile}`);
    await expect.poll(() => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--reactive-probe').trim())).toBe('before');
    fs.writeFileSync(cssFile, ':root { --reactive-probe: after; }');
    await expect.poll(() => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--reactive-probe').trim())).toBe('after');
    await keepDocument();

    const beforeRefresh = componentRefreshes;
    createProbe(phpFile, '<?php // Temporary browser QA probe.\n');
    await expect.poll(() => componentRefreshes).toBeGreaterThan(beforeRefresh);
    await expect(quantity).toHaveValue('12,5');
    await expect(price).toHaveValue('5300');
    await expect(page.locator('.quick-selected strong')).toHaveText(selectedPerson);
    await keepDocument();

    const editor = await context.newPage();
    await editor.goto(base + '/transaksi/purchase/baru');
    await editor.getByRole('button', { name: 'Harga harian', exact: true }).click();
    const dialog = editor.getByRole('dialog', { name: 'Harga umum harian' });
    const buyInputs = dialog.locator('input[aria-label^="Harga beli Tomat "]');
    await expect(buyInputs.first()).toBeVisible();
    const nextPrice = String(Number(await buyInputs.first().inputValue() || '5000') + 1);
    for (const input of await buyInputs.all()) await input.fill(nextPrice);
    await dialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click();
    await expect(dialog.getByRole('status')).toBeVisible();
    await editor.close();
    await expect(price).toHaveValue('5300');
    await page.getByRole('button', { name: 'Pakai harga harian', exact: true }).click();
    await expect(price).toHaveValue(Number(nextPrice).toFixed(2));

    const otherTab = await context.newPage();
    await otherTab.goto(base + '/transaksi/purchase/baru');
    await otherTab.getByRole('button', { name: 'Harga harian', exact: true }).click();
    const nextDialog = otherTab.getByRole('dialog', { name: 'Harga umum harian' });
    await expect(nextDialog.locator('input[aria-label^="Harga beli Tomat "]').first()).toBeVisible();
    const polledPrice = String(Number(nextPrice) + 1);
    for (const input of await nextDialog.locator('input[aria-label^="Harga beli Tomat "]').all()) await input.fill(polledPrice);
    await nextDialog.getByRole('button', { name: 'Simpan harga harian', exact: true }).click();
    await expect(nextDialog.getByRole('status')).toBeVisible();
    await otherTab.close();
    await page.bringToFront();
    await expect(price).toHaveValue(Number(polledPrice).toFixed(2), { timeout: 15000 });
    await expect(quantity).toHaveValue('12,5');
    await keepDocument();

    const jsBefore = jsUpdates;
    const now = new Date();
    fs.utimesSync('resources/js/app.js', now, now);
    await expect.poll(() => jsUpdates).toBeGreaterThan(jsBefore);
    await expect(quantity).toHaveValue('12,5');
    await keepDocument();

    createProbe(pageFile, '<!-- Temporary browser QA probe. -->');
    await expect(page.getByTestId('quick-people')).toBeVisible();
    await expect(quantity).toHaveCount(0, { timeout: 10000 });
    await keepDocument();
    await page.getByRole('link', { name: 'Beranda', exact: true }).filter({ visible: true }).first().click();
    await page.waitForURL(base + '/');
    if (!await page.locator('[data-business-chart]').isVisible()) {
        await page.locator('details').filter({ has: page.locator('[data-business-chart]') }).locator('summary').click();
    }
    await expect(page.locator('[data-business-chart]')).toBeVisible();
    await keepDocument();
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ navigation: 'passed', cssHmr: 'passed', jsHmr: 'passed', phpRefresh: 'passed', crossTabPrices: 'passed', preservedInputs: 'passed', bladeNavigation: 'passed', documentReloads: documentRequests, jsErrors: errors }));
} finally {
    await browser.close();
    for (const file of ownedFiles) fs.unlinkSync(file);
}
