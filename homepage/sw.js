/*
 * Hintergrund-Helfer (Service Worker) für die installierbare App.
 * - Seiten: immer zuerst aus dem Internet (aktuell), ohne Verbindung die zuletzt gespeicherte Version
 * - CSS/JS/Schriften/Bilder: aus dem Zwischenspeicher (schnell), Bilder höchstens 300 Stück
 * - Verwaltung (Syncopa unter /app/) und Kalender-Abo werden nie zwischengespeichert – außer Bilder/Assets der Homepage
 * Nach Änderungen an dieser Datei VERSION erhöhen.
 */
const VERSION = 'v1';
const PAGES = 'hp-seiten-' + VERSION;
const STATIC = 'hp-dateien-' + VERSION;
const IMAGES = 'hp-bilder-' + VERSION;
const BASE = new URL(self.registration.scope).pathname;           // z.B. "/www/"
const OFFLINE = BASE + 'index.php/offline';
// Ordner von Syncopa (z. B. "/app/"): Verwaltung nie zwischenspeichern – nur Bilder und Dateien der Homepage daraus
const APP = (new URL(location.href).searchParams.get('app') || '/app').replace(/\/?$/, '/');

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(PAGES).then((c) => c.add(OFFLINE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k.startsWith('hp-') && ![PAGES, STATIC, IMAGES].includes(k)).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

function skip(url) {
    const p = url.pathname;
    return url.origin !== location.origin
        || p.includes('/admin')
        || (p.startsWith(APP) && !p.startsWith(APP + 'assets/homepage/') && !p.startsWith(APP + 'uploads/homepage/'))
        || p.endsWith('.ics')
        || p.endsWith('manifest.webmanifest')
        || p.endsWith('/sw.js');
}

async function trim(cacheName, max) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    for (let i = 0; i < keys.length - max; i++) await cache.delete(keys[i]);
}

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (skip(url)) return;

    // Seiten: Netz zuerst, sonst gespeicherte Version, sonst Offline-Seite
    if (req.mode === 'navigate') {
        event.respondWith((async () => {
            try {
                const res = await fetch(req);
                if (res.ok && res.type === 'basic') {
                    const copy = res.clone();
                    caches.open(PAGES).then((c) => c.put(req, copy)).then(() => trim(PAGES, 60));
                }
                return res;
            } catch (e) {
                return (await caches.match(req, { ignoreVary: true })) || (await caches.match(OFFLINE)) || Response.error();
            }
        })());
        return;
    }

    // Dateien und Bilder: Zwischenspeicher zuerst
    const isImage = url.pathname.includes('/uploads/homepage/') || req.destination === 'image';
    const isStatic = url.pathname.includes('/assets/homepage/') || url.pathname.includes('/schrift/');
    if (!isImage && !isStatic) return;
    const cacheName = isImage ? IMAGES : STATIC;
    event.respondWith((async () => {
        const hit = await caches.match(req);
        if (hit) return hit;
        const res = await fetch(req);
        if (res.ok && res.type === 'basic') {
            const copy = res.clone();
            caches.open(cacheName).then((c) => c.put(req, copy)).then(() => isImage && trim(IMAGES, 300));
        }
        return res;
    })());
});
