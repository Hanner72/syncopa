<?php
// ausrueckungen.php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('ausrueckungen', 'lesen');

$ausrueckung = new Ausrueckung();

// Filter
$filter = [];
if (!empty($_GET['typ'])) {
    $filter['typ'] = $_GET['typ'];
}
if (!empty($_GET['von_datum'])) {
    $filter['von_datum'] = $_GET['von_datum'];
}
if (!empty($_GET['bis_datum'])) {
    $filter['bis_datum'] = $_GET['bis_datum'];
}
if (!empty($_GET['status'])) {
    $filter['status'] = $_GET['status'];
}
// Interne Termine (ohne Häkchen „Auf der Homepage zeigen“, z. B. Proben) nur auf Wunsch
$mitIntern = ($_GET['intern'] ?? '') === '1';
if (!$mitIntern) $filter['nur_oeffentlich'] = true;
// Jahr-Knöpfe (aktuelles und kommendes Jahr) – Standard ist das aktuelle Jahr, „Alle“ = jahr=alle.
// Gilt nur, wenn kein eigenes Von/Bis gewählt ist.
$jahrParam = (string)($_GET['jahr'] ?? '');
$jahrFilter = preg_match('/^\d{4}$/', $jahrParam) ? (int)$jahrParam : ($jahrParam === 'alle' ? null : (int)date('Y'));
if ($jahrFilter && empty($filter['von_datum']) && empty($filter['bis_datum'])) {
    $filter['von_datum'] = "{$jahrFilter}-01-01";
    $filter['bis_datum'] = "{$jahrFilter}-12-31";
}

// Anmeldelisten kommender Ausrückungen mit den aktuellen Mitgliedern abgleichen (neue Mitglieder, Formationen)
$ausrueckung->anwesenheitErgaenzen();
$ausrueckungen = $ausrueckung->getAll($filter);
// Für Mobile-Ansicht: aufsteigend nach Datum
$ausrueckungenAsc = array_reverse($ausrueckungen);

