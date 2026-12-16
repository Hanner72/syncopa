<?php
// classes/Registrierung.php
// Selbst registrieren mit E-Mail-Adresse und Passwort (ohne Google).
//
// Ablauf: Formular → Eintrag in registrierungen (noch kein Benutzer) → E-Mail mit Bestätigungslink →
// beim Klick auf den Link wird das Benutzerkonto mit der Rolle „user“ angelegt (wie beim Google-Login):
// es sieht nur das Dashboard, bis ein Administrator es freischaltet.
// Gibt es zur Adresse schon ein Konto, bekommt sie stattdessen einen Hinweis per E-Mail. Die Seite zeigt in
// beiden Fällen dieselbe Meldung, damit niemand herausfinden kann, welche Adressen registriert sind.
// Versendet wird über KontoMail (Funktions-Postfach aus den Einstellungen).

class Registrierung {

    /** Gültigkeit des Bestätigungslinks */
    public const GUELTIG_STUNDEN = 24;
    /** Höchstens so viele Anfragen je IP-Adresse und Stunde */
    private const MAX_JE_IP = 5;
    /** Frühestens nach so vielen Minuten wieder eine E-Mail an dieselbe Adresse */
    private const PAUSE_JE_ADRESSE = 5;
    /** Das Formular muss mindestens so viele Sekunden offen sein (gegen Formular-Roboter) */
    public const MIN_SEKUNDEN = 3;

    private static function db(): Database { return Database::getInstance(); }

    /** Ob „Registrieren“ auf der Login-Seite angeboten wird */
    public static function aktiv(): bool {
        return KontoMail::einstellung('registrierung_aktiv') === '1' && !KontoMail::fehlt();
    }

