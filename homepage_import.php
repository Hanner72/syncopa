<?php
// homepage_import.php – Bisherige Homepage (Bauart „mvp“: PHP mit SQLite) in das Homepage-Modul übernehmen (nur Administratoren)
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
if (!Session::isAdmin()) {
    Session::setFlashMessage('danger', 'Die Übernahme darf nur ein Administrator machen.');
    header('Location: homepage_einstellungen.php');
    exit;
}

const HP_IMPORT_TEILE = ['einstellungen' => 'Einstellungen & Logo', 'seiten' => 'Seiten', 'galerien' => 'Galerien mit Bildern', 'chronik' => 'Chronik',
                         'videos' => 'Videos', 'aufnahmen' => 'Aufnahmen', 'termine' => 'Öffentliche Termine', 'musiker' => 'Musiker-Seite'];

/** Ordner neben Syncopa bzw. neben dem Hauptordner, in denen eine bisherige Homepage liegt */
function hpImportKandidaten(): array {
    $treffer = [];
    foreach ([dirname(BASE_PATH), dirname(BASE_PATH, 2)] as $basis) {
        foreach (glob($basis . '/*/data/.ht.sqlite') ?: [] as $f) $treffer[] = dirname($f, 2);
    }
    return array_values(array_unique($treffer));
}

$ordner = trim((string)($_POST['ordner'] ?? $_GET['ordner'] ?? ''));
$vorschau = null;
$fehler = null;
if ($ordner !== '') {
    // Nur Ordner aus der Suche oder ein vollständiger Pfad mit Homepage-Datenbank; keine Pfade mit ..
    if (str_contains($ordner, '..') || !str_starts_with($ordner, '/')) {
        $fehler = 'Bitte den vollständigen Pfad des Ordners angeben (z. B. /var/www/html/homepage).';
    } else {
        try {
            $import = new HomepageImport($ordner);
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'uebernehmen') {
                $teile = array_values(array_intersect(array_keys(HP_IMPORT_TEILE), (array)($_POST['teile'] ?? [])));
                if (!$teile) throw new RuntimeException('Bitte mindestens einen Bereich wählen.');
                $e = $import->ausfuehren($teile);
                $text = 'Übernommen: ' . $e['galerien'] . ' Galerien mit ' . $e['bilder'] . ' Bildern, ' . $e['chronik'] . ' Chronik-Einträge, '
                      . $e['register'] . ' Register, ' . $e['musiker_fotos'] . ' Musiker-Fotos, '
                      . $e['videos'] . ' Videos, ' . $e['aufnahmen'] . ' Aufnahmen, ' . $e['seiten'] . ' Seiten, '
                      . $e['termine_neu'] . ' Termine neu, ' . $e['termine_zugeordnet'] . ' vorhandenen Terminen zugeordnet, '
                      . $e['dateien'] . ' Dateien kopiert.';
                if ($e['fehlende_dateien']) $text .= ' ' . count($e['fehlende_dateien']) . ' Dateien fehlten in der bisherigen Homepage.';
                Session::setFlashMessage('success', $text);
                header('Location: homepage_einstellungen.php');
                exit;
            }
            $vorschau = $import->vorschau();
        } catch (\Throwable $ex) {
            $fehler = $ex->getMessage();
        }
    }
}
if ($fehler) Session::setFlashMessage('danger', $fehler);
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

include 'includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h2 mb-0"><i class="bi bi-box-arrow-in-down"></i> Bisherige Homepage übernehmen</h1>
    <a href="homepage_einstellungen.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Zurück</a>
</div>

<div class="card mb-3"><div class="card-body">
    <p class="small text-muted mb-2">
        Übernimmt eine bisherige Vereins-Homepage der Bauart „PHP mit SQLite“ (Ordner mit <code>data/.ht.sqlite</code> und <code>uploads/</code>):
        Einstellungen und Logo, Seiten, Galerien mit allen Bildern, Chronik, Videos, Aufnahmen und die öffentlichen Termine.
        Die bisherige Homepage wird nur gelesen, Dateien werden kopiert. Mehrfaches Übernehmen legt nichts doppelt an.
    </p>
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-8">
            <label class="form-label">Ordner der bisherigen Homepage</label>
            <input class="form-control font-monospace" name="ordner" value="<?php echo $h($ordner); ?>" list="hpKandidaten" placeholder="/var/www/html/homepage">
            <datalist id="hpKandidaten"><?php foreach (hpImportKandidaten() as $k): ?><option value="<?php echo $h($k); ?>"><?php endforeach; ?></datalist>
        </div>
        <div class="col-md-4"><button class="btn btn-outline-primary w-100"><i class="bi bi-search"></i> Prüfen</button></div>
    </form>
    <?php if (!$ordner && ($k = hpImportKandidaten())): ?>
    <div class="small mt-2">Gefunden: <?php foreach ($k as $pfad): ?><a href="?ordner=<?php echo urlencode($pfad); ?>" class="me-2"><code><?php echo $h($pfad); ?></code></a><?php endforeach; ?></div>
    <?php endif; ?>
