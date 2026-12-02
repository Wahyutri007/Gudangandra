import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8012';
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-whatsapp-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext({ permissions: ['clipboard-read', 'clipboard-write'] });
const page = await context.newPage();
const errors = [];
let externalRequests = 0;
page.on('pageerror', error => errors.push(error.message));
await context.route(/https?:\/\/(?:[^/]+\.)?(?:whatsapp\.com|wa\.me)(?:\/|$)/, route => { externalRequests++; return route.abort(); });
fs.mkdirSync('docs/screenshots', { recursive: true });

try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email', { exact: true }).fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/`);
    const message = page.getByLabel('Pesan untuk diperiksa', { exact: true });
    const phone = page.getByLabel('Nomor WhatsApp tujuan', { exact: true });
    const whatsapp = page.getByText('Buka WhatsApp', { exact: true });
    let responsiveChecks = 0;
    for (const width of [320, 390, 768, 1280]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const type of ['farmer', 'customer']) {
            await page.goto(`${base}/buku-besar/${fixture[`${type}Id`]}/whatsapp?from=${fixture.date}&to=${fixture.date}`);
            await expect(message).toContainText(type === 'farmer' ? 'Harus dibayar gudang ke petani: Rp 800,00' : 'Sisa tagihan toke: Rp 1.200,00');
            await expect(whatsapp).toHaveAttribute('aria-disabled', 'false');
            const dimensions = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
            expect(dimensions.scroll).toBeLessThanOrEqual(width + 1);
            await page.screenshot({ path: `docs/screenshots/whatsapp-${type}-${width}.png` });
            responsiveChecks++;
        }
    }
    const original = await message.inputValue();
    expect(original).toContain('Potongan toke: Rp 100,00');
    expect(original).toContain('Uang diterima: Rp 500,00');
    for (const [input, expected] of [['0812 3456-7890', '6281234567890'], ['81234567890', '6281234567890'], ['+62 (812) 3456-7890', '6281234567890'], ['6281234567890', '6281234567890'], ['+44 7700 900123', '447700900123']]) {
        await phone.fill(input);
        await expect(whatsapp).toHaveAttribute('aria-disabled', 'false');
        expect(new URL(await whatsapp.getAttribute('href')).pathname).toBe(`/${expected}`);
    }
    for (const invalid of ['', '0812ABC56789', '123', 'javascript:alert(1)', '++6281234567890']) {
        await phone.fill(invalid);
        await expect(whatsapp).toHaveAttribute('aria-disabled', 'true');
    }
    await phone.fill('081234567890');
    const edited = `${original}\nCatatan admin: konfirmasi hari ini & besok #1`;
    await message.fill(edited);
    expect(new URL(await whatsapp.getAttribute('href')).searchParams.get('text')).toBe(edited);
    await page.getByRole('button', { name: 'Salin pesan', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Pesan disalin');
    expect((await page.evaluate(() => navigator.clipboard.readText())).replace(/\r\n/g, '\n')).toBe(edited);
    await page.getByRole('button', { name: 'Kembalikan teks awal', exact: true }).click();
    await expect(message).toHaveValue(original);
    await page.evaluate(() => {
        window.qaClipboard = navigator.clipboard;
        Object.defineProperty(navigator, 'clipboard', { configurable: true, get: () => undefined });
    });
    await page.getByRole('button', { name: 'Salin pesan', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Pesan disalin');
    expect((await page.evaluate(() => window.qaClipboard.readText())).replace(/\r\n/g, '\n')).toBe(original);
    await message.fill('');
    await expect(whatsapp).toHaveAttribute('aria-disabled', 'true');
    await expect(page.getByRole('button', { name: 'Salin pesan', exact: true })).toBeDisabled();
    await message.fill('Pesan panjang '.repeat(1000));
    await expect(whatsapp).toHaveAttribute('aria-disabled', 'true');
    await expect(page.getByText('Pesan terlalu panjang untuk tombol buka chat.', { exact: false })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Salin pesan', exact: true })).toBeEnabled();

    await page.goto(`${base}/master/farmers?q=${encodeURIComponent(fixture.farmer)}`);
    await page.getByRole('link', { name: 'Siapkan pesan WhatsApp', exact: true }).click();
    await expect(message).toContainText('Utang petani ke gudang: Rp 100,00');
    await expect(message).toContainText('Beli pupuk cabai');
    await expect(message).not.toContainText(fixture.customer);
    const final = JSON.parse(execFileSync('php', ['scripts/seed-whatsapp-browser.php', 'verify', String(fixture.farmerId), String(fixture.customerId)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(final).toEqual({ farmer_phone: '081234567890', farmer_debt: '100.00', farmer_payable: '-800.00', customer_due: '1200.00' });
    expect(errors).toEqual([]);
    expect(externalRequests).toBe(0);
    console.log(JSON.stringify({ ok: true, responsiveChecks, editedTextCopied: true, normalizedNumbers: 5, invalidNumbersBlocked: 5, externalRequests, consoleErrors: 0 }, null, 2));
} finally {
    await browser.close();
}
