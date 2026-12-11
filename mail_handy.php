<?php
// mail_handy.php – Postfach aufs Handy bringen: QR-Code mit kurzlebigem Link zu handy.php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();

$id = (int)($_GET['id'] ?? 0);
try {
    // Eigene Postfächer bzw. (als Admin) Funktions-Postfächer; sonst ein über die Rolle freigegebenes (nur Hinweis)
    try {
        $konto = MailKonto::zumBearbeiten($id);
    } catch (RuntimeException $e) {
        $konto = MailKonto::laden($id);
    }
} catch (RuntimeException $e) {
    Session::setFlashMessage('danger', $e->getMessage());
    header('Location: konto.php');
    exit;
}
$erlaubt = MailHandy::erlaubt($konto);
$linksMoeglich = MailFreigabe::linksMoeglich();
$zurueck = $konto['benutzer_id'] === null ? 'mail_konten.php' : 'konto.php#postfaecher';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $erlaubt) {
    $aktion = $_POST['aktion'] ?? '';
    try {
        if ($aktion === 'erstellen' || $aktion === 'hier') {
            if (!$linksMoeglich) throw new RuntimeException('Syncopa ist von außen nicht erreichbar – das Handy könnte den Link nicht öffnen.');
            $token = MailHandy::linkErstellen($konto, !empty($_POST['mit_passwort']));
            if ($aktion === 'hier') {
                header('Location: handy.php?t=' . $token);
                exit;
            }
            $_SESSION['mail_handy'][$id] = $token;
        } elseif ($aktion === 'beenden') {
            MailHandy::ungueltigMachen($id);
            unset($_SESSION['mail_handy'][$id]);
            Session::setFlashMessage('success', 'Der Link ist beendet.');
        }
    } catch (RuntimeException $e) {
        Session::setFlashMessage('danger', $e->getMessage());
    }
    header('Location: mail_handy.php?id=' . $id);
    exit;
}