    /**
     * Nimmt eine Registrierung entgegen und verschickt die E-Mail. Wirft RuntimeException mit verständlicher Meldung
     * bei falschen Eingaben. Bei vorhandenem Konto wird nur ein Hinweis verschickt (gleiche Rückmeldung).
     */
    public static function anfragen(string $vorname, string $nachname, string $email, string $passwort): void {
        if (!self::aktiv()) {
            throw new RuntimeException('Die Registrierung ist nicht eingeschaltet.');
        }
        $vorname = trim($vorname);
        $nachname = trim($nachname);
        $email = mb_strtolower(trim($email));
        if ($vorname === '' || $nachname === '') {
            throw new RuntimeException('Bitte Vor- und Nachnamen angeben.');
        }
        if (mb_strlen($vorname) > 60 || mb_strlen($nachname) > 60) {
            throw new RuntimeException('Der Name ist zu lang.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
            throw new RuntimeException('Bitte eine gültige E-Mail-Adresse angeben.');
        }
        if ($fehler = Sicherheit::passwortFehler($passwort)) {
            throw new RuntimeException($fehler);
        }

        $db = self::db();
        $db->execute("DELETE FROM registrierungen WHERE erstellt_am < NOW() - INTERVAL 7 DAY");
        $ip = Sicherheit::ip();
        $jeIp = (int)$db->fetchOne("SELECT COUNT(*) AS n FROM registrierungen WHERE ip = ? AND erstellt_am > NOW() - INTERVAL 1 HOUR", [$ip])['n'];
        if ($jeIp >= self::MAX_JE_IP) {
            throw new RuntimeException('Zu viele Registrierungen von diesem Anschluss. Bitte in einer Stunde erneut versuchen.');
        }
        // Dieselbe Adresse nicht mit E-Mails überschwemmen: innerhalb der Pause still nichts tun
        $kurzVorher = $db->fetchOne(
            "SELECT id FROM registrierungen WHERE email = ? AND erstellt_am > NOW() - INTERVAL " . self::PAUSE_JE_ADRESSE . " MINUTE", [$email]
        );
        if ($kurzVorher) {
            return;
        }

        $vorhanden = $db->fetchOne("SELECT id, benutzername FROM benutzer WHERE email = ?", [$email]);
        $token = null;
        // Frühere, noch nicht bestätigte Anfragen dieser Adresse verfallen (nur der neueste Link gilt)
        $db->execute("UPDATE registrierungen SET token_hash = NULL WHERE email = ?", [$email]);
        if ($vorhanden) {
            $db->execute("INSERT INTO registrierungen (email, ip, erstellt_am) VALUES (?, ?, NOW())", [$email, $ip]);
        } else {
            $token = bin2hex(random_bytes(32));
            $db->execute(
                "INSERT INTO registrierungen (email, vorname, nachname, passwort_hash, token_hash, ip, erstellt_am, ablauf)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW() + INTERVAL " . self::GUELTIG_STUNDEN . " HOUR)",
                [$email, $vorname, $nachname, password_hash($passwort, PASSWORD_DEFAULT), hash('sha256', $token), $ip]
            );
        }
        $id = (int)$db->lastInsertId();

        try {
            KontoMail::senden(
                $email,
                $vorhanden ? '' : trim("$vorname $nachname"),
                $vorhanden ? 'Du hast bereits ein Konto' : 'Bitte bestätige deine Registrierung',
                $vorhanden ? self::mailVorhanden($vorhanden['benutzername']) : self::mailBestaetigen($vorname, $token)
            );
        } catch (\Throwable $e) {
            $db->execute("DELETE FROM registrierungen WHERE id = ?", [$id]);
            error_log('Syncopa Registrierung: E-Mail nicht versendet: ' . $e->getMessage());
            throw new RuntimeException('Die E-Mail konnte nicht versendet werden. Bitte später erneut versuchen oder den Verein kontaktieren.');
        }
    }

    /**
     * Bestätigt eine Registrierung über den Link und legt das Benutzerkonto an.
     * Liefert den Benutzernamen. Wirft RuntimeException, wenn der Link ungültig oder abgelaufen ist.
     */
    public static function bestaetigen(string $token): string {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            throw new RuntimeException('Der Link ist ungültig.');
        }
        $db = self::db();
        $r = $db->fetchOne("SELECT * FROM registrierungen WHERE token_hash = ?", [hash('sha256', $token)]);
        if (!$r) {
            throw new RuntimeException('Der Link ist ungültig oder wurde schon verwendet.');
        }
        if (strtotime($r['ablauf']) < time()) {
            $db->execute("UPDATE registrierungen SET token_hash = NULL WHERE id = ?", [$r['id']]);
            throw new RuntimeException('Der Link ist abgelaufen. Bitte noch einmal registrieren.');
        }
        if ($db->fetchOne("SELECT id FROM benutzer WHERE email = ?", [$r['email']])) {
            $db->execute("UPDATE registrierungen SET token_hash = NULL WHERE id = ?", [$r['id']]);
            throw new RuntimeException('Zu dieser E-Mail-Adresse gibt es schon ein Konto. Bitte damit anmelden.');
        }

        $benutzername = self::freierBenutzername($r['vorname'], $r['nachname']);
        $db->beginTransaction();
        try {
            // Rolle „user“ = noch nicht freigeschaltet (wie beim Google-Login); Freischalten: benutzer_befoerdern.php
            $db->execute(
                "INSERT INTO benutzer (benutzername, email, passwort_hash, rolle, rolle_id, aktiv, erstellt_am)
                 VALUES (?, ?, ?, 'user', NULL, 1, NOW())",
                [$benutzername, $r['email'], $r['passwort_hash']]
            );
            $benutzerId = (int)$db->lastInsertId();
            $db->execute("UPDATE registrierungen SET token_hash = NULL, passwort_hash = NULL WHERE id = ?", [$r['id']]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        Protokoll::ereignis('registrierung', 'Registriert mit E-Mail (' . $r['vorname'] . ' ' . $r['nachname'] . ')', $benutzerId, $benutzername);
        return $benutzername;
    }

    /** Benutzername aus dem Namen, z. B. „max.mustermann“, bei Bedarf mit Zahl */
    public static function freierBenutzername(string $vorname, string $nachname): string {
        $teil = function (string $t): string {
            $t = strtr(mb_strtolower(trim($t)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
            $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: '';
            return trim(preg_replace('/[^a-z0-9]+/', '-', $t), '-');
        };
        $basis = trim($teil($vorname) . '.' . $teil($nachname), '.');
        $basis = mb_substr($basis !== '' ? $basis : 'benutzer', 0, 45);
        $name = $basis;
        for ($i = 2; self::db()->fetchOne("SELECT id FROM benutzer WHERE benutzername = ?", [$name]); $i++) {
            $name = $basis . $i;
        }
        return $name;
    }

    private static function mailBestaetigen(string $vorname, string $token): string {
        $h = fn($t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        return '<p>Hallo ' . $h($vorname) . ',</p>'
            . '<p>danke für deine Registrierung bei ' . $h(KontoMail::vereinsname()) . '. Bitte bestätige deine E-Mail-Adresse:</p>'
            . KontoMail::knopf(KontoMail::link('registrieren.php?t=' . $token), 'Registrierung bestätigen', self::GUELTIG_STUNDEN . ' Stunden')
            . '<p>Danach kannst du dich gleich anmelden. Alles sehen kannst du, sobald ein Administrator dein Konto freigeschaltet hat.</p>';
    }

    /** Ohne den eingegebenen Namen: der stammt von jemand Fremdem, nicht vom Kontoinhaber */
    private static function mailVorhanden(string $benutzername): string {
        $h = fn($t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        return '<p>Hallo,</p>'
            . '<p>jemand wollte sich mit dieser E-Mail-Adresse bei ' . $h(KontoMail::vereinsname()) . ' registrieren. Du hast aber bereits ein Konto'
            . ' mit dem Benutzernamen <strong>' . $h($benutzername) . '</strong>.</p>'
            . '<p>Melde dich damit an: <a href="' . $h(KontoMail::link('login.php')) . '">' . $h(KontoMail::link('login.php')) . '</a>.'
            . (PasswortVergessen::aktiv() ? ' Passwort vergessen? Auf der Anmeldeseite kannst du ein neues festlegen.' : ' Wenn du dein Passwort nicht mehr weißt, wende dich bitte an den Verein.')
            . '</p>';
    }
}
