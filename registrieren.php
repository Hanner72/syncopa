<?php
// registrieren.php
// Selbst registrieren mit E-Mail und Passwort, Bestätigung über den Link aus der E-Mail (?t=…).
// Öffentlich (ohne Anmeldung); Ablauf und Schutz siehe classes/Registrierung.php.
require_once 'config.php';
require_once 'includes.php';
Session::start();

if (Session::isLoggedIn()) { header('Location: index.php'); exit; }

$fehler  = '';
$erfolg  = '';
$eingabe = ['vorname' => '', 'nachname' => '', 'email' => ''];

if (isset($_GET['t'])) {
    // Link aus der E-Mail
    try {
        $benutzername = Registrierung::bestaetigen((string)$_GET['t']);
        $erfolg = 'Deine E-Mail-Adresse ist bestätigt und dein Konto angelegt. Du kannst dich jetzt mit deiner E-Mail-Adresse'
            . ' oder dem Benutzernamen „' . $benutzername . '“ anmelden. Alles sehen kannst du, sobald ein Administrator dein Konto freigeschaltet hat.';
    } catch (RuntimeException $e) {
        $fehler = $e->getMessage();
    }
} elseif (!Registrierung::aktiv()) {
    $fehler = 'Die Registrierung ist derzeit nicht möglich. Bitte wende dich an den Verein.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($eingabe as $feld => $_) {
        $eingabe[$feld] = trim((string)($_POST[$feld] ?? ''));
    }
    $offenSeit = (int)($_SESSION['registrierung_formular'] ?? 0);
    if (!Sicherheit::pruefzeichenGueltig()) {
        $fehler = 'Das Formular ist abgelaufen. Bitte noch einmal absenden.';
    } elseif (($_POST['webseite'] ?? '') !== '' || !$offenSeit || time() - $offenSeit < Registrierung::MIN_SEKUNDEN) {
        // Verstecktes Feld ausgefüllt oder zu schnell: vermutlich ein Formular-Roboter – nichts tun, aber nichts verraten
        $erfolg = 'Fast geschafft! Wir haben dir eine E-Mail geschickt. Bitte klicke auf den Link darin, um die Registrierung abzuschließen.';
    } elseif (($_POST['passwort'] ?? '') !== ($_POST['passwort2'] ?? '')) {
        $fehler = 'Die beiden Passwörter stimmen nicht überein.';
    } else {
        try {
            Registrierung::anfragen($eingabe['vorname'], $eingabe['nachname'], $eingabe['email'], (string)($_POST['passwort'] ?? ''));
            $erfolg = 'Fast geschafft! Wir haben dir eine E-Mail geschickt. Bitte klicke auf den Link darin, um die Registrierung abzuschließen.'
                . ' Der Link gilt ' . Registrierung::GUELTIG_STUNDEN . ' Stunden. Keine E-Mail bekommen? Schau auch im Spam-Ordner nach.';
        } catch (RuntimeException $e) {
            $fehler = $e->getMessage();
        }
    }
}
if (!$erfolg && Registrierung::aktiv() && !isset($_GET['t'])) {
    $_SESSION['registrierung_formular'] = time();
}

$seitenTitel = 'Registrieren';
include 'includes/login_kopf.php';
?>
    <div class="card">
        <div class="card-header">
            <img src="assets/logo_full.png" alt="Syncopa" class="logo">
            <p class="sub">Registrieren</p>
        </div>
        <div class="card-body">
            <?php if ($fehler): ?>
            <div class="alert alert-danger alert-permanent"><i class="bi bi-exclamation-circle me-1"></i><?php echo htmlspecialchars($fehler); ?></div>
            <?php endif; ?>
            <?php if ($erfolg): ?>
            <div class="alert alert-success alert-permanent"><i class="bi bi-envelope-check me-1"></i><?php echo htmlspecialchars($erfolg); ?></div>
            <a href="login.php" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-1"></i>Zur Anmeldung</a>
            <?php elseif (Registrierung::aktiv() && !isset($_GET['t'])): ?>
            <form method="POST" autocomplete="on">
                <?php echo Sicherheit::feld(); ?>
                <div class="hp-feld" aria-hidden="true">
                    <label for="webseite">Webseite (bitte leer lassen)</label>
                    <input type="text" id="webseite" name="webseite" tabindex="-1" autocomplete="off">
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label for="vorname">Vorname</label>
                        <input type="text" class="form-control" id="vorname" name="vorname" required maxlength="60" autocomplete="given-name" autofocus
                               value="<?php echo htmlspecialchars($eingabe['vorname']); ?>">
                    </div>
                    <div class="col-6">
                        <label for="nachname">Nachname</label>
                        <input type="text" class="form-control" id="nachname" name="nachname" required maxlength="60" autocomplete="family-name"
                               value="<?php echo htmlspecialchars($eingabe['nachname']); ?>">
                    </div>
                </div>
                <div class="mb-2">
                    <label for="email">E-Mail</label>
                    <input type="email" class="form-control" id="email" name="email" required maxlength="100" autocomplete="email"
                           value="<?php echo htmlspecialchars($eingabe['email']); ?>">
                </div>
                <div class="mb-2">
                    <label for="passwort">Passwort (mindestens <?php echo (int)Sicherheit::PASSWORT_MIN; ?> Zeichen)</label>
                    <input type="password" class="form-control" id="passwort" name="passwort" required minlength="<?php echo (int)Sicherheit::PASSWORT_MIN; ?>" autocomplete="new-password">
                </div>
                <div class="mb-3">
                    <label for="passwort2">Passwort wiederholen</label>
                    <input type="password" class="form-control" id="passwort2" name="passwort2" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Registrieren</button>
            </form>
            <div class="link-klein">Du bekommst eine E-Mail mit einem Bestätigungslink. Danach schaltet ein Administrator dein Konto frei.</div>
            <?php endif; ?>
            <div class="link-klein">Schon ein Konto? <a href="login.php">Anmelden</a></div>
        </div>
    </div>

<?php include 'includes/login_fuss.php'; ?>
