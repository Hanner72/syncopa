# Ausrückungen

**Datei:** `ausrueckungen.php`  
**Berechtigung:** `ausrueckungen – lesen`

Unter Ausrückungen werden alle öffentlichen und internen Auftritte des Vereins geplant und verwaltet.

---

## Übersicht

![Ausrückungen Startseite](screenshots/ausrueckungen1.png)

Die Übersicht zeigt alle Ausrückungen mit:

| Spalte | Beschreibung |
|---|---|
| Datum & Uhrzeit | Termin der Ausrückung |
| Titel | Name / Titel der Ausrückung |
| Typ | Typ der Veranstaltung |
| Ort | Veranstaltungsort |
| Status | `geplant` · `bestätigt` · `abgesagt` |
| Formation | Zeigt (falls vergeben) das farbige Kürzel der zugehörigen Formation |
| Anwesenheit | Anzahl zugesagt (✓) / ungewiss (?) / abgesagt (✗) / keine Antwort (– grau), direkt daneben eigene An-/Abmelde-Buttons |
| Aktionen | Detail · Bearbeiten · Löschen |

Mehrtägige Termine (Ende an einem späteren Tag) erscheinen überall mit dem ganzen Zeitraum, z. B. „08.–10.08.2026“ – auch im Kalender, im Kalender-Abo und auf der Homepage. Für ein Fest über mehrere Tage „Ganztägig“ anhaken und Start- und Ende-Datum wählen.

### Filter

- **Interne Termine zeigen:** Standardmäßig aus – dann erscheinen nur Termine mit dem Häkchen „Auf der Homepage zeigen“. Eingeschaltet kommen die internen (z. B. Proben) dazu, markiert mit „intern“.
- **Jahr:** Beim Öffnen ist das **aktuelle Jahr** gewählt; Knöpfe für das kommende Jahr und „Alle“. Ein eigenes Von/Bis-Datum hat Vorrang
- **Typen:** Filter nach den Typen der Ausrückung (Probe, Konzert, Ausrückung, Fest, Wertung, Sonstiges)
- **Zeitraum:** Von/Bis-Datum eingrenzen
- **Status:** Nach Planungsstatus filtern

Auf dem Handy ist der Filter eingeklappt und lässt sich über die Zeile „Filter“ aufklappen. Eine Plakette zeigt, wie viele Filter aktiv sind.

> 💡 **Tipp:** Ist oben in der Kopfzeile eine Formation aktiv, werden hier automatisch nur die Ausrückungen **dieser Formation** angezeigt (plus formationsübergreifende Ausrückungen ohne Formationszuordnung). Mehr dazu: → [Formationen](formationen.md)

---

## Ausrückung anlegen

**Datei:** `ausrueckung_bearbeiten.php`  
**Berechtigung:** `ausrueckungen – schreiben`

![Ausrückungen anlegen](screenshots/ausrueckungen2.png)

1. Klicke auf **+ Neue Ausrückung**
2. Fülle das Formular aus
3. Klicke auf **Speichern**

### Formularfelder

