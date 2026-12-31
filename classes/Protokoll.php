<?php
// classes/Protokoll.php
// Protokoll „Wer hat was gemacht?“ (Tabelle aktivitaetslog, Ansicht protokoll.php – nur Administratoren).
//
// Automatisch: Bei jeder ändernden Anfrage (POST usw.) merkt sich Database::query() jedes INSERT/UPDATE/DELETE
// (Tabelle, Art, Datensatz-Nummer). Am Ende der Anfrage wird daraus EIN Eintrag geschrieben – mit Benutzer, Seite,
// Bereich und einer lesbaren Beschreibung („Mitglied „Huber Max (Nr. 123)“ geändert“). Was in einer zurückgerollten Transaktion
// geschah, fällt wieder heraus. Inhalte (Werte, Passwörter) werden nie gespeichert, nur was betroffen war (Datensatz und Namen der geänderten Felder).
// Ausdrücklich: ereignis() für Dinge ohne Datenbank-Änderung (Anmeldung, Export, gesendete E-Mail …).
// Aufbewahrung: Einstellung protokoll_tage (Standard 365), ältere Einträge werden gelegentlich gelöscht.

class Protokoll {

    /** Tabellen, deren Änderungen nichts über Benutzer-Aktionen aussagen (Technik, Zähler, Live-Notenpult) */
    private const IGNORIEREN = ['aktivitaetslog', 'akm_werke', 'bmv_proben_geloescht', 'login_versuche', 'registrierungen', 'passwort_links', 'mail_spam_stand', 'mail_spam_protokoll', 'mail_spam_woerter', 'mail_spam_absender',
                                'probe_session', 'probe_session_spieler', 'probe_session_viewer', 'spiel_runden'];

    /** Lesbare Namen der Tabellen (Einzahl) */
    public const TABELLEN = [
        'mitglieder' => 'Mitglied', 'bmv_mitglied_daten' => 'Laufbahn-Eintrag', 'mitglied_instrumente' => 'Instrument beim Mitglied',
        'mitglied_formationen' => 'Formations-Zuordnung', 'mitgliedsarten' => 'Mitgliedsart', 'ausrueckungen' => 'Ausrückung',
        'ausrueckung_noten' => 'Stück bei Ausrückung', 'anwesenheit' => 'Anwesenheit', 'noten' => 'Noten', 'noten_dateien' => 'Notendatei',
        'noten_stimmen' => 'Stimme', 'notenbucher' => 'Notenbuch', 'notenbuch_noten' => 'Stück im Notenbuch', 'noten_annotationen' => 'Notiz in Noten',
        'noten_favoriten' => 'Noten-Favorit', 'noten_instrumente_pattern' => 'Instrument-Erkennung', 'instrumente' => 'Instrument',
        'instrument_wartungen' => 'Wartung', 'instrument_typen' => 'Instrumententyp', 'register' => 'Register',
        'kalender_termine' => 'Termin', 'feste' => 'Fest', 'fest_stationen' => 'Station', 'fest_station_tage' => 'Stationstag',
        'fest_mitarbeiter' => 'Fest-Mitarbeiter', 'fest_dienstplaene' => 'Dienst', 'fest_einkauefe' => 'Einkauf',
        'fest_einkauf_kategorien' => 'Einkaufskategorie', 'fest_todos' => 'Todo', 'fest_vertraege' => 'Vertrag',
        'fest_abrechnung_posten' => 'Abrechnungsposten', 'fest_kassazaehlungen' => 'Kassazählung', 'whatsapp_geteilt' => 'Messenger-Nachricht', 'finanzen' => 'Buchung', 'finanz_konten' => 'Konto',
        'finanz_kategorien' => 'Kategorie', 'finanz_budget' => 'Budget', 'finanz_kassasturz' => 'Kassasturz',
        'finanz_abschluesse' => 'Jahresabschluss', 'finanz_anfangsbestaende' => 'Anfangsbestand', 'beitraege' => 'Beitrag',
        'benutzer' => 'Benutzer', 'benutzer_rollen' => 'Rollen-Zuordnung', 'rollen' => 'Rolle', 'berechtigungen' => 'Berechtigung',
        'formationen' => 'Formation', 'einstellungen' => 'Einstellung', 'dokumente' => 'Dokument', 'ehrungsregeln' => 'Ehrungsregel',
        'bmv_bezeichnungen' => 'BMV-Bezeichnung', 'bmv_inventar_zuordnung' => 'BMV-Inventarzuordnung', 'bmv_jahresberichte' => 'BMV-Jahresbericht',
        'mail_konten' => 'Postfach', 'mail_konto_rollen' => 'Postfach-Freigabe', 'mail_kontakte' => 'E-Mail-Kontakt',
        'mail_freigaben' => 'Download-Link', 'mail_handy_links' => 'Handy-Link', 'mail_spam_absender' => 'Spam-Absender',
        'uniformen' => 'Uniform', 'uniform_kategorien' => 'Uniform-Kategorie', 'uniform_kleidungsstuecke' => 'Kleidungsstück',
        'uniform_stuecke' => 'Uniform-Stück', 'uniform_zuweisungen' => 'Uniform-Zuweisung', 'uniform_ausgaben' => 'Uniform-Ausgabe',
        'uniform_bewegungen' => 'Uniform-Bewegung', 'shop_artikel' => 'Shop-Artikel', 'shop_bestellungen' => 'Bestellung',
        'shop_bestellpositionen' => 'Bestellposition', 'shop_kategorien' => 'Shop-Kategorie', 'shop_varianten' => 'Variante',
        'shop_bilder' => 'Artikelbild', 'shop_angebote' => 'Angebot', 'shop_installationen' => 'Shop-Installation',
        'hp_seiten' => 'Homepage-Seite', 'hp_galerien' => 'Galerie', 'hp_galerie_bilder' => 'Galeriebild', 'hp_chronik' => 'Chronik-Eintrag',
        'hp_videos' => 'Video', 'hp_aufnahmen' => 'Aufnahme', 'hp_register' => 'Homepage-Register',
        'hp_register_mitglied' => 'Homepage-Register beim Mitglied', 'hp_register_inhalt' => 'Inhalt im Homepage-Register',
    ];

