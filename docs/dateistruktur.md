# Dateistruktur

Diese Seite richtet sich an Entwickler und gibt einen Überblick über die Projektstruktur.

---

## Verzeichnisstruktur

```
syncopa/
│
├── classes/                        # PHP-Klassen (OOP, DAL-Pattern)
│   ├── Database.php                # Datenbankverbindung (PDO, Singleton)
│   ├── Session.php                 # Session-Management, Rollen & Berechtigungen
│   ├── Sicherheit.php              # Prüfzeichen (CSRF), Schutz-Kopfzeilen, Login-Sperre, Passwortregeln, Kalender-Schlüssel
│   ├── Shop.php                    # Shop (Katalog-Server): Artikel, Varianten, Bilder, Bestell-Eingang, Katalog-API
│   ├── ShopKatalog.php             # Shop (Verein): Katalog vom Server holen/zwischenspeichern, Bestellung senden
│   ├── Mitglied.php                # Mitglieder-Logik
│   ├── Homepage.php                # Modul Homepage: Einstellungen (hp_…), Farbpalette, Logo-Ablage
│   ├── HomepageStarter.php         # Startdateien (index.php, .htaccess) der Homepage im Ordner über Syncopa
│   ├── HomepageTermine.php         # Termine mit Häkchen „auf der Homepage“ im Format der Homepage-Vorlagen
│   ├── HomepageHtml.php            # HTML der Homepage filtern, Bildpfade ordnerunabhängig speichern/ausgeben
│   ├── Farben.php                  # Farbvorschläge aus dem Logo, Farbstufen, Kontrast (WCAG)
│   ├── Bild.php                    # Bilder laden/drehen/verkleinern, Logo-Rand entfernen (GD)
│   ├── HomepageInhalte.php         # Homepage: Felder für Seiten/Chronik/Videos/Aufnahmen, Galeriebilder und Dateien speichern
│   ├── HomepageMusiker.php         # Homepage: Musiker-Seite (Funktionäre, Register aus Instrumenten/Funktionen)
│   ├── HomepageImport.php          # Bisherige Homepage (PHP + SQLite) übernehmen: Inhalte, Bilder, Termine, Musiker
│   ├── Protokoll.php               # Protokoll „wer hat was gemacht“: Änderungen je Anfrage, Ereignisse, Aufbewahrung
│   ├── MailHandy.php               # Postfach aufs Handy: kurzlebige Links, iPhone-Profil (.mobileconfig), Werte für Android
│   ├── MitgliederImport.php        # Mitglieder-Import (CSV/Text lesen, Namen zerlegen, Vorschau, übernehmen) und CSV-Export
│   ├── Formation.php                # Formationen (Musikkapelle, 7er-Partie, ...)
│   ├── Ausrueckung.php             # Ausrückungs-Logik, Anwesenheit
│   ├── Instrument.php              # Instrumenten-Inventar, Wartungen
│   ├── Noten.php                   # Noten-Archiv, PDF-Dateien
│   ├── Mitgliedsart.php            # Mitgliedsarten-Katalog, aktuelle Art je Mitglied, SQL-Bedingung „aktiv“
│   ├── Ehrungen.php                # Verliehene/anstehende Ehrungen, Regeln, Mitgliedsjahre
│   ├── RollenFarbe.php             # Rollenfarben: Lesbarkeit, Schriftfarbe, Farbvorschläge
│   ├── Uniform.php                 # Uniform-Kleidungsstücke, Bestand, Einzelstücke, Ausgabe/Rückgabe
│   ├── KalenderTermin.php          # Kalender-Logik
│   ├── ICalendar.php               # iCal-Export (Ausrückungen & Termine)
│   ├── Nummernkreis.php            # Automatische Nummerierung (Mitglieder, Noten, ...)
│   ├── Fest.php                    # Festverwaltung: Grunddaten eines Fests
│   ├── FestStation.php             # Festverwaltung: Stationen
│   ├── FestMitarbeiter.php         # Festverwaltung: Helfer/Mitarbeiter
│   ├── FestDienstplan.php          # Festverwaltung: Schichtplanung
│   ├── FestEinkauf.php             # Festverwaltung: Bestellungen/Einkäufe
│   ├── FestVertrag.php             # Festverwaltung: Verträge (Bands, Lieferanten, ...)
│   ├── FestTodo.php                # Festverwaltung: Aufgaben
│   ├── FestAbrechnung.php          # Festverwaltung: Abrechnung
│   ├── FestKopieren.php            # Festverwaltung: Fest als Vorlage kopieren
│   ├── Kassabuch.php               # Kassabuch: Konten, Bestände, Buchungen, Belege, Abschluss, Beitrags-/Festbuchung
│   ├── MailKonto.php               # E-Mail: Postfächer, Zugriff, Server-Prüfung
│   ├── MailKontakt.php             # E-Mail: Kontakte (privat oder gemeinsam)
│   ├── MailFreigabe.php            # E-Mail: Download-Links für große Dateien
│   ├── MailKrypto.php              # E-Mail: Verschlüsselung der Postfach-Passwörter (sodium)
│   ├── MailVerbindung.php          # E-Mail: Netzwerkverbindung (SSL/STARTTLS)
│   ├── ImapClient.php              # E-Mail: IMAP (Ordner, Nachrichten, Verschieben, …)
│   ├── MailSender.php              # E-Mail: SMTP-Versand, Ablage in „Gesendet“
│   ├── MailNachricht.php           # E-Mail: MIME bauen und zerlegen, HTML bereinigen
│   ├── MailSpamfilter.php          # E-Mail: Junk-Filter (Absenderlisten, Server-Kennzeichnung, Lernfilter)
│   ├── BmvApi.php                  # BMV: Zugang zum Datenservice (nur lesend)
│   ├── BmvDaten.php                # BMV: Vereinsdaten übernehmen, Prüfung auf neue Daten
│   ├── BmvMitgliederSync.php       # BMV: Mitglieder abgleichen (neu, geändert, nur in Syncopa)
│   ├── BmvInstrumente.php          # BMV: Register und Instrumententypen aus SetupRegister/SetupInstrumente
│   ├── BmvZusatzdaten.php          # BMV: Funktionen, Ehrungen, Instrumente, Prüfungen, Mitgliedsarten, Namenslisten (Setup*)
│   ├── BmvNoten.php                # BMV: Notenarchiv übernehmen
│   ├── BmvInventar.php             # BMV: Inventar aus dem CSV-Export übernehmen
│   └── BmvJahresbericht.php        # BMV: Jahresbericht berechnen, abschließen, PDF
│
├── includes/                        # Bausteine, die Seiten einbinden
│   ├── header.php, footer.php      # Seitenkopf mit Menü / Seitenfuß mit Skripten, Toasts, Bestätigungs-Modal
│   ├── anwesenheit_register.php    # Karten „Zusagen“/„Absagen“ nach Register (Ausrückung, Live-Aktualisierung)
│   ├── mitglied_laufbahn.php       # Karte „Laufbahn“ in der Mitglied-Detailseite
│   ├── bmv_bezeichnungen_standard.php  # Standardnamen, bis die Namen aus dem BMV geholt sind
│   ├── fest_tabs.php               # Reiter der Fest-Unterseiten
│   └── mail_konto_formular.php     # Dialog Postfach anlegen/bearbeiten
│
├── api/                             # Reine JSON-Endpunkte (fetch()/AJAX aus den Seiten)
│   ├── formation_switch.php        # Aktive Formation im Topmenü wechseln
│   ├── formation_delete.php
│   ├── noten_upload.php, noten_dateien.php, noten_download.php, noten_datei_loeschen.php
│   ├── noten_split_stimmen.php     # PDF automatisch nach Stimmen aufteilen
│   ├── noten_split_existing.php    # bereits hochgeladene PDF nachträglich aufteilen
│   ├── notenbuch_sortierung.php    # Drag & Drop Reihenfolge in Notenbüchern
│   ├── probe_session.php           # Notenpult: Heartbeat, Stück-/Stimmenwahl
│   ├── probe_annotations_save.php, probe_annotations_load.php  # Zeichnungen/Notizen
│   ├── anwesenheit_liste.php       # Aktueller Stand der Zu-/Absagen (Live-Aktualisierung)
│   ├── anwesenheit_setzen.php      # An-/Abmeldung zu Ausrückungen
│   ├── anwesenheit_verwalten.php   # Status/Grund eines Mitglieds sofort speichern (schreiben)
│   ├── shop_katalog.php            # Shop-Katalog als JSON (Katalog-Server → Vereine)
│   ├── shop_bestellung.php         # Bestell-Eingang (Verein → Katalog-Server)
│   ├── shop_status.php             # Freischalt-Abfrage/Meldung einer Installation
│   ├── kalender.php, kalender_termine.php
│   ├── uniform_mitglied.php        # Uniform-Zuordnung speichern
│   ├── mitglied_foto.php           # Foto eines Mitglieds (Original oder BMV-Version)
│   ├── mitglied_laufbahn.php       # Eigene Laufbahn-Einträge anlegen, ändern, löschen
│   ├── finanz_sortierung.php       # Drag & Drop Reihenfolge der Konten/Kategorien im Kassabuch
│   ├── rollen_sortierung.php       # Drag & Drop Rollen-Reihenfolge
│   ├── system_update.php           # Versionsprüfung & Update aus GitHub
│   ├── mail.php                    # E-Mail-Programm: Ordner, Liste, Lesen, Senden, Junk, Adressbuch
│   └── fest_*.php                  # Dienstplan-Drag&Drop, Todo-Status, Einkauf-Vorlagen, Vertrags-Download, Stationstage
│
├── vendor/                          # Extern eingebundene Bibliotheken (kein Composer, manuell)
│   ├── fpdf/                       # FPDF (Basis-PDF-Erzeugung)
│   └── fpdi/                       # FPDI (PDF-Seiten aus bestehenden PDFs übernehmen)
│
├── cron/                            # Aufgaben für Cronjobs (nur Kommandozeile, vom Web gesperrt)
│   └── mail_spamfilter.php         # Spamfilter für alle Postfächer, alle 5 Minuten
│
├── assets/                          # Bilder, Logo, JS (Notenpult, csrf.js = Prüfzeichen an Formulare/Anfragen)
├── docs/                            # Diese Dokumentation (Docsify)
│   └── screenshots/                # Screenshots für die Docs
├── uploads/                         # Hochgeladene Dateien (Noten-PDFs, Logo, Fest-Verträge, ...)
│
├── .htaccess                        # Schutzregeln: https, keine Ordnerlisten, Uploads/Programmteile/Hilfsdateien gesperrt
├── config.php                       # ⚠️ Zugangsdaten & API-Keys (nicht in Git!)
├── config.app.php                   # App-Konstanten (Version, Upload-Pfade, Klassen-Autoloader)
├── config.example.php               # Vorlage für neue Installationen
├── config.mailkey.php               # ⚠️ Schlüssel der Postfach-Passwörter (nicht in Git, gehört zur Sicherung!)
├── includes.php                     # Klassen-Includes + Datenbank-Migrationen (laufen bei jedem Request)
├── database.sql                     # Vollständiges Schema für Neuinstallationen
│
├── index.php                        # Dashboard
├── login.php, login_google.php, login_google_callback.php, logout.php
├── update.php                       # System-Update-Oberfläche (Admin)
│
├── mitglieder.php, mitglied_bearbeiten.php, mitglied_detail.php, mitglied_loeschen.php
├── mitglieder_import.php, mitglieder_export.php   # Mitglieder aus CSV/Excel übernehmen (Vorschau), Liste als CSV
├── formationen.php, formation_bearbeiten.php, formation_mitglieder.php
├── ausrueckungen.php, ausrueckung_bearbeiten.php, ausrueckung_detail.php, ausrueckung_loeschen.php
├── finanzen.php, transaktion_bearbeiten.php, transaktion_loeschen.php, beitraege_verwalten.php
│   finanz_konten.php, finanz_budget.php, finanz_kassasturz.php, finanz_abschluss.php, finanz_beleg.php
│   finanzen_bericht.php (alle Ausdrucke), finanzen_export.php (CSV)
├── noten.php, noten_bearbeiten.php, noten_loeschen.php, noten_instrumente.php
├── notenbucher.php, notenbuch_bearbeiten.php
├── probe.php, probe_leiter.php, probe_stimmen.php   # Notenpult (Musiker- bzw. Kapellmeister-Ansicht)
├── instrumente.php, instrument_bearbeiten.php, instrument_detail.php, instrument_loeschen.php
├── uniformen.php, uniform_kleidungsstuecke.php, uniform_mitglied.php, uniform_bestand.php
│   # uniform_kategorien.php ist aus keiner Seite mehr verlinkt (Altlast)
├── kalender.php, kalender_termin_bearbeiten.php, kalender_loeschen.php,
│   kalender_export.php, kalender_abonnement.php, kalender_vorschau.php
├── fest_detail.php, fest_bearbeiten.php, fest_kopieren.php, fest_loeschen.php
│   fest_stationen.php, fest_station_bearbeiten.php, fest_station_loeschen.php
│   fest_mitarbeiter.php, fest_mitarbeiter_bearbeiten.php, fest_mitarbeiter_loeschen.php
│   fest_dienstplan.php, fest_dienstplan_bearbeiten.php, fest_dienstplan_loeschen.php
│   fest_einkauefe.php, fest_einkauf_bearbeiten.php, fest_einkauf_bestellliste.php, fest_einkauf_loeschen.php
│   fest_vertraege.php, fest_vertrag_bearbeiten.php, fest_vertrag_loeschen.php
│   fest_todos.php, fest_todos_alle.php, fest_todo_bearbeiten.php, fest_todo_loeschen.php
│   fest_abrechnung.php
├── benutzer.php, benutzer_bearbeiten.php, benutzer_befoerdern.php, benutzer_loeschen.php
├── rollen.php, rolle_bearbeiten.php, berechtigungen_bearbeiten.php, berechtigungen_matrix.php
├── stammdaten.php                   # Register, Instrumententypen, Ausrückungstypen, Mitgliedsarten, Nummernkreise
├── ehrungen.php                     # Anstehende und verliehene Ehrungen, Regeln
├── bmv_daten.php                    # BMV Daten holen (Verein, Mitglieder, Noten, Inventar)
├── bmv_jahresbericht.php            # BMV-Jahresbericht
├── bmv_mitglieder_vorschau.php      # nur noch Weiterleitung auf bmv_daten.php (alte Links)
├── mail.php, mail_konten.php, mail_kontakte.php, konto.php   # E-Mail-Programm, Funktions-Postfächer, Kontakte, Mein Konto
├── mail_handy.php, handy.php        # Postfach aufs Handy: QR-Code (angemeldet) / öffentliche Seite mit iPhone-Profil bzw. Android-Anleitung
├── freigabe.php                     # Öffentliche Downloadseite für Download-Links (ohne Anmeldung)
├── einstellungen.php
├── server.php                       # System → Server: Sicherheits-Checkliste (nur Admins)
├── protokoll.php                    # System → Protokoll: wer hat was gemacht (nur Admins), Download als Log-Datei
├── homepage_einstellungen.php       # Homepage: Modul, Startdateien, Texte & Kontakt, Design (Logo, Farben)
├── homepage_inhalte.php, homepage_galerien.php, homepage_musiker.php, homepage_import.php  # Homepage: Inhalte, Galerien, Musiker, Übernahme
├── homepage/                        # Öffentliche Vereins-Homepage (start.php, kern.php, seiten.php, views/) – nicht direkt aufrufbar
├── assets/homepage/                 # CSS, JavaScript und Schriften der Homepage
├── shop.php                         # Shop für den Verein (Katalog, Warenkorb, Bestellung)
├── shop_verwaltung.php, shop_artikel_bearbeiten.php, shop_bestellungen.php, shop_installationen.php  # Shop-Katalog-Server (Admin)
├── version_sync.php                 # Entwickler-Werkzeug: Version aus docs/changelog.md in alle Dateien übernehmen (Git-Hook)
├── .github/workflows/sast.yml       # Automatische Sicherheitsprüfung auf GitHub (PHP-Syntax, Semgrep) – siehe Sicherheitsprüfung
├── .semgrep/syncopa.yml             # Eigene Semgrep-Regeln (SQL, XSS, Shell, Dateipfad, Weiterleitung)
└── .semgrepignore                   # Von der Sicherheitsprüfung ausgenommen (vendor, Bibliotheken, Hilfe)
```