// Gültiger Link aus dieser Sitzung?
$link = null;
$token = $_SESSION['mail_handy'][$id] ?? null;
if ($token) {
    $l = Database::getInstance()->fetchOne("SELECT gueltig_bis, abrufe FROM mail_handy_links WHERE token = ? AND gueltig_bis > NOW()", [$token]);
    if ($l && (int)$l['abrufe'] < MailHandy::MAX_ABRUFE) {
        $link = ['url' => MailHandy::link($token), 'bis' => $l['gueltig_bis'], 'abrufe' => (int)$l['abrufe']];
    } else {
        unset($_SESSION['mail_handy'][$id]);
    }
}
$amHandy = (bool)preg_match('/iPhone|iPad|iPod|Android|Mobile/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <h1 class="h2 mb-0"><i class="bi bi-phone"></i> Postfach aufs Handy</h1>
    <a href="<?php echo htmlspecialchars($zurueck); ?>" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Zurück</a>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-envelope-at"></i> <?php echo htmlspecialchars($konto['bezeichnung']); ?></h5></div>
            <div class="card-body">
                <p class="text-muted"><?php echo htmlspecialchars($konto['email']); ?></p>

                <?php if (!$erlaubt): ?>
                <div class="alert alert-warning alert-permanent mb-0">
                    Das ist ein Funktions-Postfach. Aufs Handy bringen kann es nur ein Administrator – damit das Passwort nicht weitergegeben wird.
                </div>
                <?php elseif (!$linksMoeglich): ?>
                <div class="alert alert-warning alert-permanent mb-0">
                    Syncopa ist derzeit von außen nicht erreichbar (Adresse „<?php echo htmlspecialchars(MailFreigabe::basisAdresse()); ?>“) – das Handy könnte den Link nicht öffnen.
                    <?php if (Session::isAdmin()): ?>Die öffentliche Adresse trägst du unter <a href="mail_konten.php">Funktions-Postfächer</a> ein.<?php else: ?>Bitte einen Administrator, die öffentliche Adresse einzutragen.<?php endif; ?>
                </div>
                <?php elseif ($link): ?>
                <div class="text-center">
                    <div id="qrcode" class="d-inline-block p-3 bg-white rounded border mb-3" data-link="<?php echo htmlspecialchars($link['url']); ?>"></div>
                    <p class="fw-semibold mb-1">Mit der Kamera des Handys scannen</p>
                    <p class="small text-muted">
                        Gültig bis <?php echo date('H:i', strtotime($link['bis'])); ?> Uhr
                        · <?php echo $link['abrufe']; ?> von <?php echo MailHandy::MAX_ABRUFE; ?> Aufrufen genutzt
                    </p>
                    <div class="input-group input-group-sm mb-3">
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($link['url']); ?>" readonly id="handyLink">
                        <button type="button" class="btn btn-outline-secondary" id="linkKopieren" title="Link kopieren (z. B. um ihn sich selbst zu schicken)"><i class="bi bi-clipboard"></i></button>
                    </div>
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="aktion" value="beenden">
                        <button class="btn btn-outline-danger btn-sm"><i class="bi bi-x-circle"></i> Link beenden</button>
                    </form>
                </div>
                <?php else: ?>
                <form method="POST">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="mit_passwort" id="mitPasswort" value="1" checked>
                        <label class="form-check-label" for="mitPasswort">
                            Passwort mitliefern <span class="text-muted small">– sonst muss es am Handy eingetippt werden</span>
                        </label>
                    </div>
                    <button class="btn btn-primary btn-lg" name="aktion" value="erstellen"><i class="bi bi-qr-code"></i> QR-Code erstellen</button>
                    <?php if ($amHandy): ?>
                    <button class="btn btn-success btn-lg mt-2" name="aktion" value="hier"><i class="bi bi-phone"></i> Auf diesem Handy einrichten</button>
                    <?php endif; ?>
                </form>
                <p class="small text-muted mt-3 mb-0">
                    Der Link ist <?php echo MailHandy::MINUTEN; ?> Minuten gültig und kann höchstens <?php echo MailHandy::MAX_ABRUFE; ?>-mal geöffnet werden.
                    Wer ihn hat, sieht die Zugangsdaten – also nicht weitergeben.
                </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-question-circle"></i> So geht's</h5></div>
            <div class="card-body">
                <ol class="mb-3">
                    <li class="mb-2"><strong>QR-Code erstellen</strong> und am Handy die <strong>Kamera</strong> darauf richten.</li>
                    <li class="mb-2">Den angezeigten <strong>Link antippen</strong>.</li>
                    <li class="mb-2">
                        <i class="bi bi-apple"></i> <strong>iPhone / iPad:</strong> „Profil laden“ → <em>Zulassen</em> → in den <em>Einstellungen</em> oben
                        „Profil geladen“ → <em>Installieren</em>. Fertig – die Mails sind in der App <strong>Mail</strong>.
                    </li>
                    <li>
                        <i class="bi bi-android2"></i> <strong>Android:</strong> Die Seite führt Schritt für Schritt durch die Einrichtung in der
                        <strong>Gmail-App</strong> (oder Samsung E-Mail). Jeder Wert hat einen Knopf zum Kopieren.
                    </li>
                </ol>
                <p class="small text-muted mb-0">
                    Die Mails bleiben am Server – sie sind am Handy und in Syncopa gleichzeitig zu sehen. Gesendete Mails vom Handy
                    landen im Ordner „Gesendet“ des Handys.
                </p>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<?php if ($link): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function () {
    const feld = document.getElementById('qrcode');
    if (window.QRCode) {
        new QRCode(feld, { text: feld.dataset.link, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M });
    } else {
        feld.textContent = 'QR-Code konnte nicht geladen werden – bitte den Link unten verwenden.';
    }
    document.getElementById('linkKopieren').addEventListener('click', () => {
        const f = document.getElementById('handyLink');
        (navigator.clipboard ? navigator.clipboard.writeText(f.value) : Promise.reject()).catch(() => { f.select(); document.execCommand('copy'); })
            .finally(() => window.showToast && showToast('Link kopiert', 'success'));
    });
    // Nach Ablauf neu laden, damit kein abgelaufener Code stehen bleibt
    setTimeout(() => location.reload(), Math.max(10000, new Date(<?php echo json_encode(date('c', strtotime($link['bis']))); ?>) - new Date() + 2000));
})();
</script>
<?php endif; ?>
