<?php
require_once 'config.php';
require_once 'includes.php';
Session::start();

if (Session::isLoggedIn()) { header('Location: index.php'); exit; }

$error = '';
$benutzername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $benutzername = $_POST['benutzername'] ?? '';
    $passwort = $_POST['passwort'] ?? '';
    
    $sperre = ($benutzername && $passwort) ? Sicherheit::anmeldungGesperrt($benutzername) : 0;
    if ($sperre > 0) {
        // Zu viele Fehlversuche: nicht einmal prüfen, damit Raten nichts bringt
        $error = 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in ' . $sperre . ' ' . ($sperre === 1 ? 'Minute' : 'Minuten') . ' erneut versuchen.';
    } elseif ($benutzername && $passwort) {
        $db = Database::getInstance();
        // Anmelden mit Benutzername oder E-Mail-Adresse
        $user = $db->fetchOne("SELECT * FROM benutzer WHERE benutzername = ? AND aktiv = 1", [$benutzername])
            ?: $db->fetchOne("SELECT * FROM benutzer WHERE email = ? AND email <> '' AND aktiv = 1", [trim($benutzername)]);
        
        if ($user && password_verify($passwort, $user['passwort_hash'])) {
            Sicherheit::anmeldungProtokollieren($benutzername, true);
            Sicherheit::sitzungErneuern(); // neue Sitzungskennung – eine vorher untergeschobene wird wertlos
            // Alle Rollen des Benutzers laden
            $userRollen = $db->fetchAll(
                "SELECT r.id, r.name, r.ist_admin
                 FROM benutzer_rollen br
                 JOIN rollen r ON br.rolle_id = r.id
                 WHERE br.benutzer_id = ? AND r.aktiv = 1",
                [$user['id']]
            );
            $rollenIds = array_column($userRollen, 'id');
            $istAdmin  = !empty(array_filter($userRollen, fn($r) => $r['ist_admin']));

            Session::set('user_id',   $user['id']);
            Session::set('username',  $user['benutzername']);
            Session::set('rolle',     $user['rolle']);      // primäre Rolle (Rückwärtskompatibilität)
            Session::set('rollen_ids', $rollenIds);
            Session::set('ist_admin',  $istAdmin);

            // Formation automatisch setzen wenn User genau einer angehört
            if (!$istAdmin) {
                try {
                    $userFormationen = $db->fetchAll(
                        "SELECT mf.formation_id
                         FROM mitglied_formationen mf
                         JOIN formationen f ON mf.formation_id = f.id
                         WHERE f.aktiv = 1
                           AND mf.mitglied_id IN (
                               SELECT id FROM mitglieder WHERE benutzer_id = ?
                               UNION
                               SELECT mitglied_id FROM benutzer WHERE id = ? AND mitglied_id IS NOT NULL
                           )",
                        [$user['id'], $user['id']]
                    );
                    if (count($userFormationen) === 1) {
                        Session::set('active_formation_id', (int)$userFormationen[0]['formation_id']);
                    }
                } catch (\Throwable $e) {
                    // Formation-Tabellen noch nicht migriert → ignorieren
                }
            }

            $db->execute("UPDATE benutzer SET letzter_login = NOW() WHERE id = ?", [$user['id']]);
            Protokoll::ereignis('login', 'Anmeldung', (int)$user['id'], $user['benutzername'] ?? $benutzername);
            header('Location: ' . Session::zielNachLogin()); exit;
        } else {
            Sicherheit::anmeldungProtokollieren($benutzername, false);
            Protokoll::ereignis('login_fehlgeschlagen', 'Anmeldung fehlgeschlagen (Benutzername „' . mb_substr(trim($benutzername), 0, 60) . '“)', null, mb_substr(trim($benutzername), 0, 100));
            $error = 'Ungültige Anmeldedaten';
        }
    } else { $error = 'Bitte alle Felder ausfüllen'; }
}
?>
<?php $seitenTitel = 'Login'; include 'includes/login_kopf.php'; ?>
    <div class="card">
        <div class="card-header">
            <img src="assets/logo_full.png" alt="Syncopa" class="logo">
            
            <p class="sub">Musikvereinsverwaltung</p>
        </div>
        <div class="card-body">
            <?php $flash = Session::getFlashMessage(); if ($flash): // z. B. Fehler beim Google-Login ?>
            <div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'danger'; ?>"><i class="bi bi-info-circle me-1"></i><?php echo $flash['message']; ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-1"></i><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="mb-2">
                    <label>Benutzername oder E-Mail</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" name="benutzername" required autofocus value="<?php echo htmlspecialchars($benutzername); ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label>Passwort</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" name="passwort" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-1"></i>Anmelden</button>
                
                <?php if (defined('GOOGLE_OAUTH_ENABLED') && GOOGLE_OAUTH_ENABLED): ?>
                <div class="divider">oder</div>
                <a href="login_google.php" class="btn btn-google">
                    <svg width="12" height="12" viewBox="0 0 24 24" style="vertical-align:-1px;margin-right:4px">
                        <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                        <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                        <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                        <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                    </svg>Google
                </a>
                <?php endif; ?>
            </form>
            <?php if (PasswortVergessen::aktiv()): ?>
            <div class="link-klein"><a href="passwort_vergessen.php">Passwort vergessen?</a></div>
            <?php endif; ?>
            <?php if (Registrierung::aktiv()): ?>
            <div class="link-klein">Noch kein Konto? <a href="registrieren.php">Registrieren</a></div>
            <?php endif; ?>
        </div>
    </div>
    
<?php include 'includes/login_fuss.php'; ?>
