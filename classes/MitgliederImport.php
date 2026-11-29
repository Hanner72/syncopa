<?php
// classes/MitgliederImport.php
// Mitglieder aus einer Tabelle (CSV aus Excel bzw. aus dem Mitglieder-Export, oder eingefügter Text) übernehmen.
//
// Ablauf: lesen() → vorschau() (nichts wird geschrieben) → importieren() in einer Transaktion.
// - Spalten werden an der Überschrift erkannt (siehe SPALTEN), Trennzeichen ; , oder Tabulator, UTF-8 oder Windows-1252.
// - Name in einer Spalte („Nachname Vorname“) wird zerlegt; Titel davor (Pater, Dr. …) und Klammern („(Palfau 16)“) werden erkannt.
// - Vorhandene Mitglieder (gleicher Name, bei bekanntem Geburtsdatum auch gleiches Datum) werden nicht doppelt angelegt;
//   auf Wunsch werden bei ihnen leere Felder ergänzt und – ohne laufende Mitgliedsart – die Mitgliedsart gesetzt.
// - Mitgliedsnummern: Option „nummern“ – 'neu' (Standard): fortlaufend aus dem Nummernkreis dieser Installation;
//   'datei': aus der Datei, wenn frei, sonst ebenfalls aus dem Nummernkreis.

class MitgliederImport {

    /** Feld => erkannte Überschriften (klein, ohne Leer-/Sonderzeichen, ß → ss) */
    public const SPALTEN = [
        'mitgliedsnummer' => ['mitgliedsnummer', 'mitgliedsnr', 'mitgliednr', 'nummer', 'nr'],
        'titel'           => ['titel'],
        'nachname'        => ['nachname', 'familienname', 'zuname'],
        'vorname'         => ['vorname'],
        'name'            => ['name', 'mitglied', 'person'],
        'geschlecht'      => ['geschlecht'],
        'geburtsdatum'    => ['geburtsdatum', 'geboren', 'gebdatum', 'geburtstag'],
        'strasse'         => ['strasse', 'adresse', 'anschrift'],
        'ortsteil'        => ['ortsteil', 'ortschaft'],
        'plz'             => ['plz', 'postleitzahl'],
        'ort'             => ['ort', 'wohnort', 'gemeinde'],
        'land'            => ['land'],
        'telefon'         => ['telefon', 'tel', 'festnetz'],
        'mobil'           => ['mobil', 'handy', 'mobiltelefon'],
        'email'           => ['email', 'mail'],
        'mitgliedsart'    => ['mitgliedsart', 'art'],
        'eintritt'        => ['eintritt', 'eintrittsdatum', 'eingetreten', 'mitgliedseit'],
        'notizen'         => ['notizen', 'notiz', 'bemerkung', 'bemerkungen', 'infos', 'info', 'anmerkung'],
    ];

    /** Anzeigenamen der Felder */
    public const NAMEN = [
        'mitgliedsnummer' => 'Mitgliedsnummer', 'titel' => 'Titel', 'nachname' => 'Nachname', 'vorname' => 'Vorname',
        'name' => 'Name (Nachname Vorname)', 'geschlecht' => 'Geschlecht', 'geburtsdatum' => 'Geburtsdatum',
        'strasse' => 'Straße', 'ortsteil' => 'Ortsteil', 'plz' => 'PLZ', 'ort' => 'Ort', 'land' => 'Land',
        'telefon' => 'Telefon', 'mobil' => 'Mobil', 'email' => 'E-Mail', 'mitgliedsart' => 'Mitgliedsart',
        'eintritt' => 'Eintritt', 'notizen' => 'Notizen',
    ];

    /** Titel, die vor dem Namen stehen können */
    private const TITEL = ['Pater', 'BM', 'Bgm.', 'Dr.', 'Mag.', 'Ing.', 'DI', 'Dipl.-Ing.', 'Prof.', 'Pfarrer', 'Mag.a', 'Dr.in'];

    /** Höchstens so viele Zeilen auf einmal */
    public const MAX_ZEILEN = 3000;