// Eigenen Anwesenheitsstatus für alle Ausrückungen laden
$meineMitgliedId = null;
$meineAnwesenheiten = [];
$db = Database::getInstance();
$currentBenutzer = $db->fetchOne("SELECT mitglied_id FROM benutzer WHERE id = ?", [Session::getUserId()]);
if ($currentBenutzer && $currentBenutzer['mitglied_id']) {
    $meineMitgliedId = $currentBenutzer['mitglied_id'];
    $rows = $db->fetchAll(
        "SELECT ausrueckung_id, status FROM anwesenheit WHERE mitglied_id = ?",
        [$meineMitgliedId]
    );
    foreach ($rows as $row) {
        $meineAnwesenheiten[$row['ausrueckung_id']] = $row['status'];
    }
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2">
        <i class="bi bi-flag"></i> Ausrückungen
    </h1>
    <div>
        <a href="kalender_abonnement.php" class="btn btn-outline-primary me-2">
            <i class="bi bi-calendar-check"></i> Kalender-Abo
        </a>
        <?php if (Session::checkPermission('ausrueckungen', 'schreiben')): ?>
        <a href="ausrueckung_bearbeiten.php" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Neue Ausrückung
        </a>
        <?php endif; ?>
    </div>
</div>

<?php if (BmvAbgleich::aktiv() && Session::checkPermission('ausrueckungen', 'schreiben')):
    $bmvStand = BmvAbgleich::stand();
    $bmvOffen = BmvAbgleich::anzahlOffen();
    $bmvFehler = $db->fetchAll("SELECT id, titel, start_datum, bmv_fehler FROM ausrueckungen WHERE bmv_offen = 1 AND bmv_fehler IS NOT NULL ORDER BY start_datum"); ?>
<!-- Abgleich mit dem BMV -->
<div class="d-flex flex-wrap align-items-center gap-2 mb-3 small text-muted" id="bmvAbgleichZeile">
    <i class="bi bi-cloud-arrow-up"></i>
    <span id="bmvAbgleichText"><?php
        echo !empty($bmvStand['geholt']) ? 'Zuletzt mit dem BMV abgeglichen: ' . date('d.m.Y H:i', strtotime($bmvStand['geholt'])) : 'Noch nie mit dem BMV abgeglichen';
        if ($bmvOffen) echo ' · ' . (int)$bmvOffen . ' noch zu übertragen'; ?></span>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="bmvJetzt"><i class="bi bi-arrow-repeat"></i> Jetzt abgleichen</button>
</div>
<?php $bmvLoeschFehler = BmvAbgleich::loeschFehler();
if (!empty($bmvStand['fehler']) || $bmvFehler || $bmvLoeschFehler): ?>
<div class="alert alert-permanent alert-warning small">
    <?php if (!empty($bmvStand['fehler'])): ?><div><i class="bi bi-cloud-slash"></i> Letzter Abgleich fehlgeschlagen: <?php echo htmlspecialchars($bmvStand['fehler']); ?></div><?php endif; ?>
    <?php foreach ($bmvFehler as $f): ?>
    <div><i class="bi bi-cloud-slash"></i> <a href="ausrueckung_detail.php?id=<?php echo (int)$f['id']; ?>"><?php echo date('d.m.Y', strtotime($f['start_datum'])) . ' ' . htmlspecialchars($f['titel']); ?></a>: <?php echo htmlspecialchars($f['bmv_fehler']); ?></div>
    <?php endforeach; ?>
    <?php foreach ($bmvLoeschFehler as $f): ?>
    <div><i class="bi bi-cloud-slash"></i> <?php echo htmlspecialchars($f['titel']); ?>: im BMV noch nicht gelöscht (<?php echo htmlspecialchars($f['fehler']); ?>)</div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<script>
document.getElementById('bmvJetzt').addEventListener('click', function () {
    const knopf = this, text = document.getElementById('bmvAbgleichText');
    knopf.disabled = true;
    text.textContent = 'Wird abgeglichen …';
    window.bmvAbgleich(true).then(function (d) {
        if (!d.success) throw new Error(d.message);
        sessionStorage.setItem('bmvErgebnis', (d.neu || 0) + ' neu aus dem BMV, ' + (d.geholt || 0) + ' aus dem BMV geändert, ' + (d.gesendet || 0) + ' an den BMV übertragen, ' + (d.geloescht || 0) + ' im BMV gelöscht');
        location.reload();
    }).catch(function (e) {
        knopf.disabled = false;
        text.textContent = 'Abgleich nicht möglich: ' + (e.message || 'keine Verbindung');
    });
});
document.addEventListener('DOMContentLoaded', function () {
    const t = sessionStorage.getItem('bmvErgebnis');
    if (t) { sessionStorage.removeItem('bmvErgebnis'); showToast(t, 'success'); }
});
document.addEventListener('bmv-abgeglichen', function (e) {
    const d = e.detail;
    if (d.nichts || d.laeuft) return;
    document.getElementById('bmvAbgleichText').textContent = d.success
        ? 'Gerade mit dem BMV abgeglichen' + (d.neu || d.geholt ? ' · ' + (d.neu + d.geholt) + ' aus dem BMV übernommen, Seite neu laden' : '') : 'Abgleich nicht möglich: ' + d.message;
});
</script>
<?php endif; ?>

<!-- Filter (auf dem Handy ein-/ausklappbar, standardmäßig eingeklappt) -->
<?php $aktiveFilter = count(array_filter([$_GET['typ'] ?? '', $_GET['status'] ?? '', $_GET['von_datum'] ?? '', $_GET['bis_datum'] ?? '', $mitIntern ? '1' : ''], fn($v) => $v !== '')); ?>
<div class="card mb-4">
    <button type="button" class="btn btn-link text-decoration-none text-body d-flex d-md-none justify-content-between align-items-center w-100 px-3 py-2 collapsed"
            data-bs-toggle="collapse" data-bs-target="#filterBereich" aria-expanded="false" aria-controls="filterBereich">
        <span><i class="bi bi-funnel"></i> Filter
            <?php if ($aktiveFilter): ?><span class="badge bg-primary ms-1"><?php echo $aktiveFilter; ?> aktiv</span><?php endif; ?>
        </span>
        <i class="bi bi-chevron-down filter-pfeil"></i>
    </button>
    <div class="card-body collapse d-md-block" id="filterBereich">
        <form method="GET" class="row g-3">
            <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                <span class="text-muted small me-1"><i class="bi bi-calendar3"></i> Jahr:</span>
                <?php
                $jahrLink = function (?int $j) use ($mitIntern) {
                    $q = array_filter(['typ' => $_GET['typ'] ?? '', 'status' => $_GET['status'] ?? '', 'jahr' => $j ? (string)$j : 'alle', 'intern' => $mitIntern ? '1' : ''], fn($v) => $v !== '');
                    return 'ausrueckungen.php' . ($q ? '?' . http_build_query($q) : '');
                };
                $eigenesDatum = !empty($_GET['von_datum']) || !empty($_GET['bis_datum']);
                ?>
                <a href="<?php echo htmlspecialchars($jahrLink(null)); ?>" class="btn btn-sm <?php echo !$jahrFilter && !$eigenesDatum ? 'btn-primary' : 'btn-outline-primary'; ?>">Alle</a>
                <?php foreach ([(int)date('Y'), (int)date('Y') + 1] as $j): ?>
                <a href="<?php echo htmlspecialchars($jahrLink($j)); ?>" class="btn btn-sm <?php echo $jahrFilter === $j && !$eigenesDatum ? 'btn-primary' : 'btn-outline-primary'; ?>"><?php echo $j; ?></a>
                <?php endforeach; ?>
                <input type="hidden" name="jahr" value="<?php echo $jahrFilter ? (int)$jahrFilter : 'alle'; ?>">
                <div class="form-check form-switch ms-md-auto mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="intern" name="intern" value="1" <?php echo $mitIntern ? 'checked' : ''; ?> onchange="this.form.submit()">
                    <label class="form-check-label small" for="intern" title="Termine ohne Häkchen „Auf der Homepage zeigen“, z. B. Proben">Interne Termine zeigen</label>
                </div>
            </div>
            <div class="col-md-3">
                <label for="typ" class="form-label">Typ</label>
                <select class="form-select" id="typ" name="typ">
                    <option value="">Alle Typen</option>
                    <option value="Probe" <?php echo ($_GET['typ'] ?? '') === 'Probe' ? 'selected' : ''; ?>>Probe</option>
                    <option value="Konzert" <?php echo ($_GET['typ'] ?? '') === 'Konzert' ? 'selected' : ''; ?>>Konzert</option>
                    <option value="Ausrückung" <?php echo ($_GET['typ'] ?? '') === 'Ausrückung' ? 'selected' : ''; ?>>Ausrückung</option>
                    <option value="Fest" <?php echo ($_GET['typ'] ?? '') === 'Fest' ? 'selected' : ''; ?>>Fest</option>
                    <option value="Wertung" <?php echo ($_GET['typ'] ?? '') === 'Wertung' ? 'selected' : ''; ?>>Wertung</option>
                    <option value="Sonstiges" <?php echo ($_GET['typ'] ?? '') === 'Sonstiges' ? 'selected' : ''; ?>>Sonstiges</option>
                </select>
            </div>
            
            <div class="col-md-3">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Alle Status</option>
                    <option value="geplant" <?php echo ($_GET['status'] ?? '') === 'geplant' ? 'selected' : ''; ?>>Geplant</option>
                    <option value="bestaetigt" <?php echo ($_GET['status'] ?? '') === 'bestaetigt' ? 'selected' : ''; ?>>Bestätigt</option>
                    <option value="abgesagt" <?php echo ($_GET['status'] ?? '') === 'abgesagt' ? 'selected' : ''; ?>>Abgesagt</option>
                </select>
            </div>
            
            <div class="col-md-2">
                <label for="von_datum" class="form-label">Von</label>
                <input type="date" class="form-control" id="von_datum" name="von_datum" 
                       value="<?php echo htmlspecialchars($_GET['von_datum'] ?? ''); ?>">
            </div>
            
            <div class="col-md-2">
                <label for="bis_datum" class="form-label">Bis</label>
                <input type="date" class="form-control" id="bis_datum" name="bis_datum" 
                       value="<?php echo htmlspecialchars($_GET['bis_datum'] ?? ''); ?>">
            </div>
            
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary me-2">
                    <i class="bi bi-search"></i> Filtern
                </button>
                <a href="ausrueckungen.php" class="btn btn-secondary">
                    <i class="bi bi-x"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Liste Desktop -->
<div class="d-none d-md-block">
<div class="card">
    <div class="card-body">
        <div class="table-responsive p-2">
            <table class="table table-hover" id="ausrueckungenTable">
                <thead>
                    <tr>
                        <th>Datum/Zeit</th>
                        <th>Titel</th>
                        <th class="d-none d-md-table-cell">Typ</th>
                        <th class="d-none d-md-table-cell">Ort</th>
                        <th class="d-none d-md-table-cell">Status</th>
                        <th class="d-none d-md-table-cell">Formation</th>
                        <th>Anwesenheit</th>
                        <th class="text-end no-print d-none d-md-table-cell">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ausrueckungen as $a): ?>
                    <tr>
                        <td data-order="<?php echo date('Y-m-d H:i', strtotime($a['start_datum'])); ?>">
                            <strong><?php echo TerminZeitraum::datum($a['start_datum'], $a['ende_datum'], $a['ganztaegig']); ?></strong><br>
                            <small class="text-muted">
                                <?php echo TerminZeitraum::zeit($a['start_datum'], $a['ende_datum'], $a['ganztaegig']); ?>
                            </small>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($a['titel']); ?></strong>
                            <?php if (!empty($a['serie_id'])): ?><i class="bi bi-arrow-repeat text-muted" title="Wiederkehrend (Serie)"></i><?php endif; ?>
                            <?php if (empty($a['homepage'])): ?><span class="badge bg-light text-secondary border" title="Nicht auf der Homepage">intern</span><?php endif; ?>
                            <?php if ($a['beschreibung']): ?>
                            <br><small class="text-muted d-none d-md-inline"><?php echo htmlspecialchars(substr($a['beschreibung'], 0, 50)); ?>...</small>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <?php
                            $typeColors = [
                                'Probe' => 'secondary',
                                'Konzert' => 'primary',
                                'Ausrückung' => 'success',
                                'Fest' => 'warning',
                                'Wertung' => 'danger',
                                'Sonstiges' => 'info'
                            ];
                            $color = $typeColors[$a['typ']] ?? 'secondary';
                            ?>
                            <span class="badge bg-<?php echo $color; ?>">
                                <?php echo htmlspecialchars($a['typ']); ?>
                            </span>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <?php if ($a['ort']): ?>
                                <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($a['ort']); ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <?php
                            $statusColors = [
                                'geplant' => 'warning',
                                'bestaetigt' => 'success',
                                'abgesagt' => 'danger'
                            ];
                            $statusColor = $statusColors[$a['status']] ?? 'secondary';
                            $statusText = [
                                'geplant' => 'Geplant',
                                'bestaetigt' => 'Bestätigt',
                                'abgesagt' => 'Abgesagt'
                            ];
                            ?>
                            <span class="badge bg-<?php echo $statusColor; ?>">
                                <?php echo $statusText[$a['status']]; ?>
                            </span>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <?php if (!empty($a['formation_name'])): ?>
                            <span class="badge" style="background-color:<?php echo htmlspecialchars($a['formation_farbe']); ?>;color:#fff">
                                <?php echo htmlspecialchars($a['formation_kuerzel'] ?: $a['formation_name']); ?>
                            </span>
                            <?php else: ?>
                            <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                                $meinStatus = $meineAnwesenheiten[$a['id']] ?? null;
                                $abgestimmt = in_array($meinStatus, ['zugesagt', 'abgesagt', 'ungewiss']);
                            ?>
                            <!-- Zähler mit data-Attributen für JS-Update -->
                            <div class="anwesenheit-zaehler mb-1 d-none d-md-block" data-ausrueckung-id="<?php echo $a['id']; ?>">
                                <small>
                                    <span class="text-success" data-typ="zugesagt">✓ <?php echo $a['zugesagt'] ?? 0; ?></span>
                                    <span class="text-warning mx-1" data-typ="ungewiss">? <?php echo $a['ungewiss'] ?? 0; ?></span>
                                    <span class="text-danger" data-typ="abgesagt">✗ <?php echo $a['abgesagt'] ?? 0; ?></span>
                                    <span class="text-secondary ms-1" data-typ="keine_antwort" title="Keine Antwort">– <?php echo $a['keine_antwort'] ?? 0; ?></span>
                                </small>
                            </div>
                            <?php if (!empty($a['akm_gemeldet_am'])): ?>
                            <span class="text-muted small" title="An die AKM gemeldet, Anwesenheit nicht mehr änderbar"><i class="bi bi-lock-fill"></i> AKM gemeldet</span>
                            <?php elseif ($meineMitgliedId): ?>
                            <div class="btn-group btn-group-sm anwesenheit-buttons"
                                 data-ausrueckung-id="<?php echo $a['id']; ?>"
                                 data-mein-status="<?php echo htmlspecialchars($meinStatus ?? ''); ?>">
                                <button type="button"
                                    class="btn btn-anwesenheit <?php echo $abgestimmt && $meinStatus !== 'zugesagt' ? 'btn-outline-success dimmed' : 'btn-success'; ?>"
                                    data-status="zugesagt" title="Ja, ich komme">
                                    <i class="bi bi-check-lg"></i>
                                </button>
                                <button type="button"
                                    class="btn btn-anwesenheit <?php echo $abgestimmt && $meinStatus !== 'ungewiss' ? 'btn-outline-warning dimmed' : 'btn-warning'; ?>"
                                    data-status="ungewiss" title="Ungewiss">
                                    <i class="bi bi-question-lg"></i>
                                </button>
                                <button type="button"
                                    class="btn btn-anwesenheit <?php echo $abgestimmt && $meinStatus !== 'abgesagt' ? 'btn-outline-danger dimmed' : 'btn-danger'; ?>"
                                    data-status="abgesagt" title="Nein, ich kann nicht">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <?php else: ?>
                            <div class="btn-group btn-group-sm"
                                 data-bs-toggle="tooltip" data-bs-placement="top"
                                 title="Du bist mit keinem Mitglied verknüpft. Nur aktive Mitglieder können Abstimmen!">
                                <button type="button" class="btn btn-success opacity-25" disabled><i class="bi bi-check-lg"></i></button>
                                <button type="button" class="btn btn-warning opacity-25" disabled><i class="bi bi-question-lg"></i></button>
                                <button type="button" class="btn btn-danger opacity-25" disabled><i class="bi bi-x-lg"></i></button>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end no-print d-none d-md-table-cell">
                            <div class="table-actions">
                                <a href="ausrueckung_detail.php?id=<?php echo $a['id']; ?>" 
                                   class="btn btn-sm btn-info" title="Details">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if (Session::checkPermission('ausrueckungen', 'schreiben')): ?>
                                <a href="ausrueckung_bearbeiten.php?id=<?php echo $a['id']; ?>" 
                                   class="btn btn-sm btn-primary" title="Bearbeiten">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <?php endif; ?>
                                <?php if (empty($a['akm_gemeldet_am']) && Session::checkPermission('ausrueckungen', 'loeschen')): ?>
                                <a href="ausrueckung_loeschen.php?id=<?php echo $a['id']; ?>" 
                                   class="btn btn-sm btn-danger" title="Löschen"
                                   onclick="return confirmDelete('Ausrückung wirklich löschen?<?php echo $a['bmv_proben_id'] && BmvAbgleich::aktiv() ? ' Sie wird auch im BMV gelöscht.' : ''; ?>')">
                                    <i class="bi bi-trash"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div><!-- /d-none d-md-block -->

