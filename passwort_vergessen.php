<?php
// passwort_vergessen.php
// Passwort vergessen: Link anfordern; mit dem Link aus der E-Mail (?t=…) ein neues Passwort festlegen.
// Öffentlich (ohne Anmeldung); Ablauf und Schutz siehe classes/PasswortVergessen.php.
require_once 'config.php';
require_once 'includes.php';
Session::start();

if (Session::isLoggedIn()) { header('Location: index.php'); exit; }

$fehler  = '';
$erfolg  = '';
$token   = (string)($_POST['t'] ?? $_GET['t'] ?? '');
$konto   = null;
$eingabe = '';
$gesendet = 'Wenn es zu dieser Angabe ein Konto mit E-Mail-Adresse gibt, haben wir dir einen Link geschickt. Er gilt '
    . PasswortVergessen::GUELTIG_MINUTEN . ' Minuten. Keine E-Mail bekommen? Schau auch im Spam-Ordner nach.';

if ($token !== '') {
    // Neues Passwort mit dem Link aus der E-Mail
    try {
        $konto = PasswortVergessen::konto($token);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Sicherheit::pruefzeichenGueltig()) {
                throw new RuntimeException('Das Formular ist abgelaufen. Bitte noch einmal absenden.');
            }
            $benutzername = PasswortVergessen::setzen($token, (string)($_POST['passwort'] ?? ''), (string)($_POST['passwort2'] ?? ''));
            $erfolg = 'Dein neues Passwort ist gespeichert. Du kannst dich jetzt mit dem Benutzernamen „' . $benutzername
                . '“ oder deiner E-Mail-Adresse anmelden.';
            $konto = null;
        }
    } catch (RuntimeException $e) {
        $fehler = $e->getMessage();
    }
} elseif (!PasswortVergessen::aktiv()) {
    $fehler = '„Passwort vergessen“ ist derzeit nicht möglich. Bitte wende dich an den Verein.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eingabe = trim((string)($_POST['eingabe'] ?? ''));
    if (!Sicherheit::pruefzeichenGueltig()) {
        $fehler = 'Das Formular ist abgelaufen. Bitte noch einmal absenden.';
    } elseif (($_POST['webseite'] ?? '') !== '') {
        $erfolg = $gesendet; // Formular-Roboter: nichts tun, aber nichts verraten
    } else {
        try {
            PasswortVergessen::anfragen($eingabe);
            $erfolg = $gesendet;
        } catch (RuntimeException $e) {
            $fehler = $e->getMessage();
        }
    }
}

$seitenTitel = 'Passwort vergessen';
include 'includes/login_kopf.php';
?>
    <div class="card">
        <div class="card-header">
            <img src="assets/logo_full.png" alt="Syncopa" class="logo">
            <p class="sub"><?php echo $konto ? 'Neues Passwort festlegen' : 'Passwort vergessen'; ?></p>
        </div>
        <div class="card-body">
            <?php if ($fehler): ?>
            <div class="alert alert-danger alert-permanent"><i class="bi bi-exclamation-circle me-1"></i><?php echo htmlspecialchars($fehler); ?></div>
            <?php endif; ?>
            <?php if ($erfolg): ?>
            <div class="alert alert-success alert-permanent"><i class="bi bi-envelope-check me-1"></i><?php echo htmlspecialchars($erfolg); ?></div>
            <a href="login.php" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-1"></i>Zur Anmeldung</a>

            <?php elseif ($konto): ?>
            <form method="POST" action="passwort_vergessen.php">
                <?php echo Sicherheit::feld(); ?>
                <input type="hidden" name="t" value="<?php echo htmlspecialchars($token); ?>">
                <p class="sub mb-2">Konto: <strong><?php echo htmlspecialchars($konto['benutzername']); ?></strong></p>
                <div class="mb-2">
                    <label for="passwort">Neues Passwort (mindestens <?php echo (int)Sicherheit::PASSWORT_MIN; ?> Zeichen)</label>
                    <input type="password" class="form-control" id="passwort" name="passwort" required minlength="<?php echo (int)Sicherheit::PASSWORT_MIN; ?>" autocomplete="new-password" autofocus>
                </div>
                <div class="mb-3">
                    <label for="passwort2">Passwort wiederholen</label>
                    <input type="password" class="form-control" id="passwort2" name="passwort2" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-key me-1"></i>Passwort speichern</button>
            </form>

            <?php elseif ($token === '' && PasswortVergessen::aktiv()): ?>
            <form method="POST" action="passwort_vergessen.php">
                <?php echo Sicherheit::feld(); ?>
                <div class="hp-feld" aria-hidden="true">
                    <label for="webseite">Webseite (bitte leer lassen)</label>
                    <input type="text" id="webseite" name="webseite" tabindex="-1" autocomplete="off">
                </div>
                <div class="mb-3">
                    <label for="eingabe">Benutzername oder E-Mail</label>
                    <input type="text" class="form-control" id="eingabe" name="eingabe" required maxlength="100" autocomplete="username" autofocus
                           value="<?php echo htmlspecialchars($eingabe); ?>">
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-envelope me-1"></i>Link zusenden</button>
            </form>
            <div class="link-klein">Du bekommst eine E-Mail mit einem Link, über den du ein neues Passwort festlegst.</div>
            <?php elseif ($token !== ''): ?>
            <a href="passwort_vergessen.php" class="btn btn-primary"><i class="bi bi-envelope me-1"></i>Neuen Link anfordern</a>
            <?php endif; ?>
            <div class="link-klein"><a href="login.php">Zurück zur Anmeldung</a></div>
        </div>
    </div>

<?php include 'includes/login_fuss.php'; ?>
