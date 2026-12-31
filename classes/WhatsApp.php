<?php
// classes/WhatsApp.php
// Termine in WhatsApp ankündigen: Syncopa baut den fertigen Text, ein Klick öffnet WhatsApp damit (wa.me) –
// gesendet wird von Hand in der Community bzw. Gruppe. Meta erlaubt kein automatisches Schreiben in bestehende Communities.
// Alle vereinsspezifischen Werte (Gruppen, Signatur, Einladungslink, Aushang) kommen aus den Einstellungen (wa_*).

class WhatsApp {

    public const ANLAESSE = ['ankuendigung' => 'Ankündigung', 'erinnerung' => 'Erinnerung', 'aenderung' => 'Änderung', 'absage' => 'Absage'];

    /** Termin-Typen je Quelle (für die Gruppen-Zuordnung in den Einstellungen) */
    public const TYPEN = [
        'ausrueckung' => ['Konzert', 'Ausrückung', 'Fest', 'Wertung', 'Probe', 'Sonstiges'],
        'kalender'    => ['Termin', 'Besprechung', 'Geburtstag', 'Feiertag', 'Reminder', 'Sonstiges'],
    ];

    /** Vorschlag, solange in den Einstellungen nichts eingetragen ist (leer = Standardgruppe) */
    private const GRUPPEN_VORGABE = ['ausrueckung:Probe' => 'Aktive Musiker', 'kalender:Besprechung' => 'Vorstand'];

    public const EINLADUNG_MUSTER = '#^https://chat\.whatsapp\.com/[A-Za-z0-9_-]{10,40}/?$#';

    private static ?array $werte = null;

    private static function db(): Database { return Database::getInstance(); }

    // ------------------------------------------------------------------ Einstellungen

    public static function wert(string $schluessel, string $vorgabe = ''): string {
        if (self::$werte === null) {
            self::$werte = [];
            foreach (self::db()->fetchAll("SELECT schluessel, wert FROM einstellungen WHERE schluessel LIKE 'wa\\_%'") as $z) self::$werte[$z['schluessel']] = (string)$z['wert'];
        }
        return self::$werte[$schluessel] ?? $vorgabe;
    }

    /** Nach dem Speichern der Einstellungen neu lesen */
    public static function neuLaden(): void { self::$werte = null; }

    public static function aktiv(): bool { return self::wert('wa_aktiv', '1') === '1'; }

