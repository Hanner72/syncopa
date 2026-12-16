<?php
// classes/Protokoll.php
// Protokoll „Wer hat was gemacht?“ (Tabelle aktivitaetslog, Ansicht protokoll.php – nur Administratoren).
//
// Automatisch: Bei jeder ändernden Anfrage (POST usw.) merkt sich Database::query() jedes INSERT/UPDATE/DELETE
// (Tabelle, Art, Datensatz-Nummer). Am Ende der Anfrage wird daraus EIN Eintrag geschrieben – mit Benutzer, Seite,
// Bereich und einer lesbaren Beschreibung („Mitglied Huber Max geändert“). Was in einer zurückgerollten Transaktion
// geschah, fällt wieder heraus. Inhalte (Werte, Passwörter) werden nie gespeichert, nur was betroffen war.
// Ausdrücklich: ereignis() für Dinge ohne Datenbank-Änderung (Anmeldung, Export, gesendete E-Mail …).
// Aufbewahrung: Einstellung protokoll_tage (Standard 365), ältere Einträge werden gelegentlich gelöscht.

class Protokoll {

    /** Tabellen, deren Änderungen nichts über Benutzer-Aktionen aussagen (Technik, Zähler, Live-Notenpult) */
    private const IGNORIEREN = ['aktivitaetslog', 'akm_werke', 'bmv_proben_geloescht', 'login_versuche', 'registrierungen', 'passwort_links', 'mail_spam_stand', 'mail_spam_protokoll', 'mail_spam_woerter', 'mail_spam_absender',
                                'probe_session', 'probe_session_spieler', 'probe_session_viewer', 'spiel_runden'];

    /** Lesbare Namen der Tabellen (Einzahl) */
    public const TABELLEN = [
        'mitglieder' => 'Mitglied', 'bmv_mitglied_daten' => 'Laufbahn-Eintrag', 'mitglied_instrumente' => 'Instrument beim Mitglied',
        'mitglied_formationen' => 'Formations-Zuordnung', 'mitgliedsarten' => 'Mitgliedsart', 'ausrueckungen' => 'Ausrückung',
        'ausrueckung_noten' => 'Stück bei Ausrückung', 'anwesenheit' => 'Anwesenheit', 'noten' => 'Noten', 'noten_dateien' => 'Notendatei',
        'noten_stimmen' => 'Stimme', 'notenbucher' => 'Notenbuch', 'notenbuch_noten' => 'Stück im Notenbuch', 'noten_annotationen' => 'Notiz in Noten',
        'noten_favoriten' => 'Noten-Favorit', 'noten_instrumente_pattern' => 'Instrument-Erkennung', 'instrumente' => 'Instrument',
        'instrument_wartungen' => 'Wartung', 'instrument_typen' => 'Instrumententyp', 'register' => 'Register',
        'kalender_termine' => 'Termin', 'feste' => 'Fest', 'fest_stationen' => 'Station', 'fest_station_tage' => 'Stationstag',
        'fest_mitarbeiter' => 'Fest-Mitarbeiter', 'fest_dienstplaene' => 'Dienst', 'fest_einkauefe' => 'Einkauf',
        'fest_einkauf_kategorien' => 'Einkaufskategorie', 'fest_todos' => 'Todo', 'fest_vertraege' => 'Vertrag',
        'fest_abrechnung_posten' => 'Abrechnungsposten', 'finanzen' => 'Buchung', 'finanz_konten' => 'Konto',
        'finanz_kategorien' => 'Kategorie', 'finanz_budget' => 'Budget', 'finanz_kassasturz' => 'Kassasturz',
        'finanz_abschluesse' => 'Jahresabschluss', 'finanz_anfangsbestaende' => 'Anfangsbestand', 'beitraege' => 'Beitrag',
        'benutzer' => 'Benutzer', 'benutzer_rollen' => 'Rollen-Zuordnung', 'rollen' => 'Rolle', 'berechtigungen' => 'Berechtigung',
        'formationen' => 'Formation', 'einstellungen' => 'Einstellung', 'dokumente' => 'Dokument', 'ehrungsregeln' => 'Ehrungsregel',
        'bmv_bezeichnungen' => 'BMV-Bezeichnung', 'bmv_inventar_zuordnung' => 'BMV-Inventarzuordnung', 'bmv_jahresberichte' => 'BMV-Jahresbericht',
        'mail_konten' => 'Postfach', 'mail_konto_rollen' => 'Postfach-Freigabe', 'mail_kontakte' => 'E-Mail-Kontakt',
        'mail_freigaben' => 'Download-Link', 'mail_handy_links' => 'Handy-Link', 'mail_spam_absender' => 'Spam-Absender',
        'uniformen' => 'Uniform', 'uniform_kategorien' => 'Uniform-Kategorie', 'uniform_kleidungsstuecke' => 'Kleidungsstück',
        'uniform_stuecke' => 'Uniform-Stück', 'uniform_zuweisungen' => 'Uniform-Zuweisung', 'uniform_ausgaben' => 'Uniform-Ausgabe',
        'uniform_bewegungen' => 'Uniform-Bewegung', 'shop_artikel' => 'Shop-Artikel', 'shop_bestellungen' => 'Bestellung',
        'shop_bestellpositionen' => 'Bestellposition', 'shop_kategorien' => 'Shop-Kategorie', 'shop_varianten' => 'Variante',
        'shop_bilder' => 'Artikelbild', 'shop_angebote' => 'Angebot', 'shop_installationen' => 'Shop-Installation',
        'hp_seiten' => 'Homepage-Seite', 'hp_galerien' => 'Galerie', 'hp_galerie_bilder' => 'Galeriebild', 'hp_chronik' => 'Chronik-Eintrag',
        'hp_videos' => 'Video', 'hp_aufnahmen' => 'Aufnahme',
    ];

