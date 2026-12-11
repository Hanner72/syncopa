<?php
// classes/HomepageMusiker.php
// Musiker-Seite der Homepage:
// - Funktionäre: laufende BMV-Funktionen, Auswahl und Reihenfolge in der Einstellung hp_funktionen (Nummern, mit Komma)
// - Register: Homepage-Register (hp_register) mit Foto; hinein kommt, wer eines der zugeordneten Instrumente als Hauptinstrument spielt
//   oder eine der zugeordneten Funktionen hat (hp_register_inhalt) – auch in mehrere Register.
//   Beim Mitglied lassen sich die Register auch fest wählen (homepage_register_fest + hp_register_mitglied).
// Gezeigt werden nur aktive Mitglieder (Mitgliedsart zählt als aktiv, kein Gast) mit „auf der Homepage zeigen“.

class HomepageMusiker {

    public const ANSICHTEN = ['register' => 'Register mit Foto und Namen', 'einzeln' => 'Jede Person einzeln mit Foto'];

    private static function db(): Database { return Database::getInstance(); }

    /** „PECHHACKER“ → „Pechhacker“ (Namen aus dem BMV kommen oft in Großbuchstaben) */
    public static function name(?string $teil): string {
        $teil = trim((string)$teil);
        if ($teil !== '' && mb_strtoupper($teil) === $teil && mb_strtolower($teil) !== $teil) {
            $teil = mb_convert_case(mb_strtolower($teil), MB_CASE_TITLE);
        }
        return $teil;
    }

    public static function vollerName(array $m): string {
        return trim(self::name($m['vorname'] ?? '') . ' ' . self::name($m['nachname'] ?? ''));
    }

    /** Aktive Mitglieder, die auf der Homepage erscheinen dürfen: [id => Datensatz] */
    public static function mitglieder(): array {
        $liste = [];
        foreach (self::db()->fetchAll(
            "SELECT id, vorname, nachname, homepage_foto, homepage_sortierung, homepage_register_fest FROM mitglieder
             WHERE homepage = 1 AND mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE aktiv = 1 AND gast = 0)") as $m) {
            $liste[(int)$m['id']] = $m;
        }
        return $liste;
    }

