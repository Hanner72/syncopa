<?php
// classes/MailHandy.php
// Postfach aufs Handy bringen: kurzlebiger Link (QR-Code) zur Seite handy.php, die ohne Anmeldung
// - am iPhone/iPad/Mac ein Einrichtungsprofil (.mobileconfig) liefert – ein Tipp, „Installieren“, fertig,
// - am Android-Handy eine Schritt-für-Schritt-Anleitung mit allen Werten zum Kopieren zeigt.
// Der Link enthält auf Wunsch das Postfach-Passwort und ist deshalb nur kurz gültig und begrenzt oft abrufbar.

class MailHandy {

    /** Gültigkeit eines Links in Minuten und höchstens so viele Aufrufe */
    public const MINUTEN = 30;
    public const MAX_ABRUFE = 15;

    private static function db(): Database {
        return Database::getInstance();
    }

    /** Darf der angemeldete Benutzer das Postfach aufs Handy bringen? Eigene immer, Funktions-Postfächer nur Admins. */
    public static function erlaubt(array $konto): bool {
        return $konto['benutzer_id'] !== null ? (int)$konto['benutzer_id'] === (int)Session::getUserId() : Session::isAdmin();
    }

    /** Neuen Link anlegen (ältere Links desselben Benutzers für dieses Postfach werden ungültig). Liefert den Schlüssel. */
    public static function linkErstellen(array $konto, bool $mitPasswort): string {
        if (!self::erlaubt($konto)) {
            throw new RuntimeException('Funktions-Postfächer kann nur ein Administrator aufs Handy bringen.');
        }
        self::ungueltigMachen((int)$konto['id']);
        $token = bin2hex(random_bytes(20));
        self::db()->execute(
            "INSERT INTO mail_handy_links (token, konto_id, benutzer_id, mit_passwort, erstellt_am, gueltig_bis)
             VALUES (?, ?, ?, ?, NOW(), NOW() + INTERVAL " . self::MINUTEN . " MINUTE)",
            [$token, (int)$konto['id'], Session::getUserId(), $mitPasswort ? 1 : 0]
        );
        // Abgelaufene Links aufräumen
        self::db()->execute("DELETE FROM mail_handy_links WHERE gueltig_bis < NOW() - INTERVAL 1 DAY");
        return $token;
    }

    /** Alle Links des angemeldeten Benutzers für dieses Postfach beenden */
    public static function ungueltigMachen(int $kontoId): void {
        self::db()->execute("UPDATE mail_handy_links SET gueltig_bis = NOW() WHERE konto_id = ? AND benutzer_id = ? AND gueltig_bis > NOW()",
            [$kontoId, Session::getUserId()]);
    }

    public static function link(string $token): string {
        return MailFreigabe::basisAdresse() . '/handy.php?t=' . $token;
    }

    /** Gültiger Link samt Postfach – zählt den Aufruf mit. Null, wenn abgelaufen, aufgebraucht oder unbekannt. */
    public static function nachToken(string $token, bool $zaehlen = true): ?array {
        if (!preg_match('/^[a-f0-9]{40}$/', $token)) return null;
        $l = self::db()->fetchOne(
            "SELECT l.*, k.bezeichnung, k.email, k.anzeigename, k.benutzername, k.passwort_enc, k.imap_host, k.imap_port, k.imap_sicherheit,
                    k.smtp_host, k.smtp_port, k.smtp_sicherheit
             FROM mail_handy_links l JOIN mail_konten k ON k.id = l.konto_id
             WHERE l.token = ? AND l.gueltig_bis > NOW() AND l.abrufe < ?",
            [$token, self::MAX_ABRUFE]
        );
        if (!$l) return null;
        if ($zaehlen) {
            self::db()->execute("UPDATE mail_handy_links SET abrufe = abrufe + 1, zuletzt_am = NOW() WHERE token = ?", [$token]);
        }
        $l['passwort'] = $l['mit_passwort'] ? MailKonto::passwort($l) : null;
        return $l;
    }

    /** Werte für die Anleitung (in der Reihenfolge, in der Handys sie abfragen) */
    public static function einstellungen(array $k): array {
        $sicher = fn($s) => ['ssl' => 'SSL/TLS', 'tls' => 'STARTTLS', 'keine' => 'Keine'][$s] ?? $s;
        return [
            'eingang' => [
                'Kontotyp'       => 'IMAP (Privat)',
                'E-Mail-Adresse' => $k['email'],
                'Benutzername'   => $k['benutzername'],
                'Server'         => $k['imap_host'],
                'Port'           => (string)$k['imap_port'],
                'Sicherheit'     => $sicher($k['imap_sicherheit']),
            ],
            'ausgang' => [
                'Server'       => $k['smtp_host'],
                'Port'         => (string)$k['smtp_port'],
                'Sicherheit'   => $sicher($k['smtp_sicherheit']),
                'Anmeldung'    => 'Ja – gleicher Benutzername und gleiches Passwort',
            ],
        ];
    }

