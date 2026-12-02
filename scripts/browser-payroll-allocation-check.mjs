import { chromium, devices, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8015';
const env = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-payroll-allocation-browser.php'], { env, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
const page = await context.newPage();
await page.routeWebSocket(/127\\.0\\.0\\.1:5173/, socket => socket.close());
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const open = type => page.goto(base + '/transaksi/' + type + '/baru?party=' + fixture.employeeId);
const save = async name => {
    await page.getByRole('button', { name, exact: true }).click();
    await page.waitForURL(/\/nota\/\d+$/);
};
const reportPath = mode => '/laporan?mode=' + mode + '&party_id=' + fixture.employeeId;
let responsiveChecks = 0;
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    for (const [allocation, amount, paid] of [['warehouse', '100000', '0'], ['farm_warehouse', '60000', '10000'], ['farm', '90000', '30000']]) {
        await open('payroll');
        await page.getByLabel('Jenis gaji & penanggung biaya', { exact: true }).selectOption(allocation);
        await page.getByLabel('Jumlah gaji (Rp)', { exact: true }).fill(amount);
        if (allocation !== 'warehouse') {
            await page.getByRole('button', { name: 'Simpan gaji', exact: true }).click();
            await expect(page.getByRole('alert')).toContainText('Pilih ladang');
            await page.getByLabel('Ladang tempat bekerja', { exact: true }).selectOption(String(fixture.farmId));
            await page.getByRole('combobox', { name: 'Pembayaran gaji', exact: true }).selectOption('part');
            await page.getByLabel('Dibayar sekarang (Rp)', { exact: true }).fill(paid);
        }
        await save('Simpan gaji');
    }
    await open('payroll_payment');
    await expect(page.getByLabel('Jumlah uang (Rp)', { exact: true })).toHaveValue('210000.00');
    await expect(page.getByLabel('Jenis gaji & penanggung biaya', { exact: true })).toHaveCount(0);
    await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('180000');
    await save('Simpan pengambilan gaji');
    const after = JSON.parse(execFileSync('php', ['scripts/seed-payroll-allocation-browser.php', 'verify', String(fixture.employeeId)], { env, encoding: 'utf8' }));
    expect(after.cashMovement).toBe('-220000.00');
    expect(after.warehouseCost).toBe('160000.00');
    expect(after.farmCost).toBe('90000.00');
    expect(after.wages).toBe('-30000.00');
    expect(after.cashIds.map(Number)).toEqual([Number(fixture.cashId)]);
    expect(after.warehouse.reduce((sum, row) => sum + Number(row.due), 0)).toBe(0);
    expect(after.farm[0].due).toBe('30000.00');
    const paths = [
        ['payroll', '/transaksi/payroll/baru?party=' + fixture.employeeId],
        ['warehouse-report', reportPath('payroll_warehouse')],
        ['farm-report', reportPath('payroll_farm')],
        ['farm-costs', '/laporan?mode=farms&q=' + encodeURIComponent('Kebun pembebanan QA')],
    ];
    for (const [width, height] of [[320,568],[375,812],[430,932],[768,1024],[1366,768],[1920,1080]]) {
        await page.setViewportSize({ width, height });
        for (const [name, path] of paths) {
            const response = await page.goto(base + path);
            expect(response.status()).toBe(200);
            await page.locator('main h1').waitFor();
            await page.evaluate(() => document.fonts.ready);
            if (name === 'payroll') {
                await page.getByLabel('Jenis gaji & penanggung biaya', { exact: true }).selectOption('farm');
                await page.getByLabel('Ladang tempat bekerja', { exact: true }).selectOption(String(fixture.farmId));
                await page.getByLabel('Jumlah gaji (Rp)', { exact: true }).fill('50000');
                await page.getByRole('combobox', { name: 'Pembayaran gaji', exact: true }).selectOption('part');
                await page.getByLabel('Dibayar sekarang (Rp)', { exact: true }).fill('10000');
                await expect(page.locator('.money-balance')).toContainText('Rp 10.000,00');
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth), name + ' width ' + width).toBeLessThanOrEqual(width + 1);
            expect(await page.locator('select[wire\\:model="form.cash_account_id"]').count()).toBe(0);
            if (name.includes('report')) {
                await expect(page.locator('main')).toContainText(fixture.employee);
                await expect(page.locator('table')).toContainText(name === 'warehouse-report' ? 'Operasional gudang' : 'Ladang sendiri');
            }
            if ([375,768,1366].includes(width)) {
                await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); });
                await page.screenshot({ path: 'docs/screenshots/payroll-allocation-' + name + '-' + width + '.png', fullPage: true });
            }
            responsiveChecks++;
        }
        if (width < 1000) {
            await page.getByRole('button', { name: 'Buka menu navigasi', exact: true }).click();
            await expect(page.locator('.sidebar')).toBeVisible();
            await page.getByRole('button', { name: 'Tutup menu navigasi', exact: true }).click();
        }
    }
    for (const device of ['iPhone 13', 'Pixel 7']) {
        const mobileContext = await browser.newContext({ ...devices[device], storageState: await context.storageState() });
        const mobilePage = await mobileContext.newPage();
        mobilePage.on('pageerror', error => errors.push(error.message));
        await mobilePage.goto(base + reportPath('payroll_farm'));
        await expect(mobilePage.locator('table')).toContainText('Ladang sendiri');
        expect(await mobilePage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
        await mobileContext.close();
        responsiveChecks++;
    }
    expect(errors).toEqual([]);
    const result = { responsiveChecks, allocationAndFIFO: 'passed', costReports: 'passed', oneWarehouseCash: true, pageErrors: errors };
    fs.writeFileSync('.tools/payroll-allocation-browser.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
