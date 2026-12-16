<?php
// classes/BmvProben.php
// Proben, Veranstaltungen und Sitzungen aus dem BMV-Datenservice (/api/Proben) mit den Ausrückungen in Syncopa vergleichen.
// Im BMV wird nichts geändert. In Syncopa werden nur die Zuordnung (ausrueckungen.bmv_proben_id) und das Datum der
// AKM-Meldung (akm_gemeldet_am) gemerkt – danach sind Anwesenheit und Stücke der Ausrückung gesperrt.
// Im BMV stehen Teilnehmer und Stücke je Eintrag als JSON-Text (M_NR = mitglieder.bmv_id, ST_NR = noten.bmv_nummer).

class BmvProben {

    /** Art eines Eintrags im BMV (ausrueckungsart) */
    public const ARTEN = ['P' => 'Probe', 'V' => 'Veranstaltung', 'S' => 'Sitzung / Sonstiges'];

    /** Status eines Teilnehmers im BMV */
    public const STATUS = ['A' => 'anwesend', 'V' => 'verspätet', 'E' => 'entschuldigt', 'U' => 'unentschuldigt'];

    /** Anlass in Syncopa (BmvJahresbericht::ANLAESSE) => Bezeichnung im BMV (p_V_Art) */
    public const ANLASS_BMV = [
        'musikfest'   => 'Vereinseigene Musikfeste',
        'konzert'     => 'Vereinseigene Konzerte',
        'oeffentlich' => 'Öffentliche Anlässe (Gemeinde, Parteien)',
        'tourismus'   => 'Veranstaltungen von Tourismusverbänden',
        'privat'      => 'Private Anlässe',
        'kirchlich'   => 'Kirchliche Feierlichkeiten',
        'begraebnis'  => 'Begräbnisse',
        'sonstig'     => 'Sonstige Anlässe',
        'wertung'     => 'Wettbewerbe/Wertungsspiele',
    ];

    /** Beginnt ein Termin höchstens so viele Minuten früher oder später, gilt er am selben Tag als derselbe */
    private const ZEIT_TOLERANZ = 90;

    private const STAND   = 'bmv_proben_abgleich';
    private const STUNDEN = 6;

    /** Alle Einträge aus dem BMV, nach Datum sortiert (Einträge ohne Datum zuletzt) */
    public static function holen(BmvApi $api): array {
        $liste = array_map([self::class, 'eintrag'], array_values(array_filter((array)$api->get('/api/Proben'), 'is_array')));
        usort($liste, fn($a, $b) => [$a['datum'] === null, $a['datum'], $a['von']] <=> [$b['datum'] === null, $b['datum'], $b['von']]);
        return $liste;
    }

    /** Einen BMV-Eintrag in einheitliche Felder umwandeln */
    public static function eintrag(array $r): array {
        $text = function (string $feld) use ($r): ?string {
            $w = trim((string)($r[$feld] ?? ''));
            return $w === '' ? null : $w;
        };
        $teilnehmer = [];
        foreach (self::jsonListe($r['ausrueckungsTeilnehmer'] ?? null) as $t) {
            $teilnehmer[] = [
                'nr'     => self::mitgliedNr($t['M_NR'] ?? null),
                'name'   => trim(trim((string)($t['ZUNAME'] ?? '')) . ' ' . trim((string)($t['VORNAME'] ?? ''))),
                'status' => strtoupper(trim((string)($t['STATUS'] ?? ''))),
            ];
        }
        $stuecke = [];
        foreach (self::jsonListe($r['ausrueckungsStuecke'] ?? null) as $s) {
            $stuecke[] = [
                'nr'          => trim((string)($s['ST_NR'] ?? '')),
                'titel'       => trim((string)($s['M_TITEL'] ?? '')),
                'komponist'   => trim((string)($s['Komponist'] ?? '')),
                'werknummer'  => trim((string)($s['Werknummer'] ?? '')),
                'adresse'     => trim((string)($s['Adresse'] ?? '')),
            ];
        }
        $datum   = $text('v_DATUM') !== null ? substr($text('v_DATUM'), 0, 10) : null;
        $meldung = $text('akM_Meldedatum') !== null ? substr($text('akM_Meldedatum'), 0, 10) : null;
        return [
            'id'          => $text('id'),
            'art'         => $text('ausrueckungsart') ?? '',
            'art_text'    => $text('p_V_Art') ?? '',
            'titel'       => $text('bezeichnung') ?? '',
            'datum'       => $datum,
            'von'         => $text('v_ZEIT_V'),
            'bis'         => $text('v_ZEIT_B'),
            'lokal'       => $text('bez_Veranstaltungslokal'),
            'ort'         => $text('l_ORT'),
            'abgesagt'    => !empty($r['abgesagt']),
            'teilnehmer'  => $teilnehmer,
            'stuecke'     => $stuecke,
            // Vom BMV gesetzt, sobald der Eintrag an die AKM übertragen wurde
            'akm_gemeldet' => $meldung,
            'roh'         => $r, // unverändert, für die Übertragung (PUT braucht alle Felder)
        ];
    }

