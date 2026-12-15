<?php
// classes/KontoMail.php
// E-Mails an (künftige) Benutzer: Bestätigung der Registrierung, Passwort vergessen.
// Versendet über ein Funktions-Postfach aus dem E-Mail-Programm (Einstellung benutzer_mail_konto);
// Links zeigen auf die öffentliche Adresse von Syncopa (MailFreigabe::basisAdresse).

class KontoMail {

    private static function db(): Database { return Database::getInstance(); }

    public static function einstellung(string $schluessel, string $standard = ''): string {
        $r = self::db()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = ?", [$schluessel]);
        return $r ? (string)$r['wert'] : $standard;
    }

    /** Funktions-Postfach für den Versand oder null */
    public static function postfach(): ?array {
        $id = (int)self::einstellung('benutzer_mail_konto');
        if (!$id) return null;
        return self::db()->fetchOne("SELECT * FROM mail_konten WHERE id = ? AND benutzer_id IS NULL", [$id]) ?: null;
    }

    /** Was für den Versand fehlt (leer = alles bereit) */
    public static function fehlt(): array {
        $fehlt = [];
        if (!self::postfach()) $fehlt[] = 'ein Funktions-Postfach für den Versand';
        if (!MailFreigabe::linksMoeglich()) $fehlt[] = 'die öffentliche Adresse von Syncopa für den Link (unter Funktions-Postfächer)';
        return $fehlt;
    }

    /** Link auf eine Seite von Syncopa, z. B. link('login.php') */
    public static function link(string $seite): string {
        return MailFreigabe::basisAdresse() . '/' . ltrim($seite, '/');
    }

    public static function vereinsname(): string {
        $n = trim(self::einstellung('verein_name'));
        return $n !== '' ? $n : 'unserem Verein';
    }

    /** Versendet eine E-Mail; $inhalt ist HTML (wird mit Rahmen und Hinweis „nicht du?“ versehen). Wirft bei Fehlern. */
    public static function senden(string $an, string $name, string $betreff, string $inhalt): void {
        $postfach = self::postfach();
        if (!$postfach) {
            throw new RuntimeException('Kein Postfach für den Versand eingerichtet.');
        }
        MailSender::senden($postfach, [
            'an'      => [[$an, $name]],
            'betreff' => $betreff,
            'html'    => '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;color:#1e293b;max-width:560px">' . $inhalt
                . '<p style="color:#64748b;font-size:12px;margin-top:24px">Wenn du das nicht warst, kannst du diese E-Mail einfach ignorieren.</p></div>',
        ]);
    }

    /** Knopf mit Link für den Mailtext, darunter der Link zum Kopieren */
    public static function knopf(string $link, string $text, string $gueltig): string {
        $h = fn($t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        return '<p><a href="' . $h($link) . '" style="display:inline-block;padding:10px 18px;background:#4f46e5;color:#fff;border-radius:6px;text-decoration:none">'
            . $h($text) . '</a></p>'
            . '<p style="font-size:12px;color:#64748b">Der Link gilt ' . $h($gueltig) . '. Falls der Knopf nicht geht: ' . $h($link) . '</p>';
    }
}