    // ------------------------------------------------------------------------------------------------
    // Lesen
    // ------------------------------------------------------------------------------------------------

    /**
     * Liest den Text einer Tabelle. Liefert ['spalten' => [index => feld], 'unbekannt' => [Überschriften],
     * 'zeilen' => [[feld => wert, '_zeile' => Nr.]]]. Wirft RuntimeException mit verständlicher Meldung.
     */
    public static function lesen(string $inhalt): array {
        $inhalt = preg_replace('/^\xEF\xBB\xBF/', '', $inhalt);
        if (!mb_check_encoding($inhalt, 'UTF-8')) {
            $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
        }
        $inhalt = str_replace(["\r\n", "\r"], "\n", $inhalt);
        if (trim($inhalt) === '') {
            throw new RuntimeException('Die Datei bzw. der Text ist leer.');
        }

        // Trennzeichen an der Überschrift erkennen
        $ersteZeile = strtok($inhalt, "\n");
        $trenner = "\t";
        $meist = -1;
        foreach (["\t", ';', ','] as $t) {
            $n = substr_count($ersteZeile, $t);
            if ($n > $meist) { $meist = $n; $trenner = $t; }
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $inhalt);
        rewind($stream);

        $kopf = fgetcsv($stream, 0, $trenner, '"', '') ?: [];
        $spalten = [];
        $unbekannt = [];
        foreach ($kopf as $i => $ueberschrift) {
            $feld = self::feldZuUeberschrift((string)$ueberschrift);
            if ($feld !== null && !in_array($feld, $spalten, true)) {
                $spalten[$i] = $feld;
            } elseif (trim((string)$ueberschrift) !== '') {
                $unbekannt[] = trim((string)$ueberschrift);
            }
        }
        $hatName = in_array('name', $spalten, true) || in_array('nachname', $spalten, true);
        if (!$hatName) {
            throw new RuntimeException('In der ersten Zeile fehlt eine Überschrift „Nachname“ (mit „Vorname“) oder „Name“. '
                . 'Erkannt werden: ' . implode(', ', array_values(self::NAMEN)) . '.');
        }

        $zeilen = [];
        $nr = 1;
        while (($werte = fgetcsv($stream, 0, $trenner, '"', '')) !== false) {
            $nr++;
            if ($werte === [null] || !array_filter($werte, fn($w) => trim((string)$w) !== '')) continue;
            $z = ['_zeile' => $nr];
            foreach ($spalten as $i => $feld) {
                $z[$feld] = trim(preg_replace('/\s+/u', ' ', (string)($werte[$i] ?? '')));
            }
            $zeilen[] = $z;
            if (count($zeilen) > self::MAX_ZEILEN) {
                throw new RuntimeException('Zu viele Zeilen – höchstens ' . self::MAX_ZEILEN . ' auf einmal.');
            }
        }
        fclose($stream);
        if (!$zeilen) {
            throw new RuntimeException('Unter der Überschrift stehen keine Zeilen.');
        }
        return ['spalten' => $spalten, 'unbekannt' => $unbekannt, 'zeilen' => $zeilen];
    }

    private static function feldZuUeberschrift(string $ueberschrift): ?string {
        $k = mb_strtolower(trim($ueberschrift));
        $k = str_replace('ß', 'ss', $k);
        $k = preg_replace('/[^a-zäöü]/u', '', $k);
        foreach (self::SPALTEN as $feld => $namen) {
            if (in_array($k, $namen, true)) return $feld;
        }
        return null;
    }

    // ------------------------------------------------------------------------------------------------
    // Vorschau
    // ------------------------------------------------------------------------------------------------

