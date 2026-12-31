<?php
/**
 * Google OAuth Callback
 * Verarbeitet die Antwort von Google und loggt den Benutzer ein
 */
require_once 'config.php';
require_once 'includes.php';

Session::start();

// Jeder Fehler beendet die Sitzung: ein fehlgeschlagener Versuch darf nie in einer alten (z. B. Admin-)Sitzung weiterlaufen
$abbruch = function (string $text): void {
    Session::destroy();
    Session::start();
    session_regenerate_id(true);
    Session::setFlashMessage('danger', $text);
    header('Location: login.php');
    exit;
};
$erwartet = (string)Session::get('oauth_state', '');
Session::remove('oauth_state');

// Prüfen ob Google OAuth aktiviert ist
if (!defined('GOOGLE_OAUTH_ENABLED') || !GOOGLE_OAUTH_ENABLED) {
    $abbruch('Google Login ist nicht aktiviert.');
}

// Fehler von Google prüfen
if (isset($_GET['error'])) {
    $abbruch('Google Login abgebrochen.');
}

// CSRF-Token prüfen
if ($erwartet === '' || !is_string($_GET['state'] ?? null) || !hash_equals($erwartet, $_GET['state'])) {
    $abbruch('Die Anmeldung mit Google konnte nicht abgeschlossen werden (Sicherheitsprüfung). Bitte erneut auf „Google“ klicken.');
}

// Authorization Code prüfen
if (!isset($_GET['code'])) {
    $abbruch('Kein Autorisierungscode erhalten.');
}

$code = $_GET['code'];

// Access Token von Google holen
$tokenUrl = 'https://oauth2.googleapis.com/token';
$tokenData = [
    'code' => $code,
    'client_id' => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'grant_type' => 'authorization_code'
];

$ch = curl_init($tokenUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($tokenData));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
$tokenResponse = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    $abbruch('Fehler beim Abrufen des Tokens von Google.');
}

$tokenJson = json_decode($tokenResponse, true);
if (!isset($tokenJson['access_token'])) {
    $abbruch('Kein Access Token erhalten.');
}

$accessToken = $tokenJson['access_token'];

// Benutzerdaten von Google holen
$userInfoUrl = 'https://www.googleapis.com/oauth2/v2/userinfo';
$ch = curl_init($userInfoUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $accessToken]);
$userResponse = curl_exec($ch);
curl_close($ch);

$googleUser = json_decode($userResponse, true);

if (!isset($googleUser['email'])) {
    $abbruch('Keine E-Mail-Adresse von Google erhalten.');
}

$db = Database::getInstance();
try {
    $konto = GoogleAnmeldung::konto($googleUser);
} catch (RuntimeException $e) {
    $abbruch($e->getMessage());
}
$userId = (int)$konto['id'];
$rolle = $konto['rolle'];
$benutzername = $konto['benutzername'];

// Alle Rollen des Benutzers laden
$userRollen = $db->fetchAll(
    "SELECT r.id, r.name, r.ist_admin
     FROM benutzer_rollen br
     JOIN rollen r ON br.rolle_id = r.id
     WHERE br.benutzer_id = ? AND r.aktiv = 1",
    [$userId]
);
$rollenIds = array_column($userRollen, 'id');
$istAdmin  = !empty(array_filter($userRollen, fn($r) => $r['ist_admin']));

// Login durchführen: mit leerer Sitzung, damit nichts aus einer früheren Anmeldung übrig bleibt
$nachLogin = (string)Session::get('nach_login', '');   // gemerkte Seite über das Leeren der Sitzung retten
Session::destroy();
Session::start();
Sicherheit::sitzungErneuern(); // neue Sitzungskennung nach der Anmeldung
Session::set('user_id',   $userId);
Session::set('username',  $benutzername);
Session::set('rolle',     $rolle);
Session::set('rollen_ids', $rollenIds);
Session::set('ist_admin',  $istAdmin);

// Letzten Login aktualisieren
$db->execute("UPDATE benutzer SET letzter_login = NOW() WHERE id = ?", [$userId]);

// Aktivitätslog: welches Google-Konto und wie es zugeordnet wurde
$wege = ['google_id' => 'erkannt an der Google-Kennung', 'email' => 'zugeordnet über die E-Mail-Adresse', 'neu' => 'neues Konto angelegt'];
Protokoll::ereignis('login', 'Anmeldung mit Google (Google-Konto ' . $konto['google_email'] . ', ' . ($wege[$konto['weg']] ?? $konto['weg']) . ')', (int)$userId);
Session::setFlashMessage('success', 'Angemeldet mit dem Google-Konto ' . $konto['google_email'] . '.');

header('Location: ' . Session::zielNachLogin($nachLogin));
exit;
