<?php
// classes/AkmWerke.php
// AKM-Werkverzeichnis aus dem BMV-Datenservice (/api/AKMUebertragV2/v1/musikstuecke) und die Zuweisung zu den Noten.
// Das Verzeichnis (rund 14.500 Werke) wird lokal in akm_werke gehalten und wöchentlich erneuert.
// Beim Stück werden Nummer, Adresse, Titel, Komponist und Bearbeiter des Werks mitgespeichert, damit die Zuweisung
// auch bestehen bleibt, wenn der BMV ein Werk aus dem Verzeichnis nimmt.

class AkmWerke {

    private const PFAD  = '/api/AKMUebertragV2/v1/musikstuecke';
    private const STAND = 'akm_werke_stand';
    private const TAGE  = 7;

    /** Wörter, die beim Vergleichen nichts über das Stück aussagen */
    private const FUELL = ['der', 'die', 'das', 'und', 'ein', 'eine', 'the', 'and', 'von', 'vom', 'zur', 'zum', 'aus', 'fuer', 'marsch', 'polka', 'walzer', 'orch', 'orchester'];

    private static ?array $alle = null;
    private static ?array $woerter = null;

    private static function db(): Database { return Database::getInstance(); }

    /**
     * Brauchen Stücke eine AKM-Zuweisung, damit sie bei Ausrückungen wählbar sind?
     * Nur bei eingerichteter BMV-Anbindung – ohne sie gibt es kein Verzeichnis.
     */
    public static function pflicht(): bool {
        static $pflicht = null;
        return $pflicht ??= (new BmvApi())->istKonfiguriert();
    }

    // ── Verzeichnis ──────────────────────────────────────────────────────

    public static function anzahl(): int {
        return (int)self::db()->fetchOne("SELECT COUNT(*) n FROM akm_werke")['n'];
    }

    public static function stand(): ?string {
        return self::db()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = ?", [self::STAND])['wert'] ?? null;
    }

    /** Verzeichnis holen, wenn es fehlt oder älter als eine Woche ist. Fehler nur, wenn gar keines da ist. */
    public static function holenFallsNoetig(): void {
        $stand = self::stand();
        if ($stand && strtotime($stand) > time() - self::TAGE * 86400 && self::anzahl()) return;
        $api = new BmvApi();
        if (!$api->istKonfiguriert()) return;
        try {
            self::holen($api);
        } catch (\Throwable $e) {
            if (!self::anzahl()) throw new RuntimeException('Das AKM-Verzeichnis konnte nicht geholt werden: ' . $e->getMessage());
        }
    }

