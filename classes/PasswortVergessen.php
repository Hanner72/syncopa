<?php
// classes/PasswortVergessen.php
// Passwort vergessen: Link per E-Mail, damit ein neues Passwort festlegen.
//
// Ablauf: Benutzername oder E-Mail eingeben → passwort_links bekommt einen Eintrag mit dem Hash des Schlüssels →
// E-Mail mit Link (1 Stunde gültig, nur einmal verwendbar) → neues Passwort festlegen.
// Die Seite antwortet immer gleich, damit niemand herausfinden kann, welche Konten es gibt.
// Versand über KontoMail. Einschalten: Einstellung passwort_vergessen_aktiv (Standard ein, sobald ein Postfach da ist).

class PasswortVergessen {

    public const GUELTIG_MINUTEN = 60;
    /** Höchstens so viele Anfragen je IP-Adresse und Stunde */
    private const MAX_JE_IP = 5;
    /** Frühestens nach so vielen Minuten wieder eine E-Mail an dasselbe Konto */
    private const PAUSE_JE_KONTO = 5;

    private static function db(): Database { return Database::getInstance(); }

    /** Ob „Passwort vergessen?“ angeboten wird */
    public static function aktiv(): bool {
        return KontoMail::einstellung('passwort_vergessen_aktiv', '1') !== '0' && !KontoMail::fehlt();
    }

