<?php
// classes/Ausrueckung.php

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
                treffpunkt_zeit, uniform, notizen, adresse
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
                'adresse' => $ausrueckung['adresse'],
                'treffpunkt' => $ausrueckung['treffpunkt'],
                'treffpunkt_zeit' => $ausrueckung['treffpunkt_zeit'],
                'uniform' => (bool)$ausrueckung['uniform'],
                'notizen' => $ausrueckung['notizen'],
                'status' => $ausrueckung['status']
            ];
            
            $events[] = $event;
        }
        
        return $events;
    }
    
    /** Leere Formularwerte (z. B. offenes Ende) als NULL speichern */
    private static function leerZuNull($wert) {
        return ($wert === null || trim((string)$wert) === '') ? null : $wert;
    }

    public function create($data) {
        $formationId = $data['formation_id'] ?? Session::getFormationId();

        $sql = "INSERT INTO ausrueckungen (
                    formation_id, titel, beschreibung, typ, start_datum, ende_datum, ganztaegig,
                    ort, adresse, treffpunkt, treffpunkt_zeit, uniform, notizen,
                    status, erstellt_von
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $params = [
            $formationId,
            $data['titel'],
            $data['beschreibung'] ?? null,
            $data['typ'],
            $data['start_datum'],
            self::leerZuNull($data['ende_datum'] ?? null),
            $data['ganztaegig'] ?? 0,
            $data['ort'] ?? null,
            $data['adresse'] ?? null,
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

        if (GOOGLE_CALENDAR_ENABLED && !empty($data['google_sync'])) {
            $this->syncToGoogleCalendar($id);
        }

        $this->addAllActiveMembers($id, $formationId);

        return $id;
    }
    
    public function update($id, $data) {
        $sql = "UPDATE ausrueckungen SET
                formation_id = ?, titel = ?, beschreibung = ?, typ = ?, start_datum = ?, ende_datum = ?, ganztaegig = ?,
                ort = ?, adresse = ?, treffpunkt = ?, treffpunkt_zeit = ?, uniform = ?, notizen = ?,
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
            $data['adresse'] ?? null,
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
        
        // Google Calendar Event aktualisieren
        if (GOOGLE_CALENDAR_ENABLED && !empty($data['google_sync'])) {
            $this->syncToGoogleCalendar($id);
        }
        
        return $result;
    }
    
    public function delete($id) {
        // Google Calendar Event löschen
        if (GOOGLE_CALENDAR_ENABLED) {
            $this->deleteFromGoogleCalendar($id);
        }
        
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

    public function setAnwesenheit($ausrueckungId, $mitgliedId, $status, $grund = null) {
        // Prüfen ob bereits ein Eintrag existiert
        $existing = $this->db->fetchOne(
            "SELECT id FROM anwesenheit WHERE ausrueckung_id = ? AND mitglied_id = ?",
            [$ausrueckungId, $mitgliedId]
        );

        if ($existing) {
            // Update des bestehenden Eintrags
            $sql = "UPDATE anwesenheit SET status = ?, grund = ?, gemeldet_am = NOW()
                    WHERE ausrueckung_id = ? AND mitglied_id = ?";
            return $this->db->execute($sql, [$status, $grund, $ausrueckungId, $mitgliedId]);
        } else {
            // Neuen Eintrag erstellen
            $sql = "INSERT INTO anwesenheit (ausrueckung_id, mitglied_id, status, grund, gemeldet_am)
                    VALUES (?, ?, ?, ?, NOW())";
            return $this->db->execute($sql, [$ausrueckungId, $mitgliedId, $status, $grund]);
        }
    }
    
    public function getNoten($ausrueckungId) {
        $sql = "SELECT an.*, n.titel, n.komponist, n.schwierigkeitsgrad
                FROM ausrueckung_noten an
                JOIN noten n ON an.noten_id = n.id
                WHERE an.ausrueckung_id = ?
                ORDER BY an.reihenfolge";
        return $this->db->fetchAll($sql, [$ausrueckungId]);
    }
    
    public function addNote($ausrueckungId, $notenId, $reihenfolge = 0) {
        $sql = "INSERT INTO ausrueckung_noten (ausrueckung_id, noten_id, reihenfolge)
                VALUES (?, ?, ?)";
        return $this->db->execute($sql, [$ausrueckungId, $notenId, $reihenfolge]);
    }
    
    public function removeNote($id) {
        $sql = "DELETE FROM ausrueckung_noten WHERE id = ?";
        return $this->db->execute($sql, [$id]);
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
        $woSql = $wo ? ' AND ' . implode(' AND ', $wo) : '';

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
