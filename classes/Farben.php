<?php
// classes/Farben.php
// Farben für die Homepage: Vorschläge aus dem Vereinslogo, Abstufungen hell–dunkel, Kontrast.
// Alles mit GD und einfacher Farbrechnung (HSL), ohne Fremdbibliothek.

class Farben {

    /**
     * Farbvorschläge aus einem Logo: die auffälligsten Farbtöne, nach Anteil und Sättigung sortiert.
     * Transparente, fast weiße, fast schwarze und graue Pixel zählen nicht. Liefert ['#487427', '#be3a3c', …].
     */
    public static function ausLogo(string $pfad, int $anzahl = 5): array {
        $info = @getimagesize($pfad);
        if (!$info) return [];
        $bild = match ($info[2]) {
            IMAGETYPE_PNG  => @imagecreatefrompng($pfad),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($pfad),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($pfad) : false,
            IMAGETYPE_GIF  => @imagecreatefromgif($pfad),
            default        => false,
        };
        if (!$bild) return [];
        // Klein rechnen – reicht für die Farbverteilung und ist schnell
        $w = imagesx($bild); $h = imagesy($bild);
        $f = min(1, 96 / max($w, $h));
        $kw = max(1, (int)round($w * $f)); $kh = max(1, (int)round($h * $f));
        $klein = imagecreatetruecolor($kw, $kh);
        imagealphablending($klein, false);
        imagesavealpha($klein, true);
        imagefill($klein, 0, 0, imagecolorallocatealpha($klein, 0, 0, 0, 127));
        imagecopyresampled($klein, $bild, 0, 0, 0, 0, $kw, $kh, $w, $h);

        // Pixel nach Farbton gruppieren (24 Töne)
        $gruppen = [];
        $gezaehlt = 0;
        for ($y = 0; $y < $kh; $y++) {
            for ($x = 0; $x < $kw; $x++) {
                $c = imagecolorat($klein, $x, $y);
                if ((($c >> 24) & 0x7F) > 60) continue; // durchsichtig
                $r = ($c >> 16) & 0xFF; $g = ($c >> 8) & 0xFF; $b = $c & 0xFF;
                [$hue, $s, $l] = self::rgbZuHsl($r, $g, $b);
                if ($l > 0.92 || $l < 0.08) continue; // weiß, schwarz
                $gezaehlt++;
                if ($s < 0.18) continue; // grau
                $gruppen[(int)floor($hue / 15) % 24][] = [$r, $g, $b, $s * (1 - abs($l - 0.45))];
            }
        }
        if (!$gruppen) return [];
        // Benachbarte Töne zusammenfassen (Grün 90° und 105° sind derselbe Farbton)
        ksort($gruppen);
        $zusammen = [];
        foreach ($gruppen as $k => $pixel) {
            $ziel = null;
            foreach (array_keys($zusammen) as $zk) {
                if (min(abs($zk - $k), 24 - abs($zk - $k)) <= 1) { $ziel = $zk; break; }
            }
            if ($ziel === null) $zusammen[$k] = $pixel; else $zusammen[$ziel] = array_merge($zusammen[$ziel], $pixel);
        }
        $liste = [];
        foreach ($zusammen as $pixel) {
            $anteil = count($pixel) / max(1, $gezaehlt);
            if ($anteil < 0.02) continue; // Kleinkram (Kanten, Schatten)
            // Die „eigentliche“ Farbe: Mittel der kräftigsten Hälfte (weiche Kanten und Aufhellungen fallen weg)
            usort($pixel, fn($a, $b) => $b[3] <=> $a[3]);
            $kern = array_slice($pixel, 0, max(1, (int)ceil(count($pixel) / 2)));
            $n = count($kern);
            $hex = self::rgbZuHex((int)round(array_sum(array_column($kern, 0)) / $n), (int)round(array_sum(array_column($kern, 1)) / $n), (int)round(array_sum(array_column($kern, 2)) / $n));
            $liste[] = ['hex' => $hex, 'gewicht' => $anteil * (0.5 + array_sum(array_column($kern, 3)) / $n)];
        }
        usort($liste, fn($a, $b) => $b['gewicht'] <=> $a['gewicht']);
        return array_slice(array_column($liste, 'hex'), 0, $anzahl);
    }