| Feld | Pflicht | Beschreibung |
|---|---|---|
| Titel | ✅ | Name der Ausrückung |
| Start Datum | ✅ | Startdatum der Veranstaltung |
| Ende Datum | - | Enddatum der Veranstaltung |
| Uhrzeit | – | Beginn der Ausrückung |
| Treffpunkt-Uhrzeit | – | Vorankunft für Aufbau etc. |
| Veranstaltungsort | – | Bezeichnung, z. B. Musikheim oder Festzelt. Schon verwendete Orte werden vorgeschlagen; bei der Auswahl werden Straße, PLZ und Ort mit ausgefüllt |
| Straße, PLZ, Ort | – | Adresse des Veranstaltungsorts, getrennt wie im BMV |
| Adresse | – | Detaillierte Adresse |
| Status | ✅ | geplant / bestätigt / abgesagt |
| Formation | – | Nur sichtbar, wenn Formationen angelegt sind. Legt fest, welche Mitglieder zur Anwesenheit eingeladen werden (siehe unten). Leer = für alle Formationen |
| Beschreibung | – | Weitere Informationen |
| Uniform | – | Kleiderordnung für diesen Termin |
| Treffpunkt / Treffpunkt-Uhrzeit | – | Vorankunft für Aufbau etc. |
| Notizen | – | Interne Anmerkungen, nicht öffentlich sichtbar |
| BMV-Anlass | – | In welcher Zeile die Ausrückung im [BMV-Jahresbericht](bmv-jahresbericht.md) zählt. Leer = aus dem Typ |
| Probenart | – | Nur bei Proben: Vollprobe oder Teilprobe (für den Jahresbericht) |
| Auf der Homepage zeigen | – | Nur mit eingeschalteter [Homepage](homepage.md). Der Termin erscheint öffentlich auf der Vereins-Homepage (ohne Notizen). Neue Konzerte, Feste, Ausrückungen und Wertungen haben das Häkchen von selbst, Proben nicht |

> 💡 **Tipp:** Ist oben in der Kopfzeile eine Formation aktiv, wird sie beim Anlegen automatisch als Formation der neuen Ausrückung vorausgewählt.

### Wiederkehrende Ausrückungen (Serie)

Beim Anlegen unter **Wiederholen** einen Rhythmus wählen – *jede Woche*, *alle 2 Wochen*, *jeden Monat (gleicher Tag)* oder *jeden Monat (gleicher Wochentag, z. B. 2. Freitag)* – und das **Bis**-Datum. Jede Wiederholung wird eine eigene Ausrückung mit eigener Anmeldeliste (höchstens 120 auf einmal). In der Liste erkennt man sie am Symbol <i class="bi bi-arrow-repeat"></i>.

Beim **Bearbeiten** einer Ausrückung aus einer Serie wählt man:

- **Nur für diesen Termin** – z. B. eine Probe fällt aus oder findet woanders statt.
- **Für diesen und alle folgenden** – alle Angaben, Uhrzeit und Dauer werden übernommen; jeder Termin behält seinen Tag. Wird das Datum verschoben (z. B. Freitag → Samstag), verschieben sich die folgenden um gleich viele Tage.

**Diesen und alle folgenden löschen** gibt es ebenfalls beim Bearbeiten; einzelne Termine löscht man wie gewohnt in der Liste.

### Automatische Anwesenheitsliste

Beim **Speichern einer neuen Ausrückung** legt Syncopa automatisch für jedes betroffene Mitglied einen Anwesenheits-Eintrag mit Status „keine Antwort" an:

- Ist der Ausrückung eine **Formation** zugeordnet, werden nur die **aktiven Mitglieder dieser Formation** eingetragen.
- Ist **keine Formation** zugeordnet, werden **alle aktiven Mitglieder** des Vereins eingetragen.

Dadurch muss niemand die Anmeldeliste manuell befüllen – jedes betroffene Mitglied kann sofort auf der Übersichtsseite zu- oder absagen.

Die Anmeldelisten **kommender** Ausrückungen werden bei jedem Aufruf der Ausrückungsliste und der Detailseite mit den aktuellen Mitgliedern abgeglichen: Neue oder neu zugeordnete Mitglieder (z. B. nach dem BMV-Abgleich der Mitgliedsarten oder einer Formationszuordnung) kommen als „keine Antwort“ dazu. Wechselt die Formation einer Ausrückung, fallen nur unberührte Einträge weg – wer schon geantwortet hat, bleibt stehen. Vergangene Ausrückungen bleiben unverändert.

> 💡 Als aktiv zählt die **Mitgliedsart** (Stammdaten → Mitgliedsarten, „zählt als aktiv“). Mitglieder ohne laufende Mitgliedsart gelten als ausgetreten und erscheinen nicht in der Anmeldeliste.

---

## Detailansicht einer Ausrückung

**Datei:** `ausrueckung_detail.php`

