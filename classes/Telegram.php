<?php
// classes/Telegram.php
// Termine über einen Telegram-Bot direkt in einen Kanal oder eine Gruppe senden – ohne Kopieren, auch automatisch (Erinnerungen per Cron).
// Der Verein legt dafür bei @BotFather einen eigenen Bot an und fügt ihn im Kanal bzw. in der Gruppe als Administrator hinzu.
// Alle Werte kommen aus den Einstellungen (tg_*); der Bot-Token wird verschlüsselt gespeichert (MailKrypto).
// Texte baut WhatsApp::text() (gleiches Format, Einladungslink von Telegram) – hier werden sie in Telegram-HTML umgewandelt.

class Telegram {

    /** Kanal/Gruppe: @benutzername oder numerische ID (Gruppen/Kanäle meist -100…) */
    public const CHAT_MUSTER = '/^(@[A-Za-z][A-Za-z0-9_]{4,31}|-?\d{5,20})$/';
    public const TOKEN_MUSTER = '/^\d{5,12}:[A-Za-z0-9_-]{30,60}$/';
    /** Einladungslink: t.me/kanalname, t.me/+code oder t.me/joinchat/code */
    public const EINLADUNG_MUSTER = '#^https://t\.me/(\+[A-Za-z0-9_-]{10,40}|joinchat/[A-Za-z0-9_-]{10,40}|[A-Za-z][A-Za-z0-9_]{4,31})/?$#';
    public const MAX_ZEICHEN = 4096;

    private static ?array $werte = null;

    private static function db(): Database { return Database::getInstance(); }

    // ------------------------------------------------------------------ Einstellungen

    public static function wert(string $schluessel, string $vorgabe = ''): string {
        if (self::$werte === null) {
            self::$werte = [];
            foreach (self::db()->fetchAll("SELECT schluessel, wert FROM einstellungen WHERE schluessel LIKE 'tg\\_%'") as $z) self::$werte[$z['schluessel']] = (string)$z['wert'];
        }
        return self::$werte[$schluessel] ?? $vorgabe;
    }

    public static function neuLaden(): void { self::$werte = null; }

    /** In den Einstellungen eingeschaltet (Standard: aus) */
    public static function aktiv(): bool { return self::wert('tg_aktiv', '0') === '1'; }

    /** Eingeschaltet und fertig eingerichtet (Token und mindestens ein Ziel) */
    public static function bereit(): bool { return self::aktiv() && self::hatToken() && self::ziele() !== []; }

    public static function hatToken(): bool { return self::wert('tg_bot_token') !== ''; }

    /** Bot-Token im Klartext (gespeichert verschlüsselt) */
    public static function token(): string {
        $g = self::wert('tg_bot_token');
        if ($g === '') return '';
        try { return MailKrypto::entschluesseln($g); } catch (\Throwable $e) { return ''; }
    }

    public static function tokenVerschluesseln(string $token): string { return MailKrypto::verschluesseln($token); }

    public static function tokenGueltig(string $token): bool { return (bool)preg_match(self::TOKEN_MUSTER, $token); }

    public static function chatGueltig(string $chat): bool { return (bool)preg_match(self::CHAT_MUSTER, trim($chat)); }

    /** Alle Termin-Arten als Schlüssel „quelle:Typ“ (für die Erinnerungs-Auswahl je Ziel) */
    public static function arten(): array {
        $liste = [];
        foreach (WhatsApp::TYPEN as $quelle => $typen) foreach ($typen as $typ) $liste[] = $quelle . ':' . $typ;
        return $liste;
    }

