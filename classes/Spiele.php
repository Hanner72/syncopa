<?php
// classes/Spiele.php
// Spiele für die Mitglieder (Registerprobe, Wer ist verstimmt?, Ventil-Held) mit gemeinsamer Rangliste je Spiel.
// Jedes Spiel ist in den Einstellungen einzeln schaltbar (einstellungen.spiel_<schlüssel> = 0/1).
// Jede Runde bekommt beim Start ein einmaliges Token; gewertet wird nur einmal je Token, nur für den angemeldeten
// Benutzer und nur für das Spiel, für das es ausgestellt wurde. Tabelle: spiel_runden.

class Spiele {
    /**
     * Die Spiele. max_punkte_pro_zug: im Schnitt mehr ist im Spiel nicht möglich (Schutz gegen erfundene Ergebnisse).
     * "Zug" heißt: ein gelegtes Teil, eine Hörrunde bzw. eine gespielte Note. Anzahl und Tempo der Züge sind nicht begrenzt.
     */
    public const SPIELE = [
        'registerprobe' => [
            'titel' => 'Registerprobe',
            'icon'  => 'bi-puzzle',
            'text'  => 'Block-Puzzle: Instrumente aufs Notenpult legen und Reihen abklingen lassen.',
            'max_punkte_pro_zug' => 1000,
        ],
        'verstimmt' => [
            'titel' => 'Wer ist verstimmt?',
            'icon'  => 'bi-ear',
            'text'  => 'Gehörtraining: Ein Akkord erklingt, ein Instrument ist verstimmt. Wer hört es?',
            'max_punkte_pro_zug' => 400,
        ],
        'ventilheld' => [
            'titel' => 'Ventil-Held',
            'icon'  => 'bi-music-note-beamed',
            'text'  => 'Noten lesen und den richtigen Griff spielen, bevor die Note vorbei ist.',
            'max_punkte_pro_zug' => 50,
            // eigene Rangliste je Variante ('' = Standard)
            'varianten' => ['' => 'Ohne Griffhilfe', 'hilfe' => 'Mit Griffhilfe'],
        ],
    ];

    public const MAX_STARTS_PRO_MIN = 30;    // Schutz gegen Skripte, beim Spielen nicht spürbar
    public const RANGLISTE_LAENGE   = 20;

    /** Zeiträume der Rangliste => Bedingung auf r.beendet */
    public const ZEITRAEUME = [
        'woche' => "r.beendet >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)",
        'jahr'  => "r.beendet >= MAKEDATE(YEAR(CURDATE()), 1)",
        'ewig'  => "1 = 1",
    ];

    /** Registerprobe: Stufen nach Punkten (gleiche Grenzen wie STUFEN in assets/spiele/registerprobe.js) */
    public const REGISTERPROBE_STUFEN = [0 => 'Einspielen', 250 => 'Registerprobe', 800 => 'Gesamtprobe', 2000 => 'Generalprobe', 4000 => 'Konzert'];

    private Database $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** Einstellungs-Schlüssel des Schalters eines Spiels */
    public static function schalter(string $spiel): string {
        return 'spiel_' . $spiel;
    }

    /** Eingeschaltete Spiele (Schlüssel => Angaben) */
    public static function aktive(): array {
        static $aktive = null;
        if ($aktive === null) {
            $werte = [];
            foreach (Database::getInstance()->fetchAll("SELECT schluessel, wert FROM einstellungen WHERE schluessel LIKE 'spiel\\_%'") as $r) {
                $werte[$r['schluessel']] = $r['wert'];
            }
            $aktive = array_filter(self::SPIELE, fn($s, $k) => ($werte[self::schalter($k)] ?? '0') === '1', ARRAY_FILTER_USE_BOTH);
        }
        return $aktive;
    }

    public static function aktiv(string $spiel): bool {
        return isset(self::aktive()[$spiel]);
    }

    /** Erreichte Stufe zu einem Punktestand (nur Registerprobe), z. B. "Stufe 3 · Gesamtprobe" */
    public static function stufe(string $spiel, int $punkte): ?string {
        if ($spiel !== 'registerprobe') return null;
        $nr = 0;
        $name = '';
        foreach (self::REGISTERPROBE_STUFEN as $ab => $n) {
            if ($punkte >= $ab) { $nr++; $name = $n; }
        }
        return 'Stufe ' . $nr . ' · ' . $name;
    }

    /** Varianten eines Spiels mit eigener Rangliste (Schlüssel => Bezeichnung); Standard ist '' */
    public static function varianten(string $spiel): array {
        return self::SPIELE[$spiel]['varianten'] ?? ['' => ''];
    }

