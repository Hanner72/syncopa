<?php
// classes/Homepage.php
// Modul „Homepage“: Einstellungen (einstellungen-Tabelle, Schlüssel hp_…), Farben, Logos, Dateiablage.
// Die öffentliche Homepage selbst liegt in homepage/ (Starter im übergeordneten Ordner, siehe HomepageStarter).

class Homepage {

    /** Ablage der Homepage-Dateien unterhalb von uploads/ */
    public const ORDNER = 'homepage';

    /** Einstellungen mit Standardwerten (leer = wird aus den Vereinsdaten abgeleitet) */
    public const EINSTELLUNGEN = [
        'hp_name_oben'      => '',   // kleine Zeile über dem Namen, z. B. „Musikverein“
        'hp_name'           => '',   // großer Name, z. B. „Palfau“
        'hp_kurzname'       => '',   // für die App am Handy, z. B. „MV Palfau“
        'hp_leitspruch'     => '',
        'hp_startbild'      => '',   // Titelbild der Startseite: Bild-ID aus einer Galerie (leer = neueste Galerie)
        'hp_unterzeile'     => '',   // über der Überschrift auf der Startseite, z. B. „Seit 1896 · Palfau, Steiermark“
        'hp_gruendung'      => '',
        'hp_adresse'        => '',
        'hp_email'          => '',
        'hp_telefon'        => '',
        'hp_facebook'       => '',
        'hp_instagram'      => '',
        'hp_radio'          => '',   // Zeilen „Name|Adresse des Players“
        'hp_logo'           => '',   // Pfad unter uploads/
        'hp_partner_logo'   => '',
        'hp_partner_name'   => '',
        'hp_farbe_haupt'    => '#4471a3',
        'hp_farbe_akzent'   => '#c0392b',
        'hp_farben'         => '',   // JSON: einzelne Farbstufen von Hand angepasst
        'hp_galerien_text'  => 'Eindrücke von Auftritten, Festen und Ausflügen',
        'hp_chronik_text'   => '',
        'hp_menue_verein'   => '',   // zusätzliche Menüpunkte unter „Verein“: Zeilen „Titel|Pfad“
        'hp_app_url'        => 'app/',
        'hp_url'            => '',   // Adresse der Homepage (z. B. https://www.verein.at/) – leer: Ordner über Syncopa
        'hp_ordner'         => '',   // Ordner der Homepage am Server – leer: Ordner über Syncopa
        'hp_syncopa_url'    => '',   // Adresse von Syncopa, wenn die Homepage in einem anderen Ordner liegt
        'hp_musiker_ansicht' => 'register', // register | einzeln
        'hp_funktionen'     => '',   // BMV-Funktionsnummern der Funktionäre auf der Musiker-Seite, in dieser Reihenfolge
    ];

    private static ?array $werte = null;

    /** Adresse für „Homepage ansehen“ in Syncopa */
    public static function ansehenUrl(): string {
        $url = trim(self::wert('hp_url'));
        return preg_match('#^https?://#i', $url) ? $url : '../';
    }

    public static function aktiv(): bool {
        return self::wert('modul_homepage') === '1';
    }

    /** Einstellung lesen (mit Standardwert) */
    public static function wert(string $schluessel): string {
        if (self::$werte === null) {
            self::$werte = [];
            foreach (Database::getInstance()->fetchAll(
                "SELECT schluessel, wert FROM einstellungen WHERE schluessel LIKE 'hp\\_%' OR schluessel LIKE 'verein\\_%' OR schluessel = 'modul_homepage'") as $r) {
                self::$werte[$r['schluessel']] = (string)$r['wert'];
            }
        }
        $w = self::$werte[$schluessel] ?? '';
        return $w !== '' ? $w : (string)(self::EINSTELLUNGEN[$schluessel] ?? '');
    }

    /** Mehrere Einstellungen speichern (nur bekannte Schlüssel bzw. modul_homepage) */
    public static function speichern(array $werte): void {
        $db = Database::getInstance();
        foreach ($werte as $k => $v) {
            if (!array_key_exists($k, self::EINSTELLUNGEN) && $k !== 'modul_homepage') continue;
            $db->execute("INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)",
                [$k, mb_substr(trim((string)$v), 0, 20000)]);
        }
        self::$werte = null;
    }

    // ------------------------------------------------------------------------------------------------
    // Abgeleitete Texte
    // ------------------------------------------------------------------------------------------------

    /** [klein, groß]: „Musikverein Palfau“ → [„Musikverein“, „Palfau“] */
    public static function namensteile(): array {
        $oben = self::wert('hp_name_oben');
        $name = self::wert('hp_name');
        if ($oben === '' && $name === '') {
            $teile = preg_split('/\s+/u', trim(self::wert('verein_name')) ?: 'Musikverein');
            $name = count($teile) > 1 ? array_pop($teile) : $teile[0];
            $oben = count($teile) ? implode(' ', $teile) : '';
            if ($oben === $name) $oben = '';
        }
        return [$oben, $name];
    }

    public static function vereinsname(): string {
        return self::wert('verein_name') ?: trim(implode(' ', self::namensteile()));
    }

