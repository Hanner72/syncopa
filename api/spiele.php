<?php
// api/spiele.php
// JSON-Schnittstelle der Spiele (classes/Spiele.php)
//   GET  ?spiel=…&aktion=rangliste&zeitraum=woche|jahr|ewig[&variante=…]
//   POST ?spiel=…&aktion=start  [{variante}]        -> {token}
//   POST ?spiel=…&aktion=ende  {token,punkte,zuege} -> {platz,best,woche,neuerBestwert}
// POST nur als JSON und mit Prüfzeichen (csrf.js hängt es automatisch an).
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function spAntwort(array $daten, int $code = 200): never {
    http_response_code($code);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
}

function spEingabe(): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') spAntwort(['fehler' => 'POST erwartet'], 405);
    if (!str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        spAntwort(['fehler' => 'Ungültige Anfrage'], 415);
    }
    $d = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($d) ? $d : [];
}

if (!Session::isLoggedIn()) spAntwort(['fehler' => 'Bitte in Syncopa anmelden'], 401);
$spiel = (string)($_GET['spiel'] ?? '');
if (!isset(Spiele::SPIELE[$spiel])) spAntwort(['fehler' => 'Unbekanntes Spiel'], 400);
if (!Spiele::aktiv($spiel)) spAntwort(['fehler' => 'Dieses Spiel ist ausgeschaltet'], 403);

$ich = (int)Session::getUserId();
$sp = new Spiele();

try {
    switch ((string)($_GET['aktion'] ?? '')) {
        case 'rangliste':
            $zeitraum = (string)($_GET['zeitraum'] ?? 'woche');
            if (!isset(Spiele::ZEITRAEUME[$zeitraum])) $zeitraum = 'woche';
            $variante = Spiele::variante($spiel, (string)($_GET['variante'] ?? ''));
            spAntwort($sp->rangliste($spiel, $zeitraum, $ich, Spiele::RANGLISTE_LAENGE, $variante));

        case 'start':
            $d = spEingabe();
            spAntwort(['token' => $sp->starten($spiel, $ich, is_string($d['variante'] ?? null) ? $d['variante'] : '')]);

        case 'ende':
            $d = spEingabe();
            $punkte = filter_var($d['punkte'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $zuege  = filter_var($d['zuege'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($punkte === false || $zuege === false) spAntwort(['fehler' => 'Ungültige Daten'], 422);
            spAntwort($sp->beenden($spiel, $ich, (string)($d['token'] ?? ''), $punkte, $zuege));

        default:
            spAntwort(['fehler' => 'Unbekannte Aktion'], 400);
    }
} catch (InvalidArgumentException $e) {
    spAntwort(['fehler' => $e->getMessage()], 422);
} catch (RuntimeException $e) {
    spAntwort(['fehler' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log('Spiele: ' . $e->getMessage());
    spAntwort(['fehler' => 'Serverfehler'], 500);
}
