# Spiele

> **Dateien:** `registerprobe.php`, `verstimmt.php`, `ventilheld.php`
> **Berechtigung:** alle angemeldeten Benutzer, wenn das Spiel eingeschaltet ist

Drei kleine Spiele für die Mitglieder, jedes mit eigener Rangliste im Verein. Alle Klänge entstehen im Browser, es gibt keine Audiodateien: Jede Klangfarbe hat eigene Obertöne, Einschwingen, zwei leicht verstimmte Stimmen, bei Flöte, Saxophon und Blech Vibrato, bei der Flöte ein Atemgeräusch, dazu leichten Raumhall. Beim Gehörtraining („Wer ist verstimmt?“) klingen die Töne ohne Vibrato und ohne zweite Stimme, damit die Tonhöhe eindeutig ist.

| Spiel | Worum es geht |
|---|---|
| **Registerprobe** | Block-Puzzle: Instrumente aufs Notenpult legen, volle Reihen, Spalten und 3×3-Felder klingen ab. Wird mit den Punkten schwieriger. |
| **Wer ist verstimmt?** | Gehörtraining: Ein Akkord erklingt, ein Instrument ist verstimmt. Erst das Instrument finden, dann sagen, ob es zu hoch oder zu tief war. |
| **Ventil-Held** | Noten lesen unter Zeitdruck: den richtigen Griff mit den Ventilen 1–2–3 spielen, bevor die Note die goldene Linie erreicht. |

## Einschalten

Unter **Einstellungen → Spiele** jedes Spiel einzeln einschalten und speichern. Eingeschaltete Spiele stehen im Menü in der Gruppe **Spiele**. Ausgeschaltet verschwinden Menüpunkt und Seite, die Ergebnisse bleiben gespeichert.

## Registerprobe

### So wird gespielt

- Die drei Instrumente unten aufs Notenpult ziehen (Maus, Stift oder Finger).
- Volle Reihen, Spalten und 3×3-Felder klingen ab und bringen Punkte. Mehrere auf einmal und mehrere Züge hintereinander (Kombo) bringen mehr.
- Ist eine abgeräumte Reihe nur aus einem Instrument, gibt es den **Registerbonus** (+50 bis +150, je nach Stufe).
- **Drehen:** Instrument antippen oder den Knopf ↻ rechts oben im Fach drücken, dann dreht es sich im Uhrzeigersinn. In Stufe 1 so oft man will, in Stufe 2 jedes Instrument nur einmal, ab Stufe 3 gar nicht mehr.
- Hat ein Instrument keinen Platz, steht darunter **„kein Platz“**. Würde es gedreht passen, steht **„drehen!“** und der Dreh-Knopf wackelt.
- Hat kein Instrument mehr Platz (auch nicht gedreht, soweit erlaubt), ist das Spiel vorbei: „Schlussakkord! Kein Instrument hat mehr Platz auf dem Pult.“ Das Ergebnis wird gewertet.
- Jedes Instrument hat einen eigenen Klang und spielt in seiner Lage (Tuba tief, Flöte hoch) einen Ton einer kleinen Melodie in C-Dur; das Schlagwerk trommelt. Abgeräumte Reihen bringen eine Fanfare mit Tuba und Pauke, beim Registerbonus in der Klangfarbe des Registers. „Ton an/aus“ schaltet den Klang ab.
- Der Spielstand bleibt im Browser gespeichert: Wer die Seite schließt, spielt beim nächsten Mal weiter. „Neues Spiel“ mitten in einer Runde wertet den bisherigen Punktestand.

### Stufen

Je mehr Punkte, desto schwieriger wird das laufende Spiel. Die aktuelle Stufe und wie viele Punkte bis zur nächsten fehlen, stehen über dem Pult; mit der Maus darüber steht, was in der nächsten Stufe gilt. Beim Aufstieg erscheint eine Karte mit den neuen Regeln, das Spiel geht mit „Weiter spielen“ weiter.

