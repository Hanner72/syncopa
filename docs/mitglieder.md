# Mitglieder

**Datei:** `mitglieder.php`  
**Berechtigung:** `mitglieder – lesen`

Die Mitgliederverwaltung ist das Herzstück von Syncopa. Hier werden alle Stammdaten der Vereinsmitglieder gepflegt.

---

## Mitgliederliste

![Mitglieder Startseite](screenshots/mitglieder1.png)

Die Übersichtstabelle zeigt alle Mitglieder mit folgenden Informationen:

| Spalte | Beschreibung |
|---|---|
| Mitgliedsnummer | Automatisch vergeben* oder manuell gesetzt |
| Name | Vor- und Nachname, Alter |
| Register | Musikalisches Register (z.B. Trompete, Klarinette) |
| Instrumente | welche(s) Instrument(e) spielt(e) das Mitglied |
| Mitgliedsart | z. B. aktives Mitglied, unterstützendes Mitglied, MusikschülerIn – ohne laufende Mitgliedsart: ausgetreten |
| Kontakt | Mail-Adresse und Tel.-Nr. |
| Aktionen | Anzeigen · Bearbeiten · Löschen |

*Nummmernkreise können in den Stammdaten angepasst werden

> 💡 **Tipp:** Ist oben in der Kopfzeile eine Formation ausgewählt (siehe → [Formationen](formationen.md)), zeigt die Mitgliederliste **nur die Mitglieder dieser Formation** an. Bei "Alle Formationen" siehst du alle Mitglieder des Vereins.

### Filtern & Suchen

- **Suchfeld:** Freitext-Suche über Name, E-Mail, Mitgliedsnummer
- **Mitgliedsart:** Alle aktuellen Mitglieder (Standard), nur aktive, eine bestimmte Mitgliedsart, ausgetretene oder alle
- **Registerfilter:** Nach musikalischem Register filtern
- **Ortsteil:** Nach Ortsteil filtern (erscheint, sobald bei Mitgliedern ein Ortsteil eingetragen ist); der Ortsteil steht in der Liste auch unter dem Namen

Die Liste filtert sofort beim Tippen bzw. Auswählen. Suche, Filter, Sortierung und Seite bleiben erhalten, wenn man ein Mitglied öffnet und zurückkommt oder die Seite wechselt. **✕** neben der Suche setzt alles zurück.

---

## Mitglied anlegen

**Datei:** `mitglied_bearbeiten.php`  
**Berechtigung:** `mitglieder – schreiben`

![Neues Mitglied anlegen](screenshots/mitglieder2.png)

1. Klicke in der Mitgliederliste auf **+ Neues Mitglied**
2. Fülle das Formular aus (Pflichtfelder mit `*` markiert)
3. Klicke auf **Speichern**

### Formularfelder

**Persönliche Daten**

| Feld | Pflicht | Hinweis |
|---|---|---|
| Vorname | ✅ | |
| Nachname | ✅ | |
| Mitgliedsnummer | – | Wird automatisch vorgeschlagen |
| Geburtsdatum | – | Format: TT.MM.JJJJ |
| Geschlecht | – | m / w / d |

**Adresse**

| Feld | Hinweis |
|---|---|
| Straße | Straße und Hausnummer |
| Ortsteil | z. B. „Siedlung“ oder „Untere Palfau“ – vorhandene Ortsteile werden beim Tippen vorgeschlagen. Nur in Syncopa, wird nicht mit dem BMV abgeglichen |
| PLZ | Postleitzahl |
| Ort | Wohnort |
| Land | Standard: Österreich |

**Kontakt**

| Feld | Hinweis |
|---|---|
| Telefon | Festnetz |
| Mobil | Mobilnummer |
| E-Mail | Wird auch für Benachrichtigungen verwendet |

**Vereinsdaten**

| Feld | Hinweis |
|---|---|
| Eintrittsdatum | Datum des Vereinseintritts (nur beim Anlegen) |
| Register | Musikalisches Register (aus Stammdaten). Gilt als **Standard**, wenn keine formationsspezifische Angabe hinterlegt ist |
| Register in `<Formation>` | Nur sichtbar, wenn oben in der Kopfzeile eine Formation aktiv ist. Überschreibt das Standard-Register **nur für diese eine Formation** (z.B. spielt jemand in der Stammkapelle Trompete, in der Jugendkapelle aber noch Flügelhorn) |
| Mitgliedsart | Beim Anlegen: gilt ab dem Eintrittsdatum. Beim Bearbeiten: andere Art oder „Ausgetreten“ wählen und das Datum angeben, ab dem sie gilt. Den Verlauf zeigt der Reiter **Mitgliedsart** beim Mitglied. Welche Arten es gibt, ob sie als aktiv zählen und wer Beitrag zahlt, steht unter Stammdaten → Mitgliedsarten |
| Notizen | Interne Anmerkungen |

> 💡 **Tipp:** Das formationsspezifische Register erscheint nur beim **Bearbeiten** eines bestehenden Mitglieds und nur, wenn oben eine Formation ausgewählt ist. Mehr zum Formations-Konzept: → [Formationen](formationen.md)