    /** Spalten, mit denen ein Datensatz benannt wird */
    private const NAMEN = [
        'mitglieder' => "CONCAT(nachname, ' ', vorname)", 'fest_mitarbeiter' => "CONCAT(nachname, ' ', vorname)",
        'benutzer' => 'benutzername', 'ausrueckungen' => 'titel', 'noten' => 'titel', 'kalender_termine' => 'titel',
        'fest_todos' => 'titel', 'instrumente' => 'inventar_nummer', 'feste' => 'name', 'rollen' => 'name', 'formationen' => 'name',
        'fest_stationen' => 'name', 'notenbucher' => 'name', 'register' => 'name', 'instrument_typen' => 'name',
        'uniform_kleidungsstuecke' => 'name', 'shop_artikel' => 'name', 'fest_vertraege' => 'band_name', 'mail_konten' => 'email',
        'hp_seiten' => 'titel', 'hp_galerien' => 'titel', 'hp_videos' => 'titel', 'hp_aufnahmen' => 'titel', 'hp_chronik' => 'jahr',
    ];

    /** Seitenanfang => Bereich */
    private const BEREICHE = [
        'mitglied' => 'Mitglieder', 'ehrung' => 'Mitglieder', 'ausrueckung' => 'Ausrückungen', 'anwesenheit' => 'Ausrückungen',
        'notenbuch' => 'Notenpult', 'probe' => 'Notenpult', 'noten' => 'Noten', 'instrument' => 'Instrumente', 'fest' => 'Festverwaltung',
        'finanz' => 'Kassabuch', 'transaktion' => 'Kassabuch', 'beitraege' => 'Beiträge', 'uniform' => 'Uniformen',
        'benutzer' => 'Benutzer', 'rolle' => 'Rollen & Rechte', 'berechtigungen' => 'Rollen & Rechte', 'mail' => 'E-Mail',
        'konto' => 'Mein Konto', 'handy' => 'E-Mail', 'kalender' => 'Kalender', 'stammdaten' => 'Stammdaten',
        'einstellungen' => 'Einstellungen', 'server' => 'Einstellungen', 'bmv' => 'BMV', 'shop' => 'Shop', 'formation' => 'Formationen',
        'login' => 'Anmeldung', 'logout' => 'Anmeldung', 'system' => 'System', 'update' => 'System',
        'homepage' => 'Homepage',
    ];

    private static bool $aktiv = false;
    private static bool $schreibt = false;
    private static array $aenderungen = [];
    private static array $marken = [];

    // ------------------------------------------------------------------------------------------------
    // Mitschreiben
    // ------------------------------------------------------------------------------------------------