<!-- Liste Mobile -->
<div class="d-block d-md-none">
    <?php
    // Typ-Farben für Mobile-Badge
    $typeColorsMobile = [
        'Probe' => 'secondary', 'Konzert' => 'primary', 'Ausrückung' => 'success',
        'Fest' => 'warning', 'Wertung' => 'danger', 'Sonstiges' => 'info'
    ];
    foreach ($ausrueckungenAsc as $a):
        $meinStatus = $meineAnwesenheiten[$a['id']] ?? null;
        $abgestimmt = in_array($meinStatus, ['zugesagt', 'abgesagt', 'ungewiss']);
    ?>
    <div class="card mb-2 <?php echo $a['status'] === 'abgesagt' ? 'border-danger' : ''; ?>">
        <div class="card-body py-2 px-3">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <!-- Spalte 1: Name + Datum -->
                <div class="flex-grow-1 overflow-hidden">
                    <div class="fw-semibold text-truncate">
                        <a href="ausrueckung_detail.php?id=<?php echo $a['id']; ?>" class="text-decoration-none text-dark"><?php echo htmlspecialchars($a['titel']); ?></a>
                        <?php if (!empty($a['serie_id'])): ?><i class="bi bi-arrow-repeat text-muted" title="Wiederkehrend (Serie)"></i><?php endif; ?>
                    </div>
                    <small class="text-muted">
                        <i class="bi bi-calendar3"></i>
                        <?php echo TerminZeitraum::datum($a['start_datum'], $a['ende_datum'], $a['ganztaegig']); ?>
                        &nbsp;<?php echo TerminZeitraum::zeit($a['start_datum'], $a['ende_datum'], $a['ganztaegig']); ?>
                    </small>
                    <?php if (!empty($a['formation_name'])): ?>
                    <div class="mt-1">
                        <span class="badge" style="background-color:<?php echo htmlspecialchars($a['formation_farbe']); ?>;color:#fff;font-size:10px">
                            <?php echo htmlspecialchars($a['formation_kuerzel'] ?: $a['formation_name']); ?>
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
                <!-- Spalte 2: 3 Buttons -->
                <?php if (!empty($a['akm_gemeldet_am'])): ?>
                <span class="text-muted small" title="An die AKM gemeldet, Anwesenheit nicht mehr änderbar"><i class="bi bi-lock-fill"></i> AKM gemeldet</span>
                <?php elseif ($meineMitgliedId): ?>
                <div class="flex-shrink-0">
                    <div class="btn-group anwesenheit-buttons"
                         data-ausrueckung-id="<?php echo $a['id']; ?>"
                         data-mein-status="<?php echo htmlspecialchars($meinStatus ?? ''); ?>">
                        <button type="button"
                            class="btn btn-anwesenheit btn-sm <?php echo $abgestimmt && $meinStatus !== 'zugesagt' ? 'btn-outline-success dimmed' : 'btn-success'; ?>"
                            data-status="zugesagt" title="Ja">
                            <i class="bi bi-check-lg"></i>
                        </button>
                        <button type="button"
                            class="btn btn-anwesenheit btn-sm <?php echo $abgestimmt && $meinStatus !== 'ungewiss' ? 'btn-outline-warning dimmed' : 'btn-warning'; ?>"
                            data-status="ungewiss" title="Ungewiss">
                            <i class="bi bi-question-lg"></i>
                        </button>
                        <button type="button"
                            class="btn btn-anwesenheit btn-sm <?php echo $abgestimmt && $meinStatus !== 'abgesagt' ? 'btn-outline-danger dimmed' : 'btn-danger'; ?>"
                            data-status="abgesagt" title="Nein">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>
                <?php else: ?>
                <div class="flex-shrink-0"
                     data-bs-toggle="tooltip" data-bs-placement="left"
                     title="Du bist mit keinem Mitglied verknüpft. Nur aktive Mitglieder können Abstimmen!">
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-success opacity-25" disabled><i class="bi bi-check-lg"></i></button>
                        <button type="button" class="btn btn-warning opacity-25" disabled><i class="bi bi-question-lg"></i></button>
                        <button type="button" class="btn btn-danger opacity-25" disabled><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Modal: Grund für Absage -->
