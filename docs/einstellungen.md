# Einstellungen

**Datei:** `einstellungen.php`
**Berechtigung:** Nur **Administratoren**

Unter Einstellungen wird das globale Verhalten der Applikation konfiguriert.

![Einstellungen](screenshots/einstellungen1.png)

---

## Vereinseinstellungen

| Feld | Beschreibung |
|---|---|
| Vereinsname | Erscheint in der Navigation und im PDF-Export |
| Ort | Vereinsort |

---

## Mitgliedsbeiträge

Hier wird festgelegt, wie hoch der jährliche Mitgliedsbeitrag ist und für welche Mitgliederkategorien er anfällt.

| Feld | Beschreibung |
|---|---|
| Beitrag für aktive Mitglieder pro Jahr (€) | Standardbetrag |
| Beitrag für Passive (€) | Abweichender Betrag, falls gewünscht |
| Fälligkeit im Monat | Monat, in dem der Beitrag fällig wird |
| Bezahlte Beiträge ins Kassabuch | **Automatisch** (jeder bezahlte Beitrag wird sofort gebucht) oder **Selbst übernehmen** (nur als bezahlt markieren, später gesammelt oder ausgewählt buchen, siehe [Kassabuch](finanzen.md)) |
| Beitragspflicht nach Status | Häkchen bei „Aktive", „Passive", „Ehrenmitglieder", „Ausgetretene" – nur angehakte Kategorien erhalten automatisch generierte Beiträge |

> 💡 **Tipp:** Nur bei dem Mitgliedsstatus, der hier ein Häkchen bekommt, werden im Modul **Finanzen → Kassabuch → Beiträge verwalten** automatisch Beiträge generiert.

---

## WhatsApp

Alles für das Teilen von Terminen in der WhatsApp-Community, siehe [WhatsApp](whatsapp.md). Alle Angaben sind für euren Verein; nichts davon steht fix im Programm.

| Feld | Beschreibung |
|---|---|
| WhatsApp-Knöpfe anzeigen | Zeigt die WhatsApp-Knöpfe bei Ausrückungen, im Kalender, im Dashboard und das Menü **WhatsApp**, für alle mit `ausrueckungen – schreiben`. Standardmäßig ein. |
| Einladungslink der Community | Link aus WhatsApp (`https://chat.whatsapp.com/…`). Daraus entstehen QR-Code, Aushang und „Infos per WhatsApp“ auf der Homepage. Andere Links werden abgelehnt. Häkchen **Auf der Homepage und dem Aushang zeigen** (Vorgabe an) |
| Hinweis beim Senden | z. B. der Name der Community; erscheint im Teilen-Fenster |
| Gruß am Ende jeder Nachricht | Vorgabe „Musikalische Grüße, euer [Vereinsname] 🎶“; leer = ohne Gruß |
| Erinnerung vorschlagen | Wie viele Tage vor dem Termin das Dashboard an die Erinnerung erinnert |
| Am PC öffnen mit | **WhatsApp Web** (Browser, Vorgabe) oder **WhatsApp-App**. Am Handy wird immer die App geöffnet |
| Standard-Gruppe | Vorgeschlagene Gruppe, wenn für die Termin-Art nichts eingetragen ist (Vorgabe „Ankündigungen“) |
| Einladungslink am Ende jeder Nachricht | „Freunde auch informieren? Hier beitreten: …“ |
| Gruppen der Community | Name und Gruppenlink (`https://chat.whatsapp.com/…`) je Gruppe. Diese stehen im Teilen-Fenster unter „Senden an“; mit Link wird die Gruppe direkt geöffnet. Mit **auf der Homepage** erscheint die Gruppe mit QR-Code auf der Homepage und dem Aushang, mit **ℹ️ Termin-Seite** der Link zur Homepage-Seite des Termins (nur bei Terminen mit „Auf der Homepage zeigen“), mit **🗳️ Abstimm-Link** bei Ausrückungen der Link zum Zu-/Absagen |
| Gruppe je Termin-Art | Welche Gruppe im Teilen-Fenster vorgewählt ist, je Art von Ausrückung und Kalender-Termin |
| Aushang: Überschrift, Text | Text auf dem Aushang mit QR-Code |

## Telegram

Nachrichten über einen eigenen Telegram-Bot direkt in Kanal oder Gruppe senden, siehe [Telegram](telegram.md). Unabhängig von WhatsApp ein- und ausschaltbar.

