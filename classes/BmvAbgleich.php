<?php
// classes/BmvAbgleich.php
// Automatischer Abgleich der Ausrückungen mit dem BMV (/api/Proben), in beide Richtungen.
//
// Ablauf (ausfuehren): alle BMV-Einträge holen → zuordnen und AKM-Sperre setzen → Änderungen aus dem BMV übernehmen →
// vorgemerkte Ausrückungen (bmv_offen) übertragen und in Syncopa gelöschte auch im BMV löschen (bmv_proben_geloescht.offen = 1).
// Gestartet wird er im Hintergrund über api/bmv_abgleich.php, und zwar nach dem Speichern oder Löschen, nach der Anmeldung und einmal am Tag (siehe faellig() und includes/footer.php).
//
// Wer hat recht? Je Ausrückung wird der zuletzt abgeglichene BMV-Stand gespeichert (bmv_stand). Was sich im BMV seither geändert
// hat, kommt nach Syncopa; danach wird der Syncopa-Stand übertragen. Beim ersten Abgleich werden nur leere Angaben ergänzt.
// Geholt werden nur Einträge des aktuellen Jahres. Was schon an die AKM gemeldet ist, wird im BMV nie geändert oder gelöscht.
// Teilnehmer und Stücke gehen immer als ganze Liste, dort wirkt auch das Entfernen.

class BmvAbgleich {

    private const SCHALTER = 'bmv_ausrueckungen_abgleich';
    private const STAND    = 'bmv_abgleich_stand';
    private const JE_LAUF  = 10;   // so viele Einträge höchstens je Aufruf übertragen (Zeitlimit des Servers)
    private const PAUSE    = 900;  // Sekunden bis zum nächsten Versuch nach einem Fehler

    private const ANLASS_TYP = ['konzert' => 'Konzert', 'musikfest' => 'Fest', 'wertung' => 'Wertung'];

    private static function db(): Database { return Database::getInstance(); }

    // ── Wann? ────────────────────────────────────────────────────────────

    /** Eingeschaltet (Einstellungen → BMV) und Zugangsdaten vorhanden? */
    public static function aktiv(): bool {
        static $aktiv = null;
        return $aktiv ??= self::einstellung(self::SCHALTER) === '1' && (new BmvApi())->istKonfiguriert();
    }

    /** Ausrückung zum Übertragen vormerken. Auch ohne Einschalten unschädlich: übertragen wird erst, wenn der Abgleich aktiv ist. */
    public static function vormerken(int $id): void {
        if (!self::aktiv()) return;
        self::db()->execute("UPDATE ausrueckungen SET bmv_offen = 1, bmv_versuch_am = NULL, aktualisiert_am = aktualisiert_am WHERE id = ? AND akm_gemeldet_am IS NULL", [$id]);
    }

