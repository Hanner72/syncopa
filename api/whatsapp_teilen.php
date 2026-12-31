<?php
/**
 * api/whatsapp_teilen.php
 * GET  ?quelle=ausrueckung|kalender&id=…  → Texte für das Teilen-Fenster (je Anlass), Gruppenvorschlag, letzte Vermerke
 * POST quelle, id, anlass, text, gruppe[, dienst] → vermerkt, dass die Nachricht in WhatsApp geöffnet (bzw. für Telegram kopiert) wurde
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

if (!WhatsApp::darfTeilen()) $antwort(['success' => false, 'error' => 'Keine Berechtigung zum Teilen.'], 403);

$quelle = (string)($_POST['quelle'] ?? $_GET['quelle'] ?? '');
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $anlass = (string)($_POST['anlass'] ?? '');
        $text = trim((string)($_POST['text'] ?? ''));
        if ($text === '') $antwort(['success' => false, 'error' => 'Die Nachricht ist leer.'], 400);
        if ($quelle !== 'frei') {
            if (!in_array($quelle, ['ausrueckung', 'kalender'], true) || !WhatsApp::termin($quelle, $id)) $antwort(['success' => false, 'error' => 'Termin nicht gefunden.'], 404);
        } else {
            $anlass = 'frei';
        }
        $dienst = ($_POST['dienst'] ?? '') === 'telegram' && in_array('telegram', WhatsApp::dienste(), true) ? 'telegram' : 'whatsapp';
        WhatsApp::vermerken($quelle, $quelle === 'frei' ? null : $id, $anlass, $text, (string)($_POST['gruppe'] ?? ''), $dienst);
        $antwort(['success' => true]);
    }

    if (!in_array($quelle, ['ausrueckung', 'kalender'], true)) $antwort(['success' => false, 'error' => 'Unbekannte Quelle.'], 400);
    $termin = WhatsApp::termin($quelle, $id);
    if (!$termin) $antwort(['success' => false, 'error' => 'Termin nicht gefunden.'], 404);
    $antwort(['success' => true] + WhatsApp::fensterDaten($quelle, $termin));
} catch (RuntimeException $e) {
    $antwort(['success' => false, 'error' => $e->getMessage()], 400);
}