### Homepage

Ist die [Vereins-Homepage](homepage.md) eingeschaltet, gibt es beim Bearbeiten rechts den Bereich **Homepage**:

- **Auf der Homepage zeigen** – Name (und Homepage-Foto) auf der Musiker-Seite der Homepage. Nur mit Zustimmung; ausgeschaltet erscheint die Person nirgends.
- **Homepage-Foto** – eigenes Foto für die Homepage; das Foto aus dem BMV wird dort nie gezeigt.
- **Register auf der Musiker-Seite** – *Automatisch* (nach Hauptinstrument bzw. Funktion; die derzeitigen Register stehen darunter) oder *Selbst wählen*: dann erscheint die Person genau in den angehakten Homepage-Registern. Kein Häkchen = in keinem Register.

### Zwischen Mitgliedern blättern

Beim **Bearbeiten** stehen oben rechts Pfeile zum **vorigen** und **nächsten** Mitglied, dazwischen die Position (z. B. „3 / 54“). Tastenkürzel: **Alt+←** und **Alt+→**.

- Die Reihenfolge ist die der Mitgliederliste – mit Suche, Sortierung und den Filtern Mitgliedsart und Register, wie zuletzt eingestellt.
- Hast du schon etwas geändert, fragt Syncopa vor dem Wechseln nach, ob die Änderungen verworfen werden sollen.
- **Aktualisieren & nächstes** (unten) speichert und öffnet gleich das nächste Mitglied zum Bearbeiten – praktisch, um viele Mitglieder nacheinander durchzugehen.

---

## Import & Export

**Dateien:** `mitglieder_import.php`, `mitglieder_export.php`  
**Berechtigung:** Export `mitglieder – lesen`, Import `mitglieder – schreiben`

### Export

**Export** in der Mitgliederliste lädt die Liste als CSV-Datei (öffnet in Excel) – mit den Filtern, die gerade eingestellt sind (Mitgliedsart, Register, Ortsteil). Die Spalten passen genau zum Import; so lassen sich Mitglieder in eine andere Syncopa-Installation übertragen.

### Import

1. Mitgliederliste → **Import**
2. CSV-Datei hochladen **oder** Zellen aus Excel kopieren und einfügen. Die **erste Zeile** muss Überschriften haben.
3. Einstellungen wählen und **Prüfen** – noch wird nichts gespeichert
4. In der **Vorschau** anhaken, was übernommen werden soll, dann **Übernehmen**

| Erkannte Überschrift | Hinweis |
|---|---|
| Nachname + Vorname **oder** Name | „Name“ wird zerlegt (Einstellung „Nachname Vorname“ oder „Vorname Nachname“). Titel davor (Pater, Dr., Mag. …) kommen ins Feld Titel, „jun.“/„sen.“ bleiben beim Vornamen. Eine Klammer mit Hausnummer („Huber Max (Palfau 16)“) wird zur Straße, sonst zur Notiz |
| Titel, Geschlecht (m/w/d), Geburtsdatum, Straße, Ortsteil, PLZ, Ort, Land, Telefon, Mobil, E-Mail | wie im Mitglied-Formular |
| Mitgliedsnummer | nur mit der Einstellung „aus der Datei übernehmen“: wird übernommen, wenn sie frei ist – sonst neu vergeben |
| Mitgliedsart | Name oder Nummer der Mitgliedsart; ohne Spalte gilt die gewählte Standard-Mitgliedsart |
| Eintritt | Datum oder nur Jahr (→ 01.01.); ab dann gilt auch die Mitgliedsart, sonst ab dem gewählten Datum |
| Notizen (auch „Infos“, „Bemerkung“) | „eingetreten 2025“ wird als Eintritt erkannt; steht „verstorben“ oder „ausgetreten“ darin, wird ohne Mitgliedsart angelegt |

Andere Spalten werden ignoriert. Ist **Ort** leer, gilt der unter „Ort, wenn leer“ eingetragene Ort.

**Mitgliedsnummern** – in den Einstellungen wählbar:

- **neu vergeben** (Standard): Alle neuen Mitglieder bekommen fortlaufende Nummern aus dem Nummernkreis dieser Installation; die nächste Nummer steht dabei. Nummern aus der Datei werden ignoriert.
- **aus der Datei übernehmen**: Die Nummer aus der Spalte „Mitgliedsnummer“ wird übernommen. Ist sie hier schon vergeben oder leer, wird eine neue vergeben (Hinweis in der Vorschau).

**In der Vorschau:**

| Kennzeichen | Bedeutung | angehakt → |
|---|---|---|
| **neu** | Person gibt es noch nicht | wird angelegt |
| **vorhanden** | Mitglied mit gleichem Namen (und ggf. Geburtsdatum) gibt es schon | nur **leere** Felder werden ergänzt (z. B. Ortsteil); hat die Person keine laufende Mitgliedsart, bekommt sie die gewählte. Standardmäßig nicht angehakt |
| **Fehler** | z. B. Vorname fehlt | kann nicht übernommen werden |

