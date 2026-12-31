<?php
/**
 * api/telegram_senden.php
 * POST quelle, id, anlass, text, ziel  → sendet die Nachricht über den Bot an das Telegram-Ziel (Name aus den Einstellungen)
 *                                        und vermerkt sie (whatsapp_geteilt, dienst = telegram)
 */
require_once '../config.php';
require_once '../includes.php';

Session::requireLogin();
header('Content-Type: application/json; charset=utf-8');

$antwort = function (array $daten, int $code = 200) {
    http_response_code($code);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $antwort(['success' => false, 'error' => 'Nur POST.'], 405);
if (!WhatsApp::darfTeilen() || !Telegram::bereit()) $antwort(['success' => false, 'error' => 'Telegram ist nicht eingeschaltet oder keine Berechtigung.'], 403);

$quelle = (string)($_POST['quelle'] ?? '');
$id = (int)($_POST['id'] ?? 0);
$anlass = (string)($_POST['anlass'] ?? '');
$text = trim((string)($_POST['text'] ?? ''));
$ziel = Telegram::ziel((string)($_POST['ziel'] ?? ''));

if ($text === '') $antwort(['success' => false, 'error' => 'Die Nachricht ist leer.'], 400);
if (!$ziel) $antwort(['success' => false, 'error' => 'Unbekanntes Telegram-Ziel.'], 400);
if ($quelle === 'frei') {
    $anlass = 'frei';
} elseif (!in_array($quelle, ['ausrueckung', 'kalender'], true) || !WhatsApp::termin($quelle, $id)) {
    $antwort(['success' => false, 'error' => 'Termin nicht gefunden.'], 404);
}

try {
    Telegram::senden($ziel['chat'], $text);
} catch (RuntimeException $e) {
    $antwort(['success' => false, 'error' => $e->getMessage()]); // 200: ein 5xx wird von vorgeschalteten Proxys oft ersetzt
}
WhatsApp::vermerken($quelle, $quelle === 'frei' ? null : $id, $anlass, $text, $ziel['name'], 'telegram');
$antwort(['success' => true, 'ziel' => $ziel['name']]);
