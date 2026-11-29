<?php
// classes/Mitglied.php

class Mitglied {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function getAll($filter = []) {
        $where = [];
        $params = [];
        $joinFormation = '';

        // Formations-Filter: nur Mitglieder dieser Formation anzeigen
        $formationId = Session::getFormationId();
        $registerNameSelect = 'r.name as register_name';
        if ($formationId !== null) {
            $joinFormation = "JOIN mitglied_formationen mf_filter ON mf_filter.mitglied_id = m.id AND mf_filter.formation_id = ?
                              LEFT JOIN register r_form ON mf_filter.register_id = r_form.id";
            $registerNameSelect = 'COALESCE(r_form.name, r.name) as register_name';
            array_unshift($params, $formationId);
        }

        // Mitgliedsart: 'mitglieder' = alle aktuellen Vereinsmitglieder (ohne Ausgetretene und Gäste), 'aktiv' = zählt als aktiv,
        // 'gast' = Gastmusiker (kein Vereinsmitglied),
        // 'ausgetreten' = keine laufende Mitgliedsart, Zahl = genau diese Mitgliedsart, 'alle' bzw. leer = ohne Filter
        $art = (string)($filter['mitgliedsart'] ?? '');
        if ($art === 'mitglieder') {
            $where[] = "m.mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE gast = 0)";
        } elseif ($art === 'aktiv') {
            $where[] = "m.mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE aktiv = 1 AND gast = 0)";
        } elseif ($art === 'gast') {
            $where[] = "m.mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE gast = 1)";
        } elseif ($art === 'ausgetreten') {
            $where[] = "m.mitgliedsart_code IS NULL";
        } elseif (ctype_digit($art)) {
            $where[] = "m.mitgliedsart_code = ?";
            $params[] = (int)$art;
        }

        if (isset($filter['ortsteil']) && $filter['ortsteil'] !== '') {
            $where[] = "m.ortsteil = ?";
            $params[] = (string)$filter['ortsteil'];
        }
        if (!empty($filter['register'])) {
            $where[] = "m.register_id = ?";
            $params[] = $filter['register'];
        }

        if (!empty($filter['search'])) {
            $where[] = "(m.vorname LIKE ? OR m.nachname LIKE ? OR m.mitgliedsnummer LIKE ?)";
            $searchTerm = "%{$filter['search']}%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        $sql = "SELECT m.*, {$registerNameSelect},
                (SELECT COUNT(*) FROM mitglied_instrumente mi WHERE mi.mitglied_id = m.id
                    AND (mi.bis_datum IS NULL OR mi.bis_datum >= CURDATE())) as instrumente_anzahl,
                (SELECT GROUP_CONCAT(DISTINCT it.name ORDER BY mi2.hauptinstrument DESC SEPARATOR ', ')
                 FROM mitglied_instrumente mi2
                 JOIN instrument_typen it ON mi2.instrument_typ_id = it.id
                 WHERE mi2.mitglied_id = m.id
                   AND (mi2.bis_datum IS NULL OR mi2.bis_datum >= CURDATE())) as instrumente_liste
                FROM mitglieder m
                LEFT JOIN register r ON m.register_id = r.id
                {$joinFormation}
                {$whereClause}
                ORDER BY m.nachname, m.vorname";
        
        return $this->db->fetchAll($sql, $params);
    }
    
    public function getById($id) {
        $sql = "SELECT m.*, r.name as register_name, b.benutzername
                FROM mitglieder m 
                LEFT JOIN register r ON m.register_id = r.id
                LEFT JOIN benutzer b ON m.benutzer_id = b.id
                WHERE m.id = ?";
        return $this->db->fetchOne($sql, [$id]);
    }
    
    public function create($data) {
        // Generiere Mitgliedsnummer falls nicht vorhanden
        if (empty($data['mitgliedsnummer'])) {
            $data['mitgliedsnummer'] = $this->generateMitgliedsnummer();
        }
        
        $sql = "INSERT INTO mitglieder (
                    mitgliedsnummer, vorname, nachname, geburtsdatum, geschlecht,
                    strasse, plz, ort, land, telefon, mobil, email,
                    register_id, eintritt_datum, status, notizen
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $params = [
            $data['mitgliedsnummer'],
            $data['vorname'],
            $data['nachname'],
            $data['geburtsdatum'] ?? null,
            $data['geschlecht'] ?? 'd',
            $data['strasse'] ?? null,
            $data['plz'] ?? null,
            $data['ort'] ?? null,
            $data['land'] ?? 'Österreich',
            $data['telefon'] ?? null,
            $data['mobil'] ?? null,
            $data['email'] ?? null,
            $data['register_id'] ?? null,
            $data['eintritt_datum'] ?? date('Y-m-d'),
            $data['status'] ?? 'aktiv',
            $data['notizen'] ?? null
        ];

        $bmv = $this->bmvSpaltenAusDaten($data);
        if ($bmv) {
            $sql = str_replace(') VALUES (', ', ' . implode(', ', array_keys($bmv)) . ') VALUES (', $sql);
            $sql = preg_replace('/VALUES \(([^)]*)\)$/', 'VALUES ($1' . str_repeat(', ?', count($bmv)) . ')', $sql);
            $params = array_merge($params, array_values($bmv));
        }

        $this->db->execute($sql, $params);
        return $this->db->lastInsertId();
    }
    
