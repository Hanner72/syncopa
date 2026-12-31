<?php
// classes/QrCode.php
// Kleiner QR-Code-Erzeuger (Byte-Modus, Fehlerkorrektur M, Version 1–10, bis 213 Byte) – ohne fremde Bibliothek
// und ohne externen Dienst, damit Links (z. B. WhatsApp-Einladungen) nie an Dritte gehen. Ausgabe als SVG.
// Aufbau nach ISO/IEC 18004 (Reed-Solomon über GF(256), Maskenwahl nach Strafpunkten).

class QrCode {

    // Je Version 1–10 bei Fehlerkorrektur M: Codewörter gesamt, Fehlerkorrektur-Codewörter je Block, Anzahl Blöcke
    private const GESAMT = [1 => 26, 44, 70, 100, 134, 172, 196, 242, 292, 346];
    private const EC_JE_BLOCK = [1 => 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    private const BLOECKE = [1 => 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
    private const AUSRICHTUNG = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];

    private int $groesse;
    private array $feld = [];      // [y][x] true = dunkel
    private array $funktion = [];  // [y][x] true = festes Muster (nicht maskieren)

    private function __construct(private int $version) {
        $this->groesse = $version * 4 + 17;
        $leer = array_fill(0, $this->groesse, false);
        $this->feld = array_fill(0, $this->groesse, $leer);
        $this->funktion = array_fill(0, $this->groesse, $leer);
    }

    /** Größte Länge in Byte, die passt */
    public static function maxBytes(): int {
        return self::datenCodewoerter(10) - 3; // 4 Bit Modus + 16 Bit Länge + Abschluss
    }

    /** QR-Code als Matrix [y][x] (true = dunkel). Wirft RuntimeException, wenn der Text zu lang ist. */
    public static function matrix(string $text): array {
        $laenge = strlen($text);
        $version = 0;
        for ($v = 1; $v <= 10; $v++) {
            $bits = 4 + ($v < 10 ? 8 : 16) + 8 * $laenge;
            if ($bits <= self::datenCodewoerter($v) * 8) { $version = $v; break; }
        }
        if (!$version) throw new RuntimeException('Der Text ist für einen QR-Code zu lang (höchstens ' . self::maxBytes() . ' Zeichen).');

        // Datenbits: Modus „Byte“, Länge, Bytes, Abschluss, Füllbytes
        $bits = [];
        $anhaengen = function (int $wert, int $anzahl) use (&$bits) { for ($i = $anzahl - 1; $i >= 0; $i--) $bits[] = ($wert >> $i) & 1; };
        $anhaengen(0b0100, 4);
        $anhaengen($laenge, $version < 10 ? 8 : 16);
        for ($i = 0; $i < $laenge; $i++) $anhaengen(ord($text[$i]), 8);
        $kapazitaet = self::datenCodewoerter($version) * 8;
        $anhaengen(0, min(4, $kapazitaet - count($bits)));
        $anhaengen(0, (8 - count($bits) % 8) % 8);
        for ($fuell = 0xEC; count($bits) < $kapazitaet; $fuell ^= 0xEC ^ 0x11) $anhaengen($fuell, 8);
        $daten = [];
        foreach (array_chunk($bits, 8) as $byte) $daten[] = (int)bindec(implode('', $byte));

        $qr = new self($version);
        $qr->funktionsmuster();
        $codewoerter = $qr->fehlerkorrektur($daten);
        $qr->codewoerterSetzen($codewoerter);

        // Beste Maske wählen
        $beste = 0; $minimum = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $qr->maske($m);
            $qr->formatbits($m);
            $strafe = $qr->strafpunkte();
            if ($strafe < $minimum) { $minimum = $strafe; $beste = $m; }
            $qr->maske($m); // XOR: wieder entfernen
        }
        $qr->maske($beste);
        $qr->formatbits($beste);
        return $qr->feld;
    }

