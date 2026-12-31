<?php
// classes/HomepageInhalte.php
// Inhalte der Homepage (Seiten, Chronik, Videos, Aufnahmen, Galerien): Felder für die Verwaltung, Speichern,
// Bilder und Dateien unter uploads/homepage/… ablegen und wieder löschen.

class HomepageInhalte {

    /** Galeriebilder: große Fassung und Vorschaubild (Kantenlänge in Pixel) */
    public const BILD_GROSS = 1920;
    public const BILD_VORSCHAU = 600;
    public const MP3_MAX = 64 * 1024 * 1024;

    /**
     * Bereiche der allgemeinen Verwaltung (homepage_inhalte.php):
     * Tabelle, Titel, Felder [Spalte => [Typ, Bezeichnung, Optionen]], Sortierung, Spalten der Liste.
     */
    public static function bereiche(): array {
        return [
            'seiten' => [
                'tabelle' => 'hp_seiten', 'titel' => 'Seiten', 'einzahl' => 'Seite', 'icon' => 'bi-file-earmark-text',
                'reihenfolge' => 'sortierung, titel',
                'liste' => ['titel' => 'Titel', 'slug' => 'Adresse', 'im_menue' => 'Im Menü', 'veroeffentlicht' => 'Sichtbar'],
                'felder' => [
                    'titel' => ['text', 'Titel', ['pflicht' => true]],
                    'slug' => ['slug', 'Adresse', ['hilfe' => 'Teil der Adresse: …/seite/<adresse>. Leer = aus dem Titel.']],
                    'bild' => ['bild', 'Bild (oben)', ['ordner' => 'seiten']],
                    'inhalt' => ['html', 'Inhalt', []],
                    'im_menue' => ['haken', 'Im Menü unter „Verein“ zeigen', []],
                    'veroeffentlicht' => ['haken', 'Sichtbar', ['standard' => 1]],
                    'sortierung' => ['zahl', 'Reihenfolge', ['standard' => 100]],
                ],
                'fest' => ['willkommen' => 'Text auf der Startseite („Über uns“)', 'impressum' => 'Impressum & Datenschutz (Link in der Fußzeile)'],
            ],
            'chronik' => [
                'tabelle' => 'hp_chronik', 'titel' => 'Chronik', 'einzahl' => 'Eintrag', 'icon' => 'bi-hourglass-split',
                'reihenfolge' => 'sortierung, jahr, id',
                'liste' => ['jahr' => 'Jahr', 'inhalt' => 'Text'],
                'felder' => [
                    'jahr' => ['text', 'Jahr bzw. Zeitraum', ['pflicht' => true, 'hilfe' => 'z. B. 1896 oder 1950–1960']],
                    'inhalt' => ['html', 'Text', []],
                    'bild' => ['bild', 'Bild', ['ordner' => 'chronik']],
                    'sortierung' => ['zahl', 'Reihenfolge', ['standard' => 0, 'hilfe' => 'Gleiche Zahl = nach Jahr sortiert']],
                ],
            ],
            'videos' => [
                'tabelle' => 'hp_videos', 'titel' => 'Videos', 'einzahl' => 'Video', 'icon' => 'bi-youtube',
                'reihenfolge' => 'sortierung DESC, id DESC',
                'liste' => ['titel' => 'Titel', 'youtube_id' => 'YouTube'],
                'felder' => [
                    'titel' => ['text', 'Titel', ['pflicht' => true]],
                    'youtube_id' => ['youtube', 'YouTube-Link', ['pflicht' => true, 'hilfe' => 'Link zum Video (z. B. https://youtu.be/…) oder nur die Kennung']],
                    'beschreibung' => ['textarea', 'Beschreibung', []],
                    'sortierung' => ['zahl', 'Reihenfolge', ['standard' => 0, 'hilfe' => 'Höhere Zahl = weiter oben; das oberste erscheint auf der Startseite']],
                ],
            ],
            'aufnahmen' => [
                'tabelle' => 'hp_aufnahmen', 'titel' => 'Aufnahmen', 'einzahl' => 'Aufnahme', 'icon' => 'bi-music-note-beamed',
                'reihenfolge' => 'album DESC, sortierung, id',
                'liste' => ['album' => 'Album', 'titel' => 'Titel'],
                'felder' => [
                    'album' => ['text', 'Album', ['hilfe' => 'z. B. Frühjahrskonzert 2024 – Aufnahmen werden danach gruppiert']],
                    'titel' => ['text', 'Titel', ['pflicht' => true]],
                    'datei' => ['mp3', 'MP3-Datei', ['ordner' => 'aufnahmen', 'pflicht' => true]],
                    'sortierung' => ['zahl', 'Reihenfolge im Album', ['standard' => 0]],
                ],
            ],
        ];
    }

    // ------------------------------------------------------------------------------------------------
    // Dateien
    // ------------------------------------------------------------------------------------------------

