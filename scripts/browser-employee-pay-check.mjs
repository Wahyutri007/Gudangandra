import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8015';
const env = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-employee-pay-browser.php'], { env, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('docs/screenshots', { recursive: true });
const open = type => page.goto(base + '/transaksi/' + type + '/baru?party=' + fixture.employeeId);
const save = async label => {
    await page.getByRole('button', { name: label, exact: true }).click();
    await page.waitForURL(/\/nota\/\d+$/);
};
let responsiveChecks = 0;
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    for (const amount of ['50000', '60000']) {
        await open('payroll');
        await expect(page.getByRole('combobox', { name: 'Pembayaran gaji', exact: true })).toHaveValue('later');
        await page.getByLabel('Jumlah gaji (Rp)', { exact: true }).fill(amount);
        await save('Simpan gaji');
    }
    await open('payroll_payment');
    await expect(page.getByLabel('Jumlah uang (Rp)', { exact: true })).toHaveValue('110000.00');
    await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('110001');
    await page.getByRole('button', { name: 'Simpan pengambilan gaji', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('melebihi');
    await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill('30000');
    await save('Simpan pengambilan gaji');
    await open('payroll');
    await page.getByLabel('Jumlah gaji (Rp)', { exact: true }).fill('40000');
    await page.getByRole('combobox', { name: 'Pembayaran gaji', exact: true }).selectOption('now');
    await save('Simpan gaji');
    for (const [type, amount, label] of [['employee_advance', '10000', 'Simpan kasbon karyawan'], ['employee_repayment', '4000', 'Simpan pelunasan karyawan']]) {
        await open(type);
        await page.getByLabel('Jumlah uang (Rp)', { exact: true }).fill(amount);
        await save(label);
    }
    const paths = [
        ...['payroll', 'payroll_payment', 'employee_advance', 'employee_repayment'].map(type => [type, '/transaksi/' + type + '/baru?party=' + fixture.employeeId]),
        ...['customer_receipt', 'farmer_payment', 'expense', 'advance', 'farmer_repayment'].map(type => [type, '/transaksi/' + type + '/baru']),
        ['employees', '/master/employees?q=' + encodeURIComponent(fixture.employee)],
        ['employee-book', '/buku-besar/' + fixture.employeeId],
    ];
    for (const width of [320, 390, 768, 1024, 1440, 1920]) {
        await page.setViewportSize({ width, height: width < 600 ? 844 : 1000 });
        for (const [name, path] of paths) {
            const response = await page.goto(base + path);
            expect(response.status()).toBe(200);
            await page.locator('main h1').waitFor();
            await page.evaluate(() => document.fonts.ready);
            expect(await page.locator('select').evaluateAll(nodes => nodes.filter(node => node.getAttribute('wire:model') === 'form.cash_account_id').length)).toBe(0);
            expect(await page.evaluate(() => document.documentElement.scrollWidth), name + ' at ' + width).toBeLessThanOrEqual(width + 1);
            if (['payroll', 'payroll_payment', 'employees'].includes(name) && [390, 768, 1440].includes(width)) {
                await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); });
                await page.waitForFunction(() => window.scrollY === 0);
                await page.screenshot({ path: 'docs/screenshots/employee-' + name + '-' + width + '.png' });
            }
            responsiveChecks++;
        }
    }
    await open('payroll_payment');
    await expect(page.getByLabel('Jumlah uang (Rp)', { exact: true })).toHaveValue('80000.00');
    await save('Simpan pengambilan gaji');
    const after = JSON.parse(execFileSync('php', ['scripts/seed-employee-pay-browser.php', 'verify', String(fixture.employeeId), String(fixture.cashId)], { env, encoding: 'utf8' }));
    expect(after.wages).toBe('0.00');
    expect(after.loan).toBe('6000.00');
    expect(after.cashMovement).toBe('-156000.00');
    expect(after.wageCost).toBe('150000.00');
    expect(errors).toEqual([]);
    const result = { responsiveChecks, savedWagesThenTaken: 'passed', directPay: 'passed', partialAndFullWithdrawal: 'passed', separateLoan: 'passed', noAccountPicker: true, pageErrors: errors };
    fs.writeFileSync('.tools/employee-browser.json', JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
