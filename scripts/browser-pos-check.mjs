import { chromium, expect } from '@playwright/test';
import fs from 'node:fs';

// Use only the dedicated gudangandra_preview server and seed-pos-browser.php accounts.
const base = 'http://127.0.0.1:8017';
const output = '.impeccable/review/pos-app';
fs.mkdirSync(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const errors = [];
const checks = [];
const login = async (role) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill(`${role}-pos@gudangandra.test`);
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/');
    return page;
};
const audit = async (page, label) => {
    await page.evaluate(() => document.fonts.ready);
    const layout = await page.evaluate(() => ({
        width: innerWidth, content: document.documentElement.scrollWidth,
        font: getComputedStyle(document.body).fontFamily,
        buttons: [...document.querySelectorAll('.favorite-pin')].filter(el => el.getClientRects().length)
            .map(el => ({ width: el.getBoundingClientRect().width, height: el.getBoundingClientRect().height })),
        icons: [...document.querySelectorAll('.favorite-open > .icon')].filter(el => el.getClientRects().length)
            .map(el => { const css = getComputedStyle(el); return el.getBoundingClientRect().width - parseFloat(css.paddingLeft) - parseFloat(css.paddingRight); }),
    }));
    expect(layout.content, label).toBeLessThanOrEqual(layout.width + 1);
    expect(layout.font).toContain('Inter');
    expect(layout.buttons.every(button => button.width >= 44 && button.height >= 44)).toBe(true);
    expect(layout.icons.every(width => width >= 18), `${label}: favorite icons remain visible inside their padding`).toBe(true);
    await page.screenshot({ path: `${output}/${label}.png` });
    checks.push(label);
};

try {
    const admin = await login('admin');
    await expect(admin.locator('.header-role')).toHaveText('Admin');
    await expect(admin.locator('.pos-money')).toContainText('Uang tersedia');
    await expect(admin.locator('.pos-unpaid')).toContainText('Pembeli belum bayar');
    await expect(admin.locator('.workspace')).not.toContainText('Sisa gudang hari ini');
    await expect(admin.locator('.bottom-nav a')).toHaveText(['Beranda', 'Masuk', 'Kirim', 'Favorit', 'Menu']);
    await admin.locator('.bottom-nav').getByRole('link', { name: 'Favorit', exact: true }).click();
    await expect(admin).toHaveURL(base + '/favorit');
    await admin.getByRole('button', { name: 'Tambah Sayur kembali ke favorit', exact: true }).click();
    await expect(admin.getByRole('button', { name: 'Hapus Sayur kembali dari favorit', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await expect(admin.getByRole('status')).toContainText('Pilihan favorit tersimpan.');
    await admin.reload();
    await expect(admin.getByRole('button', { name: 'Hapus Sayur kembali dari favorit', exact: true })).toBeVisible();
    await admin.getByRole('searchbox', { name: 'Cari menu favorit', exact: true }).fill('sayur kembali');
    await expect(admin.locator('.favorite-item:visible')).toHaveCount(1);
    await admin.getByRole('searchbox', { name: 'Cari menu favorit', exact: true }).clear();
    await audit(admin, 'admin-favorites-390');
    await admin.locator('.bottom-nav').getByRole('link', { name: 'Beranda', exact: true }).click();
    await expect(admin.locator('.favorite-grid').getByRole('link', { name: 'Sayur kembali', exact: true })).toBeVisible();
    await admin.locator('[data-business-chart]').scrollIntoViewIfNeeded();
    await expect(admin.locator('[data-business-chart]')).toBeVisible();
    await audit(admin, 'admin-chart-390');
    checks.push('admin favorite persists after reload and navigation');

    const cashier = await login('cashier');
    await expect(cashier.locator('.header-role')).toHaveText('Kasir');
    await expect(cashier.locator('.pos-money, [data-business-chart]')).toHaveCount(0);
    await expect(cashier.locator('.favorite-grid .favorite-open')).toHaveText(['Sayur masuk', 'Kirim sayur', 'Sayur kembali', 'Catat panen']);
    await audit(cashier, 'cashier-home-390');
    await cashier.locator('.bottom-nav').getByRole('link', { name: 'Favorit', exact: true }).click();
    await expect(cashier.locator('.favorite-menu-panel')).not.toContainText('Laporan');
    await expect(cashier.locator('.favorite-menu-panel')).not.toContainText('Akun pengguna');
    for (const label of ['Sayur masuk', 'Kirim sayur', 'Sayur kembali', 'Catat panen']) {
        await cashier.getByRole('button', { name: `Hapus ${label} dari favorit`, exact: true }).click();
        await expect(cashier.getByRole('button', { name: `Tambah ${label} ke favorit`, exact: true })).toHaveAttribute('aria-pressed', 'false');
    }
    await cashier.locator('.bottom-nav').getByRole('link', { name: 'Beranda', exact: true }).click();
    await expect(cashier).toHaveURL(base + '/');
    await cashier.reload();
    await expect(cashier.locator('.favorite-grid')).toContainText('Belum ada menu favorit.');
    await expect(cashier.locator('.favorite-grid').getByRole('link', { name: 'Pilih menu', exact: true })).toBeVisible();
    await admin.reload();
    await expect(admin.locator('.favorite-grid').getByRole('link', { name: 'Sayur kembali', exact: true })).toBeVisible();
    checks.push('empty cashier favorites persist without changing admin favorites');
    for (const path of ['/laporan', '/pengaturan', '/master/users', '/master/prices', '/transaksi/expense/baru']) {
        const response = await cashier.request.get(base + path);
        expect(response.status(), `cashier denied ${path}`).toBe(403);
        checks.push(`cashier denied ${path}`);
    }
    for (const type of ['purchase', 'sale', 'return', 'harvest']) {
        const response = await cashier.goto(base + `/transaksi/${type}/baru`);
        expect(response.ok(), `cashier recording ${type}`).toBe(true);
        await expect(cashier.locator('.entry-master-links')).toHaveCount(0);
        checks.push(`cashier recording ${type}`);
    }
    await cashier.goto(base + '/favorit');
    for (const width of [320, 390, 768, 1024]) {
        await cashier.setViewportSize({ width, height: 900 });
        await audit(cashier, `cashier-favorites-${width}`);
    }
    expect(errors).toEqual([]);
    fs.writeFileSync(`${output}/results.json`, JSON.stringify({ ok: true, checks, errors }, null, 2));
    console.log(JSON.stringify({ ok: true, checks: checks.length, screenshots: output }, null, 2));
} finally {
    await browser.close();
}
