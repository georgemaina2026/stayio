/**
 * Protech POS Sales — service worker.
 * App shell is cached for instant/offline loads; API calls are always
 * network-first (falling back to nothing — live figures shouldn't go stale
 * silently).
 */
var CACHE = 'pos-sales-v1';
var SHELL = ['./', './index.html', './manifest.json', './icon.svg'];

self.addEventListener('install', function (e) {
    e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(SHELL); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (e) {
    e.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (e) {
    var url = new URL(e.request.url);
    // API: network only (data must be live)
    if (url.pathname.indexOf('/api/') !== -1) { return; }
    // Shell: cache-first, refresh in background
    e.respondWith(
        caches.match(e.request).then(function (hit) {
            var fresh = fetch(e.request).then(function (resp) {
                if (resp && resp.ok && e.request.method === 'GET') {
                    var copy = resp.clone();
                    caches.open(CACHE).then(function (c) { c.put(e.request, copy); });
                }
                return resp;
            }).catch(function () { return hit; });
            return hit || fresh;
        })
    );
});
