# Vereins-Homepage

**Menü:** Homepage · **Berechtigung:** Modul „Homepage“ in der Rechte-Matrix (Administratoren immer; Einschalten nur Administratoren)

Syncopa bringt eine fertige Homepage für den Verein mit. Sie wird in Syncopa verwaltet – Termine, Texte, Logo und Farben kommen von hier, doppelte Pflege entfällt.

- Die **Homepage** liegt im Hauptordner der Webseite (z. B. `www.verein.at`),
- **Syncopa** im Unterordner `/app` (z. B. `www.verein.at/app`). In der Fußzeile der Homepage führt **Verwaltung** dorthin.

---

## Einschalten

**Homepage → Allgemein → Einschalten** (nur Administratoren).

Dabei legt Syncopa im Ordner über Syncopa zwei kleine **Startdateien** an (`index.php` und `.htaccess`). Der eigentliche Programmcode bleibt in Syncopa und wird mit jedem Update mitgeliefert.

| Anzeige | Bedeutung |
|---|---|
| Vorhanden und aktuell | alles in Ordnung |
| Noch nicht angelegt | **Startdateien anlegen** klicken |
| Andere Startseite vorhanden | Dort liegt schon eine Startseite (z. B. eine alte Homepage). **Bisherige sichern und Homepage-Startdateien anlegen** verschiebt sie in einen Ordner `_alt_<Datum>` – gelöscht wird nichts |
| Nicht beschreibbar | Syncopa darf den Ordner nicht ändern: die beiden Dateien herunterladen und hochladen (`htaccess.txt` als `.htaccess`) |

Ausgeschaltet wird jeder Besucher der Homepage direkt zur Verwaltung weitergeleitet.

## Termine

Termine kommen direkt aus Syncopa. Bei jeder **Ausrückung** und jedem **Kalender-Termin** gibt es das Häkchen **🌐 Auf der Homepage zeigen**:

- Neue Konzerte, Feste, Ausrückungen und Wertungen haben es von selbst, Proben und Sonstiges nicht.
- **Notizen** erscheinen nie auf der Homepage.
- **Abgesagte** Termine bleiben sichtbar und sind als „abgesagt“ gekennzeichnet.

Auf der Homepage gibt es die kommenden Termine, ein Archiv je Jahr, eine Seite je Termin und ein **Kalender-Abo** (`/termine.ics`) mit Anleitung für Handy und PC.

## Seiten & Inhalte

**Homepage → Seiten & Inhalte** – je Reiter eine Liste mit **hinzufügen** und **bearbeiten**:

| Reiter | Inhalt |
|---|---|
| Seiten | Freie Seiten mit Text und Bild. Fest dabei: **Willkommen** (Text „Über uns“ auf der Startseite) und **Impressum & Datenschutz** (Link in der Fußzeile). Mit „Im Menü“ erscheint eine Seite unter „Verein“ |
| Chronik | Einträge mit Jahr bzw. Zeitraum, Text und Bild – Seite „Chronik“ |
| Videos | YouTube-Link einfügen; das oberste Video erscheint auf der Startseite. Abgespielt wird erst nach einem Klick (vorher keine Verbindung zu YouTube) |
| Aufnahmen | MP3-Dateien (bis 64 MB), nach Album gruppiert – Seite „Aufnahmen“ mit Player |

Der **Text-Editor** kennt Fett, Kursiv, Zwischenüberschriften, Aufzählungen und Links; eingefügter Text aus Word & Co. kommt ohne fremde Formatierung. Gefährliches (Skripte u. ä.) wird beim Speichern entfernt.

## Galerien

**Homepage → Galerien**: Galerie anlegen (Titel, Datum, Beschreibung), dann **Bilder hinzufügen** – mehrere auf einmal. Die Bilder werden schon im Browser verkleinert, dadurch geht das Hochladen schnell.

- **Ziehen** ändert die Reihenfolge, ⭐ macht ein Bild zum **Titelbild** (sonst das erste).
- **Klick ins Bild** setzt den **Bildausschnitt**: dieser Punkt bleibt sichtbar, wenn das Bild für Vorschauen zugeschnitten wird (z. B. Gesichter).
- **Beschriftung** erscheint in der Großansicht.
- **Großes Bild auf der Startseite:** Standardmäßig das Titelbild der neuesten Galerie (jüngstes Jahr bzw. Datum). Mit 🏠 bei einem Bild legst du es fest – aus jeder veröffentlichten Galerie. Nochmal 🏠 bzw. **Wieder automatisch** (oben in der Galerie-Übersicht) stellt zurück. Ist die Galerie versteckt oder das Bild gelöscht, gilt wieder die neueste Galerie.

