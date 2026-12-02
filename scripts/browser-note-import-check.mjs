import { chromium, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import http from 'node:http';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8012';
const fixtureEnv = { ...process.env, DB_CONNECTION: 'mysql', DB_DATABASE: 'gudangandra_preview' };
const fixture = JSON.parse(execFileSync('php', ['scripts/seed-note-browser.php'], { env: fixtureEnv, encoding: 'utf8' }));
// This fake tests upload/review/form wiring; it is not a model accuracy test.
let reads = 0;
const fake = http.createServer(async (request, response) => {
    let body = '';
    for await (const chunk of request) body += chunk;
    const input = JSON.parse(body);
    expect(input.messages[1].content[1].image_url.url).toMatch(/^data:image\/jpeg;base64,/);
    const purchase = input.messages[0].content.includes('farmer/supplier');
    reads++;
    response.writeHead(200, { 'Content-Type': 'application/json' });
    response.end(JSON.stringify({ choices: [{ finish_reason: 'stop', message: { content: JSON.stringify({
        party_name: purchase ? fixture.farmer : fixture.customer,
        date: '', items: [{ product_name: fixture.product, grade_name: 'Utama', quantity: '2', unit: 'kg', unit_price: '5000' }],
    }) } }] }));
});
await new Promise((resolve, reject) => { fake.once('error', reject); fake.listen(11435, '127.0.0.1', resolve); });
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const context = await browser.newContext();
const page = await context.newPage();
await page.routeWebSocket(/127\.0\.0\.1:5173/, socket => socket.close());
const errors = [];
page.on('pageerror', error => errors.push(error.message));
fs.mkdirSync('docs/screenshots', { recursive: true });
async function action(method, run) {
    const done = page.waitForResponse(response => response.request().method() === 'POST' && response.url().endsWith('/update')
        && response.request().postDataJSON().components.some(component => component.calls.some(call => call.method === method)));
    await Promise.all([done, run()]);
}
try {
    await page.goto(`${base}/login`);
    await page.getByLabel('Email').fill('browser@gudangandra.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('browser-test-only-2026');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page).not.toHaveURL(/login/);
    for (const width of [390, 1440]) {
        for (const type of ['purchase', 'sale']) {
            await page.setViewportSize({ width, height: 950 });
            await page.goto(`${base}/transaksi/${type}/baru`);
            const panel = page.locator('.note-import');
            await panel.locator('summary').click();
            await action('read', () => panel.getByRole('button', { name: 'Baca nota', exact: true }).click());
            await expect(panel.getByRole('alert')).toContainText('Pilih foto nota');
            await expect(page.locator('.quick-line')).toHaveCount(0);
            const initialReads = reads;
            await panel.getByLabel('Foto nota', { exact: false }).setInputFiles({ name: 'nota.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n') });
            await expect(panel.getByRole('button', { name: 'Baca nota', exact: true })).toBeEnabled();
            await action('read', () => panel.getByRole('button', { name: 'Baca nota', exact: true }).click());
            await expect(panel.getByRole('alert')).toContainText(/JPG|PNG/);
            expect(reads).toBe(initialReads);
            const photo = await page.context().newPage();
            await photo.setViewportSize({ width: 800, height: 650 });
            await photo.setContent(`<main style="font:24px Arial;padding:40px;background:white;color:black"><h1>NOTA SAYUR</h1><p>Petani: ${fixture.farmer}</p><p>${fixture.product} / Utama</p><p>Berat bersih: 2 kg</p><p>Harga per kg: Rp 5.000</p><p>Total: Rp 10.000</p></main>`);
            const png = await photo.screenshot();
            await photo.close();
            await panel.getByLabel('Foto nota', { exact: false }).setInputFiles({ name: 'nota.png', mimeType: 'image/png', buffer: png });
            await expect(panel.getByRole('button', { name: 'Baca nota', exact: true })).toBeEnabled();
            await action('read', () => panel.getByRole('button', { name: 'Baca nota', exact: true }).click());
            await expect(panel.getByRole('heading', { name: 'Periksa hasil pembacaan' })).toBeVisible();
            await expect(panel.getByLabel('Sayur & kualitas baris 1', { exact: true })).toHaveValue(String(fixture.gradeId));
            await expect(page.locator('.quick-line')).toHaveCount(0);
            await panel.getByLabel('Bersih (kg) baris 1', { exact: true }).fill('2,5');
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
            await page.screenshot({ path: `docs/screenshots/note-review-${type}-${width}.png`, fullPage: true });
            await panel.getByRole('button', { name: 'Ganti isian form', exact: true }).click();
            await expect(page.getByRole('textbox', { name: `Berat ${fixture.product}`, exact: true })).toHaveValue('2,5');
            await expect(page.getByRole('textbox', { name: `Harga ${fixture.product}`, exact: true })).toHaveValue('5000.00');
            await expect(page.getByRole('combobox', { name: 'Pembayaran', exact: true })).toHaveValue('later');
            await expect(page.locator('.quick-grand-total')).toHaveText('Rp 12.500,00');
            await expect(panel).not.toHaveAttribute('open', '');
            console.log(JSON.stringify({ width, type, importedToForm: true, posted: false }));
        }
    }
    const verified = JSON.parse(execFileSync('php', ['scripts/seed-note-browser.php', 'verify', String(fixture.farmerId), String(fixture.customerId)], { env: fixtureEnv, encoding: 'utf8' }));
    expect(verified.documents).toBe(0);
    expect(errors).toEqual([]);
    console.log(JSON.stringify({ uiFlows: 4, modelResponses: reads, documentsCreated: verified.documents, jsErrors: errors.length }));
} finally {
    await browser.close();
    await new Promise(resolve => fake.close(resolve));
}
