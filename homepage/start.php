<?php
/**
 * Öffentliche Vereins-Homepage (Modul „Homepage“ von Syncopa).
 *
 * Wird vom Starter im übergeordneten Ordner eingebunden (angelegt von HomepageStarter):
 *     define('HP_APP_ORDNER', 'app');
 *     require __DIR__ . '/app/homepage/start.php';
 * Die Homepage liegt damit im Hauptordner (z. B. public_html), Syncopa im Unterordner (z. B. /app).
 * Liegt Syncopa woanders (eigene Domain, z. B. app.verein.at), bindet der Starter start.php mit festem Pfad ein
 * und nennt die Adresse von Syncopa: define('HP_SYNCOPA_URL', 'https://app.verein.at');
 * Alle Adressen (Routen) stehen unten auf einen Blick; die Seiten selbst in seiten.php, Vorlagen in views/.
 */
// Nur über den Starter erreichbar (direkter Aufruf von app/homepage/start.php → 404)
if (!defined('HP_APP_ORDNER') && !defined('HP_SYNCOPA_URL')) {
    http_response_code(404);
    exit;
}
define('APP', true);
define('HP_SYNCOPA', dirname(__DIR__));

// Die Homepage braucht keine Anmeldung – keine Sitzungs-Cookies für Besucher
ini_set('session.use_cookies', '0');

require HP_SYNCOPA . '/config.php';
require HP_SYNCOPA . '/includes.php';
require __DIR__ . '/kern.php';
require __DIR__ . '/seiten.php';
require __DIR__ . '/pwa.php';

if (!Homepage::aktiv()) {
    // Modul ausgeschaltet: direkt zur Verwaltung
    header('Location: ' . app_url(), true, 302);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

route('GET', '/', 'seite_start');
route('GET', '/termine', 'seite_termine');
route('GET', '/termine.ics', 'seite_termine_ics');
route('GET', '/kalender', 'seite_kalender_hilfe');
route('GET', '/whatsapp', 'seite_whatsapp');
route('GET', '/app', 'seite_app');
route('GET', '/manifest.webmanifest', 'seite_manifest');
route('GET', '/app-icon/{name}', 'seite_app_icon');
route('GET', '/offline', 'seite_offline');
route('GET', '/sw.js', 'seite_sw');
route('GET', '/schrift/{name}', 'seite_schrift');
route('GET', '/termin/{slug}', 'seite_termin');
route('GET', '/galerien', 'seite_galerien');
route('GET', '/galerie/{slug}', 'seite_galerie');
route('GET', '/mitglieder', 'seite_mitglieder');
route('GET', '/chronik', 'seite_chronik');
route('GET', '/videos', 'seite_videos');
route('GET', '/aufnahmen', 'seite_aufnahmen');
route('GET', '/seite/{slug}', 'seite_inhalt');
// Frühere Adressen der Verwaltung führen zu Syncopa
route('GET', '/admin', fn() => redirect(app_url()));

dispatch();