    /**
     * Ziele (Kanäle/Gruppen) aus den Einstellungen:
     * [['name' => …, 'chat' => …, 'erinnerung' => ['ausrueckung:Probe', …], 'einladung' => bool], …]
     * Ältere Einträge ohne „erinnerung“/„einladung“: Termin-Arten wie bisher (WhatsApp-Gruppe gleichen Namens bzw. Standard-Ziel),
     * Einladungslink nach dem früheren Schalter „Einladungslink am Ende jeder Nachricht“.
     */
    public static function ziele(): array {
        $liste = [];
        $roh = json_decode(self::wert('tg_ziele'), true);
        foreach (is_array($roh) ? $roh : [] as $z) {
            $name = trim((string)($z['name'] ?? ''));
            $chat = trim((string)($z['chat'] ?? ''));
            if ($name === '' || !self::chatGueltig($chat) || isset($liste[mb_strtolower($name)])) continue;
            $liste[mb_strtolower($name)] = [
                'name' => $name,
                'chat' => $chat,
                'erinnerung' => isset($z['erinnerung']) && is_array($z['erinnerung']) ? array_values(array_intersect(self::arten(), $z['erinnerung'])) : null,
                'einladung' => isset($z['einladung']) ? !empty($z['einladung']) : self::wert('tg_einladung_in_text', '1') === '1',
                // Einladungslink je Ziel; ältere Einträge: der frühere gemeinsame Link (auf der Homepage nur beim ersten)
                'link' => array_key_exists('link', $z) ? (self::linkGueltig((string)$z['link']) ? trim((string)$z['link']) : null) : self::alterLink(),
                'homepage' => array_key_exists('link', $z) ? !empty($z['homepage']) : ($liste === [] && self::alterLink() !== null),
                'abstimmen' => !empty($z['abstimmen']),
                'infolink' => array_key_exists('infolink', $z) ? !empty($z['infolink']) : WhatsApp::infolinkVorgabe(),
            ];
        }
        $liste = array_values($liste);
        // Alte Einträge: Termin-Arten nach der bisherigen Regel
        $standard = trim(self::wert('tg_standardziel'));
        foreach ($liste as $i => $z) {
            if ($z['erinnerung'] !== null) continue;
            $liste[$i]['erinnerung'] = [];
            foreach (self::arten() as $art) {
                $gruppe = WhatsApp::gruppen()[$art] ?? '';
                $treffer = null;
                foreach ($liste as $y) if ($gruppe !== '' && mb_strtolower($y['name']) === mb_strtolower($gruppe)) $treffer = $y['name'];
                if ($treffer === null) {
                    foreach ($liste as $y) if ($standard !== '' && mb_strtolower($y['name']) === mb_strtolower($standard)) $treffer = $y['name'];
                    $treffer ??= $liste[0]['name'];
                }
                if ($treffer === $z['name']) $liste[$i]['erinnerung'][] = $art;
            }
        }
        return $liste;
    }

    /** Ziel nach Name (Groß-/Kleinschreibung egal) oder null */
    public static function ziel(string $name): ?array {
        foreach (self::ziele() as $z) if (mb_strtolower($z['name']) === mb_strtolower(trim($name))) return $z;
        return null;
    }

    public static function standardziel(): string {
        $ziele = self::ziele();
        $s = trim(self::wert('tg_standardziel'));
        if ($s !== '' && self::ziel($s)) return self::ziel($s)['name'];
        return $ziele[0]['name'] ?? '';
    }

    /** Ziele, die für diese Termin-Art Erinnerungen bekommen (Einstellungen → Telegram → „Erinnerungen für“) */
    public static function erinnerungZiele(string $quelle, string $typ): array {
        $art = $quelle . ':' . $typ;
        return array_values(array_filter(self::ziele(), fn($z) => in_array($art, $z['erinnerung'], true)));
    }

    /**
     * Vorschlag im Teilen-Fenster: das erste Ziel, das diese Termin-Art bekommt,
     * sonst eines mit dem Namen der WhatsApp-Gruppe der Termin-Art, sonst das Standard-Ziel.
     */
    public static function zielFuer(string $quelle, string $typ): string {
        if ($z = self::erinnerungZiele($quelle, $typ)) return $z[0]['name'];
        $gruppe = WhatsApp::gruppen()[$quelle . ':' . $typ] ?? '';
        return $gruppe !== '' && ($z = self::ziel($gruppe)) ? $z['name'] : self::standardziel();
    }