    private static function jsonListe($wert): array {
        $liste = is_string($wert) && $wert !== '' ? json_decode($wert, true) : $wert;
        return is_array($liste) ? array_values(array_filter($liste, 'is_array')) : [];
    }

    /** Passt der Termin-Typ in Syncopa zur Art im BMV? */
    public static function artPasst(array $b, string $typ): bool {
        $ensemble = mb_strtolower($b['art_text']) === 'ensembleprobe'; // steht im BMV auch unter Veranstaltung und Sitzung
        return match ($b['art']) {
            'P'     => $typ === 'Probe',
            'S'     => $ensemble ? $typ === 'Probe' : $typ === 'Sonstiges',
            default => $ensemble || $typ !== 'Probe',
        };
    }

    /** Jahre mit Einträgen ab dem ersten Jahr im BMV (neuestes zuerst) – ältere Termine aus Syncopa kennt der BMV nicht */
    public static function jahre(array $bmv): array {
        $jahre = [(int)date('Y')];
        foreach ($bmv as $b) if ($b['datum']) $jahre[] = (int)substr($b['datum'], 0, 4);
        $erstes = min($jahre);
        $filter = Formation::getFilterCondition(Session::getFormationId(), 'a');
        $zeilen = Database::getInstance()->fetchAll(
            'SELECT DISTINCT YEAR(a.start_datum) jahr FROM ausrueckungen a' . ($filter['condition'] ? ' WHERE ' . $filter['condition'] : ''),
            $filter['params']);
        foreach ($zeilen as $z) if ((int)$z['jahr'] >= $erstes) $jahre[] = (int)$z['jahr'];
        $jahre = array_values(array_unique($jahre));
        rsort($jahre);
        return $jahre;
    }

    /**
     * Vergleich für ein Jahr.
     * Ergebnis: paare [bmv, termin, unterschiede, teilnehmer, stuecke], nur_bmv, nur_syncopa (mit 'grund'), ohne_datum
     */
    public static function vergleich(array $bmv, int $jahr): array {
        ['eintraege' => $eintraege, 'termine' => $termine, 'zuBmv' => $zuBmv, 'zuTermin' => $zuTermin] = self::zuordnen($bmv, $jahr);

        $ids = array_map(fn($j) => (int)$termine[$j]['id'], array_values($zuBmv));
        $anwesenheit = self::anwesenheit($ids);
        $noten       = self::noten($ids);

        $e = ['paare' => [], 'nur_bmv' => [], 'nur_syncopa' => [], 'ohne_datum' => count(array_filter($bmv, fn($b) => !$b['datum']))];
        foreach ($eintraege as $i => $b) {
            if (!isset($zuBmv[$i])) { $e['nur_bmv'][] = $b; continue; }
            $t = $termine[$zuBmv[$i]];
            $e['paare'][] = [
                'bmv'          => $b,
                'termin'       => $t,
                'unterschiede' => self::unterschiede($b, $t),
                'teilnehmer'   => self::teilnehmerVergleich($b['teilnehmer'], $anwesenheit[(int)$t['id']] ?? []),
                'stuecke'      => self::stueckeVergleich($b['stuecke'], $noten[(int)$t['id']] ?? []),
            ];
        }
        $heute = date('Y-m-d');
        foreach ($termine as $j => $t) {
            if (isset($zuTermin[$j])) continue;
            $t['grund'] = match (true) {
                $t['status'] === 'abgesagt'                => 'abgesagt',
                !$t['bmv_senden']                          => 'ohne_haken',
                substr($t['start_datum'], 0, 10) > $heute  => 'kommt_noch',
                default                                    => 'fehlt',
            };
            $e['nur_syncopa'][] = $t;
        }
        return $e;
    }