| Feld | Beschreibung |
|---|---|
| Telegram verwenden | Schaltet „An Telegram senden“ im Teilen-Fenster ein. Standardmäßig aus. Braucht Bot-Token und mindestens einen Kanal bzw. eine Gruppe |
| Bot-Token | Von @BotFather. Wird verschlüsselt gespeichert und nie angezeigt; leer lassen = unverändert. **Prüfen** zeigt den Namen des Bots |
| Kanäle und Gruppen | Name und Chat-ID (`@kanalname` oder `-100…`). **Chats suchen** findet die ID, **Test** sendet eine Testnachricht |
| … Einladungslink | Je Kanal bzw. Gruppe `https://t.me/…` (optional) – daraus ein QR-Code; mit **Auf der Homepage und dem Aushang zeigen** erscheint er dort |
| … ℹ️ Link zur Termin-Seite | Bei Terminen mit „Auf der Homepage zeigen“ den Link zur Homepage-Seite des Termins einfügen |
| … 🗳️ Abstimm-Link (Musikanten) | Bei Ausrückungen den Link zum Zu- oder Absagen in Syncopa einfügen, auch in automatischen Erinnerungen |
| … Einladungslink anhängen | Je Kanal bzw. Gruppe: „Freunde auch informieren? Hier beitreten: …“ ans Ende der Nachricht |
| … Erinnerungen für | Je Kanal bzw. Gruppe die Termin-Arten, für die er Erinnerungen bekommt. Wird beim Teilen dieser Termin-Arten auch vorgeschlagen |
| Standard-Ziel | Vorgeschlagen, wenn für die Termin-Art nichts angehakt ist, und für freie Nachrichten |
| Erinnerungen automatisch senden | Sendet fällige Erinnerungen selbst, ab der gewählten Uhrzeit. Braucht den Cron-Job `cron/messenger_erinnerungen.php` |

## E-Mail-Einstellungen

Falls Syncopa E-Mail-Benachrichtigungen versenden soll (z.B. bei neuen Benutzerregistrierungen), können hier SMTP-Server, Port und Absender-Adresse hinterlegt werden.

> **Für Administratoren:** Die eigentlichen Zugangsdaten (SMTP-Benutzer/-Passwort) werden aus Sicherheitsgründen in der `config.php` gepflegt, nicht in diesem Formular:
> ```php
> define('EMAIL_ENABLED',   true);
> define('EMAIL_SMTP_HOST', 'smtp.example.com');
> define('EMAIL_SMTP_PORT', 587);
> define('EMAIL_SMTP_USER', '...');
> define('EMAIL_SMTP_PASS', '...');
> define('EMAIL_FROM',      'verein@beispiel.at');
> define('EMAIL_FROM_NAME', 'Musikverein');
> ```

---

## BMV-Anbindung

![Einstellungen BMV](screenshots/einstellungen2.png)

Verbindung zum Datenservice des Blasmusikverbands (BMV). Geändert werden im BMV nur Proben und Ausrückungen, und nur mit eingeschaltetem Abgleich.

