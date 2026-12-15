<?php
// classes/GoogleAnmeldung.php
// Google-Login: welches Syncopa-Konto gehört zu einem Google-Konto? (login_google_callback.php)
// Zuerst über die Google-ID, sonst über die von Google bestätigte E-Mail-Adresse. Ein Konto, das schon mit einem
// anderen Google-Konto verbunden ist, wird nie übernommen. Gibt es keines, wird ein neues mit der Rolle „user“
// (noch nicht freigeschaltet) angelegt.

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

        // Zuordnung: zuerst über die Google-ID, sonst über die (von Google bestätigte) E-Mail-Adresse.
        // Ein Konto, das schon mit einem anderen Google-Konto verbunden ist, wird nie übernommen.
        $benutzer = $db->fetchOne("SELECT * FROM benutzer WHERE google_id = ?", [$googleId]);
        $weg = $benutzer ? 'google_id' : 'neu';

        if (!$benutzer) {
            $perEmail = $db->fetchOne("SELECT * FROM benutzer WHERE email = ? AND email <> ''", [$email]);
            if ($perEmail) {
                if (!empty($perEmail['google_id'])) {
                    throw new RuntimeException('Zu dieser E-Mail-Adresse gibt es ein Konto, das mit einem anderen Google-Konto verbunden ist. Bitte mit Benutzername und Passwort anmelden.');
                }
                if (!$emailBestaetigt) {
                    throw new RuntimeException('Google hat diese E-Mail-Adresse nicht bestätigt. Bitte mit Benutzername und Passwort anmelden.');
                }
                $benutzer = $perEmail;
                $weg = 'email';
            }
        }

        if ($benutzer) {
            // Benutzer existiert
            if (!$benutzer['aktiv']) {
                throw new RuntimeException('Ihr Benutzerkonto ist deaktiviert. Bitte kontaktieren Sie den Administrator.');
            }

            // Google-ID hinterlegen falls noch nicht gesetzt
            if (empty($benutzer['google_id'])) {
                $db->execute("UPDATE benutzer SET google_id = ? WHERE id = ? AND (google_id IS NULL OR google_id = '')", [$googleId, $benutzer['id']]);
            }
            // Adresse des Google-Kontos merken (kann sich bei Google ändern)
            $db->execute("UPDATE benutzer SET google_email = ? WHERE id = ? AND google_id = ?", [$email, $benutzer['id'], $googleId]);

            $userId = (int)$benutzer['id'];
            $rolle = $benutzer['rolle'];
            $benutzername = $benutzer['benutzername'];

        } else {
            if (!$emailBestaetigt) {
                throw new RuntimeException('Google hat diese E-Mail-Adresse nicht bestätigt.');
            }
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
}
