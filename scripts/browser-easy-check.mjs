import {chromium,expect} from '@playwright/test';
import fs from 'node:fs';
const base=process.env.BROWSER_BASE_URL||'http://127.0.0.1:8011';
if(!/^http:\/\/127\.0\.0\.1:801[12]$/.test(base))throw Error('Use an isolated preview server on port 8011 or 8012.');
const browser=await chromium.launch({channel:'chrome',headless:true});
const page=await browser.newPage();
const errors=[];
page.on('pageerror',error=>errors.push(error.message));
const suffix=Date.now(),farmer=`Supplier panduan ${suffix}`,customer=`Pembeli panduan ${suffix}`;
let responsiveChecks=0,wizardChecks=0,paymentChecks=0;
async function noOverflow(label){const d=await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth}));if(d.scroll>d.width+1)throw Error(`Overflow ${label}: ${d.scroll}/${d.width}`);}
async function stage(number){await expect(page.locator('.wizard-heading .eyebrow')).toHaveText(new RegExp(`Langkah ${number} dari`));await noOverflow(`wizard stage ${number}`);}
async function next(number){await page.getByRole('button',{name:/^Lanjut:/}).click();await stage(number);}
async function chooseKnownFarmer(){await page.getByPlaceholder('Ketik nama, lalu pilih di bawah').fill('Pak Ahmad');await page.locator('.party-option').filter({hasText:'Pak Ahmad'}).first().click();await expect(page.locator('.selected-party')).toContainText('Pak Ahmad');}
async function newParty(name){await page.getByPlaceholder('Ketik nama, lalu pilih di bawah').fill(name);await page.getByRole('button',{name:'Tambah & pilih nama',exact:true}).click();await expect(page.locator('.selected-party')).toContainText(name);}
async function chooseTomato(){await page.getByRole('button',{name:'Pilih Tomat',exact:true}).click();await expect(page.getByRole('button',{name:'Pilih Tomat',exact:true})).toHaveAttribute('aria-pressed','true');}
async function fillTomato(quantity,price){await page.getByRole('textbox',{name:'Berat Tomat',exact:true}).fill(quantity);await page.getByRole('textbox',{name:'Harga Tomat',exact:true}).fill(price);}
async function decodeImages(selector){await page.locator(selector).evaluateAll(images=>Promise.all(images.map(img=>{img.loading='eager';return img.decode();})));}
try{
 await page.goto(base+'/login');
 await page.getByLabel('Email',{exact:true}).fill('browser@gudangandra.test');
 await page.getByLabel('Kata sandi',{exact:true}).fill('browser-test-only-2026');
 await page.getByRole('button',{name:'Masuk',exact:true}).click();await page.waitForURL(base+'/');
 fs.mkdirSync('docs/screenshots',{recursive:true});
 const routes=['/','/mulai','/transaksi/purchase/baru','/transaksi/purchase/baru?mode=detail','/transaksi/sale/baru','/transaksi/customer_receipt/baru','/transaksi/farmer_payment/baru','/transaksi/expense/baru','/transaksi/advance/baru','/transaksi/farmer_repayment/baru','/stok','/master/products','/master/farmers','/jemput-uang','/jemput-uang?direction=farmer','/panduan','/menu'];
 for(const width of (process.env.SKIP_RESPONSIVE?[]:[320,390,768,1280])){
  await page.setViewportSize({width,height:900});
  for(const path of routes){const response=await page.goto(base+path);if(!response.ok())throw Error(`${path}: HTTP ${response.status()}`);await noOverflow(`${width} ${path}`);responsiveChecks++;}
  await page.goto(base+'/mulai');await page.screenshot({path:`docs/screenshots/setup-${width}.png`,fullPage:true});
  await page.goto(base+'/transaksi/purchase/baru');await stage(1);await expect(page.getByRole('button',{name:'Pilih Tomat',exact:true})).toHaveCount(0);
  await page.screenshot({path:`docs/screenshots/wizard-supplier-${width}.png`,fullPage:true});wizardChecks++;
  await chooseKnownFarmer();await next(2);await decodeImages('.wizard-products img');await chooseTomato();wizardChecks++;
  await next(3);await fillTomato('1,5','5000');await expect(page.locator('.due-box')).toContainText('7.500');await noOverflow(`${width} quantities`);wizardChecks++;
  await next(4);await expect(page.getByRole('radio',{name:'Bayar nanti',exact:true})).toBeChecked();wizardChecks++;
  await next(5);await expect(page.locator('.review-items')).toContainText('1,5 kg');await page.screenshot({path:`docs/screenshots/wizard-review-${width}.png`,fullPage:true});wizardChecks++;
 }
 await page.setViewportSize({width:390,height:900});
 await page.goto(base+'/transaksi/purchase/baru');await chooseKnownFarmer();await next(2);await chooseTomato();await next(3);await fillTomato('1','99999999999');await next(4);
 await page.getByRole('radio',{name:'Lunas',exact:true}).check();
 await page.getByRole('button',{name:/^Lanjut:/}).click();await expect(page.getByRole('alert')).toContainText('Saldo kas/rekening yang dipilih tidak cukup');await stage(4);paymentChecks++;
 await page.getByRole('radio',{name:'Bayar nanti',exact:true}).check();await next(5);paymentChecks++;
 await page.goto(base+'/transaksi/advance/baru');await chooseKnownFarmer();await next(2);await page.getByLabel('Jumlah uang (Rp)',{exact:true}).fill('99999999999');
 await page.getByRole('button',{name:/^Lanjut:/}).click();await expect(page.getByRole('alert')).toContainText('Saldo kas/rekening yang dipilih tidak cukup');await stage(2);paymentChecks++;
 await page.goto(base+'/transaksi/purchase/baru');
 await page.getByRole('button',{name:/^Lanjut:/}).click();await expect(page.getByRole('alert')).toContainText('Pilih supplier');await stage(1);
 await newParty(farmer);await next(2);await chooseTomato();await next(3);
 await page.getByRole('button',{name:/^Lanjut:/}).click();await expect(page.getByRole('alert')).toContainText('berat Tomat');await stage(3);
 await fillTomato('10','5000');await next(4);await next(5);
 await page.getByRole('button',{name:'← Kembali',exact:true}).click();await stage(4);await page.getByRole('button',{name:'← Kembali',exact:true}).click();await stage(3);
 await expect(page.getByRole('textbox',{name:'Berat Tomat',exact:true})).toHaveValue('10');await next(4);await next(5);
 await page.getByRole('button',{name:'Simpan sayur masuk',exact:true}).click();await page.waitForURL(/\/nota\/\d+$/);await expect(page.locator('main')).toContainText('Sayur masuk sudah tercatat');
 await page.goto(base+'/transaksi/sale/baru');await newParty(customer);await next(2);await chooseTomato();await next(3);await fillTomato('4','7000');await next(4);await next(5);
 await page.getByRole('button',{name:'Simpan pengiriman',exact:true}).click();await page.waitForURL(/\/nota\/\d+$/);
 await page.goto(base+'/jemput-uang?q='+encodeURIComponent(customer));await expect(page.locator('.collection-grid')).toContainText('28.000');
 await page.getByRole('link',{name:'Catat uang diterima',exact:true}).click();await expect(page.locator('.selected-party')).toContainText(customer);await next(2);
 await page.getByLabel('Jumlah uang (Rp)',{exact:true}).fill('20000');await next(3);
 await page.getByRole('button',{name:'Simpan uang diterima',exact:true}).click();await page.waitForURL(/\/nota\/\d+$/);
 await page.goto(base+'/jemput-uang?q='+encodeURIComponent(customer));await expect(page.locator('.collection-grid')).toContainText('8.000');
 await page.goto(base+'/transaksi/purchase/baru');await chooseKnownFarmer();await next(2);await chooseTomato();await next(3);await fillTomato('1,5','5000');
 await page.getByRole('button',{name:'Simpan sementara & lanjut nanti',exact:true}).click();await page.waitForURL(/\/nota\/\d+$/);
 await page.getByRole('link',{name:'Lanjutkan transaksi',exact:true}).click();await stage(1);await next(2);await next(3);
 await expect(page.getByRole('textbox',{name:'Berat Tomat',exact:true})).toHaveValue('1,5');
 await page.getByRole('button',{name:'Hapus Tomat',exact:true}).click();await page.getByRole('button',{name:/^Lanjut:/}).click();await expect(page.getByRole('alert')).toContainText('Pilih minimal satu sayur');
 await page.goto(base+'/');await decodeImages('.product-grid img');
 if(errors.length)throw Error(errors.join('\n'));
 console.log(JSON.stringify({ok:true,responsiveChecks,wizardChecks,paymentChecks,workflow:'supplier first; vegetable selection; weight and price; payment; final review; 10 kg received, 4 kg shipped, Rp20,000 receipt leaves Rp8,000 due',validation:'missing supplier, missing weight, empty vegetables and insufficient outgoing cash blocked before advancing; unpaid purchase remains possible',draft:'saved mid-flow, reopened, values preserved',consoleErrors:errors.length},null,2));
}finally{await browser.close();}
