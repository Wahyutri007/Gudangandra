import { chromium, devices, expect } from '@playwright/test';
import fs from 'node:fs';

// This account and server belong to gudangandra_preview, not the business database.
const base = 'http://127.0.0.1:8017';
const output = '.impeccable/review/app-redesign';
fs.mkdirSync(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
const page = await context.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const checks = [];
const failures = [];
const flowsOnly = Boolean(process.env.APP_UI_FLOWS_ONLY);
const settle = async () => {
    await page.evaluate(async () => {
        await document.fonts.ready;
        await Promise.allSettled([...document.images].filter(img => img.getBoundingClientRect().top < innerHeight && img.getBoundingClientRect().bottom > 0).map(img => img.decode()));
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        await Promise.allSettled([...document.querySelectorAll('.sidebar')].flatMap(el => el.getAnimations()).map(animation => animation.finished));
    });
};
const audit = async label => {
    await settle();
    const result = await page.evaluate(() => {
        const shown = el => el.getClientRects().length && !el.closest('[inert]') && getComputedStyle(el).visibility !== 'hidden';
        const chart = document.querySelector('[data-business-chart]');
        return {
            width: innerWidth,
            content: document.documentElement.scrollWidth,
            font: getComputedStyle(document.body).fontFamily,
            chart: chart ? {
                hidden: Boolean(chart.closest('details:not([open])')),
                top: chart.getBoundingClientRect().top,
                height: chart.getBoundingClientRect().height,
                font: chart.getContext('2d').font,
                painted: chart.getContext('2d').getImageData(0, 0, chart.width, chart.height).data.some((value, index) => index % 4 === 3 && value > 0),
                points: JSON.parse(chart.dataset.values).length,
            } : null,
            viewportHeight: innerHeight,
            inputs: [...document.querySelectorAll('.workspace .field input:not([type=checkbox]):not([type=radio]):not([type=file]), .workspace .field select')].filter(shown).map(el => ({ name: el.getAttribute('aria-label') || el.closest('label')?.textContent.trim().slice(0, 45), font: parseFloat(getComputedStyle(el).fontSize), height: el.getBoundingClientRect().height })),
            nav: [...document.querySelectorAll('.bottom-nav a')].filter(shown).map(el => ({ width: el.getBoundingClientRect().width, height: el.getBoundingClientRect().height })),
            overflow: [...document.querySelectorAll('.workspace *')].filter(shown).filter(el => el.getBoundingClientRect().right > innerWidth + 1).slice(0, 15).map(el => ({ tag: el.tagName, class: el.className, text: el.textContent.trim().slice(0, 60), right: el.getBoundingClientRect().right })),
        };
    });
    if (result.content > result.width + 1) {
        await page.screenshot({ path: `${output}/failure-${label}.png` });
        console.log(JSON.stringify({ label, overflow: result.overflow }, null, 2));
    }
    if (result.content > result.width + 1) failures.push({ label, kind: 'overflow', width: result.content, elements: result.overflow });
    if (!result.font.includes('Inter')) failures.push({ label, kind: 'font', value: result.font });
    if (result.chart && (result.chart.hidden || result.chart.height < 180 || !result.chart.painted || !result.chart.font.includes('Inter') || result.chart.points !== 7)) {
        failures.push({ label, kind: 'chart visibility, font or data', value: result.chart });
    }
    if (result.width < 1200) {
        const fields = result.inputs.filter(el => el.font < 16 || el.height < 44);
        if (fields.length) failures.push({ label, kind: 'touch fields', fields });
        const nav = result.nav.filter(el => el.width < 44 || el.height < 44);
        if (nav.length) failures.push({ label, kind: 'navigation', nav });
    }
    checks.push({ label, width: result.width, inputs: result.inputs.length });
};
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');

    const routes = [
        ['home', '/'], ['menu', '/menu'], ['receiving', '/transaksi/purchase/baru'],
        ['dispatch', '/transaksi/sale/baru'], ['stock', '/stok'], ['reports', '/laporan'],
        ['farmers', '/master/farmers'], ['vegetables', '/master/products'], ['prices', '/master/prices'],
        ['payroll', '/transaksi/payroll/baru'], ['expense', '/transaksi/expense/baru'],
        ['farms', '/master/farms'], ['farm-report', '/ladang'], ['forecast', '/prediksi'],
    ];
    // Resolve the report route from the application's own menu instead of guessing a URL.
    await page.goto(base + '/menu');
    routes.find(([name]) => name === 'farm-report')[1] = new URL(await page.locator('.pos-menu').getByRole('link', { name: /^Laporan ladang/ }).getAttribute('href')).pathname;
    const viewports = flowsOnly ? [] : [[320, 568], [390, 844], [430, 932], [768, 1024], [1024, 768], [1366, 768], [1920, 1080]];
    for (const [width, height] of viewports) {
        await page.setViewportSize({ width, height });
        for (const [name, path] of routes) {
            const response = await page.goto(base + path);
            expect(response.ok(), `${path}: ${response.status()}`).toBe(true);
            await audit(`${name}-${width}`);
            if ([390, 768].includes(width)) {
                await page.evaluate(() => scrollTo(0, 0));
                await page.screenshot({ path: `${output}/${name}-${width}.png` });
            }
        }
        console.log(JSON.stringify({ width, checked: checks.length, failures: failures.length }));
    }
    if (!flowsOnly) fs.writeFileSync(`${output}/layout-findings.json`, JSON.stringify(failures, null, 2));
    expect(failures).toEqual([]);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/');
    await expect(page.locator('.home-shortcuts')).toHaveCount(0);
    await expect(page.locator('.pos-welcome p')).toBeVisible();
    await expect(page.locator('.favorite-menu-panel.is-compact')).toBeVisible();
    await expect(page.locator('.pos-home-grid')).not.toContainText('Sisa gudang hari ini');
    await page.getByRole('button', { name: 'Buka menu navigasi', exact: true }).click();
    await expect(page.locator('.sidebar')).toHaveClass(/is-open/);
    await expect.poll(() => page.locator('.app-main').evaluate(el => el.inert)).toBe(true);
    await page.keyboard.press('Escape');
    await expect(page.locator('.sidebar')).not.toHaveClass(/is-open/);
    await expect(page.getByRole('button', { name: 'Buka menu navigasi', exact: true })).toBeFocused();
    await page.locator('.bottom-nav').getByRole('link', { name: 'Masuk', exact: true }).click();
    await expect(page).toHaveURL(base + '/transaksi/purchase/baru');
    await expect(page.locator('.bottom-nav')).toBeHidden();
    await page.getByRole('button', { name: 'Simpan sayur masuk', exact: true }).click();
    await expect(page.locator('[role=alert]').first()).toBeVisible();
    await audit('receiving-validation-390');
    await page.screenshot({ path: `${output}/receiving-validation-390.png` });

    await page.getByRole('button', { name: 'Harga beli hari ini', exact: true }).click();
    await expect(page.locator('.daily-price-dialog')).toBeVisible();
    await audit('price-sheet-390');
    const sheet = await page.locator('.daily-price-dialog').boundingBox();
    expect(sheet.x).toBeGreaterThanOrEqual(0);
    expect(sheet.x + sheet.width).toBeLessThanOrEqual(391);
    expect(sheet.y).toBeGreaterThanOrEqual(0);
    await page.screenshot({ path: `${output}/price-sheet-390.png` });
    await page.getByRole('button', { name: 'Tutup pengaturan harga', exact: true }).click();
    await expect(page.locator('.daily-price-dialog')).toBeHidden();
    await page.locator('.quick-notes summary').click();
    await page.locator('.quick-notes textarea').fill('Pemeriksaan tampilan saja, tidak disimpan.');
    await page.evaluate(() => scrollTo(0, document.documentElement.scrollHeight));
    const clearance = await page.evaluate(() => ({ field: document.querySelector('.quick-notes textarea').getBoundingClientRect().bottom, dock: document.querySelector('.quick-actions').getBoundingClientRect().top }));
    expect(clearance.field, 'last field above save dock').toBeLessThanOrEqual(clearance.dock);

    await page.goto(base + '/stok');
    await expect(page.locator('.inventory-filter-disclosure')).not.toHaveAttribute('open');
    await page.locator('.inventory-filter-summary').click();
    await expect(page.getByLabel('Dari tanggal', { exact: true })).toBeVisible();
    await audit('stock-expanded-390');
    await page.getByRole('searchbox', { name: 'Cari stok', exact: true }).fill('Tomat');
    await page.getByRole('button', { name: 'Terapkan filter', exact: true }).click();
    await expect(page).toHaveURL(/q=Tomat/);
    await expect(page.locator('input[name=q]')).toHaveValue('Tomat');
    await audit('stock-filtered-390');

    await page.goto(base + '/master/farmers');
    const firstFarmer = page.locator('.party-record').first();
    await firstFarmer.locator('summary').click();
    await expect(firstFarmer.getByRole('link', { name: 'Siapkan pesan WhatsApp', exact: true })).toBeVisible();
    await firstFarmer.locator('summary').click();
    await page.locator('.mobile-add-action').click();
    await expect(page.getByLabel('Nama petani', { exact: true })).toBeVisible();
    await audit('farmer-editor-390');
    await page.screenshot({ path: `${output}/farmer-editor-390.png` });

    const loginContext = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const loginPage = await loginContext.newPage();
    await loginPage.goto(base + '/login');
    await loginPage.evaluate(() => document.fonts.ready);
    await loginPage.screenshot({ path: `${output}/login-390.png` });
    expect(await loginPage.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(391);
    await loginContext.close();

    for (const device of ['iPhone 13', 'Pixel 7']) {
        const mobileContext = await browser.newContext({ ...devices[device], storageState: await context.storageState() });
        const mobilePage = await mobileContext.newPage();
        await mobilePage.goto(base + '/');
        await mobilePage.evaluate(() => document.fonts.ready);
        const dimensions = await mobilePage.evaluate(() => ({ width: innerWidth, content: document.documentElement.scrollWidth }));
        expect(dimensions.content, device).toBeLessThanOrEqual(dimensions.width + 1);
        await mobilePage.screenshot({ path: `${output}/${device.replaceAll(' ', '-')}.png` });
        await mobileContext.close();
        checks.push({ label: device, width: dimensions.width });
    }
    await page.locator('.bottom-nav').getByRole('link', { name: 'Beranda', exact: true }).click();
    await expect(page.locator('[data-business-chart]')).toBeVisible();
    await audit('home-after-navigation-390');
    const chartBox = await page.locator('[data-business-chart]').boundingBox();
    await page.mouse.move(chartBox.x + chartBox.width * .37, chartBox.y + chartBox.height * .45);
    await page.screenshot({ path: `${output}/home-chart-tooltip-390.png` });
    expect(failures).toEqual([]);
    expect(errors).toEqual([]);
    fs.writeFileSync(`${output}/${flowsOnly ? 'flow-results' : 'results'}.json`, JSON.stringify({ ok: true, checks, errors }, null, 2));
    console.log(JSON.stringify({ ok: true, checks: checks.length, screenshots: output }, null, 2));
} finally {
    await browser.close();
}
