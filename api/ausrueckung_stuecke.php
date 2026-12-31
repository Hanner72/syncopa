<?php
// api/ausrueckung_stuecke.php
// Gespielte Stücke einer Ausrückung eintragen, entfernen oder die Anzahl ändern (Seite ausrueckung_stuecke.php)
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
if (!Session::checkPermission('ausrueckungen', 'schreiben')) $antwort(403, ['success' => false, 'message' => 'Keine Berechtigung']);

$id      = (int)($_POST['ausrueckung_id'] ?? 0);
$notenId = (int)($_POST['noten_id'] ?? 0);
$obj     = new Ausrueckung();
if (!$id || !$notenId || !$obj->getById($id)) $antwort(404, ['success' => false, 'message' => 'Ausrückung nicht gefunden']);

try {
    switch ($_POST['aktion'] ?? '') {
        case 'dazu':   $obj->addNote($id, $notenId); break;
        case 'weg':    $obj->removeNote($id, $notenId); break;
        case 'anzahl': $obj->setNoteAnzahl($id, $notenId, (int)($_POST['anzahl'] ?? 1)); break;
        default:       $antwort(400, ['success' => false, 'message' => 'Unbekannte Aktion']);
    }
} catch (AusrueckungGesperrt $e) {
    $antwort(409, ['success' => false, 'message' => $e->getMessage()]);
} catch (InvalidArgumentException $e) {
    $antwort(400, ['success' => false, 'message' => $e->getMessage()]);
} catch (\Throwable $e) {
    $antwort(500, ['success' => false, 'message' => 'Speichern fehlgeschlagen']);
}
$antwort(200, ['success' => true]);