    /** Einträge und Termine eines Jahres einander zuordnen; $alle = ohne Einschränkung auf die gewählte Formation */
    public static function zuordnen(array $bmv, int $jahr, bool $alle = false): array {
        $eintraege = array_values(array_filter($bmv, fn($b) => $b['datum'] && (int)substr($b['datum'], 0, 4) === $jahr));
        $termine   = self::termine($jahr, $alle);
        $zuBmv = $zuTermin = [];

        // Schon gemerkte Zuordnungen behalten; anderswo zugeordnete Termine stehen nicht mehr zur Wahl
        $nachId = array_flip(array_map(fn($b) => (string)$b['id'], $eintraege));
        foreach ($termine as $j => $t) {
            $i = $t['bmv_proben_id'] ? ($nachId[$t['bmv_proben_id']] ?? null) : null;
            if ($i !== null && !isset($zuBmv[$i])) { $zuBmv[$i] = $j; $zuTermin[$j] = $i; }
        }

        // Jede mögliche Zuordnung bewerten, die besten zuerst vergeben
        $moeglich = [];
        foreach ($eintraege as $i => $b) {
            foreach ($termine as $j => $t) {
                if ($t['bmv_proben_id']) continue;
                $p = self::punkte($b, $t);
                if ($p !== null) $moeglich[] = [$p, $i, $j];
            }
        }
        usort($moeglich, fn($a, $b) => [$b[0], $a[1], $a[2]] <=> [$a[0], $b[1], $b[2]]);
        foreach ($moeglich as [, $i, $j]) {
            if (isset($zuBmv[$i]) || isset($zuTermin[$j])) continue;
            $zuBmv[$i] = $j;
            $zuTermin[$j] = $i;
        }

        // Rest: Termin ohne Uhrzeit (00:00), der an diesem Tag als einziger zu einem einzigen BMV-Eintrag passt
        $rest = [];
        foreach ($eintraege as $i => $b) {
            if (isset($zuBmv[$i])) continue;
            foreach ($termine as $j => $t) {
                if (!isset($zuTermin[$j]) && !$t['bmv_proben_id'] && substr($t['start_datum'], 0, 10) === $b['datum']
                    && self::ohneUhrzeit($t) && self::artPasst($b, $t['typ'])) $rest[] = [$i, $j];
            }
        }
        $jeBmv    = array_count_values(array_column($rest, 0));
        $jeTermin = array_count_values(array_column($rest, 1));
        foreach ($rest as [$i, $j]) {
            if ($jeBmv[$i] === 1 && $jeTermin[$j] === 1) { $zuBmv[$i] = $j; $zuTermin[$j] = $i; }
        }

        return ['eintraege' => $eintraege, 'termine' => $termine, 'zuBmv' => $zuBmv, 'zuTermin' => $zuTermin,
                'paare' => array_map(fn($i) => [$eintraege[$i], $termine[$zuBmv[$i]]], array_keys($zuBmv))];
    }