    /** Prüft eine Variante; unbekannte Werte werden abgelehnt */
    public static function variante(string $spiel, string $variante): string {
        if (!array_key_exists($variante, self::varianten($spiel))) throw new InvalidArgumentException('Unbekannte Variante.');
        return $variante;
    }

    /** Anzeigename eines Benutzers: Vor- und Nachname des verknüpften Mitglieds, sonst der Benutzername */
    public function name(int $benutzerId): string {
        $r = $this->db->fetchOne(
            "SELECT b.benutzername, COALESCE(m1.vorname, m2.vorname) AS vorname, COALESCE(m1.nachname, m2.nachname) AS nachname
             FROM benutzer b
             LEFT JOIN mitglieder m1 ON m1.id = b.mitglied_id
             LEFT JOIN mitglieder m2 ON m2.benutzer_id = b.id
             WHERE b.id = ? LIMIT 1", [$benutzerId]);
        if (!$r) return 'Mitglied';
        $name = trim(($r['vorname'] ?? '') . ' ' . ($r['nachname'] ?? ''));
        return $name !== '' ? $name : (string)$r['benutzername'];
    }

    /** Neue Runde: liefert das Token. Wirft bei zu vielen Starts. */
    public function starten(string $spiel, int $benutzerId, string $variante = ''): string {
        if (!isset(self::SPIELE[$spiel])) throw new InvalidArgumentException('Unbekanntes Spiel.');
        $variante = self::variante($spiel, $variante);
        $n = $this->db->fetchOne(
            "SELECT COUNT(*) AS n FROM spiel_runden WHERE benutzer_id = ? AND gestartet > NOW() - INTERVAL 1 MINUTE",
            [$benutzerId]);
        if ((int)($n['n'] ?? 0) >= self::MAX_STARTS_PRO_MIN) {
            throw new RuntimeException('Zu viele neue Spiele – kurz warten.');
        }
        // nie beendete Runden nach einer Woche wegräumen
        $this->db->execute("DELETE FROM spiel_runden WHERE beendet IS NULL AND gestartet < NOW() - INTERVAL 7 DAY");
        $token = bin2hex(random_bytes(16));
        $this->db->execute("INSERT INTO spiel_runden (spiel, variante, token, benutzer_id, gestartet) VALUES (?, ?, ?, ?, NOW())",
            [$spiel, $variante, $token, $benutzerId]);
        return $token;
    }

    /** Ergebnis werten. Liefert Platz und Bestwert (ewig), den Platz dieser Woche und ob es ein neuer Bestwert ist. */
    public function beenden(string $spiel, int $benutzerId, string $token, int $punkte, int $zuege): array {
        if (!isset(self::SPIELE[$spiel]) || !preg_match('/^[0-9a-f]{32}$/', $token) || $punkte < 0 || $zuege < 1) {
            throw new InvalidArgumentException('Ungültige Daten.');
        }
        $runde = $this->db->fetchOne(
            "SELECT id, variante FROM spiel_runden WHERE token = ? AND spiel = ? AND benutzer_id = ? AND beendet IS NULL",
            [$token, $spiel, $benutzerId]);
        if (!$runde) {
            throw new RuntimeException('Spiel unbekannt oder schon gewertet.');
        }
        if ($punkte > $zuege * self::SPIELE[$spiel]['max_punkte_pro_zug']) {
            throw new InvalidArgumentException('Ergebnis nicht plausibel.');
        }
        $v = (string)$runde['variante'];
        $alt = $this->platz($spiel, $benutzerId, 'ewig', $v);
        $this->db->execute("UPDATE spiel_runden SET beendet = NOW(), punkte = ?, zuege = ? WHERE id = ?",
            [$punkte, $zuege, (int)$runde['id']]);
        $neu = $this->platz($spiel, $benutzerId, 'ewig', $v) ?? ['platz' => 1, 'best' => $punkte];
        return $neu + [
            'neuerBestwert' => !$alt || $punkte > $alt['best'],
            'woche' => $this->platz($spiel, $benutzerId, 'woche', $v),
            'variante' => $v,
            'varianteText' => count(self::varianten($spiel)) > 1 ? (self::varianten($spiel)[$v] ?? '') : '',
        ];
    }

    /** Bestwert und Platz eines Benutzers im Zeitraum, null wenn noch kein gewertetes Spiel */
    public function platz(string $spiel, int $benutzerId, string $zeitraum, string $variante = ''): ?array {
        $wo = self::ZEITRAEUME[$zeitraum] ?? self::ZEITRAEUME['ewig'];
        $r = $this->db->fetchOne(
            "SELECT MAX(r.punkte) AS best FROM spiel_runden r WHERE r.spiel = ? AND r.variante = ? AND r.beendet IS NOT NULL AND $wo AND r.benutzer_id = ?", // nosemgrep: Bedingung kommt aus der festen Liste ZEITRAEUME
            [$spiel, $variante, $benutzerId]);
        if (!$r || $r['best'] === null) return null;
        $best = (int)$r['best'];
        $vor = $this->db->fetchOne(
            "SELECT COUNT(*) AS n FROM (SELECT MAX(r.punkte) AS b FROM spiel_runden r
             WHERE r.spiel = ? AND r.variante = ? AND r.beendet IS NOT NULL AND $wo GROUP BY r.benutzer_id HAVING b > ?) x", // nosemgrep: Bedingung kommt aus der festen Liste ZEITRAEUME
            [$spiel, $variante, $best]);
        return ['platz' => (int)($vor['n'] ?? 0) + 1, 'best' => $best];
    }