## Musiker

**Homepage → Musiker** gestaltet die Seite „Mitglieder“ der Homepage – die Daten kommen aus Syncopa:

- **Funktionäre** („Vorstand“): anhaken, welche Funktionen gezeigt werden, und in die Reihenfolge ziehen. Wer die Funktion gerade hat (laut BMV bzw. Laufbahn beim Mitglied), erscheint mit Foto und Funktion.
- **Register**: Gruppen mit **Foto**, z. B. „Querflöte, Klarinette, Saxophon“ oder „Kapellmeister, Stabführer, Marketenderin“. Jedem Register werden **Instrumente** und **Funktionen** zugeordnet. Musiker stehen im Register ihres **Hauptinstruments** (Stern in der Laufbahn beim Mitglied; ohne Stern das zuletzt begonnene, das gerade gespielt wird) – weitere Instrumente zählen nicht. Funktionen gelten zusätzlich, dadurch kann jemand auch in mehreren Registern stehen. Wer mehrere Instrumente, aber keinen Stern hat, wird rechts zur Kontrolle aufgelistet. Beim Anlegen werden passende Instrumente nach dem Namen vorgeschlagen; **Aus Syncopa-Registern** legt je Syncopa-Register eines an.
- **Ansicht**: Register mit Foto und Namen – oder jede Person einzeln mit Foto.
- **Beim Mitglied** lässt sich unter *Homepage → Register auf der Musiker-Seite* statt „Automatisch“ auch **Selbst wählen** einstellen: dann steht die Person genau in den angehakten Registern (oder in keinem, z. B. nur als Funktionär).
- Wer in keinem Register vorkommt, steht rechts zur Kontrolle.

Gezeigt werden nur **aktive** Mitglieder (Mitgliedsart „zählt als aktiv“). Beim Mitglied (**Mitglied bearbeiten → Homepage**) gibt es:

- **Auf der Homepage zeigen** – nur mit Zustimmung; ausgeschaltet erscheint die Person nirgends auf der Homepage.
- **Homepage-Foto** – ein eigenes Foto für die Homepage. Das Foto aus dem BMV wird dort nie gezeigt.

## Als App

Besucher können die Homepage am Handy oder PC **wie eine App installieren** (Fußzeile → „Als App installieren“): mit Vereinslogo als Symbol, in den Vereinsfarben, ohne App-Store. Bereits besuchte Seiten funktionieren auch ohne Internet.

## Bisherige Homepage übernehmen

**Homepage → Allgemein → Bisherige Homepage übernehmen** (nur Administratoren) übernimmt eine bestehende Homepage der Bauart „PHP mit SQLite“ (Ordner mit `data/.ht.sqlite`): Einstellungen und Logo, Seiten, Galerien mit allen Bildern, Chronik, Videos, Aufnahmen, die **öffentlichen Termine** (als Ausrückungen bzw. Kalender-Termine mit Häkchen „auf der Homepage“; vorhandene gleiche Termine werden nur verknüpft) und die Musiker-Seite (Register mit Foto, Funktionäre, Fotos zu gleichnamigen Mitgliedern).

- Zuerst kommt eine **Vorschau** mit allen Terminen und was mit ihnen passiert.
- Die bisherige Homepage wird nur gelesen, Dateien werden kopiert. Mehrfaches Übernehmen legt nichts doppelt an.
- Interne Termine (z. B. Proben) werden nicht übernommen – diese in Syncopa als Ausrückungen pflegen.

## Texte & Kontakt