    /**
     * Zuordnung und AKM-Meldedatum bei den Ausrückungen merken, unabhängig von der gewählten Formation und für alle Jahre im BMV.
     * Eine gemerkte Zuordnung bleibt, auch wenn auf einer Seite das Datum geändert wird. Sie fällt erst weg, wenn es den Eintrag
     * im BMV nicht mehr gibt.
     */
    public static function abgleichen(array $bmv): void {
        if (!$bmv) return; // leere Antwort: keine Sperre aufheben
        $db = Database::getInstance();
        $jeId = array_column($bmv, null, 'id');
        $vergeben = [];
        foreach ($db->fetchAll("SELECT id, bmv_proben_id, akm_gemeldet_am FROM ausrueckungen WHERE bmv_proben_id IS NOT NULL") as $a) {
            $b = $jeId[$a['bmv_proben_id']] ?? null;
            if (!$b) {
                $db->execute("UPDATE ausrueckungen SET bmv_proben_id = NULL, akm_gemeldet_am = NULL, bmv_stand = NULL WHERE id = ?", [(int)$a['id']]);
                continue;
            }
            $vergeben[$a['bmv_proben_id']] = true;
            if ($a['akm_gemeldet_am'] !== $b['akm_gemeldet']) $db->execute("UPDATE ausrueckungen SET akm_gemeldet_am = ? WHERE id = ?", [$b['akm_gemeldet'], (int)$a['id']]);
        }
        // Noch nicht Zugeordnetes
        // (was gerade im BMV gelöscht werden soll, darf nicht an eine neue Ausrückung am selben Tag gehen)
        $vergeben += array_fill_keys(array_column($db->fetchAll("SELECT bmv_id FROM bmv_proben_geloescht WHERE offen = 1"), 'bmv_id'), true);
        $frei = array_values(array_filter($bmv, fn($b) => $b['datum'] && !isset($vergeben[$b['id']])));
        foreach (array_unique(array_map(fn($b) => (int)substr($b['datum'], 0, 4), $frei)) as $jahr) {
            foreach (self::zuordnen($frei, $jahr, true)['paare'] as [$b, $t]) {
                if ($t['bmv_proben_id']) continue;
                $db->execute("UPDATE ausrueckungen SET bmv_proben_id = ?, akm_gemeldet_am = ?, bmv_senden = 1 WHERE id = ?", [$b['id'], $b['akm_gemeldet'], (int)$t['id']]); // steht im BMV, also Haken setzen
            }
        }
        self::standMerken();
    }

    /** Mitgliedsnummer des BMV zum Vergleichen. Meist eine lange Kennung (GUID), nur bei einzelnen Mitgliedern eine Zahl. */
    public static function mitgliedNr($nr): string {
        return strtolower(trim((string)$nr));
    }

    /** Im Hintergrund abgleichen, höchstens alle 6 Stunden. Ist der BMV nicht erreichbar, bleibt der bisherige Stand. */
    public static function abgleichenFallsFaellig(): void {
        static $erledigt = false;
        if ($erledigt) return;
        $erledigt = true;
        $stand = Database::getInstance()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = ?", [self::STAND])['wert'] ?? null;
        if ($stand && strtotime($stand) > time() - self::STUNDEN * 3600) return;
        $api = new BmvApi();
        if (!$api->istKonfiguriert()) return;
        self::standMerken(); // auch bei einem Fehler erst in ein paar Stunden wieder versuchen
        try {
            self::abgleichen(self::holen($api));
        } catch (\Throwable $e) {
            error_log('BMV-Abgleich der Ausrückungen fehlgeschlagen: ' . $e->getMessage());
        }
    }

    private static function standMerken(): void {
        Database::getInstance()->execute("INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)",
            [self::STAND, date('Y-m-d H:i:s')]);
    }

    /** Steht in beiden etwas, aber Verschiedenes? (fehlende Angaben in Syncopa zählen nicht) */
    public static function hatAbweichung(array $paar): bool {
        return array_filter($paar['unterschiede'], fn($u) => !$u['leer']) || $paar['teilnehmer']['abweichend']
            || (!$paar['stuecke']['leer'] && $paar['stuecke']['nur_bmv']) || $paar['stuecke']['nur_syncopa'];
    }

    /** Fehlen in Syncopa Angaben, die im BMV stehen? */
    public static function hatLuecken(array $paar): bool {
        return array_filter($paar['unterschiede'], fn($u) => $u['leer']) || ($paar['stuecke']['leer'] && $paar['stuecke']['nur_bmv']);
    }