    /** Bausteine für NAMEN: Mitglied mit Nummer, Benutzer */
    private const MITGLIED = "CONCAT(m.nachname, ' ', m.vorname, IF(COALESCE(m.mitgliedsnummer, '') = '', '', CONCAT(' (Nr. ', m.mitgliedsnummer, ')')))";
    private const JOIN_MITGLIED = " LEFT JOIN mitglieder m ON m.id = t.mitglied_id";
    private const DATUM = ", DATE_FORMAT(a.start_datum, ' (%d.%m.%Y)')";

    /** Womit ein Datensatz benannt wird: [Ausdruck, Verknüpfungen]; t = die Tabelle selbst.
     *  CONCAT_WS lässt fehlende Teile weg. Nur Bezeichnungen, keine Inhalte. */
    private const NAMEN = [
        // Mitglieder
        'mitglieder' => ["CONCAT(t.nachname, ' ', t.vorname, IF(COALESCE(t.mitgliedsnummer, '') = '', '', CONCAT(' (Nr. ', t.mitgliedsnummer, ')')))", ''],
        'mitglied_instrumente' => ["CONCAT_WS(' – ', " . self::MITGLIED . ", x.name)", self::JOIN_MITGLIED . " LEFT JOIN instrument_typen x ON x.id = t.instrument_typ_id"],
        'mitglied_formationen' => ["CONCAT_WS(' – ', " . self::MITGLIED . ", x.name)", self::JOIN_MITGLIED . " LEFT JOIN formationen x ON x.id = t.formation_id"],
        'bmv_mitglied_daten' => ["CONCAT_WS(' – ', " . self::MITGLIED . ", CONCAT_WS(' ', CONCAT(UPPER(LEFT(t.art, 1)), SUBSTRING(t.art, 2)), (SELECT b.name FROM bmv_bezeichnungen b WHERE b.art = t.art AND b.code = t.code LIMIT 1)))", self::JOIN_MITGLIED],
        'mitgliedsarten' => ['t.name', ''],
        'beitraege' => ["CONCAT_WS(' – ', " . self::MITGLIED . ", t.jahr)", self::JOIN_MITGLIED],
        'hp_register_mitglied' => ["CONCAT_WS(' – ', " . self::MITGLIED . ", x.name)", self::JOIN_MITGLIED . " LEFT JOIN hp_register x ON x.id = t.hp_register_id"],
        // Ausrückungen, Noten
        'ausrueckungen' => ["CONCAT(t.titel, COALESCE(DATE_FORMAT(t.start_datum, ' (%d.%m.%Y)'), ''))", ''],
        'anwesenheit' => ["CONCAT_WS(' – ', " . self::MITGLIED . ", CONCAT(a.titel" . self::DATUM . "))", self::JOIN_MITGLIED . " LEFT JOIN ausrueckungen a ON a.id = t.ausrueckung_id"],
        'ausrueckung_noten' => ["CONCAT_WS(' – ', x.titel, CONCAT(a.titel" . self::DATUM . "))", " LEFT JOIN noten x ON x.id = t.noten_id LEFT JOIN ausrueckungen a ON a.id = t.ausrueckung_id"],
        'noten' => ['t.titel', ''],
        'noten_dateien' => ["CONCAT_WS(' – ', x.titel, t.original_name)", " LEFT JOIN noten x ON x.id = t.noten_id"],
        'noten_stimmen' => ["CONCAT_WS(' – ', x.titel, t.name)", " LEFT JOIN noten x ON x.id = t.noten_id"],
        'notenbucher' => ['t.name', ''],
        'notenbuch_noten' => ["CONCAT_WS(' – ', x.titel, y.name)", " LEFT JOIN noten x ON x.id = t.noten_id LEFT JOIN notenbucher y ON y.id = t.notenbuch_id"],
        'noten_annotationen' => ["CONCAT_WS(' – ', y.titel, x.name)", " LEFT JOIN noten_stimmen x ON x.id = t.stimme_id LEFT JOIN noten y ON y.id = x.noten_id"],
        'noten_favoriten' => ["CONCAT_WS(' – ', y.titel, x.name)", " LEFT JOIN noten_stimmen x ON x.id = t.stimme_id LEFT JOIN noten y ON y.id = x.noten_id"],
        'noten_instrumente_pattern' => ['t.name', ''],
        'kalender_termine' => ["CONCAT(t.titel, COALESCE(DATE_FORMAT(t.start_datum, ' (%d.%m.%Y)'), ''))", ''],
        // Instrumente, Uniformen
        'instrumente' => ["CONCAT_WS(' – ', t.inventar_nummer, x.name, " . self::MITGLIED . ")", " LEFT JOIN instrument_typen x ON x.id = t.instrument_typ_id" . self::JOIN_MITGLIED],
        'instrument_wartungen' => ["CONCAT_WS(' – ', i.inventar_nummer, x.name, DATE_FORMAT(t.datum, '%d.%m.%Y'))", " LEFT JOIN instrumente i ON i.id = t.instrument_id LEFT JOIN instrument_typen x ON x.id = i.instrument_typ_id"],
        'instrument_typen' => ['t.name', ''], 'register' => ['t.name', ''],
        'uniform_kategorien' => ['t.name', ''], 'uniform_kleidungsstuecke' => ['t.name', ''],
        'uniform_stuecke' => ["CONCAT_WS(' – ', x.name, CONCAT('Nr. ', t.nummer))", " LEFT JOIN uniform_kleidungsstuecke x ON x.id = t.kleidungsstueck_id"],
        'uniform_zuweisungen' => ["CONCAT_WS(' – ', " . self::MITGLIED . ", x.name)", self::JOIN_MITGLIED . " LEFT JOIN uniform_kleidungsstuecke x ON x.id = t.kleidungsstueck_id"],
        'uniform_bewegungen' => ["CONCAT_WS(' – ', x.name, " . self::MITGLIED . ")", self::JOIN_MITGLIED . " LEFT JOIN uniform_kleidungsstuecke x ON x.id = t.kleidungsstueck_id"],
        'uniform_ausgaben' => [self::MITGLIED, self::JOIN_MITGLIED], 'uniformen' => [self::MITGLIED, self::JOIN_MITGLIED],
        // Feste
        'feste' => ['t.name', ''],
        'fest_stationen' => ["CONCAT_WS(' – ', t.name, f.name)", " LEFT JOIN feste f ON f.id = t.fest_id"],
        'fest_station_tage' => ["CONCAT_WS(' – ', x.name, DATE_FORMAT(t.datum, '%d.%m.%Y'))", " LEFT JOIN fest_stationen x ON x.id = t.station_id"],
        'fest_mitarbeiter' => ["CONCAT_WS(' – ', CONCAT(t.nachname, ' ', t.vorname), f.name)", " LEFT JOIN feste f ON f.id = t.fest_id"],
        'fest_dienstplaene' => ["CONCAT_WS(' – ', CONCAT(y.nachname, ' ', y.vorname), x.name, DATE_FORMAT(t.datum, '%d.%m.%Y'))", " LEFT JOIN fest_mitarbeiter y ON y.id = t.mitarbeiter_id LEFT JOIN fest_stationen x ON x.id = t.station_id"],
        'fest_einkauefe' => ["CONCAT_WS(' – ', t.bezeichnung, t.lieferant, f.name)", " LEFT JOIN feste f ON f.id = t.fest_id"],
        'fest_einkauf_kategorien' => ['t.name', ''],
        'fest_todos' => ["CONCAT_WS(' – ', t.titel, f.name)", " LEFT JOIN feste f ON f.id = t.fest_id"],
        'fest_vertraege' => ["CONCAT_WS(' – ', t.band_name, f.name)", " LEFT JOIN feste f ON f.id = t.fest_id"],
        'fest_abrechnung_posten' => ["CONCAT_WS(' – ', t.bezeichnung, f.name)", " LEFT JOIN feste f ON f.id = t.fest_id"],
        'whatsapp_geteilt' => ["CONCAT_WS(' – ', COALESCE(x.titel, y.titel, 'freie Nachricht'), t.anlass, IF(t.dienst = 'telegram', 'Telegram', 'WhatsApp'))", " LEFT JOIN ausrueckungen x ON t.quelle = 'ausrueckung' AND x.id = t.quelle_id LEFT JOIN kalender_termine y ON t.quelle = 'kalender' AND y.id = t.quelle_id"],
        'fest_kassazaehlungen' => ["CONCAT_WS(' – ', f.name, x.name, DATE_FORMAT(t.datum, '%d.%m.%Y %H:%i'))", " LEFT JOIN feste f ON f.id = t.fest_id LEFT JOIN fest_stationen x ON x.id = t.station_id"],
        // Kassabuch
        'finanzen' => ["CONCAT_WS(' – ', NULLIF(t.beschreibung, ''), DATE_FORMAT(t.datum, '%d.%m.%Y'))", ''],
        'finanz_konten' => ['t.name', ''], 'finanz_kategorien' => ['t.name', ''],
        'finanz_budget' => ["CONCAT_WS(' – ', x.name, t.jahr)", " LEFT JOIN finanz_kategorien x ON x.id = t.kategorie_id"],
        'finanz_kassasturz' => ["CONCAT_WS(' – ', x.name, DATE_FORMAT(t.datum, '%d.%m.%Y'))", " LEFT JOIN finanz_konten x ON x.id = t.konto_id"],
        'finanz_abschluesse' => ['t.jahr', ''],
        'finanz_anfangsbestaende' => ["CONCAT_WS(' – ', x.name, t.jahr)", " LEFT JOIN finanz_konten x ON x.id = t.konto_id"],
        // Benutzer, System
        'benutzer' => ['t.benutzername', ''], 'rollen' => ['t.name', ''], 'formationen' => ['t.name', ''],
        'benutzer_rollen' => ["CONCAT_WS(' – ', x.benutzername, y.name)", " LEFT JOIN benutzer x ON x.id = t.benutzer_id LEFT JOIN rollen y ON y.id = t.rolle_id"],
        'berechtigungen' => ["CONCAT_WS(' – ', y.name, t.modul)", " LEFT JOIN rollen y ON y.id = t.rolle_id"],
        'einstellungen' => ['t.schluessel', ''], 'dokumente' => ['t.titel', ''], 'bmv_jahresberichte' => ['t.jahr', ''],
        'mail_konten' => ['t.email', ''],
        'mail_konto_rollen' => ["CONCAT_WS(' – ', x.email, y.name)", " LEFT JOIN mail_konten x ON x.id = t.konto_id LEFT JOIN rollen y ON y.id = t.rolle_id"],
        'mail_kontakte' => ["COALESCE(NULLIF(TRIM(CONCAT_WS(' ', t.nachname, t.vorname)), ''), t.organisation, t.email)", ''],
        'mail_freigaben' => ['t.dateiname', ''],
        // Shop, Homepage
        'shop_artikel' => ['t.name', ''], 'shop_kategorien' => ['t.name', ''], 'shop_angebote' => ['t.titel', ''],
        'shop_bestellungen' => ["CONCAT_WS(' – ', t.bestellnummer, t.verein_name)", ''],
        'shop_varianten' => ["CONCAT_WS(' – ', x.name, t.bezeichnung)", " LEFT JOIN shop_artikel x ON x.id = t.artikel_id"],
        'shop_bilder' => ['x.name', " LEFT JOIN shop_artikel x ON x.id = t.artikel_id"],
        'hp_seiten' => ['t.titel', ''], 'hp_galerien' => ['t.titel', ''], 'hp_videos' => ['t.titel', ''], 'hp_aufnahmen' => ['t.titel', ''],
        'hp_chronik' => ['t.jahr', ''], 'hp_register' => ['t.name', ''],
        'hp_register_inhalt' => ['x.name', " LEFT JOIN hp_register x ON x.id = t.hp_register_id"],
        'hp_galerie_bilder' => ["CONCAT_WS(' – ', x.titel, NULLIF(t.beschriftung, ''))", " LEFT JOIN hp_galerien x ON x.id = t.galerie_id"],
    ];