    /** Aus includes.php nach den Migrationen: ab hier werden Änderungen ändernder Anfragen gemerkt.
     *  $auchGet: für die wenigen Seiten, die über einen Link (GET) etwas ändern */
    public static function starten(bool $auchGet = false): void {
        // Kommandozeile (Cron, Wartung) nicht mitschreiben – außer in Tests, die eine Web-Anfrage nachstellen
        if ((PHP_SAPI === 'cli' && !defined('SYNCOPA_PROTOKOLL_TEST')) || self::$aktiv) return;
        $methode = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!$auchGet && in_array($methode, ['GET', 'HEAD', 'OPTIONS'], true)) return;
        self::$aktiv = true;
        register_shutdown_function([self::class, 'anfrageAbschliessen']);
    }

    /** Ab hier nichts mehr mitschreiben, z. B. beim automatischen Abgleich im Hintergrund. ereignis() geht weiterhin. */
    public static function aussetzen(): void {
        self::$aktiv = false;
    }

    /** Wird von Database::query() vor einem ändernden Befehl aufgerufen: Name eines zu löschenden Datensatzes sichern */
    public static function vorher(string $sql, array $params): ?string {
        if (!self::$aktiv || self::$schreibt) return null;
        if (!preg_match('/^\s*DELETE\s+FROM\s+`?(\w+)`?/i', $sql, $m) || !isset(self::NAMEN[$m[1]])) return null;
        $id = self::idAusWhere($sql, $params);
        if ($id === null) return null;
        try {
            $self = Database::getInstance();
            self::$schreibt = true;
            $r = $self->getConnection()->prepare("SELECT " . self::NAMEN[$m[1]] . " AS n FROM `{$m[1]}` WHERE id = ?");
            $r->execute([$id]);
            return ($r->fetch()['n'] ?? null) ?: null;
        } catch (\Throwable $e) {
            return null;
        } finally {
            self::$schreibt = false;
        }
    }

    /** Wird von Database::query() nach jedem Befehl aufgerufen */
    public static function merken(string $sql, array $params, \PDOStatement $stmt, ?string $name = null): void {
        if (!self::$aktiv || self::$schreibt) return;
        if (!preg_match('/^\s*(INSERT|REPLACE|UPDATE|DELETE)\b/i', $sql, $art)) return;
        $art = strtoupper($art[1]);
        if ($art === 'DELETE' && preg_match('/^\s*DELETE\s+(\w+)\s+FROM/i', $sql, $m)) {
            // DELETE t FROM tabelle t …
            preg_match('/FROM\s+`?(\w+)`?/i', $sql, $t);
        } elseif ($art === 'UPDATE') {
            preg_match('/^\s*UPDATE\s+`?(\w+)`?/i', $sql, $t);
        } else {
            preg_match('/^\s*(?:INSERT|REPLACE|DELETE)\s+(?:IGNORE\s+)?(?:INTO\s+|FROM\s+)?`?(\w+)`?/i', $sql, $t);
        }
        $tabelle = $t[1] ?? '?';
        if (in_array($tabelle, self::IGNORIEREN, true)) return;
        if ($art === 'UPDATE' && preg_match('/\bSET\s+letzter_login\s*=/i', $sql)) return;
        if ($art === 'UPDATE' && preg_match('/\bSET\s+bmv_offen\s*=/i', $sql)) return; // nur die Vormerkung für den BMV-Abgleich
        $anzahl = $stmt->rowCount();
        if ($anzahl === 0) return;

        $id = null;
        if ($art === 'INSERT' || $art === 'REPLACE') {
            $id = (int)Database::getInstance()->lastInsertId() ?: null;
            $aktion = 'neu';
        } else {
            $id = self::idAusWhere($sql, $params);
            $aktion = $art === 'DELETE' ? 'gelöscht' : 'geändert';
        }
        self::$aenderungen[] = ['t' => $tabelle, 'a' => $aktion, 'id' => $id, 'n' => $anzahl, 'name' => $name];
    }

    /** Datensatz-Nummer aus „WHERE id = ?“ (bzw. „WHERE x.id = ?“) – Position des Platzhalters zählen */
    private static function idAusWhere(string $sql, array $params): ?int {
        $wo = stripos($sql, ' WHERE ');
        if ($wo === false || array_is_list($params) === false) return null;
        if (!preg_match('/(?<![\w.])(?:\w+\.)?`?id`?\s*=\s*\?/i', substr($sql, $wo), $m, PREG_OFFSET_CAPTURE)) return null;
        $index = substr_count(substr($sql, 0, $wo + $m[0][1]), '?');
        $wert = $params[$index] ?? null;
        return is_numeric($wert) ? (int)$wert : null;
    }

    public static function transaktionBeginnt(): void {
        self::$marken[] = count(self::$aenderungen);
    }

    public static function transaktionEndet(bool $zurueckgerollt): void {
        $marke = array_pop(self::$marken);
        if ($zurueckgerollt && $marke !== null) {
            self::$aenderungen = array_slice(self::$aenderungen, 0, $marke);
        }
    }

    /** Ende der Anfrage: gemerkte Änderungen als ein Eintrag speichern */
    public static function anfrageAbschliessen(): void {
        if (!self::$aenderungen) return;
        $aenderungen = self::$aenderungen;
        self::$aenderungen = [];
        try {
            $seite = self::seite();
            $aktion = $seite . (isset($_POST['aktion']) && is_string($_POST['aktion']) ? ':' . mb_substr($_POST['aktion'], 0, 40)
                              : (isset($_GET['action']) && is_string($_GET['action']) ? ':' . mb_substr($_GET['action'], 0, 40) : ''));
            self::schreiben($aktion, self::beschreiben($aenderungen), self::zusammenfassen($aenderungen));
        } catch (\Throwable $e) {
            error_log('Syncopa Protokoll: ' . $e->getMessage());
        }
    }

    /** Ein ausdrückliches Ereignis sofort speichern (z. B. 'login', 'export') */
    public static function ereignis(string $aktion, string $beschreibung, ?int $benutzerId = null, ?string $benutzername = null): void {
        try {
            self::schreiben($aktion, $beschreibung, null, $benutzerId, $benutzername);
        } catch (\Throwable $e) {
            error_log('Syncopa Protokoll: ' . $e->getMessage());
        }
    }

    private static function schreiben(string $aktion, string $beschreibung, ?array $details, ?int $benutzerId = null, ?string $benutzername = null): void {
        $benutzerId = $benutzerId ?? (Session::isLoggedIn() ? (int)Session::getUserId() : null);
        if ($benutzerId === 0) $benutzerId = null; // 0 = niemand, z. B. „System“
        $benutzername = $benutzername ?? ($_SESSION['username'] ?? null);
        $seite = self::seite();
        self::$schreibt = true;
        try {
            Database::getInstance()->execute(
                "INSERT INTO aktivitaetslog (benutzer_id, benutzername, aktion, modul, seite, beschreibung, details, ip_adresse, erstellt_am)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$benutzerId, $benutzername !== null ? mb_substr((string)$benutzername, 0, 100) : null, mb_substr($aktion, 0, 100),
                 self::bereich($seite), mb_substr($seite, 0, 100), mb_substr($beschreibung, 0, 2000),
                 $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, Sicherheit::ip()]
            );
            if (random_int(1, 200) === 1) self::aufraeumen();
        } finally {
            self::$schreibt = false;
        }
    }

    // ------------------------------------------------------------------------------------------------
    // Beschreibung
    // ------------------------------------------------------------------------------------------------

    private static function seite(): string {
        $s = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        $teile = explode('/', $s);
        $datei = basename($s, '.php');
        return (count($teile) > 1 && $teile[count($teile) - 2] === 'api') ? 'api/' . $datei : $datei;
    }

    public static function bereich(string $seite): string {
        $s = preg_replace('#^api/#', '', $seite);
        foreach (self::BEREICHE as $anfang => $bereich) {
            if (str_starts_with($s, $anfang)) return $bereich;
        }
        return 'Sonstiges';
    }

    /** Je Tabelle und Art: Anzahl und Datensätze */
    private static function zusammenfassen(array $aenderungen): array {
        // Was in dieser Anfrage neu angelegt wurde, gilt nicht zusätzlich als „geändert“
        $neu = [];
        foreach ($aenderungen as $a) {
            if ($a['a'] === 'neu' && $a['id'] !== null) $neu[$a['t'] . '|' . $a['id']] = true;
        }
        $z = [];
        foreach ($aenderungen as $a) {
            if ($a['a'] === 'geändert' && $a['id'] !== null && isset($neu[$a['t'] . '|' . $a['id']])) continue;
            $k = $a['t'] . '|' . $a['a'];
            $z[$k] ??= ['t' => $a['t'], 'a' => $a['a'], 'n' => 0, 'ids' => [], 'namen' => []];
            $z[$k]['n'] += $a['n'];
            if ($a['id'] !== null && !in_array($a['id'], $z[$k]['ids'], true) && count($z[$k]['ids']) < 50) $z[$k]['ids'][] = $a['id'];
            if ($a['name'] !== null && $a['id'] !== null) $z[$k]['namen'][$a['id']] = $a['name'];
        }
        return array_values($z);
    }

    private static function beschreiben(array $aenderungen): string {
        $teile = [];
        foreach (self::zusammenfassen($aenderungen) as $g) {
            $art = self::TABELLEN[$g['t']] ?? $g['t'];
            $namen = $g['namen'];
            // Namen noch vorhandener Datensätze nachschlagen (nur bei wenigen)
            if (isset(self::NAMEN[$g['t']]) && $g['ids'] && count($g['ids']) <= 5 && $g['a'] !== 'gelöscht') {
                try {
                    self::$schreibt = true;
                    $in = implode(',', array_map('intval', $g['ids']));
                    foreach (Database::getInstance()->fetchAll("SELECT id, " . self::NAMEN[$g['t']] . " AS n FROM `{$g['t']}` WHERE id IN ($in)") as $r) {
                        if ($r['n'] !== null && $r['n'] !== '') $namen[(int)$r['id']] = $r['n'];
                    }
                } catch (\Throwable $e) {
                } finally {
                    self::$schreibt = false;
                }
            }
            if (count($g['ids']) === 1 && $g['n'] <= 1) {
                $id = $g['ids'][0];
                $teile[] = $art . ' ' . (isset($namen[$id]) ? '„' . $namen[$id] . '“' : '#' . $id) . ' ' . $g['a'];
            } else {
                $anzahl = max($g['n'], count($g['ids']));
                $liste = $namen ? ': ' . implode(', ', array_slice($namen, 0, 5)) . (count($namen) > 5 ? ' …' : '') : '';
                $teile[] = $anzahl . '× ' . $art . ' ' . $g['a'] . $liste;
            }
        }
        return implode('; ', $teile);
    }

    // ------------------------------------------------------------------------------------------------
    // Ansicht und Aufbewahrung
    // ------------------------------------------------------------------------------------------------

    public static function aufbewahrungTage(): int {
        $w = Database::getInstance()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = 'protokoll_tage'")['wert'] ?? '';
        return ctype_digit((string)$w) && (int)$w >= 30 ? (int)$w : 365;
    }

    public static function aufraeumen(): int {
        $stmt = Database::getInstance()->execute("DELETE FROM aktivitaetslog WHERE erstellt_am < NOW() - INTERVAL " . self::aufbewahrungTage() . " DAY");
        return $stmt->rowCount();
    }

    /**
     * Einträge für die Ansicht. $f: von, bis (Y-m-d), benutzer (ID), bereich, suche. Neueste zuerst, höchstens $max.
     */
    public static function liste(array $f, int $max = 5000): array {
        $wo = ['l.erstellt_am >= ?', 'l.erstellt_am < ? + INTERVAL 1 DAY'];
        $p = [$f['von'], $f['bis']];
        if (!empty($f['benutzer'])) { $wo[] = 'l.benutzer_id = ?'; $p[] = (int)$f['benutzer']; }
        if (!empty($f['bereich'])) { $wo[] = 'l.modul = ?'; $p[] = (string)$f['bereich']; }
        if (!empty($f['suche'])) {
            $wo[] = '(l.beschreibung LIKE ? OR l.aktion LIKE ? OR l.benutzername LIKE ? OR l.ip_adresse LIKE ?)';
            $s = '%' . $f['suche'] . '%';
            array_push($p, $s, $s, $s, $s);
        }
        return Database::getInstance()->fetchAll(
            "SELECT l.*, COALESCE(b.benutzername, l.benutzername) AS wer
             FROM aktivitaetslog l LEFT JOIN benutzer b ON b.id = l.benutzer_id
             WHERE " . implode(' AND ', $wo) . " ORDER BY l.erstellt_am DESC, l.id DESC LIMIT " . (int)$max,
            $p
        );
    }

    /** Lesbarer Text für ältere Einträge ohne Bereich (login/logout aus früheren Versionen) */
    public static function aktionText(array $e): string {
        return match (true) {
            $e['aktion'] === 'login' => 'Anmeldung',
            $e['aktion'] === 'logout' => 'Abmeldung',
            default => (string)$e['aktion'],
        };
    }
}