    public static function vereinsname(): string {
        return trim((string)(self::db()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = 'verein_name'")['wert'] ?? '')) ?: 'Musikverein';
    }

    public static function signaturVorgabe(): string { return 'Musikalische Grüße, euer ' . self::vereinsname() . ' 🎶'; }

    public static function signatur(): string {
        $s = self::wert('wa_signatur', "\0");
        return $s === "\0" ? self::signaturVorgabe() : trim($s);
    }

    public static function standardgruppe(): string { return trim(self::wert('wa_standardgruppe')) ?: 'Ankündigungen'; }

    /** 'web' = am PC WhatsApp Web im Browser, 'app' = installierte App (wa.me) */
    public static function oeffnenMit(): string { return self::wert('wa_oeffnen', 'web') === 'app' ? 'app' : 'web'; }

    /** Hinweis im Teilen-Fenster, z. B. Name der Community */
    public static function hinweis(): string { return trim(self::wert('wa_hinweis')); }

    /** Gruppen-Zuordnung „quelle:Typ“ => Gruppenname aus den Einstellungen (JSON) */
    public static function gruppen(): array {
        $roh = self::wert('wa_gruppen', "\0");
        if ($roh === "\0") return self::GRUPPEN_VORGABE;
        $g = json_decode($roh, true);
        return is_array($g) ? array_filter(array_map(fn($v) => trim((string)$v), $g), fn($v) => $v !== '') : [];
    }

    /**
     * Gruppen der Community aus den Einstellungen: [['name' => …, 'link' => …|null], …].
     * Der Link (Gruppeneinladung) öffnet in WhatsApp direkt diese Gruppe. Die Standard-Gruppe ohne eigenen Link
     * bekommt den Link der Community. Noch nichts eingetragen: Standard-Gruppe und die Namen aus der Zuordnung je Termin-Art.
     */
    public static function gruppenListe(): array {
        $liste = [];
        $roh = json_decode(self::wert('wa_gruppen_liste'), true);
        if (is_array($roh)) {
            foreach ($roh as $g) {
                $name = trim((string)($g['name'] ?? ''));
                if ($name === '' || isset($liste[mb_strtolower($name)])) continue;
                $link = trim((string)($g['link'] ?? ''));
                $liste[mb_strtolower($name)] = ['name' => $name, 'link' => preg_match(self::EINLADUNG_MUSTER, $link) ? $link : null, 'homepage' => !empty($g['homepage']), 'abstimmen' => !empty($g['abstimmen']),
                    'infolink' => array_key_exists('infolink', $g) ? !empty($g['infolink']) : self::infolinkVorgabe()];
            }
        }
        foreach (array_merge([self::standardgruppe()], array_values(self::gruppen())) as $name) {
            if (!isset($liste[mb_strtolower($name)])) $liste[mb_strtolower($name)] = ['name' => $name, 'link' => null, 'homepage' => false, 'abstimmen' => false, 'infolink' => self::infolinkVorgabe()];
        }
        $standard = mb_strtolower(self::standardgruppe());
        if (empty($liste[$standard]['link']) && ($community = self::einladungslink())) {
            $liste[$standard]['link'] = $community;
            $liste[$standard]['community'] = true;
        }
        return array_values($liste);
    }

    /** Vorgeschlagene Gruppe für einen Termin */
    public static function zielgruppe(string $quelle, string $typ): string {
        return self::gruppen()[$quelle . ':' . $typ] ?? self::standardgruppe();
    }

    /** Einladungslink der Community (nur gültige chat.whatsapp.com-Links) */
    public static function einladungslink(): ?string {
        $l = trim(self::wert('wa_einladung'));
        return preg_match(self::EINLADUNG_MUSTER, $l) ? $l : null;
    }

    public static function einladungGueltig(string $link): bool { return $link === '' || (bool)preg_match(self::EINLADUNG_MUSTER, trim($link)); }

    public static function erinnerungTage(): int { return max(0, min(14, (int)self::wert('wa_erinnerung_tage', '1'))); }

    public static function aushangTitel(): string { return trim(self::wert('wa_aushang_titel')) ?: 'Nichts mehr verpassen!'; }

    public static function aushangText(): string {
        return trim(self::wert('wa_aushang_text')) ?: 'Termine, Konzerte und Neuigkeiten vom ' . self::vereinsname() . ' direkt aufs Handy – einfach scannen und beitreten.';
    }

    // ------------------------------------------------------------------ Termine

    /** Termin laden (Ausrückung mit Formationsfilter bzw. Kalender-Termin) oder null */
    public static function termin(string $quelle, int $id): ?array {
        if ($quelle === 'ausrueckung') {
            $sql = "SELECT a.* FROM ausrueckungen a WHERE a.id = ?";
            $params = [$id];
            $f = Formation::getFilterCondition(Session::getFormationId(), 'a');
            if ($f['condition']) { $sql .= ' AND ' . $f['condition']; $params = array_merge($params, $f['params']); }
            return self::db()->fetchOne($sql, $params) ?: null;
        }
        if ($quelle === 'kalender') return self::db()->fetchOne("SELECT * FROM kalender_termine WHERE id = ?", [$id]) ?: null;
        return null;
    }

    /** Darf der angemeldete Benutzer teilen? (Ausrückungen und Kalender hängen an „ausrueckungen – schreiben“) */
    public static function darfTeilen(): bool {
        return self::dienste() !== [] && (Session::isAdmin() || Session::checkPermission('ausrueckungen', 'schreiben'));
    }

    /** Eingeschaltete Dienste: 'whatsapp' (Teilen-Knopf) und/oder 'telegram' (Bot, fertig eingerichtet) */
    public static function dienste(): array {
        return array_keys(array_filter(['whatsapp' => self::aktiv(), 'telegram' => Telegram::bereit()]));
    }

    /** Beschriftung für Menü und Knöpfe je nach eingeschalteten Diensten */
    public static function dienstName(): string {
        $d = self::dienste();
        return count($d) === 2 ? 'WhatsApp & Telegram' : (($d[0] ?? '') === 'telegram' ? 'Telegram' : 'WhatsApp');
    }

    public static function dienstIcon(): string {
        $d = self::dienste();
        return count($d) === 2 ? 'bi-send' : (($d[0] ?? '') === 'telegram' ? 'bi-telegram' : 'bi-whatsapp');
    }

    /** Community-Link auf der Homepage zeigen (Einstellung, Standard ja) */
    public static function communityAufHomepage(): bool { return self::wert('wa_einladung_homepage', '1') === '1'; }

    /**
     * Alle Einladungen mit Link: [['dienst' => 'whatsapp'|'telegram', 'art' => 'community'|'gruppe'|'telegram', 'name' => …, 'link' => …, 'homepage' => bool], …]
     * WhatsApp: Community und Gruppen mit eigenem Gruppenlink; Telegram: Kanäle/Gruppen mit Einladungslink. Nur eingeschaltete Dienste.
     */
    public static function einladungen(): array {
        $e = [];
        if (self::aktiv()) {
            if ($l = self::einladungslink()) $e[] = ['dienst' => 'whatsapp', 'art' => 'community', 'name' => 'Community', 'link' => $l, 'homepage' => self::communityAufHomepage()];
            foreach (self::gruppenListe() as $g) {
                if (empty($g['link']) || !empty($g['community'])) continue;
                $e[] = ['dienst' => 'whatsapp', 'art' => 'gruppe', 'name' => $g['name'], 'link' => $g['link'], 'homepage' => !empty($g['homepage'])];
            }
        }
        if (Telegram::aktiv()) {
            foreach (Telegram::ziele() as $z) {
                if ($z['link']) $e[] = ['dienst' => 'telegram', 'art' => 'telegram', 'name' => $z['name'], 'link' => $z['link'], 'homepage' => $z['homepage']];
            }
        }
        return $e;
    }

    /** Einladungen für die Homepage und den Aushang: nur die mit Häkchen „auf der Homepage zeigen“ */
    public static function homepageEinladungen(): array {
        return array_values(array_filter(self::einladungen(), fn($e) => $e['homepage']));
    }

    /** „WhatsApp“, „Telegram“ oder „WhatsApp & Telegram“ (Homepage: „Infos per …“) */
    public static function homepageEinladungName(): string {
        return implode(' & ', array_unique(array_map(fn($e) => $e['dienst'] === 'telegram' ? 'Telegram' : 'WhatsApp', self::homepageEinladungen())));
    }

    /** Bezeichnung einer Einladung, z. B. „WhatsApp-Community“, „WhatsApp-Gruppe Aktive Musiker“, „Telegram: Infos“ */
    public static function einladungTitel(array $e): string {
        return match ($e['art']) {
            'community' => 'WhatsApp-Community',
            'gruppe' => 'WhatsApp-Gruppe „' . $e['name'] . '“',
            default => 'Telegram „' . $e['name'] . '“',
        };
    }

    // ------------------------------------------------------------------ Texte

    /** Fertige Nachricht im WhatsApp-Format (*fett*, _kursiv_). Notizen kommen nie hinein. */
    public static function text(string $quelle, array $t, string $anlass, string $dienst = 'whatsapp'): string {
        if (!isset(self::ANLAESSE[$anlass])) $anlass = 'ankuendigung';
        if (($t['status'] ?? '') === 'abgesagt') $anlass = 'absage';
        $titel = self::ohneSternchen((string)$t['titel']);
        $zeilen = [];
        $zeilen[] = match ($anlass) {
            'erinnerung' => '⏰ *Erinnerung' . (($wann = self::relativ((string)$t['start_datum'])) !== '' ? ' – ' . $wann : '') . ': ' . $titel . '*',
            'aenderung'  => '✏️ *Änderung: ' . $titel . '*',
            'absage'     => '❌ *ABGESAGT: ' . $titel . '*',
            default      => '📣 *' . $titel . '*',
        };
        $zeilen[] = '';
        $zeilen[] = '📅 ' . self::zeitraum($t);
        $ort = trim((string)($t['ort'] ?? ''));
        $adresse = Ausrueckung::adresse($t);
        if ($adresse !== '' && stripos($ort, $adresse) === false) $ort = trim($ort . ($ort !== '' ? ', ' : '') . $adresse);
        if ($ort !== '') $zeilen[] = '📍 ' . $ort;

        if ($anlass === 'absage') {
            $zeilen[] = '';
            $zeilen[] = '_Der Termin findet leider nicht statt._';
        } else {
            $treff = trim((string)($t['treffpunkt'] ?? ''));
            if (!empty($t['treffpunkt_zeit'])) $treff = trim(date('H:i', strtotime((string)$t['treffpunkt_zeit'])) . ' Uhr' . ($treff !== '' ? ' – ' . $treff : ''));
            if ($treff !== '') $zeilen[] = '🕒 Treffpunkt: ' . $treff;
            if (!empty($t['uniform'])) $zeilen[] = '👔 Mit Uniform';
            $beschreibung = self::klartext((string)($t['beschreibung'] ?? ''));
            if ($beschreibung !== '') { $zeilen[] = ''; $zeilen[] = $beschreibung; }
        }

        // Link zur Termin-Seite und Abstimm-Link kommen je Gruppe/Ziel dazu (infoZeile/abstimmZeile, mitZeile)
        return self::abschliessen($zeilen, $dienst);
    }

    /** Vorlage für eine freie Nachricht */
    public static function freierText(string $dienst = 'whatsapp'): string {
        return self::abschliessen(['📣 *Titel*', '', 'Text …'], $dienst);
    }

    /** Signatur und optional Einladungslink (des jeweiligen Dienstes) anhängen */
    private static function abschliessen(array $zeilen, string $dienst = 'whatsapp'): string {
        if (($sig = self::signatur()) !== '') { $zeilen[] = ''; $zeilen[] = $sig; }
        // Telegram: Einladungslink je Ziel (Telegram::textFuer bzw. im Teilen-Fenster beim Wählen des Ziels)
        $einladung = $dienst === 'telegram' ? null : (self::wert('wa_einladung_in_text', '1') === '1' ? self::einladungslink() : null);
        if ($einladung) {
            $zeilen[] = '';
            $zeilen[] = '👥 Freunde auch informieren? Hier beitreten: ' . $einladung;
        }
        return implode("\n", $zeilen);
    }

    /** „Samstag, 12. Juli 2027, 19:30 – 22:00 Uhr“, ganztägig ohne Uhrzeit, mehrtägig „Sa., 12. – So., 13. Juli 2027“ */
    public static function zeitraum(array $t): string {
        $start = new DateTime((string)$t['start_datum']);
        $ende = !empty($t['ende_datum']) ? new DateTime((string)$t['ende_datum']) : null;
        $ganz = !empty($t['ganztaegig']);
        if ($ende && $ende->format('Y-m-d') !== $start->format('Y-m-d') && $ende > $start) {
            $kurz = fn(DateTime $d) => format_date_german($d, 'EEE, d. MMMM');
            $text = $kurz($start) . ($ganz ? '' : ', ' . $start->format('H:i') . ' Uhr') . ' – ' . $kurz($ende) . ' ' . $ende->format('Y') . ($ganz ? '' : ', ' . $ende->format('H:i') . ' Uhr');
            return $text;
        }
        $text = format_date_german($start, 'EEEE, d. MMMM yyyy');
        if ($ganz) return $text;
        $text .= ', ' . $start->format('H:i');
        if ($ende && $ende > $start) $text .= ' – ' . $ende->format('H:i');
        return $text . ' Uhr';
    }

    /** „heute“, „morgen“, „in 3 Tagen“ (nur für Erinnerungen) */
    private static function relativ(string $datum): string {
        $tage = (int)(new DateTime(date('Y-m-d')))->diff(new DateTime(substr($datum, 0, 10)))->format('%r%a');
        return match (true) { $tage === 0 => 'heute', $tage === 1 => 'morgen', $tage > 1 && $tage <= 14 => 'in ' . $tage . ' Tagen', default => '' };
    }

    /** Beschreibung als reiner Text (HTML entfernt), höchstens 500 Zeichen */
    private static function klartext(string $text): string {
        $text = preg_replace('#<\s*(br|/p|/div|/li)\b[^>]*>#i', "\n", $text);
        $text = html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string)preg_replace(["/[ \t]+/u", "/\n{3,}/u"], [' ', "\n\n"], $text));
        return mb_strlen($text) > 500 ? rtrim(mb_substr($text, 0, 497)) . '…' : $text;
    }