    /** So viele Namen stehen höchstens in einem Eintrag, so oft wird je Anfrage höchstens nachgeschlagen */
    private const NAMEN_JE_EINTRAG = 5;
    private const MAX_NACHSCHLAGEN = 40;
    private const FELDER_JE_EINTRAG = 12;

    /** Lesbare Feldnamen; alles andere wird aus dem Spaltennamen gebildet (feldName) */
    private const FELDER = [
        'strasse' => 'Straße', 'plz' => 'PLZ', 'email' => 'E-Mail', 'mobil' => 'Handy', 'mitgliedsart_code' => 'Mitgliedsart',
        'eintritt_datum' => 'Eintritt', 'austritt_datum' => 'Austritt', 'ausgabe_datum' => 'Ausgabe', 'rueckgabe_datum' => 'Rückgabe',
        'seit_datum' => 'Seit', 'bis_datum' => 'Bis', 'start_datum' => 'Beginn', 'ende_datum' => 'Ende', 'datum_von' => 'Datum von', 'datum_bis' => 'Datum bis',
        'ganztaegig' => 'Ganztägig', 'treffpunkt_zeit' => 'Treffpunkt-Zeit', 'adresse_plz' => 'Adresse', 'adresse_ort' => 'Adresse', 'probenart' => 'Probenart',
        'homepage' => 'Auf der Homepage zeigen', 'homepage_foto' => 'Homepage-Foto', 'homepage_register_fest' => 'Homepage-Register', 'homepage_sortierung' => 'Homepage-Reihenfolge',
        'instrument_typ_id' => 'Instrument', 'noten_id' => 'Noten', 'hp_register_id' => 'Homepage-Register', 'kleidungsstueck_id' => 'Kleidungsstück', 'stueck_id' => 'Stück',
        'gegenkonto_id' => 'Gegenkonto', 'parent_id' => 'Übergeordnet', 'zustaendig_id' => 'Zuständig', 'faellig_am' => 'Fällig am', 'prioritaet' => 'Priorität',
        'oeffnung_von' => 'Öffnung von', 'oeffnung_bis' => 'Öffnung bis', 'benoetigte_helfer' => 'Benötigte Helfer', 'preis_gesamt' => 'Preis', 'bezahlt_betrag' => 'Bezahlter Betrag',
        'groesse' => 'Größe', 'jacke_groesse' => 'Jackengröße', 'hose_groesse' => 'Hosengröße', 'hemd_groesse' => 'Hemdgröße', 'schuhgroesse' => 'Schuhgröße',
        'groessen_verfuegbar' => 'Größen', 'nicht_benoetigt' => 'Nicht benötigt', 'naechste_wartung' => 'Nächste Wartung', 'durchgefuehrt_von' => 'Durchgeführt von',
        'passwort_hash' => 'Passwort', 'passwort_enc' => 'Passwort', 'loeschen' => 'Löschen', 'kuerzel' => 'Kürzel', 'schluessel' => 'Schlüssel', 'oeffentlich' => 'Öffentlich',
        'veroeffentlicht' => 'Veröffentlicht', 'im_menue' => 'Im Menü', 'titelbild_id' => 'Titelbild', 'youtube_id' => 'YouTube-Video', 'iban' => 'IBAN',
        'fokus_x' => 'Fokuspunkt', 'fokus_y' => 'Fokuspunkt', 'dauer_minuten' => 'Dauer', 'pdf_datei' => 'PDF', 'audio_datei' => 'Audio', 'ist_admin' => 'Administrator', 'ist_extern' => 'Extern',
        'imap_host' => 'IMAP-Server', 'imap_port' => 'IMAP-Server', 'imap_sicherheit' => 'IMAP-Server', 'smtp_host' => 'SMTP-Server', 'smtp_port' => 'SMTP-Server', 'smtp_sicherheit' => 'SMTP-Server',
        'kalender_token' => 'Kalender-Schlüssel', 'google_id' => 'Google-Konto', 'google_email' => 'Google-Konto', 'veranstalter_strasse' => 'Veranstalter', 'veranstalter_plz' => 'Veranstalter', 'veranstalter_ort' => 'Veranstalter',
        'akm_pflichtig' => 'AKM-pflichtig', 'akm_gemeldet_am' => 'AKM gemeldet', 'bmv_senden' => 'In den BMV übertragen', 'bmv_nicht_uebertragen' => 'Nicht in den BMV übertragen',
        'bmv_telefon2' => 'Telefon 2', 'bmv_telefon_firma' => 'Telefon Firma', 'bmv_email2' => 'E-Mail 2', 'bmv_titeln' => 'Titel nachgestellt', 'gezaehlt_von' => 'Gezählt von', 'zaehlung' => 'Zählung',
        'geloescht_am' => 'Datei gelöscht', 'finanz_id' => 'Sammelbuchung im Kassabuch', 'bezahlt_am' => 'Bezahlt am', 'pruefer1' => 'Prüfer 1', 'pruefer2' => 'Prüfer 2', 'pruef_datum' => 'Prüfdatum',
    ];