    /**
     * Bereitet die Zeilen auf und ordnet vorhandene Mitglieder zu. Schreibt nichts.
     * $optionen: reihenfolge ('nachname_vorname'|'vorname_nachname'), standard_ort, standard_art (Code), art_ab (Y-m-d),
     *           nummern ('neu' = Nummernkreis dieser Installation | 'datei' = Nummer aus der Datei, wenn frei)
     * Jede Zeile bekommt: daten (fertige Felder), aktion ('neu'|'vorhanden'|'fehler'), hinweise [], vorhanden_id, art_code
     */
    public static function vorschau(array $gelesen, array $optionen): array {
        $db = Database::getInstance();
        $arten = Mitgliedsart::alle();
        $artNachName = [];
        foreach ($arten as $code => $a) $artNachName[mb_strtolower($a['name'])] = (int)$code;

        // Vorhandene Mitglieder nach Name
        $lokal = [];
        foreach ($db->fetchAll("SELECT id, mitgliedsnummer, vorname, nachname, geburtsdatum, mitgliedsart_code FROM mitglieder") as $m) {
            $lokal[self::schluessel($m['nachname'], $m['vorname'])][] = $m;
        }
        $vergebeneNummern = array_flip(array_column($db->fetchAll("SELECT mitgliedsnummer FROM mitglieder WHERE mitgliedsnummer IS NOT NULL"), 'mitgliedsnummer'));
        $inDatei = [];

        $ergebnis = [];
        foreach ($gelesen['zeilen'] as $z) {
            $hinweise = [];
            $d = [];

            // Name
            if (($z['nachname'] ?? '') !== '') {
                $d['nachname'] = $z['nachname'];
                $d['vorname'] = $z['vorname'] ?? '';
                $d['titel'] = $z['titel'] ?? '';
                $zerlegt = ['strasse' => '', 'notiz' => ''];
            } else {
                $zerlegt = self::nameZerlegen($z['name'] ?? '', ($optionen['reihenfolge'] ?? '') === 'vorname_nachname');
                $d['nachname'] = $zerlegt['nachname'];
                $d['vorname'] = $zerlegt['vorname'];
                $d['titel'] = ($z['titel'] ?? '') !== '' ? $z['titel'] : $zerlegt['titel'];
            }

            foreach (['strasse', 'ortsteil', 'plz', 'ort', 'land', 'telefon', 'mobil', 'email', 'notizen'] as $f) {
                $d[$f] = $z[$f] ?? '';
            }
            if ($d['strasse'] === '' && $zerlegt['strasse'] !== '') $d['strasse'] = $zerlegt['strasse'];
            if ($zerlegt['notiz'] !== '') $d['notizen'] = trim($d['notizen'] . ($d['notizen'] !== '' ? '; ' : '') . $zerlegt['notiz']);
            if ($d['ort'] === '' && trim((string)($optionen['standard_ort'] ?? '')) !== '') $d['ort'] = trim($optionen['standard_ort']);
            if ($d['land'] === '') $d['land'] = 'Österreich';

            $d['geschlecht'] = self::geschlecht($z['geschlecht'] ?? '');
            $d['geburtsdatum'] = self::datum($z['geburtsdatum'] ?? '');
            if (($z['geburtsdatum'] ?? '') !== '' && $d['geburtsdatum'] === null) $hinweise[] = 'Geburtsdatum „' . $z['geburtsdatum'] . '“ nicht lesbar';

            // Eintritt: Spalte, sonst „eingetreten 2024“ in den Notizen
            $d['eintritt'] = self::datum($z['eintritt'] ?? '');
            if (($z['eintritt'] ?? '') !== '' && $d['eintritt'] === null) $hinweise[] = 'Eintritt „' . $z['eintritt'] . '“ nicht lesbar';
            if ($d['eintritt'] === null && preg_match('/eingetreten\s*(?:am\s*)?(\d{4})/iu', $d['notizen'], $m)) {
                $d['eintritt'] = $m[1] . '-01-01';
            }

            // Mitgliedsart: Spalte (Name oder Nummer), sonst Standard; „verstorben“/„ausgetreten“ → keine
            $artCode = (int)($optionen['standard_art'] ?? 0) ?: null;
            $artText = trim($z['mitgliedsart'] ?? '');
            if ($artText !== '') {
                if (ctype_digit($artText) && isset($arten[(int)$artText])) {
                    $artCode = (int)$artText;
                } elseif (isset($artNachName[mb_strtolower($artText)])) {
                    $artCode = $artNachName[mb_strtolower($artText)];
                } elseif (in_array(mb_strtolower($artText), ['ausgetreten', '–', '-'], true)) {
                    $artCode = null;
                } else {
                    $hinweise[] = 'Mitgliedsart „' . $artText . '“ unbekannt – ' . ($artCode ? 'Standard-Art' : 'keine Art');
                }
            }
            if (preg_match('/\b(verstorben|ausgetreten)\b/iu', $d['notizen'])) {
                $artCode = null;
                $hinweise[] = 'laut Notiz ' . (stripos($d['notizen'], 'verstorben') !== false ? 'verstorben' : 'ausgetreten') . ' – ohne Mitgliedsart';
            }
            $artAb = $d['eintritt'] ?? (self::datum($optionen['art_ab'] ?? '') ?? date('Y-m-d'));

            // Mitgliedsnummer
            $d['mitgliedsnummer'] = ($optionen['nummern'] ?? 'neu') === 'datei' ? ($z['mitgliedsnummer'] ?? '') : '';

            // Zuordnung
            $aktion = 'neu';
            $vorhanden = null;
            if ($d['nachname'] === '' || $d['vorname'] === '') {
                $aktion = 'fehler';
                $hinweise[] = $d['nachname'] === '' ? 'Nachname fehlt' : 'Vorname fehlt';
            } else {
                $kandidaten = $lokal[self::schluessel($d['nachname'], $d['vorname'])] ?? [];
                if ($d['geburtsdatum']) {
                    $kandidaten = array_filter($kandidaten, fn($m) => !$m['geburtsdatum'] || substr($m['geburtsdatum'], 0, 10) === $d['geburtsdatum']);
                }
                if ($kandidaten) {
                    $vorhanden = reset($kandidaten);
                    $aktion = 'vorhanden';
                }
                $sk = self::schluessel($d['nachname'], $d['vorname']) . '|' . $d['strasse'] . '|' . $d['geburtsdatum'];
                if (isset($inDatei[$sk])) {
                    $hinweise[] = 'gleicher Name schon in Zeile ' . $inDatei[$sk];
                }
                $inDatei[$sk] = $z['_zeile'];
            }
            if ($aktion === 'neu' && $d['mitgliedsnummer'] !== '' && isset($vergebeneNummern[$d['mitgliedsnummer']])) {
                $hinweise[] = 'Nummer ' . $d['mitgliedsnummer'] . ' ist vergeben – bekommt eine neue';
                $d['mitgliedsnummer'] = '';
            }
            if ($aktion === 'neu' && $d['mitgliedsnummer'] !== '') {
                $vergebeneNummern[$d['mitgliedsnummer']] = true;
            }

            $ergebnis[] = [
                'zeile'        => $z['_zeile'],
                'daten'        => $d,
                'aktion'       => $aktion,
                'vorhanden'    => $vorhanden ? ['id' => (int)$vorhanden['id'], 'nummer' => $vorhanden['mitgliedsnummer'],
                                                'art' => $vorhanden['mitgliedsart_code'] !== null ? (int)$vorhanden['mitgliedsart_code'] : null] : null,
                'art_code'     => $artCode,
                'art_ab'       => $artAb,
                'hinweise'     => $hinweise,
            ];
        }
        return $ergebnis;
    }