    /** Einrichtungsprofil für iPhone, iPad und Mac (Apple Configuration Profile, unsigniert) */
    public static function mobileconfig(array $k, string $verein): string {
        $uuid = function (string $s): string {
            $h = strtoupper(md5('syncopa-mail|' . $s));
            return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-A' . substr($h, 17, 3) . '-' . substr($h, 20, 12);
        };
        $x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $bool = fn($b) => $b ? '<true/>' : '<false/>';
        $kennung = 'at.syncopa.mail.' . preg_replace('/[^a-z0-9]+/', '-', strtolower($k['email']));
        $name = $k['anzeigename'] ?: $k['email'];
        $passwort = $k['passwort'] !== null
            ? "\n\t\t\t<key>IncomingPassword</key>\n\t\t\t<string>" . $x($k['passwort']) . "</string>"
              . "\n\t\t\t<key>OutgoingPassword</key>\n\t\t\t<string>" . $x($k['passwort']) . "</string>"
            : '';

        return '<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
	<key>PayloadContent</key>
	<array>
		<dict>
			<key>EmailAccountDescription</key>
			<string>' . $x($k['bezeichnung']) . '</string>
			<key>EmailAccountName</key>
			<string>' . $x($name) . '</string>
			<key>EmailAccountType</key>
			<string>EmailTypeIMAP</string>
			<key>EmailAddress</key>
			<string>' . $x($k['email']) . '</string>
			<key>IncomingMailServerAuthentication</key>
			<string>EmailAuthPassword</string>
			<key>IncomingMailServerHostName</key>
			<string>' . $x($k['imap_host']) . '</string>
			<key>IncomingMailServerPortNumber</key>
			<integer>' . (int)$k['imap_port'] . '</integer>
			<key>IncomingMailServerUseSSL</key>
			' . $bool($k['imap_sicherheit'] !== 'keine') . '
			<key>IncomingMailServerUsername</key>
			<string>' . $x($k['benutzername']) . '</string>
			<key>OutgoingMailServerAuthentication</key>
			<string>EmailAuthPassword</string>
			<key>OutgoingMailServerHostName</key>
			<string>' . $x($k['smtp_host']) . '</string>
			<key>OutgoingMailServerPortNumber</key>
			<integer>' . (int)$k['smtp_port'] . '</integer>
			<key>OutgoingMailServerUseSSL</key>
			' . $bool($k['smtp_sicherheit'] !== 'keine') . '
			<key>OutgoingMailServerUsername</key>
			<string>' . $x($k['benutzername']) . '</string>
			<key>OutgoingPasswordSameAsIncomingPassword</key>
			<true/>' . $passwort . '
			<key>PayloadDescription</key>
			<string>E-Mail-Postfach ' . $x($k['email']) . '</string>
			<key>PayloadDisplayName</key>
			<string>' . $x($k['bezeichnung']) . '</string>
			<key>PayloadIdentifier</key>
			<string>' . $x($kennung) . '.konto</string>
			<key>PayloadType</key>
			<string>com.apple.mail.managed</string>
			<key>PayloadUUID</key>
			<string>' . $uuid($k['email'] . '|konto') . '</string>
			<key>PayloadVersion</key>
			<integer>1</integer>
			<key>PreventAppSheet</key>
			<false/>
			<key>PreventMove</key>
			<false/>
			<key>SMIMEEnabled</key>
			<false/>
		</dict>
	</array>
	<key>PayloadDescription</key>
	<string>Richtet das E-Mail-Postfach ' . $x($k['email']) . ' in der App „Mail“ ein.</string>
	<key>PayloadDisplayName</key>
	<string>E-Mail ' . $x($k['email']) . '</string>
	<key>PayloadIdentifier</key>
	<string>' . $x($kennung) . '</string>
	<key>PayloadOrganization</key>
	<string>' . $x($verein) . '</string>
	<key>PayloadRemovalDisallowed</key>
	<false/>
	<key>PayloadType</key>
	<string>Configuration</string>
	<key>PayloadUUID</key>
	<string>' . $uuid($k['email'] . '|profil') . '</string>
	<key>PayloadVersion</key>
	<integer>1</integer>
</dict>
</plist>
';
    }
}
