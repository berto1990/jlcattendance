const CACHE_NAME = 'attendance-v1';
const ASSETS = [
  'index.php',
  'outside.php',
  'manifest.json'
];

// I-install ang Service Worker at i-cache ang mga basic files
self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => {
      return cache.addAll(ASSETS);
    })
  );
});

// Gamitin ang cache kapag offline o mahina ang internet
self.addEventListener('fetch', event => {
  event.respondWith(
    fetch(event.request).catch(() => {
      return caches.match(event.request);
    })
  );
});