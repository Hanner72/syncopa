<?php
// classes/HomepageStarter.php
// Die Homepage liegt im übergeordneten Ordner (z. B. public_html), Syncopa im Unterordner (z. B. /app).
// Dort braucht es nur zwei kleine Dateien: index.php (bindet app/homepage/start.php ein) und .htaccess (schöne Adressen).
// Der eigentliche Programmcode bleibt in Syncopa und kommt mit jedem Update mit.

class HomepageStarter {

    /** Bei Änderungen am Inhalt der Starter-Dateien erhöhen – veraltete Starter werden dann erneuert */
    public const VERSION = 1;

    public static function syncopaOrdner(): string {
        return rtrim(str_replace('\\', '/', BASE_PATH), '/');
    }

    /** Hauptordner der Homepage: Einstellung „Ordner der Homepage“, sonst der übergeordnete Ordner von Syncopa */
    public static function hauptordner(): string {
        $ordner = rtrim(str_replace('\\', '/', trim(Homepage::wert('hp_ordner'))), '/');
        return $ordner !== '' ? $ordner : dirname(self::syncopaOrdner());
    }

    /** Liegt Syncopa direkt im Ordner der Homepage (z. B. public_html/app)? Sonst: eigener Ordner bzw. eigene Domain */
    public static function imUnterordner(): bool {
        return self::hauptordner() === dirname(self::syncopaOrdner());
    }

    /** Adresse von Syncopa (Einstellung, sonst die Adresse, unter der Syncopa gerade aufgerufen wird) */
    public static function syncopaUrl(): string {
        $url = rtrim(trim(Homepage::wert('hp_syncopa_url')), '/');
        if (preg_match('#^https?://#i', $url)) return $url;
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $pfad = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        return ($https ? 'https' : 'http') . '://' . $host . $pfad;
    }

    /** Prüft einen Ordner für die Homepage (absolut, vorhanden, nicht in Syncopa) und liefert ihn bereinigt ('' = Ordner über Syncopa) */
    public static function ordnerPruefen(string $ordner): string {
        $ordner = rtrim(str_replace('\\', '/', trim($ordner)), '/');
        if ($ordner === '') return '';
        if (str_contains($ordner, '..') || !preg_match('#^(/|[A-Za-z]:/)#', $ordner)) throw new RuntimeException('Bitte den vollständigen Pfad angeben, z. B. /home/verein/domains/verein.at/public_html.');
        $echt = realpath($ordner);
        if ($echt === false || !is_dir($echt)) throw new RuntimeException('Den Ordner ' . $ordner . ' gibt es am Server nicht (oder Syncopa darf ihn nicht sehen).');
        $echt = rtrim(str_replace('\\', '/', $echt), '/');
        $syncopa = self::syncopaOrdner();
        if (str_starts_with($echt . '/', $syncopa . '/')) throw new RuntimeException('Die Homepage kann nicht im Syncopa-Ordner selbst liegen.');
        return $echt === dirname($syncopa) ? '' : $echt;
    }

    /** Name des Syncopa-Ordners, z. B. „app“ */
    public static function appOrdner(): string {
        return basename(self::syncopaOrdner());
    }

    public static function indexInhalt(): string {
        if (!self::imUnterordner()) {
            // Syncopa liegt woanders (eigene Domain): fester Pfad und feste Adresse
            $pfad = var_export(self::syncopaOrdner(), true);
            $url = var_export(self::syncopaUrl(), true);
            return "<?php\n"
                 . "// Vereins-Homepage – Starter, angelegt von Syncopa (Starter-Version " . self::VERSION . ").\n"
                 . "// Bitte nicht ändern: Die Homepage selbst liegt in Syncopa (homepage/) und wird mit Syncopa aktualisiert.\n"
                 . "define('HP_SYNCOPA_URL', $url);\n"
                 . "require $pfad . '/homepage/start.php';\n";
        }
        $ordner = var_export(self::appOrdner(), true);
        return "<?php\n"
             . "// Vereins-Homepage – Starter, angelegt von Syncopa (Starter-Version " . self::VERSION . ").\n"
             . "// Bitte nicht ändern: Die Homepage selbst liegt in $ordner/homepage/ und wird mit Syncopa aktualisiert.\n"
             . "define('HP_APP_ORDNER', $ordner);\n"
             . "require __DIR__ . '/' . HP_APP_ORDNER . '/homepage/start.php';\n";
    }

