const CACHE='gudang-andra-static-v2';
const base=new URL(self.registration.scope).pathname;
const files=['offline.html','icons/app-192.png','icons/app-512.png'].map(p=>base+p);
self.addEventListener('install',event=>event.waitUntil(caches.open(CACHE).then(c=>c.addAll(files)).then(()=>self.skipWaiting())));
self.addEventListener('activate',event=>event.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith('gudang-andra-static-')&&k!==CACHE).map(k=>caches.delete(k)))).then(()=>self.clients.claim())));
self.addEventListener('fetch',event=>{
 const req=event.request,url=new URL(req.url);
 if(req.method!=='GET'||url.origin!==self.location.origin)return;
 if(url.pathname.startsWith(base+'build/')||url.pathname.startsWith(base+'icons/')){
   event.respondWith(caches.open(CACHE).then(async c=>{
     // A proxy warning can return HTTP 200 with HTML instead of a static asset.
     const usable=res=>res.ok&&!/^text\/html\b/i.test(res.headers.get('Content-Type')||'');
     const hit=await c.match(req);
     if(hit&&usable(hit))return hit;
     if(hit)await c.delete(req);
     const res=await fetch(req,{cache:'no-cache'});
     if(usable(res)){
       await c.put(req,res.clone());
       const keys=await c.keys();
       if(keys.length>60)await c.delete(keys.find(k=>new URL(k.url).pathname.startsWith(base+'build/'))||keys[0]);
     }
     return res;
   }));
 }else if(req.mode==='navigate'){
   // Transaction, login, ledger, and report pages are never stored.
   event.respondWith(fetch(req).catch(()=>caches.match(base+'offline.html')));
 }
});
