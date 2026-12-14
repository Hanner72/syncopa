# BMV Daten holen

**Datei:** `bmv_daten.php` · **Menü:** Verwaltung → BMV Online · **Berechtigung:** Modul „BMV Online“ in der Rechte-Matrix (Administratoren immer)

Syncopa holt Vereinsdaten, Mitglieder (mit Ehrungen, Funktionen, Instrumenten, Prüfungen und Mitgliedsarten), Noten und das Inventar aus dem Blasmusikverband (BMV). **Im BMV wird dabei nichts geändert.** Nur [Proben und Ausrückungen](#automatischer-abgleich-der-ausrückungen) überträgt Syncopa auf Wunsch auch an den BMV.

Jeder Bereich zeigt zuerst eine **Vorschau**, was sich ändern würde. Übernommen wird erst mit dem Knopf **Übernehmen**.

| Recht „BMV Online“ | Was geht |
|---|---|
| Lesen | Vorschau aller Bereiche ansehen |
| Schreiben | Daten übernehmen, Inventar-Datei hochladen, Proben und Ausrückungen an den BMV übertragen |

> 💡 Der Menüpunkt erscheint nur, wenn unter [Einstellungen → BMV](einstellungen.md#bmv-anbindung) die Anbindung aktiv ist und die Zugangsdaten eingetragen sind. Ohne Anbindung gibt es unter **Verband** nur den [BMV-Jahresbericht](bmv-jahresbericht.md).

---

## Vereinsdaten

Gegenüberstellung der Vereinsdaten (Name, Adresse, Kontakt …): links der Stand in Syncopa, rechts im BMV. Abweichende Felder sind markiert. **Übernehmen** schreibt den BMV-Stand in Syncopa.

## Mitglieder

Die Vorschau ist in drei Gruppen geteilt:

| Gruppe | Was beim Übernehmen passiert |
|---|---|
| **Neu im BMV** | Die Musiker werden in Syncopa angelegt, mit dem Status „überprüfen“ |
| **Geändert im BMV** | Die genannten Felder werden mit dem BMV-Stand überschrieben |
| **Nur in Syncopa** | Die Mitglieder werden nur markiert, **nicht gelöscht** |

Mitgeholt werden außerdem **Funktionen, Ehrungen, Instrumente, Prüfungen und Mitgliedsarten**. Einträge, die im BMV gelöscht wurden, werden auch in Syncopa entfernt. Eigene Einträge aus Syncopa bleiben erhalten; gibt es denselben Eintrag auch im BMV, wird er damit verknüpft. Einträge aus dem BMV sind beim Mitglied gesperrt und lassen sich nur im BMV ändern.

Die **Namen** zu Funktionen, Bereichen, Ehrenzeichen, Instrumenten, Prüfungen und Mitgliedsarten holt Syncopa aus den Namenslisten des BMV (Zugriffspunkte `SetupFunktionen`, `SetupEhrenzeichen` usw.). Das geschieht beim Übernehmen und höchstens einmal am Tag beim Öffnen dieses Reiters. Der BMV ist dabei maßgeblich. Nummern, die der BMV nicht mehr zur Auswahl anbietet (z. B. alte Ehrenzeichen), erscheinen bei eigenen Einträgen nicht mehr in der Auswahl, außer ein Mitglied hat sie schon.

**Register und Instrumente** unter Stammdaten werden dabei ebenfalls mit dem BMV abgeglichen (siehe [Stammdaten](stammdaten.md#register-und-instrumente-aus-dem-bmv)).

Danach bestimmt die **laufende Mitgliedsart**, ob ein Mitglied als aktiv zählt (siehe [Mitgliedsarten](stammdaten.md#mitgliedsarten)). Die Ehrungen erscheinen unter [Ehrungen](ehrungen.md).

### Holen der Mitglieder ausschalten

Werden die Mitglieder in Syncopa verwaltet, würde jedes Übernehmen die Änderungen mit dem BMV-Stand überschreiben. Unter **Einstellungen → BMV-Anbindung → Daten aus dem BMV holen** lässt sich das Holen deshalb für **Mitglieder** ausschalten. Danach gilt:

- Der Knopf **Mitglieder übernehmen** fehlt. Der Reiter zeigt nur noch die Unterschiede zum BMV.
- Im Menü und in den Einstellungen erscheint kein Hinweis mehr auf neue oder geänderte Mitglieder.
- In der Laufbahn lassen sich auch die Einträge aus dem BMV ändern und löschen, ebenso Mitgliedsart und Austritt. Geänderte sind mit „BMV, geändert“ gekennzeichnet.
- Mitglieder ohne BMV-ID lassen sich mit **Nur verknüpfen** dem BMV zuordnen. Das trägt nur die BMV-ID ein; sie wird gebraucht, um die Anwesenheit bei Ausrückungen zu übertragen.

Im BMV wird dabei nichts geändert. Wird das Holen wieder eingeschaltet, überschreibt das nächste **Mitglieder übernehmen** die Änderungen aus Syncopa; gelöschte BMV-Einträge kommen zurück.

## Noten

Holt das Notenarchiv des Vereins aus dem BMV. Die Vorschau zeigt jedes Stück mit BMV-Nummer, Titel, Komponist/Bearbeiter, Musikart, ob Notenmaterial vorhanden ist, und **was passiert** (neu, zusammengeführt, ergänzt, unverändert).

- Stücke **ohne Notenmaterial** werden standardmäßig übersprungen; per Häkchen lassen sie sich mitnehmen.
- Die Noten werden danach **in Syncopa gepflegt** – an den BMV wird nichts zurückgeschickt.
- Holst du später erneut, kommen nur neue Stücke dazu. Bei vorhandenen werden nur leere Felder ergänzt, deine Änderungen bleiben.
- Führt der BMV ein Stück mehrfach, ist es gekennzeichnet und wird mehrfach übernommen.

## Proben & Ausrückungen

Vergleicht die Proben, Veranstaltungen und Sitzungen im BMV mit den [Ausrückungen](ausrueckungen.md) in Syncopa, Jahr für Jahr. Der Reiter ist nur eine Übersicht. Übertragen wird beim [automatischen Abgleich](#automatischer-abgleich-der-ausrückungen).

| Bereich | Inhalt |
|---|---|
| **In beiden vorhanden** | Termine, die zusammengehören (nach Datum, Art, Bezeichnung und Beginn), mit allen Abweichungen |
| **Nur im BMV** | Einträge ohne passenden Termin in Syncopa |
| **Nur in Syncopa** | Termine, die im BMV fehlen, noch kommen oder abgesagt sind |

- Verglichen werden Art und Anlass, Bezeichnung, Beginn und Ende, Ort, Absage, Teilnehmer und Stücke. Was in Syncopa gar nicht eingetragen ist, steht als „nicht eingetragen“ da und zählt nicht als Abweichung.
- **Teilnehmer:** Eine Zusage in Syncopa gilt als *anwesend*, eine Absage mit Grund als *entschuldigt*, eine Absage ohne Grund als *unentschuldigt*. Wer nicht geantwortet oder „ungewiss“ gewählt hat, gilt als *entschuldigt*. Verglichen wird erst, wenn mindestens eine Zu- oder Absage eingetragen ist.
- **AKM-Meldung:** Das Datum mit dem Schloss kommt vom BMV und zeigt, wann die Veranstaltung an die AKM gemeldet wurde. Danach sind Anwesenheit und Stücke der Ausrückung [gesperrt](ausrueckungen.md#sperre-nach-der-akm-meldung).

## Automatischer Abgleich der Ausrückungen

Einschalten unter **Einstellungen → BMV Zugangsdaten → Ausrückungen automatisch mit dem BMV abgleichen**. Standardmäßig ist er aus.

> Schalte ihn nur in **einer** Installation ein. Ein Testserver mit denselben Zugangsdaten würde sonst in denselben BMV-Verein schreiben.

| Richtung | Wann | Was |
|---|---|---|
| **Syncopa → BMV** | gleich nach jedem Speichern einer Ausrückung, der Anwesenheit oder der Stücke | der ganze Eintrag mit Teilnehmern und Stücken |
| **BMV → Syncopa** | einmal am Tag und nach jeder Anmeldung | Einträge des **laufenden Jahres**. Was in Syncopa fehlt, wird angelegt |

- Der Abgleich läuft im Hintergrund. Auf der Seite **Ausrückungen** stehen der letzte Abgleich, offene Übertragungen und Fehler, dazu der Knopf **Jetzt abgleichen**. Bei der einzelnen Ausrückung steht, ob sie im BMV eingetragen ist.
- **Wer hat recht?** Was im BMV seit dem letzten Abgleich geändert wurde, kommt nach Syncopa. Sonst gilt Syncopa. Beim ersten Abgleich ergänzt Syncopa nur, was leer ist.
- **Teilnehmer und Stücke** werden immer als ganze Liste gesendet. Nimmst du in Syncopa ein Stück weg, ist es nach dem Speichern auch im BMV weg. Gäste und Stücke, die es in Syncopa nicht gibt, bleiben im BMV stehen.
- Zusage = *anwesend*, Absage mit Grund oder keine Antwort = *entschuldigt*, Absage ohne Grund = *unentschuldigt*. Die Teilnehmer werden übertragen, sobald mindestens eine Zu- oder Absage eingetragen ist. Bei Sitzungen zählt nur, wer geantwortet hat.
- **Einzelne Ausrückungen ausnehmen:** Beim Bearbeiten gibt es den Haken **In den BMV übertragen**, bei neuen Ausrückungen ist er gesetzt. Entfernst du ihn später, wird der Eintrag im BMV gelöscht, in Syncopa bleibt die Ausrückung. Setzt du ihn wieder, wird sie neu eingetragen. Findet Syncopa zu einer Ausrückung ohne Haken einen passenden Eintrag im BMV, gehören die beiden zusammen und der Haken wird gesetzt.
- **Löschen:** Löschst du eine Ausrückung in Syncopa, wird sie auch im BMV gelöscht. Ist der Abgleich ausgeschaltet, bleibt sie im BMV stehen. Umgekehrt löscht Syncopa nichts: Wird ein Eintrag im BMV gelöscht, bleibt die Ausrückung in Syncopa und wird beim nächsten Speichern neu eingetragen.
- Was schon an die AKM gemeldet ist, ändert und löscht Syncopa im BMV nie.
- Aus dem BMV angelegte Ausrückungen sind intern, erscheinen also nicht auf der Homepage. In der Liste siehst du sie mit **Interne Termine zeigen**.
- Ist der BMV nicht erreichbar, versucht es Syncopa nach 15 Minuten wieder. Es geht nichts verloren.

## Inventar

![BMV Inventar](screenshots/bmvdaten2.png)

Das Vereinsinventar liefert die BMV-Schnittstelle nicht. Deshalb:

1. Im BMV-Portal unter **Inventar → CSV-Export** die Datei herunterladen
2. Hier hochladen (**Hochladen und prüfen**, höchstens 5 MB) – noch wird nichts übernommen
3. **Instrumentart zuordnen:** zu jeder Bezeichnung aus dem BMV die passende Instrumentart in Syncopa. Vorschläge sind eingetragen, die Wahl wird für den nächsten Import gemerkt.
4. **Instrumente prüfen:** Inventarnummer, Bezeichnung, Fabrikat/Seriennummer, Kauf, Zuteilung und was passiert
5. **Übernehmen**

Übernommen werden nur Einträge vom Typ „Instrument“. Werte, die in Syncopa schon eingetragen sind, bleiben erhalten – aus dem BMV werden nur leere Felder ergänzt. Die Zuteilung an Mitglieder läuft über das Mitglied im BMV bzw. Name und Geburtsdatum; ohne passendes Mitglied wird das Instrument ohne Zuteilung übernommen.

---

## Hinweis auf neue Daten

Syncopa prüft in dem unter Einstellungen eingestellten Abstand, ob es im BMV Neues gibt. Gibt es Neues, erscheint in den Einstellungen ein Hinweis, und am Menüpunkt **BMV Online** zeigt eine gelbe Zahl, wie viele Änderungen warten.