| Feld | Beschreibung |
|---|---|
| BMV-Anbindung aktiv | Schaltet alle BMV-Funktionen auf einmal frei bzw. ab (Daten holen, Prüfung auf neue Daten). Die Zugangsdaten bleiben gespeichert. |
| Ausrückungen automatisch mit dem BMV abgleichen | Überträgt jede gespeicherte Ausrückung an den BMV und holt die Einträge des laufenden Jahres, siehe [Automatischer Abgleich](bmv-daten.md#automatischer-abgleich-der-ausrückungen). Standardmäßig aus; nur in **einer** Installation einschalten. |
| Daten aus dem BMV holen: Mitglieder | Standardmäßig ein. Ausschalten, wenn die Mitglieder in Syncopa verwaltet werden: dann überschreibt der BMV nichts mehr, siehe [Holen ausschalten](bmv-daten.md#holen-der-mitglieder-ausschalten). |
| API-Link, E-Mail, Passwort | Zugang zum BMV-Datenservice. Das Passwort wird nur angezeigt als „gespeichert“; leer lassen, um es beizubehalten. |
| Land, Bezirk, Verein | Die **Vereinskennung**, z. B. `ST` / `16` / `13`. Sie steht auch auf dem [Jahresbericht](bmv-jahresbericht.md) und lässt sich auch bei ausgeschalteter Anbindung eintragen. |
| Auf neue Daten im BMV prüfen alle (Stunden) | z. B. 24 = einmal täglich. Geprüft wird beim Öffnen der Einstellungen; **Jetzt prüfen** prüft sofort. Gibt es Neues, erscheint oben ein Hinweis. |
| Jahresbericht senden an | E-Mail-Adresse des Bezirks- oder Landesverbands; dorthin wird der abgeschlossene Jahresbericht als PDF geschickt |

Ist die Anbindung aktiv und vollständig eingerichtet, erscheint im Menü **Verband → BMV Online** mit [BMV Daten holen](bmv-daten.md) und dem Jahresbericht. Ohne Anbindung gibt es dort nur den **BMV-Jahresbericht**.

---

## Registrieren und Passwort vergessen

| Feld | Beschreibung |
|---|---|
| Registrieren mit E-Mail erlauben | Zeigt auf der Login-Seite **Registrieren**, siehe [Registrieren mit E-Mail](benutzer.md#registrieren-mit-e-mail). Standardmäßig aus. |
| „Passwort vergessen?“ anbieten | Zeigt auf der Login-Seite **Passwort vergessen?**, siehe [Passwort vergessen](benutzer.md#passwort-vergessen). Standardmäßig ein. |
| E-Mails versenden über | Funktions-Postfach aus dem E-Mail-Programm. Ohne Postfach und ohne öffentliche Adresse von Syncopa wird beides nicht angeboten. |

## Spiele

Jedes Spiel einzeln ein- und ausschaltbar: **Registerprobe**, **Wer ist verstimmt?**, **Ventil-Held**. Eingeschaltete Spiele stehen im Menü in der Gruppe „Spiele“, für alle angemeldeten Benutzer. „Ranglisten zurücksetzen“ löscht alle Ergebnisse des jeweiligen Spiels. Siehe [Spiele](spiele.md).

## Google Calendar Integration

Diese Funktion ist derzeit noch in Entwicklung – „Coming soon".

---

## Nutzungsstatistik (Telemetrie)

Syncopa kann einmal täglich eine **anonyme** Nutzungsstatistik (Versionsnummer, Vereinsname) an den Syncopa-Server senden, um die Weiterentwicklung zu unterstützen. Es werden **keine personenbezogenen Daten** übertragen. Die Funktion kann jederzeit über den Schalter „Anonyme Nutzungsstatistik senden" aktiviert bzw. deaktiviert werden.

---

## Noten-Aufteilung: Instrument-Erkennung

Für das automatische Aufteilen von Noten-PDFs auf einzelne Stimmen verwendet Syncopa hinterlegte Erkennungsmuster pro Instrument. Diese werden über **Instrument-Pattern verwalten** (`noten_instrumente.php`) gepflegt.

Die vollständige Anleitung dazu findest du unter → [Noten – Erkennungsmuster verwalten](noten.md#erkennungsmuster-verwalten).

---

## Rollen & Berechtigungen

Über die Buttons **„Rollen verwalten"** und **„Berechtigungs-Matrix"** gelangst du direkt zur Rollen- und Rechteverwaltung.

→ Ausführliche Anleitung: [Rollen & Berechtigungen](rollen.md)

---

## Stammdaten

Register, Instrumententypen, Noten-Kategorien und weitere Grunddaten werden nicht hier, sondern unter **Stammdaten** gepflegt.

→ Ausführliche Anleitung: [Stammdaten](stammdaten.md)

---

## System-Informationen

Im Kasten „System-Informationen" sieht man auf einen Blick:

| Information | Beschreibung |
|---|---|
| PHP-Version | Auf dem Server installierte PHP-Version |
| MySQL-Version | Version der Datenbank |
| Anwendungs-Version | Aktuell installierte Syncopa-Version |
| Upload-Verzeichnis | Pfad des Upload-Ordners inkl. Hinweis, ob er beschreibbar ist |

> ⚠️ **Achtung:** Steht beim Upload-Verzeichnis „Nicht beschreibbar", können keine Dateien (Noten-PDFs, Fotos, Verträge etc.) hochgeladen werden. In diesem Fall müssen die Schreibrechte des Verzeichnisses auf dem Server angepasst werden.

---

## System-Update

**Datei:** `update.php`

Syncopa kann sich direkt aus dem Admin-Bereich heraus auf die neueste Version aktualisieren, ohne dass Dateien manuell per FTP hochgeladen werden müssen.

1. Navigiere zu **Einstellungen → System-Update** (oder direkt auf den Button „Update prüfen" bei den System-Informationen)
2. Beim Öffnen der Seite wird automatisch geprüft, ob eine neuere Version verfügbar ist – die installierte Version wird mit der aktuellsten Version auf GitHub verglichen
3. Ist eine neue Version verfügbar, werden die **Änderungen** (aus dem Changelog) zu dieser Version angezeigt
4. Klicke auf **„Jetzt auf neueste Version aktualisieren"** und bestätige die Sicherheitsabfrage
5. Das **Update-Protokoll** wird live angezeigt, während die neue Version heruntergeladen und installiert wird
6. Nach Abschluss erscheint „Update erfolgreich!" mit der neuen Versionsnummer

### Was passiert beim Update

- Die neueste Version wird als ZIP-Datei direkt von GitHub heruntergeladen
- Alle Programmdateien werden automatisch mit der neuen Version überschrieben
- Deine **eigene Konfigurationsdatei `config.php`** (Datenbank-Zugangsdaten, API-Keys) wird dabei **niemals überschrieben**
- Der **Upload-Ordner** (`uploads/` – Noten-PDFs, Fotos, Verträge etc.) bleibt vollständig erhalten
- Die Versionsnummer wird danach automatisch aktualisiert

> ⚠️ **Achtung:** Auch wenn `config.php` und Uploads sicher sind, empfehlen wir **vor jedem Update ein vollständiges Datenbank-Backup** zu erstellen – insbesondere wenn seit dem letzten Update neue Tabellen oder Spalten hinzugekommen sein könnten.

> ℹ️ Voraussetzung für das automatische Update ist eine aktive Internetverbindung des Servers sowie die aktivierten PHP-Erweiterungen `curl` (oder `allow_url_fopen`) und `ZipArchive`. Ist eine dieser Voraussetzungen nicht erfüllt, zeigt Syncopa einen Hinweis an, dass automatische Updates nicht verfügbar sind und die Dateien manuell aktualisiert werden müssen.

Das vollständige Changelog mit allen bisherigen Versionen lässt sich unten auf der Seite über **„Vollständiges Changelog"** aufklappen.