    /** Verzeichnis aus dem BMV holen und lokal ersetzen. Liefert die Anzahl der Werke. */
    public static function holen(BmvApi $api): int {
        $werke = [];
        foreach ($api->get(self::PFAD) as $w) {
            $adresse = trim((string)($w['werk_adress'] ?? ''));
            $titel   = trim((string)($w['werk_title'] ?? ''));
            if ($adresse === '' || $titel === '') continue;
            $komponist = trim((string)($w['werk_composer'] ?? ''));
            $arrangeur = trim((string)($w['werk_arrangeur'] ?? ''));
            $werke[$adresse] = [mb_substr($adresse, 0, 60), mb_substr(trim((string)($w['werk_number'] ?? '')), 0, 20), mb_substr($titel, 0, 200),
                mb_substr($komponist, 0, 150), mb_substr($arrangeur, 0, 150), mb_substr(self::normal($titel . ' ' . $komponist . ' ' . $arrangeur), 0, 500)];
        }
        if (!$werke) throw new RuntimeException('Der BMV hat kein AKM-Verzeichnis geliefert.');
        $db = self::db();
        $db->beginTransaction();
        try {
            $db->execute("DELETE FROM akm_werke");
            foreach (array_chunk($werke, 500) as $teil) {
                $db->execute("INSERT IGNORE INTO akm_werke (adresse, nummer, titel, komponist, arrangeur, suchtext) VALUES "
                    . implode(',', array_fill(0, count($teil), '(?,?,?,?,?,?)')), array_merge(...$teil));
            }
            $db->execute("INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)", [self::STAND, date('Y-m-d H:i:s')]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        self::$alle = self::$woerter = null;
        return count($werke);
    }

    /** Suche über Titel, Komponist und Bearbeiter; alle Wörter müssen vorkommen. Titeltreffer zuerst. */
    public static function suchen(string $text, int $anzahl = 40): array {
        $woerter = array_slice(array_filter(explode(' ', self::normal($text)), fn($w) => $w !== ''), 0, 8);
        if (!$woerter || mb_strlen(implode('', $woerter)) < 2) return [];
        $anzahl = max(1, min(100, $anzahl));
        return self::db()->fetchAll(
            "SELECT adresse, nummer, titel, komponist, arrangeur FROM akm_werke
             WHERE " . implode(' AND ', array_fill(0, count($woerter), 'suchtext LIKE ?')) . "
             ORDER BY suchtext LIKE ? DESC, titel, komponist, arrangeur LIMIT " . (int)$anzahl,
            array_merge(array_map(fn($w) => '%' . $w . '%', $woerter), [implode(' ', $woerter) . '%']));
    }

    // ── Zuweisung ────────────────────────────────────────────────────────

    /** Werk einem Stück zuweisen */
    public static function zuweisen(int $notenId, string $adresse): void {
        $w = self::db()->fetchOne("SELECT * FROM akm_werke WHERE adresse = ?", [$adresse]);
        if (!$w) throw new RuntimeException('Dieses Werk gibt es im AKM-Verzeichnis nicht (mehr).');
        self::db()->execute("UPDATE noten SET akm_adresse = ?, akm_nummer = ?, akm_titel = ?, akm_komponist = ?, akm_arrangeur = ? WHERE id = ?",
            [$w['adresse'], $w['nummer'], $w['titel'], $w['komponist'], $w['arrangeur'], $notenId]);
    }

    public static function entfernen(int $notenId): void {
        self::db()->execute("UPDATE noten SET akm_adresse = NULL, akm_nummer = NULL, akm_titel = NULL, akm_komponist = NULL, akm_arrangeur = NULL WHERE id = ?", [$notenId]);
    }

    /** Werknummer, wie sie bei den Ausrückungen im BMV steht: ohne die letzten zwei Stellen (Fassung) */
    public static function werknummer(?string $nummer): string {
        $nummer = trim((string)$nummer);
        return strlen($nummer) > 2 ? substr($nummer, 0, -2) : $nummer;
    }

    // ── Vorschläge ───────────────────────────────────────────────────────

    /**
     * Beste Werke zu einem Stück: [werk + 'punkte' (0–1), 'sicher' (bool), 'anderer_komponist' (bool)], beste zuerst.
     * „Sicher“: gleicher Titel und derselbe Komponist, und kein anderes Werk passt genauso gut.
     */
    public static function vorschlaege(string $titel, ?string $komponist, ?string $arrangeur, int $anzahl = 5): array {
        self::laden();
        $t = self::normal($titel);
        if ($t === '') return [];
        // Kandidaten: alle Werke, die mindestens ein kennzeichnendes Wort (oder den ganzen Titel) gemeinsam haben
        $ids = [];
        foreach (self::kennwoerter($t) as $w) foreach (self::$woerter[$w] ?? [] as $i) $ids[$i] = true;

        $tKurz = str_replace(' ', '', $t);
        $k = self::namen($komponist);
        $a = self::namen($arrangeur);
        $treffer = [];
        foreach (array_keys($ids) as $i) {
            $w = self::$alle[$i];
            $gleich = $w['_titel'] === $tKurz;
            if ($gleich) {
                $pt = 1.0;
            } else {
                similar_text($w['_titel'], $tKurz, $p);
                $pt = $p / 100;
                if (min(strlen($w['_titel']), strlen($tKurz)) >= 6 && (str_starts_with($w['_titel'], $tKurz) || str_starts_with($tKurz, $w['_titel']))) $pt = max($pt, 0.85);
            }
            if ($pt < 0.6) continue;
            $komp = self::namenGleich($k, $w['_komponist']);
            // In Notenarchiven steht der Bearbeiter oft beim Komponisten und umgekehrt
            if ($komp === 0.0 && self::namenGleich($k, $w['_arrangeur']) === 1.0) $komp = 0.6;
            $arr = self::namenGleich($a, $w['_arrangeur']);
            // Ohne Bearbeiter beim Stück passt am besten das Werk ohne Bearbeiter
            $arrPunkte = $arr ?? ($a ? 0.3 : ($w['_arrangeur'] ? 0.4 : 1.0));
            $punkte = $pt * 0.65 + ($komp ?? 0.4) * 0.28 + $arrPunkte * 0.07;
            if ($punkte < 0.6) continue;
            $treffer[] = ['punkte' => round($punkte, 3), 'sicher' => $gleich && $komp === 1.0, 'anderer_komponist' => $komp === 0.0]
                + array_intersect_key($w, array_flip(['adresse', 'nummer', 'titel', 'komponist', 'arrangeur']));
        }
        usort($treffer, fn($x, $y) => $y['punkte'] <=> $x['punkte'] ?: strcmp($x['nummer'], $y['nummer']));
        if (isset($treffer[1]) && $treffer[0]['punkte'] - $treffer[1]['punkte'] < 0.015) $treffer[0]['sicher'] = false;
        foreach ($treffer as $n => &$x) if ($n > 0) $x['sicher'] = false;
        unset($x);
        return array_slice($treffer, 0, $anzahl);
    }

    /** Verzeichnis einmal je Anfrage in den Speicher laden, mit Wortliste */
    private static function laden(): void {
        if (self::$alle !== null) return;
        self::$alle = self::$woerter = [];
        foreach (self::db()->fetchAll("SELECT adresse, nummer, titel, komponist, arrangeur FROM akm_werke") as $i => $w) {
            $t = self::normal($w['titel']);
            $w['_titel']     = str_replace(' ', '', $t);
            $w['_komponist'] = self::namen($w['komponist']);
            $w['_arrangeur'] = self::namen($w['arrangeur']);
            self::$alle[$i] = $w;
            foreach (self::kennwoerter($t) as $wort) self::$woerter[$wort][] = $i;
        }
    }

    /** Kennzeichnende Wörter eines (normalisierten) Titels, dazu der ganze Titel ohne Leerzeichen */
    private static function kennwoerter(string $t): array {
        $alle = explode(' ', $t);
        $w = array_filter($alle, fn($x) => strlen($x) >= 3 && !in_array($x, self::FUELL, true));
        $w[] = str_replace(' ', '', $t);
        return array_unique($w);
    }

    /** Namensteile (ab 3 Buchstaben) eines Komponisten/Bearbeiters */
    private static function namen(?string $s): array {
        return array_values(array_unique(array_filter(explode(' ', self::normal((string)$s)), fn($x) => strlen($x) >= 3 && !in_array($x, ['arr', 'jun', 'sen', 'von', 'van'], true))));
    }

    /** 1 = derselbe Name (ein Namensteil stimmt, kurze Vornamen egal), 0 = anderer, null = auf einer Seite unbekannt */
    private static function namenGleich(array $a, array $b): ?float {
        if (!$a || !$b) return null;
        $gemeinsam = array_intersect($a, $b);
        if (count($gemeinsam) >= 2) return 1.0;
        // Der Nachname steht im Notenarchiv und im AKM-Verzeichnis vorne
        if (in_array($a[0], $b, true) || in_array($b[0], $a, true)) {
            return (count($a) === 1 || count($b) === 1) ? 1.0 : 0.7;
        }
        // Schreibweisen: „Neumayer“ und „Neumayr“
        foreach ($b as $y) if (strlen($y) >= 5 && strlen($a[0]) >= 5 && levenshtein($a[0], $y) <= 1) return 0.8;
        return 0.0;
    }

    /** Kleinbuchstaben, Umlaute wie im Verzeichnis (ae, oe, ue, ss), sonst nur Buchstaben, Ziffern und einfache Leerzeichen */
    public static function normal(string $s): string {
        $s = strtr(mb_strtolower(trim($s)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a',
            'í' => 'i', 'ó' => 'o', 'ø' => 'oe', 'ú' => 'u', 'ý' => 'y', 'č' => 'c', 'ç' => 'c', 'ř' => 'r', 'š' => 's', 'ž' => 'z', 'ě' => 'e', 'ň' => 'n', 'ñ' => 'n', "'" => '', '’' => '']);
        return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** „LINZER BUAM MARSCH“ → „Linzer Buam Marsch“, für die Übernahme ins Formular */
    public static function schoen(?string $s): string {
        return mb_convert_case(mb_strtolower(trim(str_replace([' ,', ', '], [',', ' '], (string)$s))), MB_CASE_TITLE);
    }
}
