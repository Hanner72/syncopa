<?php
// classes/Ausrueckung.php

/** Ausrückung ist an die AKM gemeldet und darf nicht mehr geändert werden */
class AusrueckungGesperrt extends RuntimeException {}

class Ausrueckung {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function getAll($filter = []) {
        $where = [];
        $params = [];

        // Formations-Filter aus Session
        $formFilter = Formation::getFilterCondition(Session::getFormationId(), 'a');
        if ($formFilter['condition']) {
            $where[]  = $formFilter['condition'];
            $params   = array_merge($params, $formFilter['params']);
        }

        if (!empty($filter['typ'])) {
            $where[] = "a.typ = ?";
            $params[] = $filter['typ'];
        }

        if (!empty($filter['von_datum'])) {
            $where[] = "a.start_datum >= ?";
            $params[] = $filter['von_datum'];
        }

        if (!empty($filter['bis_datum'])) {
            // Nur ein Datum angegeben: der ganze Tag zählt mit
            $where[] = "a.start_datum <= ?";
            $params[] = strlen((string)$filter['bis_datum']) === 10 ? $filter['bis_datum'] . ' 23:59:59' : $filter['bis_datum'];
        }

        // Nur öffentliche Termine (Häkchen „Auf der Homepage zeigen“) – interne wie Proben ausblenden
        if (!empty($filter['nur_oeffentlich'])) {
            $where[] = "a.homepage = 1";
        }

        if (!empty($filter['status'])) {
            $where[] = "a.status = ?";
            $params[] = $filter['status'];
        }

        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        // Die Subqueries zählen pro Mitglied nur den neuesten Eintrag (MAX id)
        $sql = "SELECT a.*, b.benutzername as erstellt_von_name,
                f.name as formation_name, f.farbe as formation_farbe, f.kuerzel as formation_kuerzel,
                (SELECT COUNT(*) FROM anwesenheit an
                 WHERE an.ausrueckung_id = a.id AND an.status = 'zugesagt'
                   AND an.id = (SELECT MAX(id) FROM anwesenheit WHERE ausrueckung_id = a.id AND mitglied_id = an.mitglied_id)
                ) as zugesagt,
                (SELECT COUNT(*) FROM anwesenheit an
                 WHERE an.ausrueckung_id = a.id AND an.status = 'abgesagt'
                   AND an.id = (SELECT MAX(id) FROM anwesenheit WHERE ausrueckung_id = a.id AND mitglied_id = an.mitglied_id)
                ) as abgesagt,
                (SELECT COUNT(*) FROM anwesenheit an
                 WHERE an.ausrueckung_id = a.id AND an.status = 'ungewiss'
                   AND an.id = (SELECT MAX(id) FROM anwesenheit WHERE ausrueckung_id = a.id AND mitglied_id = an.mitglied_id)
                ) as ungewiss,
                (SELECT COUNT(*) FROM anwesenheit an
                 WHERE an.ausrueckung_id = a.id AND an.status = 'keine_antwort'
                   AND an.id = (SELECT MAX(id) FROM anwesenheit WHERE ausrueckung_id = a.id AND mitglied_id = an.mitglied_id)
                ) as keine_antwort
                FROM ausrueckungen a
                LEFT JOIN benutzer b ON a.erstellt_von = b.id
                LEFT JOIN formationen f ON a.formation_id = f.id
                {$whereClause}
                ORDER BY a.start_datum DESC";
        
        return $this->db->fetchAll($sql, $params);
    }
    
