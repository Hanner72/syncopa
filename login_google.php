<?php
/**
 * Google OAuth Login - Redirect zu Google
 *
 * Eine Google-Anmeldung beginnt immer mit einer leeren Sitzung: wer noch (z. B. als Admin) angemeldet ist,
 * wird vorher abgemeldet. Sonst würde ein abgebrochener oder fehlgeschlagener Versuch in der alten Sitzung landen.
 * Läuft der Aufruf über eine andere Adresse als die Rückleitung (GOOGLE_REDIRECT_URI), wird zuerst auf diese
 * Adresse gewechselt – das Sitzungs-Cookie gilt nur je Adresse, die Prüfung des Rückwegs bräuchte sonst eine andere Sitzung.
 */
require_once 'config.php';
require_once 'includes.php';

Session::start();

// Prüfen ob Google OAuth aktiviert ist
if (!defined('GOOGLE_OAUTH_ENABLED') || !GOOGLE_OAUTH_ENABLED) {
    Session::setFlashMessage('danger', 'Google Login ist nicht aktiviert.');
    header('Location: login.php');
    exit;
}

// Auf die Adresse der Rückleitung wechseln, falls nötig (nur einmal, damit keine Schleife entsteht)
$rueckweg = parse_url(GOOGLE_REDIRECT_URI);
$hierHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$zielHost = strtolower(($rueckweg['host'] ?? '') . (isset($rueckweg['port']) ? ':' . $rueckweg['port'] : ''));
if ($zielHost !== '' && $hierHost !== '' && $hierHost !== $zielHost && empty($_GET['gewechselt'])
    && str_ends_with((string)($rueckweg['path'] ?? ''), '/login_google_callback.php')) {
    $ziel = ($rueckweg['scheme'] ?? 'https') . '://' . $zielHost
        . substr($rueckweg['path'], 0, -strlen('login_google_callback.php')) . 'login_google.php?gewechselt=1';
    header('Location: ' . $ziel);
    exit;
}

// Mit leerer Sitzung beginnen
if (Session::isLoggedIn()) {
    Protokoll::ereignis('logout', 'Abmeldung (vor Anmeldung mit Google)');
}
Session::destroy();
Session::start();
session_regenerate_id(true);

// CSRF-Token generieren
$state = bin2hex(random_bytes(16));
Session::set('oauth_state', $state);

// Google OAuth URL zusammenbauen
$params = [
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope' => 'email profile',
    'state' => $state,
    'access_type' => 'online',
    'prompt' => 'select_account'
];

$authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);

header('Location: ' . $authUrl);
exit;
