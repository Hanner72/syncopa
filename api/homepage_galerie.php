<?php
// api/homepage_galerie.php – Bilder einer Homepage-Galerie: hochladen, sortieren, Titelbild (Galerie bzw. Startseite), Beschriftung, Bildausschnitt, löschen
require_once '../config.php';
require_once '../includes.php';

header('Content-Type: application/json; charset=utf-8');
Session::requireLogin();

$antwort = function (array $daten, int $code = 200) {
    http_response_code($code);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
};

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $antwort(['success' => false, 'error' => 'Nur POST.'], 405);
    $aktion = (string)($_POST['aktion'] ?? '');
    if (!Session::checkPermission('homepage', $aktion === 'loeschen' ? 'loeschen' : 'schreiben')) {
        $antwort(['success' => false, 'error' => 'Keine Berechtigung.'], 403);
    }
    $db = Database::getInstance();
    $galerieId = (int)($_POST['galerie'] ?? 0);
    $galerie = $db->fetchOne("SELECT id, titel FROM hp_galerien WHERE id = ?", [$galerieId]);
    if (!$galerie) $antwort(['success' => false, 'error' => 'Galerie nicht gefunden.'], 404);
    $bildId = (int)($_POST['bild'] ?? 0);
    $bild = $bildId ? $db->fetchOne("SELECT * FROM hp_galerie_bilder WHERE id = ? AND galerie_id = ?", [$bildId, $galerieId]) : null;
    if ($bildId && !$bild) $antwort(['success' => false, 'error' => 'Bild nicht gefunden.'], 404);

    switch ($aktion) {
        case 'hochladen':
            $f = $_FILES['bild'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Hochladen fehlgeschlagen (Fehler ' . ($f['error'] ?? '?') . ').');
            $neu = HomepageInhalte::galeriebildSpeichern($f['tmp_name'], $galerieId, (string)($_POST['name'] ?? $f['name']));
            $sort = (int)$db->fetchOne("SELECT COALESCE(MAX(sortierung), 0) + 1 AS n FROM hp_galerie_bilder WHERE galerie_id = ?", [$galerieId])['n'];
            $db->execute("INSERT INTO hp_galerie_bilder (galerie_id, datei, vorschau, breite, hoehe, sortierung) VALUES (?, ?, ?, ?, ?, ?)",
                [$galerieId, $neu['datei'], $neu['vorschau'], $neu['breite'], $neu['hoehe'], $sort]);
            $antwort(['success' => true, 'id' => (int)$db->lastInsertId(), 'vorschau' => 'uploads/' . $neu['vorschau'], 'datei' => 'uploads/' . $neu['datei']]);
        case 'sortieren':
            $reihe = array_values(array_filter(array_map('intval', explode(',', (string)($_POST['reihenfolge'] ?? '')))));
            $db->beginTransaction();
            foreach ($reihe as $i => $id) {
                $db->execute("UPDATE hp_galerie_bilder SET sortierung = ? WHERE id = ? AND galerie_id = ?", [$i + 1, $id, $galerieId]);
            }
            $db->commit();
            $antwort(['success' => true]);
        case 'titelbild':
            if (!$bild) throw new RuntimeException('Kein Bild gewählt.');
            $db->execute("UPDATE hp_galerien SET titelbild_id = ? WHERE id = ?", [$bildId, $galerieId]);
            $antwort(['success' => true]);
        case 'startbild':
            // Titelbild der Startseite festlegen bzw. (nochmal geklickt) wieder auf automatisch
            if (!$bild) throw new RuntimeException('Kein Bild gewählt.');
            $an = (int)Homepage::wert('hp_startbild') !== $bildId;
            Homepage::speichern(['hp_startbild' => $an ? (string)$bildId : '']);
            $antwort(['success' => true, 'startbild' => $an]);
        case 'beschriftung':
            if (!$bild) throw new RuntimeException('Kein Bild gewählt.');
            $db->execute("UPDATE hp_galerie_bilder SET beschriftung = ? WHERE id = ?", [mb_substr(trim((string)($_POST['text'] ?? '')), 0, 500) ?: null, $bildId]);
            $antwort(['success' => true]);
        case 'fokus':
            if (!$bild) throw new RuntimeException('Kein Bild gewählt.');
            $x = max(0, min(100, (int)($_POST['x'] ?? 50)));
            $y = max(0, min(100, (int)($_POST['y'] ?? 50)));
            $db->execute("UPDATE hp_galerie_bilder SET fokus_x = ?, fokus_y = ?, fokus_quelle = 'hand' WHERE id = ?", [$x, $y, $bildId]);
            $antwort(['success' => true, 'x' => $x, 'y' => $y]);
        case 'loeschen':
            if (!$bild) throw new RuntimeException('Kein Bild gewählt.');
            $db->execute("DELETE FROM hp_galerie_bilder WHERE id = ?", [$bildId]);
            $db->execute("UPDATE hp_galerien SET titelbild_id = NULL WHERE id = ? AND titelbild_id = ?", [$galerieId, $bildId]);
            if ((int)Homepage::wert('hp_startbild') === $bildId) Homepage::speichern(['hp_startbild' => '']);
            HomepageInhalte::dateiLoeschen($bild['datei']);
            HomepageInhalte::dateiLoeschen($bild['vorschau']);
            $antwort(['success' => true]);
    }
    $antwort(['success' => false, 'error' => 'Unbekannte Aktion.'], 400);
} catch (RuntimeException $e) {
    $antwort(['success' => false, 'error' => $e->getMessage()], 400);
}