    /** Status für den BMV aus der Anwesenheit in Syncopa: Absage ohne Grund = unentschuldigt, keine Antwort oder ungewiss = entschuldigt */
    public static function statusAusAnwesenheit(string $status, ?string $grund): string {
        return match ($status) {
            'zugesagt', 'anwesend'  => 'A',
            'abgesagt', 'abwesend'  => trim((string)$grund) !== '' ? 'E' : 'U',
            default                 => 'E',
        };
    }

    // ── Syncopa-Daten ────────────────────────────────────────────────────

    private static function termine(int $jahr, bool $alle = false): array {
        $filter = $alle ? ['condition' => '', 'params' => []] : Formation::getFilterCondition(Session::getFormationId(), 'a');
        return Database::getInstance()->fetchAll(
            "SELECT a.id, a.titel, a.typ, a.start_datum, a.ende_datum, a.ganztaegig, a.ort, a.adresse, a.adresse_plz, a.adresse_ort, a.status, a.bmv_anlass, a.probenart, a.bmv_proben_id, a.bmv_senden,
                    a.akm_pflichtig, a.akm_kopfquote, a.veranstalter, a.veranstalter_strasse, a.veranstalter_plz, a.veranstalter_ort, a.akm_gemeldet_am
             FROM ausrueckungen a WHERE YEAR(a.start_datum) = ?" . ($filter['condition'] ? ' AND ' . $filter['condition'] : '') . "
             ORDER BY a.start_datum, a.id",
            array_merge([$jahr], $filter['params']));
    }

