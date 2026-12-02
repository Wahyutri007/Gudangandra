import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012';
if (!/^http:\/\/127\.0\.0\.1:801[25]$/.test(base)) throw Error('Use an isolated preview server on port 8012 or 8015.');
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-operations-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('docs/screenshots', { recursive: true });

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);
    let responsiveChecks = 0;
    for (const width of [320, 390, 768, 1024, 1440, 1920]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(`${base}/master/farmers?q=${encodeURIComponent(fixture.farmer)}`);
        await expect(page.locator('main')).toContainText('50.000,00');
        await expect(page.locator('main')).toContainText('15.000,00');
        const dimensions = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
        expect(dimensions.scroll).toBeLessThanOrEqual(width + 1);
        if (width < 1200) await page.getByRole('button', { name: 'Buka menu navigasi', exact: true }).click();
        const navigation = page.locator('#main-navigation');
        await expect(navigation.getByRole('link', { name: 'Beranda', exact: true })).toBeVisible();
        await expect(navigation.locator('.brand-name')).toBeVisible();
        await expect(navigation.getByRole('link', { name: 'Data & saldo petani', exact: true })).toBeVisible();
        await navigation.locator('summary').filter({ hasText: 'Operasional gudang' }).click();
        await expect(navigation.getByRole('link', { name: 'Biaya & kebutuhan', exact: true })).toBeVisible();
        const clipped = await navigation.locator('summary, .nav-submenu .nav-link:visible').evaluateAll(elements => elements.filter(element => element.scrollWidth > element.clientWidth + 1).map(element => element.textContent));
        expect(clipped).toEqual([]);
        await page.screenshot({ path: `docs/screenshots/operations-navigation-${width}.png` });
        responsiveChecks++;
    }
    await page.goto(`${base}/buku-besar/${fixture.farmerId}`);
    await expect(page.locator('main')).toContainText('Beli pupuk kebun cabai');
    await expect(page.locator('main')).toContainText('Keperluan tidak diisi');
    await page.screenshot({ path: 'docs/screenshots/operations-farmer-detail.png' });
    await page.setViewportSize({ width: 390, height: 1000 });
    await page.getByRole('button', { name: 'Buka menu navigasi', exact: true }).click();
    await page.locator('#main-navigation summary').filter({ hasText: 'Gaji & karyawan' }).click();
    await page.locator('#main-navigation').getByRole('link', { name: 'Catat gaji', exact: true }).click();
    await page.waitForURL(`${base}/transaksi/payroll/baru`);
    await expect(page.getByRole('button', { name: 'Buka menu navigasi', exact: true })).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByLabel('Jumlah gaji (Rp)', { exact: true })).toBeVisible();

    await page.setViewportSize({ width: 390, height: 1000 });
    await page.goto(`${base}/transaksi/expense/baru`);
    await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('5000');
    await page.getByText('Tambah keperluan lainnya', { exact: true }).click();
    const need = `Beli goni dan peti ${fixture.suffix}`;
    await page.getByLabel('Nama keperluan baru', { exact: true }).fill(need);
    await page.getByRole('button', { name: 'Tambah keperluan', exact: true }).click();
    await expect(page.getByRole('combobox', { name: 'Untuk keperluan apa?', exact: true })).toHaveValue(/\d+/);
    await expect(page.locator('[wire\\:model="form.cash_account_id"]')).toHaveCount(0);
    await expect(page.getByRole('combobox', { name: 'Untuk keperluan apa?', exact: true }).locator('option:checked')).toHaveText(need);
    await page.getByRole('button', { name: 'Simpan pengeluaran', exact: true }).click();
    await page.waitForURL(/\/nota\/\d+$/);

    await page.goto(`${base}/transaksi/customer_receipt/baru?party=${fixture.customerId}`);
    await page.locator('summary').filter({ hasText: 'Potongan toke' }).click();
    await page.getByLabel('Potongan toke (Rp)', { exact: true }).fill('200');
    await page.getByRole('button', { name: 'Isi jumlah pelunasan', exact: true }).click();
    await expect(page.getByLabel('Jumlah uang (Rp)', { exact: true })).toHaveValue('69800.00');
    await page.getByLabel('Alasan potongan / catatan (opsional)', { exact: true }).fill('Kesepakatan: banyak sayur belum terjual');
    await expect(page.locator('[wire\\:model="form.cash_account_id"]')).toHaveCount(0);
    await expect(page.locator('.money-balance')).toContainText('70.000,00');
    await page.getByRole('button', { name: 'Simpan uang diterima', exact: true }).click();
    await page.waitForURL(/\/nota\/\d+$/);
    await expect(page.locator('aside.card')).toContainText('Potongan toke');
    await page.screenshot({ path: 'docs/screenshots/operations-toke-discount.png' });
    const final = JSON.parse(execFileSync('php', ['scripts/seed-operations-browser.php', 'verify', String(fixture.purchase), String(fixture.customerId)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(final).toEqual({ farmer_payable: '50000.00', farmer_debt: '15000.00', customer_due: '0.00' });

    for (const [type, amount, saveLabel] of [
        ['farmer_payment', '10000', 'Simpan pembayaran petani'],
        ['advance', '1000', 'Simpan kasbon'],
        ['farmer_repayment', '2000', 'Simpan pelunasan'],
    ]) {
        await page.goto(`${base}/transaksi/${type}/baru?party=${fixture.farmerId}`);
        await expect(page.getByRole('button', { name: /^Lanjut:/ })).toHaveCount(0);
        await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill(amount);
        await expect(page.locator('[wire\\:model="form.cash_account_id"]')).toHaveCount(0);
        await page.getByRole('button', { name: saveLabel, exact: true }).click();
        await page.waitForURL(/\/nota\/\d+$/);
    }
    await page.goto(`${base}/transaksi/farmer_payment/baru?party=${fixture.farmerId}`);
    await expect(page.getByLabel('Jumlah uang (Rp)', { exact: true })).toHaveValue('40000.00');
    await page.goto(`${base}/transaksi/farmer_repayment/baru?party=${fixture.farmerId}`);
    await expect(page.getByLabel('Jumlah uang (Rp)', { exact: true })).toHaveValue('14000.00');
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ ok: true, responsiveChecks, customExpense: true, farmerDetails: true, payrollVisible: true, discount: '200.00', beforeFarmerPayments: final, farmerPayableAfter: '40000.00', farmerDebtAfter: '14000.00', directMoneyActivities: 5, consoleErrors: 0 }, null, 2));
} finally {
    await browser.close();
}