    /** Felder, die sich nebenbei mitändern (Zeitstempel, Stand des BMV-Abgleichs) – werden nicht genannt */
    private const FELDER_TECHNIK = ['id', 'aktualisiert_am', 'geaendert_am', 'status_geaendert_am', 'gemeldet_am', 'letzter_login', 'sync_status', 'fokus_quelle',
        'bmv_offen', 'bmv_status', 'bmv_stand', 'bmv_fehler', 'bmv_aenderung', 'bmv_abgeglichen_am', 'bmv_import_am', 'bmv_uebertragen_am', 'bmv_versuch_am',
        'bmv_pcanmeldename', 'bmv_pcipadresse', 'letzter_download', 'zuletzt_am', 'abrufe', 'downloads'];

    /** Seitenanfang => Bereich */
    private const BEREICHE = [
        'mitglied' => 'Mitglieder', 'ehrung' => 'Mitglieder', 'ausrueckung' => 'Ausrückungen', 'anwesenheit' => 'Ausrückungen',
        'notenbuch' => 'Notenpult', 'probe' => 'Notenpult', 'noten' => 'Noten', 'instrument' => 'Instrumente', 'fest' => 'Festverwaltung',
        'finanz' => 'Kassabuch', 'transaktion' => 'Kassabuch', 'beitraege' => 'Beiträge', 'uniform' => 'Uniformen',
        'benutzer' => 'Benutzer', 'rolle' => 'Rollen & Rechte', 'berechtigungen' => 'Rollen & Rechte', 'mail' => 'E-Mail',
        'konto' => 'Mein Konto', 'handy' => 'E-Mail', 'kalender' => 'Kalender', 'stammdaten' => 'Stammdaten',
        'einstellungen' => 'Einstellungen', 'server' => 'Einstellungen', 'bmv' => 'BMV', 'shop' => 'Shop', 'formation' => 'Formationen',
        'login' => 'Anmeldung', 'logout' => 'Anmeldung', 'system' => 'System', 'update' => 'System',
        'homepage' => 'Homepage', 'whatsapp' => 'WhatsApp/Telegram', 'telegram' => 'WhatsApp/Telegram',
    ];