    /** [ausrueckung_id => Zeilen] */
    private static function anwesenheit(array $ids): array {
        if (!$ids) return [];
        $e = [];
        foreach (Database::getInstance()->fetchAll(
            "SELECT an.ausrueckung_id, an.status, an.grund, m.bmv_id, m.nachname, m.vorname
             FROM anwesenheit an JOIN mitglieder m ON m.id = an.mitglied_id
             WHERE an.ausrueckung_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
             ORDER BY m.nachname, m.vorname", $ids) as $z) {
            $e[(int)$z['ausrueckung_id']][] = $z;
        }
        return $e;
    }

    /** [ausrueckung_id => Zeilen] */
    private static function noten(array $ids): array {
        if (!$ids) return [];
        $e = [];
        foreach (Database::getInstance()->fetchAll(
            "SELECT an.ausrueckung_id, n.id, n.titel, n.komponist, n.bmv_nummer, n.akm_adresse
             FROM ausrueckung_noten an JOIN noten n ON n.id = an.noten_id
             WHERE an.ausrueckung_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
             ORDER BY an.reihenfolge, an.id", $ids) as $z) {
            $e[(int)$z['ausrueckung_id']][] = $z;
        }
        return $e;
    }

    // ── Zuordnen und Vergleichen ─────────────────────────────────────────

    /** Liegt der BMV-Eintrag im Zeitraum des Termins? */
    public static function amSelbenTag(array $b, array $t): bool {
        $start = substr($t['start_datum'], 0, 10);
        return $b['datum'] >= $start && $b['datum'] <= (TerminZeitraum::letzterTag($t['start_datum'], $t['ende_datum'], $t['ganztaegig']) ?? $start);
    }

    /** Wie gut passt ein BMV-Eintrag zu einem Termin? null = passt nicht */
    private static function punkte(array $b, array $t): ?float {
        if (!self::amSelbenTag($b, $t)) return null;
        $start = substr($t['start_datum'], 0, 10);

        $artPasst = self::artPasst($b, $t['typ']);
        $titel    = self::aehnlich($b['titel'], $t['titel']);
        $abstand  = null;
        if (!$t['ganztaegig'] && $b['von'] && $b['datum'] === $start) {
            $abstand = abs(strtotime($b['datum'] . ' ' . $b['von']) - strtotime($t['start_datum'])) / 60;
        }
        $zeitPasst = $abstand !== null && $abstand <= self::ZEIT_TOLERANZ;

        // Gleiche Art: Titel oder Beginn muss passen. Andere Art: nur bei klar ähnlichem Titel.
        if ($artPasst ? ($titel < 0.5 && !$zeitPasst) : $titel < 0.7) return null;
        return ($artPasst ? 40 : 0) + $titel * 40 + ($zeitPasst ? 20 - $abstand / self::ZEIT_TOLERANZ * 10 : 0) + ($b['datum'] === $start ? 5 : 0);
    }

    /** Ähnlichkeit zweier Texte von 0 bis 1; steckt der eine im anderen, gilt 0.9 */
    public static function aehnlich(string $a, string $b): float {
        $a = self::normal($a);
        $b = self::normal($b);
        if ($a === '' || $b === '') return 0.0;
        if ($a === $b) return 1.0;
        if (min(strlen($a), strlen($b)) >= 5 && (str_contains($a, $b) || str_contains($b, $a))) return 0.9;
        similar_text($a, $b, $prozent);
        return $prozent / 100;
    }

    public static function normal(string $s): string {
        $s = strtr(mb_strtolower(trim($s)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a']);
        return (string)preg_replace('/[^a-z0-9]+/', '', $s);
    }

    /** Termin ohne eingetragene Uhrzeit: ganztägig oder Beginn 00:00 */
    public static function ohneUhrzeit(array $t): bool {
        return (bool)$t['ganztaegig'] || substr($t['start_datum'], 11, 5) === '00:00';
    }

    /** Abweichende Angaben: [['feld', 'bmv', 'syncopa', 'leer' => in Syncopa nicht eingetragen], …] */
    private static function unterschiede(array $b, array $t): array {
        $u = [];
        $neu = function (string $feld, string $bmv, ?string $syncopa) use (&$u): void {
            $u[] = ['feld' => $feld, 'bmv' => $bmv, 'syncopa' => $syncopa, 'leer' => $syncopa === null];
        };
        if (!self::artPasst($b, $t['typ'])) {
            $neu('Art', (self::ARTEN[$b['art']] ?? $b['art']) . ' – ' . $b['art_text'], $t['typ']);
        } elseif ($b['art'] === 'P') {
            $teil    = str_contains(mb_strtolower($b['art_text']), 'teilprobe');
            $teilSyn = $t['probenart'] === 'teil'; // ohne Angabe gilt Vollprobe, wie im Jahresbericht
            if ($teil !== $teilSyn) $neu('Probenart', $b['art_text'], $teilSyn ? 'Teilprobe' : 'Vollprobe');
        } elseif ($b['art'] === 'V' && $t['typ'] !== 'Probe') {
            $anlass = $t['bmv_anlass'] ?: BmvJahresbericht::anlassStandard($t['typ']);
            $soll   = self::ANLASS_BMV[$anlass] ?? null; // Bezirksfest, Landesfest usw. gibt es im BMV nicht
            if ($soll !== null && self::normal($soll) !== self::normal($b['art_text'])) {
                // „Ensembleprobe“ bei einer Veranstaltung ist im BMV vermutlich falsch gewählt – als Abweichung zeigen, nicht als Lücke
                $falsch = self::normal($b['art_text']) === 'ensembleprobe';
                $neu('Anlass', $b['art_text'], $t['bmv_anlass'] || $falsch ? $soll : null);
            }
        }
        if (self::aehnlich($b['titel'], $t['titel']) < 0.8) $neu('Bezeichnung', $b['titel'], $t['titel']);
        if (!$t['ganztaegig'] && !TerminZeitraum::mehrtaegig($t['start_datum'], $t['ende_datum'])) {
            $von = self::ohneUhrzeit($t) ? null : date('H:i', strtotime($t['start_datum']));
            $bis = $t['ende_datum'] ? date('H:i', strtotime($t['ende_datum'])) : null;
            if ($b['von'] && $b['von'] !== $von) $neu('Beginn', $b['von'], $von);
            if ($b['bis'] && $b['bis'] !== $bis) $neu('Ende', $b['bis'], $bis);
        }
        $ortBmv = implode(', ', array_filter([$b['lokal'], $b['ort']]));
        if ($ortBmv !== '' && !self::ortGleich($b, $t)) {
            $neu('Ort', $ortBmv, implode(', ', array_filter([$t['ort'], Ausrueckung::adresse($t)])) ?: null);
        }
        if ($b['abgesagt'] !== ($t['status'] === 'abgesagt')) {
            $neu('Abgesagt', $b['abgesagt'] ? 'ja' : 'nein', $t['status'] === 'abgesagt' ? 'ja' : 'nein');
        }
        return $u;
    }

    /** Lokal oder Ort aus dem BMV kommt in Ort/Adresse des Termins vor (oder umgekehrt) */
    public static function ortGleich(array $b, array $t): bool {
        foreach ([$b['lokal'], $b['ort']] as $x) {
            foreach ([$t['ort'], Ausrueckung::adresse($t)] as $y) {
                if ($x && $y && self::aehnlich($x, $y) >= 0.8) return true;
            }
        }
        return false;
    }

    /**
     * Teilnehmer vergleichen, sobald in Syncopa mindestens eine Meldung eingetragen ist. Wer nicht geantwortet hat, gilt als
     * entschuldigt; fehlt so jemand im BMV ganz, ist das keine Abweichung. „Verspätet“ zählt wie anwesend, das kennt Syncopa nicht.
     */
    private static function teilnehmerVergleich(array $bmv, array $syncopa): array {
        $ohneAntwort = fn($a) => in_array($a['status'], ['keine_antwort', 'ungewiss'], true);
        $e = [
            'anwesend_bmv'     => count(array_filter($bmv, fn($t) => in_array($t['status'], ['A', 'V'], true))),
            'anwesend_syncopa' => 0, 'gemeldet' => count(array_filter($syncopa, fn($a) => !$ohneAntwort($a))), 'offen' => 0, 'ohne_bmv' => [], 'abweichend' => [],
        ];
        if (!$e['gemeldet']) return $e;
        $jeNr = array_column($bmv, null, 'nr');
        foreach ($syncopa as $a) {
            $status = self::statusAusAnwesenheit($a['status'], $a['grund']);
            if ($ohneAntwort($a)) $e['offen']++;
            if ($status === 'A') $e['anwesend_syncopa']++;
            $name = trim($a['nachname'] . ' ' . $a['vorname']);
            if (self::mitgliedNr($a['bmv_id']) === '') { if (!$ohneAntwort($a)) $e['ohne_bmv'][] = $name; continue; }
            if (!$bmv) continue; // im BMV keine Teilnehmer erfasst
            $imBmv = $jeNr[self::mitgliedNr($a['bmv_id'])]['status'] ?? null;
            if ($imBmv === $status || ($imBmv === 'V' && $status === 'A') || ($imBmv === null && $ohneAntwort($a))) continue;
            $e['abweichend'][] = ['name' => $name, 'bmv' => $imBmv, 'syncopa' => $status];
        }
        return $e;
    }

    /** Stücke vergleichen: zuerst gleiches AKM-Werk, dann gleicher Titel, dann gleiche BMV-Nummer (die ist nicht eindeutig) bei ähnlichem Titel */
    private static function stueckeVergleich(array $bmv, array $syncopa): array {
        $gleich = 0;
        $leer   = !$syncopa; // in Syncopa keine Stücke eingetragen
        foreach ([fn($b, $s) => $b['adresse'] !== '' && $b['adresse'] === (string)$s['akm_adresse'],
                  fn($b, $s) => self::normal($b['titel']) === self::normal($s['titel']),
                  fn($b, $s) => $b['nr'] !== '' && $b['nr'] === trim((string)$s['bmv_nummer']) && self::aehnlich($b['titel'], $s['titel']) >= 0.6] as $passt) {
            foreach ($bmv as $i => $b) {
                foreach ($syncopa as $j => $s) {
                    if ($passt($b, $s)) {
                        unset($bmv[$i], $syncopa[$j]);
                        $gleich++;
                        break;
                    }
                }
            }
        }
        return ['gleich' => $gleich, 'leer' => $leer, 'nur_bmv' => array_values($bmv), 'nur_syncopa' => array_values($syncopa)];
    }
}
