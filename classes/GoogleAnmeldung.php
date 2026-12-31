<?php
// classes/GoogleAnmeldung.php
// Google-Login: welches Syncopa-Konto gehört zu einem Google-Konto? (login_google_callback.php)
// Nur über die von Google bestätigte E-Mail-Adresse. Gibt es keinen Benutzer mit dieser Adresse, wird ein neuer mit der
// Rolle „user“ ohne Rechte angelegt (auch wenn es diese Rolle in der Tabelle rollen nicht gibt). Eine frühere
// Verbindung des Google-Kontos mit einem anderen Benutzer wird dabei gelöst.

class GoogleAnmeldung {

    /**
     * $googleUser = Antwort von https://www.googleapis.com/oauth2/v2/userinfo (id, email, verified_email, name).
     * Liefert ['id', 'rolle', 'benutzername', 'weg' (google_id|email|neu), 'google_email']. Wirft RuntimeException mit verständlicher Meldung.
     */
    public static function konto(array $googleUser): array {
        $db = Database::getInstance();
        $email = mb_strtolower(trim((string)$googleUser['email']));
        $name = $googleUser['name'] ?? '';
        $googleId = trim((string)($googleUser['id'] ?? ''));
        $emailBestaetigt = !empty($googleUser['verified_email']);
        if ($googleId === '') {
            throw new RuntimeException('Google hat keine Konto-Kennung geliefert.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Google hat keine gültige E-Mail-Adresse geliefert.');
        }

        if (!$emailBestaetigt) {
            throw new RuntimeException('Google hat diese E-Mail-Adresse nicht bestätigt. Bitte mit Benutzername und Passwort anmelden.');
        }

        // Zuordnung nur über die E-Mail-Adresse: gibt es keinen Benutzer mit dieser Adresse, wird immer ein neuer angelegt.
        // Eine frühere Verbindung dieses Google-Kontos mit einem anderen Benutzer (google_id) wird dabei gelöst.
        $benutzer = $db->fetchOne("SELECT * FROM benutzer WHERE email = ? AND email <> ''", [$email]);
        $weg = $benutzer ? 'email' : 'neu';
        self::verbindungLoesen($googleId, $benutzer ? (int)$benutzer['id'] : null);

        if ($benutzer) {
            // Benutzer existiert
            if (!$benutzer['aktiv']) {
                throw new RuntimeException('Ihr Benutzerkonto ist deaktiviert. Bitte kontaktieren Sie den Administrator.');
            }

            // Google-Konto mit diesem Benutzer verbinden (bzw. Verbindung auf den aktuellen Stand bringen)
            $db->execute("UPDATE benutzer SET google_id = ?, google_email = ? WHERE id = ?", [$googleId, $email, $benutzer['id']]);

            $userId = (int)$benutzer['id'];
            $rolle = $benutzer['rolle'];
            $benutzername = $benutzer['benutzername'];

        } else {
            // Neuen Benutzer anlegen mit Standard-Rolle "user" (noch nicht freigeschaltet)
            $benutzername = substr(strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string)$name)), 0, 40);
            if (empty($benutzername)) {
                $benutzername = 'user_' . substr($googleId, 0, 8);
            }

            // Eindeutigen Benutzernamen sicherstellen
            $baseName = $benutzername;
            $counter = 1;
            while ($db->fetchOne("SELECT id FROM benutzer WHERE benutzername = ?", [$benutzername])) {
                $benutzername = $baseName . $counter;
                $counter++;
            }

            // Rolle "user" = nur Dashboard, noch nicht freigeschaltet (Freischalten: benutzer_befoerdern.php).
            // Keine rolle_id: eine eigene Rolle dafür gibt es in der Tabelle rollen nicht (früher 11 → Fremdschlüssel-Fehler).
            $standardRolle = 'user';

            // Benutzer erstellen (ohne Passwort - nur Google Login möglich)
            $db->execute(
                "INSERT INTO benutzer (benutzername, email, passwort_hash, rolle, rolle_id, google_id, google_email, aktiv, erstellt_am) 
                 VALUES (?, ?, '', ?, NULL, ?, ?, 1, NOW())",
                [$benutzername, $email, $standardRolle, $googleId, $email]
            );
            // Über die Google-ID nachlesen statt lastInsertId: so ist sicher, dass genau dieses Konto angemeldet wird
            $neu = $db->fetchOne("SELECT id FROM benutzer WHERE google_id = ?", [$googleId]);
            if (!$neu) {
                throw new RuntimeException('Das Konto konnte nicht angelegt werden.');
            }
            $userId = (int)$neu['id'];
            $rolle = $standardRolle;
        }

        return ['id' => $userId, 'rolle' => $rolle, 'benutzername' => $benutzername, 'weg' => $weg, 'google_email' => $email];
    }

    /** Löst die Verbindung des Google-Kontos von allen anderen Benutzern als $ausser (google_id ist eindeutig) */
    private static function verbindungLoesen(string $googleId, ?int $ausser): void {
        $db = Database::getInstance();
        foreach ($db->fetchAll("SELECT id, benutzername FROM benutzer WHERE google_id = ? AND id <> ?", [$googleId, $ausser ?? 0]) as $b) {
            $db->execute("UPDATE benutzer SET google_id = NULL, google_email = NULL WHERE id = ?", [$b['id']]);
            Protokoll::ereignis('google_loesen', 'Google-Verbindung von Benutzer „' . $b['benutzername'] . '“ gelöst (E-Mail-Adresse passt nicht zum Google-Konto)');
        }
    }
}