    public static function htaccessInhalt(): string {
        return "# Vereins-Homepage – angelegt von Syncopa (Starter-Version " . self::VERSION . ")\n"
             . "Options -Indexes\n"
             . "DirectoryIndex index.php\n\n"
             . "<IfModule mod_rewrite.c>\n"
             . "RewriteEngine On\n"
             . "# Merker für die Homepage: schöne Adressen sind möglich\n"
             . "RewriteRule ^ - [E=HP_SCHOEN:1]\n\n"
             . "# Immer verschlüsselt (https) – außer bei lokaler Entwicklung und hinter einem Proxy, der schon verschlüsselt\n"
             . "RewriteCond %{HTTPS} !=on\n"
             . "RewriteCond %{HTTP:X-Forwarded-Proto} !=https\n"
             . "RewriteCond %{HTTP_HOST} !^(localhost|127\\.0\\.0\\.1|\\[::1\\])(:\\d+)?$ [NC]\n"
             . "RewriteCond %{HTTP_HOST} !^\\d+\\.\\d+\\.\\d+\\.\\d+(:\\d+)?$\n"
             . "RewriteCond %{HTTP_HOST} !\\.(test|local|localhost)(:\\d+)?$ [NC]\n"
             . "RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]\n\n"
             . "# Versteckte Dateien sperren (außer .well-known für SSL-Zertifikate)\n"
             . "RewriteRule (^|/)\\.(?!well-known(/|$)) - [F,L]\n\n"
             . "# Schöne Adressen (/termine statt /index.php/termine) – vorhandene Dateien und Ordner" . (self::imUnterordner() ? " (z. B. /" . self::appOrdner() . ")" : "") . " bleiben unberührt\n"
             . "RewriteCond %{REQUEST_FILENAME} !-f\n"
             . "RewriteCond %{REQUEST_FILENAME} !-d\n"
             . "RewriteRule ^ index.php [L]\n"
             . "</IfModule>\n";
    }

    /**
     * Zustand im Hauptordner:
     * 'ok' (aktueller Starter), 'veraltet' (älterer Starter), 'fehlt' (nichts da), 'fremd' (andere Startseite liegt dort).
     * Dazu 'beschreibbar' und die gefundenen fremden Dateien.
     */
    public static function zustand(): array {
        $ordner = self::hauptordner();
        $index = $ordner . '/index.php';
        $fremd = [];
        foreach (['index.php', 'index.html', 'index.htm', '.htaccess'] as $datei) {
            $pfad = "$ordner/$datei";
            if (!is_file($pfad)) continue;
            $inhalt = (string)@file_get_contents($pfad, false, null, 0, 400);
            if (!str_contains($inhalt, 'angelegt von Syncopa')) $fremd[] = $datei;
        }
        if (!is_dir($ordner)) {
            return ['status' => 'fehlt', 'ordner' => $ordner, 'beschreibbar' => false, 'fremd' => []];
        }
        if (is_file($index) && !in_array('index.php', $fremd, true)) {
            // Aktuell nur, wenn beide Dateien genau dem entsprechen, was Syncopa jetzt anlegen würde (Version, Pfade, Adresse)
            $status = (string)file_get_contents($index) === self::indexInhalt()
                   && (string)@file_get_contents("$ordner/.htaccess") === self::htaccessInhalt() ? 'ok' : 'veraltet';
        } else {
            $status = $fremd ? 'fremd' : 'fehlt';
        }
        return ['status' => $status, 'ordner' => $ordner, 'beschreibbar' => is_writable($ordner), 'fremd' => $fremd];
    }

    /**
     * Starter anlegen bzw. erneuern. Fremde Startdateien (index.php/.html, .htaccess) werden nur mit $sichern
     * in einen Ordner „_alt_<Datum>“ verschoben – nie gelöscht. Liefert den Sicherungsordner (oder null).
     */
    public static function anlegen(bool $sichern = false): ?string {
        $z = self::zustand();
        if (!$z['beschreibbar']) throw new RuntimeException('Der Ordner ' . $z['ordner'] . ' ist für Syncopa nicht beschreibbar. Bitte die beiden Dateien herunterladen und dort hochladen.');
        $sicherung = null;
        if ($z['fremd']) {
            if (!$sichern) throw new RuntimeException('Im Ordner liegt bereits eine andere Startseite (' . implode(', ', $z['fremd']) . ').');
            $sicherung = $z['ordner'] . '/_alt_' . date('Y-m-d_His');
            if (!@mkdir($sicherung, 02775)) throw new RuntimeException('Der Sicherungsordner konnte nicht angelegt werden.');
            foreach ($z['fremd'] as $datei) {
                if (!@rename($z['ordner'] . "/$datei", "$sicherung/$datei")) throw new RuntimeException("$datei konnte nicht gesichert werden.");
            }
        }
        foreach (['index.php' => self::indexInhalt(), '.htaccess' => self::htaccessInhalt()] as $datei => $inhalt) {
            if (@file_put_contents($z['ordner'] . "/$datei", $inhalt) === false) throw new RuntimeException("$datei konnte nicht geschrieben werden.");
            @chmod($z['ordner'] . "/$datei", 0664);
        }
        return $sicherung;
    }

    /** Veralteten Starter still erneuern (beim Öffnen der Einstellungen) */
    public static function erneuernFallsNoetig(): void {
        $z = self::zustand();
        if ($z['status'] === 'veraltet' && $z['beschreibbar'] && !$z['fremd']) {
            try { self::anlegen(); } catch (\Throwable $e) { /* Hinweis bleibt in den Einstellungen sichtbar */ }
        }
    }
}
