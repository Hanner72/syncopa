<?php
// classes/HomepageImport.php
// Übernahme einer bisherigen Homepage der Bauart „mvp“ (eigene PHP-Seite mit SQLite-Datenbank data/.ht.sqlite und
// Ordner uploads/) in das Homepage-Modul: Einstellungen, Logo, Seiten, Galerien mit Bildern, Chronik, Videos,
// Aufnahmen und die öffentlichen Termine. Die alte Homepage wird nur gelesen; Dateien werden kopiert, nicht verschoben.
// Mehrfaches Ausführen legt nichts doppelt an (Galerien nach Adresse, Termine nach Datum und Titel, übrige nach Inhalt).

class HomepageImport {

    private PDO $alt;
    private string $ordner;
    private array $kopiert = [];

    public function __construct(string $ordner) {
        $ordner = rtrim($ordner, '/');
        $datei = $ordner . '/data/.ht.sqlite';
        if (!is_file($datei) || !is_readable($datei)) throw new RuntimeException('Dort liegt keine bisherige Homepage (data/.ht.sqlite fehlt).');
        $this->ordner = $ordner;
        $this->alt = new PDO('sqlite:' . $datei, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
        foreach (['settings', 'pages', 'events', 'galleries', 'gallery_images'] as $t) {
            if (!$this->alt->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='$t'")->fetchColumn()) {
                throw new RuntimeException("Die Datenbank der bisherigen Homepage hat keine Tabelle „{$t}“.");
            }
        }
    }

    private function alle(string $sql): array {
        return $this->alt->query($sql)->fetchAll();
    }

    private function hat(string $tabelle): bool {
        return (bool)$this->alt->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name=" . $this->alt->quote($tabelle))->fetchColumn();
    }

    // ------------------------------------------------------------------------------------------------
    // Vorschau
    // ------------------------------------------------------------------------------------------------

    /** Was übernommen würde: Anzahlen und die Termin-Zuordnung (nichts wird geschrieben) */
    public function vorschau(): array {
        $db = Database::getInstance();
        $galerien = $this->alle("SELECT slug FROM galleries");
        $vorhandeneGalerien = array_flip(array_column($db->fetchAll("SELECT slug FROM hp_galerien"), 'slug'));
        $termine = $this->termine();
        $groesse = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->ordner . '/uploads', FilesystemIterator::SKIP_DOTS)) as $f) $groesse += $f->getSize();
        return [
            'galerien'       => count($galerien),
            'galerien_neu'   => count(array_filter($galerien, fn($g) => !isset($vorhandeneGalerien[$g['slug']]))),
            'bilder'         => (int)$this->alt->query("SELECT COUNT(*) FROM gallery_images")->fetchColumn(),
            'chronik'        => $this->hat('chronicle') ? (int)$this->alt->query("SELECT COUNT(*) FROM chronicle")->fetchColumn() : 0,
            'videos'         => $this->hat('videos') ? (int)$this->alt->query("SELECT COUNT(*) FROM videos")->fetchColumn() : 0,
            'aufnahmen'      => $this->hat('recordings') ? (int)$this->alt->query("SELECT COUNT(*) FROM recordings")->fetchColumn() : 0,
            'seiten'         => (int)$this->alt->query("SELECT COUNT(*) FROM pages")->fetchColumn(),
            'register'       => $this->hat('registers') ? (int)$this->alt->query("SELECT COUNT(*) FROM registers")->fetchColumn() : 0,
            'musiker_fotos'  => $this->hat('members') ? count($this->musikerZuordnung(true)) : 0,
            'funktionen'     => $this->hat('board_functions') ? $this->funktionenZuordnung() : ['gefunden' => [], 'fehlt' => []],
            'termine'        => $termine,
            'termine_intern' => (int)$this->alt->query("SELECT COUNT(*) FROM events WHERE public = 0")->fetchColumn(),
            'megabyte'       => (int)round($groesse / 1048576),
        ];
    }

    /** Öffentliche Termine mit Zuordnung zu vorhandenen Syncopa-Terminen (gleicher Tag, ähnlicher Titel) */
    public function termine(): array {
        $db = Database::getInstance();
        $syncopa = [];
        foreach ($db->fetchAll("SELECT 'a' AS art, id, titel, DATE(start_datum) AS tag, homepage FROM ausrueckungen
                                UNION ALL SELECT 'k', id, titel, DATE(start_datum), homepage FROM kalender_termine") as $s) {
            $syncopa[$s['tag']][] = $s;
        }
        $liste = [];
        foreach ($this->alle("SELECT * FROM events WHERE public = 1 ORDER BY starts_at") as $e) {
            $tag = substr($e['starts_at'], 0, 10);
            $treffer = null;
            foreach ($syncopa[$tag] ?? [] as $s) {
                if (self::aehnlich($s['titel'], $e['title'])) { $treffer = $s; break; }
            }
            $liste[] = ['alt' => $e, 'treffer' => $treffer, 'ziel' => self::zielFuer($e), 'kuenftig' => $tag >= date('Y-m-d')];
        }
        return $liste;
    }

    /** Titel ähnlich? (gleich, enthalten oder ≥ 70 % gleich, ohne Groß/Klein und Satzzeichen) */
    public static function aehnlich(string $a, string $b): bool {
        $n = fn($s) => preg_replace('/[^a-z0-9äöüß]+/u', '', mb_strtolower($s));
        $a = $n($a); $b = $n($b);
        if ($a === '' || $b === '') return false;
        if ($a === $b || str_contains($a, $b) || str_contains($b, $a)) return true;
        similar_text($a, $b, $prozent);
        return $prozent >= 70;
    }

    /** Wohin ein Termin kommt: Kalender-Termin (Infos) oder Ausrückung mit Typ nach dem Titel */
    public static function zielFuer(array $e): array {
        if (mb_strtolower(trim((string)$e['category'])) === 'infos') return ['tabelle' => 'kalender_termine', 'typ' => 'Termin'];
        $t = mb_strtolower($e['title'] . ' ' . $e['category']);
        $typ = match (true) {
            str_contains($t, 'wertung') => 'Wertung',
            str_contains($t, 'probe') => 'Probe',
            str_contains($t, 'konzert') => 'Konzert',
            (bool)preg_match('/fest|kirtag|frühschoppen|fruehschoppen|ball\b|zeltfest|musikerheuriger|heuriger/u', $t) => 'Fest',
            default => 'Ausrückung',
        };
        return ['tabelle' => 'ausrueckungen', 'typ' => $typ];
    }

    // ------------------------------------------------------------------------------------------------
    // Übernehmen
    // ------------------------------------------------------------------------------------------------

    /**
     * Übernimmt alles. $teile: welche Bereiche (einstellungen, seiten, galerien, chronik, videos, aufnahmen, termine).
     * Die Datenbank-Änderungen laufen in einer Transaktion; bei einem Fehler werden auch die kopierten Dateien entfernt.
     */
    public function ausfuehren(array $teile): array {
        @set_time_limit(0);
        $db = Database::getInstance();
        $e = ['einstellungen' => 0, 'seiten' => 0, 'galerien' => 0, 'bilder' => 0, 'chronik' => 0, 'videos' => 0, 'aufnahmen' => 0,
              'termine_neu' => 0, 'termine_zugeordnet' => 0, 'register' => 0, 'musiker_fotos' => 0, 'funktionen' => 0, 'dateien' => 0, 'fehlende_dateien' => []];
        $db->beginTransaction();
        try {
            if (in_array('einstellungen', $teile, true)) $this->einstellungen($e);
            if (in_array('seiten', $teile, true)) $this->seiten($e);
            if (in_array('galerien', $teile, true)) $this->galerien($e);
            if (in_array('chronik', $teile, true) && $this->hat('chronicle')) $this->chronik($e);
            if (in_array('videos', $teile, true) && $this->hat('videos')) $this->videos($e);
            if (in_array('aufnahmen', $teile, true) && $this->hat('recordings')) $this->aufnahmen($e);
            if (in_array('termine', $teile, true)) $this->termineUebernehmen($e);
            if (in_array('musiker', $teile, true) && $this->hat('registers')) $this->musiker($e);
            $db->commit();
        } catch (\Throwable $ex) {
            $db->rollback();
            foreach ($this->kopiert as $pfad) @unlink(UPLOAD_DIR . '/' . $pfad);
            throw $ex;
        }
        $e['dateien'] = count($this->kopiert);
        return $e;
    }

    /** Datei aus uploads/ der alten Homepage nach uploads/homepage/… kopieren. Liefert den neuen Pfad (oder null). */
    private function datei(?string $alt, ?string $neu = null, array &$e = []): ?string {
        if (!$alt || str_contains($alt, '..')) return null;
        $quelle = $this->ordner . '/uploads/' . ltrim($alt, '/');
        $ziel = Homepage::ORDNER . '/' . ltrim($neu ?? $alt, '/');
        if (!is_file($quelle)) { $e['fehlende_dateien'][] = $alt; return null; }
        if (is_file(UPLOAD_DIR . '/' . $ziel)) return $ziel; // schon übernommen
        Homepage::ordner(dirname(substr($ziel, strlen(Homepage::ORDNER) + 1)));
        if (!@copy($quelle, UPLOAD_DIR . '/' . $ziel)) throw new RuntimeException("Datei $alt konnte nicht kopiert werden.");
        @chmod(UPLOAD_DIR . '/' . $ziel, 0664);
        $this->kopiert[] = $ziel;
        return $ziel;
    }

    /** Pfade in HTML: „uploads/…“ → „uploads/homepage/…“ (Dateien werden dabei mitkopiert) */
    private function html(?string $html, array &$e): string {
        $html = (string)$html;
        $html = preg_replace_callback('#(\s(?:src|href)=["\'])(?:/[^"\']*?)?uploads/([^"\']+)#i', function ($m) use (&$e) {
            if (str_starts_with($m[2], Homepage::ORDNER . '/')) return $m[0];
            $neu = $this->datei(rawurldecode($m[2]), null, $e);
            return $m[1] . 'uploads/' . ($neu ?? Homepage::ORDNER . '/' . $m[2]);
        }, $html);
        // Aufbau unverändert lassen (gleiches Aussehen wie bisher) – nur Gefährliches herausfiltern
        return trim(HomepageHtml::filtern($html));
    }

    private function einstellungen(array &$e): void {
        $s = array_column($this->alle("SELECT key, value FROM settings"), 'value', 'key');
        $werte = [];
        foreach (['tagline' => 'hp_leitspruch', 'address' => 'hp_adresse', 'email' => 'hp_email', 'phone' => 'hp_telefon',
                  'facebook' => 'hp_facebook', 'instagram' => 'hp_instagram', 'radio_streams' => 'hp_radio'] as $alt => $neu) {
            if (trim((string)($s[$alt] ?? '')) !== '') $werte[$neu] = trim($s[$alt]);
        }
        if (!empty($s['logo']) && ($logo = $this->datei($s['logo'], null, $e))) {
            $werte['hp_logo'] = $logo;
            if ($v = Farben::ausLogo(UPLOAD_DIR . '/' . $logo)) {
                $werte['hp_farbe_haupt'] = $v[0];
                $werte['hp_farbe_akzent'] = $v[1] ?? $v[0];
            }
        }
        Homepage::speichern($werte);
        $e['einstellungen'] = count($werte);
    }

    private function seiten(array &$e): void {
        $db = Database::getInstance();
        foreach ($this->alle("SELECT * FROM pages") as $p) {
            $werte = [$p['title'], $this->html($p['body'], $e), $this->datei($p['image'], null, $e), $p['updated_at'] ?: date('Y-m-d H:i:s')];
            if ($db->fetchOne("SELECT id FROM hp_seiten WHERE slug = ?", [$p['slug']])) {
                $db->execute("UPDATE hp_seiten SET titel = ?, inhalt = ?, bild = ?, aktualisiert_am = ? WHERE slug = ?", [...$werte, $p['slug']]);
            } else {
                $db->execute("INSERT INTO hp_seiten (titel, inhalt, bild, aktualisiert_am, slug, sortierung) VALUES (?, ?, ?, ?, ?, 50)", [...$werte, $p['slug']]);
            }
            $e['seiten']++;
        }
    }

    private function galerien(array &$e): void {
        $db = Database::getInstance();
        foreach ($this->alle("SELECT * FROM galleries ORDER BY id") as $g) {
            if ($db->fetchOne("SELECT id FROM hp_galerien WHERE slug = ?", [$g['slug']])) continue; // schon übernommen
            $db->execute("INSERT INTO hp_galerien (slug, titel, jahr, datum, beschreibung, veroeffentlicht, sortierung, erstellt_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$g['slug'], $g['title'], $g['year'] ?: null, $g['event_date'] ?: null, $this->html($g['description'], $e),
                 (int)$g['published'], (int)$g['sort'], self::lokal($g['created_at'])]);
            $neueId = (int)$db->lastInsertId();
            $zuordnung = [];
            $stmt = $this->alt->prepare("SELECT * FROM gallery_images WHERE gallery_id = ? ORDER BY sort, id");
            $stmt->execute([$g['id']]);
            foreach ($stmt->fetchAll() as $b) {
                $umbenennen = fn($pfad) => preg_replace('#^galerien/\d+/#', 'galerien/' . $neueId . '/', (string)$pfad);
                $datei = $this->datei($b['file'], $umbenennen($b['file']), $e);
                if (!$datei) continue;
                $vorschau = $this->datei($b['thumb'], $umbenennen($b['thumb']), $e) ?? $datei;
                $db->execute("INSERT INTO hp_galerie_bilder (galerie_id, datei, vorschau, breite, hoehe, beschriftung, sortierung, fokus_x, fokus_y, fokus_quelle) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$neueId, $datei, $vorschau, $b['width'] ?: null, $b['height'] ?: null, trim((string)$b['caption']) ?: null, (int)$b['sort'],
                     $b['focus_x'] ?? null, $b['focus_y'] ?? null, $b['focus_source'] ?? null]);
                $zuordnung[(int)$b['id']] = (int)$db->lastInsertId();
                $e['bilder']++;
            }
            if (!empty($g['cover_image_id']) && isset($zuordnung[(int)$g['cover_image_id']])) {
                $db->execute("UPDATE hp_galerien SET titelbild_id = ? WHERE id = ?", [$zuordnung[(int)$g['cover_image_id']], $neueId]);
            }
            $e['galerien']++;
        }
    }

    private function chronik(array &$e): void {
        $db = Database::getInstance();
        foreach ($this->alle("SELECT * FROM chronicle ORDER BY year, id") as $c) {
            $inhalt = $this->html($c['body'], $e);
            if ($db->fetchOne("SELECT id FROM hp_chronik WHERE jahr = ? AND inhalt = ?", [$c['year'], $inhalt])) continue;
            $db->execute("INSERT INTO hp_chronik (jahr, inhalt, bild, sortierung) VALUES (?, ?, ?, 0)", [$c['year'], $inhalt, $this->datei($c['image'], null, $e)]);
            $e['chronik']++;
        }
    }

    private function videos(array &$e): void {
        $db = Database::getInstance();
        foreach ($this->alle("SELECT * FROM videos ORDER BY id") as $v) {
            if ($db->fetchOne("SELECT id FROM hp_videos WHERE youtube_id = ?", [$v['youtube_id']])) continue;
            $db->execute("INSERT INTO hp_videos (titel, youtube_id, beschreibung, sortierung, erstellt_am) VALUES (?, ?, ?, ?, ?)",
                [$v['title'], $v['youtube_id'], trim((string)$v['description']) ?: null, (int)$v['sort'], self::lokal($v['created_at'])]);
            $e['videos']++;
        }
    }

    private function aufnahmen(array &$e): void {
        $db = Database::getInstance();
        foreach ($this->alle("SELECT * FROM recordings ORDER BY id") as $r) {
            $datei = $this->datei($r['file'], null, $e);
            if (!$datei || $db->fetchOne("SELECT id FROM hp_aufnahmen WHERE datei = ?", [$datei])) continue;
            $db->execute("INSERT INTO hp_aufnahmen (titel, album, datei, sortierung) VALUES (?, ?, ?, ?)",
                [$r['title'], trim((string)$r['album']) ?: null, $datei, (int)$r['sort']]);
            $e['aufnahmen']++;
        }
    }

    private function termineUebernehmen(array &$e): void {
        $db = Database::getInstance();
        $ausrueckung = new Ausrueckung();
        foreach ($this->termine() as $t) {
            $alt = $t['alt'];
            if ($t['treffer']) {
                $tabelle = $t['treffer']['art'] === 'a' ? 'ausrueckungen' : 'kalender_termine';
                $db->execute("UPDATE `$tabelle` SET homepage = 1 WHERE id = ?", [$t['treffer']['id']]);
                $e['termine_zugeordnet']++;
                continue;
            }
            $ende = $alt['ends_at'] && $alt['ends_at'] > $alt['starts_at'] ? $alt['ends_at'] . ':00' : null;
            $text = self::text((string)$alt['description']);
            if ($t['ziel']['tabelle'] === 'kalender_termine') {
                $db->execute("INSERT INTO kalender_termine (titel, beschreibung, typ, start_datum, ende_datum, ganztaegig, ort, homepage, erstellt_am)
                              VALUES (?, ?, 'Termin', ?, ?, ?, ?, 1, ?)",
                    [$alt['title'], $text ?: null, $alt['starts_at'] . ':00', $ende, (int)$alt['all_day'], $alt['location'] ?: null, self::lokal($alt['created_at'])]);
            } elseif ($t['kuenftig']) {
                // Kommende Termine wie in Syncopa angelegt – mit Anmeldeliste
                $ausrueckung->create(['formation_id' => null, 'titel' => $alt['title'], 'beschreibung' => $text ?: null, 'typ' => $t['ziel']['typ'],
                    'start_datum' => $alt['starts_at'] . ':00', 'ende_datum' => $ende, 'ganztaegig' => (int)$alt['all_day'],
                    'ort' => $alt['location'] ?: null, 'treffpunkt' => $alt['meeting_point'] ?: null, 'status' => 'geplant',
                    'notizen' => 'Von der bisherigen Homepage übernommen.', 'homepage' => 1]);
            } else {
                // Vergangene Termine nur für das Archiv der Homepage – ohne Anmeldeliste
                $db->execute("INSERT INTO ausrueckungen (formation_id, titel, beschreibung, typ, start_datum, ende_datum, ganztaegig, ort, treffpunkt,
                                                         uniform, notizen, status, homepage, erstellt_am)
                              VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'Von der bisherigen Homepage übernommen.', 'bestaetigt', 1, ?)",
                    [$alt['title'], $text ?: null, $t['ziel']['typ'], $alt['starts_at'] . ':00', $ende, (int)$alt['all_day'],
                     $alt['location'] ?: null, $alt['meeting_point'] ?: null, self::lokal($alt['created_at'])]);
            }
            $e['termine_neu']++;
        }
    }

    // ------------------------------------------------------------------------------------------------
    // Musiker-Seite
    // ------------------------------------------------------------------------------------------------

    private static function namensschluessel(string $vorname, string $nachname): string {
        return preg_replace('/[^a-zäöüß]/u', '', mb_strtolower(trim($vorname) . trim($nachname)));
    }

    /**
     * Musiker der alten Homepage den Syncopa-Mitgliedern zuordnen (gleicher Vor- und Nachname).
     * Liefert [mitglied_id => ['foto' => Pfad|null, 'sort' => Reihenfolge]]; $nurFotos: nur die mit Foto.
     */
    public function musikerZuordnung(bool $nurFotos = false): array {
        $syncopa = [];
        $nachNachname = [];
        foreach (Database::getInstance()->fetchAll("SELECT id, vorname, nachname FROM mitglieder") as $m) {
            $syncopa[self::namensschluessel($m['vorname'], $m['nachname'])][] = (int)$m['id'];
            $nachNachname[self::namensschluessel('', $m['nachname'])][] = ['id' => (int)$m['id'], 'vorname' => self::namensschluessel($m['vorname'], '')];
        }
        $z = [];
        $sql = "SELECT m.first_name, m.last_name, m.photo, COALESCE((SELECT MIN(sort) FROM member_registers WHERE member_id = m.id), m.sort) AS s
                FROM members m WHERE m.active = 1";
        foreach ($this->alle($sql) as $m) {
            $ids = $syncopa[self::namensschluessel($m['first_name'], $m['last_name'])] ?? [];
            if (!$ids) {
                // Schreibweise des Vornamens weicht ab („Günter“/„Günther“, „Leonie“/„Leonie Helene“): gleicher Nachname,
                // Vorname sehr ähnlich bzw. enthalten – nur wenn genau ein Mitglied passt
                $vn = self::namensschluessel($m['first_name'], '');
                $ids = array_column(array_filter($nachNachname[self::namensschluessel('', $m['last_name'])] ?? [], function ($k) use ($vn) {
                    if ($vn === '' || $k['vorname'] === '') return false;
                    if (str_starts_with($k['vorname'], $vn) || str_starts_with($vn, $k['vorname'])) return true;
                    similar_text($vn, $k['vorname'], $prozent);
                    return $prozent >= 80;
                }), 'id');
            }
            if (count($ids) !== 1) continue; // nicht eindeutig: lieber nichts zuordnen
            if ($nurFotos && empty($m['photo'])) continue;
            $z[$ids[0]] = ['foto' => $m['photo'] ?: null, 'sort' => (int)$m['s']];
        }
        return $z;
    }

    /** Funktionen der alten Homepage → BMV-Funktionsnummern (nach Namen). ['gefunden' => [Nummern in Reihenfolge], 'fehlt' => [Namen]] */
    public function funktionenZuordnung(): array {
        $bmv = [];
        foreach (HomepageMusiker::funktionsnamen() as $code => $name) $bmv[(int)$code] = $name;
        $n = fn($s) => preg_replace('/[^a-zäöüß]/u', '', mb_strtolower(str_replace(['Stellvertreter', 'Stellv.'], 'Stv.', $s)));
        $gefunden = []; $fehlt = [];
        foreach ($this->alle("SELECT name FROM board_functions ORDER BY sort, id") as $f) {
            $ziel = null;
            foreach ($bmv as $code => $name) if ($n($name) === $n($f['name'])) { $ziel = $code; break; }
            if ($ziel === null) {
                // „Kassier“ ↔ „Kassier/Finanzreferent“, „Jugendwart“ ↔ „Jugendreferent“: gleicher Anfang, gleiche Stv.-Angabe
                $stv = str_contains($n($f['name']), 'stv');
                $kern = mb_substr(preg_replace('/stv$/u', '', $n($f['name'])), 0, 5);
                foreach ($bmv as $code => $name) {
                    if (str_starts_with($n($name), $kern) && str_contains($n($name), 'stv') === $stv) { $ziel = $code; break; }
                }
            }
            if ($ziel !== null && !in_array($ziel, $gefunden, true)) $gefunden[] = $ziel; elseif ($ziel === null) $fehlt[] = $f['name'];
        }
        return ['gefunden' => $gefunden, 'fehlt' => $fehlt];
    }

    /**
     * Instrumente je bisherigem Register aus den tatsächlichen Mitgliedern: Jedes Instrument kommt in das Register,
     * in dem die meisten seiner Spieler (gleichnamige Syncopa-Mitglieder) bisher standen. [register_id => [instrument_typ_id]]
     */
    public function registerInstrumente(): array {
        if (!$this->hat('member_registers')) return [];
        $syncopa = [];
        foreach (Database::getInstance()->fetchAll("SELECT id, vorname, nachname FROM mitglieder") as $m) {
            $syncopa[self::namensschluessel($m['vorname'], $m['nachname'])][] = (int)$m['id'];
        }
        $instrumente = [];
        foreach (Database::getInstance()->fetchAll("SELECT DISTINCT mitglied_id, instrument_typ_id FROM mitglied_instrumente WHERE instrument_typ_id IS NOT NULL") as $r) {
            $instrumente[(int)$r['mitglied_id']][] = (int)$r['instrument_typ_id'];
        }
        $stimmen = []; // instrument => [register => Anzahl]
        foreach ($this->alle("SELECT m.first_name, m.last_name, mr.register_id FROM members m JOIN member_registers mr ON mr.member_id = m.id WHERE m.active = 1") as $m) {
            $ids = $syncopa[self::namensschluessel($m['first_name'], $m['last_name'])] ?? [];
            if (count($ids) !== 1) continue;
            foreach ($instrumente[$ids[0]] ?? [] as $t) $stimmen[$t][(int)$m['register_id']] = ($stimmen[$t][(int)$m['register_id']] ?? 0) + 1;
        }
        // Passt der Name des Instruments zu Registern, entscheidet nur unter diesen die Mehrheit; sonst unter allen
        $nachName = [];
        foreach ($this->alle("SELECT id, name FROM registers") as $r) {
            foreach (HomepageMusiker::passendZuName($r['name'])['instrumente'] as $t) $nachName[$t][] = (int)$r['id'];
        }
        $ergebnis = [];
        foreach ($stimmen as $t => $register) {
            if (!empty($nachName[$t])) {
                $register = array_intersect_key($register, array_flip($nachName[$t])) ?: [$nachName[$t][0] => 0];
            }
            arsort($register);
            $ergebnis[(int)array_key_first($register)][] = $t;
        }
        return $ergebnis;
    }

    private function musiker(array &$e): void {
        $db = Database::getInstance();
        $ausDaten = $this->registerInstrumente();
        $vergeben = array_merge([], ...array_values($ausDaten));
        foreach ($this->alle("SELECT * FROM registers ORDER BY sort, id") as $r) {
            if ($db->fetchOne("SELECT id FROM hp_register WHERE name = ?", [$r['name']])) continue;
            $bild = $this->datei($r['image'], null, $e);
            $db->execute("INSERT INTO hp_register (name, bild, sortierung) VALUES (?, ?, ?)", [$r['name'], $bild, ((int)$r['sort'] + 1) * 10]);
            $id = (int)$db->lastInsertId();
            // Instrumente aus den Daten; dazu nach dem Namen passende, die noch kein Register haben (z. B. ohne Spieler)
            $passt = HomepageMusiker::passendZuName($r['name']);
            $instr = array_values(array_unique(array_merge($ausDaten[(int)$r['id']] ?? [], array_diff($passt['instrumente'], $vergeben))));
            HomepageMusiker::inhaltSpeichern($id, $instr, $passt['funktionen']);
            $e['register']++;
        }
        if ($this->hat('board_functions') && Homepage::wert('hp_funktionen') === '') {
            $f = $this->funktionenZuordnung();
            if ($f['gefunden']) Homepage::speichern(['hp_funktionen' => implode(',', $f['gefunden'])]);
            $e['funktionen'] = count($f['gefunden']);
        }
        foreach ($this->musikerZuordnung() as $mid => $m) {
            $alt = $db->fetchOne("SELECT homepage_foto, homepage_sortierung FROM mitglieder WHERE id = ?", [$mid]);
            $foto = $alt['homepage_foto'];
            if (!$foto && $m['foto'] && ($neu = $this->datei($m['foto'], null, $e))) { $foto = $neu; $e['musiker_fotos']++; }
            $db->execute("UPDATE mitglieder SET homepage_foto = ?, homepage_sortierung = COALESCE(homepage_sortierung, ?) WHERE id = ?", [$foto, $m['sort'], $mid]);
        }
    }

    /** HTML-Beschreibung → Text mit Absätzen (Syncopa speichert Beschreibungen als Text) */
    public static function text(string $html): string {
        $html = preg_replace('#<a\s[^>]*href=["\'](https?://[^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $html);
        $html = preg_replace('#</p>|<br\s*/?>|</li>|</h[1-6]>#i', "\n", $html);
        $html = preg_replace('#<li[^>]*>#i', '• ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n\s*\n\s*(\n\s*)+/", "\n\n", $text);
        return trim(preg_replace("/ *\n */", "\n", $text));
    }

    /** Zeitstempel der alten Homepage (UTC) → lokale Zeit */
    private static function lokal(?string $utc): string {
        return $utc ? date('Y-m-d H:i:s', strtotime($utc . ' UTC')) : date('Y-m-d H:i:s');
    }
}