    /** QR-Code als SVG (skalierbar, mit 4 Module Ruhezone). $titel wird als <title> eingebettet. */
    public static function svg(string $text, string $titel = ''): string {
        $m = self::matrix($text);
        $n = count($m);
        $rand = 4;
        $pfad = '';
        foreach ($m as $y => $zeile) {
            foreach ($zeile as $x => $dunkel) {
                if ($dunkel) $pfad .= 'M' . ($x + $rand) . ',' . ($y + $rand) . 'h1v1h-1z';
            }
        }
        $g = $n + 2 * $rand;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $g . ' ' . $g . '" shape-rendering="crispEdges" role="img">'
            . ($titel !== '' ? '<title>' . htmlspecialchars($titel, ENT_QUOTES | ENT_XML1) . '</title>' : '')
            . '<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $pfad . '"/></svg>';
    }

    // ------------------------------------------------------------------------------------------------

    private static function datenCodewoerter(int $v): int {
        return self::GESAMT[$v] - self::EC_JE_BLOCK[$v] * self::BLOECKE[$v];
    }

    private function setzen(int $x, int $y, bool $dunkel): void {
        $this->feld[$y][$x] = $dunkel;
        $this->funktion[$y][$x] = true;
    }

    private function funktionsmuster(): void {
        $n = $this->groesse;
        for ($i = 0; $i < $n; $i++) { $this->setzen(6, $i, $i % 2 === 0); $this->setzen($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx; $y = $cy + $dy;
                if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) continue;
                $d = max(abs($dx), abs($dy));
                $this->setzen($x, $y, $d !== 2 && $d !== 4);
            }
        }
        $pos = self::AUSRICHTUNG[$this->version];
        $letzte = count($pos) - 1;
        foreach ($pos as $i => $px) foreach ($pos as $j => $py) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $letzte) || ($i === $letzte && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $this->setzen($px + $dx, $py + $dy, max(abs($dx), abs($dy)) !== 1);
        }
        $this->formatbits(0); // Platz reservieren
        if ($this->version >= 7) {
            $rest = $this->version;
            for ($i = 0; $i < 12; $i++) $rest = ($rest << 1) ^ (($rest >> 11) * 0x1F25);
            $bits = ($this->version << 12) | $rest;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3; $b = intdiv($i, 3);
                $this->setzen($a, $b, $bit);
                $this->setzen($b, $a, $bit);
            }
        }
    }

    /** Formatinformation (Fehlerkorrektur M = 00, Maske) an beiden Stellen */
    private function formatbits(int $maske): void {
        $daten = (0 << 3) | $maske;
        $rest = $daten;
        for ($i = 0; $i < 10; $i++) $rest = ($rest << 1) ^ (($rest >> 9) * 0x537);
        $bits = (($daten << 10) | $rest) ^ 0x5412;
        $bit = fn(int $i) => (($bits >> $i) & 1) === 1;
        $n = $this->groesse;
        for ($i = 0; $i <= 5; $i++) $this->setzen(8, $i, $bit($i));
        $this->setzen(8, 7, $bit(6));
        $this->setzen(8, 8, $bit(7));
        $this->setzen(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $this->setzen(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $this->setzen($n - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $this->setzen(8, $n - 15 + $i, $bit($i));
        $this->setzen(8, $n - 8, true); // immer dunkles Modul
    }

    /** Daten in Blöcke teilen, Reed-Solomon anhängen, verschränken */
    private function fehlerkorrektur(array $daten): array {
        $v = $this->version;
        $anzahl = self::BLOECKE[$v];
        $ec = self::EC_JE_BLOCK[$v];
        $gesamt = self::GESAMT[$v];
        $kurze = $anzahl - $gesamt % $anzahl;
        $kurzLaenge = intdiv($gesamt, $anzahl);
        $teiler = self::rsTeiler($ec);
        $bloecke = [];
        $k = 0;
        for ($i = 0; $i < $anzahl; $i++) {
            $laenge = $kurzLaenge - $ec + ($i < $kurze ? 0 : 1);
            $teil = array_slice($daten, $k, $laenge);
            $k += $laenge;
            $rest = self::rsRest($teil, $teiler);
            if ($i < $kurze) $teil[] = 0; // Platzhalter, wird beim Verschränken übersprungen
            $bloecke[] = array_merge($teil, $rest);
        }
        $ergebnis = [];
        $blockLaenge = count($bloecke[0]);
        for ($i = 0; $i < $blockLaenge; $i++) {
            foreach ($bloecke as $j => $b) {
                if ($i !== $kurzLaenge - $ec || $j >= $kurze) $ergebnis[] = $b[$i];
            }
        }
        return $ergebnis;
    }

    private static function gfMal(int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function rsTeiler(int $grad): array {
        $r = array_fill(0, $grad, 0);
        $r[$grad - 1] = 1;
        $wurzel = 1;
        for ($i = 0; $i < $grad; $i++) {
            for ($j = 0; $j < $grad; $j++) {
                $r[$j] = self::gfMal($r[$j], $wurzel);
                if ($j + 1 < $grad) $r[$j] ^= $r[$j + 1];
            }
            $wurzel = self::gfMal($wurzel, 0x02);
        }
        return $r;
    }

    private static function rsRest(array $daten, array $teiler): array {
        $r = array_fill(0, count($teiler), 0);
        foreach ($daten as $b) {
            $faktor = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($teiler as $i => $t) $r[$i] ^= self::gfMal($t, $faktor);
        }
        return $r;
    }

    /** Codewörter im Zickzack von rechts unten eintragen */
    private function codewoerterSetzen(array $codewoerter): void {
        $n = $this->groesse;
        $i = 0;
        $gesamtBits = count($codewoerter) * 8;
        for ($rechts = $n - 1; $rechts >= 1; $rechts -= 2) {
            if ($rechts === 6) $rechts = 5;
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $rechts - $j;
                    $aufwaerts = (($rechts + 1) & 2) === 0;
                    $y = $aufwaerts ? $n - 1 - $vert : $vert;
                    if (!$this->funktion[$y][$x] && $i < $gesamtBits) {
                        $this->feld[$y][$x] = (($codewoerter[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function maske(int $m): void {
        $n = $this->groesse;
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
            if ($this->funktion[$y][$x]) continue;
            $umkehren = match ($m) {
                0 => ($x + $y) % 2 === 0,
                1 => $y % 2 === 0,
                2 => $x % 3 === 0,
                3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
            };
            if ($umkehren) $this->feld[$y][$x] = !$this->feld[$y][$x];
        }
    }

    private function strafpunkte(): int {
        $n = $this->groesse;
        $f = $this->feld;
        $strafe = 0;
        $dunkel = 0;
        // Regel 1 (Läufe ≥ 5) und Regel 3 (Suchmuster-ähnlich) je Zeile und Spalte
        $muster = [[1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0], [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1]];
        for ($a = 0; $a < $n; $a++) {
            foreach ([0, 1] as $richtung) {
                $lauf = 0; $letzte = null; $linie = [];
                for ($b = 0; $b < $n; $b++) {
                    $wert = $richtung === 0 ? $f[$a][$b] : $f[$b][$a];
                    $linie[] = $wert ? 1 : 0;
                    if ($wert === $letzte) { $lauf++; if ($lauf === 5) $strafe += 3; elseif ($lauf > 5) $strafe++; }
                    else { $lauf = 1; $letzte = $wert; }
                }
                for ($b = 0; $b + 11 <= $n; $b++) {
                    $stueck = array_slice($linie, $b, 11);
                    if ($stueck === $muster[0] || $stueck === $muster[1]) $strafe += 40;
                }
            }
        }
        // Regel 2: 2×2-Blöcke gleicher Farbe
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
            if ($f[$y][$x]) $dunkel++;
            if ($x + 1 < $n && $y + 1 < $n && $f[$y][$x] === $f[$y][$x + 1] && $f[$y][$x] === $f[$y + 1][$x] && $f[$y][$x] === $f[$y + 1][$x + 1]) $strafe += 3;
        }
        // Regel 4: Anteil dunkler Module nahe 50 %
        $gesamt = $n * $n;
        $k = (int)ceil(abs($dunkel * 20 - $gesamt * 10) / $gesamt) - 1;
        return $strafe + max(0, $k) * 10;
    }
}