    /** Zeile mit dem Einladungslink eines Ziels, wie sie ans Ende der Nachricht kommt ('' ohne Link) */
    public static function einladungZeile(array $ziel): string {
        return !empty($ziel['link']) ? "\n\n👥 Freunde auch informieren? Hier beitreten: " . $ziel['link'] : '';
    }

    /** Text für ein Ziel: Link zur Termin-Seite, Abstimm-Link und Einladungslink – je nachdem, was beim Ziel eingeschaltet ist */
    public static function textFuer(string $text, array $ziel, string $abstimmZeile = '', string $infoZeile = ''): string {
        if (!empty($ziel['infolink'])) $text = WhatsApp::mitZeile($text, $infoZeile);
        if (!empty($ziel['abstimmen'])) $text = WhatsApp::mitZeile($text, $abstimmZeile);
        $text = rtrim($text);
        if (empty($ziel['einladung']) || empty($ziel['link']) || str_contains($text, $ziel['link'])) return $text;
        return $text . self::einladungZeile($ziel);
    }

    /** Ziele mit Einladungslink, die auf der Homepage (und dem Aushang) erscheinen sollen */
    public static function homepageZiele(): array {
        return array_values(array_filter(self::ziele(), fn($z) => $z['homepage'] && $z['link']));
    }

    /** Früherer gemeinsamer Einladungslink (Einstellung tg_einladung, vor 2.46) */
    private static function alterLink(): ?string {
        $l = trim(self::wert('tg_einladung'));
        return preg_match(self::EINLADUNG_MUSTER, $l) ? $l : null;
    }

    public static function linkGueltig(string $link): bool { return (bool)preg_match(self::EINLADUNG_MUSTER, trim($link)); }

    public static function einladungGueltig(string $link): bool { return $link === '' || self::linkGueltig($link); }

    /** Erinnerungen automatisch senden (cron/messenger_erinnerungen.php) */
    public static function autoErinnerung(): bool { return self::wert('tg_auto_erinnerung', '0') === '1'; }

    /** Ab dieser Stunde sendet der Cron die Erinnerungen (0–23, Standard 18 Uhr) */
    public static function erinnerungStunde(): int { return max(0, min(23, (int)self::wert('tg_erinnerung_stunde', '18'))); }

    // ------------------------------------------------------------------ Text

    /** WhatsApp-Format (*fett*, _kursiv_, ~durch~) in Telegram-HTML umwandeln */
    public static function html(string $text): string {
        $h = htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8');
        $h = preg_replace('/(^|[\s(])\*([^*\n]+)\*(?=$|[\s.,!?:;)])/mu', '$1<b>$2</b>', $h);
        $h = preg_replace('/(^|[\s(])_([^_\n]+)_(?=$|[\s.,!?:;)])/mu', '$1<i>$2</i>', $h);
        $h = preg_replace('/(^|[\s(])~([^~\n]+)~(?=$|[\s.,!?:;)])/mu', '$1<s>$2</s>', $h);
        return (string)$h;
    }

    // ------------------------------------------------------------------ Bot-API

    private static function basis(): string { return defined('TELEGRAM_API_BASIS') ? TELEGRAM_API_BASIS : 'https://api.telegram.org/'; }

