import { chromium, devices, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const base = 'http://127.0.0.1:8016';
const bytes = fs.readFileSync('.tools/priceflow-fixture.json');
const f = JSON.parse(bytes.toString(bytes[0] === 255 ? 'utf16le' : 'utf8').replace(/^\uFEFF/, ''));
const env = { ...process.env, DB_CONNECTION:'mysql', DB_DATABASE:'gudangandra_priceflow_preview', DB_URL:'' };
const people = JSON.parse(execFileSync('php', ['scripts/prepare-adaptive-preview.php'], { env, encoding:'utf8' }));
const browser = await chromium.launch({channel:'chrome',headless:true});
const context = await browser.newContext({viewport:{width:375,height:812}});
const page = await context.newPage();
await page.routeWebSocket(/127\.0\.0\.1:5173/, socket => socket.close());
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const open = path => page.goto(base + path);
const purchase = `/transaksi/purchase/baru?party=${f.farmerId}&product=${f.productId}`;
const sale = `/transaksi/sale/baru?party=${people.customerId}&product=${f.productId}`;
const payroll = `/transaksi/payroll/baru?party=${people.employeeId}`;
const checks = [];
async function layout(name, width) {
    await page.evaluate(() => document.fonts.ready);
    const result = await page.evaluate(() => ({
        overflow:document.documentElement.scrollWidth > innerWidth + 1,
        font:getComputedStyle(document.body).fontFamily,
        fontLoaded:document.fonts.check('16px "Public Sans"'),
        inputs:[...document.querySelectorAll('main input:not([type=hidden]), main select, main textarea')]
            .filter(el => el.getBoundingClientRect().width && getComputedStyle(el).visibility !== 'hidden')
            .map(el => ({font:parseFloat(getComputedStyle(el).fontSize),x:el.getBoundingClientRect().x,right:el.getBoundingClientRect().right})),
    }));
    expect(result.overflow, name+' at '+width).toBe(false);
    expect(result.font).toContain('Public Sans');
    expect(result.fontLoaded).toBe(true);
    for(const input of result.inputs) {
        expect(input.x, name+' input left').toBeGreaterThanOrEqual(-1);
        expect(input.right, name+' input right').toBeLessThanOrEqual(width+1);
        if(width<768) expect(input.font, name+' touch input size').toBeGreaterThanOrEqual(16);
    }
    const form = ['purchase','sale','payroll','expense','farm-expense','harvest'].includes(name);
    if(width<768) {
        if(form) {
            await expect(page.locator('.bottom-nav')).toBeHidden();
            await expect(page.getByRole('link',{name:'Kembali',exact:true})).toBeVisible();
            await expect(page.locator('.mobile-history')).toBeVisible();
            const actions = page.locator(name==='farm-expense'?'.farm-expense-actions':name==='harvest'?'.legacy-entry-actions':'.quick-actions');
            const bar = await actions.boundingBox();
            expect(bar.y+bar.height).toBeLessThanOrEqual((await page.viewportSize()).height+1);
            expect(bar.y+bar.height).toBeGreaterThan((await page.viewportSize()).height-1);
            const save = actions.locator('.btn:not(.secondary)').first();
            const box = await save.boundingBox();
            expect(box.height).toBeGreaterThanOrEqual(44);
            expect(box.width).toBeGreaterThanOrEqual(44);
        } else {
            await expect(page.locator('.bottom-nav')).toBeVisible();
        }
    } else if(width>=1200) {
        await expect(page.locator('.sidebar')).toBeVisible();
        await expect(page.locator('.bottom-nav')).toBeHidden();
        if(['purchase','sale','payroll','expense'].includes(name)) expect(await page.locator('.quick-workspace,.money-workspace').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(name==='expense'?1:2);
    }
    checks.push({page:name,width});
}
try {
    await open('/login');
    await page.getByLabel('Email',{exact:true}).fill('priceflow-browser@gudangandra.test');
    await page.getByLabel('Kata sandi',{exact:true}).fill('browser-priceflow-only-2026');
    await page.getByRole('button',{name:'Masuk',exact:true}).click();
    await page.waitForURL(base+'/');
    const routes = [['home','/'],['purchase',purchase],['sale',sale],['payroll',payroll],['expense','/transaksi/expense/baru'],['farm-expense','/transaksi/farm_expense/baru'],['harvest','/transaksi/harvest/baru'],['prices','/master/prices'],['reports','/laporan?mode=operations'],['farm-reports','/laporan?mode=farms'],['inventory','/stok'],['menu','/menu']];
    for(const [width,height] of [[320,568],[375,812],[430,932],[768,1024],[1366,768],[1920,1080]]) {
        await page.setViewportSize({width,height});
        for(const [name,path] of routes) {
            await open(path);
            await layout(name,width);
            if([375,768,1366].includes(width) && ['home','purchase','payroll','farm-expense','harvest','reports','farm-reports','menu'].includes(name)) {
                await page.evaluate(()=>{document.activeElement?.blur();window.scrollTo(0,0)});
                await page.screenshot({path:`docs/screenshots/adaptive-${name}-${width}.png`});
            }
        }
        if(width<1200) {
            const toggle = page.getByRole('button',{name:'Buka menu navigasi',exact:true});
            await toggle.click();
            await expect(page.locator('.sidebar')).toHaveClass(/is-open/);
            await expect.poll(async () => (await page.locator('.sidebar').boundingBox()).x).toBeGreaterThanOrEqual(-1);
            await page.keyboard.press('Escape');
            await expect(page.locator('.sidebar')).not.toHaveClass(/is-open/);
            await expect(toggle).toBeFocused();
        }
    }
    await page.setViewportSize({width:375,height:812});
    await open('/');
    await page.locator('.bottom-nav').getByRole('link',{name:'Masuk',exact:true}).click();
    await expect(page.locator('body')).toHaveClass(/entry-screen/);
    await expect(page.locator('.bottom-nav')).toBeHidden();
    await page.getByRole('link',{name:'Kembali',exact:true}).click();
    await expect(page.locator('.bottom-nav')).toBeVisible();

    await page.setViewportSize({width:1366,height:768});
    await open('/transaksi/expense/baru');
    await page.getByLabel('Jumlah uang (Rp)',{exact:true}).focus();
    await page.keyboard.type('12500');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('combobox',{name:'Untuk keperluan apa?',exact:true})).toBeFocused();
    await page.setViewportSize({width:375,height:812});

    await open('/transaksi/purchase/baru');
    await page.getByRole('button',{name:'Simpan sayur masuk',exact:true}).click();
    await expect(page.locator('.quick-entry [role=alert]')).toBeVisible();
    await layout('purchase',375);
    await page.screenshot({path:'docs/screenshots/adaptive-error-375.png'});

    await open(purchase);
    await page.getByLabel('Berat '+f.product,{exact:true}).fill('5');
    await expect(page.getByRole('combobox',{name:'Pembayaran',exact:true})).toHaveValue('later');
    await page.getByRole('button',{name:'Harga beli hari ini',exact:true}).click();
    const dialog = page.locator('dialog.daily-price-dialog');
    await expect(dialog).toBeVisible();
    const dialogBox = await dialog.boundingBox();
    expect(dialogBox.x).toBeGreaterThanOrEqual(0);
    expect(dialogBox.y+dialogBox.height).toBeLessThanOrEqual(813);
    await dialog.getByRole('combobox',{name:'Pilih sayur untuk harga',exact:true}).selectOption(String(f.productId));
    await dialog.getByRole('combobox',{name:'Pilih grade untuk harga',exact:true}).selectOption(String(f.grades.B));
    await expect(dialog.getByLabel('Harga beli '+f.product+' B',{exact:true})).toBeVisible();
    await page.screenshot({path:'docs/screenshots/adaptive-price-sheet-375.png'});
    await dialog.getByRole('button',{name:'Tutup pengaturan harga',exact:true}).click();
    await expect(page.getByLabel('Berat '+f.product,{exact:true})).toHaveValue('5');
    await page.getByRole('button',{name:'Simpan sayur masuk',exact:true}).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');
    await open(sale);
    await page.getByLabel('Berat '+f.product,{exact:true}).fill('2');
    await page.getByRole('combobox',{name:'Pembayaran',exact:true}).selectOption('part');
    await page.getByLabel('Uang diterima (Rp)',{exact:true}).fill('1000');
    await expect(page.locator('.quick-balance')).toBeVisible();
    await page.getByRole('button',{name:'Simpan pengiriman',exact:true}).click();
    await expect(page.locator('.quick-saved')).toContainText('Tersimpan');

    await open(payroll);
    await page.getByLabel('Jumlah gaji (Rp)',{exact:true}).fill('100000');
    await page.getByLabel('Jenis gaji & penanggung biaya',{exact:true}).selectOption('farm_warehouse');
    await page.getByLabel('Ladang tempat bekerja',{exact:true}).selectOption(String(f.farmId));
    await expect(page.getByRole('combobox',{name:'Pembayaran gaji',exact:true})).toHaveValue('later');
    await page.getByRole('button',{name:'Simpan gaji',exact:true}).click();
    await page.waitForURL(/\/nota\/\d+$/);
    await open(`/transaksi/payroll_payment/baru?party=${people.employeeId}`);
    await expect(page.locator('.money-balance')).toContainText('100.000');
    await page.getByLabel('Jumlah uang (Rp)',{exact:true}).fill('40000');
    await page.getByRole('button',{name:'Simpan pengambilan gaji',exact:true}).click();
    await page.waitForURL(/\/nota\/\d+$/);
    await open(`/transaksi/payroll_payment/baru?party=${people.employeeId}`);
    await expect(page.locator('.money-balance')).toContainText('60.000');
    await page.setViewportSize({width:375,height:450});
    await page.getByText('Catatan tambahan',{exact:true}).click();
    const notes = page.getByLabel('Catatan',{exact:true});
    await notes.fill('Pemeriksaan keyboard QA');
    await notes.evaluate(el=>el.scrollIntoView({block:'center'}));
    const fieldBox = await notes.boundingBox();
    const actionsBox = await page.locator('.quick-actions').boundingBox();
    expect(fieldBox.y+fieldBox.height).toBeLessThanOrEqual(actionsBox.y+1);
    await page.setViewportSize({width:375,height:812});
    await open('/transaksi/farm_expense/baru');
    await page.getByRole('combobox',{name:'Ladang',exact:true}).selectOption(String(f.farmId));
    await page.getByRole('combobox',{name:'Kategori biaya',exact:true}).selectOption(String(f.farmCategory));
    await page.getByLabel('Nominal (Rp)',{exact:true}).fill('17000');
    await page.getByRole('button',{name:'Simpan biaya',exact:true}).click();
    await page.waitForURL(/\/nota\/\d+$/);
    await open('/transaksi/harvest/baru');
    await page.getByRole('button',{name:'Simpan panen',exact:true}).click();
    await expect(page.locator('.form-layout [role=alert]')).toBeFocused();
    await layout('harvest',375);
    for(const device of ['iPhone 13','Pixel 7']) {
        const mobile = await browser.newContext({...devices[device],storageState:await context.storageState()});
        const p = await mobile.newPage();
        p.on('pageerror',error=>errors.push(error.message));
        await p.goto(base+purchase);
        await expect(p.locator('.bottom-nav')).toBeHidden();
        expect(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
        await mobile.close();
    }
    expect(errors).toEqual([]);
    const result = {responsiveChecks:checks.length,platformNavigation:'passed',keyboardNavigation:'passed',transactions:'purchase / sale partial / payroll saved / payroll withdrawal passed',priceSheet:'passed',smallKeyboardViewport:'passed',mobileProfiles:['iPhone 13','Pixel 7'],pageErrors:errors};
    fs.writeFileSync('.tools/adaptive-browser.json',JSON.stringify(result,null,2));
    console.log(JSON.stringify(result));
} catch(error) {
    await page.screenshot({path:'.tools/adaptive-failure.png',fullPage:true});
    console.log('Page errors:',JSON.stringify(errors));
    console.log('Overflow:',JSON.stringify(await page.evaluate(()=>[...document.querySelectorAll('main *')].filter(el=>{const r=el.getBoundingClientRect();return r.width>0 && r.right>innerWidth+1}).slice(0,12).map(el=>({tag:el.tagName,classes:el.className,text:el.textContent.trim().slice(0,60),rect:el.getBoundingClientRect().toJSON()})))));
    throw error;
} finally {
    await browser.close();
}
