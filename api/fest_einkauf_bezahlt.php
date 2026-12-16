<?php
// api/fest_einkauf_bezahlt.php
// AJAX (Fest-Abrechnung): Einkauf als bezahlt markieren, bezahlten Betrag ändern, Markierung zurücknehmen,
// oder alle offenen Einkäufe eines Lieferanten auf einmal als bezahlt markieren.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes.php';

header('Content-Type: application/json; charset=utf-8');

if (!Session::isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Nicht angemeldet']); exit;
}
if (!Session::checkPermission('fest', 'schreiben')) {
    echo json_encode(['success' => false, 'error' => 'Keine Berechtigung']); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Methode nicht erlaubt']); exit;
}

$abr = new FestAbrechnung();
$aktion = (string)($_POST['aktion'] ?? '');
try {
    if ($aktion === 'lieferant') {
        $festId = (int)($_POST['fest_id'] ?? 0);
        [$bezahlt, $ohnePreis] = $abr->lieferantBezahlt($festId, trim((string)($_POST['lieferant'] ?? '')));
        echo json_encode(['success' => true, 'bezahlt' => $bezahlt, 'ohne_preis' => $ohnePreis]);
        exit;
    }
    $id = (int)($_POST['id'] ?? 0);
    if ($aktion === 'bezahlt') {
        $roh = trim(str_replace(',', '.', (string)($_POST['betrag'] ?? '')));
        if ($roh !== '' && !is_numeric($roh)) {
            throw new RuntimeException('Der Betrag ist keine Zahl.');
        }
        $abr->einkaufBezahlt($id, $roh === '' ? null : (float)$roh);
    } elseif ($aktion === 'offen') {
        $abr->einkaufOffen($id);
    } else {
        throw new RuntimeException('Unbekannte Aktion.');
    }
    echo json_encode(['success' => true]);
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