| Feld | Hinweis |
|---|---|
| Kleine Zeile / Großer Name | z. B. „Musikverein“ / „Palfau“. Leer = aus dem Vereinsnamen (Einstellungen → Verein) |
| Kurzname | für die App am Handy, z. B. „MV Palfau“ |
| Gründungsjahr | Startseite: „… Jahre Blasmusik“. Leer = aus den Vereinsdaten |
| Zeile über der Überschrift | z. B. „Seit 1896 · Palfau, Steiermark“ |
| Leitspruch | unter der Überschrift und in der Fußzeile |
| Adresse, E-Mail, Telefon | Fußzeile; Adresse leer = aus den Vereinsdaten |
| Facebook, Instagram | Links in der Fußzeile (mit `https://`) |
| Link „Verwaltung“ | Standard `app/`. Mit eigener Subdomain für Syncopa z. B. `https://app.verein.at/` |
| Zusätzliche Menüpunkte unter „Verein“ | je Zeile `Titel|Pfad`, z. B. `Anno Dazumal|galerie/anno-dazumal` |
| Blasmusik-Radio | je Zeile `Name|https://…` (Web-Player); leer = kein Radio auf der Startseite |

## Design

**Vereinslogo** hochladen – ein weißer oder durchsichtiger Rand wird weggeschnitten. Mit „Farben aus dem Logo übernehmen“ wählt Syncopa gleich passende Farben.

**Farben:**

- **Vorschläge aus dem Logo** anklicken: Klick = Hauptfarbe, mit gedrückter Umschalttaste = Akzentfarbe. **Aus Logo vorschlagen** setzt beide.
- **Hauptfarbe** (Überschriften, Links, dunkle Flächen) und **Akzentfarbe** (Knöpfe, Datum, Linien) frei wählen. Alle hellen und dunklen Stufen werden daraus berechnet.
- Unter **Feinabstimmung** lässt sich jede Stufe einzeln ändern.
- Die **Vorschau** zeigt sofort das Ergebnis; ist Schrift schlecht lesbar, erscheint eine Warnung.

So hat jeder Verein seine eigenen Farben. **Partner-Logo** (z. B. Landesverband) erscheint rechts unten in der Fußzeile.

## Einrichtung am Server

Aufbau am Webspace:

```
public_html/            ← Homepage (www.verein.at)
├── index.php           ← Startdatei (von Syncopa angelegt)
├── .htaccess           ← schöne Adressen (/termine), https
└── app/                ← Syncopa (www.verein.at/app)
```

- Syncopa wird in den Unterordner `app` installiert; die Homepage wird unter **Homepage → Allgemein** eingeschaltet.
- **Schöne Adressen** (`/termine`) brauchen einen Webserver, der `.htaccess` beachtet (Apache: `AllowOverride All`, mod_rewrite; LiteSpeed/Plesk: Standard). Sonst lauten die Adressen `/index.php/termine` – das funktioniert genauso.
- Optional: eine **Subdomain** (z. B. `app.verein.at`) auf den Ordner `app` legen und unter „Texte & Kontakt“ als Link „Verwaltung“ eintragen.
### Homepage auf eigener Domain (z. B. DirectAdmin, Plesk)

Hat jede Domain ihren eigenen Ordner, z. B.

```
/home/verein/domains/verein.at/public_html       ← Homepage (www.verein.at)
/home/verein/domains/app.verein.at/public_html   ← Syncopa (app.verein.at)
```

dann unter **Homepage → Allgemein → Homepage auf eigener Domain bzw. in einem anderen Ordner** eintragen:

| Feld | Beispiel |
|---|---|
| Ordner der Homepage am Server | `/home/verein/domains/verein.at/public_html` |
| Adresse der Homepage | `https://www.verein.at/` (für „Homepage ansehen“ in Syncopa) |
| Adresse von Syncopa | `https://app.verein.at` (wird beim Speichern vorgeschlagen) |

Danach **Startdateien anlegen**. Eine bisherige Startseite wird dabei in einen Ordner `_alt_<Datum>` verschoben (nicht gelöscht). Die Homepage lädt Bilder und Stile direkt von der Syncopa-Adresse, die Schriften über die eigene Domain (`/schrift/…`); „Verwaltung“ führt automatisch dorthin.

- Syncopa muss den Ordner der Homepage lesen und beschreiben dürfen. Beim gleichen Webspace-Benutzer ist das so; sonst die beiden Dateien herunterladen und hochladen.
- Liegen dort noch Dateien einer alten Homepage (Ordner, Datenbank), diese am besten in einen Sicherungsordner außerhalb von `public_html` verschieben. Gleichnamige Ordner (z. B. `app`) würden sonst Adressen der neuen Homepage überdecken.

- E-Mail (MX-Einträge) bleibt davon unberührt – beim Umstellen einer Domain nur die Einträge für `www` bzw. die Hauptdomain ändern.