    private static bool $aktiv = false;
    private static bool $schreibt = false;
    private static array $aenderungen = [];
    private static array $marken = [];
    private static int $nachgeschlagen = 0;
    /** Datensätze vor der ersten Änderung: [Tabelle][id] => Zeile. Nur im Speicher, für den Vergleich der Felder; wird nie gespeichert */
    private static array $stand = [];
    private static int $staende = 0;

    // ------------------------------------------------------------------------------------------------
    // Mitschreiben
    // ------------------------------------------------------------------------------------------------

    /** Aus includes.php nach den Migrationen: ab hier werden Änderungen ändernder Anfragen gemerkt.
     *  $auchGet: für die wenigen Seiten, die über einen Link (GET) etwas ändern */
    public static function starten(bool $auchGet = false): void {
        // Kommandozeile (Cron, Wartung) nicht mitschreiben – außer in Tests, die eine Web-Anfrage nachstellen
        if ((PHP_SAPI === 'cli' && !defined('SYNCOPA_PROTOKOLL_TEST')) || self::$aktiv) return;
        $methode = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!$auchGet && in_array($methode, ['GET', 'HEAD', 'OPTIONS'], true)) return;
        self::$aktiv = true;
        register_shutdown_function([self::class, 'anfrageAbschliessen']);
    }

    /** Ab hier nichts mehr mitschreiben, z. B. beim automatischen Abgleich im Hintergrund. ereignis() geht weiterhin. */
    public static function aussetzen(): void {
        self::$aktiv = false;
    }

    /** Wird von Database::query() vor einem ändernden Befehl aufgerufen: Namen der zu löschenden Datensätze sichern */
    public static function vorher(string $sql, array $params): ?array {
        if (!self::$aktiv || self::$schreibt) return null;
        if (preg_match('/^\s*UPDATE\s+`?(\w+)`?\s+SET\s/i', $sql, $m)) {
            if (isset(self::NAMEN[$m[1]])) self::standMerken($m[1], $sql, $params);
            return null;
        }
        if (!preg_match('/^\s*DELETE\s+FROM\s+`?(\w+)`?/i', $sql, $m) || !isset(self::NAMEN[$m[1]])) return null;
        $wo = self::bedingung($sql, $params);
        return $wo ? self::namenSuchen($m[1], $wo[0], $wo[1]) : null;
    }

    /** Betroffene Zeilen vor einem UPDATE merken (höchstens NAMEN_JE_EINTRAG je Befehl), um später die geänderten Felder zu nennen */
    private static function standMerken(string $tabelle, string $sql, array $params): void {
        if (self::$staende >= self::MAX_NACHSCHLAGEN || !($wo = self::bedingung($sql, $params))) return;
        self::$staende++;
        foreach (self::zeilen($tabelle, $wo[0], $wo[1]) as $z) {
            if (isset($z['id'])) self::$stand[$tabelle][$z['id']] ??= $z;
        }
    }

    private static function zeilen(string $tabelle, string $wo, array $params, int $max = self::NAMEN_JE_EINTRAG): array {
        $vorher = self::$schreibt;
        self::$schreibt = true;
        try {
            // $wo stammt aus dem Befehl der Anwendung (Werte bleiben Platzhalter), $tabelle ist ein Schlüssel aus NAMEN
            $stmt = Database::getInstance()->getConnection()->prepare("SELECT * FROM `$tabelle` WHERE $wo LIMIT " . (int)$max); // nosemgrep
            $stmt->execute($params);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        } finally {
            self::$schreibt = $vorher;
        }
    }

    /** Geänderte Felder einer Tabelle (lesbar, ohne Werte): gemerkter Stand gegen jetzt. Leer und NULL gelten als gleich.
     *  @return array{0:string[],1:int} Felder und Anzahl der verglichenen Datensätze */
    private static function geaenderteFelder(string $tabelle, array $neueIds): array {
        $alt = array_diff_key(self::$stand[$tabelle] ?? [], array_flip($neueIds));
        if (!$alt) return [[], 0];
        $felder = []; $geaendert = 0;
        foreach (self::zeilen($tabelle, 'id IN (' . implode(',', array_fill(0, count($alt), '?')) . ')', array_keys($alt), count($alt)) as $z) {
            $anders = false;
            foreach ($z as $spalte => $wert) {
                if ((string)$wert === (string)($alt[$z['id']][$spalte] ?? '')) continue;
                $anders = true;
                if (!in_array($spalte, self::FELDER_TECHNIK, true)) $felder[self::feldName($spalte)] = true;
            }
            if ($anders) $geaendert++;
        }
        return [array_keys($felder), $geaendert];
    }

    private static function feldName(string $spalte): string {
        if (isset(self::FELDER[$spalte])) return self::FELDER[$spalte];
        $n = preg_replace(['/^bmv_(exp_)?/', '/^akm_/', '/_id$/'], ['BMV ', 'AKM ', ''], $spalte);
        return implode(' ', array_map(fn($t) => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1), preg_split('/[_ ]+/', $n)));
    }

    /** WHERE-Teil eines einfachen Befehls (eine Tabelle, ohne Alias) samt seinen Werten; null, wenn er sich nicht übernehmen lässt */
    private static function bedingung(string $sql, array $params): ?array {
        if (!preg_match('/^\s*(?:DELETE\s+FROM\s+`?\w+`?|UPDATE\s+`?\w+`?\s+SET\s.*?)\s+WHERE\s(.+)$/is', $sql, $m, PREG_OFFSET_CAPTURE)) return null;
        if (preg_match_all('/\bWHERE\b/i', $sql) !== 1 || preg_match('/\b(LIMIT|ORDER\s+BY|JOIN)\b/i', $sql)) return null;
        if (!array_is_list($params)) return null;
        return [$m[1][0], array_slice($params, substr_count(substr($sql, 0, $m[1][1]), '?'))];
    }

    /** Eingefügte Zeile ohne eigene Nummer (Zuordnungstabellen): über ihre …_id-Spalten bzw. das Jahr wiederfinden */
    private static function bedingungAusInsert(string $sql, array $params): ?array {
        if (!array_is_list($params) || !preg_match('/^[^(]*\(([^)]*)\)\s*VALUES\s*\(([^()]*)\)\s*(?:ON\s+DUPLICATE\b.*)?;?\s*$/is', $sql, $m)) return null;
        $spalten = array_map(fn($x) => trim($x, " \t\r\n`"), explode(',', $m[1]));
        $werte = array_map('trim', explode(',', $m[2]));
        if (count($spalten) !== count($werte)) return null;
        $wo = []; $p = []; $nr = 0;
        foreach ($spalten as $k => $spalte) {
            if ($werte[$k] !== '?') continue;
            $wert = $params[$nr++] ?? null;
            if ($wert !== null && preg_match('/^(\w+_id|jahr)$/', $spalte)) { $wo[] = "`$spalte` = ?"; $p[] = $wert; }
        }
        return $wo ? [implode(' AND ', $wo), $p] : null;
    }

    /**
     * Bezeichnungen der Datensätze, auf die eine Bedingung passt.
     * @return array{n:int,namen:string[]}|null n = Anzahl gefundener Zeilen (höchstens eine mehr als angezeigt wird)
     */
    private static function namenSuchen(string $tabelle, string $wo, array $params): ?array {
        if (!isset(self::NAMEN[$tabelle]) || self::$nachgeschlagen >= self::MAX_NACHSCHLAGEN) return null;
        self::$nachgeschlagen++;
        [$ausdruck, $join] = self::NAMEN[$tabelle];
        $vorher = self::$schreibt;
        self::$schreibt = true;
        try {
            // $wo stammt aus dem Befehl, den die Anwendung selbst gerade ausführt (Werte bleiben Platzhalter), der Rest aus NAMEN
            $stmt = Database::getInstance()->getConnection()->prepare(
                "SELECT $ausdruck AS n FROM (SELECT * FROM `$tabelle` WHERE $wo LIMIT " . (self::NAMEN_JE_EINTRAG + 1) . ") t$join"); // nosemgrep
            $stmt->execute($params);
            $zeilen = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            return ['n' => count($zeilen), 'namen' => array_map(fn($n) => mb_substr((string)$n, 0, 150), array_values(array_filter($zeilen, fn($n) => $n !== null && $n !== '')))];
        } catch (\Throwable $e) {
            return null;
        } finally {
            self::$schreibt = $vorher;
        }
    }

    /** Wird von Database::query() nach jedem Befehl aufgerufen */
    public static function merken(string $sql, array $params, \PDOStatement $stmt, ?array $geloescht = null): void {
        if (!self::$aktiv || self::$schreibt) return;
        if (!preg_match('/^\s*(INSERT|REPLACE|UPDATE|DELETE)\b/i', $sql, $art)) return;
        $art = strtoupper($art[1]);
        if ($art === 'DELETE' && preg_match('/^\s*DELETE\s+(\w+)\s+FROM/i', $sql, $m)) {
            // DELETE t FROM tabelle t …
            preg_match('/FROM\s+`?(\w+)`?/i', $sql, $t);
        } elseif ($art === 'UPDATE') {
            preg_match('/^\s*UPDATE\s+`?(\w+)`?/i', $sql, $t);
        } else {
            preg_match('/^\s*(?:INSERT|REPLACE|DELETE)\s+(?:IGNORE\s+)?(?:INTO\s+|FROM\s+)?`?(\w+)`?/i', $sql, $t);
        }
        $tabelle = $t[1] ?? '?';
        if (in_array($tabelle, self::IGNORIEREN, true)) return;
        if ($art === 'UPDATE' && preg_match('/\bSET\s+letzter_login\s*=/i', $sql)) return;
        if ($art === 'UPDATE' && preg_match('/\bSET\s+bmv_offen\s*=/i', $sql)) return; // nur die Vormerkung für den BMV-Abgleich
        $anzahl = $stmt->rowCount();
        if ($anzahl === 0) return;

        $id = null;
        if ($art === 'INSERT' || $art === 'REPLACE') {
            $id = (int)Database::getInstance()->lastInsertId() ?: null;
            $aktion = 'neu';
            // INSERT … ON DUPLICATE KEY UPDATE einer Zeile meldet 2, wenn es die Zeile schon gab
            if ($anzahl === 2 && preg_match('/\bON\s+DUPLICATE\s+KEY\b/i', $sql) && !preg_match('/\)\s*,\s*\(/', $sql)) {
                $aktion = 'geändert';
                $anzahl = 1;
            }
        } else {
            $id = self::idAusWhere($sql, $params);
            $aktion = $art === 'DELETE' ? 'gelöscht' : 'geändert';
        }
        // Wie sich die Zeilen am Ende der Anfrage wiederfinden lassen. Nicht sofort nachschlagen: Eine Abfrage hier
        // würde lastInsertId() der Anwendung zurücksetzen.
        $wo = null;
        if ($aktion !== 'gelöscht' && $id === null && isset(self::NAMEN[$tabelle])) {
            $wo = $art === 'UPDATE' ? self::bedingung($sql, $params) : self::bedingungAusInsert($sql, $params);
        }
        self::$aenderungen[] = ['t' => $tabelle, 'a' => $aktion, 'id' => $id, 'n' => $anzahl, 'wo' => $wo, 'namen' => $geloescht['namen'] ?? []];
    }

    /** Datensatz-Nummer aus „WHERE id = ?“ (bzw. „WHERE x.id = ?“) – Position des Platzhalters zählen */
    private static function idAusWhere(string $sql, array $params): ?int {
        $wo = stripos($sql, ' WHERE ');
        if ($wo === false || array_is_list($params) === false) return null;
        if (!preg_match('/(?<![\w.])(?:\w+\.)?`?id`?\s*=\s*\?/i', substr($sql, $wo), $m, PREG_OFFSET_CAPTURE)) return null;
        $index = substr_count(substr($sql, 0, $wo + $m[0][1]), '?');
        $wert = $params[$index] ?? null;
        return is_numeric($wert) ? (int)$wert : null;
    }

    public static function transaktionBeginnt(): void {
        self::$marken[] = count(self::$aenderungen);
    }

    public static function transaktionEndet(bool $zurueckgerollt): void {
        $marke = array_pop(self::$marken);
        if ($zurueckgerollt && $marke !== null) {
            self::$aenderungen = array_slice(self::$aenderungen, 0, $marke);
        }
    }

    /** Ende der Anfrage: gemerkte Änderungen als ein Eintrag speichern */
    public static function anfrageAbschliessen(): void {
        if (!self::$aenderungen) return;
        $aenderungen = self::$aenderungen;
        self::$aenderungen = [];
        try {
            $neu = [];
            foreach ($aenderungen as $a) if ($a['a'] === 'neu' && $a['id'] !== null) $neu[$a['t']][] = $a['id'];
            $seite = self::seite();
            $aktion = $seite . (isset($_POST['aktion']) && is_string($_POST['aktion']) ? ':' . mb_substr($_POST['aktion'], 0, 40)
                              : (isset($_GET['action']) && is_string($_GET['action']) ? ':' . mb_substr($_GET['action'], 0, 40) : ''));
            $gruppen = self::benennen(self::zusammenfassen($aenderungen));
            foreach ($gruppen as &$g) {
                if ($g['a'] !== 'geändert') continue;
                [$felder, $verglichen] = self::geaenderteFelder($g['t'], $neu[$g['t']] ?? []);
                if ($felder) $g += ['felder' => $felder, 'felder_alle' => $verglichen >= max($g['n'], count($g['ids']))];
            }
            unset($g);
            self::schreiben($aktion, self::beschreiben($gruppen), $gruppen);
        } catch (\Throwable $e) {
            error_log('Syncopa Protokoll: ' . $e->getMessage());
        } finally {
            self::$stand = [];
            self::$staende = 0;
        }
    }

    /** Ein ausdrückliches Ereignis sofort speichern (z. B. 'login', 'export') */
    public static function ereignis(string $aktion, string $beschreibung, ?int $benutzerId = null, ?string $benutzername = null): void {
        try {
            self::schreiben($aktion, $beschreibung, null, $benutzerId, $benutzername);
        } catch (\Throwable $e) {
            error_log('Syncopa Protokoll: ' . $e->getMessage());
        }
    }

    private static function schreiben(string $aktion, string $beschreibung, ?array $details, ?int $benutzerId = null, ?string $benutzername = null): void {
        $benutzerId = $benutzerId ?? (Session::isLoggedIn() ? (int)Session::getUserId() : null);
        if ($benutzerId === 0) $benutzerId = null; // 0 = niemand, z. B. „System“
        $benutzername = $benutzername ?? ($_SESSION['username'] ?? null);
        $seite = self::seite();
        self::$schreibt = true;
        try {
            Database::getInstance()->execute(
                "INSERT INTO aktivitaetslog (benutzer_id, benutzername, aktion, modul, seite, beschreibung, details, ip_adresse, erstellt_am)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$benutzerId, $benutzername !== null ? mb_substr((string)$benutzername, 0, 100) : null, mb_substr($aktion, 0, 100),
                 self::bereich($seite), mb_substr($seite, 0, 100), mb_substr($beschreibung, 0, 2000),
                 $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, Sicherheit::ip()]
            );
            if (random_int(1, 200) === 1) self::aufraeumen();
        } finally {
            self::$schreibt = false;
        }
    }

    // ------------------------------------------------------------------------------------------------
    // Beschreibung
    // ------------------------------------------------------------------------------------------------

    private static function seite(): string {
        $s = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        $teile = explode('/', $s);
        $datei = basename($s, '.php');
        return (count($teile) > 1 && $teile[count($teile) - 2] === 'api') ? 'api/' . $datei : $datei;
    }

    public static function bereich(string $seite): string {
        $s = preg_replace('#^api/#', '', $seite);
        foreach (self::BEREICHE as $anfang => $bereich) {
            if (str_starts_with($s, $anfang)) return $bereich;
        }
        return 'Sonstiges';
    }

    /** Je Tabelle und Art: Anzahl und Datensätze */
    private static function zusammenfassen(array $aenderungen): array {
        // Was in dieser Anfrage neu angelegt wurde, gilt nicht zusätzlich als „geändert“
        $neu = [];
        foreach ($aenderungen as $a) {
            if ($a['a'] === 'neu' && $a['id'] !== null) $neu[$a['t'] . '|' . $a['id']] = true;
        }
        $z = [];
        foreach ($aenderungen as $a) {
            if ($a['a'] === 'geändert' && $a['id'] !== null && isset($neu[$a['t'] . '|' . $a['id']])) continue;
            $k = $a['t'] . '|' . $a['a'];
            $z[$k] ??= ['t' => $a['t'], 'a' => $a['a'], 'n' => 0, 'ids' => [], 'namen' => [], 'wo' => []];
            // derselbe Datensatz mehrmals geändert zählt einmal
            if (!($a['a'] === 'geändert' && $a['id'] !== null && in_array($a['id'], $z[$k]['ids'], true))) $z[$k]['n'] += $a['n'];
            if ($a['id'] !== null && !in_array($a['id'], $z[$k]['ids'], true) && count($z[$k]['ids']) < 50) $z[$k]['ids'][] = $a['id'];
            foreach ($a['namen'] as $name) if (count($z[$k]['namen']) < self::NAMEN_JE_EINTRAG && !in_array($name, $z[$k]['namen'], true)) $z[$k]['namen'][] = $name;
            if ($a['wo']) $z[$k]['wo'][] = $a['wo'] + ['n' => $a['n']];
        }
        return array_values($z);
    }

    /** Namen der neuen bzw. geänderten Datensätze nachschlagen (gelöschte wurden vorher gesichert) */
    private static function benennen(array $gruppen): array {
        foreach ($gruppen as &$g) {
            $namen = $g['namen'];
            if ($g['a'] !== 'gelöscht') {
                if ($g['ids']) {
                    $ids = array_slice($g['ids'], 0, self::NAMEN_JE_EINTRAG);
                    $r = self::namenSuchen($g['t'], 'id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
                    $namen = array_merge($namen, $r['namen'] ?? []);
                }
                foreach ($g['wo'] as $w) {
                    if (count($namen) >= self::NAMEN_JE_EINTRAG) break;
                    $r = self::namenSuchen($g['t'], $w[0], $w[1]);
                    // Trifft die Bedingung mehr Zeilen, als geändert wurden, ist unklar, welche es waren
                    if ($r && ($r['n'] === $w['n'] || $r['n'] > self::NAMEN_JE_EINTRAG && $w['n'] > self::NAMEN_JE_EINTRAG)) $namen = array_merge($namen, $r['namen']);
                }
            }
            $g['namen'] = array_slice(array_values(array_unique($namen)), 0, self::NAMEN_JE_EINTRAG);
            unset($g['wo']);
        }
        return $gruppen;
    }

    private static function beschreiben(array $gruppen): string {
        $teile = [];
        foreach ($gruppen as $g) {
            $art = self::TABELLEN[$g['t']] ?? $g['t'];
            $namen = $g['namen'];
            $anzahl = max($g['n'], count($g['ids']));
            // Geänderte Felder, bei vielen Datensätzen nur aus den verglichenen („u. a.“)
            $f = $g['felder'] ?? [];
            $felder = $f ? ' (' . implode(', ', array_slice($f, 0, self::FELDER_JE_EINTRAG)) . (count($f) > self::FELDER_JE_EINTRAG || !$g['felder_alle'] ? ' u. a.' : '') . ')' : '';
            if ($anzahl === 1 || (count($g['ids']) === 1 && $g['n'] <= 1)) {
                $teile[] = $art . ' ' . ($namen ? '„' . $namen[0] . '“ ' : ($g['ids'] ? '#' . $g['ids'][0] . ' ' : '')) . $g['a'] . $felder;
            } else {
                $teile[] = $anzahl . '× ' . $art . ' ' . $g['a'] . $felder . ($namen ? ': ' . implode(', ', $namen) . ($anzahl > count($namen) ? ' …' : '') : '');
            }
        }
        return implode('; ', $teile);
    }

    // ------------------------------------------------------------------------------------------------
    // Ansicht und Aufbewahrung
    // ------------------------------------------------------------------------------------------------

    public static function aufbewahrungTage(): int {
        $w = Database::getInstance()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = 'protokoll_tage'")['wert'] ?? '';
        return ctype_digit((string)$w) && (int)$w >= 30 ? (int)$w : 365;
    }

    public static function aufraeumen(): int {
        $stmt = Database::getInstance()->execute("DELETE FROM aktivitaetslog WHERE erstellt_am < NOW() - INTERVAL " . self::aufbewahrungTage() . " DAY");
        return $stmt->rowCount();
    }

    /**
     * Einträge für die Ansicht. $f: von, bis (Y-m-d), benutzer (ID), bereich, suche. Neueste zuerst, höchstens $max.
     */
    public static function liste(array $f, int $max = 5000): array {
        $wo = ['l.erstellt_am >= ?', 'l.erstellt_am < ? + INTERVAL 1 DAY'];
        $p = [$f['von'], $f['bis']];
        if (!empty($f['benutzer'])) { $wo[] = 'l.benutzer_id = ?'; $p[] = (int)$f['benutzer']; }
        if (!empty($f['bereich'])) { $wo[] = 'l.modul = ?'; $p[] = (string)$f['bereich']; }
        if (!empty($f['suche'])) {
            $wo[] = '(l.beschreibung LIKE ? OR l.aktion LIKE ? OR l.benutzername LIKE ? OR l.ip_adresse LIKE ?)';
            $s = '%' . $f['suche'] . '%';
            array_push($p, $s, $s, $s, $s);
        }
        return Database::getInstance()->fetchAll(
            "SELECT l.*, COALESCE(b.benutzername, l.benutzername) AS wer
             FROM aktivitaetslog l LEFT JOIN benutzer b ON b.id = l.benutzer_id
             WHERE " . implode(' AND ', $wo) . " ORDER BY l.erstellt_am DESC, l.id DESC LIMIT " . (int)$max,
            $p
        );
    }

    /** Lesbarer Text für ältere Einträge ohne Bereich (login/logout aus früheren Versionen) */
    public static function aktionText(array $e): string {
        return match (true) {
            $e['aktion'] === 'login' => 'Anmeldung',
            $e['aktion'] === 'logout' => 'Abmeldung',
            default => (string)$e['aktion'],
        };
    }
}
