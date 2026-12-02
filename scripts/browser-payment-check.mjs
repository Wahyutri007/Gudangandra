import { chromium, expect } from '@playwright/test';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8011';
if (!/^http:\/\/127\.0\.0\.1:801[12]$/.test(base)) {
    throw new Error('Use an isolated preview server on port 8011 or 8012.');
}

const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 390, height: 900 } });
const errors = [];
page.on('pageerror', error => errors.push(error.message));

async function stage(step) {
    await expect(page.locator('.wizard-heading .eyebrow')).toHaveText(new RegExp(`Langkah ${step} dari`));
}

async function next(step) {
    await page.getByRole('button', { name: /^Lanjut:/ }).click();
    await stage(step);
}

async function farmer() {
    await page.getByPlaceholder('Ketik nama, lalu pilih di bawah').fill('Pak Ahmad');
    await page.locator('.party-option').filter({ hasText: 'Pak Ahmad' }).first().click();
    await expect(page.locator('.selected-party')).toContainText('Pak Ahmad');
    await next(2);
}

async function insufficientCash(step) {
    await page.getByRole('button', { name: /^Lanjut:/ }).click();
    await expect(page.getByRole('alert')).toContainText('Saldo kas/rekening yang dipilih tidak cukup');
    await stage(step);
}

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);

    await page.goto(`${base}/transaksi/purchase/baru`);
    await farmer();
    await page.getByRole('button', { name: 'Pilih Tomat', exact: true }).click();
    await next(3);
    await page.getByRole('textbox', { name: 'Berat Tomat', exact: true }).fill('1');
    await page.getByRole('textbox', { name: 'Harga Tomat', exact: true }).fill('99999999999');
    await next(4);
    await page.getByRole('radio', { name: 'Lunas', exact: true }).check();
    await insufficientCash(4);
    await page.getByRole('radio', { name: 'Bayar nanti', exact: true }).check();
    await next(5);

    for (const type of ['advance', 'farmer_payment']) {
        await page.goto(`${base}/transaksi/${type}/baru`);
        await farmer();
        await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('99999999999');
        await insufficientCash(2);
    }

    await page.goto(`${base}/transaksi/expense/baru`);
    await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('99999999999');
    await page.getByRole('combobox', { name: /Untuk keperluan apa/ }).selectOption({ label: 'Transportasi' });
    await insufficientCash(1);

    expect(errors).toEqual([]);
    console.log(JSON.stringify({
        ok: true,
        paymentChecks: 4,
        unpaidPurchaseReachesReview: true,
        savedTransactions: 0,
        consoleErrors: errors.length,
    }, null, 2));
} finally {
    await browser.close();
}
