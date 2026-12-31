<?php
// protokoll.php – Protokoll „Wer hat was gemacht?“ (nur Administratoren): Filter, Download als Log-Datei, Aufbewahrung
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
if (!Session::isAdmin()) {
    Session::setFlashMessage('danger', 'Das Protokoll sehen nur Administratoren.');
    header('Location: index.php');
    exit;
}
$db = Database::getInstance();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'aufbewahrung') {
    $tage = max(30, min(3650, (int)($_POST['tage'] ?? 365)));
    $db->execute("INSERT INTO einstellungen (schluessel, wert, beschreibung) VALUES ('protokoll_tage', ?, 'Protokoll: Einträge so viele Tage aufbewahren')
                  ON DUPLICATE KEY UPDATE wert = VALUES(wert)", [(string)$tage]);
    $geloescht = Protokoll::aufraeumen();
    Session::setFlashMessage('success', "Einträge werden $tage Tage aufbewahrt." . ($geloescht ? " $geloescht ältere Einträge gelöscht." : ''));
    header('Location: protokoll.php');
    exit;
}

$datum = fn($w, $standard) => (is_string($w) && DateTime::createFromFormat('Y-m-d', $w)) ? $w : $standard;
$f = [
    'von'      => $datum($_GET['von'] ?? null, date('Y-m-d', strtotime('-30 days'))),
    'bis'      => $datum($_GET['bis'] ?? null, date('Y-m-d')),
    'benutzer' => (int)($_GET['benutzer'] ?? 0),
    'bereich'  => (string)($_GET['bereich'] ?? ''),
    'suche'    => mb_substr(trim((string)($_GET['suche'] ?? '')), 0, 100),
];
$max = 5000;
$eintraege = Protokoll::liste($f, $max);

// Download als Log-Datei (CSV, öffnet in Excel)
if (isset($_GET['download'])) {
    Protokoll::ereignis('export', 'Protokoll heruntergeladen (' . count($eintraege) . ' Einträge, ' . $f['von'] . ' bis ' . $f['bis'] . ')');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="protokoll_' . $f['von'] . '_' . $f['bis'] . '.csv"');
    header('Cache-Control: private, no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Zeit', 'Benutzer', 'Bereich', 'Was', 'Seite', 'Aktion', 'IP-Adresse'], ';', '"', '');
    foreach ($eintraege as $e) {
        fputcsv($out, [date('d.m.Y H:i:s', strtotime($e['erstellt_am'])), $e['wer'] ?? '', $e['modul'] ?? '', $e['beschreibung'] ?? '',
                       $e['seite'] ?? '', Protokoll::aktionText($e), $e['ip_adresse'] ?? ''], ';', '"', '');
    }
    fclose($out);
    exit;
}