    /** Sternchen im Titel würden die Fettschrift zerstören */
    private static function ohneSternchen(string $s): string { return trim(str_replace(['*', "\n", "\r"], ['', ' ', ''], $s)); }

    /** Öffentliche Adresse der Homepage (mit / am Ende) oder '' */
    public static function homepageBasis(): string {
        if (!Homepage::aktiv()) return '';
        $url = trim(Homepage::wert('hp_url'));
        if (!preg_match('#^https?://#i', $url)) {
            // Homepage im Ordner über Syncopa: aus der Adresse von Syncopa ableiten
            $syncopa = MailFreigabe::basisAdresse();
            $teile = parse_url($syncopa);
            if (empty($teile['host']) || empty($teile['path']) || trim($teile['path'], '/') === '') return '';
            $pfad = rtrim(str_replace('\\', '/', dirname(rtrim($teile['path'], '/'))), '/');
            $url = ($teile['scheme'] ?? 'https') . '://' . $teile['host'] . (isset($teile['port']) ? ':' . $teile['port'] : '') . $pfad;
        }
        $url = rtrim($url, '/') . '/';
        return MailFreigabe::istOeffentlich($url) ? $url : '';
    }

    /**
     * Link zum Abstimmen (Zu-/Absagen) einer Ausrückung in Syncopa – nur für kommende, nicht abgesagte Ausrückungen
     * und nur, wenn Syncopa von außen erreichbar ist (Adresse wie bei Download-Links: Einstellung bzw. BASE_URL).
     * Wer nicht angemeldet ist, kommt nach der Anmeldung direkt dorthin.
     */
    public static function abstimmLink(string $quelle, array $t): string {
        if ($quelle !== 'ausrueckung' || empty($t['id']) || ($t['status'] ?? '') === 'abgesagt') return '';
        if (strtotime((string)(($t['ende_datum'] ?? '') ?: ($t['start_datum'] ?? ''))) < strtotime('today')) return '';
        $basis = MailFreigabe::basisAdresse();
        return MailFreigabe::istOeffentlich($basis) ? $basis . '/ausrueckung_detail.php?id=' . (int)$t['id'] : '';
    }