---

## Architektur-Überblick

Syncopa folgt einem einfachen **MVC-ähnlichen Muster**:

- **Model:** Klassen in `/classes/` kapseln Datenbankzugriffe und Logik (Data-Access-Layer, keine ORM)
- **View:** PHP-Dateien im Root-Verzeichnis mischen PHP und HTML
- **Controller:** Logik am Seitenanfang jeder PHP-Datei (Formularverarbeitung, Weiterleitungen)
- **API:** Eigenständige JSON-Endpunkte in `/api/` für alles, was per `fetch()`/AJAX aus den Seiten heraus aufgerufen wird (Notenpult, Drag & Drop, Uploads, System-Update)

### Request-Ablauf

```
config.php → includes.php → seite.php → includes/header.php → [Inhalt] → includes/footer.php
```

`includes.php` lädt alle Klassen und führt bei **jedem** Request alle Datenbank-Migrationen aus (siehe [Datenbankstruktur](datenbank.md#migrationen)).

### Meldungen, Hinweise und Rückfragen

`includes/footer.php` sorgt für einheitliche Rückmeldungen auf allen Seiten mit Menü:

- **Toasts:** `showToast(text, 'success'|'danger'|'warning'|'info')` zeigt eine Meldung oben rechts, die über dem Inhalt schwebt. Flash-Meldungen (`Session::setFlashMessage()`) erscheinen automatisch als Toast.
- **Grüne/rote Boxen** (`.alert-success`, `.alert-danger`, schließbare `.alert`) im Seiteninhalt werden beim Laden zu Toasts. Dauerhafte Hinweisboxen in diesen Farben brauchen die Klasse `alert-permanent`. Blaue/gelbe Hinweisboxen bleiben stehen.
- **`alert()`** erscheint als Toast; die Farbe wird aus dem Text erkannt.
- **`confirm()`** erscheint als Modal. Beim Klick/Absenden wird die Aktion angehalten und nach „OK“ wiederholt – bestehende `onsubmit="return confirm(…)"` funktionieren unverändert.

### Datenbankzugriff

```php
// Singleton-Pattern
$db = Database::getInstance();

// Daten lesen
$mitglieder = $db->fetchAll("SELECT * FROM mitglieder WHERE status = ?", ['aktiv']);

// Einzelnen Datensatz
$mitglied = $db->fetchOne("SELECT * FROM mitglieder WHERE id = ?", [$id]);

// Schreiben
$db->execute("UPDATE mitglieder SET nachname = ? WHERE id = ?", [$name, $id]);
```

### Berechtigungen prüfen

```php
// Login erforderlich
Session::requireLogin();

// Bestimmte Berechtigung erforderlich (leitet um wenn nicht vorhanden)
Session::requirePermission('mitglieder', 'schreiben');

// Berechtigung prüfen ohne Redirect
if (Session::checkPermission('finanzen', 'lesen')) {
    // Nur anzeigen wenn Recht vorhanden
}
```

### Formations-Filterung

Seiten, die formationsbezogene Daten anzeigen, filtern über `Formation::getFilterCondition()`:

```php
$filter = Formation::getFilterCondition(Session::getFormationId(), 'n');
if ($filter['condition']) {
    $where[]  = $filter['condition'];
    $params   = array_merge($params, $filter['params']);
}
```

Ein `formation_id = NULL` in der Datenbank bedeutet dabei immer "für alle Formationen sichtbar".

Mehr dazu: [Formationen](formationen.md).
