import { chromium, expect } from '@playwright/test';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8011';
if (new URL(base).origin !== 'http://127.0.0.1:8011') throw Error('Receiving QA requires the isolated preview database/server on port 8011.');
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
let documents = 0;
page.on('pageerror', error => errors.push(error.message));
page.on('request', request => { if (request.resourceType() === 'document') documents++; });
const purchase = base + '/transaksi/purchase/baru';
async function selectGross() {
    await page.getByRole('button', { name: 'Pilih Tomat', exact: true }).click();
    const mode = page.getByRole('combobox', { name: 'Jenis berat Tomat', exact: true });
    await expect(mode).toHaveValue('net');
    await mode.selectOption('gross');
    await expect(page.getByRole('textbox', { name: 'Berat kotor Tomat', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Harga khusus', exact: true }).click();
    await page.getByRole('textbox', { name: 'Harga Tomat', exact: true }).fill('5000');
}

try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    fs.mkdirSync('docs/screenshots', { recursive: true });
    for (const width of [320, 390, 768, 1280]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(purchase);
        await selectGross();
        await page.getByRole('textbox', { name: 'Berat kotor Tomat', exact: true }).fill('100,250');
        await page.getByRole('textbox', { name: 'Berat bersih Tomat', exact: true }).fill('95,125');
        await expect(page.getByTestId('weight-summary-0')).toContainText('5,125 kg');
        await expect(page.locator('.quick-grand-total')).toContainText('475.625');
        const dimensions = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
        expect(dimensions.scroll).toBeLessThanOrEqual(dimensions.width + 1);
        await page.locator('.quick-line').screenshot({ path: `docs/screenshots/receiving-weights-${width}.png` });
        await page.getByRole('textbox', { name: 'Berat bersih Tomat', exact: true }).fill('101');
        await expect(page.getByTestId('weight-summary-0')).toContainText('tidak boleh melebihi');
    }

    await page.goto(purchase);
    await page.locator('.quick-person').first().click();
    await selectGross();
    await page.getByRole('textbox', { name: 'Berat kotor Tomat', exact: true }).fill('13');
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Isi berat bersih');
    await page.getByRole('button', { name: 'Simpan sementara', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Catatan sementara tersimpan');
    const resume = await page.getByRole('link', { name: 'Lanjutkan catatan', exact: true }).getAttribute('href');
    await page.goto(resume);
    await expect(page.getByRole('combobox', { name: 'Jenis berat Tomat', exact: true })).toHaveValue('gross');
    await expect(page.getByRole('textbox', { name: 'Berat kotor Tomat', exact: true })).toHaveValue('13');
    await expect(page.getByRole('textbox', { name: 'Berat bersih Tomat', exact: true })).toHaveValue('');
    await page.getByRole('textbox', { name: 'Berat bersih Tomat', exact: true }).fill('10,125');
    await expect(page.getByTestId('weight-summary-0')).toContainText('2,875 kg');
    await expect(page.locator('.quick-grand-total')).toContainText('50.625');
    documents = 0;
    await page.evaluate(() => { window.receivingProbe = true; });
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('.quick-saved')).toContainText('Siap mencatat transaksi berikutnya');
    expect(documents).toBe(0);
    expect(await page.evaluate(() => window.receivingProbe)).toBe(true);
    const note = await page.getByRole('link', { name: 'Lihat nota', exact: true }).getAttribute('href');
    const detail = await page.request.get(note);
    expect(detail.ok()).toBe(true);
    const html = await detail.text();
    expect(html).toContain('13.000');
    expect(html).toContain('2.875');
    expect(html).toContain('10.125 kg');

    await page.goto(base + '/transaksi/sale/baru');
    await page.getByRole('button', { name: 'Pilih Tomat', exact: true }).click();
    await expect(page.getByRole('combobox', { name: 'Jenis berat Tomat', exact: true })).toHaveCount(0);
    await expect(page.getByRole('textbox', { name: 'Berat Tomat', exact: true })).toBeVisible();
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ responsiveWidths: [320, 390, 768, 1280], liveDifference: 'passed', invalidNet: 'passed', grossDraftResume: 'passed', finalNetValue: 'passed', saleUnchanged: 'passed', documentReloadsOnSave: 0, jsErrors: errors }));
} finally {
    await browser.close();
}