    /** Laufende BMV-Funktionen: [mitglied_id => [Funktionsnummern]] */
    public static function laufendeFunktionen(): array {
        $f = [];
        foreach (self::db()->fetchAll(
            "SELECT mitglied_id, code FROM bmv_mitglied_daten
             WHERE art = 'funktion' AND code IS NOT NULL AND (von IS NULL OR von <= CURDATE()) AND (bis IS NULL OR bis >= CURDATE())") as $r) {
            $f[(int)$r['mitglied_id']][] = (int)$r['code'];
        }
        return $f;
    }

    /** Namen der BMV-Funktionen: [Nummer => Name] */
    public static function funktionsnamen(): array {
        return array_column(self::db()->fetchAll("SELECT code, name FROM bmv_bezeichnungen WHERE art = 'funktion' ORDER BY name"), 'name', 'code');
    }

    /** Gewählte Funktionen in der gewünschten Reihenfolge */
    public static function gewaehlteFunktionen(): array {
        return array_values(array_filter(array_map('intval', explode(',', Homepage::wert('hp_funktionen')))));
    }

    /** Mitglieder, bei denen mehrere Instrumente, aber keines als Hauptinstrument markiert ist (Hinweis in der Verwaltung) */
    private static array $ohneHaupt = [];

    /**
     * Hauptinstrument je Mitglied: [mitglied_id => [instrument_typ_id]] – für die Register auf der Homepage.
     * Zählt das als Hauptinstrument markierte (Stern in der Laufbahn), sonst das zuletzt begonnene, das gerade gespielt wird.
     * Beendete Instrumente (bis-Datum vorbei) zählen nur, wenn es kein laufendes gibt – dann das zuletzt beendete.
     */
    public static function instrumente(): array {
        $zeilen = self::db()->fetchAll(
            "SELECT mitglied_id, instrument_typ_id, hauptinstrument FROM mitglied_instrumente
             WHERE instrument_typ_id IS NOT NULL
             ORDER BY mitglied_id, (bis_datum IS NULL OR bis_datum >= CURDATE()) DESC, hauptinstrument DESC,
                      COALESCE(bis_datum, '9999-12-31') DESC, seit_datum IS NULL, seit_datum DESC, id DESC");
        $i = [];
        $anzahl = [];
        self::$ohneHaupt = [];
        foreach ($zeilen as $r) {
            $mid = (int)$r['mitglied_id'];
            $anzahl[$mid][(int)$r['instrument_typ_id']] = true;
            if (isset($i[$mid])) continue;
            $i[$mid] = [(int)$r['instrument_typ_id']];
            if (!(int)$r['hauptinstrument']) self::$ohneHaupt[$mid] = true;
        }
        // Nur ein Instrument: eindeutig, auch ohne Markierung
        foreach (array_keys(self::$ohneHaupt) as $mid) {
            if (count($anzahl[$mid]) < 2) unset(self::$ohneHaupt[$mid]);
        }
        return $i;
    }

    /** Homepage-Register mit Inhalt: [['id', 'name', 'bild', 'instrumente' => [], 'funktionen' => []]] */
    public static function register(): array {
        $reg = [];
        foreach (self::db()->fetchAll("SELECT * FROM hp_register ORDER BY sortierung, id") as $r) {
            $reg[(int)$r['id']] = $r + ['instrumente' => [], 'funktionen' => []];
        }
        foreach (self::db()->fetchAll("SELECT * FROM hp_register_inhalt") as $z) {
            $id = (int)$z['hp_register_id'];
            if (!isset($reg[$id])) continue;
            $reg[$id][$z['art'] === 'funktion' ? 'funktionen' : 'instrumente'][] = (int)$z['code'];
        }
        return array_values($reg);
    }

    /** Fest gewählte Register je Mitglied: [mitglied_id => [hp_register_id]] */
    public static function festeRegister(?int $mitgliedId = null): array {
        $sql = "SELECT hp_register_id, mitglied_id FROM hp_register_mitglied";
        $zeilen = $mitgliedId ? self::db()->fetchAll($sql . " WHERE mitglied_id = ?", [$mitgliedId]) : self::db()->fetchAll($sql);
        $f = [];
        foreach ($zeilen as $z) $f[(int)$z['mitglied_id']][] = (int)$z['hp_register_id'];
        return $f;
    }

    /** Register, in die ein Mitglied automatisch kommt (nach Instrument bzw. Funktion) */
    public static function automatischeRegister(int $mitgliedId): array {
        $instr = self::instrumente()[$mitgliedId] ?? [];
        $funk = self::laufendeFunktionen()[$mitgliedId] ?? [];
        $ids = [];
        foreach (self::register() as $r) {
            if (array_intersect($instr, $r['instrumente']) || array_intersect($funk, $r['funktionen'])) $ids[] = (int)$r['id'];
        }
        return $ids;
    }

    /** Register-Wahl beim Mitglied speichern: automatisch oder fest (dann nur die gewählten Register, auch keines) */
    public static function registerSpeichern(int $mitgliedId, bool $fest, array $registerIds): void {
        $db = self::db();
        $db->execute("UPDATE mitglieder SET homepage_register_fest = ? WHERE id = ?", [$fest ? 1 : 0, $mitgliedId]);
        $db->execute("DELETE FROM hp_register_mitglied WHERE mitglied_id = ?", [$mitgliedId]);
        if (!$fest) return;
        $gueltig = array_map('intval', array_column($db->fetchAll("SELECT id FROM hp_register"), 'id'));
        foreach (array_unique(array_map('intval', $registerIds)) as $rid) {
            if (in_array($rid, $gueltig, true)) {
                $db->execute("INSERT INTO hp_register_mitglied (hp_register_id, mitglied_id) VALUES (?, ?)", [$rid, $mitgliedId]);
            }
        }
    }

    /**
     * Alles für die Musiker-Seite: Funktionäre (je Person mit ihren Funktionen) und Register mit ihren Mitgliedern.
     * Dazu die aktiven Mitglieder, die in keinem Register vorkommen (für die Verwaltung).
     */
    public static function daten(): array {
        $mitglieder = self::mitglieder();
        $funktionen = self::laufendeFunktionen();
        $namen = self::funktionsnamen();
        $instrumente = self::instrumente();
        $fest = self::festeRegister();
        $sortiere = function (array &$liste) {
            usort($liste, fn($a, $b) => [$a['homepage_sortierung'] ?? PHP_INT_MAX, self::name($a['nachname']), self::name($a['vorname'])]
                                     <=> [$b['homepage_sortierung'] ?? PHP_INT_MAX, self::name($b['nachname']), self::name($b['vorname'])]);
        };

        // Funktionäre: Reihenfolge der gewählten Funktionen; jede Person einmal mit allen ihren gewählten Funktionen
        $gewaehlt = self::gewaehlteFunktionen();
        $vorstand = [];
        foreach ($gewaehlt as $code) {
            foreach ($funktionen as $mid => $codes) {
                if (!isset($mitglieder[$mid]) || !in_array($code, $codes, true)) continue;
                $vorstand[$mid] ??= $mitglieder[$mid] + ['funktionen' => []];
                $vorstand[$mid]['funktionen'][] = $namen[$code] ?? ('Funktion ' . $code);
            }
        }

        $register = [];
        $zugeordnet = [];
        foreach (self::register() as $r) {
            $liste = [];
            foreach ($mitglieder as $mid => $m) {
                $passt = !empty($m['homepage_register_fest'])
                    ? in_array((int)$r['id'], $fest[$mid] ?? [], true)
                    : (array_intersect($instrumente[$mid] ?? [], $r['instrumente']) || array_intersect($funktionen[$mid] ?? [], $r['funktionen']));
                if ($passt) { $liste[] = $m; $zugeordnet[$mid] = true; }
            }
            $sortiere($liste);
            $register[] = $r + ['mitglieder' => $liste];
        }
        $ohne = array_values(array_diff_key($mitglieder, $zugeordnet));
        $sortiere($ohne);
        // Mehrere Instrumente ohne markiertes Hauptinstrument (nur automatisch zugeordnete)
        $ohneHaupt = [];
        foreach (array_keys(self::$ohneHaupt) as $mid) {
            if (isset($mitglieder[$mid]) && empty($mitglieder[$mid]['homepage_register_fest'])) $ohneHaupt[] = $mitglieder[$mid];
        }
        $sortiere($ohneHaupt);
        return ['vorstand' => array_values($vorstand), 'register' => $register, 'ohne_register' => $ohne, 'ohne_hauptinstrument' => $ohneHaupt, 'anzahl' => count($mitglieder)];
    }

    /**
     * Vorschlag: je Syncopa-Register ein Homepage-Register mit dessen Instrumenten (nur für Register mit Instrumenten).
     * Vorhandene Homepage-Register bleiben unberührt.
     */
    public static function ausSyncopaRegistern(): int {
        $db = self::db();
        $n = 0;
        $sort = (int)$db->fetchOne("SELECT COALESCE(MAX(sortierung), 0) AS s FROM hp_register")['s'];
        foreach ($db->fetchAll("SELECT r.id, r.name FROM register r WHERE EXISTS (SELECT 1 FROM instrument_typen t WHERE t.register_id = r.id) ORDER BY r.sortierung") as $r) {
            if ($db->fetchOne("SELECT id FROM hp_register WHERE name = ?", [$r['name']])) continue;
            $db->execute("INSERT INTO hp_register (name, sortierung) VALUES (?, ?)", [$r['name'], $sort += 10]);
            $hid = (int)$db->lastInsertId();
            foreach ($db->fetchAll("SELECT id FROM instrument_typen WHERE register_id = ?", [$r['id']]) as $t) {
                $db->execute("INSERT IGNORE INTO hp_register_inhalt (hp_register_id, art, code) VALUES (?, 'instrument', ?)", [$hid, $t['id']]);
            }
            $n++;
        }
        return $n;
    }

    /**
     * Was zu einem Registernamen passt (für Vorschläge und die Übernahme): „Querflöte, Klarinette, Saxophon“ →
     * alle Instrumententypen, deren Name eines der Wörter enthält, und Funktionen mit gleichem Wortanfang.
     */
    public static function passendZuName(string $name): array {
        $woerter = array_filter(array_map(fn($w) => mb_strtolower(trim($w)), preg_split('/[,\/&+]|\bund\b/u', $name)), fn($w) => mb_strlen($w) >= 4);
        // Ein Instrument passt, wenn ein Wort seines Namens genau eines der Wörter ist („B-Klarinette“ → „Klarinette“)
        // oder nur eine Stimmlage davorsteht („Altsaxophon“, „Zugposaune“, „Waldhorn“) – nicht aber andere Zusammensetzungen
        // wie „Bassklarinette“ zu „Bass“ oder „Flügelhorn“ zu „Horn“.
        $vorsilben = ['sopran', 'alt', 'tenor', 'bariton', 'zug', 'ventil', 'wald', 'quer', 'piccolo', 'kontra', 'es', 'b', 'c', 'f'];
        $instrumente = [];
        foreach (self::db()->fetchAll("SELECT id, name FROM instrument_typen") as $t) {
            $teile = preg_split('/[\s\-\/]+/u', mb_strtolower($t['name']));
            foreach ($woerter as $w) {
                foreach ($teile as $teil) {
                    $vorne = str_ends_with($teil, $w) ? mb_substr($teil, 0, mb_strlen($teil) - mb_strlen($w)) : null;
                    if ($teil === $w || ($vorne !== null && in_array($vorne, $vorsilben, true))) { $instrumente[] = (int)$t['id']; continue 3; }
                }
            }
        }
        $funktionen = [];
        foreach (self::funktionsnamen() as $code => $fn) {
            $f = mb_strtolower($fn);
            foreach ($woerter as $w) {
                if (str_starts_with($f, mb_substr($w, 0, max(5, mb_strlen($w) - 2))) && !str_contains($f, 'stv')) { $funktionen[] = (int)$code; break; }
            }
        }
        return ['instrumente' => array_values(array_unique($instrumente)), 'funktionen' => array_values(array_unique($funktionen))];
    }

    /** Inhalt eines Homepage-Registers ersetzen */
    public static function inhaltSpeichern(int $registerId, array $instrumente, array $funktionen): void {
        $db = self::db();
        $db->execute("DELETE FROM hp_register_inhalt WHERE hp_register_id = ?", [$registerId]);
        foreach (array_unique(array_map('intval', $instrumente)) as $c) {
            if ($c > 0) $db->execute("INSERT INTO hp_register_inhalt (hp_register_id, art, code) VALUES (?, 'instrument', ?)", [$registerId, $c]);
        }
        foreach (array_unique(array_map('intval', $funktionen)) as $c) {
            if ($c > 0) $db->execute("INSERT INTO hp_register_inhalt (hp_register_id, art, code) VALUES (?, 'funktion', ?)", [$registerId, $c]);
        }
    }
}