$benutzerListe = $db->fetchAll("SELECT DISTINCT l.benutzer_id AS id, COALESCE(b.benutzername, l.benutzername) AS name
                                FROM aktivitaetslog l LEFT JOIN benutzer b ON b.id = l.benutzer_id
                                WHERE l.benutzer_id IS NOT NULL ORDER BY name");
$bereiche = array_column($db->fetchAll("SELECT DISTINCT modul FROM aktivitaetslog WHERE modul IS NOT NULL AND modul <> '' ORDER BY modul"), 'modul');
$tage = Protokoll::aufbewahrungTage();
$gesamt = (int)$db->fetchOne("SELECT COUNT(*) AS n FROM aktivitaetslog")['n'];
$farbe = fn($e) => match (true) {
    str_starts_with((string)$e['aktion'], 'login_fehl') => 'danger',
    in_array($e['aktion'], ['login', 'logout'], true) => 'secondary',
    $e['aktion'] === 'export' => 'warning',
    str_contains((string)$e['beschreibung'], 'gelöscht') => 'danger',
    default => 'primary',
};

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <h1 class="h2 mb-0"><i class="bi bi-journal-text"></i> Protokoll</h1>
    <a href="?<?php echo htmlspecialchars(http_build_query(array_filter($f) + ['download' => 1])); ?>" class="btn btn-outline-secondary">
        <i class="bi bi-download"></i> Als Log-Datei herunterladen
    </a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end" id="protokollFilter">
            <div class="col-6 col-md-2">
                <label class="form-label" for="von">Von</label>
                <input type="date" class="form-control" id="von" name="von" value="<?php echo htmlspecialchars($f['von']); ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="bis">Bis</label>
                <input type="date" class="form-control" id="bis" name="bis" value="<?php echo htmlspecialchars($f['bis']); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="benutzer">Benutzer</label>
                <select class="form-select" id="benutzer" name="benutzer">
                    <option value="">Alle</option>
                    <?php foreach ($benutzerListe as $b): ?>
                    <option value="<?php echo (int)$b['id']; ?>" <?php echo $f['benutzer'] === (int)$b['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)$b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="bereich">Bereich</label>
                <select class="form-select" id="bereich" name="bereich">
                    <option value="">Alle</option>
                    <?php foreach ($bereiche as $b): ?>
                    <option value="<?php echo htmlspecialchars($b); ?>" <?php echo $f['bereich'] === $b ? 'selected' : ''; ?>><?php echo htmlspecialchars($b); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="suche">Suche</label>
                <input type="search" class="form-control" id="suche" name="suche" value="<?php echo htmlspecialchars($f['suche']); ?>" placeholder="Name, Aktion, IP …">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button class="btn btn-primary w-100" title="Filtern"><i class="bi bi-funnel"></i></button>
                <a href="protokoll.php" class="btn btn-outline-secondary" title="Zurücksetzen"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <p class="small text-muted">
            <?php echo count($eintraege); ?> Einträge<?php echo count($eintraege) >= $max ? ' (die neuesten ' . $max . ' – Zeitraum eingrenzen)' : ''; ?>
            · insgesamt <?php echo $gesamt; ?> gespeichert
        </p>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle" id="protokollTabelle">
                <thead>
                    <tr><th>Zeit</th><th>Benutzer</th><th>Bereich</th><th>Was</th><th class="d-none d-lg-table-cell">Seite</th><th class="d-none d-lg-table-cell">IP-Adresse</th></tr>
                </thead>
                <tbody>
                <?php foreach ($eintraege as $e): ?>
                    <tr>
                        <td class="text-nowrap" data-order="<?php echo htmlspecialchars($e['erstellt_am']); ?>"><?php echo date('d.m.Y H:i:s', strtotime($e['erstellt_am'])); ?></td>
                        <td><?php echo $e['wer'] !== null ? htmlspecialchars((string)$e['wer']) : '<span class="text-muted">–</span>'; ?></td>
                        <td><span class="badge bg-<?php echo $farbe($e); ?>-subtle text-<?php echo $farbe($e); ?>-emphasis border"><?php echo htmlspecialchars((string)($e['modul'] ?: Protokoll::aktionText($e))); ?></span></td>
                        <td><?php echo htmlspecialchars((string)($e['beschreibung'] ?: Protokoll::aktionText($e))); ?></td>
                        <td class="small text-muted d-none d-lg-table-cell"><?php echo htmlspecialchars((string)($e['aktion'] ?? '')); ?></td>
                        <td class="small text-muted d-none d-lg-table-cell"><?php echo htmlspecialchars((string)($e['ip_adresse'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="bi bi-gear"></i> Aufbewahrung</h5></div>
    <div class="card-body">
        <form method="POST" class="row g-2 align-items-end">
            <input type="hidden" name="aktion" value="aufbewahrung">
            <div class="col-md-3">
                <label class="form-label" for="tage">Einträge aufbewahren (Tage)</label>
                <input type="number" class="form-control" id="tage" name="tage" min="30" max="3650" value="<?php echo $tage; ?>">
            </div>
            <div class="col-md-2"><button class="btn btn-primary w-100"><i class="bi bi-save"></i> Speichern</button></div>
            <div class="col-md-7 small text-muted">
                Ältere Einträge werden automatisch gelöscht. Mitgeschrieben wird, <strong>wer</strong> wann <strong>was</strong> geändert,
                gelöscht, exportiert oder gesendet hat und wer sich angemeldet hat – keine Inhalte und keine Passwörter.
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<script>
$(function () {
    $('#protokollTabelle').DataTable({
        order: [[0, 'desc']],
        pageLength: 50,
        searching: false,
        dom: '<"row align-items-center mb-2"<"col-auto"l>><"table-responsive"t><"row align-items-center mt-2"<"col-sm-5"i><"col-sm-7"p>>'
    });
    document.querySelectorAll('#protokollFilter select, #protokollFilter input[type=date]').forEach(feld =>
        feld.addEventListener('change', () => document.getElementById('protokollFilter').submit()));
});
</script>