    /** Zeile mit dem Abstimm-Link ('' ohne Link) */
    public static function abstimmZeile(string $quelle, array $t): string {
        $l = self::abstimmLink($quelle, $t);
        return $l !== '' ? '🗳️ *Bitte zu- oder absagen:* ' . $l : '';
    }

    /** Zeile mit dem Link zur Termin-Seite der Homepage ('' ohne Link) */
    public static function infoZeile(string $quelle, array $t): string {
        $l = self::terminLink($quelle, $t);
        return $l !== '' ? 'ℹ️ Mehr Infos: ' . $l : '';
    }

    /** Vorgabe „Link zur Termin-Seite“ für Gruppen/Ziele ohne eigene Auswahl (früherer gemeinsamer Schalter, Standard ja) */
    public static function infolinkVorgabe(): bool { return self::wert('wa_homepage_link', '1') === '1'; }

    /** Zeile (Termin-Seite, Abstimm-Link) vor dem Gruß (bzw. am Ende) einfügen – gleiche Regel wie im Teilen-Fenster */
    public static function mitZeile(string $text, string $zeile): string {
        $text = rtrim($text);
        if ($zeile === '' || str_contains($text, $zeile)) return $text;
        $sig = self::signatur();
        $pos = $sig !== '' ? mb_strrpos($text, "\n\n" . $sig) : false;
        return $pos !== false ? mb_substr($text, 0, $pos) . "\n\n" . $zeile . mb_substr($text, $pos) : $text . "\n\n" . $zeile;
    }

