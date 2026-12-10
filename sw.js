/* 📱 EduCenter service worker (U7, ২০২৬-১২-১০)
 * 🔴 ইচ্ছাকৃতভাবে প্রায় কিছুই ক্যাশ করে না — শুধু "ইন্টারনেট নেই" পাতা। সব পাতা সবসময় নেট থেকে
 *    আসে (পুরনো দাম/নোটিশ কখনো দেখাবে না)। নেট না থাকলে শুধু পাতা-খোলার অনুরোধে offline.html।
 * 🔴 অ্যাডমিন, POST, অন্য সাইট — কিছুতেই হাত দেয় না (respondWith ডাকা হয় না = ব্রাউজারের স্বাভাবিক আচরণ)।
 * বদলালে নিচের VERSION বাড়ান — পুরনো ক্যাশ মুছে যায়। */
var VERSION = 'edu-offline-v1';
var OFFLINE = 'offline.html';

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(VERSION).then(function (c) { return c.add(new Request(OFFLINE, { cache: 'reload' })); }));
  self.skipWaiting();
});

self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== VERSION; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET' || req.mode !== 'navigate') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (/\/admin(\/|$)/.test(url.pathname)) return;
  e.respondWith(fetch(req).catch(function () {
    return caches.match(OFFLINE).then(function (r) {
      return r || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
    });
  }));
});