    /** Galeriebild: groß und als Vorschau speichern. Liefert ['datei', 'vorschau', 'breite', 'hoehe'] (Pfade unter uploads/). */
    public static function galeriebildSpeichern(string $quelle, int $galerieId, string $originalname = ''): array {
        $bild = Bild::laden($quelle);
        if (!$bild) throw new RuntimeException('Das Bild konnte nicht gelesen werden (JPG, PNG, WebP oder GIF).');
        $name = self::dateiname($originalname ?: basename($quelle), 'jpg');
        $ordner = 'galerien/' . $galerieId;
        Homepage::ordner($ordner . '/thumbs');
        $gross = Bild::verkleinern($bild, self::BILD_GROSS);
        $klein = Bild::verkleinern($bild, self::BILD_VORSCHAU);
        $datei = Homepage::ORDNER . "/$ordner/$name";
        $vorschau = Homepage::ORDNER . "/$ordner/thumbs/$name";
        if (!Bild::alsJpg($gross, UPLOAD_DIR . '/' . $datei, 82) || !Bild::alsJpg($klein, UPLOAD_DIR . '/' . $vorschau, 78)) {
            throw new RuntimeException('Das Bild konnte nicht gespeichert werden (Schreibrechte im Ordner uploads/homepage prüfen).');
        }
        return ['datei' => $datei, 'vorschau' => $vorschau, 'breite' => imagesx($gross), 'hoehe' => imagesy($gross)];
    }

    /** Einzelbild (Seite, Chronik, Register): eine Größe. Liefert den Pfad unter uploads/. */
    public static function einzelbildSpeichern(string $quelle, string $ordner, string $originalname = '', int $max = 1600): string {
        $bild = Bild::laden($quelle);
        if (!$bild) throw new RuntimeException('Das Bild konnte nicht gelesen werden (JPG, PNG, WebP oder GIF).');
        Homepage::ordner($ordner);
        $pfad = Homepage::ORDNER . '/' . trim($ordner, '/') . '/' . self::dateiname($originalname ?: basename($quelle), 'jpg');
        if (!Bild::alsJpg(Bild::verkleinern($bild, $max), UPLOAD_DIR . '/' . $pfad, 85)) {
            throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
        }
        return $pfad;
    }

    /** MP3 speichern (nur echte MP3-Dateien). Liefert den Pfad unter uploads/. */
    public static function mp3Speichern(string $quelle, string $originalname, bool $hochgeladen = true): string {
        if (filesize($quelle) > self::MP3_MAX) throw new RuntimeException('Die Datei ist zu groß (höchstens 64 MB).');
        $kopf = (string)file_get_contents($quelle, false, null, 0, 4);
        $mp3 = str_starts_with($kopf, 'ID3') || (strlen($kopf) >= 2 && ord($kopf[0]) === 0xFF && (ord($kopf[1]) & 0xE0) === 0xE0);
        if (!$mp3 || strtolower(pathinfo($originalname, PATHINFO_EXTENSION)) !== 'mp3') {
            throw new RuntimeException('Bitte eine MP3-Datei hochladen.');
        }
        Homepage::ordner('aufnahmen');
        $pfad = Homepage::ORDNER . '/aufnahmen/' . self::dateiname($originalname, 'mp3');
        $ok = $hochgeladen ? move_uploaded_file($quelle, UPLOAD_DIR . '/' . $pfad) : copy($quelle, UPLOAD_DIR . '/' . $pfad);
        if (!$ok) throw new RuntimeException('Die Datei konnte nicht gespeichert werden.');
        @chmod(UPLOAD_DIR . '/' . $pfad, 0664);
        return $pfad;
    }

    /** Sicherer Dateiname: „Frühjahr 2024.JPG“ → „fruehjahr-2024-a1b2c3.jpg“ */
    public static function dateiname(string $original, string $endung): string {
        $basis = substr(HomepageTermine::slug(pathinfo($original, PATHINFO_FILENAME)), 0, 60);
        return ($basis !== 'termin' ? $basis : 'datei') . '-' . bin2hex(random_bytes(3)) . '.' . $endung;
    }

    /** Datei unter uploads/homepage löschen (andere Pfade werden nie angefasst) */
    public static function dateiLoeschen(?string $pfad): void {
        Homepage::dateiLoeschen($pfad);
    }

    // ------------------------------------------------------------------------------------------------
    // Hilfen
    // ------------------------------------------------------------------------------------------------

    /** Eindeutige Adresse (slug) in einer Tabelle */
    public static function eindeutigerSlug(string $tabelle, string $text, ?int $ohneId = null): string {
        if (!in_array($tabelle, ['hp_seiten', 'hp_galerien'], true)) throw new InvalidArgumentException('Tabelle ohne Adresse.');
        $basis = HomepageTermine::slug($text);
        if ($basis === 'termin') $basis = 'seite';
        $slug = $basis;
        $i = 2;
        $db = Database::getInstance();
        while ($db->fetchOne("SELECT id FROM `$tabelle` WHERE slug = ? AND id <> ?", [$slug, $ohneId ?? 0])) {
            $slug = $basis . '-' . $i++;
        }
        return $slug;
    }

    /** YouTube-Link oder Kennung → 11-stellige Kennung (oder null) */
    public static function youtubeId(string $eingabe): ?string {
        $e = trim($eingabe);
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $e)) return $e;
        if (preg_match('#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/))([A-Za-z0-9_-]{11})#', $e, $m)) return $m[1];
        return null;
    }
}
