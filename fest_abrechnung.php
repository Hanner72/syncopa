<?php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('fest', 'lesen');

$festId  = isset($_GET['fest_id']) ? (int)$_GET['fest_id'] : 0;
$festObj = new Fest();
$fest    = $festObj->getById($festId);

if (!$fest) {
    Session::setFlashMessage('danger', 'Fest nicht gefunden.');
    header('Location: feste.php'); exit;
}

$abrObj     = new FestAbrechnung();
$stationObj = new FestStation();
$stationen  = $stationObj->getByFest($festId);

// POST: Fest-Abrechnung ins Kassabuch übernehmen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'kassabuch' && Session::checkPermission('finanzen', 'schreiben')) {
    try {
        $r = Kassabuch::festUebernehmen($festId, (int)$_POST['konto_id'], (string)$_POST['datum']);
        Session::setFlashMessage('success', 'Ins Kassabuch übernommen: Einnahmen ' . Kassabuch::euro($r['einnahmen']) . ', Ausgaben ' . Kassabuch::euro($r['ausgaben']) . '.');
    } catch (RuntimeException $e) {
        Session::setFlashMessage('danger', $e->getMessage());
    }
    header('Location: fest_abrechnung.php?fest_id=' . $festId . '&tab=uebersicht');
    exit;
}

// POST: Kassa zählen – speichern / löschen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['kassa_speichern', 'kassa_loeschen'], true)) {
    $ziel = 'fest_abrechnung.php?fest_id=' . $festId . '&tab=kassa';
    if ($_POST['action'] === 'kassa_speichern' && Session::checkPermission('fest', 'schreiben')) {
        try {
            $neu = $abrObj->kassaZaehlungSpeichern($festId, (int)($_POST['station_id'] ?? 0) ?: null, (array)($_POST['anzahl'] ?? []),
                (string)($_POST['datum'] ?? ''), (string)($_POST['wechselgeld'] ?? ''), (string)($_POST['gezaehlt_von'] ?? ''), (string)($_POST['bemerkung'] ?? ''));
            Session::setFlashMessage('success', 'Kassazählung gespeichert.');
            $ziel .= '&zaehlung=' . $neu;
        } catch (RuntimeException $e) {
            Session::setFlashMessage('danger', $e->getMessage());
        }
    } elseif ($_POST['action'] === 'kassa_loeschen' && Session::checkPermission('fest', 'loeschen')) {
        $abrObj->kassaZaehlungLoeschen((int)($_POST['zaehlung_id'] ?? 0), $festId);
        Session::setFlashMessage('success', 'Kassazählung gelöscht.');
    }
    header('Location: ' . $ziel);
    exit;
}

// POST: Posten speichern / löschen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Session::checkPermission('fest', 'schreiben')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $data = [
            'fest_id'     => $festId,
            'typ'         => in_array($_POST['typ'], ['einnahme','ausgabe']) ? $_POST['typ'] : 'einnahme',
            'kategorie'   => trim($_POST['kategorie'] ?? ''),
            'bezeichnung' => trim($_POST['bezeichnung'] ?? ''),
            'betrag'      => str_replace(',', '.', $_POST['betrag'] ?? '0'),
            'station_id'  => $_POST['station_id'] ?: null,
            'notizen'     => trim($_POST['notizen'] ?? ''),
            'erstellt_von'=> Session::getUserId(),
        ];
        if ($data['bezeichnung'] && $data['betrag'] > 0) {
            $editId = (int)($_POST['edit_id'] ?? 0);
            if ($editId) $abrObj->update($editId, $data);
            else         $abrObj->create($data);
        }
    } elseif ($action === 'delete') {
        $delId = (int)($_POST['del_id'] ?? 0);
        if ($delId) $abrObj->delete($delId);
    }
    header('Location: fest_abrechnung.php?fest_id=' . $festId . '&tab=' . (($_POST['typ'] ?? '') === 'ausgabe' ? 'ausgaben' : 'einnahmen'));
    exit;
}

// Daten laden
$posten       = $abrObj->getByFest($festId);
$einkaeufe    = $abrObj->getEinkaeufe($festId);
$vertragsAusg = $abrObj->getVertragsAusgaben($festId);
$summary      = $abrObj->getSummary($festId);

$einnahmenPosten = array_values(array_filter($posten, fn($p) => $p['typ'] === 'einnahme'));
$ausgabenPosten  = array_values(array_filter($posten, fn($p) => $p['typ'] === 'ausgabe'));
$darfSchreiben   = Session::checkPermission('fest', 'schreiben');

// Einkäufe nach Lieferant gruppieren (ohne Lieferant zuletzt)
$nachLieferant = [];
foreach ($einkaeufe as $e) {
    $nachLieferant[trim((string)$e['lieferant'])][] = $e;
}

$katEin = FestAbrechnung::kategorienEinnahmen();
$katAus = FestAbrechnung::kategorienAusgaben();

