<?php
// whatsapp.php – WhatsApp/Telegram: freie Nachricht, nächste Termine teilen, Einladungen (QR-Code, Aushang), zuletzt geteilt
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
if (!WhatsApp::darfTeilen()) {
    Session::setFlashMessage('danger', WhatsApp::dienste() ? 'Keine Berechtigung' : 'WhatsApp und Telegram sind in den Einstellungen ausgeschaltet.');
    header('Location: index.php');
    exit;
}

$mitWa = WhatsApp::aktiv();
$mitTg = Telegram::bereit();
$einladung = $mitWa ? WhatsApp::einladungslink() : null;
$tgEinladung = Telegram::aktiv() ? Telegram::einladungslink() : null;
$einladungen = WhatsApp::homepageEinladungen();
$vereinsname = WhatsApp::vereinsname();
$logo = ($l = Homepage::wert('hp_logo')) && Homepage::datei($l) ? 'uploads/' . implode('/', array_map('rawurlencode', explode('/', $l))) : 'assets/logo.png';

// ------------------------------------------------------------------ Aushang zum Ausdrucken
if (($_GET['druck'] ?? '') === 'aushang') {
    if (!$einladungen) { Session::setFlashMessage('danger', 'Bitte zuerst in den Einstellungen einen Einladungslink (WhatsApp oder Telegram) eintragen.'); header('Location: whatsapp.php'); exit; }
    $a5 = ($_GET['format'] ?? '') === 'a5';
    // Ein QR-Code je Dienst (WhatsApp-Community und/oder Telegram)
    $codes = array_map(fn($e) => [
        'name' => $e['dienst'] === 'telegram' ? '✈️ Telegram' : '📲 WhatsApp-Community',
        'link' => $e['link'],
        'qr' => QrCode::svg($e['link'], 'QR-Code: ' . ($e['dienst'] === 'telegram' ? 'Telegram' : 'WhatsApp-Community') . ' ' . $vereinsname),
    ], $einladungen);
    $blatt = function () use ($codes, $vereinsname, $logo) { ?>
        <section class="aushang">
            <img src="<?php echo htmlspecialchars($logo); ?>" alt="" class="logo">
            <div class="verein"><?php echo htmlspecialchars($vereinsname); ?></div>
            <h1><?php echo htmlspecialchars(WhatsApp::aushangTitel()); ?></h1>
            <p class="text"><?php echo nl2br(htmlspecialchars(WhatsApp::aushangText())); ?></p>
            <div class="codes<?php echo count($codes) > 1 ? ' zwei' : ''; ?>">
                <?php foreach ($codes as $c): ?>
                <div class="code">
                    <div class="qr"><?php echo $c['qr']; // selbst erzeugtes SVG, Text darin maskiert ?></div>
                    <p class="wa"><?php echo htmlspecialchars($c['name']); ?></p>
                    <p class="link"><?php echo htmlspecialchars($c['link']); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php };
    ?><!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><title>Aushang – <?php echo htmlspecialchars($vereinsname); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1f2d3a; background: #e9ecef; }
.blatt { width: 210mm; height: 297mm; margin: 10mm auto; background: #fff; display: flex; flex-direction: column; }
.aushang { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 18mm; }
.a5 .aushang { padding: 8mm 18mm; border-bottom: 1px dashed #aaa; }
.a5 .aushang:last-child { border-bottom: 0; }
.logo { max-height: 32mm; max-width: 60mm; object-fit: contain; margin-bottom: 4mm; }
.a5 .logo { max-height: 18mm; margin-bottom: 2mm; }
.verein { font-size: 15pt; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: #555; }
h1 { font-size: 34pt; margin: 6mm 0 4mm; line-height: 1.1; }
.a5 h1 { font-size: 22pt; margin: 3mm 0 2mm; }
.text { font-size: 15pt; max-width: 150mm; margin: 0 0 8mm; line-height: 1.4; }
.a5 .text { font-size: 11pt; margin-bottom: 4mm; }
.qr svg { width: 95mm; height: 95mm; display: block; }
.a5 .qr svg { width: 55mm; height: 55mm; }
.wa { font-size: 16pt; font-weight: 600; color: #128c4a; margin: 5mm 0 1mm; }
.a5 .wa { font-size: 12pt; margin-top: 2mm; }
.link { font-size: 10pt; color: #666; word-break: break-all; margin: 0; }
.codes { display: flex; gap: 12mm; justify-content: center; }
.code { display: flex; flex-direction: column; align-items: center; max-width: 95mm; }
.zwei .qr svg { width: 72mm; height: 72mm; }
.a5 .zwei .qr svg { width: 45mm; height: 45mm; }
.knoepfe { text-align: center; margin: 10mm 0 0; }
.knoepfe a, .knoepfe button { font: inherit; padding: 8px 16px; margin: 0 4px; border-radius: 6px; border: 1px solid #4471A3; background: #4471A3; color: #fff; text-decoration: none; cursor: pointer; }
.knoepfe a.zweit { background: #fff; color: #4471A3; }
@media print { body { background: #fff; } .blatt { margin: 0; } .knoepfe { display: none; } }
</style></head>
<body>
<div class="knoepfe">
    <button type="button" onclick="window.print()">🖨️ Drucken</button>
    <a class="zweit" href="whatsapp.php?druck=aushang<?php echo $a5 ? '' : '&amp;format=a5'; ?>"><?php echo $a5 ? 'Ganze Seite (A4)' : '2 × A5 zum Ausschneiden'; ?></a>
    <a class="zweit" href="whatsapp.php">Zurück</a>
</div>
<div class="blatt<?php echo $a5 ? ' a5' : ''; ?>"><?php $blatt(); if ($a5) $blatt(); ?></div>
</body></html>
<?php
    exit;
}

// ------------------------------------------------------------------ Daten
$db = Database::getInstance();
$f = Formation::getFilterCondition(Session::getFormationId(), 'a');
$termine = $db->fetchAll("SELECT 'ausrueckung' AS quelle, a.id, a.titel, a.typ, a.start_datum, a.status, a.homepage FROM ausrueckungen a
        WHERE a.start_datum >= ? AND a.start_datum < ?" . ($f['condition'] ? ' AND ' . $f['condition'] : '') . "
    UNION ALL
    SELECT 'kalender', k.id, k.titel, k.typ, k.start_datum, NULL, k.homepage FROM kalender_termine k
        WHERE k.start_datum >= ? AND k.start_datum < ? AND k.typ NOT IN ('Geburtstag', 'Feiertag')
    ORDER BY start_datum LIMIT 40",
    array_merge([date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+45 days'))], $f['params'], [date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+45 days'))]));
$geteiltJe = [];
if ($termine) {
    foreach ($db->fetchAll("SELECT quelle, quelle_id, MAX(geteilt_am) AS zuletzt, COUNT(*) AS n FROM whatsapp_geteilt WHERE quelle IN ('ausrueckung', 'kalender') GROUP BY quelle, quelle_id") as $g) {
        $geteiltJe[$g['quelle'] . ':' . $g['quelle_id']] = $g;
    }
}
$zuletzt = WhatsApp::zuletzt(30);
$freiDaten = ['quelle' => 'frei', 'id' => 0, 'titel' => 'Freie Nachricht', 'texte' => ['frei' => WhatsApp::freierText()],
    'texte_tg' => $mitTg ? ['frei' => WhatsApp::freierText('telegram')] : null, 'ziel_tg' => $mitTg ? Telegram::standardziel() : '',
    'gruppe' => WhatsApp::standardgruppe(), 'geteilt' => []];
$hpSeite = WhatsApp::homepageEinladungsseite();

include 'includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h2 mb-0"><i class="bi <?php echo WhatsApp::dienstIcon(); ?> text-success"></i> <?php echo htmlspecialchars(WhatsApp::dienstName()); ?></h1>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-success" id="waFrei"><i class="bi bi-pencil-square"></i> Freie Nachricht</button>
        <?php if (Session::getRole() === 'admin'): ?><a href="einstellungen.php#whatsapp" class="btn btn-outline-secondary"><i class="bi bi-gear"></i> Einstellungen</a><?php endif; ?>
    </div>
</div>

<p class="text-muted small">
    <?php if ($mitWa): ?>WhatsApp: Syncopa erstellt die Nachricht, du sendest sie – an die Community, eine Gruppe oder einzelne Kontakte (WhatsApp erlaubt kein automatisches Senden in Communities).<?php endif; ?>
    <?php if ($mitTg): ?>Telegram: der Bot sendet die Nachricht direkt in den gewählten Kanal bzw. die Gruppe<?php echo Telegram::autoErinnerung() ? ', Erinnerungen gehen automatisch' : ''; ?>.<?php endif; ?>
</p>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-calendar-event me-2"></i>Nächste Termine (45 Tage)</div>
            <?php if ($termine): ?>
            <ul class="list-group list-group-flush">
                <?php foreach ($termine as $t): $g = $geteiltJe[$t['quelle'] . ':' . $t['id']] ?? null; ?>
                <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <strong><?php echo htmlspecialchars($t['titel']); ?></strong>
                        <?php if ($t['status'] === 'abgesagt'): ?><span class="badge bg-danger ms-1">abgesagt</span><?php endif; ?>
                        <?php if ($t['homepage']): ?><span class="badge bg-light text-muted border ms-1" title="Steht auf der Homepage – der Link kommt in die Nachricht">Homepage</span><?php endif; ?>
                        <div class="small text-muted">
                            <?php echo htmlspecialchars(format_date_german($t['start_datum'], 'EEE, d. MMMM') . ', ' . date('H:i', strtotime($t['start_datum'])) . ' Uhr · ' . $t['typ']); ?>
                            · <?php echo $g ? '<span class="text-success"><i class="bi bi-check2"></i> geteilt ' . htmlspecialchars(date('d.m. H:i', strtotime($g['zuletzt']))) . ((int)$g['n'] > 1 ? ' (' . (int)$g['n'] . '×)' : '') . '</span>' : 'noch nicht geteilt'; ?>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-success" data-whatsapp-quelle="<?php echo htmlspecialchars($t['quelle']); ?>" data-whatsapp-id="<?php echo (int)$t['id']; ?>"><i class="bi <?php echo WhatsApp::dienstIcon(); ?>"></i> Teilen</button>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <div class="card-body text-muted small">In den nächsten 45 Tagen gibt es keine Termine.</div>
            <?php endif; ?>
        </div>

        <div class="card mt-4">
            <div class="card-header"><i class="bi bi-clock-history me-2"></i>Zuletzt geteilt</div>
            <?php if ($zuletzt): ?>
            <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Wann</th><th>Was</th><th>Von</th></tr></thead>
                <tbody>
                <?php foreach ($zuletzt as $z): ?>
                <tr>
                    <td class="text-nowrap small"><?php echo date('d.m.Y H:i', strtotime($z['geteilt_am'])); ?></td>
                    <td>
                        <details><summary><?php echo htmlspecialchars($z['quelle'] === 'frei' ? 'Freie Nachricht' : (WhatsApp::ANLAESSE[$z['anlass']] ?? 'Nachricht') . ': ' . ($z['termin_titel'] ?? 'gelöschter Termin')); ?><?php if (!empty($z['gruppe'])): ?> <span class="text-muted small">→ <?php echo htmlspecialchars($z['gruppe']); ?></span><?php endif; ?>
                            <span class="badge <?php echo ($z['dienst'] ?? '') === 'telegram' ? 'bg-primary' : 'bg-success'; ?> ms-1"><?php echo ($z['dienst'] ?? '') === 'telegram' ? 'Telegram' : 'WhatsApp'; ?></span></summary>
                            <div class="small text-muted mt-1" style="white-space:pre-wrap"><?php echo htmlspecialchars((string)$z['text']); ?></div></details>
                    </td>
                    <td class="small"><?php echo htmlspecialchars((string)$z['benutzername']); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php else: ?>
            <div class="card-body text-muted small">Noch nichts geteilt.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <?php if ($mitWa): ?>
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-people me-2"></i>Einladung zur Community</div>
            <div class="card-body">
                <?php if ($einladung): ?>
                <p class="small text-muted">Fans und Interessierte treten über diesen Link oder QR-Code der Community bei und landen in der Ankündigungsgruppe.</p>
                <div class="text-center mb-3"><div class="d-inline-block border rounded p-2 bg-white" style="width:220px"><?php echo QrCode::svg($einladung, 'QR-Code zur WhatsApp-Community'); ?></div></div>
                <div class="input-group input-group-sm mb-3">
                    <input type="text" class="form-control" id="waLink" readonly value="<?php echo htmlspecialchars($einladung); ?>">
                    <button type="button" class="btn btn-outline-secondary" id="waLinkKopieren"><i class="bi bi-clipboard"></i> Kopieren</button>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($hpSeite): ?><a href="<?php echo htmlspecialchars($hpSeite); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-globe"></i> Seite auf der Homepage</a><?php endif; ?>
                </div>
                <?php else: ?>
                <p class="mb-2">Noch kein Einladungslink eingetragen.</p>
                <p class="small text-muted mb-0">In WhatsApp: Community öffnen → Community-Info → <em>Per Link einladen</em> → Link kopieren.
                    Dann <?php echo Session::getRole() === 'admin' ? '<a href="einstellungen.php#whatsapp">in den Einstellungen</a>' : 'in den Einstellungen (Administrator)'; ?> eintragen.
                    Danach gibt es hier einen QR-Code und einen Aushang zum Ausdrucken<?php echo Homepage::aktiv() ? ', und die Homepage zeigt „Infos per WhatsApp“' : ''; ?>.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (Telegram::aktiv()): ?>
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-telegram text-primary me-2"></i>Einladung zu Telegram</div>
            <div class="card-body">
                <?php if ($tgEinladung): ?>
                <p class="small text-muted">Wer Telegram nutzt, tritt über diesen Link oder QR-Code bei und bekommt alle Nachrichten des Bots.</p>
                <div class="text-center mb-3"><div class="d-inline-block border rounded p-2 bg-white" style="width:220px"><?php echo QrCode::svg($tgEinladung, 'QR-Code zu Telegram'); ?></div></div>
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" id="tgLink" readonly value="<?php echo htmlspecialchars($tgEinladung); ?>">
                    <button type="button" class="btn btn-outline-secondary" data-link-kopieren="tgLink"><i class="bi bi-clipboard"></i> Kopieren</button>
                </div>
                <?php else: ?>
                <p class="small text-muted mb-0">Noch kein Einladungslink eingetragen (Einstellungen → Telegram). Öffentlicher Kanal: <code>https://t.me/kanalname</code>.</p>
                <?php endif; ?>
                <?php if (!$mitTg): ?><div class="alert alert-permanent alert-warning small py-2 mt-3 mb-0">Telegram ist eingeschaltet, aber noch nicht fertig eingerichtet (Bot-Token und mindestens ein Kanal bzw. eine Gruppe).</div><?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($einladungen): ?>
        <div class="card">
            <div class="card-header"><i class="bi bi-printer me-2"></i>Aushang zum Ausdrucken</div>
            <div class="card-body">
                <p class="small text-muted">Mit <?php echo count($einladungen) > 1 ? 'beiden QR-Codes (WhatsApp und Telegram)' : 'QR-Code'; ?> – für Proberaum, Feste, Flyer.</p>
                <a href="whatsapp.php?druck=aushang" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-printer"></i> Aushang A4</a>
                <a href="whatsapp.php?druck=aushang&amp;format=a5" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-scissors"></i> 2 × A5</a>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<?php include 'includes/whatsapp_teilen.php'; ?>
<script>
document.getElementById('waFrei').addEventListener('click', function () {
    whatsappTeilen(<?php echo json_encode($freiDaten, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>);
});
document.addEventListener('whatsapp:geteilt', function () { setTimeout(function () { location.reload(); }, 1200); });
document.querySelectorAll('#waLinkKopieren, [data-link-kopieren]').forEach(function (k) { k.addEventListener('click', function () {
    var f = document.getElementById(k.dataset.linkKopieren || 'waLink'); f.select();
    (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(f.value) : Promise.resolve(document.execCommand('copy'))).then(function () { showToast('Link kopiert.', 'success'); });
}); });
</script>
