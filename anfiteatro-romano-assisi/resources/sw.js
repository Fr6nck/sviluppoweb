/* Service worker of the owner app. Served by PHP at <base>/sw.js, which fills in the three
   placeholders. It shows notifications, sets the number on the app icon, opens the right page
   when a notification is tapped, and shows an offline page. It never caches admin pages:
   they carry personal data and must always come fresh from the server. */
var BASE = '__BASE__';
var OFFLINE = BASE + '/offline';
var SHELL = __SHELL__;
var CACHE = 'ara-admin-__VERSION__';

self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(CACHE).then(function (cache) { return cache.addAll([OFFLINE].concat(SHELL)); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (key) { return key !== CACHE; }).map(function (key) { return caches.delete(key); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (event) {
  var request = event.request;
  if (request.method !== 'GET') { return; }
  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(function () { return caches.match(OFFLINE); }));
    return;
  }
  // The few files the offline page needs: network first, the stored copy only without network.
  if (SHELL.indexOf(new URL(request.url).pathname + new URL(request.url).search) !== -1) {
    event.respondWith(fetch(request).catch(function () { return caches.match(request); }));
  }
});

self.addEventListener('push', function (event) {
  var data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
  var jobs = [self.registration.showNotification(data.title || 'Gestione', {
    body: data.body || '', icon: '__ICON__', badge: '__BADGE__', tag: data.tag || 'ara', renotify: true, data: { url: data.url || BASE }
  })];
  if (typeof data.badge === 'number' && 'setAppBadge' in navigator) {
    jobs.push(data.badge > 0 ? navigator.setAppBadge(data.badge) : navigator.clearAppBadge());
  }
  event.waitUntil(Promise.all(jobs));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = (event.notification.data && event.notification.data.url) || BASE;
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      if (new URL(list[i].url).pathname.indexOf(BASE) === 0 && 'focus' in list[i]) {
        return list[i].focus().then(function (client) { return 'navigate' in client ? client.navigate(url) : client; });
      }
    }
    return self.clients.openWindow(url);
  }));
});
