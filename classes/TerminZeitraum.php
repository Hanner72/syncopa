<?php
// classes/TerminZeitraum.php
// Anzeige von Datum und Zeit eines Termins (Ausrückung, Kalender-Termin) – auch über mehrere Tage.
// Ein Ende um 00:00 bei einem Termin mit Uhrzeit zählt noch zum Vortag (z. B. Ball 20:00–00:00).

class TerminZeitraum {

    private const TAGE_KURZ = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

    /** Letzter Tag (Y-m-d) eines mehrtägigen Termins, sonst null */
    public static function letzterTag(?string $start, ?string $ende, $ganztaegig = false): ?string {
        if (!$start || !$ende) return null;
        $s = strtotime($start);
        $e = strtotime($ende);
        if ($s === false || $e === false || $e <= $s) return null;
        if (!$ganztaegig && date('H:i', $e) === '00:00') $e -= 60;
        $tag = date('Y-m-d', $e);
        return $tag > date('Y-m-d', $s) ? $tag : null;
    }

    public static function mehrtaegig(?string $start, ?string $ende, $ganztaegig = false): bool {
        return self::letzterTag($start, $ende, $ganztaegig) !== null;
    }

    /** Datum: „08.08.2026“, „08.–10.08.2026“, „30.07.–02.08.2026“ bzw. „30.12.2026 – 02.01.2027“ */
    public static function datum(?string $start, ?string $ende, $ganztaegig = false): string {
        if (!$start) return '';
        $s = strtotime($start);
        $bis = self::letzterTag($start, $ende, $ganztaegig);
        if (!$bis) return date('d.m.Y', $s);
        $b = strtotime($bis);
        if (date('Y', $s) !== date('Y', $b)) return date('d.m.Y', $s) . ' – ' . date('d.m.Y', $b);
        if (date('m', $s) !== date('m', $b)) return date('d.m.', $s) . '–' . date('d.m.Y', $b);
        return date('d.', $s) . '–' . date('d.m.Y', $b);
    }

    /**
     * Zeit: „10:00 Uhr“, „10:00 – 12:00 Uhr“, „ganztägig“;
     * mehrtägig mit Uhrzeit: „Sa 10:00 – Mo 18:00 Uhr“
     */
    public static function zeit(?string $start, ?string $ende, $ganztaegig = false): string {
        if (!$start) return '';
        if ($ganztaegig) return 'ganztägig';
        $s = strtotime($start);
        $e = $ende ? strtotime($ende) : false;
        if (self::mehrtaegig($start, $ende, $ganztaegig) && $e) {
            return self::TAGE_KURZ[(int)date('w', $s)] . ' ' . date('H:i', $s) . ' – ' . self::TAGE_KURZ[(int)date('w', $e)] . ' ' . date('H:i', $e) . ' Uhr';
        }
        $text = date('H:i', $s);
        if ($e && $e > $s && date('H:i', $e) !== $text) $text .= ' – ' . date('H:i', $e);
        return $text . ' Uhr';
    }

    /** Datum und Zeit in einer Zeile, z. B. für Listen */
    public static function text(?string $start, ?string $ende, $ganztaegig = false): string {
        $zeit = self::zeit($start, $ende, $ganztaegig);
        if (self::mehrtaegig($start, $ende, $ganztaegig) && !$ganztaegig) return self::datum($start, $ende, $ganztaegig) . ' · ' . $zeit;
        return self::datum($start, $ende, $ganztaegig) . ($zeit !== '' && $zeit !== 'ganztägig' ? ' ' . $zeit : '');
    }

    /** Ende für Kalender (FullCalendar, iCal): bei ganztägigen Terminen der Tag NACH dem letzten Tag (exklusiv) */
    public static function kalenderEnde(?string $start, ?string $ende, $ganztaegig = false): ?string {
        if (!$ganztaegig) return $ende ?: null;
        $letzter = self::letzterTag($start, $ende, true) ?? ($start ? date('Y-m-d', strtotime($start)) : null);
        return $letzter ? date('Y-m-d', strtotime($letzter . ' +1 day')) : null;
    }
}
