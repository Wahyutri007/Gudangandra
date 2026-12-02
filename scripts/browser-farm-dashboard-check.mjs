import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const env = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview', DB_URL: '', APP_CONFIG_CACHE: 'storage/framework/farm-dashboard-browser-config.php' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-farm-dashboard-browser.php'], { env, encoding: 'utf8' }));
const dir = '.impeccable/review/farm-dashboard';
fs.mkdirSync(dir, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
page.on('dialog', dialog => dialog.accept());
let checks = 0;
const widthCheck = async width => {
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
    await expect(page.locator('main')).not.toContainText('Musim tanam');
    checks++;
};
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    await page.goto(`${base}/master/farms/${fixture.farms[0].id}/edit`);
    await page.getByRole('checkbox', { name: fixture.second.name, exact: true }).check();
    await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    await page.waitForURL(base + '/master/farms');
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const path of ['/master/farms', '/ladang', `/ladang?farm_id=${fixture.farms[0].id}`, '/transaksi/harvest/baru']) {
            await page.goto(base + path);
            await widthCheck(width);
            if (path === '/ladang' && [390, 1440].includes(width)) await page.screenshot({ path: `${dir}/dashboard-${width}.png`, fullPage: true });
            if (path.startsWith('/ladang?')) {
                await expect(page.locator('.farm-financial-table')).toContainText(fixture.farms[0].name);
                await expect(page.locator('.farm-financial-table')).not.toContainText(fixture.farms[1].name);
                await expect(page.locator('.farm-financial-table')).toContainText(fixture.second.name);
            }
        }
    }
    console.log('Master and dashboards: 16 responsive checks passed.');
    await page.goto(base + '/transaksi/purchase/baru');
    await page.getByPlaceholder('Ketik nama supplier atau pembeli').fill(fixture.farmer.name);
    await page.getByRole('button').filter({ hasText: fixture.farmer.name }).first().click();
    await page.getByRole('button', { name: `Pilih ${fixture.product.name}`, exact: true }).click();
    await page.getByLabel(`Berat ${fixture.product.name}`, { exact: true }).fill('2');
    await page.getByLabel(`Harga ${fixture.product.name}`, { exact: true }).fill('10000');
    const picker = page.getByRole('combobox', { name: 'Panen ke baris 1', exact: true });
    await picker.selectOption('15');
    await expect(page.getByLabel('Nomor panen manual baris 1', { exact: true })).toBeHidden();
    await picker.selectOption('other');
    await page.getByLabel('Nomor panen manual baris 1', { exact: true }).fill('17');
    for (const person of [fixture.other_farmer, fixture.farmer]) {
        await page.getByRole('button', { name: 'Ganti nama', exact: true }).click();
        await page.getByPlaceholder('Ketik nama supplier atau pembeli').fill(person.name);
        await page.getByRole('button').filter({ hasText: person.name }).first().click();
        await expect(picker).toHaveValue('1');
        await expect(page.getByLabel('Nomor panen manual baris 1', { exact: true })).toBeHidden();
    }
    await picker.selectOption('other');
    await page.getByLabel('Nomor panen manual baris 1', { exact: true }).fill('17');
    await page.getByLabel(`Harga ${fixture.product.name}`, { exact: true }).fill('10000');
    await page.evaluate(() => document.activeElement?.blur());
    await expect(page.locator('.quick-grand-total')).toHaveText('Rp 20.000,00');
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await widthCheck(width);
        await expect(page.getByLabel('Tanggal transaksi', { exact: true })).toBeVisible();
        if ([390, 1440].includes(width)) {
            await page.screenshot({ path: `${dir}/purchase-${width}.png`, fullPage: true });
            await page.locator('.harvest-fields').evaluate(el => el.scrollIntoView({ block: 'center' }));
            await page.locator('.harvest-fields').screenshot({ path: `${dir}/picker-${width}.png` });
        }
    }
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Tersimpan:' })).toBeVisible();
    console.log('Purchase pick 17 saved; switching context reset picker correctly.');
    for (const number of [16, 17]) {
        await page.goto(base + '/transaksi/harvest/baru');
        await page.getByRole('combobox', { name: 'Ladang', exact: true }).selectOption(String(fixture.farms[0].id));
        await page.getByRole('combobox', { name: /^Sayur \/ grade/ }).selectOption(String(fixture.grade));
        await page.locator('.weighing-panel select').first().selectOption(String(fixture.product.id));
        await page.getByLabel('Kotor (kg)', { exact: true }).fill('1');
        await page.getByLabel('Berat (kg)', { exact: true }).fill('1');
        await page.getByLabel('Biaya per kg (Rp)', { exact: true }).fill('10000');
        await page.getByRole('combobox', { name: 'Panen ke baris 1', exact: true }).selectOption('other');
        await page.getByLabel('Nomor panen manual baris 1', { exact: true }).fill(String(number));
        await page.getByRole('button', { name: /Simpan (panen|& finalisasi)/ }).click();
        await page.waitForURL(/\/nota\/\d+$/);
        await expect(page.locator('main')).toContainText(`Panen ke-${number}`);
        console.log(`Own harvest ${number} saved.`);
    }
    const result = JSON.parse(execFileSync('php', ['scripts/seed-farm-dashboard-browser.php', 'verify', String(fixture.farms[0].id), String(fixture.farmer.id)], { env, encoding: 'utf8' }));
    expect(result.purchase_pick).toBe(17);
    expect(result.own_picks.map(Number)).toEqual([15, 16, 17]);
    expect(result.plants).toBe(2);
    expect(result.totals.production).toBe('400000.00');
    expect(result.totals.harvest).toBe('12.000');
    expect(result.totals.revenue).toBe('60000.00');
    expect(result.totals.profit).toBe('20000.00');
    expect(errors).toEqual([]);
    const verification = { responsiveChecks: checks, ...result, pageErrors: errors };
    fs.writeFileSync(`${dir}/verification.json`, JSON.stringify(verification, null, 2));
    console.log(JSON.stringify(verification));
} finally {
    await page.screenshot({ path: `${dir}/last-page.png`, fullPage: true }).catch(() => {});
    await browser.close();
}