    /**
     * Schickt einen Link an das Konto mit diesem Benutzernamen bzw. dieser E-Mail-Adresse, falls es eines gibt.
     * Wirft RuntimeException nur bei zu vielen Anfragen oder wenn die E-Mail nicht versendet werden konnte.
     */
    public static function anfragen(string $eingabe): void {
        if (!self::aktiv()) {
            throw new RuntimeException('„Passwort vergessen“ ist nicht eingeschaltet.');
        }
        $eingabe = trim($eingabe);
        if ($eingabe === '' || mb_strlen($eingabe) > 100) {
            throw new RuntimeException('Bitte Benutzername oder E-Mail-Adresse angeben.');
        }
        $db = self::db();
        $db->execute("DELETE FROM passwort_links WHERE erstellt_am < NOW() - INTERVAL 7 DAY");
        $ip = Sicherheit::ip();
        $jeIp = (int)$db->fetchOne("SELECT COUNT(*) AS n FROM passwort_links WHERE ip = ? AND erstellt_am > NOW() - INTERVAL 1 HOUR", [$ip])['n'];
        if ($jeIp >= self::MAX_JE_IP) {
            throw new RuntimeException('Zu viele Anfragen von diesem Anschluss. Bitte in einer Stunde erneut versuchen.');
        }

        $benutzer = $db->fetchOne("SELECT id, benutzername, email FROM benutzer WHERE benutzername = ? AND aktiv = 1", [$eingabe])
            ?: $db->fetchOne("SELECT id, benutzername, email FROM benutzer WHERE email = ? AND email <> '' AND aktiv = 1", [mb_strtolower($eingabe)]);
        if (!$benutzer || !filter_var($benutzer['email'], FILTER_VALIDATE_EMAIL)) {
            // Kein Konto (oder keine Adresse): nur für die Grenze je IP mitzählen, sonst nichts verraten
            $db->execute("INSERT INTO passwort_links (benutzer_id, ip, erstellt_am) VALUES (NULL, ?, NOW())", [$ip]);
            return;
        }
        $kurzVorher = $db->fetchOne(
            "SELECT id FROM passwort_links WHERE benutzer_id = ? AND erstellt_am > NOW() - INTERVAL " . self::PAUSE_JE_KONTO . " MINUTE",
            [$benutzer['id']]
        );
        if ($kurzVorher) {
            return; // Postfach nicht mit E-Mails überschwemmen
        }

        $token = bin2hex(random_bytes(32));
        $db->execute("UPDATE passwort_links SET token_hash = NULL WHERE benutzer_id = ?", [$benutzer['id']]); // nur der neueste Link gilt
        $db->execute(
            "INSERT INTO passwort_links (benutzer_id, token_hash, ip, erstellt_am, ablauf)
             VALUES (?, ?, ?, NOW(), NOW() + INTERVAL " . self::GUELTIG_MINUTEN . " MINUTE)",
            [$benutzer['id'], hash('sha256', $token), $ip]
        );
        $id = (int)$db->lastInsertId();

        $h = fn($t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        try {
            KontoMail::senden($benutzer['email'], '', 'Neues Passwort festlegen',
                '<p>Hallo,</p>'
                . '<p>für dein Konto <strong>' . $h($benutzer['benutzername']) . '</strong> bei ' . $h(KontoMail::vereinsname())
                . ' wurde ein neues Passwort angefordert. Hier kannst du es festlegen:</p>'
                . KontoMail::knopf(KontoMail::link('passwort_vergessen.php?t=' . $token), 'Neues Passwort festlegen', self::GUELTIG_MINUTEN . ' Minuten')
                . '<p>Dein bisheriges Passwort gilt weiter, bis du ein neues festlegst.</p>'
            );
        } catch (\Throwable $e) {
            $db->execute("DELETE FROM passwort_links WHERE id = ?", [$id]);
            error_log('Syncopa Passwort vergessen: E-Mail nicht versendet: ' . $e->getMessage());
            throw new RuntimeException('Die E-Mail konnte nicht versendet werden. Bitte später erneut versuchen oder den Verein kontaktieren.');
        }
    }

    /** Konto zum Link (id, benutzername). Wirft RuntimeException, wenn der Link ungültig oder abgelaufen ist. */
    public static function konto(string $token): array {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            throw new RuntimeException('Der Link ist ungültig.');
        }
        $r = self::db()->fetchOne(
            "SELECT l.id AS link_id, l.ablauf, b.id, b.benutzername FROM passwort_links l
             JOIN benutzer b ON b.id = l.benutzer_id AND b.aktiv = 1 WHERE l.token_hash = ?",
            [hash('sha256', $token)]
        );
        if (!$r) {
            throw new RuntimeException('Der Link ist ungültig oder wurde schon verwendet. Bitte bei Bedarf einen neuen anfordern.');
        }
        if (strtotime($r['ablauf']) < time()) {
            self::db()->execute("UPDATE passwort_links SET token_hash = NULL WHERE id = ?", [$r['link_id']]);
            throw new RuntimeException('Der Link ist abgelaufen. Bitte einen neuen anfordern.');
        }
        return $r;
    }

    /** Setzt das neue Passwort; der Link ist danach verbraucht. Liefert den Benutzernamen. */
    public static function setzen(string $token, string $passwort, string $wiederholung): string {
        $konto = self::konto($token);
        if ($passwort !== $wiederholung) {
            throw new RuntimeException('Die beiden Passwörter stimmen nicht überein.');
        }
        if ($fehler = Sicherheit::passwortFehler($passwort)) {
            throw new RuntimeException($fehler);
        }
        $db = self::db();
        $db->execute("UPDATE benutzer SET passwort_hash = ? WHERE id = ?", [password_hash($passwort, PASSWORD_DEFAULT), $konto['id']]);
        $db->execute("UPDATE passwort_links SET token_hash = NULL WHERE benutzer_id = ?", [$konto['id']]);
        // Sperre nach Fehlversuchen für dieses Konto aufheben
        $db->execute("DELETE FROM login_versuche WHERE benutzername = ? AND erfolg = 0", [mb_strtolower($konto['benutzername'])]);
        Protokoll::ereignis('passwort_vergessen', 'Neues Passwort über „Passwort vergessen“ festgelegt', (int)$konto['id'], $konto['benutzername']);
        return $konto['benutzername'];
    }
}
