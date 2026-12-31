# Protokoll

**Datei:** `protokoll.php` · **Menü:** System → Protokoll · **Berechtigung:** nur Administratoren

Das Protokoll schreibt mit, **wer wann was gemacht hat** – automatisch in allen Bereichen, ohne dass dafür etwas eingestellt werden muss.

## Was mitgeschrieben wird

| Ereignis | Beispiel |
|---|---|
| Anlegen, Ändern, Löschen | „Mitglied ‚Huber Max‘ geändert“, „Ausrückung ‚Frühschoppen‘ neu“, „3× Mitglied neu: …“ |
| Anmeldung / Abmeldung | auch **fehlgeschlagene** Anmeldungen mit dem versuchten Benutzernamen |
| Exporte | Mitgliederliste, Kassabuch, Protokoll-Download |
| Gesendete E-Mails | „E-Mail gesendet von obmann@… an 12 Empfänger“ (ohne Betreff und Inhalt) |

Jeder Eintrag hat Zeit, Benutzer, Bereich (Mitglieder, Kassabuch …), eine Beschreibung, die Seite und die IP-Adresse.

**So werden Datensätze benannt:** Mitglieder mit Name und Mitgliedsnummer, Zuordnungen mit beiden Seiten, z. B. „Instrument beim Mitglied „Huber Max (Nr. 123) – Trompete“ neu“ oder „Anwesenheit „Huber Max (Nr. 123) – Gesamtprobe (13.11.2026)“ geändert“. Betrifft eine Aktion viele Datensätze, stehen die Anzahl und die ersten 5 Namen dabei. Einträge aus der Zeit vor 2.41.0 zeigen bei Zuordnungen nur eine interne Nummer (#…).

**Geänderte Felder** stehen in Klammern, z. B. „Mitglied „Huber Max (Nr. 123)“ geändert (Telefon, Straße)“. Ohne Klammer wurde gespeichert, ohne dass sich ein sichtbares Feld geändert hat (etwa nur der Stand des BMV-Abgleichs). „u. a.“ heißt: Es waren mehr Felder oder Datensätze, als verglichen wurden.

**Nicht** gespeichert werden Inhalte: weder die alten oder neuen Werte noch Passwörter oder Mailtexte – nur, *welcher* Datensatz und welche Felder betroffen waren. Bloßes Ansehen von Seiten wird nicht mitgeschrieben. Wird ein Vorgang abgebrochen (z. B. ein Import mit Fehler), erscheint er nicht im Protokoll, weil auch nichts gespeichert wurde.

## Ansehen und filtern

- **Von / Bis** (Standard: die letzten 30 Tage), **Benutzer**, **Bereich** und **Suche** (Name, Aktion, IP)
- Die Liste ist nach Zeit sortiert, neueste oben. Farben: rot = gelöscht bzw. fehlgeschlagene Anmeldung, gelb = Export, grau = An-/Abmeldung
- **Als Log-Datei herunterladen** speichert die gefilterten Einträge als CSV-Datei (öffnet in Excel). Auch der Download wird protokolliert.

## Aufbewahrung

Unten auf der Seite: wie viele **Tage** die Einträge aufbewahrt werden (Standard 365, mindestens 30). Ältere Einträge werden automatisch gelöscht.

> 🔒 Das Protokoll enthält personenbezogene Daten (wer hat sich wann von welcher IP-Adresse angemeldet). Es ist deshalb nur für Administratoren sichtbar und wird nicht länger als eingestellt aufbewahrt.

## Technisch

Die Datenbank-Schicht (`classes/Database.php`) meldet jedes INSERT/UPDATE/DELETE an `classes/Protokoll.php`. Bei ändernden Anfragen (POST) wird daraus am Ende **ein** Eintrag in der Tabelle `aktivitaetslog` geschrieben. Technische Tabellen (Anmeldeversuche, Spamfilter-Zähler, Live-Notenpult) werden übergangen. Cron-Aufgaben und Datenbank-Anpassungen beim Update erscheinen nicht.
