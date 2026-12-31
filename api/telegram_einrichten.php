<?php
/**
 * api/telegram_einrichten.php (nur Administratoren, Einstellungen → Telegram)
 * POST aktion=pruefen  [token]  → Name des Bots (prüft Token und Verbindung)
 * POST aktion=chats    [token]  → Kanäle/Gruppen, in denen der Bot zuletzt Nachrichten gesehen hat (Chat-ID finden)
 * POST aktion=test     chat     → kurze Testnachricht an diesen Chat
 * Ohne token wird der gespeicherte verwendet.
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
if (Session::getRole() !== 'admin') $antwort(['success' => false, 'error' => 'Nur Administratoren.'], 403);

$token = trim((string)($_POST['token'] ?? ''));
if ($token === '') $token = Telegram::token();
if (!Telegram::tokenGueltig($token)) $antwort(['success' => false, 'error' => 'Bitte einen gültigen Bot-Token eintragen (von @BotFather, Form 123456789:ABC…).'], 400);

try {
    switch ((string)($_POST['aktion'] ?? '')) {
        case 'pruefen':
            $antwort(['success' => true] + Telegram::pruefen($token));
        case 'chats':
            $antwort(['success' => true, 'chats' => Telegram::chatsFinden($token)]);
        case 'test':
            $chat = trim((string)($_POST['chat'] ?? ''));
            if (!Telegram::chatGueltig($chat)) $antwort(['success' => false, 'error' => 'Ungültige Chat-ID (@kanalname oder -100…).'], 400);
            Telegram::sendenMitToken($token, $chat, '✅ Testnachricht von ' . WhatsApp::vereinsname() . ' (Syncopa) – der Bot kann hier schreiben.');
            $antwort(['success' => true]);
        default:
            $antwort(['success' => false, 'error' => 'Unbekannte Aktion.'], 400);
    }
} catch (RuntimeException $e) {
    $antwort(['success' => false, 'error' => $e->getMessage()]); // 200: ein 5xx wird von vorgeschalteten Proxys oft ersetzt
}