Übernommen wird alles in einem Schritt – geht etwas schief, wird nichts gespeichert.

## Mitglied einer Formation zuordnen

Ein Mitglied kann **mehreren Formationen gleichzeitig** angehören (z.B. der Stammkapelle **und** der Jugendkapelle). Diese Zuordnung erfolgt **nicht** im Mitglieder-Formular, sondern über die Formationsverwaltung:

1. Gehe zu **Formationen** in der Navigation
2. Öffne die gewünschte Formation und klicke auf **Mitglieder zuordnen** (bzw. auf die Mitglieder-Zahl in der Liste)
3. Wähle rechts das Mitglied aus der Liste **„Mitglied hinzufügen"** aus
4. Optional: Trage eine **Rolle in der Formation** ein (z.B. „Stimmführer", „Jugendleiter")
5. Das Mitglied erscheint nun links in der Liste der zugeordneten Mitglieder dieser Formation, inklusive dem Datum „seit wann" es dabei ist

Ausführliche Anleitung: → [Formationen](formationen.md#mitglieder-einer-formation-zuordnen)

> ⚠️ **Achtung:** Ein Mitglied, das **keiner** Formation zugeordnet ist, taucht in formationsgefilterten Ansichten (Mitgliederliste, Ausrückungen, Noten, Finanzen usw.) nicht auf, solange oben eine bestimmte Formation aktiv ist. Nur bei „Alle Formationen" sind alle Mitglieder sichtbar.

---

## Mitglied anzeigen

**Datei:** `mitglied_detail.php`

![Mitglied Detailseite](screenshots/mitglieder3.png)

Die Detailseite eines Mitglieds zeigt:

- **Stammdaten** – alle Felder auf einen Blick
- **Kontakt** – Adresse, Telefon, E-Mail
- **Gespielte Instrumente** – siehe unten
- **Ausgeliehene Instrumente (Inventar)** – konkrete Instrumente aus dem Inventar, die diesem Mitglied ausgegeben wurden
- **Laufbahn** – Reiter für Instrumente, Funktionen, Ehrungen (mit Mitgliedsjahren und anstehenden Ehrungen, siehe [Ehrungen](ehrungen.md)), Prüfungen und Mitgliedsart. Einträge aus dem BMV sind gesperrt, außer das [Holen der Mitglieder ist ausgeschaltet](bmv-daten.md#holen-der-mitglieder-ausschalten); eigene Einträge lassen sich anlegen, ändern und löschen.
- **Uniform** – alle ausgegebenen Kleidungsstücke mit Nummer (bei Einzelstücken), Größe, Zustand und Ausgabedatum; der Knopf führt zur Uniform-Seite des Mitglieds zum Ausgeben und Zurücknehmen (sichtbar mit `uniformen – lesen`)

### Gespielte Instrumente (formationsabhängig)

Die Tabelle „Gespielte Instrumente" zeigt, welche Instrumente ein Mitglied spielt. Jedes zugeordnete Instrument kann dabei entweder:

- **einer bestimmten Formation** zugeordnet sein (z.B. „spielt Tenorhorn nur in der Jugendkapelle"), erkennbar am farbigen Formations-Badge, oder
- **„Alle Formationen"** gelten (formationsübergreifend, z.B. „spielt Klarinette überall")

Ist oben in der Kopfzeile eine Formation aktiv, zeigt die Liste **nur** die Instrumente, die zu dieser Formation gehören oder formationsübergreifend gelten – ein Hinweis „(gefiltert nach aktiver Formation)" erscheint dann neben der Überschrift. Bei „Alle Formationen" werden alle Instrumentenzuordnungen angezeigt.

**Instrument hinzufügen:**

1. Klicke auf **+ Instrument hinzufügen**
2. Wähle das **Instrument** (gruppiert nach Register)
3. Wähle bei **„Gilt für Formation"**, ob das Instrument nur für eine bestimmte Formation oder für „Alle Formationen" gelten soll
4. Trage optional das Datum **„Spielt seit"** ein
5. Markiere bei Bedarf **„Als Hauptinstrument"**
6. Klicke auf **Hinzufügen**

> 💡 **Tipp:** Nutze „Alle Formationen", wenn ein Mitglied sein Instrument unabhängig von der jeweiligen Besetzung spielt. Wähle eine konkrete Formation, wenn sich das Instrument je nach Formation unterscheidet.

---

## Mitglied löschen

**Datei:** `mitglied_loeschen.php`  
**Berechtigung:** `mitglieder – löschen`

> ⚠️ **Achtung:** Das Löschen eines Mitglieds entfernt **alle verknüpften Daten** (Ausrückungsteilnahmen, Uniformzuordnungen etc.). Diese Aktion kann nicht rückgängig gemacht werden!

![Mitglied löschen](screenshots/mitglieder4.png)

Alternativ empfiehlt es sich, das Mitglied auf **inaktiv** zu setzen statt es zu löschen.
