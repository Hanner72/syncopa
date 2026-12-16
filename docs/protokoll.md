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

**Nicht** gespeichert werden Inhalte: weder die geänderten Werte noch Passwörter oder Mailtexte – nur, *welcher* Datensatz betroffen war. Bloßes Ansehen von Seiten wird nicht mitgeschrieben. Wird ein Vorgang abgebrochen (z. B. ein Import mit Fehler), erscheint er nicht im Protokoll, weil auch nichts gespeichert wurde.

## Ansehen und filtern

- **Von / Bis** (Standard: die letzten 30 Tage), **Benutzer**, **Bereich** und **Suche** (Name, Aktion, IP)
- Die Liste ist nach Zeit sortiert, neueste oben. Farben: rot = gelöscht bzw. fehlgeschlagene Anmeldung, gelb = Export, grau = An-/Abmeldung
- **Als Log-Datei herunterladen** speichert die gefilterten Einträge als CSV-Datei (öffnet in Excel). Auch der Download wird protokolliert.

## Aufbewahrung

Unten auf der Seite: wie viele **Tage** die Einträge aufbewahrt werden (Standard 365, mindestens 30). Ältere Einträge werden automatisch gelöscht.

> 🔒 Das Protokoll enthält personenbezogene Daten (wer hat sich wann von welcher IP-Adresse angemeldet). Es ist deshalb nur für Administratoren sichtbar und wird nicht länger als eingestellt aufbewahrt.

## Technisch

Die Datenbank-Schicht (`classes/Database.php`) meldet jedes INSERT/UPDATE/DELETE an `classes/Protokoll.php`. Bei ändernden Anfragen (POST) wird daraus am Ende **ein** Eintrag in der Tabelle `aktivitaetslog` geschrieben. Technische Tabellen (Anmeldeversuche, Spamfilter-Zähler, Live-Notenpult) werden übergangen. Cron-Aufgaben und Datenbank-Anpassungen beim Update erscheinen nicht.
