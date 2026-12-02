import { chromium, expect } from '@playwright/test';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8013';
const dir = '.impeccable/review/farm-dashboard';
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    await page.goto(base + '/ladang');
    const farm = await page.locator('[name="farm_id"] option').evaluateAll(options => options.map(o => ({ id: o.value, name: o.textContent })).filter(o => o.name.startsWith('Ladang A dashboard')).sort((a, b) => Number(b.id) - Number(a.id))[0]);
    for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(`${base}/ladang?farm_id=${farm.id}`);
        await expect(page.getByRole('heading', { name: 'Dashboard ladang', exact: true })).toBeVisible();
        await page.screenshot({ path: `${dir}/selected-dashboard-${width}.png`, fullPage: true });
        await page.goto(`${base}/master/farms/${farm.id}/edit`);
        await expect(page.getByRole('checkbox', { checked: true })).toHaveCount(2);
        await page.getByLabel('Cari tanaman', { exact: true }).fill('Cabai');
        await expect(page.locator('.farm-plant-options label:visible')).not.toHaveCount(0);
        expect(await page.locator('.farm-plant-options label:visible').allTextContents()).toEqual(expect.arrayContaining([expect.stringContaining('Cabai')]));
        await page.getByLabel('Cari tanaman', { exact: true }).fill('');
        await page.evaluate(() => document.activeElement?.blur());
        await page.getByRole('heading', { name: 'Edit ladang', exact: true }).scrollIntoViewIfNeeded();
        await page.locator('aside.card').screenshot({ path: `${dir}/master-form-${width}.png` });
        await page.goto(base + '/transaksi/harvest/baru');
        await page.getByRole('combobox', { name: 'Ladang', exact: true }).selectOption(farm.id);
        const option = await page.getByRole('combobox', { name: /^Sayur \/ grade/ }).locator('option').evaluateAll(options => options.find(o => o.textContent.includes('Tomat QA ' + document.querySelector('[aria-label="Ladang"]').selectedOptions[0].textContent.split(' ').at(-1)))?.value);
        await page.getByRole('combobox', { name: /^Sayur \/ grade/ }).selectOption(option);
        await page.getByRole('combobox', { name: 'Panen ke baris 1', exact: true }).selectOption('other');
        await page.getByLabel('Nomor panen manual baris 1', { exact: true }).fill('18');
        await expect(page.locator('.form-aside [role="status"]')).toBeHidden();
        await page.evaluate(async () => {
            document.activeElement?.blur();
            scrollTo({ top: 0, behavior: 'instant' });
            await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        });
        await expect(page.getByRole('button', { name: 'Simpan panen', exact: true })).toBeVisible();
        await page.screenshot({ path: `${dir}/own-harvest-${width}.png`, fullPage: true });
        await page.locator('.harvest-fields').evaluate(el => el.scrollIntoView({ block: 'center' }));
        await page.locator('.harvest-fields').screenshot({ path: `${dir}/own-picker-${width}.png` });
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
    }
    expect(errors).toEqual([]);
    fs.writeFileSync(`${dir}/screens-verification.json`, JSON.stringify({ captures: 6, cropSearchWorks: true, ownHarvestManualVisible: true, pageErrors: errors }, null, 2));
    console.log('Six final captures verified: master plants, selected dashboard, own harvest; no page errors.');
} finally {
    await browser.close();
}