    /** „Nachname Vorname“ (bzw. umgekehrt) mit Titel davor und Klammer dahinter zerlegen */
    public static function nameZerlegen(string $name, bool $vornameZuerst = false): array {
        $strasse = '';
        $notiz = '';
        if (preg_match('/^(.*?)\s*\(([^)]*)\)\s*$/u', $name, $m)) {
            $name = $m[1];
            if (preg_match('/\d/', $m[2])) $strasse = trim($m[2]); else $notiz = trim($m[2]);
        }
        $name = preg_replace('/\s*-\s*/u', '-', trim($name));
        $teile = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $titel = [];
        while (count($teile) > 2 && in_array($teile[0], self::TITEL, true)) {
            $titel[] = array_shift($teile);
        }
        if ($titel || $vornameZuerst) {
            // Titel Vorname Nachname (bzw. Vorname … Nachname): Nachname ist das letzte Wort, Zusätze wie „jun.“ gehören zum Vornamen
            $zusatz = [];
            while (count($teile) > 2 && preg_match('/^(jun|sen|jr|sr)\.?$/i', end($teile))) array_unshift($zusatz, array_pop($teile));
            $nachname = (string)array_pop($teile);
            $vorname = trim(implode(' ', array_merge($teile, $zusatz)));
        } else {
            $nachname = (string)array_shift($teile);
            $vorname = implode(' ', $teile);
        }
        return ['nachname' => $nachname, 'vorname' => $vorname, 'titel' => implode(' ', $titel), 'strasse' => $strasse, 'notiz' => $notiz];
    }