    public function getById($id) {
        $sql = "SELECT a.*, b.benutzername as erstellt_von_name
                FROM ausrueckungen a
                LEFT JOIN benutzer b ON a.erstellt_von = b.id
                WHERE a.id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    public function getKalenderEvents($start, $end) {
        // Alle Termine, die den Zeitraum berühren (auch mehrtägige, die vorher beginnen)
        $params = [$end, $start];
        $andFormation = '';
        $formFilter = Formation::getFilterCondition(Session::getFormationId());
        if ($formFilter['condition']) {
            $andFormation = ' AND ' . $formFilter['condition'];
            $params = array_merge([$formFilter['params'][0]], $params, array_slice($formFilter['params'], 1));
            // Reorder: formation params must come before positional ? placeholders
            // Simpler: append at end
            $params = [$end, $start, $formFilter['params'][0]];
            $andFormation = ' AND ' . $formFilter['condition'];
        }

        $sql = "SELECT id, titel, start_datum, ende_datum,
                typ, status, ganztaegig, ort, beschreibung, treffpunkt,
                treffpunkt_zeit, uniform, notizen, adresse, adresse_plz, adresse_ort, akm_gemeldet_am, bmv_proben_id
                FROM ausrueckungen
                WHERE start_datum <= ? AND COALESCE(ende_datum, start_datum) >= ?{$andFormation}
                ORDER BY start_datum";

        $ausrueckungen = $this->db->fetchAll($sql, $params);
        
        // Formatiere für FullCalendar
        $events = [];
        foreach ($ausrueckungen as $ausrueckung) {
            $event = [
                'id' => $ausrueckung['id'],
                'title' => $ausrueckung['titel'],
                'start' => $ausrueckung['start_datum'],
                'allDay' => (bool)$ausrueckung['ganztaegig']
            ];
            
            // Endzeit wenn vorhanden
            // Ganztägig: FullCalendar erwartet das Ende exklusiv (Tag nach dem letzten Tag)
            $kalenderEnde = TerminZeitraum::kalenderEnde($ausrueckung['start_datum'], $ausrueckung['ende_datum'], $ausrueckung['ganztaegig']);
            if ($kalenderEnde) {
                $event['end'] = $kalenderEnde;
            }
            
            // Farbe je nach Typ
            $event['backgroundColor'] = $this->getEventColor($ausrueckung['typ']);
            $event['borderColor'] = $event['backgroundColor'];
            
            // Status-Badge (abgesagt = rot)
            if ($ausrueckung['status'] === 'abgesagt') {
                $event['backgroundColor'] = '#dc3545';
                $event['borderColor'] = '#dc3545';
            }
            
            // Extended Props für Modal
            $event['extendedProps'] = [
                'typ' => $ausrueckung['typ'],
                'beschreibung' => $ausrueckung['beschreibung'],
                'ort' => $ausrueckung['ort'],
                'adresse' => self::adresse($ausrueckung),
                'treffpunkt' => $ausrueckung['treffpunkt'],
                'treffpunkt_zeit' => $ausrueckung['treffpunkt_zeit'],
                'uniform' => (bool)$ausrueckung['uniform'],
                'notizen' => $ausrueckung['notizen'],
                'status' => $ausrueckung['status'],
                'akm_gemeldet' => !empty($ausrueckung['akm_gemeldet_am']),
                'im_bmv' => !empty($ausrueckung['bmv_proben_id']) && BmvAbgleich::aktiv()
            ];
            
            $events[] = $event;
        }
        
        return $events;
    }
    
    /** Leere Formularwerte (z. B. offenes Ende) als NULL speichern */
    /** Adresse in einer Zeile: „Palfau 24, 8923 Landl“ (Spalten adresse = Straße, adresse_plz, adresse_ort) */
    public static function adresse(array $a): string {
        $w = fn(string $k) => trim((string)($a[$k] ?? ''));
        return implode(', ', array_filter([$w('adresse'), trim($w('adresse_plz') . ' ' . $w('adresse_ort'))], fn($x) => $x !== ''));
    }

    /** Einzeilige Adresse aufteilen in [Straße, PLZ, Ort]; ohne erkennbare PLZ bleibt alles bei der Straße */
    public static function adresseTeilen(string $adresse): array {
        $adresse = trim((string)preg_replace('/\s+/u', ' ', $adresse));
        if (preg_match('/^(?:(.*?)[,\s]+)?(\d{4,5}) ([^,\d]+)$/u', $adresse, $m)) return [trim($m[1], ', '), $m[2], trim($m[3])];
        return [$adresse, '', ''];
    }

    /**
     * Schon verwendete Veranstaltungsorte als Auswahl: Name => ['s' => Straße, 'p' => PLZ, 'o' => Ort]. Gibt es einen Ort mehrfach,
     * gilt die zuletzt eingetragene Adresse.
     */
    public function orteListe(): array {
        $f = Formation::getFilterCondition(Session::getFormationId(), 'a');
        $orte = [];
        foreach ($this->db->fetchAll("SELECT a.ort, a.adresse, a.adresse_plz, a.adresse_ort FROM ausrueckungen a WHERE a.ort IS NOT NULL AND TRIM(a.ort) <> ''"
            . ($f['condition'] ? ' AND ' . $f['condition'] : '') . " ORDER BY a.start_datum, a.id", $f['params']) as $a) {
            $name = trim($a['ort']);
            if (self::adresse($a) !== '' || !isset($orte[$name])) $orte[$name] = ['s' => (string)$a['adresse'], 'p' => (string)$a['adresse_plz'], 'o' => (string)$a['adresse_ort']];
        }
        uksort($orte, fn($x, $y) => strcasecmp((string)$x, (string)$y));
        return $orte;
    }

    private static function leerZuNull($wert) {
        return ($wert === null || trim((string)$wert) === '') ? null : $wert;
    }

    /** Haken „In den BMV übertragen“ speichern, falls er im Formular stand. Nach der AKM-Meldung unveränderlich. */
    private function bmvSendenSetzen(int $id, array $data): void {
        if (!array_key_exists('bmv_senden', $data)) return;
        $this->db->execute("UPDATE ausrueckungen SET bmv_senden = ? WHERE id = ? AND akm_gemeldet_am IS NULL", [$data['bmv_senden'] ? 1 : 0, $id]);
    }

    public function create($data) {
        $formationId = $data['formation_id'] ?? Session::getFormationId();

        $sql = "INSERT INTO ausrueckungen (
                    formation_id, titel, beschreibung, typ, start_datum, ende_datum, ganztaegig,
                    ort, adresse, adresse_plz, adresse_ort, treffpunkt, treffpunkt_zeit, uniform, notizen,
                    status, erstellt_von
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $params = [
            $formationId,
            $data['titel'],
            $data['beschreibung'] ?? null,
            $data['typ'],
            $data['start_datum'],
            self::leerZuNull($data['ende_datum'] ?? null),
            $data['ganztaegig'] ?? 0,
            $data['ort'] ?? null,
            self::leerZuNull($data['adresse'] ?? null),
            self::leerZuNull($data['adresse_plz'] ?? null),
            self::leerZuNull($data['adresse_ort'] ?? null),
            $data['treffpunkt'] ?? null,
            self::leerZuNull($data['treffpunkt_zeit'] ?? null),
            $data['uniform'] ?? 1,
            $data['notizen'] ?? null,
            $data['status'] ?? 'geplant',
            Session::getUserId()
        ];

        $this->db->execute($sql, $params);
        $id = $this->db->lastInsertId();
        // Homepage: Vorbelegung nach Typ (Konzert, Fest … öffentlich; Probe nicht)
        $this->db->execute("UPDATE ausrueckungen SET homepage = ? WHERE id = ?",
            [array_key_exists('homepage', $data) ? (int)$data['homepage'] : Homepage::standardFuerTyp($data['typ'] ?? null), $id]);

        $this->bmvSendenSetzen((int)$id, $data);

        if (GOOGLE_CALENDAR_ENABLED && !empty($data['google_sync'])) {
            $this->syncToGoogleCalendar($id);
        }

        $this->addAllActiveMembers($id, $formationId);
        BmvAbgleich::vormerken((int)$id);

        return $id;
    }
    
    public function update($id, $data) {
        // An die AKM gemeldet: Tag und Typ bleiben, sonst ginge die Zuordnung zum BMV-Eintrag und damit die Sperre verloren
        $alt = $this->db->fetchOne("SELECT start_datum, typ FROM ausrueckungen WHERE id = ?", [$id]);
        if ($alt && (substr((string)$alt['start_datum'], 0, 10) !== substr((string)$data['start_datum'], 0, 10) || $alt['typ'] !== $data['typ'])
            && ($am = $this->akmGemeldetAm((int)$id))) {
            throw new AusrueckungGesperrt('Diese Ausrückung wurde am ' . date('d.m.Y', strtotime($am)) . ' an die AKM gemeldet. Datum und Typ können nicht mehr geändert werden.');
        }
        $sql = "UPDATE ausrueckungen SET
                formation_id = ?, titel = ?, beschreibung = ?, typ = ?, start_datum = ?, ende_datum = ?, ganztaegig = ?,
                ort = ?, adresse = ?, adresse_plz = ?, adresse_ort = ?, treffpunkt = ?, treffpunkt_zeit = ?, uniform = ?, notizen = ?,
                status = ?
                WHERE id = ?";

        // formation_id: explizit aus $data, sonst aus Session, sonst unverändert lassen
        $formationId = array_key_exists('formation_id', $data)
            ? ($data['formation_id'] ?: null)
            : Session::getFormationId();

        $params = [
            $formationId,
            $data['titel'],
            $data['beschreibung'] ?? null,
            $data['typ'],
            $data['start_datum'],
            self::leerZuNull($data['ende_datum'] ?? null),
            $data['ganztaegig'] ?? 0,
            $data['ort'] ?? null,
            self::leerZuNull($data['adresse'] ?? null),
            self::leerZuNull($data['adresse_plz'] ?? null),
            self::leerZuNull($data['adresse_ort'] ?? null),
            $data['treffpunkt'] ?? null,
            self::leerZuNull($data['treffpunkt_zeit'] ?? null),
            $data['uniform'] ?? 1,
            $data['notizen'] ?? null,
            $data['status'] ?? 'geplant',
            $id
        ];
        
        $result = $this->db->execute($sql, $params);

        // Anmeldeliste an die (evtl. geänderte) Formation anpassen
        $this->anwesenheitErgaenzen((int)$id);
        $this->bmvSendenSetzen((int)$id, $data);
        BmvAbgleich::vormerken((int)$id);
        
        // Google Calendar Event aktualisieren
        if (GOOGLE_CALENDAR_ENABLED && !empty($data['google_sync'])) {
            $this->syncToGoogleCalendar($id);
        }
        
        return $result;
    }
    
    /* ------------------------------------------------------------------ */
    /*  Wiederkehrende Ausrückungen (Serien)                               */
    /* ------------------------------------------------------------------ */

    public const RHYTHMEN = [
        'woechentlich'        => 'jede Woche',
        '14taegig'            => 'alle 2 Wochen',
        'monatlich'           => 'jeden Monat (gleicher Tag, z. B. am 15.)',
        'monatlich_wochentag' => 'jeden Monat (gleicher Wochentag, z. B. 2. Freitag)',
    ];
    public const SERIE_MAX = 120;

    /**
     * Startzeitpunkte einer Serie ab dem ersten Termin (inklusive) bis zum Bis-Datum.
     * Monatlich am 31. bzw. am 5. Freitag: Monate ohne diesen Tag werden übersprungen.
     */
    public static function serienTermine(string $start, string $rhythmus, string $bis): array {
        if (!isset(self::RHYTHMEN[$rhythmus])) throw new InvalidArgumentException('Unbekannter Rhythmus.');
        $erster = new DateTimeImmutable($start);
        $ende = (new DateTimeImmutable($bis))->setTime(23, 59, 59);
        if ($ende < $erster) throw new InvalidArgumentException('Das Bis-Datum der Wiederholung liegt vor dem ersten Termin.');
        $zeit = $erster->format('H:i:s');
        $tag = (int)$erster->format('j');
        $n = intdiv($tag - 1, 7) + 1;                 // n-ter Wochentag im Monat
        $wochentag = (int)$erster->format('N');
        $termine = [];
        for ($i = 0; ; $i++) {
            $t = null;
            if ($rhythmus === 'woechentlich' || $rhythmus === '14taegig') {
                $t = $erster->modify('+' . ($rhythmus === '14taegig' ? 2 * $i : $i) . ' week');
                $grenze = $t;
            } else {
                $monat = $erster->modify('first day of this month')->setTime(0, 0)->modify('+' . $i . ' month');
                $grenze = $monat;
                $j = (int)$monat->format('Y'); $m = (int)$monat->format('n');
                if ($rhythmus === 'monatlich') {
                    if (checkdate($m, $tag, $j)) $t = $monat->setDate($j, $m, $tag);
                } else {
                    $kandidat = $monat->modify('+' . ((($wochentag - (int)$monat->format('N') + 7) % 7) + 7 * ($n - 1)) . ' day');
                    if ((int)$kandidat->format('n') === $m) $t = $kandidat;
                }
                if ($t) $t = new DateTimeImmutable($t->format('Y-m-d') . ' ' . $zeit);
            }
            if ($grenze > $ende) break;
            if ($t && $t <= $ende) $termine[] = $t;
            if (count($termine) > self::SERIE_MAX) {
                throw new InvalidArgumentException('Zu viele Termine – höchstens ' . self::SERIE_MAX . ' auf einmal. Bitte ein früheres Bis-Datum wählen.');
            }
        }
        return $termine;
    }

    /** Serie anlegen: jede Wiederholung wird eine eigene Ausrückung (mit eigener Anmeldeliste). Liefert alle IDs. */
    public function serieAnlegen(array $data, string $rhythmus, string $bis): array {
        $termine = self::serienTermine($data['start_datum'], $rhythmus, $bis);
        $start = new DateTimeImmutable($data['start_datum']);
        $dauer = self::leerZuNull($data['ende_datum'] ?? null) !== null ? (new DateTimeImmutable($data['ende_datum']))->getTimestamp() - $start->getTimestamp() : null;
        $ids = [];
        $this->db->beginTransaction();
        try {
            $this->db->execute("INSERT INTO ausrueckung_serien (rhythmus, bis_datum, erstellt_von) VALUES (?, ?, ?)",
                [$rhythmus, (new DateTimeImmutable($bis))->format('Y-m-d'), Session::getUserId()]);
            $serieId = (int)$this->db->lastInsertId();
            foreach ($termine as $t) {
                $d = $data;
                $d['start_datum'] = $t->format('Y-m-d H:i:s');
                $d['ende_datum'] = $dauer !== null ? $t->modify(($dauer >= 0 ? '+' : '') . $dauer . ' seconds')->format('Y-m-d H:i:s') : null;
                $id = (int)$this->create($d);
                $this->db->execute("UPDATE ausrueckungen SET serie_id = ? WHERE id = ?", [$serieId, $id]);
                $ids[] = $id;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        return $ids;
    }

    /** Serie einer Ausrückung (Rhythmus, bis) – oder null */
    public function serie(?int $serieId): ?array {
        return $serieId ? $this->db->fetchOne("SELECT * FROM ausrueckung_serien WHERE id = ?", [$serieId]) : null;
    }

    /** Diese und alle folgenden Ausrückungen derselben Serie (nach Beginn) */
    public function serieFolgende(int $id): array {
        $a = $this->db->fetchOne("SELECT id, serie_id, start_datum FROM ausrueckungen WHERE id = ?", [$id]);
        if (!$a || !$a['serie_id']) return $a ? [$a] : [];
        return $this->db->fetchAll("SELECT id, start_datum, ende_datum FROM ausrueckungen WHERE serie_id = ? AND (start_datum > ? OR id = ?) ORDER BY start_datum",
            [$a['serie_id'], $a['start_datum'], $id]);
    }

    /**
     * Änderungen auf diese und alle folgenden Ausrückungen der Serie übernehmen.
     * Die Termine behalten ihren Tag; verschoben wird um dieselbe Anzahl Tage wie dieser, Uhrzeit und Dauer werden übernommen.
     * Liefert die geänderten IDs.
     */
    public function serieBearbeiten(int $id, array $data): array {
        $alt = $this->db->fetchOne("SELECT start_datum FROM ausrueckungen WHERE id = ?", [$id]);
        if (!$alt) throw new InvalidArgumentException('Ausrückung nicht gefunden.');
        $neuStart = new DateTimeImmutable($data['start_datum']);
        $tageVersatz = (int)(new DateTimeImmutable(substr($alt['start_datum'], 0, 10)))->diff(new DateTimeImmutable($neuStart->format('Y-m-d')))->format('%r%a');
        $dauer = self::leerZuNull($data['ende_datum'] ?? null) !== null ? (new DateTimeImmutable($data['ende_datum']))->getTimestamp() - $neuStart->getTimestamp() : null;
        $ids = [];
        $this->db->beginTransaction();
        try {
            foreach ($this->serieFolgende($id) as $f) {
                $d = $data;
                if ((int)$f['id'] !== $id) {
                    $tag = (new DateTimeImmutable(substr($f['start_datum'], 0, 10)))->modify(($tageVersatz >= 0 ? '+' : '') . $tageVersatz . ' day');
                    $s = new DateTimeImmutable($tag->format('Y-m-d') . ' ' . $neuStart->format('H:i:s'));
                    $d['start_datum'] = $s->format('Y-m-d H:i:s');
                    $d['ende_datum'] = $dauer !== null ? $s->modify(($dauer >= 0 ? '+' : '') . $dauer . ' seconds')->format('Y-m-d H:i:s') : null;
                }
                $this->update((int)$f['id'], $d);
                $ids[] = (int)$f['id'];
            }
            $this->serieBisAktualisieren($id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        return $ids;
    }

    /** Diese und alle folgenden Ausrückungen der Serie löschen. Liefert die Anzahl. */
    public function serieLoeschen(int $id): int {
        $serieId = (int)($this->db->fetchOne("SELECT serie_id FROM ausrueckungen WHERE id = ?", [$id])['serie_id'] ?? 0);
        $folgende = $this->serieFolgende($id);
        foreach ($folgende as $f) $this->sperrePruefen((int)$f['id']); // alles oder nichts
        foreach ($folgende as $f) $this->delete((int)$f['id']);
        if ($serieId) {
            // Bis-Datum auf den letzten verbliebenen Termin setzen; leere Serie entfernen
            $this->db->execute("UPDATE ausrueckung_serien s SET bis_datum = COALESCE((SELECT MAX(DATE(start_datum)) FROM ausrueckungen WHERE serie_id = s.id), bis_datum) WHERE s.id = ?", [$serieId]);
            $this->db->execute("DELETE FROM ausrueckung_serien WHERE id = ? AND NOT EXISTS (SELECT 1 FROM ausrueckungen WHERE serie_id = ?)", [$serieId, $serieId]);
        }
        return count($folgende);
    }

    /** Bis-Datum der Serie an den letzten Termin anpassen (nach dem Verschieben) */
    private function serieBisAktualisieren(int $id): void {
        $this->db->execute("UPDATE ausrueckung_serien s JOIN ausrueckungen a ON a.serie_id = s.id AND a.id = ?
            SET s.bis_datum = (SELECT MAX(DATE(x.start_datum)) FROM ausrueckungen x WHERE x.serie_id = s.id)", [$id]);
    }

    public function delete($id) {
        $this->sperrePruefen((int)$id);
        // Google Calendar Event löschen
        if (GOOGLE_CALENDAR_ENABLED) {
            $this->deleteFromGoogleCalendar($id);
        }
        
        BmvAbgleich::loeschenVormerken((int)$id);
        $sql = "DELETE FROM ausrueckungen WHERE id = ?";
        return $this->db->execute($sql, [$id]);
    }
    
    public function getAnwesenheit($ausrueckungId) {
        // GROUP BY mitglied_id + MAX(id) stellt sicher, dass jedes Mitglied
        // nur einmal erscheint (neuester Eintrag), auch wenn Duplikate in der DB sind
        $sql = "SELECT a.*, m.vorname, m.nachname, m.mitgliedsnummer
                FROM anwesenheit a
                JOIN mitglieder m ON a.mitglied_id = m.id
                INNER JOIN (
                    SELECT mitglied_id, MAX(id) as max_id
                    FROM anwesenheit
                    WHERE ausrueckung_id = ?
                    GROUP BY mitglied_id
                ) latest ON a.id = latest.max_id AND a.mitglied_id = latest.mitglied_id
                WHERE a.ausrueckung_id = ?
                ORDER BY m.nachname, m.vorname";
        return $this->db->fetchAll($sql, [$ausrueckungId, $ausrueckungId]);
    }
    
    public function getAnwesenheitNachRegister($ausrueckungId) {
        $sql = "SELECT r.id as register_id, r.name as register_name, r.sortierung,
                COUNT(CASE WHEN an.status = 'zugesagt' THEN 1 END) as zugesagt,
                COUNT(CASE WHEN an.status = 'abgesagt' THEN 1 END) as abgesagt,
                COUNT(CASE WHEN an.status = 'ungewiss' THEN 1 END) as ungewiss,
                COUNT(CASE WHEN an.status IN ('keine_antwort') OR an.status IS NULL THEN 1 END) as keine_antwort
                FROM register r
                LEFT JOIN mitglieder m ON m.register_id = r.id AND m.status = 'aktiv'
                LEFT JOIN anwesenheit an ON an.mitglied_id = m.id AND an.ausrueckung_id = ?
                GROUP BY r.id, r.name, r.sortierung
                ORDER BY r.sortierung";
        return $this->db->fetchAll($sql, [$ausrueckungId]);
    }

    /* ------------------------------------------------------------------ */
    /*  Sperre nach der AKM-Meldung                                        */
    /* ------------------------------------------------------------------ */

    /**
     * Datum der AKM-Meldung oder null. Der BMV setzt es, wenn er die Veranstaltung an die AKM überträgt; danach dürfen
     * Anwesenheit und Stücke nicht mehr geändert werden. Bei vergangenen Terminen wird vorher (höchstens alle paar
     * Stunden) im BMV nachgesehen.
     */
    public function akmGemeldetAm(int $id): ?string {
        $lesen = fn() => $this->db->fetchOne("SELECT akm_gemeldet_am, start_datum FROM ausrueckungen WHERE id = ?", [$id]);
        $a = $lesen();
        if (!$a) return null;
        if (!$a['akm_gemeldet_am'] && substr($a['start_datum'], 0, 10) < date('Y-m-d')) {
            BmvProben::abgleichenFallsFaellig();
            $a = $lesen();
        }
        return $a['akm_gemeldet_am'] ?: null;
    }

    /** Wirft eine verständliche Meldung, wenn die Ausrückung schon an die AKM gemeldet ist */
    private function sperrePruefen(int $id): void {
        $am = $this->akmGemeldetAm($id);
        if ($am) {
            throw new AusrueckungGesperrt('Diese Ausrückung wurde am ' . date('d.m.Y', strtotime($am)) . ' an die AKM gemeldet. Anwesenheit und Stücke können nicht mehr geändert werden.');
        }
    }

    public function setAnwesenheit($ausrueckungId, $mitgliedId, $status, $grund = null) {
        $this->sperrePruefen((int)$ausrueckungId);
        // Prüfen ob bereits ein Eintrag existiert
        $existing = $this->db->fetchOne(
            "SELECT id FROM anwesenheit WHERE ausrueckung_id = ? AND mitglied_id = ?",
            [$ausrueckungId, $mitgliedId]
        );

        if ($existing) {
            // Update des bestehenden Eintrags
            $sql = "UPDATE anwesenheit SET status = ?, grund = ?, gemeldet_am = NOW()
                    WHERE ausrueckung_id = ? AND mitglied_id = ?";
            $ok = $this->db->execute($sql, [$status, $grund, $ausrueckungId, $mitgliedId]);
        } else {
            // Neuen Eintrag erstellen
            $sql = "INSERT INTO anwesenheit (ausrueckung_id, mitglied_id, status, grund, gemeldet_am)
                    VALUES (?, ?, ?, ?, NOW())";
            $ok = $this->db->execute($sql, [$ausrueckungId, $mitgliedId, $status, $grund]);
        }
        BmvAbgleich::vormerken((int)$ausrueckungId);
        return $ok;
    }
    
    public function getNoten($ausrueckungId) {
        $sql = "SELECT an.*, n.titel, n.komponist, n.arrangeur, n.schwierigkeitsgrad, n.akm_adresse, n.akm_nummer
                FROM ausrueckung_noten an
                JOIN noten n ON an.noten_id = n.id
                WHERE an.ausrueckung_id = ?
                ORDER BY an.reihenfolge, an.id";
        return $this->db->fetchAll($sql, [$ausrueckungId]);
    }
    
    /** Stück eintragen (am Ende der Liste). Ist es schon eingetragen, ändert sich nichts. */
    public function addNote(int $ausrueckungId, int $notenId): void {
        $this->sperrePruefen($ausrueckungId);
        $filter = Formation::getFilterCondition(Session::getFormationId(), 'n');
        $note = $this->db->fetchOne("SELECT n.id, n.titel, n.akm_adresse FROM noten n WHERE n.id = ?" . ($filter['condition'] ? ' AND ' . $filter['condition'] : ''),
            array_merge([$notenId], $filter['params']));
        if (!$note) throw new InvalidArgumentException('Stück nicht gefunden.');
        if (!$note['akm_adresse'] && AkmWerke::pflicht()) {
            throw new InvalidArgumentException('„' . $note['titel'] . '“ hat keine AKM-Zuweisung und kann nicht gewählt werden.');
        }
        if ($this->db->fetchOne("SELECT id FROM ausrueckung_noten WHERE ausrueckung_id = ? AND noten_id = ?", [$ausrueckungId, $notenId])) return;
        $this->db->execute("INSERT INTO ausrueckung_noten (ausrueckung_id, noten_id, reihenfolge)
            SELECT ?, ?, COALESCE(MAX(reihenfolge), 0) + 1 FROM ausrueckung_noten WHERE ausrueckung_id = ?", [$ausrueckungId, $notenId, $ausrueckungId]);
        BmvAbgleich::vormerken($ausrueckungId);
    }

    public function removeNote(int $ausrueckungId, int $notenId): void {
        $this->sperrePruefen($ausrueckungId);
        $this->db->execute("DELETE FROM ausrueckung_noten WHERE ausrueckung_id = ? AND noten_id = ?", [$ausrueckungId, $notenId]);
        BmvAbgleich::vormerken($ausrueckungId);
    }

    /** Wie oft wurde das Stück gespielt? (1–99) */
    public function setNoteAnzahl(int $ausrueckungId, int $notenId, int $anzahl): void {
        $this->sperrePruefen($ausrueckungId);
        $this->db->execute("UPDATE ausrueckung_noten SET anzahl = ? WHERE ausrueckung_id = ? AND noten_id = ?",
            [max(1, min(99, $anzahl)), $ausrueckungId, $notenId]);
        BmvAbgleich::vormerken($ausrueckungId);
    }
    
    private function addAllActiveMembers($ausrueckungId, $formationId = null) {
        return $this->anwesenheitErgaenzen((int)$ausrueckungId, false);
    }

    /**
     * Gleicht die Anmeldeliste mit den aktuellen Mitgliedern ab:
     * - Mit Formation: alle aktiven Mitglieder dieser Formation (inkl. Gastmusiker)
     * - Ohne Formation: alle aktiven Vereinsmitglieder (ohne Gäste)
     * Fehlende Mitglieder bekommen einen Eintrag „keine Antwort“. Unberührte Einträge „keine Antwort“
     * (nie gemeldet) von Mitgliedern, die nicht mehr dazugehören, werden entfernt (z. B. nach Formationswechsel).
     * Ohne $ausrueckungId für alle; $nurKommende = nur Ausrückungen ab heute (vergangene bleiben unverändert).
     */
    public function anwesenheitErgaenzen(?int $ausrueckungId = null, bool $nurKommende = true): void {
        $wo = [];
        $params = [];
        if ($ausrueckungId) { $wo[] = 'au.id = ?'; $params[] = $ausrueckungId; }
        if ($nurKommende)   { $wo[] = 'COALESCE(DATE(au.ende_datum), DATE(au.start_datum)) >= CURDATE()'; }
        $wo[] = 'au.akm_gemeldet_am IS NULL'; // an die AKM gemeldet = gesperrt
        $woSql = ' AND ' . implode(' AND ', $wo);

        $gehoertDazu = "(
            (au.formation_id IS NULL AND " . Mitgliedsart::sqlAktiv('m', false) . ")
            OR (au.formation_id IS NOT NULL AND " . Mitgliedsart::sqlAktiv('m', true) . "
                AND EXISTS (SELECT 1 FROM mitglied_formationen mf WHERE mf.mitglied_id = m.id AND mf.formation_id = au.formation_id))
        )";

        $this->db->execute(
            "INSERT INTO anwesenheit (ausrueckung_id, mitglied_id, status)
             SELECT au.id, m.id, 'keine_antwort'
             FROM ausrueckungen au
             JOIN mitglieder m ON $gehoertDazu
             WHERE NOT EXISTS (SELECT 1 FROM anwesenheit x WHERE x.ausrueckung_id = au.id AND x.mitglied_id = m.id) $woSql",
            $params
        );
        $this->db->execute(
            "DELETE an FROM anwesenheit an
             JOIN ausrueckungen au ON au.id = an.ausrueckung_id
             JOIN mitglieder m ON m.id = an.mitglied_id
             WHERE an.status = 'keine_antwort' AND an.gemeldet_am IS NULL
               AND (an.grund IS NULL OR an.grund = '')
               AND NOT $gehoertDazu $woSql",
            $params
        );
    }

    private function getEventColor($typ) {
        $colors = [
            'Probe' => '#6c757d',
            'Konzert' => '#0d6efd',
            'Ausrückung' => '#198754',
            'Fest' => '#ffc107',
            'Wertung' => '#dc3545',
            'Sonstiges' => '#6c757d'
        ];
        return $colors[$typ] ?? '#6c757d';
    }
    
    public function syncToGoogleCalendar($id) {
        if (!GOOGLE_CALENDAR_ENABLED) {
            return false;
        }
        
        $event = $this->getById($id);
        if (!$event) {
            return false;
        }
        
        // Hier würde die Google Calendar API Integration erfolgen
        // Beispiel-Code (benötigt google-api-php-client):
        /*
        require_once 'vendor/autoload.php';
        
        $client = new Google_Client();
        $client->setApplicationName('Musikverein Verwaltung');
        $client->setScopes(Google_Service_Calendar::CALENDAR);
        $client->setAuthConfig('credentials.json');
        
        $service = new Google_Service_Calendar($client);
        
        $calendarEvent = new Google_Service_Calendar_Event([
            'summary' => $event['titel'],
            'location' => $event['ort'],
            'description' => $event['beschreibung'],
            'start' => [
                'dateTime' => $event['start_datum'],
                'timeZone' => 'Europe/Vienna',
            ],
            'end' => [
                'dateTime' => $event['ende_datum'] ?? $event['start_datum'],
                'timeZone' => 'Europe/Vienna',
            ],
        ]);
        
        if ($event['google_calendar_id']) {
            // Update existing event
            $calendarEvent = $service->events->update(GOOGLE_CALENDAR_ID, $event['google_calendar_id'], $calendarEvent);
        } else {
            // Create new event
            $calendarEvent = $service->events->insert(GOOGLE_CALENDAR_ID, $calendarEvent);
            
            // Speichere Google Calendar Event ID
            $sql = "UPDATE ausrueckungen SET google_calendar_id = ? WHERE id = ?";
            $this->db->execute($sql, [$calendarEvent->getId(), $id]);
        }
        */
        
        return true;
    }
    
    public function deleteFromGoogleCalendar($id) {
        if (!GOOGLE_CALENDAR_ENABLED) {
            return false;
        }
        
        $event = $this->getById($id);
        if (!$event || !$event['google_calendar_id']) {
            return false;
        }
        
        // Hier würde das Löschen aus Google Calendar erfolgen
        /*
        $service->events->delete(GOOGLE_CALENDAR_ID, $event['google_calendar_id']);
        */
        
        return true;
    }
    
    public function getUpcoming($limit = 5) {
        $params = [];
        $andFormation = '';
        $formFilter = Formation::getFilterCondition(Session::getFormationId());
        if ($formFilter['condition']) {
            $andFormation = ' AND ' . $formFilter['condition'];
            $params = $formFilter['params'];
        }
        $params[] = $limit;
        $sql = "SELECT * FROM ausrueckungen
                WHERE COALESCE(ende_datum, start_datum) >= CURDATE() AND status != 'abgesagt'{$andFormation}
                ORDER BY start_datum
                LIMIT ?";
        return $this->db->fetchAll($sql, $params);
    }
}