    /**
     * Vor dem Löschen in Syncopa: den BMV-Eintrag zum Löschen vormerken. Ist der Abgleich ausgeschaltet, wird er nur gemerkt,
     * damit er später nicht wieder angelegt wird; im BMV bleibt er dann stehen.
     */
    public static function loeschenVormerken(int $id): void {
        self::db()->execute("INSERT INTO bmv_proben_geloescht (bmv_id, titel, offen)
            SELECT bmv_proben_id, LEFT(CONCAT(DATE_FORMAT(start_datum, '%d.%m.%Y'), ' ', titel), 250), ? FROM ausrueckungen WHERE id = ? AND bmv_proben_id IS NOT NULL
            ON DUPLICATE KEY UPDATE offen = VALUES(offen), versuch_am = NULL, fehler = NULL", [self::aktiv() ? 1 : 0, $id]);
    }

    /** Im BMV noch zu löschende Einträge, deren letzter Versuch fehlgeschlagen ist */
    public static function loeschFehler(): array {
        return self::db()->fetchAll("SELECT titel, fehler FROM bmv_proben_geloescht WHERE offen = 1 AND fehler IS NOT NULL ORDER BY geloescht_am");
    }

    /** Gibt es etwas zu tun? Nach der Anmeldung, einmal am Tag oder wenn etwas vorgemerkt ist */
    public static function faellig(): bool {
        if (!self::aktiv()) return false;
        $s = self::stand();
        $jetzt = time();
        if (!empty($s['fehler']) && strtotime($s['zeit'] ?? '') > $jetzt - self::PAUSE) return false; // BMV gerade nicht erreichbar
        if (self::anzahlOffen(true) > 0) return true;
        $geholt = strtotime($s['geholt'] ?? '') ?: 0;
        if (date('Y-m-d', $geholt) !== date('Y-m-d')) return true;
        return !empty($_SESSION['bmv_holen']) && $geholt < $jetzt - 300;
    }

    /** Vorgemerkte Ausrückungen und Löschungen; $bereit = ohne die, deren letzter Versuch gerade erst fehlgeschlagen ist */
    public static function anzahlOffen(bool $bereit = false): int {
        $wann = fn(string $f) => $bereit ? " AND ($f IS NULL OR $f < DATE_SUB(NOW(), INTERVAL " . (int)self::PAUSE . " SECOND))" : '';
        return (int)self::db()->fetchOne("SELECT (SELECT COUNT(*) FROM ausrueckungen WHERE bmv_offen = 1" . $wann('bmv_versuch_am') . ")
            + (SELECT COUNT(*) FROM bmv_proben_geloescht WHERE offen = 1" . $wann('versuch_am') . ") n")['n'];
    }

    /** ['zeit' => letzter Lauf, 'geholt' => zuletzt erfolgreich geholt, 'fehler' => Text] */
    public static function stand(): array {
        $d = json_decode((string)self::einstellung(self::STAND), true);
        return is_array($d) ? $d : [];
    }

    private static function einstellung(string $k): ?string {
        return self::db()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = ?", [$k])['wert'] ?? null;
    }

    private static function standSpeichern(array $s): void {
        self::db()->execute("INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)",
            [self::STAND, json_encode($s, JSON_UNESCAPED_UNICODE)]);
    }

    /** „Jetzt abgleichen“: auch die zuletzt fehlgeschlagenen sofort wieder versuchen */
    public static function gleichNochmal(): void {
        self::db()->execute("UPDATE ausrueckungen SET bmv_versuch_am = NULL WHERE bmv_offen = 1");
        self::db()->execute("UPDATE bmv_proben_geloescht SET versuch_am = NULL WHERE offen = 1");
    }

    // ── Abgleich ─────────────────────────────────────────────────────────

    /**
     * Liefert ['neu' => in Syncopa angelegt, 'geholt' => in Syncopa geändert, 'gesendet' => an den BMV, 'geloescht' => im BMV gelöscht, 'fehler' => [Texte], 'rest' => noch offen],
     * oder null, wenn gerade schon ein Abgleich läuft.
     */
    public static function ausfuehren(BmvApi $api): ?array {
        $db = self::db();
        if ((int)($db->fetchOne("SELECT GET_LOCK('syncopa_bmv_abgleich', 0) l")['l'] ?? 0) !== 1) return null;
        $e = ['neu' => 0, 'geholt' => 0, 'gesendet' => 0, 'geloescht' => 0, 'fehler' => [], 'rest' => 0];
        $vorher = self::stand();
        try {
            $bmv = BmvProben::holen($api);
            if (!$bmv) throw new RuntimeException('Der BMV hat keine Einträge geliefert.');
            $vorlagen = self::vorlagen($bmv);
            BmvProben::abgleichen($bmv);
            self::uebernehmen($bmv, $e);
            self::standSpeichern(['zeit' => date('Y-m-d H:i:s'), 'geholt' => date('Y-m-d H:i:s')]);
            self::uebertragen($api, $bmv, $vorlagen, $e);
            self::loeschen($api, $bmv, $e);
        } catch (\Throwable $f) {
            self::standSpeichern(['zeit' => date('Y-m-d H:i:s'), 'geholt' => $vorher['geholt'] ?? null, 'fehler' => $f->getMessage()]);
            throw $f;
        } finally {
            $db->fetchOne("SELECT RELEASE_LOCK('syncopa_bmv_abgleich') l");
        }
        $e['rest'] = self::anzahlOffen(true);
        return $e;
    }

    // ── BMV → Syncopa ────────────────────────────────────────────────────

    private static function uebernehmen(array $bmv, array &$e): void {
        $db = self::db();
        $jahr = date('Y');
        $zu = [];
        foreach ($db->fetchAll("SELECT * FROM ausrueckungen WHERE bmv_proben_id IS NOT NULL") as $t) $zu[$t['bmv_proben_id']] = $t;
        $geloescht = array_column($db->fetchAll("SELECT bmv_id FROM bmv_proben_geloescht"), 'bmv_id', 'bmv_id');
        foreach ($bmv as $b) {
            if (!$b['datum']) continue;
            $t = $zu[$b['id']] ?? null;
            // Nur das aktuelle Jahr; andere Jahre nur, wenn die Ausrückung gerade übertragen werden soll (sonst ginge dabei etwas verloren)
            if (substr($b['datum'], 0, 4) !== $jahr && !($t && $t['bmv_offen'])) continue;
            if (!$t && isset($geloescht[$b['id']])) continue; // in Syncopa gelöscht: nicht wieder anlegen
            $neu = self::bmvStand($b);
            if ($t && $t['bmv_stand'] !== null && json_decode($t['bmv_stand'], true) == $neu) continue; // im BMV nichts geändert
            $db->beginTransaction();
            try {
                $id = $t ? (int)$t['id'] : self::anlegen($b);
                $geaendert = self::einfuegen($id, $b, $t ? json_decode((string)$t['bmv_stand'], true) : null, $neu);
                $db->execute("UPDATE ausrueckungen SET bmv_stand = ? WHERE id = ?", [json_encode($neu, JSON_UNESCAPED_UNICODE), $id]);
                $db->commit();
                if (!$t) $e['neu']++; elseif ($geaendert) $e['geholt']++;
            } catch (\Throwable $f) {
                $db->rollback();
                $e['fehler'][] = date('d.m.Y', strtotime($b['datum'])) . ' ' . $b['titel'] . ': nicht übernommen (' . $f->getMessage() . ')';
            }
        }
    }

    /** Vergleichbarer Stand eines BMV-Eintrags */
    private static function bmvStand(array $b): array {
        $r = $b['roh'];
        $w = fn(string $k) => trim((string)($r[$k] ?? ''));
        $tn = $st = [];
        foreach ($b['teilnehmer'] as $x) if ($x['nr'] !== '') $tn['m' . $x['nr']] = $x['status'];
        foreach (self::liste($r['ausrueckungsStuecke'] ?? null) as $x) {
            $st[self::stueckSchluessel($x)] = ['nr' => trim((string)($x['ST_NR'] ?? '')), 'titel' => trim((string)($x['M_TITEL'] ?? '')),
                'adresse' => trim((string)($x['Adresse'] ?? '')), 'anzahl' => max(1, (int)($x['anzgespielt'] ?? 1))];
        }
        ksort($tn); ksort($st);
        return ['titel' => $b['titel'], 'datum' => $b['datum'], 'von' => $b['von'], 'bis' => $b['bis'], 'art' => $b['art'], 'art_text' => $b['art_text'],
            'ort' => $w('bez_Veranstaltungslokal'), 'adresse' => self::adresse($r),
            'veranstalter' => [$w('bez_Veranstalter'), $w('v_STRASSE'), $w('v_PLTZ'), $w('v_ORT')],
            'pflicht' => !empty($r['akM_PFL']), 'kopfquote' => !empty($r['kopfquote']), 'abgesagt' => $b['abgesagt'], 'tn' => $tn, 'st' => $st];
    }

    private static function stueckSchluessel(array $x): string {
        return trim((string)($x['Adresse'] ?? '')) ?: BmvProben::normal((string)($x['M_TITEL'] ?? ''));
    }

    private static function adresse(array $r): string {
        $w = fn(string $k) => trim((string)($r[$k] ?? ''));
        return implode(', ', array_filter([$w('l_STRASSE'), trim($w('l_PLTZ') . ' ' . $w('l_ORT'))], fn($x) => $x !== ''));
    }

    /** Neue Ausrückung aus einem BMV-Eintrag; die Angaben füllt einfuegen(). Nie automatisch auf der Homepage (z. B. private Anlässe). */
    private static function anlegen(array $b): int {
        $db = self::db();
        $anlass = array_search($b['art_text'], BmvProben::ANLASS_BMV, true) ?: null;
        $typ = match ($b['art']) { 'P' => 'Probe', 'S' => 'Sonstiges', default => self::ANLASS_TYP[$anlass] ?? 'Ausrückung' };
        $db->execute("INSERT INTO ausrueckungen (titel, typ, start_datum, ganztaegig, status, homepage, bmv_anlass, probenart, bmv_proben_id, akm_gemeldet_am, uniform)
            VALUES (?, ?, ?, ?, 'bestaetigt', 0, ?, ?, ?, ?, ?)",
            [$b['titel'] !== '' ? $b['titel'] : $b['art_text'], $typ, $b['datum'] . ' 00:00:00', $b['von'] ? 0 : 1, $b['art'] === 'S' ? 'keine' : $anlass,
             $b['art'] === 'P' ? (str_contains(mb_strtolower($b['art_text']), 'teilprobe') ? 'teil' : 'voll') : null, $b['id'], $b['akm_gemeldet'], $b['art'] === 'V' ? 1 : 0]);
        $id = (int)$db->lastInsertId();
        if ($b['datum'] >= date('Y-m-d') || !$b['teilnehmer']) (new Ausrueckung())->anwesenheitErgaenzen($id, false);
        return $id;
    }

    /**
     * Angaben aus dem BMV in die Ausrückung übernehmen. $alt = zuletzt abgeglichener Stand (null beim ersten Mal: nur Leeres ergänzen).
     * Bei bereits an die AKM gemeldeten Einträgen gilt für Teilnehmer und Stücke immer der BMV.
     */
    private static function einfuegen(int $id, array $b, ?array $alt, array $neu): bool {
        $db = self::db();
        $t = $db->fetchOne("SELECT * FROM ausrueckungen WHERE id = ?", [$id]);
        // true = Angabe übernehmen: im BMV geändert, oder beim ersten Mal in Syncopa leer
        $nimm = fn(string $k, bool $leer) => $alt !== null ? ($alt[$k] ?? null) !== $neu[$k] : $leer;
        $setze = [];

        if ($nimm('titel', trim((string)$t['titel']) === '') && $neu['titel'] !== '') $setze['titel'] = $neu['titel'];

        // Datum und Zeit; mehrtägige Termine nur, wenn im BMV wirklich etwas geändert wurde, und dann nur der Tag
        $tag = $alt !== null && $alt['datum'] !== $neu['datum'] ? $neu['datum'] : substr($t['start_datum'], 0, 10);
        $versatz = (int)round((strtotime($tag) - strtotime(substr($t['start_datum'], 0, 10))) / 86400);
        $mehrtaegig = TerminZeitraum::mehrtaegig($t['start_datum'], $t['ende_datum'], $t['ganztaegig']);
        $ohneZeit = BmvProben::ohneUhrzeit($t);
        $von = !$mehrtaegig && $neu['von'] && $nimm('von', $ohneZeit) ? $neu['von'] : substr($t['start_datum'], 11, 5);
        $start = $tag . ' ' . $von . ':00';
        $ende = $t['ende_datum'] ? date('Y-m-d H:i:s', strtotime($t['ende_datum'] . ($versatz >= 0 ? ' +' : ' ') . $versatz . ' days')) : null;
        if (!$mehrtaegig && $neu['bis'] && $nimm('bis', !$t['ende_datum'] || $ohneZeit)) {
            $ende = date('Y-m-d', strtotime($tag . ($neu['bis'] < $von ? ' +1 day' : ''))) . ' ' . $neu['bis'] . ':00';
        }
        if ($start !== $t['start_datum']) $setze['start_datum'] = $start;
        if ($ende !== $t['ende_datum']) $setze['ende_datum'] = $ende;
        if ($t['ganztaegig'] && !$mehrtaegig && $von !== '00:00') $setze['ganztaegig'] = 0;

        // Anlass bzw. Probenart
        if ($neu['art'] === 'V' && $t['typ'] !== 'Probe' && $nimm('art_text', !$t['bmv_anlass'])) {
            $anlass = array_search($neu['art_text'], BmvProben::ANLASS_BMV, true);
            // Bezirks- und Landesfest kennt der BMV nur als „Sonstige Anlässe“
            if ($anlass && !($anlass === 'sonstig' && in_array($t['bmv_anlass'], ['bezirksfest', 'landesfest'], true))) $setze['bmv_anlass'] = $anlass;
        }
        if ($neu['art'] === 'P' && $t['typ'] === 'Probe' && $nimm('art_text', !$t['probenart'])) {
            $setze['probenart'] = str_contains(mb_strtolower($neu['art_text']), 'teilprobe') ? 'teil' : 'voll';
        }

        if ($neu['ort'] !== '' && $nimm('ort', trim((string)$t['ort']) === '')) $setze['ort'] = $neu['ort'];
        // Adresse: beim ersten Mal fehlende Teile ergänzen, aber nur beim selben Veranstaltungsort
        $selberOrt = isset($setze['ort']) || ($neu['ort'] !== '' && BmvProben::aehnlich($neu['ort'], (string)$t['ort']) >= 0.8);
        if ($neu['adresse'] !== '' && $nimm('adresse', $selberOrt)) {
            foreach (['adresse' => 'l_STRASSE', 'adresse_plz' => 'l_PLTZ', 'adresse_ort' => 'l_ORT'] as $f => $k) {
                $wert = trim((string)($b['roh'][$k] ?? ''));
                if ($alt !== null || trim((string)$t[$f]) === '') $setze[$f] = $wert !== '' ? $wert : null;
            }
        }
        if ($neu['art'] === 'V') {
            if ($neu['veranstalter'][0] !== '' && $nimm('veranstalter', trim((string)$t['veranstalter']) === '')) {
                foreach (['veranstalter', 'veranstalter_strasse', 'veranstalter_plz', 'veranstalter_ort'] as $i => $f) $setze[$f] = $neu['veranstalter'][$i] !== '' ? $neu['veranstalter'][$i] : null;
            }
            if ($nimm('pflicht', $t['akm_pflichtig'] === null)) $setze['akm_pflichtig'] = (int)$neu['pflicht'];
            if ($nimm('kopfquote', $t['akm_kopfquote'] === null)) $setze['akm_kopfquote'] = (int)$neu['kopfquote'];
        }
        if ($nimm('abgesagt', $neu['abgesagt']) && $neu['abgesagt'] !== ($t['status'] === 'abgesagt')) $setze['status'] = $neu['abgesagt'] ? 'abgesagt' : 'bestaetigt';

        $setze = array_filter($setze, fn($w, $f) => (string)$w !== (string)$t[$f], ARRAY_FILTER_USE_BOTH);
        if ($setze) {
            $db->execute("UPDATE ausrueckungen SET " . implode(', ', array_map(fn($f) => '`' . $f . '` = ?', array_keys($setze))) . " WHERE id = ?",
                array_merge(array_values($setze), [$id]));
        }
        $gemeldet = (bool)$b['akm_gemeldet'];
        $tn = self::teilnehmerEinfuegen($id, $alt['tn'] ?? null, $neu['tn'], $gemeldet);
        $st = self::stueckeEinfuegen($id, $alt['st'] ?? null, $neu['st'], $gemeldet);
        return $setze || $tn || $st;
    }

    private static function teilnehmerEinfuegen(int $id, ?array $alt, array $neu, bool $immer): bool {
        if (!$neu) return false;
        $db = self::db();
        $mitglied = [];
        foreach ($db->fetchAll("SELECT id, bmv_id FROM mitglieder WHERE bmv_id IS NOT NULL") as $m) $mitglied['m' . BmvProben::mitgliedNr($m['bmv_id'])] = (int)$m['id'];
        $da = [];
        foreach ($db->fetchAll("SELECT id, mitglied_id, status, grund FROM anwesenheit WHERE ausrueckung_id = ? ORDER BY id", [$id]) as $a) $da[(int)$a['mitglied_id']] = $a;
        $geaendert = false;
        foreach ($neu as $nr => $status) {
            $mid = $mitglied[$nr] ?? null;
            if (!$mid || !isset(BmvProben::STATUS[$status])) continue;
            $a = $da[$mid] ?? null;
            $ohneAntwort = !$a || in_array($a['status'], ['keine_antwort', 'ungewiss'], true);
            if (!$immer && !($alt !== null ? ($alt[$nr] ?? null) !== $status : $ohneAntwort)) continue;
            $ist = $a ? BmvProben::statusAusAnwesenheit($a['status'], $a['grund']) : null;
            if ($ist === ($status === 'V' ? 'A' : $status)) continue; // gleichbedeutend, z. B. keine Antwort = entschuldigt
            [$s, $grund] = match ($status) { 'A', 'V' => ['zugesagt', null], 'E' => ['abgesagt', 'entschuldigt'], default => ['abgesagt', null] };
            if ($a) $db->execute("UPDATE anwesenheit SET status = ?, grund = ?, gemeldet_am = NOW() WHERE ausrueckung_id = ? AND mitglied_id = ?", [$s, $grund, $id, $mid]);
            else $db->execute("INSERT INTO anwesenheit (ausrueckung_id, mitglied_id, status, grund, gemeldet_am) VALUES (?, ?, ?, ?, NOW())", [$id, $mid, $s, $grund]);
            $geaendert = true;
        }
        return $geaendert;
    }

    private static function stueckeEinfuegen(int $id, ?array $alt, array $neu, bool $immer): bool {
        $db = self::db();
        $da = array_column($db->fetchAll("SELECT noten_id, anzahl FROM ausrueckung_noten WHERE ausrueckung_id = ? ORDER BY reihenfolge, id", [$id]), 'anzahl', 'noten_id');
        $geaendert = false;
        foreach ($neu as $k => $x) {
            $imAlten = $alt[$k] ?? null;
            if (!$immer && $alt !== null && $imAlten === $x) continue; // unverändert: eine Änderung in Syncopa bleibt
            $notenId = self::notenId($x);
            if (!$notenId) continue; // Stück gibt es in Syncopa nicht; im BMV bleibt es stehen
            if (!isset($da[$notenId])) {
                $db->execute("INSERT INTO ausrueckung_noten (ausrueckung_id, noten_id, reihenfolge, anzahl)
                    SELECT ?, ?, COALESCE(MAX(reihenfolge), 0) + 1, ? FROM ausrueckung_noten WHERE ausrueckung_id = ?", [$id, $notenId, $x['anzahl'], $id]);
                $da[$notenId] = $x['anzahl'];
                $geaendert = true;
            } elseif (($alt !== null || $immer) && (int)$da[$notenId] !== $x['anzahl']) {
                $db->execute("UPDATE ausrueckung_noten SET anzahl = ? WHERE ausrueckung_id = ? AND noten_id = ?", [$x['anzahl'], $id, $notenId]);
                $geaendert = true;
            }
        }
        // Im BMV seit dem letzten Abgleich entfernt
        $bleibt = array_filter(array_map([self::class, 'notenId'], $neu));
        foreach (array_diff_key($alt ?? [], $neu) as $x) {
            $notenId = self::notenId($x);
            if ($notenId && isset($da[$notenId]) && !in_array($notenId, $bleibt, true)) {
                $db->execute("DELETE FROM ausrueckung_noten WHERE ausrueckung_id = ? AND noten_id = ?", [$id, $notenId]);
                $geaendert = true;
            }
        }
        return $geaendert;
    }

    private static ?array $noten = null;

    /** Stück aus dem BMV (nr, titel, adresse) im Notenarchiv finden: AKM-Werk, Titel (bei mehreren mit gleicher BMV-Nummer), BMV-Nummer mit ähnlichem Titel */
    private static function notenId(array $x): ?int {
        if (self::$noten === null) {
            self::$noten = ['akm' => [], 'titel' => [], 'nr' => []];
            foreach (self::db()->fetchAll("SELECT id, titel, bmv_nummer, akm_adresse, akm_titel FROM noten ORDER BY id") as $n) {
                if ($n['akm_adresse']) self::$noten['akm'][$n['akm_adresse']] ??= (int)$n['id'];
                foreach (array_unique([BmvProben::normal($n['titel']), BmvProben::normal((string)$n['akm_titel'])]) as $k) if ($k !== '') self::$noten['titel'][$k][] = $n;
                if (trim((string)$n['bmv_nummer']) !== '') self::$noten['nr'][trim($n['bmv_nummer'])][] = $n;
            }
        }
        if ($x['adresse'] !== '' && isset(self::$noten['akm'][$x['adresse']])) return self::$noten['akm'][$x['adresse']];
        $gleich = self::$noten['titel'][BmvProben::normal($x['titel'])] ?? [];
        foreach ($gleich as $n) if ($x['nr'] !== '' && trim((string)$n['bmv_nummer']) === $x['nr']) return (int)$n['id'];
        if ($gleich) return (int)$gleich[0]['id'];
        foreach ($x['nr'] !== '' ? (self::$noten['nr'][$x['nr']] ?? []) : [] as $n) {
            if (BmvProben::aehnlich($n['titel'], $x['titel']) >= 0.6) return (int)$n['id'];
        }
        return null;
    }

    // ── Syncopa → BMV ────────────────────────────────────────────────────

    private static function uebertragen(BmvApi $api, array $bmv, array $vorlagen, array &$e): void {
        $db = self::db();
        $je = array_column($bmv, null, 'id');
        $offen = $db->fetchAll("SELECT * FROM ausrueckungen WHERE bmv_offen = 1 AND (bmv_versuch_am IS NULL OR bmv_versuch_am < DATE_SUB(NOW(), INTERVAL " . (int)self::PAUSE . " SECOND))
            ORDER BY start_datum, id LIMIT " . (int)self::JE_LAUF);
        foreach ($offen as $t) {
            $id = (int)$t['id'];
            $b  = $t['bmv_proben_id'] ? ($je[$t['bmv_proben_id']] ?? null) : null;
            try {
                if (!$t['bmv_senden']) {
                    self::zurueckziehen($api, $t, $b, $e);
                    continue;
                }
                if ($t['akm_gemeldet_am'] || ($b && $b['akm_gemeldet']) || (!$b && $t['status'] === 'abgesagt')) {
                    $db->execute("UPDATE ausrueckungen SET bmv_offen = 0, bmv_fehler = NULL WHERE id = ?", [$id]);
                    continue;
                }
                // Vor dem Senden zurücksetzen: Wird währenddessen weiter geändert, bleibt die neue Vormerkung erhalten
                $db->execute("UPDATE ausrueckungen SET bmv_offen = 0, bmv_versuch_am = NOW() WHERE id = ?", [$id]);
                $soll = $b ? self::geaenderterEintrag($t, $b, $vorlagen) : self::neuerEintrag($t, $vorlagen);
                if ($soll !== null) {
                    $antwort = $api->probeSenden($soll + ['pcAnmeldename' => 'Syncopa'], $b['id'] ?? null);
                    $b = BmvProben::eintrag($antwort);
                    $db->execute("UPDATE ausrueckungen SET bmv_proben_id = ?, bmv_stand = ?, bmv_uebertragen_am = NOW() WHERE id = ?",
                        [$b['id'], json_encode(self::bmvStand($b), JSON_UNESCAPED_UNICODE), $id]);
                    $e['gesendet']++;
                    if (!$db->fetchOne("SELECT 1 FROM ausrueckungen WHERE id = ?", [$id])) { // während der Übertragung in Syncopa gelöscht
                        $db->execute("INSERT INTO bmv_proben_geloescht (bmv_id, titel, offen) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE offen = 1",
                            [$b['id'], date('d.m.Y', strtotime($t['start_datum'])) . ' ' . mb_substr($t['titel'], 0, 230)]);
                        continue;
                    }
                    self::kontrolle($antwort, $soll);
                }
                $db->execute("UPDATE ausrueckungen SET bmv_fehler = NULL, bmv_versuch_am = NULL WHERE id = ?", [$id]);
            } catch (\Throwable $f) {
                $db->execute("UPDATE ausrueckungen SET bmv_offen = 1, bmv_versuch_am = NOW(), bmv_fehler = ? WHERE id = ?", [mb_substr($f->getMessage(), 0, 500), $id]);
                $e['fehler'][] = date('d.m.Y', strtotime($t['start_datum'])) . ' ' . $t['titel'] . ': ' . $f->getMessage();
            }
        }
    }

    /** Haken „In den BMV übertragen“ entfernt: den Eintrag im BMV löschen, die Ausrückung in Syncopa bleibt */
    private static function zurueckziehen(BmvApi $api, array $t, ?array $b, array &$e): void {
        $db = self::db();
        $id = (int)$t['id'];
        if ($b && $b['akm_gemeldet']) {
            $db->execute("UPDATE ausrueckungen SET bmv_offen = 0, bmv_fehler = NULL, bmv_versuch_am = NULL, bmv_senden = 1 WHERE id = ?", [$id]);
            $e['fehler'][] = date('d.m.Y', strtotime($t['start_datum'])) . ' ' . $t['titel'] . ': im BMV nicht gelöscht, weil schon an die AKM gemeldet';
            return;
        }
        $db->execute("UPDATE ausrueckungen SET bmv_offen = 0, bmv_versuch_am = NOW() WHERE id = ?", [$id]);
        if ($t['bmv_proben_id']) {
            $api->probeLoeschen($t['bmv_proben_id']);
            $e['geloescht']++;
        }
        $db->execute("UPDATE ausrueckungen SET bmv_proben_id = NULL, bmv_stand = NULL, bmv_uebertragen_am = NULL, bmv_fehler = NULL, bmv_versuch_am = NULL WHERE id = ?", [$id]);
    }

    /** In Syncopa gelöschte Ausrückungen auch im BMV löschen. Was inzwischen an die AKM gemeldet ist, bleibt stehen. */
    private static function loeschen(BmvApi $api, array $bmv, array &$e): void {
        $db = self::db();
        $je = array_column($bmv, null, 'id');
        foreach ($db->fetchAll("SELECT * FROM bmv_proben_geloescht WHERE offen = 1 AND (versuch_am IS NULL OR versuch_am < DATE_SUB(NOW(), INTERVAL " . (int)self::PAUSE . " SECOND))
            ORDER BY geloescht_am LIMIT " . (int)self::JE_LAUF) as $g) {
            $b = $je[$g['bmv_id']] ?? null;
            try {
                if ($b && $b['akm_gemeldet']) {
                    $db->execute("UPDATE bmv_proben_geloescht SET offen = 0 WHERE bmv_id = ?", [$g['bmv_id']]);
                    $e['fehler'][] = $g['titel'] . ': im BMV nicht gelöscht, weil schon an die AKM gemeldet';
                    continue;
                }
                // Auch wenn er in der (zu Beginn geholten) Liste fehlt: Er kann in diesem Lauf entstanden sein
                $api->probeLoeschen($g['bmv_id']);
                $db->execute("UPDATE bmv_proben_geloescht SET offen = 0, fehler = NULL WHERE bmv_id = ?", [$g['bmv_id']]);
                $e['geloescht']++;
            } catch (\Throwable $f) {
                $db->execute("UPDATE bmv_proben_geloescht SET versuch_am = NOW(), fehler = ? WHERE bmv_id = ?", [mb_substr($f->getMessage(), 0, 500), $g['bmv_id']]);
                $e['fehler'][] = $g['titel'] . ': im BMV nicht gelöscht (' . $f->getMessage() . ')';
            }
        }
    }

    /** Hat der BMV gespeichert, was gesendet wurde? */
    private static function kontrolle(array $ist, array $soll): void {
        foreach (['v_DATUM', 'v_ZEIT_V', 'v_ZEIT_B', 'bezeichnung', 'p_V_Art', 'anz_Teilnehmer', 'ausrueckungsTeilnehmer', 'ausrueckungsStuecke', 'akM_PFL', 'kopfquote'] as $f) {
            $a = $ist[$f] ?? null; $b = $soll[$f] ?? null;
            if (is_string($a)) $a = trim($a);
            if (is_string($b)) $b = trim($b);
            if (($a ?: null) != ($b ?: null)) throw new RuntimeException('Der BMV hat „' . $f . '“ anders gespeichert als gesendet.');
        }
    }

    /** [ausrueckungsart, p_V_Art] */
    private static function art(array $t): array {
        if ($t['typ'] === 'Probe') {
            $klang = $t['formation_id'] ? self::db()->fetchOne("SELECT bmv_klangkoerper k FROM formationen WHERE id = ?", [(int)$t['formation_id']])['k'] ?? 'gesamt' : 'gesamt';
            if ($klang === 'ensemble') return ['P', 'Ensembleprobe'];
            return ['P', ($klang === 'jugend' ? 'Jugendorchester ' : 'Gesamtorchester ') . ($t['probenart'] === 'teil' ? 'Teilprobe' : 'Vollprobe')];
        }
        $anlass = $t['bmv_anlass'] ?: ($t['typ'] === 'Sonstiges' ? 'keine' : BmvJahresbericht::anlassStandard($t['typ']));
        if ($anlass === 'keine') return ['S', 'Zusammenkünfte']; // zählt nicht als Ausrückung
        return ['V', BmvProben::ANLASS_BMV[$anlass] ?? BmvProben::ANLASS_BMV['sonstig']];
    }

    private static function zeiten(array $t): array {
        return [BmvProben::ohneUhrzeit($t) ? null : substr($t['start_datum'], 11, 5), $t['ende_datum'] && !$t['ganztaegig'] ? substr($t['ende_datum'], 11, 5) : null];
    }

    private static function neuerEintrag(array $t, array $vorlagen): array {
        [$art, $artText] = self::art($t);
        [$von, $bis] = self::zeiten($t);
        $gruppe = $vorlagen['gruppen'][$art] ?? $vorlagen['gruppen']['P'] ?? ['', null];
        $teilnehmer = self::gemeldet((int)$t['id']) ? self::teilnehmer((int)$t['id'], [], $vorlagen, $art === 'S') : [];
        $n = [
            'v_DATUM' => substr($t['start_datum'], 0, 10) . 'T00:00:00', 'v_ZEIT_V' => $von, 'v_ZEIT_B' => $bis,
            'ensemble_Gruppe' => $gruppe[0], 'probengruppen_ID' => $gruppe[1],
            'ausrueckungsart' => $art, 'p_V_Art' => $artText, 'bezeichnung' => mb_substr($t['titel'], 0, 150),
        ] + self::ort($t) + self::veranstalter($t) + [
            'akM_PFL' => $art === 'V' ? (bool)$t['akm_pflichtig'] : null,
            'kopfquote' => $art === 'V' ? $t['akm_pflichtig'] && $t['akm_kopfquote'] : null,
            'akM_Meldung' => null, 'akM_Meldedatum' => null, 'anmerkung' => null,
            'ausrueckungsTeilnehmer' => $teilnehmer ? self::json($teilnehmer) : null, 'anz_Teilnehmer' => self::anwesend($teilnehmer),
            'ausrueckungsStuecke' => $art === 'V' && ($s = self::stuecke((int)$t['id'], [])) ? self::json($s) : null,
            'verein_id' => $vorlagen['verein_id'], 'inTermin' => false, 'abgesagt' => 0,
        ];
        $n['arbeitsstunden'] = self::arbeitsstunden($n);
        return $n;
    }

    /** Vollständiger Eintrag mit dem Stand aus Syncopa, oder null, wenn im BMV schon alles stimmt */
    private static function geaenderterEintrag(array $t, array $b, array $vorlagen): ?array {
        $roh = $b['roh'];
        $n = $roh;
        $setze = function (array $werte) use (&$n): void {
            foreach ($werte as $k => $w) {
                $alt = $n[$k] ?? null;
                if ((is_string($alt) ? trim($alt) : $alt ?? '') !== (is_string($w) ? trim($w) : $w ?? '')) $n[$k] = $w;
            }
        };
        $id = (int)$t['id'];
        $setze(['bezeichnung' => mb_substr($t['titel'], 0, 150)]);
        // Mehrtägig: Der BMV-Eintrag kann einen Auftritt an einem der Tage beschreiben, dann bleiben Tag und Zeit
        if (!TerminZeitraum::mehrtaegig($t['start_datum'], $t['ende_datum'], $t['ganztaegig']) || !BmvProben::amSelbenTag($b, $t)) {
            [$von, $bis] = self::zeiten($t);
            $setze(['v_DATUM' => substr($t['start_datum'], 0, 10) . 'T00:00:00'] + ($von ? ['v_ZEIT_V' => $von] : []) + ($bis ? ['v_ZEIT_B' => $bis] : []));
        }
        // Art: Sitzungen bleiben Sitzungen, sonst gilt der Typ; der Anlass nur, wenn er in Syncopa gewählt ist
        [$art, $artText] = self::art($t);
        $gewaehlt = $t['typ'] === 'Probe' ? $t['probenart'] : $t['bmv_anlass'];
        if ($art !== $b['art'] && $b['art'] !== 'S' && !BmvProben::artPasst($b, $t['typ'])) $setze(['ausrueckungsart' => $art, 'p_V_Art' => $artText]);
        elseif ($art === $b['art'] && $art !== 'S' && $gewaehlt) $setze(['p_V_Art' => $artText]);

        if (trim((string)$t['ort']) !== '') $setze(['bez_Veranstaltungslokal' => mb_substr(trim($t['ort']), 0, 150)]);
        if (Ausrueckung::adresse($t) !== '') $setze(array_slice(self::ort($t), 1, null, true));
        if (($n['ausrueckungsart'] ?? '') === 'V') {
            if (trim((string)$t['veranstalter']) !== '') $setze(self::veranstalter($t));
            if ($t['akm_pflichtig'] !== null) {
                if ((bool)$t['akm_pflichtig'] !== !empty($roh['akM_PFL'])) $n['akM_PFL'] = (bool)$t['akm_pflichtig'];
                $kq = $t['akm_pflichtig'] && $t['akm_kopfquote'];
                if ($kq !== !empty($roh['kopfquote'])) $n['kopfquote'] = $kq;
            }
            $altSt = self::liste($roh['ausrueckungsStuecke'] ?? null);
            $st = self::stuecke($id, $altSt);
            if ($st !== $altSt) $n['ausrueckungsStuecke'] = $st ? self::json($st) : null;
        }
        if (($t['status'] === 'abgesagt') !== $b['abgesagt']) $n['abgesagt'] = $t['status'] === 'abgesagt' ? 1 : 0;
        if (self::gemeldet($id)) {
            $altTn = self::liste($roh['ausrueckungsTeilnehmer'] ?? null);
            $tn = self::teilnehmer($id, $altTn, $vorlagen, ($n['ausrueckungsart'] ?? '') === 'S');
            if ($tn !== $altTn) { $n['ausrueckungsTeilnehmer'] = self::json($tn); $n['anz_Teilnehmer'] = self::anwesend($tn); }
        }
        if ($n === $roh) return null;
        if (($n['anz_Teilnehmer'] ?? null) !== ($roh['anz_Teilnehmer'] ?? null) || ($n['v_ZEIT_V'] ?? null) !== ($roh['v_ZEIT_V'] ?? null) || ($n['v_ZEIT_B'] ?? null) !== ($roh['v_ZEIT_B'] ?? null)) {
            $n['arbeitsstunden'] = self::arbeitsstunden($n);
        }
        unset($n['pcAnmeldename']);
        return $n;
    }

    /** Veranstaltungsort: Bezeichnung, Straße, PLZ und Ort */
    private static function ort(array $t): array {
        $w = fn(string $k) => trim((string)$t[$k]) !== '' ? mb_substr(trim($t[$k]), 0, 150) : null;
        return ['bez_Veranstaltungslokal' => $w('ort'), 'l_STRASSE' => $w('adresse'), 'l_PLTZ' => $w('adresse_plz'), 'l_ORT' => $w('adresse_ort')];
    }

    private static function veranstalter(array $t): array {
        $w = fn($x) => trim((string)$x) !== '' ? trim((string)$x) : null;
        return ['bez_Veranstalter' => $w($t['veranstalter']), 'v_STRASSE' => $w($t['veranstalter_strasse']), 'v_PLTZ' => $w($t['veranstalter_plz']), 'v_ORT' => $w($t['veranstalter_ort'])];
    }

    /** Anwesenheitsliste mit den Angaben, die der BMV braucht */
    private static function mitglieder(int $ausrueckungId): array {
        return self::db()->fetchAll(
            "SELECT an.status, an.grund, m.id, m.bmv_id, m.nachname, m.vorname, m.geburtsdatum, it.name instrument, mi.stimme, COALESCE(r.bmv_code, rm.bmv_code) register
             FROM anwesenheit an
             JOIN (SELECT mitglied_id, MAX(id) id FROM anwesenheit WHERE ausrueckung_id = ? GROUP BY mitglied_id) x ON x.id = an.id
             JOIN mitglieder m ON m.id = an.mitglied_id
             LEFT JOIN mitglied_instrumente mi ON mi.id = (SELECT y.id FROM mitglied_instrumente y WHERE y.mitglied_id = m.id
                 ORDER BY (y.bis_datum IS NULL OR y.bis_datum >= CURDATE()) DESC, y.hauptinstrument DESC, y.seit_datum DESC, y.id DESC LIMIT 1)
             LEFT JOIN instrument_typen it ON it.id = mi.instrument_typ_id
             LEFT JOIN register r ON r.id = it.register_id
             LEFT JOIN register rm ON rm.id = m.register_id
             ORDER BY m.nachname, m.vorname", [$ausrueckungId]);
    }

    /** Gibt es mindestens eine Zu- oder Absage? Ohne sie wird keine Teilnehmerliste gesendet. */
    private static function gemeldet(int $ausrueckungId): bool {
        return (bool)self::db()->fetchOne("SELECT 1 FROM anwesenheit WHERE ausrueckung_id = ? AND status NOT IN ('keine_antwort', 'ungewiss') LIMIT 1", [$ausrueckungId]);
    }

    /**
     * Teilnehmerliste für den BMV: alle aus der Anwesenheitsliste. Von der vorhandenen Liste ($alt) bleiben Instrument, Stimme, Funktion
     * und wer in Syncopa kein Mitglied ist (Gäste). Neue bekommen die Angaben vom letzten BMV-Eintrag des Mitglieds, sonst aus Syncopa.
     */
    private static function teilnehmer(int $id, array $alt, array $vorlagen, bool $sitzung): array {
        $status = $daten = [];
        foreach (self::mitglieder($id) as $m) {
            $nr = BmvProben::mitgliedNr($m['bmv_id']);
            if ($nr === '') continue; // nicht im BMV
            $status[$nr] = BmvProben::statusAusAnwesenheit($m['status'], $m['grund']);
            $daten[$nr] = $m;
        }
        $bekannt = array_flip(array_map(fn($m) => BmvProben::mitgliedNr($m['bmv_id']), self::db()->fetchAll("SELECT bmv_id FROM mitglieder WHERE bmv_id IS NOT NULL")));
        $liste = [];
        foreach ($alt as $x) {
            $nr = BmvProben::mitgliedNr($x['M_NR'] ?? null);
            if (isset($status[$nr])) {
                // „Verspätet“ gibt es nur im BMV und zählt als anwesend
                if (!($status[$nr] === 'A' && ($x['STATUS'] ?? '') === 'V')) $x['STATUS'] = $status[$nr];
                unset($daten[$nr]);
            } elseif (isset($bekannt[$nr])) {
                continue; // in Syncopa nicht mehr auf der Liste
            }
            $liste[] = $x;
        }
        foreach ($daten as $nr => $m) {
            if ($sitzung && in_array($m['status'], ['keine_antwort', 'ungewiss'], true)) continue; // Sitzung: nur, wer dabei ist oder abgesagt hat
            $x = $vorlagen['mitglieder'][$nr] ?? array_filter(['M_NR' => (string)$m['bmv_id'], 'Instrument' => $m['instrument'], 'Stimme' => $m['stimme'],
                'Register_ID' => $m['register'] !== null ? (int)$m['register'] : null], fn($w) => $w !== null && $w !== '');
            $x['ZUNAME'] = $m['nachname'];
            $x['VORNAME'] = $m['vorname'];
            if ($m['geburtsdatum']) $x['GebDat'] = $m['geburtsdatum'] . 'T00:00:00';
            $x['STATUS'] = $status[$nr];
            $liste[] = array_merge(array_intersect_key(array_flip(['M_NR', 'TITEL', 'ZUNAME', 'VORNAME', 'TITELN', 'GebDat', 'Instrument', 'Stimme', 'Funktion', 'Gast', 'STATUS', 'Register_ID']), $x), $x);
        }
        return $liste;
    }

    private static function anwesend(array $liste): int {
        return count(array_filter($liste, fn($x) => ($x['STATUS'] ?? '') === 'A'));
    }

    /**
     * Stückliste für den BMV: alle aus dem Programm. Von der vorhandenen Liste ($alt) bleiben nur Stücke, die es in Syncopas Notenarchiv
     * nicht gibt – die übrigen kamen beim Abgleich ins Programm, fehlen sie dort, wurden sie entfernt.
     */
    private static function stuecke(int $id, array $alt): array {
        $name = fn($s) => trim((string)preg_replace('/\s*,\s*/', ' ', (string)$s)); // „LAMPRECHT, ERNST“ → „LAMPRECHT ERNST“
        $programm = array_column(self::db()->fetchAll("SELECT an.anzahl, n.* FROM ausrueckung_noten an JOIN noten n ON n.id = an.noten_id
            WHERE an.ausrueckung_id = ? ORDER BY an.reihenfolge, an.id", [$id]), null, 'id');
        $liste = [];
        $ausNoten = function (array $n) use ($name): array {
            $werk = AkmWerke::werknummer($n['akm_nummer']);
            return ['ST_NR' => (string)($n['bmv_nummer'] ?: $werk), 'M_TITEL' => $n['akm_titel'], 'Komponist' => $name($n['akm_komponist']), 'Bearbeiter' => $name($n['akm_arrangeur']),
                'VERLAG' => (string)$n['verlag'], 'EINSTUF' => '', 'Werknummer' => $werk, 'Adresse' => $n['akm_adresse'], 'anzgespielt' => (int)$n['anzahl']];
        };
        foreach ($alt as $x) {
            $notenId = self::notenId(['nr' => trim((string)($x['ST_NR'] ?? '')), 'titel' => trim((string)($x['M_TITEL'] ?? '')), 'adresse' => trim((string)($x['Adresse'] ?? ''))]);
            if ($notenId === null) { $liste[] = $x; continue; }
            if (!isset($programm[$notenId])) continue;
            $n = $programm[$notenId];
            if ($n['akm_adresse'] && trim((string)($x['Adresse'] ?? '')) !== $n['akm_adresse']) {
                $x = array_replace($x, $ausNoten($n), array_filter(['ST_NR' => $x['ST_NR'] ?? '', 'VERLAG' => $x['VERLAG'] ?? '', 'EINSTUF' => $x['EINSTUF'] ?? '']));
            } elseif ((int)($x['anzgespielt'] ?? 1) !== (int)$n['anzahl']) {
                $x['anzgespielt'] = (int)$n['anzahl'];
            }
            $liste[] = $x;
            unset($programm[$notenId]);
        }
        foreach ($programm as $n) if ($n['akm_adresse']) $liste[] = $ausNoten($n);
        return $liste;
    }

    // ── Hilfen ───────────────────────────────────────────────────────────

    /** Aus den vorhandenen BMV-Einträgen: letzte Angaben je Mitglied, übliche Gruppe je Art, Vereinsnummer */
    private static function vorlagen(array $bmv): array {
        $v = ['mitglieder' => [], 'gruppen' => [], 'verein_id' => null];
        $zaehl = [];
        foreach ($bmv as $b) { // nach Datum sortiert: der letzte Eintrag gewinnt
            $r = $b['roh'];
            $v['verein_id'] ??= $r['verein_id'] ?? null;
            foreach (self::liste($r['ausrueckungsTeilnehmer'] ?? null) as $x) if (($nr = BmvProben::mitgliedNr($x['M_NR'] ?? null)) !== '') $v['mitglieder'][$nr] = $x;
            if (!empty($r['probengruppen_ID'])) {
                $k = trim((string)$r['ensemble_Gruppe']) . "\0" . $r['probengruppen_ID'];
                $zaehl[$b['art']][$k] = ($zaehl[$b['art']][$k] ?? 0) + 1;
            }
        }
        foreach ($zaehl as $art => $k) { arsort($k); $v['gruppen'][$art] = explode("\0", array_key_first($k)); }
        return $v;
    }

    /** Anwesende × Dauer in Stunden, gerundet (wie im BMV); ohne Zeiten null */
    private static function arbeitsstunden(array $n): ?int {
        if (empty($n['v_ZEIT_V']) || empty($n['v_ZEIT_B'])) return null;
        $dauer = strtotime('2000-01-01 ' . $n['v_ZEIT_B']) - strtotime('2000-01-01 ' . $n['v_ZEIT_V']);
        if ($dauer < 0) $dauer += 86400; // über Mitternacht
        return (int)round((int)($n['anz_Teilnehmer'] ?? 0) * $dauer / 3600);
    }

    private static function liste($json): array {
        $l = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        return is_array($l) ? array_values(array_filter($l, 'is_array')) : [];
    }

    private static function json(array $liste): string {
        return (string)json_encode(array_values($liste), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ── Anzeige ──────────────────────────────────────────────────────────

    /** Was bei einer Ausrückung mit AKM-Programmmeldepflicht noch fehlt */
    public static function fehltFuerAkm(array $t): array {
        if (!$t['akm_pflichtig'] || $t['typ'] === 'Probe') return [];
        $f = [];
        if (!$t['bmv_senden']) $f[] = 'Haken „In den BMV übertragen“';
        if (trim((string)$t['veranstalter']) === '') $f[] = 'Veranstalter';
        if (!$t['ende_datum'] || BmvProben::ohneUhrzeit($t)) $f[] = 'Beginn und Ende';
        if (trim((string)$t['ort']) === '') $f[] = 'Ort';
        if (!self::db()->fetchOne("SELECT 1 FROM ausrueckung_noten WHERE ausrueckung_id = ? LIMIT 1", [(int)$t['id']])) $f[] = 'gespielte Stücke';
        return $f;
    }
}