    private static function schluessel(string $nachname, string $vorname): string {
        $n = fn($s) => preg_replace('/[\s\-]+/u', '', mb_strtolower(trim($s)));
        return $n($nachname) . '|' . $n($vorname);
    }

    /** 31.12.2020, 2020-12-31, 31.12.20 oder nur 2020 (→ 01.01.) */
    public static function datum(string $wert): ?string {
        $wert = trim($wert);
        if ($wert === '') return null;
        if (preg_match('/^\d{4}$/', $wert)) return $wert . '-01-01';
        foreach (['d.m.Y', 'Y-m-d', 'd.m.y', 'j.n.Y', 'Y-m-d H:i:s', 'd/m/Y'] as $format) {
            $d = DateTime::createFromFormat('!' . $format, $wert);
            if ($d && $d->format($format) === $wert) return $d->format('Y-m-d');
        }
        return null;
    }

    private static function geschlecht(string $wert): ?string {
        $w = mb_strtolower(trim($wert));
        if (in_array($w, ['m', 'männlich', 'mann', 'herr'], true)) return 'm';
        if (in_array($w, ['w', 'weiblich', 'frau', 'f'], true)) return 'w';
        if (in_array($w, ['d', 'divers'], true)) return 'd';
        return null;
    }

    // ------------------------------------------------------------------------------------------------
    // Übernehmen
    // ------------------------------------------------------------------------------------------------

