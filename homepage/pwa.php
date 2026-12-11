<?php
/**
 * Installierbare Homepage (PWA): App-Beschreibung (Manifest), App-Symbole aus dem Vereinslogo, Offline-Seite,
 * Seite „Als App installieren“ und der Hintergrund-Helfer (Service Worker). Farben und Namen aus den Einstellungen.
 */
defined('APP') or exit;

/** App-Beschreibung für Browser/Handy */
function seite_manifest(): void
{
    $v = substr(md5(site_logo()), 0, 8);
    $icon = fn(string $name, int $size, string $purpose) => [
        'src' => url('app-icon/' . $name, ['v' => $v]), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose,
    ];
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: private, max-age=3600');
    echo json_encode([
        'id' => base_path() . '/',
        'name' => Homepage::vereinsname(),
        'short_name' => Homepage::kurzname(),
        'description' => 'Termine, Fotos und Neuigkeiten – ' . Homepage::vereinsname(),
        'lang' => 'de',
        'start_url' => url('', ['app' => 1]),
        'scope' => base_path() . '/',
        'display' => 'standalone',
        'orientation' => 'any',
        'theme_color' => Homepage::farben()['haupt-600'],
        'background_color' => '#ffffff',
        'categories' => ['music', 'entertainment', 'lifestyle'],
        'icons' => [$icon('192.png', 192, 'any'), $icon('512.png', 512, 'any'), $icon('maskable-512.png', 512, 'maskable')],
        'shortcuts' => [
            ['name' => 'Termine', 'url' => url('termine'), 'icons' => [$icon('192.png', 192, 'any')]],
            ['name' => 'Bildergalerien', 'url' => url('galerien'), 'icons' => [$icon('192.png', 192, 'any')]],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

/**
 * App-Symbol aus dem Vereinslogo (einmal erzeugt, dann zwischengespeichert in uploads/homepage/app-icons).
 * 192/512: Logo groß auf Weiß · maskable-512: mit Rand (Android schneidet zu) · apple-180: iPhone/iPad
 */
/** Schrift von der Domain der Homepage ausliefern (nur die bekannten Dateien) */
function seite_schrift(string $name): void
{
    $pfad = HP_SYNCOPA . '/assets/homepage/fonts/' . $name;
    if (!isset(HP_SCHRIFTEN[$name]) || !is_file($pfad)) {
        not_found();
    }
    header('Content-Type: font/woff2');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Content-Length: ' . filesize($pfad));
    readfile($pfad);
    exit;
}

function seite_app_icon(string $name): void
{
    $varianten = ['192.png' => [192, .86], '512.png' => [512, .86], 'maskable-512.png' => [512, .66], 'apple-180.png' => [180, .82]];
    if (!isset($varianten[$name])) {
        not_found();
    }
    [$groesse, $anteil] = $varianten[$name];
    $logo = Homepage::wert('hp_logo');
    $quelle = Homepage::datei($logo) ?? HP_SYNCOPA . '/assets/logo.png';
    $ordner = Homepage::ordner('app-icons');
    $datei = $ordner . '/' . substr(md5($quelle . filemtime($quelle)), 0, 10) . '-' . $name;
    if (!is_file($datei)) {
        $bild = Bild::laden($quelle);
        $flaeche = imagecreatetruecolor($groesse, $groesse);
        imagefill($flaeche, 0, 0, imagecolorallocate($flaeche, 255, 255, 255));
        if ($bild) {
            $w = imagesx($bild); $h = imagesy($bild);
            $f = $groesse * $anteil / max($w, $h);
            $dw = (int)round($w * $f); $dh = (int)round($h * $f);
            imagecopyresampled($flaeche, $bild, (int)(($groesse - $dw) / 2), (int)(($groesse - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
        }
        imagepng($flaeche, $datei, 9);
        @chmod($datei, 0664);
    }
    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=604800');
    readfile($datei);
}

function seite_offline(): void
{
    view('offline', ['title' => 'Keine Verbindung']);
}

function seite_app(): void
{
    view('app-install', ['title' => 'App installieren']);
}

/** Hintergrund-Helfer; darf die ganze Homepage betreuen (auch wenn er unter index.php/ liegt) */
function seite_sw(): void
{
    header('Content-Type: text/javascript; charset=utf-8');
    header('Service-Worker-Allowed: ' . base_path() . '/');
    header('Cache-Control: no-cache');
    readfile(__DIR__ . '/sw.js');
}