    /**
     * Die Farbpalette der Homepage aus Haupt- und Akzentfarbe. Die Helligkeitsstufen entsprechen der ursprünglichen
     * Gestaltung (Hauptfarbe = Stufe 600). Schlüssel = CSS-Variablen ohne „--“.
     */
    public static function palette(string $haupt, string $akzent): array {
        [$h, $s] = self::hexZuHsl($haupt);
        [$ah, $as, $al] = self::hexZuHsl($akzent);
        $stufe = fn(float $l, float $sFaktor = 1.0) => self::hslZuHex($h, min(1, $s * $sFaktor), $l);
        return [
            'haupt-950' => $stufe(0.085, 0.92),
            'haupt-900' => $stufe(0.128, 0.94),
            'haupt-800' => $stufe(0.183, 0.95),
            'haupt-700' => $stufe(0.25, 0.98),
            'haupt-600' => self::normal($haupt),
            'haupt-300' => $stufe(0.63, 0.95),
            'haupt-50'  => $stufe(0.93, 0.9),
            'akzent'        => self::normal($akzent),
            'akzent-dunkel' => self::hslZuHex($ah, $as, max(0, $al * 0.8)),
            'akzent-50'     => self::hslZuHex($ah, min(1, $as * 0.9), 0.95),
            'papier'   => self::hslZuHex($h, 0.15, 0.955),
            'ton'      => self::hslZuHex($h, 0.22, 0.915),
            'tinte'    => self::hslZuHex($h, 0.26, 0.105),
            'gedaempft'=> self::hslZuHex($h, 0.07, 0.37),
            'linie'    => self::hslZuHex($h, 0.20, 0.866),
        ];
    }

    /** Kontrastverhältnis nach WCAG (1 bis 21); ab 4,5 gut lesbar, ab 3 für große Schrift */
    public static function kontrast(string $a, string $b): float {
        $la = self::luminanz($a); $lb = self::luminanz($b);
        return round((max($la, $lb) + 0.05) / (min($la, $lb) + 0.05), 2);
    }

    public static function istHex(string $wert): bool {
        return (bool)preg_match('/^#[0-9a-f]{6}$/i', $wert);
    }

    /** „#ABC“ / „abc123“ → „#aabbcc“ (null, wenn keine Farbe) */
    public static function normal(string $wert): ?string {
        $w = ltrim(strtolower(trim($wert)), '#');
        if (preg_match('/^[0-9a-f]{3}$/', $w)) $w = $w[0] . $w[0] . $w[1] . $w[1] . $w[2] . $w[2];
        return preg_match('/^[0-9a-f]{6}$/', $w) ? '#' . $w : null;
    }

    /** „#1d3110“ → „29, 49, 16“ (für rgba() in CSS) */
    public static function rgbText(string $hex): string {
        [$r, $g, $b] = self::hexZuRgb($hex);
        return "$r, $g, $b";
    }

    // ------------------------------------------------------------------------------------------------

    private static function luminanz(string $hex): float {
        $kanal = function (int $c) { $c /= 255; return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4; };
        [$r, $g, $b] = self::hexZuRgb($hex);
        return 0.2126 * $kanal($r) + 0.7152 * $kanal($g) + 0.0722 * $kanal($b);
    }

    private static function hexZuRgb(string $hex): array {
        $hex = ltrim(self::normal($hex) ?? '#000000', '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function rgbZuHex(int $r, int $g, int $b): string {
        return sprintf('#%02x%02x%02x', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
    }

    private static function hexZuHsl(string $hex): array {
        return self::rgbZuHsl(...self::hexZuRgb($hex));
    }

    /** RGB (0–255) → [Farbton 0–360, Sättigung 0–1, Helligkeit 0–1] */
    private static function rgbZuHsl(int $r, int $g, int $b): array {
        $r /= 255; $g /= 255; $b /= 255;
        $max = max($r, $g, $b); $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) return [0.0, 0.0, $l];
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match (true) {
            $max === $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $max === $g => ($b - $r) / $d + 2,
            default     => ($r - $g) / $d + 4,
        };
        return [$h * 60, $s, $l];
    }

    private static function hslZuHex(float $h, float $s, float $l): string {
        $h = fmod($h, 360) / 360;
        if ($s == 0) { $v = (int)round($l * 255); return self::rgbZuHex($v, $v, $v); }
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        $kanal = function (float $t) use ($p, $q) {
            if ($t < 0) $t += 1; if ($t > 1) $t -= 1;
            if ($t < 1 / 6) return $p + ($q - $p) * 6 * $t;
            if ($t < 1 / 2) return $q;
            if ($t < 2 / 3) return $p + ($q - $p) * (2 / 3 - $t) * 6;
            return $p;
        };
        return self::rgbZuHex((int)round($kanal($h + 1 / 3) * 255), (int)round($kanal($h) * 255), (int)round($kanal($h - 1 / 3) * 255));
    }
}