![Ausrückungen Detail](screenshots/ausrueckungen3.png)

Die Detailseite zeigt:

- Alle Termindaten auf einen Blick
- **Anmeldeliste** mit Status jedes Mitglieds:
  - ✅ Zugesagt
  - ❌ Abgesagt  
  - ❓ Noch keine Antwort
- **Grund** der Mitglieder (z.B. Begründung bei Absage)
- Zusammenfassung: Wie viele haben zugesagt / abgesagt mit Registeraufteilung
- Zähler über der Anmeldeliste: ✓ zugesagt · ? ungewiss · ✗ abgesagt · – keine Antwort (grau)

### Live-Aktualisierung

Die Anmeldeliste, die Zähler und die Karten „Zusagen“ / „Absagen“ aktualisieren sich alle 15 Sekunden von selbst („● Live“ mit Uhrzeit über der Liste). So sieht z. B. der Kapellmeister sofort, wer zu- oder absagt. Geänderte Zeilen und neue Namen leuchten kurz auf. Ist der Browser-Tab im Hintergrund, wird nicht abgefragt.

### Anmeldeliste bearbeiten

**Berechtigung:** `ausrueckungen – schreiben`

![Anmeldeliste am Handy](screenshots/ausrueckungen6.png)

- Bei jedem Mitglied stehen die Knöpfe **Ja**, **Ungewiss** und **Nein**. Die Wahl wird **sofort gespeichert** („✓ Gespeichert“ unter der Zeile)
- **Nein** öffnet ein Fenster für den Grund. Er ist freiwillig, ohne Grund gilt die Absage als unentschuldigt. Mit **Abbrechen** bleibt alles, wie es war
- Der Grund steht unter den Knöpfen. Ein Klick darauf (oder noch einmal auf **Nein**) ändert ihn. Bei **Ja** und **Ungewiss** wird er entfernt
- Der Pfeil neben den Knöpfen setzt auf „Keine Antwort“ zurück
- Am Handy steht „Gemeldet am“ unter dem Namen

---

## An- und Abmeldung

Mitglieder können sich selbst zu Ausrückungen an- oder abmelden:

![Ausrückungen Startseite](screenshots/ausrueckungen1.png)

1. Ausrückungen auf der Startseite
2. Auf ✅ oder ❓ oder ❌ klicken
3. Optional bei ❌: Grund hinterlassen
4. Status wird sofort gespeichert
5. Optimiert für Mobilgeräte (Smartphone)

![Ausrückungen Abstimmung](screenshots/ausrueckungen4.png)

Administratoren können den Status für beliebige Mitglieder auf der Ausrückung Detailseite setzen.

---

## Kalender abonnieren (iCal)

![Ausrückungen abonieren](screenshots/ausrueckungen5.png)

