<?php
// classes/HomepageTermine.php
// Termine für die öffentliche Homepage: Ausrückungen und Kalender-Termine mit dem Häkchen „auf der Homepage zeigen“.
// Liefert sie im Format der Homepage-Vorlagen (title, starts_at, location …). Notizen kommen nie auf die Homepage.

class HomepageTermine {

    private const SQL = "
        SELECT CONCAT('a', a.id) AS kennung, a.id, a.titel, a.beschreibung, a.typ, a.start_datum, a.ende_datum, a.ganztaegig,
               a.ort, a.adresse, a.adresse_plz, a.adresse_ort, a.treffpunkt, a.treffpunkt_zeit, a.status, a.erstellt_am, a.aktualisiert_am
        FROM ausrueckungen a WHERE a.homepage = 1
        UNION ALL
        SELECT CONCAT('k', k.id), k.id, k.titel, k.beschreibung, k.typ, k.start_datum, k.ende_datum, k.ganztaegig,
               k.ort, NULL, NULL, NULL, NULL, NULL, NULL, k.erstellt_am, k.aktualisiert_am
        FROM kalender_termine k WHERE k.homepage = 1";

    /** Kommende Termine (inkl. heute laufender) */
    public static function kommende(int $anzahl = 200): array {
        return self::holen("WHERE COALESCE(t.ende_datum, t.start_datum) >= ? ORDER BY t.start_datum LIMIT " . (int)$anzahl, [date('Y-m-d 00:00:00')]);
    }

    /** Alle Termine eines Jahres */
    public static function jahr(int $jahr): array {
        return self::holen("WHERE t.start_datum >= ? AND t.start_datum < ? ORDER BY t.start_datum", ["$jahr-01-01", ($jahr + 1) . '-01-01']);
    }

    /** Termine ab einem Datum (für das Kalender-Abo) */
    public static function seit(string $datum): array {
        return self::holen("WHERE COALESCE(t.ende_datum, t.start_datum) >= ? ORDER BY t.start_datum", [$datum]);
    }

    /** Jahre mit Terminen, neueste zuerst */
    public static function jahre(): array {
        return array_map('intval', array_column(Database::getInstance()->fetchAll(
            "SELECT DISTINCT YEAR(t.start_datum) AS j FROM (" . self::SQL . ") t ORDER BY j DESC"), 'j'));
    }

    /** Ein Termin über seine Adresse („a123-fruehschoppen“) */
    public static function nachSlug(string $slug): ?array {
        if (!preg_match('/^([ak])(\d+)(?:-|$)/', $slug, $m)) return null;
        $liste = self::holen("WHERE t.kennung = ?", [$m[1] . (int)$m[2]]);
        return $liste[0] ?? null;
    }

    public static function anzahl(): int {
        return (int)Database::getInstance()->fetchOne("SELECT COUNT(*) AS n FROM (" . self::SQL . ") t")['n'];
    }

    // ------------------------------------------------------------------------------------------------

    private static function holen(string $rest, array $params): array {
        $zeilen = Database::getInstance()->fetchAll("SELECT * FROM (" . self::SQL . ") t " . $rest, $params);
        return array_map([self::class, 'umwandeln'], $zeilen);
    }

    /** Datensatz → Format der Homepage-Vorlagen */
    private static function umwandeln(array $t): array {
        $start = strtotime($t['start_datum']);
        $ende = $t['ende_datum'] ? strtotime($t['ende_datum']) : null;
        $ort = trim((string)$t['ort']);
        $adresse = Ausrueckung::adresse($t);
        if ($adresse !== '' && stripos($ort, $adresse) === false) {
            $ort = trim($ort . ($ort !== '' ? ', ' : '') . $adresse);
        }
        $treffpunkt = trim((string)($t['treffpunkt'] ?? ''));
        if (!empty($t['treffpunkt_zeit'])) {
            $zeit = date('H:i', strtotime($t['treffpunkt_zeit']));
            $treffpunkt = trim($zeit . ' Uhr' . ($treffpunkt !== '' ? ' – ' . $treffpunkt : ''));
        }
        $abgesagt = ($t['status'] ?? '') === 'abgesagt';
        return [
            'id'            => $t['kennung'],
            'slug'          => $t['kennung'] . '-' . self::slug((string)$t['titel']),
            'title'         => (string)$t['titel'],
            'starts_at'     => date('Y-m-d H:i', $start),
            'ends_at'       => $ende ? date('Y-m-d H:i', $ende) : null,
            'all_day'       => (int)$t['ganztaegig'],
            'location'      => $ort,
            'meeting_point' => $treffpunkt,
            'category'      => $t['typ'] === 'Termin' || $t['typ'] === 'Sonstiges' ? '' : (string)$t['typ'],
            'description'   => self::beschreibungHtml((string)$t['beschreibung']),
            'public'        => 1,
            'abgesagt'      => $abgesagt,
            'created_at'    => $t['erstellt_am'] ?: $t['start_datum'],
            'updated_at'    => $t['aktualisiert_am'] ?: ($t['erstellt_am'] ?: $t['start_datum']),
        ];
    }

    /** Beschreibung als HTML: Text bekommt Absätze, vorhandenes HTML wird gefiltert */
    public static function beschreibungHtml(string $text): string {
        $text = trim($text);
        if ($text === '') return '';
        if (preg_match('#<(p|br|strong|em|ul|ol|a|h[1-6])\b#i', $text)) {
            return HomepageHtml::sauber($text);
        }
        $absaetze = preg_split("/\R\s*\R/u", $text);
        return implode('', array_map(fn($p) => '<p>' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8'), false) . '</p>', $absaetze));
    }

    /** „Frühschoppen am See“ → „fruehschoppen-am-see“ */
    public static function slug(string $text): string {
        $text = strtr(mb_strtolower($text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $text = preg_replace('~[^a-z0-9]+~', '-', $text);
        return substr(trim($text, '-'), 0, 80) ?: 'termin';
    }
}
