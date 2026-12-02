import { chromium, expect } from '@playwright/test';
import fs from 'node:fs';

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012';
if (base !== 'http://127.0.0.1:8012') throw Error('Use the dedicated preview server on port 8012.');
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
    if (process.argv.includes('--before')) {
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`${base}/master/products?q=Tomat`);
            await page.screenshot({ path: `docs/screenshots/catalog-before-${width}.png`, fullPage: true });
        }
        console.log(JSON.stringify({ baseline: true, widths: [390, 1440], errors }));
    } else {
        const layouts = [];
        for (const width of [320, 390, 768, 1024, 1440, 1920]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`${base}/master/products?q=Tomat`);
            const workspace = page.getByTestId('product-workspace');
            const selected = workspace.locator('.catalog-choice.is-selected');
            if (width < 900) {
                await expect(workspace.locator('.catalog-editor')).toBeHidden();
                await page.screenshot({ path: `docs/screenshots/catalog-list-${width}.png`, fullPage: true });
                await selected.click();
                await expect(workspace).toHaveClass(/is-editing/);
                await expect(workspace.locator('.catalog-picker')).toBeHidden();
            }
            await expect(workspace.locator('.catalog-form')).toBeVisible();
            await expect(page.getByLabel('Harga beli kualitas 1', { exact: true })).toBeVisible();
            await expect(workspace.locator('.catalog-settings')).not.toHaveAttribute('open', '');
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
            expect(overflow, `Horizontal overflow at ${width}`).toBe(false);
            const price = await page.getByLabel('Harga beli kualitas 1', { exact: true }).boundingBox();
            await page.screenshot({ path: `docs/screenshots/catalog-after-${width}.png`, fullPage: true });
            layouts.push({ width, priceTop: Math.round(price.y), overflow });
        }

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`${base}/master/products`);
        const workspace = page.getByTestId('product-workspace');
        const search = page.getByRole('searchbox', { name: 'Cari sayur atau kualitas' });
        await search.fill('Tidak ada sayur ini QA');
        await expect(page.getByText('Sayur tidak ditemukan.', { exact: true })).toBeVisible();
        await page.getByRole('button', { name: 'Tampilkan semua sayur' }).click();
        await expect(workspace.locator('.catalog-choice').first()).toBeVisible();
        const pager = workspace.getByRole('navigation', { name: 'Halaman daftar sayur' });
        await pager.getByRole('button', { name: 'Halaman sayur berikutnya' }).click();
        await expect(pager).toContainText('2 /');
        await pager.getByRole('button', { name: 'Halaman sayur sebelumnya' }).click();
        await expect(pager).toContainText('1 /');

        await workspace.getByRole('button', { name: 'Tambah sayur', exact: true }).click();
        const name = workspace.getByRole('textbox', { name: 'Nama sayur', exact: true });
        await expect(name).toBeFocused();
        const productName = `Sayur tata letak QA ${Date.now()}`;
        await name.fill(productName);
        await page.getByLabel('Harga beli kualitas 1', { exact: true }).fill('5000');
        await page.getByLabel('Harga jual kualitas 1', { exact: true }).fill('7000');
        await page.getByRole('button', { name: 'Tambah kualitas', exact: true }).click();
        const newGrade = page.getByLabel('Nama kualitas 2', { exact: true });
        await expect(newGrade).toBeFocused();
        await newGrade.fill('Pilihan');
        await page.getByLabel('Harga beli kualitas 2', { exact: true }).fill('4000');
        await page.getByLabel('Harga jual kualitas 2', { exact: true }).fill('6000');
        await workspace.locator('button[type=submit]').click();
        await expect(page.getByRole('status')).toContainText('Tersimpan.');
        const productId = await workspace.getAttribute('data-selected-product');
        await expect(workspace.locator('button[type=submit]')).toHaveAccessibleName('Simpan perubahan');

        // Returning to the list keeps deferred values, including selecting the same product again.
        const sell = page.getByLabel('Harga jual kualitas 1', { exact: true });
        await sell.fill('7350');
        await page.getByRole('button', { name: 'Daftar sayur', exact: true }).click();
        await search.fill(productName);
        await expect(page.getByRole('button', { name: `Atur ${productName}`, exact: true })).toBeVisible();
        await page.getByRole('button', { name: `Atur ${productName}`, exact: true }).click();
        await expect(sell).toHaveValue('7350');
        await page.getByRole('button', { name: 'Daftar sayur', exact: true }).click();
        await search.fill('Tomat');
        await page.getByRole('button', { name: 'Atur Tomat', exact: true }).click();
        await expect(page.getByRole('status')).toContainText('Simpan atau batalkan');
        await expect(workspace).toHaveAttribute('data-selected-product', productId);
        await expect(sell).toHaveValue('7350');
        await page.getByRole('button', { name: 'Daftar sayur', exact: true }).click();
        await page.getByRole('button', { name: 'Lengkapi sayur bawaan', exact: true }).click();
        await expect(workspace).toHaveClass(/is-editing/);
        await expect(workspace.locator('[data-editor-heading]')).toBeFocused();
        await expect(page.getByRole('status')).toContainText('Simpan atau batalkan');
        await expect(sell).toHaveValue('7350');
        await page.getByRole('button', { name: 'Daftar sayur', exact: true }).click();
        await workspace.locator('.catalog-picker').getByRole('button', { name: 'Tambah sayur', exact: true }).click();
        await expect(workspace.locator('[data-editor-heading]')).toBeFocused();
        await expect(workspace).toHaveAttribute('data-selected-product', productId);
        await expect(sell).toHaveValue('7350');
        await page.getByRole('button', { name: 'Batalkan perubahan', exact: true }).click();
        await expect(sell).toHaveValue('7000.00');

        // Upload, validation and a retry all use the real Livewire flow in the preview database.
        await workspace.locator('.catalog-settings > summary').click();
        await page.getByLabel('Foto sayur', { exact: true }).setInputFiles('public/images/products/tomat.webp');
        await expect(page.getByAltText('Pratinjau foto sayur')).toBeVisible();
        await workspace.locator('button[type=submit]').click();
        await expect(page.getByRole('status')).toContainText('Tersimpan.');
        await expect(workspace.locator('.catalog-photo img')).toHaveAttribute('src', new RegExp(`/sayur/${productId}/gambar`));

        await page.getByLabel('Nama kualitas 2', { exact: true }).fill('');
        await workspace.locator('button[type=submit]').click();
        await expect(page.getByRole('alert')).toContainText('Periksa kembali isian.');
        await expect(page.getByRole('alert')).toBeFocused();
        await page.getByLabel('Nama kualitas 2', { exact: true }).fill('Pilihan');
        await workspace.locator('button[type=submit]').click();
        await expect(page.getByRole('alert')).toHaveCount(0);

        await workspace.locator('.catalog-settings > summary').click();
        await page.getByLabel('Peringatan umur stok (hari)', { exact: true }).fill('0');
        await workspace.locator('.catalog-settings > summary').click();
        await workspace.locator('button[type=submit]').click();
        await expect(workspace.locator('.catalog-settings')).toHaveAttribute('open', '');
        await expect(page.getByLabel('Peringatan umur stok (hari)', { exact: true })).toBeVisible();
        await page.getByLabel('Peringatan umur stok (hari)', { exact: true }).fill('3');
        await workspace.locator('button[type=submit]').click();
        await expect(page.getByRole('status')).toContainText('Tersimpan.');
        await page.reload();
        await search.fill(productName);
        await page.getByRole('button', { name: `Atur ${productName}`, exact: true }).click();
        await expect(page.getByLabel('Harga beli kualitas 1', { exact: true })).toHaveValue('5000.00');
        await expect(sell).toHaveValue('7000.00');
        await expect(page.getByLabel('Harga jual kualitas 2', { exact: true })).toHaveValue('6000.00');
        await expect(workspace.locator('.catalog-photo img')).toHaveAttribute('src', new RegExp(`/sayur/${productId}/gambar`));
        await page.screenshot({ path: 'docs/screenshots/catalog-saved-390.png', fullPage: true });

        // Long labels and many grades must leave inputs and the save button accessible.
        await name.fill('Sayur dengan nama panjang untuk pemeriksaan tampilan di layar kecil dan besar');
        for (let grade = 3; grade <= 8; grade++) {
            await page.getByRole('button', { name: 'Tambah kualitas', exact: true }).click();
            await page.getByLabel(`Nama kualitas ${grade}`, { exact: true }).fill(`Kualitas ${grade} dengan nama panjang`);
        }
        for (const width of [320, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 844 });
            const lastPrice = page.getByLabel('Harga jual kualitas 8', { exact: true });
            await lastPrice.focus();
            await lastPrice.scrollIntoViewIfNeeded();
            const box = await lastPrice.boundingBox();
            const bar = await workspace.locator('.catalog-save-bar').boundingBox();
            expect(box.y + box.height <= bar.y || box.y >= bar.y + bar.height, `Save bar covers input at ${width}`).toBe(true);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
            await workspace.locator('button[type=submit]').scrollIntoViewIfNeeded();
            await expect(workspace.locator('button[type=submit]')).toBeInViewport();
            await page.screenshot({ path: `docs/screenshots/catalog-many-grades-${width}.png`, fullPage: true });
        }
        await page.getByRole('button', { name: 'Batalkan perubahan', exact: true }).click();
        await expect(page.getByLabel('Nama kualitas 3', { exact: true })).toHaveCount(0);
        expect(errors).toEqual([]);
        console.log(JSON.stringify({ layouts, workflows: ['search', 'pagination', 'create', 'two grades', 'prices', 'focus', 'back', 'unsaved guard', 'cancel', 'photo', 'validation retry', 'hidden settings', 'persistence', 'long names', 'eight grades'], errors }));
    }
} finally {
    await browser.close();
}