| Stufe | ab Punkten | Formen | Drehen | Notenständer beim Aufstieg | Registerbonus |
|---|---|---|---|---|---|
| 1 · Einspielen | 0 | bis 3 Felder | beliebig oft | – | +50 |
| 2 · Registerprobe | 250 | bis 4 Felder | jedes Instrument 1× | – | +50 |
| 3 · Gesamtprobe | 800 | bis 5 Felder | – | 2 | +75 |
| 4 · Generalprobe | 2.000 | alle, große öfter | – | 3 | +100 |
| 5 · Konzert | 4.000 | alle, große noch öfter | – | 4 | +150 |
| Zugabe | alle weiteren 2.000 | wie Konzert | – | 4 | +150 |

**Notenständer** sind Hindernisse: Sie werden beim Aufstieg auf freie Felder gestellt und verschwinden erst, wenn ihre Reihe, Spalte oder ihr 3×3-Feld abklingt. Eine Reihe mit Notenständer bringt keinen Registerbonus.

## Wer ist verstimmt?

- **Probe starten:** Ein Akkord aus 3 bis 5 Instrumenten erklingt, eines davon ist verstimmt.
- **Instrumente auseinanderhalten:** Die Instrumente setzen von links nach rechts nacheinander ein, danach klingen alle zusammen. Die Karte eines Instruments leuchtet, solange es klingt. Mit Kopfhörern kommt jedes Instrument von seinem Platz auf der Bühne (links, Mitte, rechts). Antworten geht, sobald alle eingesetzt haben; der Schnell-Bonus zählt ab diesem Moment.
- Das verstimmte Instrument antippen. Stimmt es, kommt die zweite Frage: **zu hoch** oder **zu tief**? Die richtige Richtung bringt einen Zuschlag.
- Danach lässt sich der Akkord verstimmt und sauber vergleichen. **Weiter** startet die nächste Runde.
- Mit jeder richtigen Runde steigt die Stufe: Die Verstimmung beginnt bei ±90 Cent (fast ein Halbton) und wird je Stufe um 8 % feiner, bis nach rund 40 Stufen 3 Cent erreicht sind. Bis Stufe 9 spielen 3, ab Stufe 10 4 und ab Stufe 20 5 Instrumente.

| Stufe | 1 | 5 | 10 | 15 | 20 | 25 | 30 | 40 |
|---|---|---|---|---|---|---|---|---|
| Verstimmung (Cent) | 90 | 64 | 42 | 28 | 18 | 12 | 8 | 3 |
- Schnelles Erkennen bringt Extrapunkte. Ein falsches Instrument kostet ein Leben, nach 3 Leben ist die Probe beendet.
- Kopfhörer empfohlen. Am Computer: Tasten 1–5 wählen das Instrument, ↑/↓ zu hoch/zu tief, Leertaste spielt den Akkord nochmal, Enter geht weiter.

## Ventil-Held

- Zuerst das Instrument wählen: **Violinschlüssel in B** (Trompete, Flügelhorn, Tenorhorn), **Bassschlüssel klingend** (Bariton) oder **Tuba in B**.
- Noten laufen von rechts auf die goldene Linie zu. Den Griff mit den Ventilen **1**, **2**, **3** halten und **Blasen** tippen, bevor die Note die Linie erreicht. Leergriff: nur blasen. Am Handy gehen mehrere Finger gleichzeitig; quer gehalten ist meist mehr Platz.
- **Blasen-Knopf links oder rechts:** Im Startfenster wählbar (wird im Browser gemerkt), passend zum Instrument – links, wenn die Ventile mit der rechten Hand gegriffen werden, sonst rechts.
- Am Computer: Ventile mit J K L (oder 1 2 3), blasen mit der Leertaste.
- Jede richtige Note bringt 10 Punkte; ab 8 richtigen in Serie zählt jede Note doppelt, bis höchstens vierfach.
- Mit den Treffern kommen neue Töne dazu (alle 10 Treffer eine neue Stufe, bis Stufe 6) und die Noten werden schneller. Eine neue Stufe blitzt kurz über der Notenzeile auf.
- Falscher Griff („Kiekser“) oder zu spät kostet Luft. Nach 5 Fehlern ist die Luft aus.
- **Griffhilfe:** zeigt den Griff unter jeder Note, zum Lernen, dafür nur ein Drittel der Punkte. Runden mit Griffhilfe kommen in eine **eigene Rangliste**: In der Rangliste schalten die Reiter „Ohne Griffhilfe“ und „Mit Griffhilfe“ um; wer mit Griffhilfe startet, sieht automatisch die passende Liste. Ohne Griffhilfe erscheint der richtige Griff nach einem Fehler.

