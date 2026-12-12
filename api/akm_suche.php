<?php
// api/akm_suche.php
// AKM-Werke suchen (?q=…) oder zu einem Stück vorschlagen (?titel=…&komponist=…&arrangeur=…)
require_once '../config.php';
require_once '../includes.php';

header('Content-Type: application/json; charset=utf-8');
Session::requireLogin();
if (!Session::checkPermission('noten', 'schreiben')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Keine Berechtigung']);
    exit;
}
$text = fn(string $k) => is_string($_GET[$k] ?? null) ? mb_substr(trim($_GET[$k]), 0, 200) : '';

try {
    AkmWerke::holenFallsNoetig();
    $werke = $text('q') !== '' ? AkmWerke::suchen($text('q')) : AkmWerke::vorschlaege($text('titel'), $text('komponist'), $text('arrangeur'));
} catch (RuntimeException $e) {
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}
// Schreibweise für die Übernahme ins Formular
foreach ($werke as &$w) {
    $w['schoen'] = ['titel' => AkmWerke::schoen($w['titel']), 'komponist' => AkmWerke::schoen($w['komponist']), 'arrangeur' => AkmWerke::schoen($w['arrangeur'])];
}
unset($w);
echo json_encode(['success' => true, 'werke' => $werke], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
