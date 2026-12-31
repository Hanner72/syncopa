<?php
// api/bmv_abgleich.php
// Startet den Abgleich der Ausrückungen mit dem BMV. Wird im Hintergrund aufgerufen (includes/footer.php) und vom Knopf
// „Jetzt abgleichen“. Nimmt keine Daten entgegen: Was übertragen wird, steht schon in Syncopa (vorgemerkte Ausrückungen).
require_once '../config.php';
require_once '../includes.php';

header('Content-Type: application/json; charset=utf-8');
Session::requireLogin();

$antwort = function (int $code, array $daten): void {
    http_response_code($code);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $antwort(405, ['success' => false, 'message' => 'Methode nicht erlaubt']);
if (!BmvAbgleich::aktiv()) $antwort(200, ['success' => true, 'nichts' => true]);

$darf   = Session::checkPermission('ausrueckungen', 'schreiben');
$sofort = $darf && !empty($_POST['sofort']);
if (!$sofort && !BmvAbgleich::faellig()) $antwort(200, ['success' => true, 'nichts' => true]);
unset($_SESSION['bmv_holen']);
session_write_close(); // andere Seiten nicht aufhalten, solange der BMV arbeitet
ignore_user_abort(true);
set_time_limit(180);
Protokoll::aussetzen(); // Änderungen aus dem BMV sind keine Handlung dieses Benutzers

try {
    if ($sofort) BmvAbgleich::gleichNochmal();
    $e = BmvAbgleich::ausfuehren(new BmvApi());
} catch (\Throwable $f) {
    error_log('BMV-Abgleich fehlgeschlagen: ' . $f->getMessage());
    $antwort(200, ['success' => false, 'message' => $darf ? $f->getMessage() : 'Abgleich nicht möglich']);
}
if ($e === null) $antwort(200, ['success' => true, 'laeuft' => true]);
if ($e['neu'] || $e['geholt'] || $e['gesendet'] || $e['geloescht'] || $e['fehler']) {
    Protokoll::ereignis('BMV-Abgleich', "Ausrückungen mit dem BMV abgeglichen: {$e['neu']} neu aus dem BMV, {$e['geholt']} aus dem BMV geändert, {$e['gesendet']} an den BMV übertragen, {$e['geloescht']} im BMV gelöscht"
        . ($e['fehler'] ? ', ' . count($e['fehler']) . ' mit Fehler' : ''), 0, 'System');
}
if (!$darf) $e['fehler'] = [];
$antwort(200, ['success' => true] + $e);
