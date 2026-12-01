/* ChiMangia — area ospiti installata sul telefono.
 * Solo una cosa: se manca la rete, al posto della pagina d'errore del browser compare offline.html.
 * Le pagine non vengono mai salvate in memoria: prenotazioni e menù arrivano sempre dal server. */
'use strict';

var CACHE = 'cm-ospiti-5.4.1';
var OFFLINE = 'offline.html';

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll([OFFLINE, '../assets/css/app.css']); }));
  self.skipWaiting();
});

self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf('cm-ospiti-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (e) {
  if (e.request.mode !== 'navigate') {
    return;
  }
  e.respondWith(fetch(e.request).catch(function () {
    return caches.open(CACHE).then(function (c) { return c.match(OFFLINE); });
  }));
});
