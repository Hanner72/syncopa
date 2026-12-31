<?php
// api/noten_akm.php
// AKM-Werk einem Stück zuweisen (adresse) oder die Zuweisung entfernen (adresse leer)
require_once '../config.php';
require_once '../includes.php';

header('Content-Type: application/json; charset=utf-8');
Session::requireLogin();

$fehler = function (int $code, string $text): void {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $text], JSON_UNESCAPED_UNICODE);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $fehler(405, 'Methode nicht erlaubt');
if (!Session::checkPermission('noten', 'schreiben')) $fehler(403, 'Keine Berechtigung');

$id      = (int)($_POST['noten_id'] ?? 0);
$adresse = is_string($_POST['adresse'] ?? null) ? trim($_POST['adresse']) : '';
if (!$id || !(new Noten())->getById($id)) $fehler(404, 'Stück nicht gefunden');

try {
    $adresse === '' ? AkmWerke::entfernen($id) : AkmWerke::zuweisen($id, $adresse);
} catch (RuntimeException $e) {
    $fehler(400, $e->getMessage());
}
echo json_encode(['success' => true]);
