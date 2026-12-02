import {chromium} from '@playwright/test';
import fs from 'node:fs';
const browser=await chromium.launch({channel:'chrome',headless:true});
const context=await browser.newContext();
const page=await context.newPage();
const errors=[];page.on('pageerror',e=>errors.push(e.message));
const base=process.env.BROWSER_BASE_URL||'http://127.0.0.1:8011';
try {
 await page.goto(base+'/login');
 await page.getByLabel('Email',{exact:true}).fill('browser@gudangandra.test');
 await page.getByLabel('Kata sandi',{exact:true}).fill('browser-test-only-2026');
 await page.getByRole('button',{name:'Masuk',exact:true}).click();await page.waitForURL(base+'/');
 await page.getByRole('heading',{name:'Ringkasan gudang'}).waitFor();
 fs.mkdirSync('docs/screenshots',{recursive:true});
 const checks=[];
 for(const width of (process.env.SKIP_RESPONSIVE ? [] : [320,390,768,1280])) {
  await page.setViewportSize({width,height:900});
  for(const path of ['/','/transaksi/purchase','/transaksi/purchase/baru','/transaksi/sale/baru','/transaksi/advance/baru','/transaksi/fertilizer/baru','/transaksi/expense/baru','/transaksi/loss/baru','/transaksi/harvest/baru','/transaksi/payroll/baru','/transaksi/return/baru','/transaksi/opening/baru','/stok','/master/farmers','/master/products','/master/grades','/laporan','/laporan?mode=loss','/laporan?mode=farms','/tutup-buku','/pengaturan','/menu','/buku-besar/1']) {
   const response=await page.goto(base+path);await page.waitForTimeout(200);
   if(!response.ok())throw Error(`${path}: HTTP ${response.status()}`);
   const dims=await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth}));
   if(dims.scroll>dims.width+1)throw Error(`Overflow ${width} ${path}: ${dims.scroll}`);
   checks.push(`${width}: ${path}`);
  }
  await page.goto(base+'/');await page.screenshot({path:`docs/screenshots/dashboard-${width}.png`,fullPage:true});
 }
 await page.setViewportSize({width:390,height:900});
 await page.goto(base+'/transaksi/purchase/baru?mode=detail');
 await page.getByRole('button',{name:'Timbang',exact:true}).click();
 await page.waitForFunction(()=>document.querySelectorAll('[wire\\:key^="weight-"]').length===2);
 await page.getByRole('button',{name:'Hapus timbang 2'}).click();
 await page.getByRole('button',{name:'Simpan sementara',exact:true}).click();
 await page.waitForURL(/\/nota\/\d+$/);await page.getByText('Draft',{exact:true}).first().waitFor();
 await page.getByRole('link',{name:'Lanjutkan transaksi',exact:true}).click();await page.waitForURL(/\/edit$/);
 await page.goto(base+'/transaksi/purchase/baru?mode=detail');
 await page.locator('select[wire\\:model\\.live="form.party_id"]').selectOption({label:'Pak Ahmad · Petani'});
 await page.locator('input[wire\\:model\\.live\\.debounce\\.400ms="form.weights.0.gross"]').fill('1.5');
 await page.locator('input[wire\\:model\\.live\\.debounce\\.400ms="form.items.0.quantity"]').fill('1.5');
 await page.locator('input[wire\\:model\\.live\\.debounce\\.400ms="form.items.0.price"]').fill('5000');
 await page.locator('input[wire\\:model="form.items.0.price_reason"]').fill('Harga disepakati pada uji browser');
 page.once('dialog',dialog=>dialog.accept());
 await page.getByRole('button',{name:'Simpan transaksi',exact:true}).click();await page.waitForURL(/\/nota\/\d+$/);
 await page.getByText('Final',{exact:true}).first().waitFor();
 if(!(await page.locator('body').innerText()).includes('7.500,00'))throw Error('Final purchase total mismatch');
 await page.goto(base+'/laporan');
 const downloadPromise=page.waitForEvent('download');await page.getByRole('link',{name:'Excel',exact:true}).click();const download=await downloadPromise;
 if(await download.failure())throw Error('Excel download failed');
 await page.evaluate(()=>navigator.serviceWorker.ready);
 const cached=await page.evaluate(async()=>{const keys=await caches.keys();const urls=[];for(const key of keys){for(const req of await (await caches.open(key)).keys())urls.push(new URL(req.url).pathname);}return urls;});
 if(cached.some(path=>/\/(nota|laporan|login|transaksi)(\/|$)/.test(path)))throw Error('Sensitive page found in service worker cache');
 await context.setOffline(true);await page.goto(base+'/');await page.getByRole('heading',{name:'Koneksi terputus'}).waitFor();await context.setOffline(false);
 if(errors.length)throw Error(errors.join('\n'));
 console.log(JSON.stringify({ok:true,responsiveChecks:checks.length,livewire:'add/remove weighing, draft save/edit, final purchase 1.5 kg = Rp7,500',export:'xlsx browser download',pwa:'offline fallback; no sensitive cached pages',screenshots:process.env.SKIP_RESPONSIVE?[]:[320,390,768,1280]},null,2));
} finally {await browser.close();}
