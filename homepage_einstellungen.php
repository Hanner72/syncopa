<?php
// homepage_einstellungen.php – Modul „Homepage“: einschalten, Starter im Hauptordner, Texte & Kontakt, Design (Logo, Farben)
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('homepage', 'lesen');
$darfSchreiben = Session::checkPermission('homepage', 'schreiben');
$istAdmin = Session::isAdmin();

// Starter-Dateien zum Herunterladen (wenn Syncopa den Hauptordner nicht beschreiben darf)
if (isset($_GET['starter']) && $istAdmin) {
    $datei = $_GET['starter'] === 'htaccess' ? '.htaccess' : 'index.php';
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . ($datei === '.htaccess' ? 'htaccess.txt' : 'index.php') . '"');
    echo $datei === '.htaccess' ? HomepageStarter::htaccessInhalt() : HomepageStarter::indexInhalt();
    exit;
}

$tab = in_array($_GET['tab'] ?? '', ['allgemein', 'texte', 'design'], true) ? $_GET['tab'] : 'allgemein';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';
    try {
        if (in_array($aktion, ['modul', 'starter', 'aufbau'], true) && !$istAdmin) throw new RuntimeException('Das darf nur ein Administrator.');
        if (!in_array($aktion, ['modul', 'starter', 'aufbau'], true) && !$darfSchreiben) throw new RuntimeException('Keine Berechtigung zum Ändern der Homepage.');
        switch ($aktion) {
            case 'modul':
                $an = !empty($_POST['an']);
                Homepage::speichern(['modul_homepage' => $an ? '1' : '0']);
                if ($an && HomepageStarter::zustand()['status'] === 'fehlt') {
                    try { HomepageStarter::anlegen(); } catch (\Throwable $e) { /* Hinweis erscheint auf der Seite */ }
                }
                Session::setFlashMessage('success', $an ? 'Die Homepage ist eingeschaltet.' : 'Die Homepage ist ausgeschaltet – Besucher werden zur Verwaltung weitergeleitet.');
                break;
            case 'aufbau':
                // Wo liegt die Homepage? Ordner am Server und Adressen (nur bei eigenem Ordner bzw. eigener Domain nötig)
                $ordner = HomepageStarter::ordnerPruefen((string)($_POST['hp_ordner'] ?? ''));
                $werte = ['hp_ordner' => $ordner];
                foreach (['hp_url' => 'Adresse der Homepage', 'hp_syncopa_url' => 'Adresse von Syncopa'] as $k => $name) {
                    $v = trim((string)($_POST[$k] ?? ''));
                    if ($v !== '' && !preg_match('#^https?://[^\s"<>]+$#i', $v)) throw new RuntimeException("$name bitte vollständig angeben, z. B. https://www.verein.at/");
                    $werte[$k] = $v;
                }
                if ($ordner !== '' && $werte['hp_syncopa_url'] === '') $werte['hp_syncopa_url'] = HomepageStarter::syncopaUrl();
                Homepage::speichern($werte);
                Session::setFlashMessage('success', 'Gespeichert. ' . ($ordner !== '' ? 'Bitte jetzt die Startdateien im Ordner der Homepage anlegen.' : ''));
                break;
            case 'starter':
                $sicherung = HomepageStarter::anlegen(!empty($_POST['sichern']));
                Session::setFlashMessage('success', 'Die Startdateien der Homepage sind angelegt.' . ($sicherung ? ' Die bisherigen liegen in ' . basename($sicherung) . '.' : ''));
                break;
            case 'texte':
                $werte = [];
                foreach (['hp_name_oben', 'hp_name', 'hp_kurzname', 'hp_leitspruch', 'hp_unterzeile', 'hp_gruendung', 'hp_adresse', 'hp_email',
                          'hp_telefon', 'hp_galerien_text', 'hp_chronik_text', 'hp_app_url', 'hp_partner_name'] as $k) {
                    $werte[$k] = (string)($_POST[$k] ?? '');
                }
                if ($werte['hp_gruendung'] !== '' && !preg_match('/^\d{4}$/', $werte['hp_gruendung'])) throw new RuntimeException('Gründungsjahr bitte vierstellig, z. B. 1896.');
                if ($werte['hp_email'] !== '' && !filter_var($werte['hp_email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Die E-Mail-Adresse ist ungültig.');
                foreach (['hp_facebook', 'hp_instagram'] as $k) {
                    $v = trim((string)($_POST[$k] ?? ''));
                    if ($v !== '' && !preg_match('#^https://#i', $v)) throw new RuntimeException('Links zu Facebook/Instagram bitte mit https:// angeben.');
                    $werte[$k] = $v;
                }
                // Radio: Zeilen „Name|https://…“ – nur https-Adressen
                $radio = [];
                foreach (explode("\n", (string)($_POST['hp_radio'] ?? '')) as $zeile) {
                    [$n, $u] = array_map('trim', explode('|', $zeile, 2) + [1 => '']);
                    if ($n === '' && $u === '') continue;
                    if (!preg_match('#^https://#i', $u)) throw new RuntimeException("Radio „{$n}“: bitte die Adresse des Players mit https:// angeben.");
                    $radio[] = "$n|$u";
                }
                $werte['hp_radio'] = implode("\n", $radio);
                $menue = [];
                foreach (explode("\n", (string)($_POST['hp_menue_verein'] ?? '')) as $zeile) {
                    [$t, $p] = array_map('trim', explode('|', $zeile, 2) + [1 => '']);
                    if ($t === '' && $p === '') continue;
                    if ($t === '' || $p === '' || preg_match('#^(javascript|data|vbscript):#i', $p)) throw new RuntimeException("Menüpunkt „{$zeile}“: bitte als „Titel|Pfad“ angeben.");
                    $menue[] = "$t|$p";
                }
                $werte['hp_menue_verein'] = implode("\n", $menue);
                Homepage::speichern($werte);
                Session::setFlashMessage('success', 'Texte und Kontakt gespeichert.');
                break;
            case 'farben':
                $haupt = Farben::normal((string)($_POST['hp_farbe_haupt'] ?? ''));
                $akzent = Farben::normal((string)($_POST['hp_farbe_akzent'] ?? ''));
                if (!$haupt || !$akzent) throw new RuntimeException('Bitte gültige Farben wählen.');
                // Feinabstimmung: nur Stufen speichern, die von der berechneten Palette abweichen
                $berechnet = Farben::palette($haupt, $akzent);
                $eigene = [];
                foreach ((array)($_POST['stufe'] ?? []) as $k => $v) {
                    $hex = Farben::normal((string)$v);
                    if ($hex && isset($berechnet[$k]) && $hex !== $berechnet[$k]) $eigene[$k] = $hex;
                }
                if (!empty($_POST['feinabstimmung_zuruecksetzen'])) $eigene = [];
                Homepage::speichern(['hp_farbe_haupt' => $haupt, 'hp_farbe_akzent' => $akzent, 'hp_farben' => $eigene ? json_encode($eigene) : '']);
                Session::setFlashMessage('success', 'Farben gespeichert.');
                break;
            case 'logo':
            case 'partner_logo':
                if (empty($_FILES['datei']['tmp_name']) || $_FILES['datei']['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Bitte eine Bilddatei auswählen.');
                if ($_FILES['datei']['size'] > 8 * 1024 * 1024) throw new RuntimeException('Das Bild ist zu groß (höchstens 8 MB).');
                $schluessel = $aktion === 'logo' ? 'hp_logo' : 'hp_partner_logo';
                $neu = Homepage::logoSpeichern($_FILES['datei']['tmp_name'], $aktion === 'logo' ? 'logo' : 'partner');
                Homepage::dateiLoeschen(Homepage::wert($schluessel));
                Homepage::speichern([$schluessel => $neu]);
                $text = $aktion === 'logo' ? 'Logo gespeichert.' : 'Partner-Logo gespeichert.';
                if ($aktion === 'logo' && !empty($_POST['farben_uebernehmen']) && ($vorschlag = Farben::ausLogo(UPLOAD_DIR . '/' . $neu))) {
                    Homepage::speichern(['hp_farbe_haupt' => $vorschlag[0], 'hp_farbe_akzent' => $vorschlag[1] ?? $vorschlag[0], 'hp_farben' => '']);
                    $text .= ' Die Farben wurden aus dem Logo übernommen.';
                }
                Session::setFlashMessage('success', $text);
                break;
            case 'logo_entfernen':
            case 'partner_entfernen':
                $schluessel = $aktion === 'logo_entfernen' ? 'hp_logo' : 'hp_partner_logo';
                Homepage::dateiLoeschen(Homepage::wert($schluessel));
                Homepage::speichern([$schluessel => '']);
                Session::setFlashMessage('success', 'Bild entfernt.');
                break;
        }
    } catch (RuntimeException $e) {
        Session::setFlashMessage('danger', $e->getMessage());
    }
    header('Location: homepage_einstellungen.php?tab=' . urlencode((string)($_POST['tab'] ?? $tab)));
    exit;
}

if ($istAdmin) HomepageStarter::erneuernFallsNoetig();
$starter = HomepageStarter::zustand();
$aktiv = Homepage::aktiv();
$w = fn(string $k) => htmlspecialchars(Homepage::wert($k), ENT_QUOTES);
$roh = fn(string $k) => (string)(Database::getInstance()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = ?", [$k])['wert'] ?? '');
[$nameOben, $nameGross] = Homepage::namensteile();
$logo = Homepage::wert('hp_logo');
$logoPfad = Homepage::datei($logo);
$vorschlaege = $logoPfad ? Farben::ausLogo($logoPfad) : [];
$farben = Homepage::farben();
$haupt = Farben::normal(Homepage::wert('hp_farbe_haupt')) ?? '#4471a3';
$akzent = Farben::normal(Homepage::wert('hp_farbe_akzent')) ?? '#c0392b';
$eigeneStufen = json_decode(Homepage::wert('hp_farben'), true) ?: [];
$stufenNamen = [
    'haupt-950' => 'Hauptfarbe sehr dunkel (Fußzeile)', 'haupt-900' => 'Hauptfarbe dunkel', 'haupt-800' => 'Überschriften', 'haupt-700' => 'Links',
    'haupt-600' => 'Hauptfarbe', 'haupt-300' => 'Hauptfarbe hell', 'haupt-50' => 'Hauptfarbe sehr hell',
    'akzent' => 'Akzent (Knöpfe, Linien)', 'akzent-dunkel' => 'Akzent dunkel', 'akzent-50' => 'Akzent sehr hell',
    'papier' => 'Seitenhintergrund', 'ton' => 'Abschnitte getönt', 'tinte' => 'Schrift', 'gedaempft' => 'Schrift gedämpft', 'linie' => 'Linien',
];
$kontrastText = Farben::kontrast('#ffffff', $farben['akzent']);
$kontrastLink = Farben::kontrast($farben['papier'], $farben['haupt-700']);
$homepageUrl = Homepage::ansehenUrl();

include 'includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h2 mb-0"><i class="bi bi-globe"></i> Homepage</h1>
    <?php if ($aktiv && ($starter['status'] === 'ok' || Homepage::wert('hp_url') !== '')): ?>
    <a href="<?php echo htmlspecialchars($homepageUrl); ?>" target="_blank" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up-right"></i> Homepage ansehen</a>
    <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-3">
    <?php foreach (['allgemein' => 'Allgemein', 'texte' => 'Texte & Kontakt', 'design' => 'Design'] as $t => $n): ?>
    <li class="nav-item"><a class="nav-link <?php echo $tab === $t ? 'active' : ''; ?>" href="?tab=<?php echo $t; ?>"><?php echo $n; ?></a></li>
    <?php endforeach; ?>
</ul>

<?php if ($tab === 'allgemein'): ?>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Modul</h5></div>
            <div class="card-body">
                <p>Die Homepage ist <strong class="<?php echo $aktiv ? 'text-success' : 'text-muted'; ?>"><?php echo $aktiv ? 'eingeschaltet' : 'ausgeschaltet'; ?></strong>.</p>
                <p class="small text-muted">Ausgeschaltet werden Besucher der Homepage direkt zur Verwaltung (Syncopa) weitergeleitet, und das Menü „Homepage“ ist nur für Administratoren sichtbar.</p>
                <?php if ($istAdmin): ?>
                <form method="POST">
                    <input type="hidden" name="aktion" value="modul"><input type="hidden" name="tab" value="allgemein">
                    <input type="hidden" name="an" value="<?php echo $aktiv ? '' : '1'; ?>">
                    <button class="btn <?php echo $aktiv ? 'btn-outline-secondary' : 'btn-success'; ?>"><i class="bi bi-power"></i> <?php echo $aktiv ? 'Ausschalten' : 'Einschalten'; ?></button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Startdateien im Hauptordner</h5></div>
            <div class="card-body">
                <p class="small text-muted mb-2">
                    <?php if (HomepageStarter::imUnterordner()): ?>
                    Die Homepage erscheint im Ordner über Syncopa (<code><?php echo htmlspecialchars($starter['ordner']); ?></code>),
                    Syncopa bleibt im Unterordner <code>/<?php echo htmlspecialchars(HomepageStarter::appOrdner()); ?></code>.
                    <?php else: ?>
                    Die Homepage erscheint im Ordner <code><?php echo htmlspecialchars($starter['ordner']); ?></code>,
                    Syncopa bleibt unter <code><?php echo htmlspecialchars(HomepageStarter::syncopaUrl()); ?></code>.
                    <?php endif; ?>
                    Dafür liegen dort zwei kleine Dateien (<code>index.php</code>, <code>.htaccess</code>); der Programmcode kommt mit jedem Syncopa-Update mit.
                </p>
                <?php
                $statusText = ['ok' => ['success', 'Vorhanden und aktuell.'], 'veraltet' => ['warning', 'Vorhanden, aber veraltet.'],
                               'fehlt' => ['secondary', 'Noch nicht angelegt.'], 'fremd' => ['warning', 'Dort liegt bereits eine andere Startseite: ' . implode(', ', $starter['fremd']) . '.']][$starter['status']];
                ?>
                <p class="mb-2"><span class="badge bg-<?php echo $statusText[0]; ?>"><?php echo htmlspecialchars($statusText[1]); ?></span></p>
                <?php if ($istAdmin && $starter['status'] !== 'ok'): ?>
                    <?php if ($starter['beschreibbar']): ?>
                    <form method="POST" <?php if ($starter['status'] === 'fremd'): ?>onsubmit="return confirm('Die vorhandene Startseite wird in einen Ordner „_alt_…“ verschoben (nicht gelöscht) und durch die Homepage ersetzt. Fortfahren?');"<?php endif; ?>>
                        <input type="hidden" name="aktion" value="starter"><input type="hidden" name="tab" value="allgemein">
                        <?php if ($starter['status'] === 'fremd'): ?><input type="hidden" name="sichern" value="1"><?php endif; ?>
                        <button class="btn btn-primary btn-sm"><i class="bi bi-file-earmark-plus"></i>
                            <?php echo $starter['status'] === 'fremd' ? 'Bisherige sichern und Homepage-Startdateien anlegen' : 'Startdateien anlegen'; ?></button>
                    </form>
                    <?php else: ?>
                    <div class="alert alert-warning alert-permanent small mb-2">Syncopa darf den Hauptordner nicht beschreiben. Bitte die beiden Dateien herunterladen und dort hochladen
                        (<code>htaccess.txt</code> als <code>.htaccess</code>).</div>
                    <a class="btn btn-outline-secondary btn-sm" href="?starter=index"><i class="bi bi-download"></i> index.php</a>
                    <a class="btn btn-outline-secondary btn-sm" href="?starter=htaccess"><i class="bi bi-download"></i> .htaccess</a>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($istAdmin): $eigenerOrdner = Homepage::wert('hp_ordner') !== ''; ?>
                <details class="mt-3 small" <?php echo $eigenerOrdner || Homepage::wert('hp_url') !== '' ? 'open' : ''; ?>>
                    <summary>Homepage auf eigener Domain bzw. in einem anderen Ordner</summary>
                    <form method="POST" class="mt-2">
                        <input type="hidden" name="aktion" value="aufbau"><input type="hidden" name="tab" value="allgemein">
                        <p class="text-muted mb-2">Z. B. Homepage unter <em>www.verein.at</em> und Syncopa unter <em>app.verein.at</em> – jeweils mit eigenem Ordner am Server.
                            Leer lassen, wenn die Homepage im Ordner über Syncopa liegt.</p>
                        <label class="form-label mb-1" for="hp_ordner">Ordner der Homepage am Server</label>
                        <input class="form-control form-control-sm mb-2" id="hp_ordner" name="hp_ordner" value="<?php echo $w('hp_ordner'); ?>" placeholder="z. B. /home/verein/domains/verein.at/public_html">
                        <label class="form-label mb-1" for="hp_url">Adresse der Homepage</label>
                        <input class="form-control form-control-sm mb-2" id="hp_url" name="hp_url" value="<?php echo $w('hp_url'); ?>" placeholder="z. B. https://www.verein.at/">
                        <label class="form-label mb-1" for="hp_syncopa_url">Adresse von Syncopa</label>
                        <input class="form-control form-control-sm mb-2" id="hp_syncopa_url" name="hp_syncopa_url" value="<?php echo $w('hp_syncopa_url'); ?>" placeholder="<?php echo htmlspecialchars(HomepageStarter::syncopaUrl()); ?>">
                        <div class="form-text mb-2">Syncopa-Ordner am Server: <code><?php echo htmlspecialchars(HomepageStarter::syncopaOrdner()); ?></code></div>
                        <button class="btn btn-outline-primary btn-sm"><i class="bi bi-check-lg"></i> Speichern</button>
                    </form>
                </details>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Termine auf der Homepage</h5></div>
            <div class="card-body small">
                Termine kommen direkt aus Syncopa: Bei jeder <a href="ausrueckungen.php">Ausrückung</a> und jedem Kalender-Termin gibt es das Häkchen
                <strong><i class="bi bi-globe"></i> Auf der Homepage zeigen</strong> (neue Konzerte, Feste, Ausrückungen und Wertungen haben es von selbst; Proben nicht).
                Notizen erscheinen nie auf der Homepage, abgesagte Termine werden als „abgesagt“ gezeigt.
                Derzeit sind <strong><?php echo HomepageTermine::anzahl(); ?></strong> Termine für die Homepage freigegeben.
            </div>
        </div>
    </div>
    <?php if ($istAdmin): ?>
    <div class="col-12">
        <div class="card"><div class="card-body d-flex flex-wrap align-items-center gap-2 small">
            <span class="me-auto">Gibt es schon eine Homepage (PHP mit SQLite, z. B. die bisherige Vereinsseite)? Inhalte, Bilder und Termine lassen sich übernehmen.</span>
            <a href="homepage_import.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-box-arrow-in-down"></i> Bisherige Homepage übernehmen</a>
        </div></div>
    </div>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'texte'): ?>
<form method="POST">
    <input type="hidden" name="aktion" value="texte"><input type="hidden" name="tab" value="texte">
    <fieldset <?php echo $darfSchreiben ? '' : 'disabled'; ?>>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100"><div class="card-header"><h5 class="mb-0">Name & Überschrift</h5></div><div class="card-body">
                <div class="row g-2">
                    <div class="col-6"><label class="form-label">Kleine Zeile</label><input class="form-control" name="hp_name_oben" value="<?php echo htmlspecialchars($roh('hp_name_oben')); ?>" placeholder="<?php echo htmlspecialchars($nameOben); ?>"></div>
                    <div class="col-6"><label class="form-label">Großer Name</label><input class="form-control" name="hp_name" value="<?php echo htmlspecialchars($roh('hp_name')); ?>" placeholder="<?php echo htmlspecialchars($nameGross); ?>"></div>
                    <div class="col-6"><label class="form-label">Kurzname (App)</label><input class="form-control" name="hp_kurzname" value="<?php echo htmlspecialchars($roh('hp_kurzname')); ?>" placeholder="<?php echo htmlspecialchars(Homepage::kurzname()); ?>"></div>
                    <div class="col-6"><label class="form-label">Gründungsjahr</label><input class="form-control" name="hp_gruendung" value="<?php echo htmlspecialchars($roh('hp_gruendung')); ?>" placeholder="<?php echo htmlspecialchars((string)Homepage::gruendung()); ?>"></div>
                    <div class="col-12"><label class="form-label">Zeile über der Überschrift</label><input class="form-control" name="hp_unterzeile" value="<?php echo htmlspecialchars($roh('hp_unterzeile')); ?>" placeholder="<?php echo htmlspecialchars(Homepage::unterzeile()); ?>"></div>
                    <div class="col-12"><label class="form-label">Leitspruch</label><input class="form-control" name="hp_leitspruch" value="<?php echo $w('hp_leitspruch'); ?>" placeholder="z. B. Blasmusik aus Leidenschaft"></div>
                </div>
                <div class="form-text">Leer = aus den Vereinsdaten (Einstellungen → Verein) abgeleitet, wie als grauer Text angezeigt.</div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100"><div class="card-header"><h5 class="mb-0">Kontakt & Links</h5></div><div class="card-body">
                <div class="mb-2"><label class="form-label">Adresse (Fußzeile)</label><textarea class="form-control" name="hp_adresse" rows="3" placeholder="<?php echo htmlspecialchars(Homepage::adresse()); ?>"><?php echo htmlspecialchars($roh('hp_adresse')); ?></textarea></div>
                <div class="row g-2">
                    <div class="col-6"><label class="form-label">E-Mail</label><input type="email" class="form-control" name="hp_email" value="<?php echo $w('hp_email'); ?>"></div>
                    <div class="col-6"><label class="form-label">Telefon</label><input class="form-control" name="hp_telefon" value="<?php echo $w('hp_telefon'); ?>"></div>
                    <div class="col-6"><label class="form-label">Facebook</label><input class="form-control" name="hp_facebook" value="<?php echo $w('hp_facebook'); ?>" placeholder="https://facebook.com/…"></div>
                    <div class="col-6"><label class="form-label">Instagram</label><input class="form-control" name="hp_instagram" value="<?php echo $w('hp_instagram'); ?>" placeholder="https://instagram.com/…"></div>
                    <div class="col-12"><label class="form-label">Link „Verwaltung“</label><input class="form-control" name="hp_app_url" value="<?php echo $w('hp_app_url'); ?>">
                        <div class="form-text">Standard <code>app/</code> (der Ordner von Syncopa). Mit eigener Subdomain z. B. <code>https://app.verein.at/</code>.</div></div>
                    <div class="col-12"><label class="form-label">Name des Partner-Logos (Fußzeile)</label><input class="form-control" name="hp_partner_name" value="<?php echo $w('hp_partner_name'); ?>" placeholder="z. B. Blasmusikverband"></div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100"><div class="card-header"><h5 class="mb-0">Seitentexte</h5></div><div class="card-body">
                <div class="mb-2"><label class="form-label">Bildergalerien – Einleitung</label><input class="form-control" name="hp_galerien_text" value="<?php echo $w('hp_galerien_text'); ?>"></div>
                <div class="mb-2"><label class="form-label">Chronik – Einleitung</label><input class="form-control" name="hp_chronik_text" value="<?php echo $w('hp_chronik_text'); ?>" placeholder="z. B. Von der Gründung bis heute."></div>
                <div><label class="form-label">Zusätzliche Menüpunkte unter „Verein“</label>
                    <textarea class="form-control font-monospace small" name="hp_menue_verein" rows="3" placeholder="Anno Dazumal|galerie/anno-dazumal"><?php echo $w('hp_menue_verein'); ?></textarea>
                    <div class="form-text">Je Zeile <code>Titel|Pfad</code> – Pfad auf der Homepage (z. B. <code>galerie/anno-dazumal</code>) oder eine https-Adresse.</div></div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100"><div class="card-header"><h5 class="mb-0">Blasmusik-Radio (Startseite)</h5></div><div class="card-body">
                <textarea class="form-control font-monospace small" name="hp_radio" rows="4" placeholder="Name|https://player-adresse"><?php echo $w('hp_radio'); ?></textarea>
                <div class="form-text">Je Zeile ein Sender: <code>Name|https://…</code> (Adresse des Web-Players). Leer = kein Radio auf der Startseite.</div>
            </div></div>
        </div>
    </div>
    <div class="d-flex justify-content-end mt-3 page-actions-sticky"><button class="btn btn-primary"><i class="bi bi-save"></i> Speichern</button></div>
    </fieldset>
</form>

<?php else: /* Design */ ?>
<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3"><div class="card-header"><h5 class="mb-0">Vereinslogo</h5></div><div class="card-body">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="border rounded p-2 bg-white" style="width:96px;height:96px;display:flex;align-items:center;justify-content:center">
                    <?php if ($logoPfad): ?><img src="uploads/<?php echo htmlspecialchars($logo); ?>?v=<?php echo filemtime($logoPfad); ?>" alt="" style="max-width:100%;max-height:100%"><?php else: ?><span class="text-muted small">kein Logo</span><?php endif; ?>
                </div>
                <?php if ($logoPfad && $darfSchreiben): ?>
                <form method="POST" onsubmit="return confirm('Logo entfernen?');"><input type="hidden" name="aktion" value="logo_entfernen"><input type="hidden" name="tab" value="design">
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Entfernen</button></form>
                <?php endif; ?>
            </div>
            <?php if ($darfSchreiben): ?>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="aktion" value="logo"><input type="hidden" name="tab" value="design">
                <input type="file" class="form-control form-control-sm mb-2" name="datei" accept="image/png,image/jpeg,image/webp,image/gif" required>
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="farben_uebernehmen" value="1" id="farbenUebernehmen" <?php echo $logoPfad ? '' : 'checked'; ?>>
                    <label class="form-check-label small" for="farbenUebernehmen">Farben aus dem Logo übernehmen</label></div>
                <button class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> Logo hochladen</button>
                <div class="form-text">PNG mit durchsichtigem Hintergrund ist am schönsten. Ein weißer bzw. durchsichtiger Rand wird automatisch weggeschnitten.</div>
            </form>
            <?php endif; ?>
        </div></div>

        <div class="card"><div class="card-header"><h5 class="mb-0">Partner-Logo (Fußzeile)</h5></div><div class="card-body">
            <?php $partner = Homepage::wert('hp_partner_logo'); $partnerPfad = Homepage::datei($partner); ?>
            <?php if ($partnerPfad): ?><img src="uploads/<?php echo htmlspecialchars($partner); ?>" alt="" style="max-height:56px" class="mb-2 d-block"><?php endif; ?>
            <?php if ($darfSchreiben): ?>
            <form method="POST" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap">
                <input type="hidden" name="aktion" value="partner_logo"><input type="hidden" name="tab" value="design">
                <input type="file" class="form-control form-control-sm" style="max-width:260px" name="datei" accept="image/png,image/jpeg,image/webp,image/gif" required>
                <button class="btn btn-outline-primary btn-sm"><i class="bi bi-upload"></i> Hochladen</button>
            </form>
            <?php if ($partnerPfad): ?><form method="POST" class="mt-2"><input type="hidden" name="aktion" value="partner_entfernen"><input type="hidden" name="tab" value="design"><button class="btn btn-link btn-sm text-danger p-0">Entfernen</button></form><?php endif; ?>
            <?php endif; ?>
            <div class="form-text">z. B. das Logo des Landesverbands. Name dazu unter „Texte & Kontakt“.</div>
        </div></div>
    </div>

    <div class="col-lg-7">
        <form method="POST" id="farbForm">
            <input type="hidden" name="aktion" value="farben"><input type="hidden" name="tab" value="design">
            <fieldset <?php echo $darfSchreiben ? '' : 'disabled'; ?>>
            <div class="card mb-3"><div class="card-header"><h5 class="mb-0">Farben</h5></div><div class="card-body">
                <?php if ($vorschlaege): ?>
                <div class="mb-3">
                    <div class="small text-muted mb-1">Vorschläge aus dem Logo – anklicken für <strong>Haupt-</strong> (1. Klick) bzw. <strong>Akzentfarbe</strong> (mit gedrückter Umschalttaste):</div>
                    <div class="d-flex gap-2 flex-wrap">
                        <?php foreach ($vorschlaege as $v): ?>
                        <button type="button" class="hp-vorschlag" data-farbe="<?php echo $v; ?>" style="background:<?php echo $v; ?>" title="<?php echo $v; ?>"></button>
                        <?php endforeach; ?>
                        <?php if (count($vorschlaege) >= 2): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="ausLogo" data-haupt="<?php echo $vorschlaege[0]; ?>" data-akzent="<?php echo $vorschlaege[1]; ?>"><i class="bi bi-magic"></i> Aus Logo vorschlagen</button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php elseif (!$logoPfad): ?>
                <p class="small text-muted">Mit einem Logo schlägt Syncopa passende Farben vor.</p>
                <?php endif; ?>
                <div class="row g-2 align-items-end">
                    <div class="col-6"><label class="form-label">Hauptfarbe</label>
                        <div class="input-group"><input type="color" class="form-control form-control-color" id="haupt" name="hp_farbe_haupt" value="<?php echo $haupt; ?>"><input class="form-control font-monospace" id="hauptText" value="<?php echo $haupt; ?>" maxlength="7"></div></div>
                    <div class="col-6"><label class="form-label">Akzentfarbe</label>
                        <div class="input-group"><input type="color" class="form-control form-control-color" id="akzent" name="hp_farbe_akzent" value="<?php echo $akzent; ?>"><input class="form-control font-monospace" id="akzentText" value="<?php echo $akzent; ?>" maxlength="7"></div></div>
                </div>
                <div class="small mt-2" id="kontrastHinweis"></div>

                <details class="mt-3" <?php echo $eigeneStufen ? 'open' : ''; ?>>
                    <summary class="small">Feinabstimmung (alle Farbstufen)</summary>
                    <div class="row g-2 mt-1">
                        <?php foreach ($stufenNamen as $k => $n): ?>
                        <div class="col-sm-6 d-flex align-items-center gap-2">
                            <input type="color" class="form-control form-control-color hp-stufe" name="stufe[<?php echo $k; ?>]" data-stufe="<?php echo $k; ?>"
                                   value="<?php echo $farben[$k]; ?>" data-eigen="<?php echo isset($eigeneStufen[$k]) ? 1 : 0; ?>">
                            <span class="small"><?php echo htmlspecialchars($n); ?><?php if (isset($eigeneStufen[$k])): ?> <span class="badge bg-warning text-dark">angepasst</span><?php endif; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($eigeneStufen): ?>
                    <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="feinabstimmung_zuruecksetzen" value="1" id="fzr">
                        <label class="form-check-label small" for="fzr">Angepasste Stufen zurücksetzen (wieder aus Haupt- und Akzentfarbe berechnen)</label></div>
                    <?php endif; ?>
                </details>
            </div></div>

            <div class="card"><div class="card-header"><h5 class="mb-0">Vorschau</h5></div><div class="card-body p-0" id="hpVorschau">
                <div class="hpv-kopf">
                    <?php if ($logoPfad): ?><img src="uploads/<?php echo htmlspecialchars($logo); ?>" alt=""><?php endif; ?>
                    <span><small><?php echo htmlspecialchars($nameOben); ?></small><?php echo htmlspecialchars($nameGross); ?></span>
                    <span class="hpv-menue">Start <b>Termine</b> Bilder</span>
                </div>
                <div class="hpv-held">
                    <div class="hpv-unter"><?php echo htmlspecialchars(Homepage::unterzeile()); ?></div>
                    <div class="hpv-titel"><?php echo htmlspecialchars($nameOben); ?> <em><?php echo htmlspecialchars($nameGross); ?></em></div>
                    <span class="hpv-knopf">Nächste Termine</span>
                </div>
                <div class="hpv-inhalt">
                    <div class="hpv-h2">Nächste Termine</div>
                    <div class="hpv-karte"><span class="hpv-datum"><b>24</b>Mai</span><span><b>Frühjahrskonzert</b><br><small>Samstag · 19:30 Uhr</small></span></div>
                    <a class="hpv-link">Alle Termine →</a>
                </div>
                <div class="hpv-fuss">© <?php echo date('Y'); ?> <?php echo htmlspecialchars(Homepage::vereinsname()); ?></div>
            </div></div>
            <div class="d-flex justify-content-end mt-3 page-actions-sticky"><button class="btn btn-primary"><i class="bi bi-save"></i> Farben speichern</button></div>
            </fieldset>
        </form>
    </div>
</div>
<style>
    .hp-vorschlag { width: 38px; height: 38px; border-radius: 8px; border: 2px solid var(--bs-border-color); cursor: pointer; }
    #hpVorschau { overflow: hidden; border-radius: 0 0 var(--bs-border-radius) var(--bs-border-radius); font-family: system-ui, sans-serif; }
    .hpv-kopf { display: flex; align-items: center; gap: 10px; padding: 10px 14px; background: #fff; border-bottom: 1px solid var(--hpv-linie); }
    .hpv-kopf img { width: 34px; height: 34px; object-fit: contain; }
    .hpv-kopf span { font-weight: 700; color: var(--hpv-800); text-transform: uppercase; line-height: 1; }
    .hpv-kopf small { display: block; font-size: 9px; color: var(--hpv-gedaempft); letter-spacing: .08em; }
    .hpv-menue { margin-left: auto; font-size: 12px; text-transform: none !important; font-weight: 500 !important; color: var(--hpv-tinte) !important; }
    .hpv-menue b { color: var(--hpv-akzent); }
    .hpv-held { padding: 26px 16px; background: linear-gradient(180deg, var(--hpv-700), var(--hpv-950)); color: #fff; }
    .hpv-unter { font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: var(--hpv-300); }
    .hpv-titel { font-size: 26px; font-weight: 800; text-transform: uppercase; line-height: 1.05; margin: 4px 0 12px; }
    .hpv-titel em { font-style: normal; color: var(--hpv-300); }
    .hpv-knopf { display: inline-block; background: var(--hpv-akzent); color: #fff; padding: 6px 14px; border-radius: 6px; font-size: 13px; font-weight: 600; }
    .hpv-inhalt { background: var(--hpv-papier); padding: 14px 16px; color: var(--hpv-tinte); }
    .hpv-h2 { font-weight: 800; text-transform: uppercase; color: var(--hpv-800); margin-bottom: 8px; }
    .hpv-karte { display: flex; gap: 10px; align-items: center; background: #fff; border: 1px solid var(--hpv-linie); border-radius: 8px; padding: 8px; font-size: 13px; }
    .hpv-karte small { color: var(--hpv-gedaempft); }
    .hpv-datum { display: flex; flex-direction: column; align-items: center; width: 42px; border-radius: 6px; overflow: hidden; border: 1px solid var(--hpv-linie); font-size: 10px; text-transform: uppercase; }
    .hpv-datum b { display: block; width: 100%; text-align: center; background: var(--hpv-akzent); color: #fff; font-size: 16px; }
    .hpv-link { display: inline-block; margin-top: 8px; color: var(--hpv-700); font-weight: 600; font-size: 13px; }
    .hpv-fuss { background: var(--hpv-950); color: rgba(255,255,255,.7); padding: 10px 16px; font-size: 12px; border-top: 4px solid var(--hpv-akzent); }
</style>
<script>
// Vorschau und Feinabstimmung rechnen die Palette wie classes/Farben.php::palette()
(function () {
    const hex2rgb = h => [1, 3, 5].map(i => parseInt(h.substr(i, 2), 16));
    const rgb2hsl = (r, g, b) => { r /= 255; g /= 255; b /= 255; const mx = Math.max(r, g, b), mn = Math.min(r, g, b); let h = 0, s = 0; const l = (mx + mn) / 2;
        if (mx !== mn) { const d = mx - mn; s = l > .5 ? d / (2 - mx - mn) : d / (mx + mn);
            h = mx === r ? (g - b) / d + (g < b ? 6 : 0) : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; h *= 60; } return [h, s, l]; };
    const hsl2hex = (h, s, l) => { h = (h % 360) / 360; let r, g, b; if (s === 0) { r = g = b = l; } else {
        const q = l < .5 ? l * (1 + s) : l + s - l * s, p = 2 * l - q;
        const k = t => { if (t < 0) t += 1; if (t > 1) t -= 1; if (t < 1 / 6) return p + (q - p) * 6 * t; if (t < .5) return q; if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6; return p; };
        r = k(h + 1 / 3); g = k(h); b = k(h - 1 / 3); }
        return '#' + [r, g, b].map(x => Math.round(x * 255).toString(16).padStart(2, '0')).join(''); };
    function palette(haupt, akzent) {
        const [h, s] = rgb2hsl(...hex2rgb(haupt)); const [ah, as, al] = rgb2hsl(...hex2rgb(akzent));
        const st = (l, f = 1) => hsl2hex(h, Math.min(1, s * f), l);
        return { 'haupt-950': st(.085, .92), 'haupt-900': st(.128, .94), 'haupt-800': st(.183, .95), 'haupt-700': st(.25, .98), 'haupt-600': haupt,
            'haupt-300': st(.63, .95), 'haupt-50': st(.93, .9), 'akzent': akzent, 'akzent-dunkel': hsl2hex(ah, as, Math.max(0, al * .8)),
            'akzent-50': hsl2hex(ah, Math.min(1, as * .9), .95), 'papier': hsl2hex(h, .15, .955), 'ton': hsl2hex(h, .22, .915),
            'tinte': hsl2hex(h, .26, .105), 'gedaempft': hsl2hex(h, .07, .37), 'linie': hsl2hex(h, .20, .866) };
    }
    const lum = hex => hex2rgb(hex).map(c => { c /= 255; return c <= .03928 ? c / 12.92 : Math.pow((c + .055) / 1.055, 2.4); }).reduce((a, c, i) => a + c * [.2126, .7152, .0722][i], 0);
    const kontrast = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };

    const haupt = document.getElementById('haupt'), akzent = document.getElementById('akzent');
    if (!haupt) return;
    const hauptText = document.getElementById('hauptText'), akzentText = document.getElementById('akzentText');
    const stufen = [...document.querySelectorAll('.hp-stufe')];
    stufen.forEach(f => f.addEventListener('input', () => { f.dataset.eigen = '1'; zeichnen(false); }));

    function zeichnen(stufenNeu) {
        const p = palette(haupt.value, akzent.value);
        stufen.forEach(f => { if (stufenNeu && f.dataset.eigen !== '1') f.value = p[f.dataset.stufe]; else if (f.dataset.eigen === '1') p[f.dataset.stufe] = f.value; else f.value = p[f.dataset.stufe]; });
        const v = document.getElementById('hpVorschau');
        Object.entries(p).forEach(([k, wert]) => v.style.setProperty('--hpv-' + k.replace('haupt-', ''), wert));
        const kt = kontrast('#ffffff', p.akzent), kl = kontrast(p.papier, p['haupt-700']);
        const h = document.getElementById('kontrastHinweis');
        const teile = [];
        if (kt < 3) teile.push('<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> Weiße Schrift auf der Akzentfarbe ist schlecht lesbar (Kontrast ' + kt.toFixed(1) + ') – Akzentfarbe dunkler wählen.</span>');
        if (kl < 4.5) teile.push('<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> Links sind auf dem Hintergrund schwer lesbar (Kontrast ' + kl.toFixed(1) + ') – Hauptfarbe dunkler wählen.</span>');
        h.innerHTML = teile.length ? teile.join('<br>') : '<span class="text-success"><i class="bi bi-check-circle"></i> Gut lesbar (Kontrast Knöpfe ' + kt.toFixed(1) + ', Links ' + kl.toFixed(1) + ').</span>';
        hauptText.value = haupt.value; akzentText.value = akzent.value;
    }
    const setzen = (feld, wert) => { if (/^#[0-9a-f]{6}$/i.test(wert)) { feld.value = wert.toLowerCase(); zeichnen(true); } };
    haupt.addEventListener('input', () => zeichnen(true));
    akzent.addEventListener('input', () => zeichnen(true));
    hauptText.addEventListener('change', () => setzen(haupt, hauptText.value.trim()));
    akzentText.addEventListener('change', () => setzen(akzent, akzentText.value.trim()));
    document.querySelectorAll('.hp-vorschlag').forEach(b => b.addEventListener('click', e => setzen(e.shiftKey ? akzent : haupt, b.dataset.farbe)));
    const ausLogo = document.getElementById('ausLogo');
    if (ausLogo) ausLogo.addEventListener('click', () => { stufen.forEach(f => f.dataset.eigen = '0'); haupt.value = ausLogo.dataset.haupt; akzent.value = ausLogo.dataset.akzent; zeichnen(true); });
    zeichnen(false);
})();
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