    public static function kurzname(): string {
        if (($k = self::wert('hp_kurzname')) !== '') return $k;
        [$oben, $name] = self::namensteile();
        $kurz = preg_replace('/^Musikverein$/u', 'MV', $oben);
        return trim(($kurz !== '' ? $kurz . ' ' : '') . $name);
    }

    public static function gruendung(): ?int {
        $j = self::wert('hp_gruendung') ?: self::wert('verein_gruendungsjahr');
        return ctype_digit($j) ? (int)$j : null;
    }

    public static function unterzeile(): string {
        if (($u = self::wert('hp_unterzeile')) !== '') return $u;
        $teile = [];
        if ($j = self::gruendung()) $teile[] = 'Seit ' . $j;
        if ($ort = self::wert('verein_ort')) $teile[] = $ort;
        return implode(' · ', $teile);
    }

    public static function adresse(): string {
        if (($a = self::wert('hp_adresse')) !== '') return $a;
        $zeilen = array_filter([self::wert('verein_name'), self::wert('verein_adresse'),
                                trim(self::wert('verein_plz') . ' ' . self::wert('verein_ort'))]);
        return implode("\n", $zeilen);
    }

    public static function email(): string {
        return self::wert('hp_email');
    }

    // ------------------------------------------------------------------------------------------------
    // Farben
    // ------------------------------------------------------------------------------------------------

    /** Alle Farbstufen: aus Haupt- und Akzentfarbe berechnet, einzelne Stufen von Hand überschreibbar */
    public static function farben(): array {
        $palette = Farben::palette(Farben::normal(self::wert('hp_farbe_haupt')) ?? '#4471a3', Farben::normal(self::wert('hp_farbe_akzent')) ?? '#c0392b');
        $eigene = json_decode(self::wert('hp_farben'), true);
        if (is_array($eigene)) {
            foreach ($eigene as $k => $v) {
                if (isset($palette[$k]) && ($hex = Farben::normal((string)$v))) $palette[$k] = $hex;
            }
        }
        return $palette;
    }

    /** CSS-Block mit allen Farbvariablen (auch als „r, g, b“ für durchscheinende Farben) */
    public static function cssVariablen(): string {
        $css = ':root{';
        foreach (self::farben() as $k => $hex) {
            $css .= "--$k:$hex;--$k-rgb:" . Farben::rgbText($hex) . ';';
        }
        return $css . '}';
    }

    // ------------------------------------------------------------------------------------------------
    // Dateien
    // ------------------------------------------------------------------------------------------------

    /** Absoluter Pfad eines Uploads („homepage/logo/x.png“) – null, wenn unzulässig oder nicht vorhanden */
    public static function datei(?string $relativ): ?string {
        if (!$relativ || str_contains($relativ, '..') || !str_starts_with($relativ, self::ORDNER . '/')) return null;
        $pfad = UPLOAD_DIR . '/' . $relativ;
        return is_file($pfad) ? $pfad : null;
    }

    /** Ordner unter uploads/homepage anlegen (Rechte wie die übrigen Upload-Ordner: Gruppe darf schreiben) */
    public static function ordner(string $unterordner): string {
        $pfad = UPLOAD_DIR . '/' . self::ORDNER . '/' . trim($unterordner, '/');
        if (!is_dir($pfad)) {
            @mkdir($pfad, 02775, true);
            @chmod($pfad, 02775);
        }
        return $pfad;
    }

    /**
     * Logo speichern: Rand (weiß bzw. durchsichtig) wegschneiden, quadratisch, höchstens 800 px.
     * PNG/WebP/GIF bleiben durchsichtig (als PNG). Liefert den Pfad unter uploads/.
     */
    public static function logoSpeichern(string $quelle, string $art = 'logo'): string {
        $info = @getimagesize($quelle);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new RuntimeException('Bitte ein Bild (PNG, JPG, WebP oder GIF) hochladen.');
        }
        $bild = Bild::laden($quelle);
        if (!$bild) throw new RuntimeException('Das Bild konnte nicht gelesen werden.');
        $jpg = $info[2] === IMAGETYPE_JPEG;
        if ($art === 'logo') $bild = Bild::randWeg($bild, $jpg);
        $bild = Bild::verkleinern($bild, 800);
        self::ordner('logo');
        $name = self::ORDNER . '/logo/' . $art . '-' . bin2hex(random_bytes(4));
        if ($jpg) {
            if (!Bild::alsJpg($bild, UPLOAD_DIR . "/$name.jpg", 90)) throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
            return "$name.jpg";
        }
        imagesavealpha($bild, true);
        if (!@imagepng($bild, UPLOAD_DIR . "/$name.png", 8)) throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
        return "$name.png";
    }

    /** Altes Logo löschen, wenn es eines aus uploads/homepage ist */
    public static function dateiLoeschen(?string $relativ): void {
        if ($pfad = self::datei($relativ)) @unlink($pfad);
    }

    // ------------------------------------------------------------------------------------------------
    // Termine
    // ------------------------------------------------------------------------------------------------

    /** Vorbelegung des Häkchens „auf der Homepage zeigen“ für einen neuen Termin */
    public static function standardFuerTyp(?string $typ): int {
        return in_array($typ, ['Konzert', 'Fest', 'Ausrückung', 'Wertung'], true) ? 1 : 0;
    }
}