</div></div>

<?php if ($vorschau):
    $neu = array_filter($vorschau['termine'], fn($t) => !$t['treffer']);
    $zugeordnet = count($vorschau['termine']) - count($neu);
    $kuenftig = count(array_filter($neu, fn($t) => $t['kuenftig'])); ?>
<form method="POST">
    <input type="hidden" name="ordner" value="<?php echo $h($ordner); ?>">
    <input type="hidden" name="aktion" value="uebernehmen">
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card h-100"><div class="card-header"><h5 class="mb-0">Was übernommen wird</h5></div><div class="card-body">
                <?php $zahlen = ['einstellungen' => 'Leitspruch, Adresse, Kontakt, Links, Radio, Logo (Farben aus dem Logo)', 'seiten' => $vorschau['seiten'] . ' Seiten',
                    'galerien' => $vorschau['galerien'] . ' Galerien (' . $vorschau['galerien_neu'] . ' neu) mit ' . $vorschau['bilder'] . ' Bildern',
                    'chronik' => $vorschau['chronik'] . ' Einträge', 'videos' => $vorschau['videos'] . ' Videos', 'aufnahmen' => $vorschau['aufnahmen'] . ' MP3-Dateien',
                    'termine' => count($vorschau['termine']) . ' öffentliche (' . count($neu) . ' neu, davon ' . $kuenftig . ' kommende; ' . $zugeordnet . ' schon in Syncopa)',
                    'musiker' => $vorschau['register'] . ' Register mit Foto, ' . count($vorschau['funktionen']['gefunden']) . ' Funktionäre (Reihenfolge)'
                        . ($vorschau['funktionen']['fehlt'] ? ' – ohne BMV-Gegenstück: ' . implode(', ', $vorschau['funktionen']['fehlt']) : '')
                        . ', ' . $vorschau['musiker_fotos'] . ' Fotos zu Mitgliedern (gleicher Name)']; ?>
                <?php foreach (HP_IMPORT_TEILE as $k => $n): ?>
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="teile[]" value="<?php echo $k; ?>" id="t_<?php echo $k; ?>" checked>
                    <label class="form-check-label" for="t_<?php echo $k; ?>"><strong><?php echo $h($n); ?></strong><br><span class="small text-muted"><?php echo $h($zahlen[$k]); ?></span></label></div>
                <?php endforeach; ?>
                <div class="small text-muted mt-3">
                    Dateien: rund <?php echo (int)$vorschau['megabyte']; ?> MB werden nach <code>uploads/homepage/</code> kopiert.<br>
                    Nicht übernommen: <?php echo (int)$vorschau['termine_intern']; ?> interne Termine (z. B. Proben – diese bitte in Syncopa als Ausrückungen pflegen),
                    Musiker-Kalender-Links und Benutzer der bisherigen Homepage.
                </div>
                <button class="btn btn-primary mt-3" onclick="this.disabled=true;this.innerHTML='<span class=&quot;spinner-border spinner-border-sm&quot;></span> Wird übernommen …';this.form.submit();">
                    <i class="bi bi-box-arrow-in-down"></i> Übernehmen</button>
            </div></div>
        </div>
        <div class="col-lg-7">
            <div class="card h-100"><div class="card-header"><h5 class="mb-0">Termine</h5></div>
                <div class="table-responsive" style="max-height:520px">
                <table class="table table-sm mb-0">
                    <thead class="sticky-top bg-body"><tr><th>Datum</th><th>Titel</th><th>Wird</th></tr></thead>
                    <tbody>
                    <?php foreach (array_reverse($vorschau['termine']) as $t): ?>
                        <tr class="<?php echo $t['treffer'] ? 'table-info' : ''; ?>">
                            <td class="small text-nowrap"><?php echo $h(date('d.m.Y', strtotime($t['alt']['starts_at']))); ?></td>
                            <td class="small"><?php echo $h($t['alt']['title']); ?></td>
                            <td class="small text-nowrap"><?php if ($t['treffer']): ?>zugeordnet: „<?php echo $h($t['treffer']['titel']); ?>“
                                <?php else: ?><?php echo $t['ziel']['tabelle'] === 'kalender_termine' ? 'Kalender-Termin' : 'Ausrückung (' . $h($t['ziel']['typ']) . ')'; ?><?php echo $t['kuenftig'] ? ' <span class="badge bg-success">kommend</span>' : ''; ?><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>
</form>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