    /** Aufruf der Bot-API; liefert 'result' oder wirft RuntimeException mit verständlicher Meldung */
    private static function aufruf(string $methode, array $daten = [], ?string $token = null): mixed {
        $token ??= self::token();
        if (!self::tokenGueltig($token)) throw new RuntimeException('Kein gültiger Bot-Token eingetragen (Einstellungen → Telegram).');
        $ch = curl_init(self::basis() . 'bot' . $token . '/' . $methode);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($daten, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $roh = curl_exec($ch);
        $fehler = curl_error($ch);
        curl_close($ch);
        if ($roh === false) throw new RuntimeException('Telegram nicht erreichbar' . ($fehler !== '' ? ' (' . $fehler . ')' : '') . '.');
        $j = json_decode((string)$roh, true);
        if (!is_array($j)) throw new RuntimeException('Unerwartete Antwort von Telegram.');
        if (empty($j['ok'])) throw new RuntimeException(self::fehlertext((int)($j['error_code'] ?? 0), (string)($j['description'] ?? '')));
        return $j['result'] ?? null;
    }

    private static function fehlertext(int $code, string $text): string {
        $t = strtolower($text);
        return match (true) {
            $code === 401 || ($code === 404 && !str_contains($t, 'chat')) => 'Der Bot-Token ist ungültig – bitte bei @BotFather prüfen.',
            str_contains($t, 'chat not found') => 'Kanal bzw. Gruppe nicht gefunden – stimmt die Chat-ID, und ist der Bot dort Mitglied?',
            str_contains($t, 'not enough rights') || str_contains($t, 'need administrator rights') || str_contains($t, 'not a member') || str_contains($t, 'kicked') || $code === 403
                => 'Der Bot darf dort nicht schreiben – im Kanal bzw. in der Gruppe als Administrator hinzufügen.',
            str_contains($t, 'too long') => 'Die Nachricht ist zu lang für Telegram (höchstens ' . self::MAX_ZEICHEN . ' Zeichen).',
            str_contains($t, "can't parse entities") => 'Die Formatierung (* oder _) passt nicht – bitte im Text prüfen.',
            $code === 429 => 'Telegram bremst gerade (zu viele Nachrichten) – bitte kurz warten.',
            default => 'Telegram meldet: ' . ($text !== '' ? $text : 'Fehler ' . $code),
        };
    }

    /** Nachricht (WhatsApp-Format) an einen Chat senden; liefert die message_id */
    public static function senden(string $chat, string $text): int { return self::sendenMitToken(null, $chat, $text); }

    /** Wie senden(), mit anderem (z. B. noch nicht gespeichertem) Token – für die Testnachricht in den Einstellungen */
    public static function sendenMitToken(?string $token, string $chat, string $text): int {
        if (!self::chatGueltig($chat)) throw new RuntimeException('Ungültige Chat-ID.');
        $text = trim($text);
        if ($text === '') throw new RuntimeException('Die Nachricht ist leer.');
        $html = self::html($text);
        if (mb_strlen($html) > self::MAX_ZEICHEN) throw new RuntimeException('Die Nachricht ist zu lang für Telegram (höchstens ' . self::MAX_ZEICHEN . ' Zeichen).');
        $r = self::aufruf('sendMessage', ['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML'], $token);
        return (int)($r['message_id'] ?? 0);
    }

    /** Verbindung prüfen: Name und Benutzername des Bots */
    public static function pruefen(?string $token = null): array {
        $r = self::aufruf('getMe', [], $token);
        return ['name' => (string)($r['first_name'] ?? ''), 'benutzername' => (string)($r['username'] ?? '')];
    }

    /**
     * Chats, in denen der Bot zuletzt etwas mitbekommen hat (Hilfe beim Finden der Chat-ID):
     * Bot als Admin hinzufügen, im Kanal/in der Gruppe eine Nachricht schreiben, dann hier abrufen.
     */
    public static function chatsFinden(?string $token = null): array {
        $r = self::aufruf('getUpdates', ['allowed_updates' => ['message', 'channel_post', 'my_chat_member']], $token);
        $chats = [];
        foreach (is_array($r) ? $r : [] as $u) {
            foreach (['message', 'channel_post', 'my_chat_member', 'edited_message', 'edited_channel_post'] as $art) {
                $c = $u[$art]['chat'] ?? null;
                if (!is_array($c) || !isset($c['id']) || ($c['type'] ?? '') === 'private') continue;
                $chats[(string)$c['id']] = [
                    'chat' => !empty($c['username']) ? '@' . $c['username'] : (string)$c['id'],
                    'id' => (string)$c['id'],
                    'name' => (string)($c['title'] ?? ''),
                    'art' => match ($c['type'] ?? '') { 'channel' => 'Kanal', 'supergroup', 'group' => 'Gruppe', default => (string)($c['type'] ?? '') },
                ];
            }
        }
        return array_values($chats);
    }
}
