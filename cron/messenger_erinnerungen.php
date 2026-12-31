<?php
// cron/messenger_erinnerungen.php
// Sendet fällige Termin-Erinnerungen automatisch über den Telegram-Bot (Einstellungen → Telegram → „Erinnerungen automatisch senden“).
// Vorlauf wie bei WhatsApp („Erinnerung vorschlagen“), gesendet wird ab der eingestellten Uhrzeit an alle Ziele, bei denen die Termin-Art angehakt ist.
// Jeder Termin bekommt höchstens eine Erinnerung (Vermerk in whatsapp_geteilt, dienst = telegram).
// Nur über die Kommandozeile, z. B. alle 15 Minuten als Webserver-Benutzer:
//   */15 * * * * www-data php /var/www/html/syncopa/cron/messenger_erinnerungen.php >/dev/null 2>&1
// -v: Ausgabe, was gesendet wurde
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes.php';

$ausgabe = in_array('-v', $argv, true);

if (!Telegram::bereit() || !Telegram::autoErinnerung()) {
    if ($ausgabe) echo "Telegram oder automatische Erinnerungen sind ausgeschaltet.\n";
    exit(0);
}
if ((int)date('G') < Telegram::erinnerungStunde()) {
    if ($ausgabe) echo 'Erst ab ' . sprintf('%02d:00', Telegram::erinnerungStunde()) . " Uhr.\n";
    exit(0);
}

$fehler = 0;
// Ohne angemeldeten Benutzer gibt es keinen Formationsfilter: alle Termine
foreach (WhatsApp::faelligeErinnerungen('telegram') as $f) {
    $termin = WhatsApp::termin($f['quelle'], (int)$f['id']);
    if (!$termin) continue;
    $text = WhatsApp::text($f['quelle'], $termin, 'erinnerung', 'telegram');
    // An jedes Ziel, das diese Termin-Art bekommt (Einstellungen → Telegram → „Erinnerungen für“)
    foreach (Telegram::erinnerungZiele($f['quelle'], (string)($termin['typ'] ?? '')) as $ziel) {
        $zielText = Telegram::textFuer($text, $ziel, WhatsApp::abstimmZeile($f['quelle'], $termin), WhatsApp::infoZeile($f['quelle'], $termin));
        try {
            Telegram::senden($ziel['chat'], $zielText);
            WhatsApp::vermerken($f['quelle'], (int)$f['id'], 'erinnerung', $zielText, $ziel['name'], 'telegram');
            if ($ausgabe) echo "Erinnerung gesendet: {$termin['titel']} → {$ziel['name']}\n";
        } catch (\Throwable $e) {
            $fehler++;
            fwrite(STDERR, "{$termin['titel']} → {$ziel['name']}: " . $e->getMessage() . "\n");
        }
    }
}
exit($fehler ? 1 : 0);