    /**
     * Übernimmt die gewählten Zeilen der Vorschau in einer Transaktion.
     * $auswahl: Zeilennummern, die übernommen werden sollen (neu: anlegen, vorhanden: ergänzen).
     * Liefert ['neu' => n, 'ergaenzt' => n, 'uebersprungen' => n, 'nummern' => [von, bis]].
     */
    public static function importieren(array $vorschau, array $auswahl): array {
        $db = Database::getInstance();
        $nk = new Nummernkreis();
        $auswahl = array_flip(array_map('intval', $auswahl));
        $e = ['neu' => 0, 'ergaenzt' => 0, 'uebersprungen' => 0, 'nummern' => []];

        $db->beginTransaction();
        try {
            foreach ($vorschau as $z) {
                if ($z['aktion'] === 'fehler' || !isset($auswahl[(int)$z['zeile']])) {
                    $e['uebersprungen']++;
                    continue;
                }
                $d = $z['daten'];
                $leer = fn($w) => ($w === null || $w === '') ? null : $w;

                if ($z['aktion'] === 'vorhanden') {
                    $id = (int)$z['vorhanden']['id'];
                    // Nur leere Felder ergänzen – vorhandene Angaben (z. B. aus dem BMV) bleiben
                    $alt = $db->fetchOne("SELECT * FROM mitglieder WHERE id = ?", [$id]);
                    $setzen = [];
                    $werte = [];
                    foreach (['strasse' => 'strasse', 'ortsteil' => 'ortsteil', 'plz' => 'plz', 'ort' => 'ort', 'telefon' => 'telefon',
                              'mobil' => 'mobil', 'email' => 'email', 'geburtsdatum' => 'geburtsdatum', 'geschlecht' => 'geschlecht',
                              'titel' => 'bmv_titel'] as $feld => $spalte) {
                        if ($leer($d[$feld] ?? null) !== null && ($alt[$spalte] === null || $alt[$spalte] === '')) {
                            $setzen[] = "$spalte = ?";
                            $werte[] = $d[$feld];
                        }
                    }
                    if ($setzen) {
                        $werte[] = $id;
                        $db->execute("UPDATE mitglieder SET " . implode(', ', $setzen) . " WHERE id = ?", $werte);
                    }
                    if ($z['art_code'] && $alt['mitgliedsart_code'] === null) {
                        Mitgliedsart::setzen($id, (int)$z['art_code'], $z['art_ab']);
                    }
                    $e['ergaenzt']++;
                    continue;
                }

                $nummer = $d['mitgliedsnummer'] !== '' ? $d['mitgliedsnummer'] : $nk->naechsteNummer('mitglieder');
                $db->execute(
                    "INSERT INTO mitglieder (mitgliedsnummer, vorname, nachname, bmv_titel, geschlecht, geburtsdatum, strasse, ortsteil, plz, ort, land,
                                             telefon, mobil, email, eintritt_datum, status, notizen)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$nummer, $d['vorname'], $d['nachname'], $leer($d['titel']), $d['geschlecht'], $d['geburtsdatum'], $leer($d['strasse']),
                     $leer($d['ortsteil']), $leer($d['plz']), $leer($d['ort']), $leer($d['land']), $leer($d['telefon']), $leer($d['mobil']),
                     $leer($d['email']), $d['eintritt'], $z['art_code'] ? 'passiv' : 'ausgetreten', $leer($d['notizen'])]
                );
                $id = (int)$db->lastInsertId();
                if ($z['art_code']) {
                    Mitgliedsart::setzen($id, (int)$z['art_code'], $z['art_ab']);
                } else {
                    Mitgliedsart::aktualisieren($id);
                }
                $e['neu']++;
                $e['nummern'][] = $nummer;
            }
            $db->commit();
        } catch (\Throwable $ex) {
            $db->rollback();
            throw $ex;
        }
        return $e;
    }

    // ------------------------------------------------------------------------------------------------
    // Export (gleiche Spalten wie der Import, damit eine andere Syncopa-Installation ihn einlesen kann)
    // ------------------------------------------------------------------------------------------------

    public const EXPORT_SPALTEN = ['Mitgliedsnummer', 'Titel', 'Nachname', 'Vorname', 'Geschlecht', 'Geburtsdatum', 'Straße', 'Ortsteil',
                                   'PLZ', 'Ort', 'Land', 'Telefon', 'Mobil', 'E-Mail', 'Mitgliedsart', 'Eintritt', 'Notizen'];

    /** CSV (Semikolon, UTF-8 mit BOM – öffnet in Excel richtig) aus Mitglieder-Datensätzen von Mitglied::getAll() */
    public static function csv(array $mitglieder): string {
        $arten = Mitgliedsart::alle();
        $f = fopen('php://temp', 'r+');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, self::EXPORT_SPALTEN, ';', '"', '');
        $datum = fn($w) => $w ? date('d.m.Y', strtotime($w)) : '';
        foreach ($mitglieder as $m) {
            $art = $m['mitgliedsart_code'] !== null ? ($arten[(int)$m['mitgliedsart_code']]['name'] ?? (string)$m['mitgliedsart_code']) : 'ausgetreten';
            fputcsv($f, [
                $m['mitgliedsnummer'], $m['bmv_titel'] ?? '', $m['nachname'], $m['vorname'], $m['geschlecht'] ?? '', $datum($m['geburtsdatum'] ?? null),
                $m['strasse'] ?? '', $m['ortsteil'] ?? '', $m['plz'] ?? '', $m['ort'] ?? '', $m['land'] ?? '', $m['telefon'] ?? '', $m['mobil'] ?? '',
                $m['email'] ?? '', $art, $datum($m['eintritt_datum'] ?? null), str_replace(["\r", "\n"], ' ', (string)($m['notizen'] ?? '')),
            ], ';', '"', '');
        }
        rewind($f);
        $csv = stream_get_contents($f);
        fclose($f);
        return $csv;
    }
}