    /** "Simon Holzer" → "Sxxx HXXX" (Schreibweise wie bei den Geburtstagen im Dashboard) */
    public static function initialen(string $name): string {
        $teile = preg_split('/\s+/u', trim($name)) ?: [];
        $aus = [];
        foreach ($teile as $i => $t) {
            if ($t === '') continue;
            $aus[] = mb_substr($t, 0, 1) . ($i === array_key_last($teile) && count($teile) > 1 ? 'XXX' : 'xxx');
        }
        return $aus ? implode(' ', $aus) : 'xxx';
    }

    /** Rangliste: bester Wert je Benutzer im Zeitraum; bei Gleichstand liegt vorne, wer früher gespielt hat */
    public function rangliste(string $spiel, string $zeitraum, int $ichId, int $laenge = self::RANGLISTE_LAENGE, string $variante = ''): array {
        $laenge = max(1, min($laenge, self::RANGLISTE_LAENGE));
        $wo = self::ZEITRAEUME[$zeitraum] ?? self::ZEITRAEUME['ewig'];
        $zeilen = $this->db->fetchAll(
            "SELECT r.benutzer_id, MAX(r.punkte) AS best, COUNT(*) AS runden
             FROM spiel_runden r
             WHERE r.spiel = ? AND r.variante = ? AND r.beendet IS NOT NULL AND $wo
             GROUP BY r.benutzer_id
             ORDER BY best DESC, MIN(r.beendet)
             LIMIT " . (int)$laenge, // nosemgrep: Bedingung aus der festen Liste ZEITRAEUME, Länge ist eine Ganzzahl
            [$spiel, $variante]);
        // Noch nicht freigeschaltete Benutzer (Rolle "user") sehen von anderen nur Initialen, wie bei den Geburtstagen
        $maskieren = Session::getRole() === 'user';
        $liste = [];
        foreach ($zeilen as $z) {
            $istIch = (int)$z['benutzer_id'] === $ichId;
            $name = $this->name((int)$z['benutzer_id']);
            $liste[] = [
                'name'   => $maskieren && !$istIch ? self::initialen($name) : $name,
                'punkte' => (int)$z['best'],
                'stufe'  => self::stufe($spiel, (int)$z['best']),
                'runden' => (int)$z['runden'],
                'ich'    => $istIch,
            ];
        }
        return ['liste' => $liste, 'ich' => $this->platz($spiel, $ichId, $zeitraum, $variante)];
    }

    /** Anzahl gewerteter Runden je Spiel */
    public function anzahlRunden(): array {
        $n = [];
        foreach ($this->db->fetchAll("SELECT spiel, COUNT(*) AS n FROM spiel_runden WHERE beendet IS NOT NULL GROUP BY spiel") as $r) {
            $n[$r['spiel']] = (int)$r['n'];
        }
        return $n;
    }

    /** Alle Ergebnisse eines Spiels löschen (Einstellungen, nur Admin) */
    public function zuruecksetzen(string $spiel): int {
        if (!isset(self::SPIELE[$spiel])) throw new InvalidArgumentException('Unbekanntes Spiel.');
        $n = $this->db->fetchOne("SELECT COUNT(*) AS n FROM spiel_runden WHERE spiel = ?", [$spiel]);
        $this->db->execute("DELETE FROM spiel_runden WHERE spiel = ?", [$spiel]);
        return (int)($n['n'] ?? 0);
    }
}