<div class="modal fade" id="absageModal" tabindex="-1" aria-labelledby="absageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="absageModalLabel">
                    <i class="bi bi-x-circle"></i> Absagegrund
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3">Möchtest du einen Grund für deine Absage angeben? (optional)</p>
                <input type="text" class="form-control" id="absage-grund-input"
                       placeholder="z.B. Urlaub, Krankheit, anderer Termin ...">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x"></i> Abbrechen
                </button>
                <button type="button" class="btn btn-danger" id="absage-bestaetigen">
                    <i class="bi bi-check-lg"></i> Absage speichern
                </button>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<style>
[data-bs-target="#filterBereich"] .filter-pfeil { transition: transform .2s; }
[data-bs-target="#filterBereich"]:not(.collapsed) .filter-pfeil { transform: rotate(180deg); }
.btn-anwesenheit.dimmed {
    opacity: 0.35;
}
.btn-anwesenheit {
    transition: all 0.15s ease;
}

@media (max-width: 767.98px) {
    .btn-anwesenheit {
        padding: 0.45rem 0.7rem;
        font-size: 1.05rem;
    }
}
</style>

<script>
$(document).ready(function() {
    // Tooltips initialisieren
    $('[data-bs-toggle="tooltip"]').tooltip();

    $('#ausrueckungenTable').DataTable({
        order: [[0, 'asc']]
    });

    const statusMap = {
        'zugesagt': { solid: 'btn-success',  outline: 'btn-outline-success'  },
        'ungewiss': { solid: 'btn-warning',  outline: 'btn-outline-warning'  },
        'abgesagt': { solid: 'btn-danger',   outline: 'btn-outline-danger'   }
    };

    // Pending-Absage zwischenspeichern bis Modal bestätigt wird
    let pendingAbsage = null;

    function updateButtons(gruppe, neuerStatus) {
        gruppe.find('.btn-anwesenheit').each(function() {
            const b = $(this);
            const s = b.data('status');
            const colors = statusMap[s];
            b.removeClass('btn-success btn-warning btn-danger btn-outline-success btn-outline-warning btn-outline-danger dimmed');
            if (s === neuerStatus) {
                b.addClass(colors.solid);
            } else {
                b.addClass(colors.outline + ' dimmed');
            }
        });
    }

    function updateZaehler(ausrueckungId, alterStatus, neuerStatus) {
        const zaehler = $('.anwesenheit-zaehler[data-ausrueckung-id="' + ausrueckungId + '"]');
        if (!zaehler.length) return;

        if (alterStatus && (statusMap[alterStatus] || alterStatus === 'keine_antwort')) {
            const altSpan = zaehler.find('[data-typ="' + alterStatus + '"]');
            const altVal = parseInt(altSpan.text().replace(/[^0-9]/g, '')) || 0;
            if (altVal > 0) altSpan.text(altSpan.text().replace(/[0-9]+/, altVal - 1));
        }
        const neuSpan = zaehler.find('[data-typ="' + neuerStatus + '"]');
        const neuVal = parseInt(neuSpan.text().replace(/[^0-9]/g, '')) || 0;
        neuSpan.text(neuSpan.text().replace(/[0-9]+/, neuVal + 1));
    }

    function speichern(ausrueckungId, alterStatus, neuerStatus, grund) {
        updateButtons(
            $('.anwesenheit-buttons[data-ausrueckung-id="' + ausrueckungId + '"]'),
            neuerStatus
        );
        updateZaehler(ausrueckungId, alterStatus, neuerStatus);
        $('.anwesenheit-buttons[data-ausrueckung-id="' + ausrueckungId + '"]').data('mein-status', neuerStatus);

        fetch('api/anwesenheit_setzen.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'ausrueckung_id=' + ausrueckungId
                + '&status=' + encodeURIComponent(neuerStatus)
                + '&grund=' + encodeURIComponent(grund || '')
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                // z. B. inzwischen an die AKM gemeldet: Anzeige wieder auf den gespeicherten Stand bringen
                showToast(data.message || 'Nicht gespeichert', 'danger');
                setTimeout(() => location.reload(), 3000);
            } else {
                window.bmvAbgleichBald?.();
            }
        })
        .catch(err => console.error('Netzwerkfehler:', err));
    }

    $(document).on('click', '.btn-anwesenheit', function() {
        const btn = $(this);
        const gruppe = btn.closest('.anwesenheit-buttons');
        const ausrueckungId = gruppe.data('ausrueckung-id');
        const neuerStatus = btn.data('status');
        const alterStatus = gruppe.data('mein-status') || '';

        if (neuerStatus === alterStatus) return;

        if (neuerStatus === 'abgesagt') {
            // Modal öffnen, Absage erst nach Bestätigung speichern
            pendingAbsage = { ausrueckungId, alterStatus };
            $('#absage-grund-input').val('');
            $('#absageModal').modal('show');
            // Focus ins Textfeld setzen
            $('#absageModal').one('shown.bs.modal', function() {
                $('#absage-grund-input').trigger('focus');
            });
        } else {
            speichern(ausrueckungId, alterStatus, neuerStatus, '');
        }
    });

    // Modal: Absage bestätigen
    $('#absage-bestaetigen').on('click', function() {
        if (!pendingAbsage) return;
        const grund = $('#absage-grund-input').val().trim();
        speichern(pendingAbsage.ausrueckungId, pendingAbsage.alterStatus, 'abgesagt', grund);
        pendingAbsage = null;
        $('#absageModal').modal('hide');
    });

    // Enter im Grundfeld = Bestätigen
    $('#absage-grund-input').on('keydown', function(e) {
        if (e.key === 'Enter') $('#absage-bestaetigen').trigger('click');
    });

    // Modal abgebrochen → kein Status ändern
    $('#absageModal').on('hidden.bs.modal', function() {
        pendingAbsage = null;
    });
});
</script>