    /** Link zur Termin-Seite der Homepage (nur Termine mit „auf der Homepage“) */
    public static function terminLink(string $quelle, array $t): string {
        if (empty($t['homepage'])) return '';
        $basis = self::homepageBasis();
        if ($basis === '') return '';
        $kennung = ($quelle === 'kalender' ? 'k' : 'a') . (int)$t['id'];
        return $basis . 'index.php/termin/' . $kennung . '-' . HomepageTermine::slug((string)$t['titel']);
    }

    /** Seite der Homepage mit Einladung (/whatsapp) oder '' */
    public static function homepageEinladungsseite(): string {
        $basis = self::homepageBasis();
        return $basis !== '' && self::homepageEinladungen() ? $basis . 'index.php/whatsapp' : '';
    }

    public static function teilenUrl(string $text): string { return 'https://wa.me/?text=' . rawurlencode($text); }

    // ------------------------------------------------------------------ Vermerk „geteilt“

    public static function vermerken(string $quelle, ?int $quelleId, string $anlass, string $text, string $gruppe = '', string $dienst = 'whatsapp'): int {
        $dienst = $dienst === 'telegram' ? 'telegram' : 'whatsapp';
        if (!in_array($quelle, ['ausrueckung', 'kalender', 'frei'], true)) throw new RuntimeException('Unbekannte Quelle.');
        if (!isset(self::ANLAESSE[$anlass]) && $anlass !== 'frei') $anlass = 'ankuendigung';
        $gruppe = trim(mb_substr($gruppe, 0, 60));
        self::db()->execute("INSERT INTO whatsapp_geteilt (dienst, quelle, quelle_id, anlass, gruppe, text, benutzer_id) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$dienst, $quelle, $quelle === 'frei' ? null : $quelleId, $anlass, $gruppe !== '' ? $gruppe : null, mb_substr($text, 0, 20000), Session::getUserId()]);
        return (int)self::db()->lastInsertId();
    }

    /** Wann zuletzt geteilt (je Anlass), neueste zuerst */
    public static function geteilt(string $quelle, int $id): array {
        return self::db()->fetchAll("SELECT w.dienst, w.anlass, w.gruppe, w.geteilt_am, b.benutzername FROM whatsapp_geteilt w LEFT JOIN benutzer b ON b.id = w.benutzer_id
            WHERE w.quelle = ? AND w.quelle_id = ? ORDER BY w.geteilt_am DESC, w.id DESC LIMIT 20", [$quelle, $id]);
    }

    public static function zuletzt(int $anzahl = 30): array {
        return self::db()->fetchAll("SELECT w.*, b.benutzername,
                COALESCE(a.titel, k.titel) AS termin_titel
            FROM whatsapp_geteilt w
            LEFT JOIN benutzer b ON b.id = w.benutzer_id
            LEFT JOIN ausrueckungen a ON w.quelle = 'ausrueckung' AND a.id = w.quelle_id
            LEFT JOIN kalender_termine k ON w.quelle = 'kalender' AND k.id = w.quelle_id
            ORDER BY w.geteilt_am DESC, w.id DESC LIMIT " . max(1, min(200, $anzahl)));
    }

    /**
     * Fällige Erinnerungen: Termine von heute bis in N Tagen ohne vermerkte Erinnerung.
     * Ausrückungen (außer abgesagte) immer; Kalender-Termine nur, wenn sie auf der Homepage stehen oder schon angekündigt wurden.
     * Je Dienst getrennt: eine Erinnerung in Telegram erledigt die in WhatsApp nicht.
     */
    public static function faelligeErinnerungen(string $dienst = 'whatsapp'): array {
        $dienst = $dienst === 'telegram' ? 'telegram' : 'whatsapp';
        $tage = self::erinnerungTage();
        $von = date('Y-m-d H:i:s');
        $bis = date('Y-m-d 23:59:59', strtotime('+' . $tage . ' days'));
        $f = Formation::getFilterCondition(Session::getFormationId(), 'a');
        $sql = "SELECT 'ausrueckung' AS quelle, a.id, a.titel, a.typ, a.start_datum FROM ausrueckungen a
                WHERE a.start_datum BETWEEN ? AND ? AND COALESCE(a.status, '') <> 'abgesagt'
                  AND NOT EXISTS (SELECT 1 FROM whatsapp_geteilt w WHERE w.dienst = ? AND w.quelle = 'ausrueckung' AND w.quelle_id = a.id AND w.anlass IN ('erinnerung', 'absage'))"
             . ($f['condition'] ? ' AND ' . $f['condition'] : '') . "
                UNION ALL
                SELECT 'kalender', k.id, k.titel, k.typ, k.start_datum FROM kalender_termine k
                WHERE k.start_datum BETWEEN ? AND ?
                  AND (k.homepage = 1 OR EXISTS (SELECT 1 FROM whatsapp_geteilt w WHERE w.quelle = 'kalender' AND w.quelle_id = k.id))
                  AND NOT EXISTS (SELECT 1 FROM whatsapp_geteilt w WHERE w.dienst = ? AND w.quelle = 'kalender' AND w.quelle_id = k.id AND w.anlass IN ('erinnerung', 'absage'))
                ORDER BY start_datum LIMIT 20";
        $liste = array_map(fn($z) => $z + ['dienst' => $dienst], self::db()->fetchAll($sql, array_merge([$von, $bis, $dienst], $f['params'], [$von, $bis, $dienst])));
        // Telegram: nur Termin-Arten, für die mindestens ein Ziel Erinnerungen bekommt
        if ($dienst === 'telegram') $liste = array_values(array_filter($liste, fn($z) => Telegram::erinnerungZiele($z['quelle'], (string)$z['typ']) !== []));
        return $liste;
    }

    /** Daten für das Teilen-Fenster: Texte je Anlass, Gruppenvorschlag, letzte Vermerke */
    public static function fensterDaten(string $quelle, array $t): array {
        $texte = $texteTg = [];
        foreach (array_keys(self::ANLAESSE) as $a) {
            $texte[$a] = self::text($quelle, $t, $a);
            if (Telegram::bereit()) $texteTg[$a] = self::text($quelle, $t, $a, 'telegram');
        }
        $geteilt = self::geteilt($quelle, (int)$t['id']);
        return [
            'quelle' => $quelle,
            'id' => (int)$t['id'],
            'titel' => (string)$t['titel'],
            'texte' => $texte,
            'texte_tg' => $texteTg ?: null,
            'ziel_tg' => Telegram::bereit() ? Telegram::zielFuer($quelle, (string)($t['typ'] ?? '')) : '',
            'erinnerung_tg' => Telegram::bereit() ? array_column(Telegram::erinnerungZiele($quelle, (string)($t['typ'] ?? '')), 'name') : [],
            'abstimm_zeile' => self::abstimmZeile($quelle, $t),
            'info_zeile' => self::infoZeile($quelle, $t),
            'signatur' => self::signatur(),
            'anlass' => ($t['status'] ?? '') === 'abgesagt' ? 'absage' : ($geteilt ? 'erinnerung' : 'ankuendigung'),
            'gruppe' => self::zielgruppe($quelle, (string)($t['typ'] ?? '')),
            'geteilt' => array_map(fn($g) => ['dienst' => (string)($g['dienst'] ?? 'whatsapp'), 'anlass' => self::ANLAESSE[$g['anlass']] ?? 'Nachricht', 'gruppe' => (string)($g['gruppe'] ?? ''), 'am' => date('d.m.Y H:i', strtotime($g['geteilt_am'])), 'von' => (string)$g['benutzername']], $geteilt),
        ];
    }
}
