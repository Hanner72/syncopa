<?php
// classes/FestAbrechnung.php
// Festverwaltung – Abrechnung / Einnahmen & Ausgaben

class FestAbrechnung {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->db->execute("CREATE TABLE IF NOT EXISTS fest_abrechnung_posten (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            fest_id         INT NOT NULL,
            typ             ENUM('einnahme','ausgabe') NOT NULL,
            kategorie       VARCHAR(80) NOT NULL DEFAULT 'sonstiges',
            bezeichnung     VARCHAR(255) NOT NULL,
            betrag          DECIMAL(10,2) NOT NULL DEFAULT 0,
            station_id      INT NULL,
            notizen         TEXT NULL,
            erstellt_von    INT NULL,
            erstellt_am     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (fest_id)   REFERENCES feste(id) ON DELETE CASCADE,
            FOREIGN KEY (station_id) REFERENCES fest_stationen(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    /** Alle manuellen Posten eines Festes */
    public function getByFest(int $festId): array {
        $sql = "SELECT p.*, s.name as station_name, b.benutzername as erstellt_von_name
                FROM fest_abrechnung_posten p
                LEFT JOIN fest_stationen s ON p.station_id = s.id
                LEFT JOIN benutzer b ON p.erstellt_von = b.id
                WHERE p.fest_id = ?
                ORDER BY p.typ, p.kategorie, p.bezeichnung";
        return $this->db->fetchAll($sql, [$festId]);
    }

    /**
     * Einkäufe, die in die Abrechnung gehören: bestellt oder erhalten, dazu alle schon bezahlten (nie stornierte).
     * Jede Zeile bekommt 'bezahlt' (bool) und 'betrag' = bezahlter Betrag bzw. sonst der Preis laut Bestellung.
     */
    public function getEinkaeufe(int $festId): array {
        $zeilen = $this->db->fetchAll(
            "SELECT e.*, s.name as station_name, k.name as kategorie_name
             FROM fest_einkauefe e
             LEFT JOIN fest_stationen s ON e.station_id = s.id
             LEFT JOIN fest_einkauf_kategorien k ON e.kategorie_id = k.id
             WHERE e.fest_id = ? AND e.status <> 'storniert' AND (e.status IN ('bestellt','erhalten') OR e.bezahlt_betrag IS NOT NULL)
             ORDER BY (e.lieferant IS NULL OR e.lieferant = ''), e.lieferant, e.bezeichnung",
            [$festId]
        );
        foreach ($zeilen as &$e) {
            $e['bezahlt'] = $e['bezahlt_betrag'] !== null;
            $e['betrag'] = $e['bezahlt'] ? (float)$e['bezahlt_betrag'] : (float)($e['preis_gesamt'] ?? 0);
        }
        return $zeilen;
    }

    /** Einkauf als bezahlt markieren (Betrag leer = Preis laut Bestellung) oder den bezahlten Betrag ändern */
    public function einkaufBezahlt(int $id, ?float $betrag): void {
        $e = $this->db->fetchOne("SELECT id, preis_gesamt, bezahlt_am FROM fest_einkauefe WHERE id = ?", [$id]);
        if (!$e) throw new RuntimeException('Einkauf nicht gefunden.');
        $betrag = $betrag ?? ($e['preis_gesamt'] !== null ? (float)$e['preis_gesamt'] : null);
        if ($betrag === null || $betrag < 0) throw new RuntimeException('Bitte den bezahlten Betrag eintragen.');
        $this->db->execute("UPDATE fest_einkauefe SET bezahlt_betrag = ?, bezahlt_am = COALESCE(bezahlt_am, CURDATE()) WHERE id = ?", [round($betrag, 2), $id]);
    }

    /** Bezahlt-Markierung zurücknehmen */
    public function einkaufOffen(int $id): void {
        $this->db->execute("UPDATE fest_einkauefe SET bezahlt_betrag = NULL, bezahlt_am = NULL WHERE id = ?", [$id]);
    }

    /**
     * Alle offenen Einkäufe eines Lieferanten als bezahlt markieren (jeweils mit dem Preis laut Bestellung).
     * Einkäufe ohne Preis bleiben offen. Liefert [bezahlt, ohne_preis].
     */
    public function lieferantBezahlt(int $festId, string $lieferant): array {
        $bezahlt = 0;
        $ohnePreis = 0;
        foreach ($this->getEinkaeufe($festId) as $e) {
            if ($e['bezahlt'] || trim((string)$e['lieferant']) !== $lieferant) continue;
            if ($e['preis_gesamt'] === null) { $ohnePreis++; continue; }
            $this->einkaufBezahlt((int)$e['id'], null);
            $bezahlt++;
        }
        return [$bezahlt, $ohnePreis];
    }

    /** Verträge mit Honorar (= Ausgaben) */
    public function getVertragsAusgaben(int $festId): array {
        $sql = "SELECT * FROM fest_vertraege
                WHERE fest_id = ? AND honorar IS NOT NULL AND honorar > 0 AND zahlungsstatus <> 'storniert'
                ORDER BY auftritt_datum, band_name";
        return $this->db->fetchAll($sql, [$festId]);
    }

    /** Gesamtübersicht. Offene (noch nicht bezahlte) Einkäufe und Honorare zählen voraussichtlich mit. */
    public function getSummary(int $festId): array {
        $posten    = $this->getByFest($festId);
        $einkaeufe = $this->getEinkaeufe($festId);
        $vertraege = $this->getVertragsAusgaben($festId);

        $einnahmen = array_sum(array_map(fn($p) => $p['typ'] === 'einnahme' ? (float)$p['betrag'] : 0, $posten));
        $sonstige  = array_sum(array_map(fn($p) => $p['typ'] === 'ausgabe' ? (float)$p['betrag'] : 0, $posten));
        $einkaufBezahlt = array_sum(array_map(fn($e) => $e['bezahlt'] ? $e['betrag'] : 0, $einkaeufe));
        $einkaufOffen   = array_sum(array_map(fn($e) => $e['bezahlt'] ? 0 : $e['betrag'], $einkaeufe));
        $honorarSumme   = array_sum(array_map(fn($v) => (float)$v['honorar'], $vertraege));
        $honorarOffen   = array_sum(array_map(fn($v) => FestVertrag::offenerBetrag($v), $vertraege));
        $ausgaben = $einkaufBezahlt + $einkaufOffen + $honorarSumme + $sonstige;

        return [
            'einnahmen'            => $einnahmen,
            'ausgaben'             => $ausgaben,
            'ergebnis'             => $einnahmen - $ausgaben,
            'einkauf_summe'        => $einkaufBezahlt + $einkaufOffen,
            'einkauf_bezahlt'      => $einkaufBezahlt,
            'einkauf_offen'        => $einkaufOffen,
            'einkauf_offen_anzahl' => count(array_filter($einkaeufe, fn($e) => !$e['bezahlt'])),
            'einkauf_ohne_preis'   => count(array_filter($einkaeufe, fn($e) => !$e['bezahlt'] && $e['preis_gesamt'] === null)),
            'vertrags_summe'       => $honorarSumme,
            'honorar_offen'        => $honorarOffen,
            'manuelle_einnahmen'   => $einnahmen,
            'manuelle_ausgaben'    => $sonstige,
            'offen'                => $einkaufOffen + $honorarOffen,
            // bereits geflossenes Geld (für das Kassabuch)
            'ausgaben_bezahlt'     => $einkaufBezahlt + ($honorarSumme - $honorarOffen) + $sonstige,
        ];
    }

    public function getById(int $id): ?array {
        return $this->db->fetchOne("SELECT * FROM fest_abrechnung_posten WHERE id = ?", [$id]) ?: null;
    }

    public function create(array $data): int {
        $this->db->execute(
            "INSERT INTO fest_abrechnung_posten (fest_id, typ, kategorie, bezeichnung, betrag, station_id, notizen, erstellt_von)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                (int)$data['fest_id'],
                $data['typ'],
                $data['kategorie'] ?: 'sonstiges',
                $data['bezeichnung'],
                (float)$data['betrag'],
                !empty($data['station_id']) ? (int)$data['station_id'] : null,
                $data['notizen'] ?: null,
                $data['erstellt_von'] ?? null,
            ]
        );
        return $this->db->lastInsertId();
    }

    public function update(int $id, array $data): void {
        $this->db->execute(
            "UPDATE fest_abrechnung_posten SET typ=?, kategorie=?, bezeichnung=?, betrag=?, station_id=?, notizen=? WHERE id=?",
            [
                $data['typ'],
                $data['kategorie'] ?: 'sonstiges',
                $data['bezeichnung'],
                (float)$data['betrag'],
                !empty($data['station_id']) ? (int)$data['station_id'] : null,
                $data['notizen'] ?: null,
                $id,
            ]
        );
    }

    public function delete(int $id): void {
        $this->db->execute("DELETE FROM fest_abrechnung_posten WHERE id = ?", [$id]);
    }

    public static function kategorienEinnahmen(): array {
        return [
            'bardurchsatz'  => 'Bardurchsatz / Kasseneinnahmen',
            'eintritt'      => 'Eintrittsgelder',
            'sponsoring'    => 'Sponsoring',
            'foerderung'    => 'Förderungen / Zuschüsse',
            'sonstiges'     => 'Sonstiges',
        ];
    }

    public static function kategorienAusgaben(): array {
        return [
            'personal'      => 'Personal / Helferkosten',
            'technik'       => 'Technik / Equipment',
            'werbung'       => 'Werbung / Marketing',
            'gema'          => 'GEMA / AKM',
            'versicherung'  => 'Versicherung',
            'infrastruktur' => 'Infrastruktur / Auf- u. Abbau',
            'sonstiges'     => 'Sonstiges',
        ];
    }
}