Mit dem iCal-Export können alle Vereinstermine in externe Kalender-Apps eingebunden werden. Die Links sind persönlich und enthalten einen geheimen Schlüssel – siehe [Kalender → Persönliche Links](kalender.md#persönliche-links).

### Export Auswahl

Es kann zwischen 1. "Ausrückungen abonnieren" und 2. "Ausrückungen + Termine" abonnieren gewählt werden

1. hier werden nur die Ausrückungen abonniert
2. hier werden auch die Termine aboniert (Sitzungen, sonstige Termine)

### Google Calendar

1. Navigiere zu **Kalender → Abonnement**
2. Kopiere die **iCal-URL**
3. Öffne Google Calendar
4. Klicke auf **„+"** neben „Andere Kalender"
5. Wähle **„Per URL"** und füge die URL ein
6. Klicke **Kalender hinzufügen**

### Apple Kalender (iOS / macOS)

1. Kopiere die iCal-URL aus Syncopa
2. Öffne auf dem iPhone: **Einstellungen → Kalender → Account hinzufügen → Andere → Kalenderabo hinzufügen**
3. Füge die URL ein → **Weiter** → **Sichern**

### Microsoft Outlook

1. Öffne Outlook
2. Klicke auf **Kalender hinzufügen → Aus dem Internet**
3. Füge die iCal-URL ein → **OK**

> ℹ️ **Hinweis:** Eine direkte Synchronisation mit **Google Calendar** (automatisches Anlegen/Ändern von Google-Kalender-Einträgen durch Syncopa selbst) ist im System als Option vorbereitet, aber standardmäßig deaktiviert und für den produktiven Einsatz noch nicht fertiggestellt. Für den Kalenderabgleich mit Google, Apple oder Outlook wird aktuell der iCal-Abo-Link oben verwendet – das funktioniert zuverlässig in alle Richtungen.

---

## Kalendervorschau

**Datei:** `kalender_vorschau.php`

Die Vorschau zeigt eine Liste aller zukünftigen Ausrückungen, die im iCal-Export enthalten sind – praktisch, um vor dem Abonnieren zu prüfen, ob alle erwarteten Termine dabei sind.
## In WhatsApp oder Telegram teilen

Mit dem Knopf **WhatsApp** (bzw. **Telegram** oder **WhatsApp & Telegram**, je nach Einstellung) in der Detailansicht erstellt Syncopa eine fertige Nachricht: Ankündigung, Erinnerung, Änderung oder Absage.
- **WhatsApp:** Syncopa öffnet WhatsApp damit, gesendet wird in der Community bzw. Gruppe von Hand.
- **Telegram:** Der Bot des Vereins sendet die Nachricht direkt.

Details unter [WhatsApp](whatsapp.md) und [Telegram](telegram.md).

## Gespielte Stücke eintragen

Bei der Ausrückung unter **Programm → Stücke eintragen** (auch am Handy): Stück suchen und antippen. Gespeichert wird sofort. Mit **+** und **−** stellst du ein, wie oft es gespielt wurde. **Gespielt** zeigt nur die gewählten Stücke.

Mit BMV-Anbindung sind Stücke ohne [AKM-Zuweisung](noten.md#akm-zuweisung) mit einem Schloss gekennzeichnet und nicht wählbar.

## Veranstalter und AKM

Mit BMV-Anbindung gibt es beim Bearbeiten einer Ausrückung (nicht bei Proben) diese Angaben:

- **AKM-Programmmeldepflicht:** Nur damit meldet der BMV die Veranstaltung an die AKM. Ob sie meldepflichtig ist, weiß der Veranstalter. Das Häkchen ist nie vorab gesetzt.
- **AKM-Kopfquote:** nur zusammen mit „AKM-Programmmeldepflicht“ wählbar.
- **Veranstalter** mit Adresse. **Wir sind der Veranstalter** trägt die eigenen Vereinsdaten ein, frühere Veranstalter werden vorgeschlagen.

Fehlt für die Meldung noch etwas (Veranstalter, Zeiten, Ort oder Stücke), steht das bei der Ausrückung.

## Abgleich mit dem BMV

Ist der [automatische Abgleich](bmv-daten.md#automatischer-abgleich-der-ausrückungen) eingeschaltet, wird jede gespeicherte Ausrückung mit dem Haken **In den BMV übertragen** an den BMV übertragen. Ohne Haken bleibt sie nur in Syncopa; entfernst du ihn später, wird der Eintrag im BMV gelöscht. Einmal am Tag und nach jeder Anmeldung holt Syncopa die Einträge des laufenden Jahres. Oben auf der Seite steht der letzte Abgleich mit dem Knopf **Jetzt abgleichen**.

## Sperre nach der AKM-Meldung

Der BMV meldet Veranstaltungen zum Monatsende an die AKM. Sobald das geschehen ist, können **Anwesenheit, Stücke, Datum, Typ und AKM-Angaben nicht mehr geändert** und die Ausrückung nicht mehr gelöscht werden. Das Datum steht oben bei der Ausrückung. Syncopa fragt den Stand bei vergangenen Terminen höchstens alle 6 Stunden im BMV ab.
