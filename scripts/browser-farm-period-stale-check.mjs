import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const env = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '', APP_CONFIG_CACHE: 'storage/framework/farm-period-browser-config.php' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-farm-period-browser.php'], { env, encoding: 'utf8' }));
const farm = fixture.farms[0];
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext();
const management = await context.newPage();
const errors = [];
context.on('page', page => page.on('pageerror', error => errors.push(error.message)));
const selectFarm = async page => {
    const response = page.waitForResponse(r => /livewire.*update/.test(r.url()) && r.request().method() === 'POST');
    await page.getByRole('combobox', { name: 'Ladang', exact: true }).selectOption(String(farm.id));
    expect((await response).ok()).toBe(true);
    await expect.poll(() => page.locator('[wire\\:name="transaction-form"]').evaluate(el => window.Livewire.find(el.getAttribute('wire:id')).$get('form.farm_period_id'))).toBe(farm.period);
};
try {
    await management.goto(base + '/login');
    await management.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await management.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await management.getByRole('button', { name: 'Masuk', exact: true }).click();
    await management.waitForURL(base + '/');
    const harvest = await context.newPage();
    const expense = await context.newPage();
    await harvest.goto(base + '/transaksi/harvest/baru');
    await selectFarm(harvest);
    await harvest.getByLabel('Kotor (kg)', { exact: true }).fill('10');
    await harvest.getByLabel('Berat (kg)', { exact: true }).fill('10');
    await harvest.getByLabel('Biaya per kg (Rp)', { exact: true }).fill('1000');
    await harvest.getByRole('combobox', { name: 'Panen ke baris 1', exact: true }).selectOption('15');
    await expense.goto(base + '/transaksi/farm_expense/baru');
    await selectFarm(expense);
    await expense.getByRole('combobox', { name: 'Kategori biaya', exact: true }).selectOption({ label: 'Bibit' });
    await expense.getByLabel('Nominal (Rp)', { exact: true }).fill('20000');
    await management.goto(`${base}/ladang/${farm.id}/periode/${farm.period}/tutup`);
    await management.getByRole('button', { name: 'Tutup panen periode ini', exact: true }).click();
    await management.waitForURL(/\/master\/farms/);
    await management.goto(`${base}/ladang/${farm.id}/tanam-baru`);
    await management.getByRole('checkbox', { name: fixture.products[0].name, exact: true }).check();
    await management.getByRole('button', { name: 'Mulai periode tanam', exact: true }).click();
    await management.waitForURL(/\/master\/farms/);
    await management.goto(base + '/transaksi/farm_expense/baru');
    await management.getByRole('combobox', { name: 'Ladang', exact: true }).selectOption(String(farm.id));
    await management.getByRole('combobox', { name: 'Kategori biaya', exact: true }).selectOption({ label: 'Bibit' });
    await management.getByLabel('Nominal (Rp)', { exact: true }).fill('50000');
    await management.getByRole('button', { name: 'Simpan biaya', exact: true }).click();
    await management.waitForURL(/\/nota\/\d+$/);
    for (const [page, button] of [[harvest, 'Simpan panen'], [expense, 'Simpan biaya']]) {
        await page.getByRole('button', { name: button, exact: true }).click();
        await expect(page.getByRole('alert')).toContainText('Periode ladang berubah sejak formulir dibuka');
    }
    const result = JSON.parse(execFileSync('php', ['scripts/seed-farm-period-browser.php', 'verify', String(farm.id)], { env, encoding: 'utf8' }));
    expect(result.totals['1'].production).toBe('100000.00');
    expect(result.totals['1'].harvest).toBe('0.000');
    expect(result.totals['2'].production).toBe('50000.00');
    expect(result.totals['2'].wip).toBe('50000.00');
    expect(result.totals['2'].harvest).toBe('0.000');
    expect(errors).toEqual([]);
    fs.writeFileSync('.impeccable/review/farm-period/stale-verification.json', JSON.stringify({ staleHarvestRejected: true, staleExpenseRejected: true, ...result, errors }, null, 2));
    console.log('Browser: old harvest and cost tabs rejected after same-day replanting; new-period WIP stays Rp50,000; no stock added.');
} finally {
    await browser.close();
}
