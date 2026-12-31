# Telegram

Zusätzlich zu WhatsApp kann Syncopa Nachrichten über **Telegram** verschicken. Anders als bei WhatsApp sendet Syncopa hier **selbst**: Ein eigener Telegram-Bot des Vereins schreibt die Nachricht direkt in euren Kanal oder eure Gruppe. Kopieren und Einfügen entfällt, und Erinnerungen können automatisch gehen.

Telegram ist kostenlos. Mitglieder und Fans brauchen aber die Telegram-App. Am besten läuft Telegram **zusätzlich** zu WhatsApp: Wer Telegram hat, bekommt dort alles automatisch.

WhatsApp und Telegram werden in den Einstellungen getrennt ein- und ausgeschaltet. Ist beides an, wählst du im Teilen-Fenster oben **WhatsApp** oder **Telegram**.

**Berechtigung:** `ausrueckungen – schreiben` (bzw. Administrator). Einrichten nur als Administrator unter [Einstellungen → Telegram](einstellungen.md#telegram).

---

## Einrichten (einmalig)

1. **Kanal oder Gruppe anlegen** in Telegram, falls es noch keinen gibt. Für Ankündigungen eignet sich ein **Kanal**: Dort schreibt nur der Verein, alle anderen lesen.
2. **Bot anlegen:** In Telegram [@BotFather](https://t.me/BotFather) öffnen → `/newbot` → Namen (z. B. „Musikverein Musterdorf“) und Benutzernamen (muss auf `bot` enden) vergeben. BotFather schickt einen **Token** in der Form `123456789:ABC…`.
3. **Token eintragen:** Einstellungen → Telegram → Bot-Token → **Prüfen**. Es erscheint der Name des Bots. Der Token wird verschlüsselt gespeichert. Wer ihn kennt, kann im Namen des Bots schreiben, also nicht weitergeben. Bei Verdacht in BotFather mit `/revoke` einen neuen erzeugen.
4. **Bot hinzufügen:** Im Kanal bzw. in der Gruppe den Bot als **Administrator** hinzufügen, mit dem Recht „Nachrichten senden“.
5. **Chat-ID eintragen:** bei öffentlichen Kanälen `@kanalname`. Sonst im Kanal bzw. in der Gruppe eine Nachricht schreiben, dann in den Einstellungen **Chats suchen** → **übernehmen**. Mit **Test** schickt der Bot eine Testnachricht.
6. **Telegram verwenden** einschalten und speichern.

Du kannst mehrere Kanäle bzw. Gruppen eintragen, z. B. „Ankündigungen“ und „Aktive Musiker“. Je Eintrag legst du fest:
- **Einladungslink anhängen:** Der Beitritts-Link kommt ans Ende der Nachricht. Im Teilen-Fenster wird er beim Wechsel des Ziels automatisch ergänzt bzw. entfernt.
- **Erinnerungen für:** die Termin-Arten (z. B. Probe, Konzert, Besprechung), für die dieser Kanal bzw. diese Gruppe Erinnerungen bekommt. Eine Termin-Art kann bei mehreren Einträgen angehakt sein, dann geht die Erinnerung an alle. Beim Teilen wird der erste passende Eintrag vorgeschlagen.

Ist für eine Termin-Art nichts angehakt, gibt es dafür keine Telegram-Erinnerung; beim Teilen gilt dann das **Standard-Ziel**.

## Senden

1. Bei der Ausrückung, im Kalender oder im Dashboard auf den Teilen-Knopf klicken.
2. Oben **Telegram** wählen (wenn auch WhatsApp eingeschaltet ist).
3. Anlass und Ziel wählen, den Text bei Bedarf ändern.
4. **An Telegram senden.** Die Nachricht ist sofort im Kanal bzw. in der Gruppe.

Die Formatierung ist dieselbe wie bei WhatsApp: `*fett*`, `_kursiv_`, `~durchgestrichen~`. Am Ende steht, wenn eingeschaltet, der Telegram-Einladungslink.

Gesendete Nachrichten stehen unter **WhatsApp & Telegram → Zuletzt geteilt** (mit Abzeichen „Telegram“) und im Protokoll.

## Automatische Erinnerungen

Mit **Erinnerungen automatisch senden** schickt Syncopa die Erinnerung selbst:
- **Vorlauf:** wie unter WhatsApp „Erinnerung vorschlagen“, z. B. 1 Tag vorher.
- **Uhrzeit:** ab der eingestellten Uhrzeit, z. B. 18:00 Uhr.
- **Ziel:** alle Kanäle bzw. Gruppen, bei denen die Termin-Art unter „Erinnerungen für“ angehakt ist.
- **Welche Termine:** wie bei WhatsApp, also Ausrückungen (außer abgesagte) und Kalender-Termine, die auf der Homepage stehen oder schon geteilt wurden.

Jeder Termin bekommt höchstens eine Erinnerung. Im Dashboard erscheinen dann nur noch die WhatsApp-Erinnerungen.

Dafür braucht der Server einen **Cron-Job**, z. B. alle 15 Minuten:

```
*/15 * * * * php /pfad/zu/syncopa/cron/messenger_erinnerungen.php
```

Bei DirectAdmin: **Erweiterte Funktionen → Cronjobs**. Mit `-v` am Ende zeigt das Skript beim Testen, was es gesendet hat.

## Einladung

Den Einladungslink (`https://t.me/kanalname` oder den Link aus Kanal-Info → Einladungslinks) unter Einstellungen → Telegram eintragen. Dann gibt es:
- einen QR-Code unter **WhatsApp & Telegram**;
- auf dem **Aushang** beide QR-Codes nebeneinander;
- auf der Homepage die Seite „Infos per WhatsApp & Telegram“.

## Grenzen

- Eine Nachricht darf höchstens 4096 Zeichen haben.
- Der Bot kann nur dort schreiben, wo er Administrator ist.
- Ohne Internetverbindung des Servers zu `api.telegram.org` geht nichts. Die Fehlermeldung sagt dann „Telegram nicht erreichbar“.