$abrTabs = ['uebersicht' => 'Übersicht', 'einnahmen' => 'Einnahmen', 'ausgaben' => 'Ausgaben', 'kassa' => 'Kassa zählen'];
$abrTab  = isset($abrTabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'uebersicht';

$zaehlungen  = $abrTab === 'kassa' ? $abrObj->kassaZaehlungen($festId) : [];
$zaehlungAuf = $abrTab === 'kassa' && !empty($_GET['zaehlung']) ? $abrObj->kassaZaehlung((int)$_GET['zaehlung'], $festId) : null;
$darfLoeschen = Session::checkPermission('fest', 'loeschen');
$stueckName = fn($w) => $w >= 5 ? (int)$w . ' €-Schein' : ($w >= 1 ? (int)$w . ' €' : (int)round($w * 100) . ' Cent');

$ergebnisPositiv = $summary['ergebnis'] >= 0;
// Voraussichtlich, solange Einkäufe oder Honorare noch nicht bezahlt sind
$voraussichtlich = $summary['offen'] > 0 || $summary['einkauf_offen_anzahl'] > 0;
$euro = fn($b) => number_format((float)$b, 2, ',', '.') . ' €';

include 'includes/header.php';
?>

<?php include 'includes/fest_tabs.php'; ?>

<div class="page-header">
    <h1 class="page-title"><i class="bi bi-calculator"></i> Abrechnung</h1>
    <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
        <i class="bi bi-printer"></i> Drucken / PDF
    </button>
</div>

<ul class="nav abr-reiter mb-4 no-print">
    <li class="nav-item">
        <a class="nav-link <?php echo $abrTab === 'uebersicht' ? 'active' : ''; ?>" href="?fest_id=<?php echo $festId; ?>&tab=uebersicht">
            <i class="bi bi-speedometer2"></i> Übersicht
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $abrTab === 'einnahmen' ? 'active' : ''; ?>" href="?fest_id=<?php echo $festId; ?>&tab=einnahmen">
            <i class="bi bi-arrow-up-circle text-success"></i> Einnahmen
            <span class="badge bg-success-subtle text-success-emphasis ms-1"><?php echo $euro($summary['einnahmen']); ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $abrTab === 'ausgaben' ? 'active' : ''; ?>" href="?fest_id=<?php echo $festId; ?>&tab=ausgaben">
            <i class="bi bi-arrow-down-circle text-danger"></i> Ausgaben
            <span class="badge bg-danger-subtle text-danger-emphasis ms-1"><?php echo $euro($summary['ausgaben']); ?></span>
            <?php if ($summary['einkauf_offen_anzahl'] > 0): ?>
            <span class="badge bg-warning text-dark ms-1" title="Einkäufe noch nicht als bezahlt markiert"><?php echo (int)$summary['einkauf_offen_anzahl']; ?> offen</span>
            <?php endif; ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $abrTab === 'kassa' ? 'active' : ''; ?>" href="?fest_id=<?php echo $festId; ?>&tab=kassa">
            <i class="bi bi-coin"></i> Kassa zählen
        </a>
    </li>
</ul>

<?php if ($abrTab === 'uebersicht'): ?>
<!-- ═══ ÜBERSICHT ═════════════════════════════════════════════════════════ -->
<div class="row mb-4 abr-karten">
    <div class="col-6 col-md-3 mb-2">
        <div class="card stat-card border-success h-100">
            <div class="card-body">
                <div>
                    <h6>Einnahmen</h6>
                    <h2><?php echo $euro($summary['einnahmen']); ?></h2>
                </div>
                <i class="bi bi-arrow-up-circle stat-icon text-success"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3 mb-2">
        <div class="card stat-card border-danger h-100">
            <div class="card-body">
                <div>
                    <h6>Ausgaben</h6>
                    <h2><?php echo $euro($summary['ausgaben']); ?></h2>
                    <?php if ($summary['offen'] > 0): ?>
                    <small class="text-muted">davon noch offen: <?php echo $euro($summary['offen']); ?></small>
                    <?php endif; ?>
                </div>
                <i class="bi bi-arrow-down-circle stat-icon text-danger"></i>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-md-3 mb-2">
        <div class="card stat-card border-<?php echo $ergebnisPositiv ? 'success' : 'danger'; ?> h-100">
            <div class="card-body">
                <div>
                    <h6><?php echo $voraussichtlich ? 'Voraussichtliches Ergebnis' : 'Ergebnis'; ?></h6>
                    <h2 class="text-<?php echo $ergebnisPositiv ? 'success' : 'danger'; ?>">
                        <?php echo ($ergebnisPositiv ? '+' : '') . $euro($summary['ergebnis']); ?>
                    </h2>
                    <small class="text-muted"><?php echo $ergebnisPositiv ? 'Überschuss' : 'Verlust'; ?><?php if ($voraussichtlich): ?> · inkl. noch offener Beträge<?php endif; ?></small>
                </div>
                <i class="bi bi-<?php echo $ergebnisPositiv ? 'graph-up-arrow text-success' : 'graph-down-arrow text-danger'; ?> stat-icon"></i>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-md-3 mb-2">
        <div class="card stat-card border-secondary h-100">
            <div class="card-body">
                <?php
                // Kostendeckung = Einnahmen ÷ Ausgaben, Gewinnspanne = Ergebnis ÷ Einnahmen
                $kostendeckung = $summary['ausgaben'] > 0 ? round($summary['einnahmen'] / $summary['ausgaben'] * 100) : null;
                $gewinnspanne  = $summary['einnahmen'] > 0 ? round($summary['ergebnis'] / $summary['einnahmen'] * 100) : null;
                ?>
                <div class="d-flex flex-wrap column-gap-4 row-gap-2 w-100">
                    <div title="Einnahmen ÷ Ausgaben. Ab 100 % sind alle Kosten gedeckt.">
                        <h6>Kostendeckung</h6>
                        <h2><?php echo $kostendeckung !== null ? $kostendeckung . ' %' : '–'; ?></h2>
                        <small class="text-muted">Einnahmen ÷ Ausgaben</small>
                    </div>
                    <div title="Ergebnis ÷ Einnahmen. So viel bleibt von jedem eingenommenen Euro übrig.">
                        <h6>Gewinnspanne</h6>
                        <h2 class="<?php echo $gewinnspanne !== null && $gewinnspanne < 0 ? 'text-danger' : ''; ?>"><?php echo $gewinnspanne !== null ? $gewinnspanne . ' %' : '–'; ?></h2>
                        <small class="text-muted">Ergebnis ÷ Einnahmen</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-7 mb-4">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-list-columns"></i> Gegenüberstellung</h5></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 abrechnung-liste">
                    <tbody>
                    <tr class="gruppe"><td class="text-success"><i class="bi bi-arrow-up-circle"></i> Einnahmen</td><td class="text-end text-success"><?php echo $euro($summary['einnahmen']); ?></td></tr>
                    <?php
                    $jeKategorie = [];
                    foreach ($einnahmenPosten as $p) $jeKategorie[$p['kategorie']] = ($jeKategorie[$p['kategorie']] ?? 0) + (float)$p['betrag'];
                    foreach ($jeKategorie as $k => $b): ?>
                    <tr><td><?php echo htmlspecialchars($katEin[$k] ?? $k); ?></td><td class="text-end"><?php echo $euro($b); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$jeKategorie): ?><tr><td class="text-muted" colspan="2">Noch keine Einnahmen eingetragen.</td></tr><?php endif; ?>

                    <tr class="gruppe"><td class="text-danger"><i class="bi bi-arrow-down-circle"></i> Ausgaben</td><td class="text-end text-danger"><?php echo $euro($summary['ausgaben']); ?></td></tr>
                    <?php if ($summary['einkauf_summe'] > 0 || $einkaeufe): ?>
                    <tr><td>Einkäufe bezahlt</td><td class="text-end"><?php echo $euro($summary['einkauf_bezahlt']); ?></td></tr>
                    <?php if ($summary['einkauf_offen'] > 0 || $summary['einkauf_offen_anzahl'] > 0): ?>
                    <tr><td>Einkäufe noch offen <span class="badge bg-warning text-dark ms-1"><?php echo (int)$summary['einkauf_offen_anzahl']; ?></span></td><td class="text-end"><?php echo $euro($summary['einkauf_offen']); ?></td></tr>
                    <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($summary['vertrags_summe'] > 0): ?>
                    <tr><td>Honorare bezahlt</td><td class="text-end"><?php echo $euro($summary['vertrags_summe'] - $summary['honorar_offen']); ?></td></tr>
                    <?php if ($summary['honorar_offen'] > 0): ?>
                    <tr><td>Honorare noch offen</td><td class="text-end"><?php echo $euro($summary['honorar_offen']); ?></td></tr>
                    <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($summary['manuelle_ausgaben'] > 0): ?>
                    <tr><td>Sonstige Ausgaben</td><td class="text-end"><?php echo $euro($summary['manuelle_ausgaben']); ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                    <tr class="summe">
                        <td><?php echo $voraussichtlich ? 'Voraussichtliches Ergebnis' : 'Ergebnis'; ?></td>
                        <td class="text-end text-<?php echo $ergebnisPositiv ? 'success' : 'danger'; ?>"><?php echo ($ergebnisPositiv ? '+' : '') . $euro($summary['ergebnis']); ?></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-hourglass-split"></i> Noch zu bezahlen</h5>
                <strong><?php echo $euro($summary['offen']); ?></strong>
            </div>
            <div class="card-body p-0">
                <?php
                $offeneEinkaeufe = [];
                foreach ($nachLieferant as $lf => $zeilen) {
                    $offen = array_filter($zeilen, fn($e) => !$e['bezahlt']);
                    if ($offen) $offeneEinkaeufe[$lf] = $offen;
                }
                $offeneHonorare = array_filter($vertragsAusg, fn($v) => FestVertrag::offenerBetrag($v) > 0);
                ?>
                <?php if (!$offeneEinkaeufe && !$offeneHonorare): ?>
                <p class="text-muted text-center py-4 mb-0"><i class="bi bi-check-circle text-success"></i> Alles bezahlt.</p>
                <?php else: ?>
                <table class="table table-sm mb-0 abrechnung-liste">
                    <tbody>
                    <?php foreach ($offeneEinkaeufe as $lf => $zeilen): ?>
                    <tr>
                        <td>
                            <?php echo htmlspecialchars($lf !== '' ? $lf : 'Ohne Lieferant'); ?>
                            <div class="unterzeile"><?php echo count($zeilen); ?> <?php echo count($zeilen) === 1 ? 'Einkauf' : 'Einkäufe'; ?><?php
                                $ohne = count(array_filter($zeilen, fn($e) => $e['preis_gesamt'] === null));
                                if ($ohne) echo ' · ' . $ohne . ' ohne Preis'; ?></div>
                        </td>
                        <td class="text-end"><?php echo $euro(array_sum(array_column($zeilen, 'betrag'))); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php foreach ($offeneHonorare as $v): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($v['band_name']); ?><div class="unterzeile">Honorar</div></td>
                        <td class="text-end"><?php echo $euro(FestVertrag::offenerBetrag($v)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="p-2 small no-print">
                    <a href="?fest_id=<?php echo $festId; ?>&tab=ausgaben"><i class="bi bi-arrow-right"></i> Bei den Ausgaben als bezahlt markieren</a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (Session::checkPermission('finanzen', 'schreiben')):
    $kbBuchungen = Database::getInstance()->fetchAll("SELECT f.typ, f.betrag, f.beleg_nummer, f.datum, k.name konto FROM finanzen f LEFT JOIN finanz_konten k ON k.id = f.konto_id WHERE f.fest_id = ? ORDER BY f.typ", [$festId]);
    $kbKonten = Kassabuch::konten(true);
?>
<div class="card mb-4 no-print">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div class="flex-grow-1" style="min-width:260px">
            <div class="fw-semibold"><i class="bi bi-wallet2"></i> Kassabuch</div>
            <?php if ($kbBuchungen): ?>
            <div class="small">Übernommen:
                <?php foreach ($kbBuchungen as $kb): ?>
                <span class="badge bg-<?php echo $kb['typ'] === 'einnahme' ? 'success' : 'danger'; ?>"><?php echo htmlspecialchars($kb['beleg_nummer']); ?> · <?php echo $kb['typ'] === 'einnahme' ? 'Einnahmen' : 'Ausgaben'; ?> <?php echo Kassabuch::euro((float)$kb['betrag']); ?></span>
                <?php endforeach; ?>
                <span class="text-muted">(<?php echo htmlspecialchars($kbBuchungen[0]['konto'] ?? ''); ?>, <?php echo date('d.m.Y', strtotime($kbBuchungen[0]['datum'])); ?>)</span>
            </div>
            <?php endif; ?>
            <div class="small text-muted">Übernimmt Einnahmen und Ausgaben als je eine Buchung. Gezählt wird, was bezahlt ist: bezahlte Einkäufe mit dem bezahlten Betrag, erhaltene, noch nicht markierte mit dem Preis. Offene Honorare und nur bestellte Einkäufe zählen nicht. Erneut übernehmen aktualisiert die Buchungen.</div>
        </div>
        <form method="POST" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="action" value="kassabuch">
            <select name="konto_id" class="form-select form-select-sm w-auto" aria-label="Konto">
                <?php foreach ($kbKonten as $k): ?><option value="<?php echo $k['id']; ?>" <?php echo $k['art'] === 'kassa' ? 'selected' : ''; ?>><?php echo htmlspecialchars($k['name']); ?></option><?php endforeach; ?>
            </select>
            <input type="date" name="datum" class="form-control form-control-sm w-auto" aria-label="Buchungsdatum" value="<?php echo htmlspecialchars($kbBuchungen[0]['datum'] ?? ($fest['datum_bis'] ?: $fest['datum_von'])); ?>">
            <button class="btn btn-sm btn-primary"><i class="bi bi-box-arrow-in-down"></i> <?php echo $kbBuchungen ? 'Erneut übernehmen' : 'Ins Kassabuch übernehmen'; ?></button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php elseif ($abrTab === 'einnahmen'): ?>
<!-- ═══ EINNAHMEN ═════════════════════════════════════════════════════════ -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center" style="border-left:3px solid var(--c-success)">
        <h5 class="mb-0 text-success"><i class="bi bi-arrow-up-circle"></i> Einnahmen</h5>
        <strong><?php echo $euro($summary['einnahmen']); ?></strong>
    </div>
    <div class="card-body p-0">
        <?php if ($einnahmenPosten): ?>
        <table class="table table-sm mb-0 abrechnung-liste">
            <thead class="table-light">
                <tr><th>Bezeichnung</th><th>Kategorie</th><th>Station</th><th class="text-end">Betrag</th><?php if ($darfSchreiben): ?><th class="no-print" style="width:80px"></th><?php endif; ?></tr>
            </thead>
            <tbody>
            <?php foreach ($einnahmenPosten as $p): ?>
            <tr>
                <td>
                    <strong><?php echo htmlspecialchars($p['bezeichnung']); ?></strong>
                    <?php if ($p['notizen']): ?><div class="unterzeile"><?php echo htmlspecialchars($p['notizen']); ?></div><?php endif; ?>
                </td>
                <td class="small text-muted"><?php echo htmlspecialchars($katEin[$p['kategorie']] ?? $p['kategorie']); ?></td>
                <td class="small text-muted"><?php echo htmlspecialchars($p['station_name'] ?? '–'); ?></td>
                <td class="text-end text-success fw-semibold"><?php echo $euro($p['betrag']); ?></td>
                <?php if ($darfSchreiben): ?>
                <td class="text-end no-print text-nowrap">
                    <button class="btn btn-sm btn-link p-0 me-2 btn-edit-posten" title="Bearbeiten"
                            data-id="<?php echo (int)$p['id']; ?>" data-typ="einnahme"
                            data-kategorie="<?php echo htmlspecialchars($p['kategorie']); ?>"
                            data-bezeichnung="<?php echo htmlspecialchars($p['bezeichnung'], ENT_QUOTES); ?>"
                            data-betrag="<?php echo number_format($p['betrag'], 2, '.', ''); ?>"
                            data-station="<?php echo (int)($p['station_id'] ?? 0) ?: ''; ?>"
                            data-notizen="<?php echo htmlspecialchars($p['notizen'] ?? '', ENT_QUOTES); ?>"><i class="bi bi-pencil"></i></button>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Posten löschen?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="del_id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="typ" value="einnahme">
                        <button type="submit" class="btn btn-sm btn-link p-0 text-danger" title="Löschen"><i class="bi bi-trash"></i></button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="summe">
                    <td colspan="3">Gesamt Einnahmen</td>
                    <td class="text-end text-success"><?php echo $euro($summary['einnahmen']); ?></td>
                    <?php if ($darfSchreiben): ?><td class="no-print"></td><?php endif; ?>
                </tr>
            </tfoot>
        </table>
        <?php else: ?>
        <p class="text-muted text-center py-4 mb-0">Noch keine Einnahmen eingetragen.</p>
        <?php endif; ?>

        <?php if ($darfSchreiben): ?>
        <div class="p-3 no-print border-top">
            <div class="small fw-semibold text-success mb-2"><i class="bi bi-plus-circle"></i> <span id="ein-titel">Einnahme hinzufügen</span></div>
            <form method="POST" id="form-einnahme" class="row g-2">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="typ" value="einnahme">
                <input type="hidden" name="edit_id" id="ein-edit-id" value="">
                <div class="col-md-4">
                    <input type="text" name="bezeichnung" id="ein-bezeichnung" class="form-control form-control-sm" placeholder="Bezeichnung *" required>
                </div>
                <div class="col-md-3">
                    <select name="kategorie" id="ein-kategorie" class="form-select form-select-sm">
                        <?php foreach ($katEin as $kv => $kl): ?>
                        <option value="<?php echo $kv; ?>"><?php echo $kl; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="station_id" id="ein-station" class="form-select form-select-sm">
                        <option value="">– Keine Station –</option>
                        <?php foreach ($stationen as $st): ?>
                        <option value="<?php echo (int)$st['id']; ?>"><?php echo htmlspecialchars($st['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <div class="input-group input-group-sm">
                        <input type="number" name="betrag" id="ein-betrag" class="form-control" placeholder="Betrag" step="0.01" min="0.01" required>
                        <span class="input-group-text">€</span>
                    </div>
                </div>
                <div class="col-md-10">
                    <input type="text" name="notizen" id="ein-notizen" class="form-control form-control-sm" placeholder="Notizen (optional)">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-success w-100"><i class="bi bi-check-lg"></i> Speichern</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php elseif ($abrTab === 'ausgaben'): ?>
<!-- ═══ AUSGABEN ══════════════════════════════════════════════════════════ -->

<!-- Einkäufe nach Lieferant: bezahlt markieren, bezahlten Betrag anpassen -->
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="border-left:3px solid var(--c-danger)">
        <h5 class="mb-0"><i class="bi bi-cart3"></i> Einkäufe</h5>
        <div class="d-flex align-items-center gap-3">
            <div class="btn-group btn-group-sm no-print" role="group" aria-label="Filter">
                <button type="button" class="btn btn-outline-secondary active" data-filter="alle">Alle</button>
                <button type="button" class="btn btn-outline-secondary" data-filter="offen">Offen</button>
                <button type="button" class="btn btn-outline-secondary" data-filter="bezahlt">Bezahlt</button>
            </div>
            <span class="small text-muted">bezahlt <strong class="text-body"><?php echo $euro($summary['einkauf_bezahlt']); ?></strong>
                · offen <strong class="text-body"><?php echo $euro($summary['einkauf_offen']); ?></strong></span>
            <a href="fest_einkauefe.php?fest_id=<?php echo $festId; ?>" class="small no-print" title="Zu den Einkäufen"><i class="bi bi-box-arrow-up-right"></i></a>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (!$einkaeufe): ?>
        <p class="text-muted text-center py-4 mb-0">Keine bestellten oder erhaltenen Einkäufe.</p>
        <?php else: ?>
        <table class="table table-sm mb-0 abrechnung-liste" id="einkauf-tabelle">
            <thead class="table-light">
                <tr><th>Posten</th><th class="text-end">Bestellt</th><th class="text-end" style="width:150px">Bezahlt</th><th class="text-center" style="width:90px">Bezahlt?</th></tr>
            </thead>
            <tbody>
            <?php foreach ($nachLieferant as $lf => $zeilen):
                $lfOffen = array_filter($zeilen, fn($e) => !$e['bezahlt']);
                $lfSumme = array_sum(array_column($zeilen, 'betrag')); ?>
            <tr class="gruppe lieferant-kopf">
                <td><i class="bi bi-shop"></i> <?php echo htmlspecialchars($lf !== '' ? $lf : 'Ohne Lieferant'); ?>
                    <span class="fw-normal text-muted small ms-1"><?php echo count($zeilen); ?> Posten<?php if ($lfOffen): ?> · <?php echo count($lfOffen); ?> offen<?php endif; ?></span>
                </td>
                <td></td>
                <td class="text-end"><?php echo $euro($lfSumme); ?></td>
                <td class="text-center no-print">
                    <?php if ($darfSchreiben && $lfOffen): ?>
                    <button type="button" class="btn btn-sm btn-outline-success py-0 lieferant-bezahlt" data-lieferant="<?php echo htmlspecialchars($lf); ?>"
                            title="Alle offenen Posten dieses Lieferanten mit dem bestellten Preis als bezahlt markieren"><i class="bi bi-check2-all"></i> alle</button>
                    <?php elseif (!$lfOffen): ?>
                    <i class="bi bi-check-circle-fill text-success" title="Alles bezahlt"></i>
                    <?php endif; ?>
                </td>
            </tr>
            <?php foreach ($zeilen as $e):
                $abweichung = $e['bezahlt'] && $e['preis_gesamt'] !== null && abs((float)$e['bezahlt_betrag'] - (float)$e['preis_gesamt']) >= 0.005; ?>
            <tr class="einkauf-zeile <?php echo $e['bezahlt'] ? 'ist-bezahlt' : ''; ?>" data-id="<?php echo (int)$e['id']; ?>" data-bezahlt="<?php echo $e['bezahlt'] ? '1' : '0'; ?>">
                <td>
                    <?php echo htmlspecialchars($e['bezeichnung']); ?>
                    <?php if ($e['menge']): ?><span class="text-muted">· <?php echo (int)$e['menge']; ?> <?php echo htmlspecialchars($e['einheit'] ?? ''); ?></span><?php endif; ?>
                    <?php if ($e['status'] === 'bestellt'): ?><span class="badge bg-info ms-1">bestellt</span><?php else: ?><span class="badge bg-success-subtle text-success-emphasis ms-1">erhalten</span><?php endif; ?>
                    <?php $info = array_filter([$e['station_name'] ?? '', $e['bezahlt'] && $e['bezahlt_am'] ? 'bezahlt am ' . date('d.m.Y', strtotime($e['bezahlt_am'])) : '']); if ($info): ?>
                    <div class="unterzeile"><?php echo htmlspecialchars(implode(' · ', $info)); ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-end text-muted"><?php echo $e['preis_gesamt'] !== null ? $euro($e['preis_gesamt']) : '<em>offen</em>'; ?></td>
                <td class="text-end">
                    <?php if ($darfSchreiben): ?>
                    <div class="input-group input-group-sm justify-content-end">
                        <input type="number" step="0.01" min="0" class="form-control text-end einkauf-betrag <?php echo $abweichung ? 'border-warning' : ''; ?>"
                               value="<?php echo $e['bezahlt'] ? number_format((float)$e['bezahlt_betrag'], 2, '.', '') : ($e['preis_gesamt'] !== null ? number_format((float)$e['preis_gesamt'], 2, '.', '') : ''); ?>"
                               placeholder="Betrag" aria-label="Bezahlter Betrag" style="max-width:110px"
                               title="<?php echo $abweichung ? 'Weicht vom bestellten Preis ab' : 'Tatsächlich bezahlter Betrag'; ?>">
                        <span class="input-group-text">€</span>
                    </div>
                    <?php else: ?>
                    <?php echo $e['bezahlt'] ? $euro($e['bezahlt_betrag']) : '–'; ?>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <?php if ($darfSchreiben): ?>
                    <div class="form-check form-switch d-inline-block m-0">
                        <input class="form-check-input einkauf-bezahlt" type="checkbox" role="switch" aria-label="Bezahlt" <?php echo $e['bezahlt'] ? 'checked' : ''; ?>>
                    </div>
                    <?php else: ?>
                    <?php echo $e['bezahlt'] ? '<span class="badge bg-success">bezahlt</span>' : '<span class="badge bg-warning text-dark">offen</span>'; ?>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="summe">
                    <td>Summe Einkäufe<?php if ($summary['einkauf_offen_anzahl']): ?> <span class="fw-normal text-muted small">(offene mit dem bestellten Preis)</span><?php endif; ?></td>
                    <td></td>
                    <td class="text-end text-danger"><?php echo $euro($summary['einkauf_summe']); ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- Honorare -->
<?php if ($vertragsAusg): ?>
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center" style="border-left:3px solid var(--c-danger)">
        <h5 class="mb-0"><i class="bi bi-music-note-beamed"></i> Honorare / Verträge</h5>
        <span class="small text-muted">gesamt <strong class="text-body"><?php echo $euro($summary['vertrags_summe']); ?></strong>
            <?php if ($summary['honorar_offen'] > 0): ?> · offen <strong class="text-body"><?php echo $euro($summary['honorar_offen']); ?></strong><?php endif; ?>
            <a href="fest_vertraege.php?fest_id=<?php echo $festId; ?>" class="ms-2 no-print" title="Zahlung bei den Verträgen eintragen"><i class="bi bi-box-arrow-up-right"></i></a></span>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0 abrechnung-liste">
            <tbody>
            <?php foreach ($vertragsAusg as $v):
                $offen = FestVertrag::offenerBetrag($v);
                $auftritt = $v['auftritt_datum'] ? 'Auftritt ' . date('d.m.Y', strtotime($v['auftritt_datum'])) : ''; ?>
            <tr>
                <td>
                    <?php echo htmlspecialchars($v['band_name']); ?>
                    <?php if ($offen <= 0): ?><span class="badge bg-success ms-1">bezahlt</span>
                    <?php elseif ($v['zahlungsstatus'] === 'teilweise'): ?><span class="badge bg-warning text-dark ms-1">offen <?php echo $euro($offen); ?></span>
                    <?php else: ?><span class="badge bg-warning text-dark ms-1">offen</span><?php endif; ?>
                    <?php if ($auftritt): ?><div class="unterzeile"><?php echo $auftritt; ?></div><?php endif; ?>
                </td>
                <td class="text-end"><?php echo $euro($v['honorar']); ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Sonstige Ausgaben -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center" style="border-left:3px solid var(--c-danger)">
        <h5 class="mb-0"><i class="bi bi-plus-square"></i> Sonstige Ausgaben</h5>
        <strong><?php echo $euro($summary['manuelle_ausgaben']); ?></strong>
    </div>
    <div class="card-body p-0">
        <?php if ($ausgabenPosten): ?>
        <table class="table table-sm mb-0 abrechnung-liste">
            <tbody>
            <?php foreach ($ausgabenPosten as $p): ?>
            <tr>
                <td>
                    <?php echo htmlspecialchars($p['bezeichnung']); ?>
                    <div class="unterzeile"><?php echo htmlspecialchars(implode(' · ', array_filter([$katAus[$p['kategorie']] ?? $p['kategorie'], $p['notizen'] ?? '']))); ?></div>
                </td>
                <td class="text-end"><?php echo $euro($p['betrag']); ?></td>
                <?php if ($darfSchreiben): ?>
                <td class="text-end no-print text-nowrap" style="width:80px">
                    <button class="btn btn-sm btn-link p-0 me-2 btn-edit-posten" title="Bearbeiten"
                            data-id="<?php echo (int)$p['id']; ?>" data-typ="ausgabe"
                            data-kategorie="<?php echo htmlspecialchars($p['kategorie']); ?>"
                            data-bezeichnung="<?php echo htmlspecialchars($p['bezeichnung'], ENT_QUOTES); ?>"
                            data-betrag="<?php echo number_format($p['betrag'], 2, '.', ''); ?>"
                            data-station="" data-notizen="<?php echo htmlspecialchars($p['notizen'] ?? '', ENT_QUOTES); ?>"><i class="bi bi-pencil"></i></button>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Posten löschen?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="del_id" value="<?php echo (int)$p['id']; ?>">
                        <input type="hidden" name="typ" value="ausgabe">
                        <button type="submit" class="btn btn-sm btn-link p-0 text-danger" title="Löschen"><i class="bi bi-trash"></i></button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <p class="text-muted text-center py-3 mb-0">Keine sonstigen Ausgaben.</p>
        <?php endif; ?>

        <?php if ($darfSchreiben): ?>
        <div class="p-3 no-print border-top">
            <div class="small fw-semibold text-danger mb-2"><i class="bi bi-plus-circle"></i> <span id="aus-titel">Sonstige Ausgabe hinzufügen</span></div>
            <form method="POST" id="form-ausgabe" class="row g-2">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="typ" value="ausgabe">
                <input type="hidden" name="edit_id" id="aus-edit-id" value="">
                <div class="col-md-5">
                    <input type="text" name="bezeichnung" id="aus-bezeichnung" class="form-control form-control-sm" placeholder="Bezeichnung *" required>
                </div>
                <div class="col-md-4">
                    <select name="kategorie" id="aus-kategorie" class="form-select form-select-sm">
                        <?php foreach ($katAus as $kv => $kl): ?>
                        <option value="<?php echo $kv; ?>"><?php echo $kl; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <div class="input-group input-group-sm">
                        <input type="number" name="betrag" id="aus-betrag" class="form-control" placeholder="Betrag" step="0.01" min="0.01" required>
                        <span class="input-group-text">€</span>
                    </div>
                </div>
                <div class="col-md-10">
                    <input type="text" name="notizen" id="aus-notizen" class="form-control form-control-sm" placeholder="Notizen (optional)">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-danger w-100"><i class="bi bi-check-lg"></i> Speichern</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body d-flex justify-content-between align-items-center">
        <strong>Gesamt Ausgaben<?php if ($voraussichtlich): ?> <span class="fw-normal text-muted small">(voraussichtlich, inkl. noch offener Beträge)</span><?php endif; ?></strong>
        <strong class="text-danger"><?php echo $euro($summary['ausgaben']); ?></strong>
    </div>
</div>
<?php elseif ($abrTab === 'kassa'): ?>
<!-- ═══ KASSA ZÄHLEN ══════════════════════════════════════════════════════ -->
<?php if ($zaehlungAuf): $z = $zaehlungAuf; $stueck = json_decode((string)$z['zaehlung'], true) ?: []; ?>
<div class="card mb-4 zaehl-protokoll">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0"><i class="bi bi-coin"></i> Kassazählung <?php echo htmlspecialchars($fest['name']); ?></h5>
        <div class="d-flex gap-2 no-print">
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()"><i class="bi bi-printer"></i> Protokoll drucken</button>
            <a href="?fest_id=<?php echo $festId; ?>&tab=kassa" class="btn btn-sm btn-outline-secondary"><i class="bi bi-plus-lg"></i> Neue Zählung</a>
        </div>
    </div>
    <div class="card-body">
        <p class="mb-3">
            <strong>Gezählt am <?php echo date('d.m.Y', strtotime($z['datum'])); ?> um <?php echo date('H:i', strtotime($z['datum'])); ?> Uhr</strong>
            · <?php echo htmlspecialchars($z['station_name'] ?? 'Hauptkassa'); ?>
            <?php if ($z['gezaehlt_von']): ?> · gezählt von <?php echo htmlspecialchars($z['gezaehlt_von']); ?><?php endif; ?>
            <br><span class="small text-muted">Erfasst <?php echo date('d.m.Y H:i', strtotime($z['erstellt_am'])); ?><?php echo $z['erstellt_von_name'] ? ' von ' . htmlspecialchars($z['erstellt_von_name']) : ''; ?></span>
        </p>
        <table class="table table-sm zaehl-tabelle" style="max-width:480px">
            <thead class="table-light"><tr><th>Wert</th><th class="text-end">Anzahl</th><th class="text-end">Summe</th></tr></thead>
            <tbody>
            <?php foreach (Kassabuch::STUECKELUNG as $w): $n = (int)($stueck[(string)$w] ?? 0); if (!$n) continue; ?>
            <tr><td><?php echo $stueckName($w); ?></td><td class="text-end"><?php echo $n; ?></td><td class="text-end"><?php echo $euro($n * $w); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot class="fw-bold">
                <tr><td colspan="2">Gezählt</td><td class="text-end"><?php echo $euro($z['ist_betrag']); ?></td></tr>
                <?php if ($z['wechselgeld'] !== null): ?>
                <tr class="fw-normal"><td colspan="2">abzüglich Wechselgeld</td><td class="text-end">− <?php echo $euro($z['wechselgeld']); ?></td></tr>
                <tr><td colspan="2">Einnahmen bis dahin</td><td class="text-end"><?php echo $euro($z['ist_betrag'] - $z['wechselgeld']); ?></td></tr>
                <?php endif; ?>
            </tfoot>
        </table>
        <?php if ($z['bemerkung']): ?><div class="border rounded p-2 small mb-3" style="max-width:480px"><?php echo nl2br(htmlspecialchars($z['bemerkung'])); ?></div><?php endif; ?>
        <div class="d-none d-print-flex gap-5 mt-5">
            <div style="border-top:1px solid #000;width:200px;padding-top:4px" class="small">Gezählt (Unterschrift)</div>
            <div style="border-top:1px solid #000;width:200px;padding-top:4px" class="small">Kontrolliert (Unterschrift)</div>
        </div>
    </div>
</div>
<?php elseif ($darfSchreiben): ?>
<form method="POST" class="card mb-4" id="kassa-form">
    <input type="hidden" name="action" value="kassa_speichern">
    <div class="card-header"><h5 class="mb-0"><i class="bi bi-coin"></i> Kassastand zählen</h5></div>
    <div class="card-body row g-3">
        <div class="col-md-6 col-lg-7">
            <table class="table table-sm mb-0 zaehl-tabelle">
                <thead class="table-light"><tr><th>Wert</th><th style="width:120px">Anzahl</th><th class="text-end">Summe</th></tr></thead>
                <tbody>
                <?php foreach (Kassabuch::STUECKELUNG as $w): ?>
                <tr>
                    <td class="text-nowrap"><i class="bi <?php echo $w >= 5 ? 'bi-cash' : 'bi-coin'; ?> text-muted"></i> <?php echo $stueckName($w); ?></td>
                    <td><input type="number" min="0" step="1" class="form-control form-control-sm" name="anzahl[<?php echo $w; ?>]" data-wert="<?php echo $w; ?>" inputmode="numeric" aria-label="Anzahl <?php echo $stueckName($w); ?>"></td>
                    <td class="text-end summe" data-summe="<?php echo $w; ?>">0,00 €</td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="col-md-6 col-lg-5">
            <div class="kassa-stand mb-3">
                <div class="small text-muted">Gezählt</div>
                <div class="fs-3 fw-bold" id="kassa-ist">0,00 €</div>
                <div class="small" id="kassa-netto" hidden></div>
            </div>
            <div class="mb-2">
                <label class="form-label" for="kassa-datum">Datum und Uhrzeit</label>
                <input type="datetime-local" class="form-control" id="kassa-datum" name="datum" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
            </div>
            <div class="mb-2">
                <label class="form-label" for="kassa-station">Kassa</label>
                <select class="form-select" id="kassa-station" name="station_id">
                    <option value="">Hauptkassa</option>
                    <?php foreach ($stationen as $st): ?><option value="<?php echo (int)$st['id']; ?>"><?php echo htmlspecialchars($st['name']); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="mb-2">
                <label class="form-label" for="kassa-wechselgeld">Wechselgeld (Startbetrag)</label>
                <div class="input-group"><input type="text" class="form-control" id="kassa-wechselgeld" name="wechselgeld" inputmode="decimal" placeholder="optional, z. B. 300"><span class="input-group-text">€</span></div>
                <div class="form-text">Wird vom gezählten Betrag abgezogen, um die Einnahmen zu sehen.</div>
            </div>
            <div class="mb-2">
                <label class="form-label" for="kassa-von">Gezählt von</label>
                <input type="text" class="form-control" id="kassa-von" name="gezaehlt_von" maxlength="150" placeholder="z. B. Kassier und Obmann">
            </div>
            <div class="mb-3">
                <label class="form-label" for="kassa-bemerkung">Bemerkung</label>
                <textarea class="form-control" id="kassa-bemerkung" name="bemerkung" rows="2" placeholder="z. B. Zwischenzählung Samstag, Geld in Tresor"></textarea>
            </div>
            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-save"></i> Zählung speichern</button>
        </div>
    </div>
</form>
<?php endif; ?>

<div class="card mb-4 no-print-wenn-protokoll">
    <div class="card-header"><h5 class="mb-0"><i class="bi bi-clock-history"></i> Gespeicherte Zählungen</h5></div>
    <?php if ($zaehlungen): ?>
    <div class="table-responsive">
    <table class="table table-sm table-hover mb-0 abrechnung-liste">
        <thead class="table-light"><tr><th>Datum / Uhrzeit</th><th>Kassa</th><th>Gezählt von</th><th class="text-end">Gezählt</th><th class="text-end">Wechselgeld</th><th class="text-end">Einnahmen</th><th class="no-print" style="width:90px"></th></tr></thead>
        <tbody>
        <?php foreach ($zaehlungen as $z): ?>
        <tr class="<?php echo $zaehlungAuf && (int)$zaehlungAuf['id'] === (int)$z['id'] ? 'table-active' : ''; ?>">
            <td class="text-nowrap"><a href="?fest_id=<?php echo $festId; ?>&tab=kassa&zaehlung=<?php echo (int)$z['id']; ?>"><?php echo date('d.m.Y H:i', strtotime($z['datum'])); ?></a>
                <?php if ($z['bemerkung']): ?><div class="unterzeile"><?php echo htmlspecialchars(mb_strimwidth($z['bemerkung'], 0, 60, '…')); ?></div><?php endif; ?></td>
            <td><?php echo htmlspecialchars($z['station_name'] ?? 'Hauptkassa'); ?></td>
            <td class="small"><?php echo htmlspecialchars($z['gezaehlt_von'] ?? ''); ?></td>
            <td class="text-end fw-semibold"><?php echo $euro($z['ist_betrag']); ?></td>
            <td class="text-end text-muted"><?php echo $z['wechselgeld'] !== null ? $euro($z['wechselgeld']) : '–'; ?></td>
            <td class="text-end"><?php echo $z['wechselgeld'] !== null ? $euro($z['ist_betrag'] - $z['wechselgeld']) : '–'; ?></td>
            <td class="no-print text-end text-nowrap">
                <a href="?fest_id=<?php echo $festId; ?>&tab=kassa&zaehlung=<?php echo (int)$z['id']; ?>" class="btn btn-sm btn-outline-primary" title="Ansehen und drucken"><i class="bi bi-eye"></i></a>
                <?php if ($darfLoeschen): ?>
                <form method="POST" class="d-inline" onsubmit="return confirm('Kassazählung vom <?php echo date('d.m.Y H:i', strtotime($z['datum'])); ?> löschen?')">
                    <input type="hidden" name="action" value="kassa_loeschen">
                    <input type="hidden" name="zaehlung_id" value="<?php echo (int)$z['id']; ?>">
                    <button class="btn btn-sm btn-outline-danger" title="Löschen"><i class="bi bi-trash"></i></button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <div class="card-body text-muted small">Noch keine Zählung gespeichert.<?php echo $darfSchreiben ? ' Oben Scheine und Münzen eintragen und speichern.' : ''; ?></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
<style>
.abrechnung-liste td, .abrechnung-liste th { vertical-align: middle; }
.abrechnung-liste tr.gruppe td { background: var(--bs-tertiary-bg, #f3f5f8); font-weight: 600; font-size: .85rem; padding-top: .55rem; padding-bottom: .55rem; }
.abrechnung-liste tr.gruppe .bi { margin-right: 4px; }
.abrechnung-liste tr:not(.gruppe) td:first-child { padding-left: 1.6rem; }
.abrechnung-liste .unterzeile { font-size: .78rem; color: var(--text-muted, #6c757d); }
.abrechnung-liste .badge { font-size: .68rem; font-weight: 600; }
.abrechnung-liste tfoot .summe td { font-weight: 700; border-top: 2px solid var(--border, #dee2e6); }
.einkauf-zeile.ist-bezahlt td:first-child { color: var(--text-muted, #6c757d); }
.einkauf-zeile.speichert { opacity: .6; }
/* Unter-Reiter der Abrechnung: eigene, klar abgegrenzte Schaltflächen (Abstand zu den Fest-Reitern darüber) */
.abr-reiter { display: flex; flex-wrap: wrap; gap: 6px; padding: 5px; background: var(--bs-tertiary-bg, #f3f5f8);
    border: 1px solid var(--border, #dee2e6); border-radius: 10px; }
.abr-reiter .nav-item { flex: 1 1 auto; }
.abr-reiter .nav-link { display: flex; align-items: center; justify-content: center; gap: 6px; flex-wrap: wrap; height: 100%;
    padding: 8px 14px; border: 1px solid var(--border, #dee2e6); border-radius: 7px; background: var(--bg-card, #fff);
    color: var(--text-primary, #2c3e50); font-weight: 500; transition: background .15s, border-color .15s, box-shadow .15s; }
.abr-reiter .nav-link:hover { border-color: var(--c-primary, #4471A3); color: var(--c-primary, #4471A3); }
.abr-reiter .nav-link.active { background: var(--c-primary, #4471A3); border-color: var(--c-primary, #4471A3); color: #fff;
    font-weight: 600; box-shadow: 0 2px 6px rgba(0,0,0,.15); }
.abr-reiter .nav-link.active .bi { color: #fff !important; }
.abr-reiter .nav-link.active .badge:not(.bg-warning) { background: rgba(255,255,255,.22) !important; color: #fff !important; }
[data-theme="dark"] .abr-reiter { background: rgba(255,255,255,.03); }
@media (max-width: 575.98px) { .abr-reiter .nav-item { flex: 1 1 calc(50% - 6px); } .abr-reiter .nav-link { padding: 7px 8px; font-size: .9rem; } }
/* Kennzahl-Karten: am Handy kleiner, damit sie in die Seitenbreite passen */
.abr-karten .stat-card, .abr-karten .stat-card .card-body > div { min-width: 0; }
.abr-karten .stat-card h2 { overflow-wrap: anywhere; }
@media (max-width: 575.98px) {
    .abr-karten { --bs-gutter-x: .6rem; }
    .abr-karten .stat-card .card-body { padding: 12px; }
    .abr-karten .stat-card h2 { font-size: 19px; }
    .abr-karten .stat-card h6 { font-size: 10px; letter-spacing: .3px; }
    .abr-karten .stat-card .stat-icon { display: none; }
}
.zaehl-tabelle td { vertical-align: middle; }
.zaehl-tabelle .summe, .kassa-stand { font-variant-numeric: tabular-nums; }
.kassa-stand { background: var(--bs-tertiary-bg, #f3f5f8); border-radius: var(--radius, 8px); padding: .75rem 1rem; }
@media print {
    .no-print, .topbar, .sidebar, .sidebar-overlay,
    .fest-tabs-header, .page-header .btn { display: none !important; }
    .main-wrapper { margin-left: 0 !important; }
    .main-content { padding: 10px !important; }
    .card { box-shadow: none !important; break-inside: avoid; }
    .einkauf-betrag { border: none !important; }
    .zaehl-protokoll ~ .no-print-wenn-protokoll, .zaehl-protokoll .card-header .btn { display: none !important; }
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
}
</style>
<script>
// Kassa zählen: Summen sofort beim Tippen
(function () {
    var form = document.getElementById('kassa-form');
    if (!form) return;
    var fmt = function (b) { return b.toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; };
    var wg = document.getElementById('kassa-wechselgeld'), netto = document.getElementById('kassa-netto');
    function rechnen() {
        var ist = 0;
        form.querySelectorAll('[data-wert]').forEach(function (i) {
            var s = Math.max(0, parseInt(i.value, 10) || 0) * parseFloat(i.dataset.wert);
            ist += s; form.querySelector('[data-summe="' + i.dataset.wert + '"]').textContent = fmt(s);
        });
        ist = Math.round(ist * 100) / 100;
        document.getElementById('kassa-ist').textContent = fmt(ist);
        var w = parseFloat(String(wg.value).replace(/\./g, '').replace(',', '.'));
        netto.hidden = isNaN(w);
        if (!isNaN(w)) netto.textContent = 'abzüglich Wechselgeld ' + fmt(w) + ' = Einnahmen ' + fmt(Math.round((ist - w) * 100) / 100);
    }
    form.addEventListener('input', rechnen);
    form.addEventListener('submit', function (e) {
        var leer = [].every.call(form.querySelectorAll('[data-wert]'), function (i) { return !(parseInt(i.value, 10) > 0); });
        if (leer) { e.preventDefault(); if (window.showToast) showToast('Bitte mindestens einen Schein oder eine Münze eintragen.', 'danger'); else alert('Bitte mindestens einen Schein oder eine Münze eintragen.'); }
    });
    rechnen();
})();

// Posten bearbeiten – Felder vorausfüllen
document.querySelectorAll('.btn-edit-posten').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var d = this.dataset, p = d.typ === 'einnahme' ? 'ein' : 'aus';
        document.getElementById(p + '-edit-id').value     = d.id;
        document.getElementById(p + '-bezeichnung').value = d.bezeichnung;
        document.getElementById(p + '-kategorie').value   = d.kategorie;
        document.getElementById(p + '-betrag').value      = d.betrag;
        document.getElementById(p + '-notizen').value     = d.notizen;
        if (p === 'ein') document.getElementById('ein-station').value = d.station;
        document.getElementById(p + '-titel').textContent = d.typ === 'einnahme' ? 'Einnahme bearbeiten' : 'Ausgabe bearbeiten';
        document.getElementById(p + '-bezeichnung').focus();
        document.getElementById('form-' + (d.typ === 'einnahme' ? 'einnahme' : 'ausgabe')).scrollIntoView({behavior: 'smooth', block: 'center'});
    });
});

// Einkäufe: bezahlt markieren / Betrag ändern / ganze Lieferanten bezahlen
(function () {
    var tabelle = document.getElementById('einkauf-tabelle');
    if (!tabelle) return;
    var festId = <?php echo (int)$festId; ?>;

    function senden(daten) {
        var fd = new FormData();
        Object.keys(daten).forEach(function (k) { fd.append(k, daten[k]); });
        return fetch('api/fest_einkauf_bezahlt.php', {method: 'POST', body: fd, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (j) { if (!j.success) throw new Error(j.error || 'Speichern fehlgeschlagen'); return j; });
    }
    function neuLaden() {
        sessionStorage.setItem('festAbrechnungScroll', String(window.scrollY));
        location.reload();
    }
    function fehler(e, zeile) {
        if (zeile) zeile.classList.remove('speichert');
        if (typeof showToast === 'function') showToast(e.message, 'danger'); else alert(e.message);
    }

    var gespeichert = sessionStorage.getItem('festAbrechnungScroll');
    if (gespeichert !== null) { sessionStorage.removeItem('festAbrechnungScroll'); window.scrollTo(0, parseInt(gespeichert, 10) || 0); }

    tabelle.querySelectorAll('.einkauf-zeile').forEach(function (zeile) {
        var schalter = zeile.querySelector('.einkauf-bezahlt');
        var feld = zeile.querySelector('.einkauf-betrag');
        if (!schalter || !feld) return;
        schalter.addEventListener('change', function () {
            zeile.classList.add('speichert');
            var daten = schalter.checked ? {aktion: 'bezahlt', id: zeile.dataset.id, betrag: feld.value}
                                         : {aktion: 'offen', id: zeile.dataset.id};
            senden(daten).then(neuLaden).catch(function (e) { schalter.checked = !schalter.checked; fehler(e, zeile); });
        });
        // Betrag einer bezahlten Zeile ändern: speichern beim Verlassen des Feldes bzw. mit Enter
        feld.addEventListener('change', function () {
            if (zeile.dataset.bezahlt !== '1') return; // bei offenen erst mit dem Schalter
            if (feld.value.trim() === '') {
                feld.value = feld.defaultValue;
                fehler(new Error('Bitte einen Betrag eintragen. Zum Zurücknehmen den Schalter ausschalten.'));
                return;
            }
            zeile.classList.add('speichert');
            senden({aktion: 'bezahlt', id: zeile.dataset.id, betrag: feld.value}).then(neuLaden).catch(function (e) { fehler(e, zeile); });
        });
        feld.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Enter') return;
            ev.preventDefault();
            if (zeile.dataset.bezahlt === '1') { feld.blur(); } else { schalter.checked = true; schalter.dispatchEvent(new Event('change')); }
        });
    });

    tabelle.querySelectorAll('.lieferant-bezahlt').forEach(function (knopf) {
        knopf.addEventListener('click', function () {
            knopf.disabled = true;
            senden({aktion: 'lieferant', fest_id: festId, lieferant: knopf.dataset.lieferant}).then(function (j) {
                if (j.ohne_preis > 0) sessionStorage.setItem('festAbrechnungHinweis', j.ohne_preis + (j.ohne_preis === 1 ? ' Posten hat' : ' Posten haben') + ' keinen Preis und ' + (j.ohne_preis === 1 ? 'bleibt' : 'bleiben') + ' offen. Bitte den Betrag eintragen.');
                neuLaden();
            }).catch(function (e) { knopf.disabled = false; fehler(e); });
        });
    });
    var hinweis = sessionStorage.getItem('festAbrechnungHinweis');
    if (hinweis) { sessionStorage.removeItem('festAbrechnungHinweis'); if (typeof showToast === 'function') showToast(hinweis, 'warning'); }

    // Filter Alle / Offen / Bezahlt
    document.querySelectorAll('[data-filter]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-filter]').forEach(function (x) { x.classList.toggle('active', x === b); });
            var f = b.dataset.filter;
            tabelle.querySelectorAll('.einkauf-zeile').forEach(function (z) {
                var bez = z.dataset.bezahlt === '1';
                z.style.display = f === 'alle' || (f === 'offen' && !bez) || (f === 'bezahlt' && bez) ? '' : 'none';
            });
            tabelle.querySelectorAll('.lieferant-kopf').forEach(function (kopf) {
                var n = kopf.nextElementSibling, sichtbar = false;
                while (n && !n.classList.contains('lieferant-kopf')) { if (n.style.display !== 'none') sichtbar = true; n = n.nextElementSibling; }
                kopf.style.display = sichtbar ? '' : 'none';
            });
        });
    });
})();
</script>