    /** Speichert das Originalbild im Fotoverzeichnis unter zufälligem Namen und liefert den Dateinamen. */
    public static function fotoSpeichern(string $tmpPfad): string {
        $typ = @getimagesize($tmpPfad)[2] ?? null;
        switch ($typ) {
            case IMAGETYPE_JPEG: $endung = 'jpg';  break;
            case IMAGETYPE_PNG:  $endung = 'png';  break;
            case IMAGETYPE_GIF:  $endung = 'gif';  break;
            case IMAGETYPE_WEBP: $endung = 'webp'; break;
            default:             $endung = null;
        }
        if ($endung === null) {
            throw new RuntimeException('Bildformat nicht unterstützt (JPG, PNG, GIF oder WebP).');
        }
        if (!is_dir(FOTOS_DIR)) {
            mkdir(FOTOS_DIR, 0755, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . $endung;
        if (!copy($tmpPfad, FOTOS_DIR . DIRECTORY_SEPARATOR . $name)) {
            throw new RuntimeException('Das Originalfoto konnte nicht gespeichert werden.');
        }
        return $name;
    }

    /** Entfernt eine gespeicherte Originaldatei (nur Dateiname, kein Pfad). */
    public static function fotoLoeschen(?string $name): void {
        if ($name === null || $name === '') return;
        $pfad = FOTOS_DIR . DIRECTORY_SEPARATOR . basename($name);
        if (is_file($pfad)) {
            unlink($pfad);
        }
    }

    /**
     * BMV-Felder, die im Datensatz enthalten sind, als zusätzliche Spalten (Name => Wert).
     * Spalten, die bereits in der festen Liste von create()/update() stehen (vorname, nachname,
     * geburtsdatum, geschlecht, strasse, plz, ort, telefon, mobil, email), werden hier bewusst
     * ausgeschlossen, sonst würde die Spalte doppelt in der SQL-Anweisung landen.
     */
    private function bmvSpaltenAusDaten(array $data): array {
        $bereitsVorhanden = ['vorname', 'nachname', 'geburtsdatum', 'geschlecht', 'strasse', 'plz', 'ort',
            'telefon', 'mobil', 'email'];
        $spalten = [];
        foreach (array_merge(BmvMitgliederSync::aenderbareSpalten(), ['bmv_nicht_uebertragen', 'foto', 'bmv_id', 'bmv_abgeglichen_am', 'ortsteil']) as $spalte) {
            if (in_array($spalte, $bereitsVorhanden, true)) continue;
            if (array_key_exists($spalte, $data)) {
                $spalten[$spalte] = $data[$spalte] === '' ? null : $data[$spalte];
            }
        }
        return $spalten;
    }

    public function update($id, $data) {
        $sql = "UPDATE mitglieder SET
                vorname = ?, nachname = ?, geburtsdatum = ?, geschlecht = ?,
                strasse = ?, plz = ?, ort = ?, land = ?, telefon = ?, mobil = ?, email = ?,
                register_id = ?, notizen = ?
                WHERE id = ?";
        // Der frühere Status wird nicht mehr gepflegt – maßgeblich ist die Mitgliedsart (siehe Mitgliedsart)

        $params = [
            $data['vorname'],
            $data['nachname'],
            $data['geburtsdatum'] ?? null,
            $data['geschlecht'] ?? 'd',
            $data['strasse'] ?? null,
            $data['plz'] ?? null,
            $data['ort'] ?? null,
            $data['land'] ?? 'Österreich',
            $data['telefon'] ?? null,
            $data['mobil'] ?? null,
            $data['email'] ?? null,
            $data['register_id'] ?? null,
            $data['notizen'] ?? null,
            $id
        ];

        $bmv = $this->bmvSpaltenAusDaten($data);
        if ($bmv) {
            $sql = str_replace(' WHERE id = ?', ', ' . implode(', ', array_map(fn($s) => "$s = ?", array_keys($bmv))) . ' WHERE id = ?', $sql);
            array_splice($params, -1, 0, array_values($bmv));
        }

        return $this->db->execute($sql, $params);
    }
    
    public function delete($id) {
        $sql = "DELETE FROM mitglieder WHERE id = ?";
        return $this->db->execute($sql, [$id]);
    }
    
    public function getInstrumente($mitgliedId, $formationId = null) {
        $params = [$mitgliedId];
        $whereFormation = '';
        if ($formationId !== null) {
            $whereFormation = "AND (mi.formation_id = ? OR mi.formation_id IS NULL)";
            $params[] = $formationId;
        }
        $sql = "SELECT mi.*, it.name as instrument_name, r.name as register_name,
                       f.name as formation_name, f.farbe as formation_farbe, f.kuerzel as formation_kuerzel
                FROM mitglied_instrumente mi
                JOIN instrument_typen it ON mi.instrument_typ_id = it.id
                LEFT JOIN register r ON it.register_id = r.id
                LEFT JOIN formationen f ON mi.formation_id = f.id
                WHERE mi.mitglied_id = ? {$whereFormation}
                ORDER BY mi.hauptinstrument DESC, it.name";
        return $this->db->fetchAll($sql, $params);
    }

    public function addInstrument($mitgliedId, $instrumentTypId, $hauptinstrument = false, $seitDatum = null, $formationId = null) {
        if (empty($seitDatum)) {
            $seitDatum = date('Y-m-d');
        }
        $sql = "INSERT INTO mitglied_instrumente (mitglied_id, instrument_typ_id, hauptinstrument, seit_datum, formation_id)
                VALUES (?, ?, ?, ?, ?)";
        return $this->db->execute($sql, [$mitgliedId, $instrumentTypId, $hauptinstrument, $seitDatum, $formationId ?: null]);
    }
    
    public function removeInstrument($id) {
        $sql = "DELETE FROM mitglied_instrumente WHERE id = ?";
        return $this->db->execute($sql, [$id]);
    }
    
    public function getStatistik() {
        $stats = [];
        $formationId = Session::getFormationId();

        // JOIN-Snippet für optionalen Formationsfilter
        $joinF  = $formationId ? "JOIN mitglied_formationen mf_s ON mf_s.mitglied_id = m.id AND mf_s.formation_id = {$formationId}" : '';
        $joinF2 = $formationId ? "JOIN mitglied_formationen mf_s ON mf_s.mitglied_id = m.id AND mf_s.formation_id = {$formationId}" : '';

        // Gesamtanzahl
        $aktiv = "m.mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE aktiv = 1 AND gast = 0)"; // aktive Vereinsmitglieder, ohne Gäste
        $sql = "SELECT COUNT(*) as total FROM mitglieder m {$joinF} WHERE {$aktiv}";
        $result = $this->db->fetchOne($sql);
        $stats['total'] = $result['total'];

        // Nach Register
        if ($formationId) {
            $sql = "SELECT r.name, COUNT(mf_s.mitglied_id) as anzahl
                    FROM register r
                    LEFT JOIN mitglieder m ON r.id = m.register_id AND {$aktiv}
                    LEFT JOIN mitglied_formationen mf_s ON mf_s.mitglied_id = m.id AND mf_s.formation_id = {$formationId}
                    GROUP BY r.id, r.name
                    ORDER BY r.sortierung";
        } else {
            $sql = "SELECT r.name, COUNT(m.id) as anzahl
                    FROM register r
                    LEFT JOIN mitglieder m ON r.id = m.register_id AND {$aktiv}
                    GROUP BY r.id, r.name
                    ORDER BY r.sortierung";
        }
        $stats['register'] = $this->db->fetchAll($sql);

        // Nach Mitgliedsart (ohne ausgetretene)
        $sql = "SELECT m.mitgliedsart_code AS code, COUNT(*) as anzahl
                FROM mitglieder m {$joinF2}
                WHERE m.mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE gast = 0)
                GROUP BY m.mitgliedsart_code";
        $stats['mitgliedsart'] = [];
        foreach ($this->db->fetchAll($sql) as $r) {
            $stats['mitgliedsart'][] = ['name' => Mitgliedsart::name((int)$r['code']), 'anzahl' => (int)$r['anzahl'],
                'farbe' => Mitgliedsart::alle()[(int)$r['code']]['farbe'] ?? 'secondary'];
        }

        // Durchschnittsalter
        $sql = "SELECT AVG(YEAR(CURDATE()) - YEAR(m.geburtsdatum)) as durchschnittsalter
                FROM mitglieder m {$joinF}
                WHERE {$aktiv} AND m.geburtsdatum IS NOT NULL";
        $result = $this->db->fetchOne($sql);
        $stats['durchschnittsalter'] = round($result['durchschnittsalter'] ?? 0);

        return $stats;
    }
    
    private function generateMitgliedsnummer() {
        $sql = "SELECT MAX(CAST(SUBSTRING(mitgliedsnummer, 3) AS UNSIGNED)) as max_nr 
                FROM mitglieder 
                WHERE mitgliedsnummer REGEXP '^MV[0-9]+$'";
        $result = $this->db->fetchOne($sql);
        $nextNr = ($result['max_nr'] ?? 0) + 1;
        return 'MV' . str_pad($nextNr, 4, '0', STR_PAD_LEFT);
    }
}