## Rangliste

Jedes Spiel hat eine eigene Rangliste. Gezählt wird der beste Wert jedes Benutzers, bei Gleichstand liegt vorne, wer früher gespielt hat. Angezeigt werden die besten 20 und der eigene Platz. Spiele mit Varianten (Ventil-Held: ohne/mit Griffhilfe) haben je Variante eine eigene Rangliste.

| Reiter | Zeitraum |
|---|---|
| Woche | ab Montag der laufenden Woche |
| Jahr | ab 1. Jänner des laufenden Jahres |
| Ewig | alle Ergebnisse |

Als Name steht Vor- und Nachname des verknüpften Mitglieds, sonst der Benutzername. Bei der Registerprobe steht darunter die mit dem Bestwert erreichte Stufe.

**Dashboard:** Auf der Startseite zeigt für jedes eingeschaltete Spiel eine Karte die ersten 5 der ewigen Rangliste mit einem Link zum Spiel (bei Ventil-Held mit Umschalter ohne/mit Griffhilfe). Wer selbst nicht unter den ersten 5 ist, sieht darunter den eigenen Platz.

**Noch nicht freigeschaltete Benutzer** (Rolle „user“) sehen in allen Ranglisten von den anderen nur Initialen (z. B. „Sxxx HXXX“), so wie bei den Geburtstagen; der eigene Name bleibt lesbar.

**Zurücksetzen:** Unter Einstellungen → Spiele löscht „Ranglisten zurücksetzen“ alle Ergebnisse des jeweiligen Spiels (wird im Protokoll vermerkt).

## Schutz gegen Schummeln

- Jede Runde bekommt beim Start ein einmaliges Kennzeichen vom Server. Gewertet wird nur einmal je Runde, nur für den angemeldeten Benutzer und nur für das Spiel, für das es ausgestellt wurde.
- Unplausible Ergebnisse werden abgelehnt: im Schnitt mehr Punkte pro Zug, als das Spiel hergibt (Registerprobe 1.000, Wer ist verstimmt? 400, Ventil-Held 50). Anzahl und Tempo der Züge sind nicht begrenzt.
- Höchstens 30 neue Spiele pro Minute (Schutz gegen Skripte).

Da die Spiele im Browser laufen, könnte ein technisch versiertes Mitglied trotzdem ein erfundenes, aber plausibles Ergebnis schicken. Für eine Vereins-Rangliste reicht der Schutz.

## Technisch

| Teil | Datei |
|---|---|
| Seiten | `registerprobe.php`, `verstimmt.php`, `ventilheld.php` |
| Gemeinsamer Rahmen (Titel, Punkte, Ergebnisfenster, Rangliste) | `includes/spiel_rahmen.php`, `assets/spiele/spiele.css`, `assets/spiele/spiele.js` |
| Spiellogik (ohne externe Bibliotheken) | `assets/spiele/<spiel>.js` und `.css` |
| Notenschrift für Ventil-Held | `assets/fonts/NotoMusic-Regular.ttf` (SIL Open Font License, lokal, keine Anfrage an Google) |
| Schnittstelle | `api/spiele.php?spiel=…` (`rangliste`, `start`, `ende`) |
| Logik, Ranglisten | `classes/Spiele.php` |
| Tabelle | `spiel_runden` (eine Zeile je Runde, Spalte `spiel`; wird nicht ins Protokoll geschrieben) |
| Einstellungen | `spiel_registerprobe`, `spiel_verstimmt`, `spiel_ventilheld` (0/1) |

**Ein weiteres Spiel ergänzen:** Eintrag in `Spiele::SPIELE`, eine Seite nach dem Muster der vorhandenen (`spielPruefen`, `spielAnfang`, `spielEnde`) und im JavaScript `MS.rangliste()` und `MS.abschluss()` verwenden.
