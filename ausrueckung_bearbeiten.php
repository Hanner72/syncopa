<?php
// ausrueckung_bearbeiten.php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();

$ausrueckungObj = new Ausrueckung();
$notenObj = new Noten();
$formationObj = new Formation();
$db = Database::getInstance();

// Verfügbare Formationen für Dropdown
if (Session::isAdmin()) {
    $alleFormationen = $formationObj->getAll(true);
} else {
    $fids = Session::getFormationIds();
    $alleFormationen = [];
    foreach ($fids as $fid) {
        $f = $formationObj->getById($fid);
        if ($f && $f['aktiv']) $alleFormationen[] = $f;
    }
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$isEdit = !empty($id);

if ($isEdit) {
    Session::requirePermission('ausrueckungen', 'schreiben');
    $ausrueckung = $ausrueckungObj->getById($id);
    if (!$ausrueckung) {
        Session::setFlashMessage('danger', 'Ausrückung nicht gefunden');
        header('Location: ausrueckungen.php');
        exit;
    }
} else {
    Session::requirePermission('ausrueckungen', 'schreiben');
    $ausrueckung = [];
}

// Formular verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'formation_id'   => !empty($_POST['formation_id']) ? (int)$_POST['formation_id'] : null,
        'titel'          => $_POST['titel'],
        'beschreibung'   => $_POST['beschreibung'] ?? null,
        'typ'            => $_POST['typ'],
        'start_datum'    => $_POST['start_datum'],
        'ende_datum'     => $_POST['ende_datum'] ?? null,
        'ganztaegig'     => isset($_POST['ganztaegig']) ? 1 : 0,
        'ort'            => $_POST['ort'] ?? null,
        'adresse'        => $_POST['adresse'] ?? null,
        'treffpunkt'     => $_POST['treffpunkt'] ?? null,
        'treffpunkt_zeit' => $_POST['treffpunkt_zeit'] ?? null,
        'uniform'        => isset($_POST['uniform']) ? 1 : 0,
        'notizen'        => $_POST['notizen'] ?? null,
        'status'         => $_POST['status'] ?? 'geplant'
    ];
    
    try {
        $rhythmus = (string)($_POST['wiederholung'] ?? '');
        if ($isEdit) {
            if (!empty($ausrueckung['serie_id']) && ($_POST['serie_umfang'] ?? '') === 'folgende') {
                // Serie: diese und alle folgenden Ausrückungen ändern
                $ids = $ausrueckungObj->serieBearbeiten($id, $data);
                Session::setFlashMessage('success', count($ids) . ' Ausrückungen der Serie aktualisiert');
            } else {
                $ausrueckungObj->update($id, $data);
                $ids = [$id];
                Session::setFlashMessage('success', 'Ausrückung erfolgreich aktualisiert');
            }
        } elseif ($rhythmus !== '') {
            // Neue Serie: jede Wiederholung wird eine eigene Ausrückung
            if (empty($_POST['wiederholung_bis'])) throw new InvalidArgumentException('Bitte angeben, bis wann die Ausrückung wiederholt wird.');
            $ids = $ausrueckungObj->serieAnlegen($data, $rhythmus, (string)$_POST['wiederholung_bis']);
            $id = $ids[0];
            Session::setFlashMessage('success', count($ids) . ' Ausrückungen angelegt (' . Ausrueckung::RHYTHMEN[$rhythmus] . ')');
        } else {
            $id = $ausrueckungObj->create($data);
            $ids = [$id];
            Session::setFlashMessage('success', 'Ausrückung erfolgreich erstellt');
        }
        // Angaben für den BMV-Jahresbericht
        $anlass = $_POST['bmv_anlass'] ?? '';
        $anlass = isset(BmvJahresbericht::ANLAESSE[$anlass]) || isset(BmvJahresbericht::ANLAESSE_EXTRA[$anlass]) ? $anlass : null;
        $probenart = isset(BmvJahresbericht::PROBENARTEN[$_POST['probenart'] ?? '']) ? $_POST['probenart'] : null;
        if ($data['typ'] === 'Probe') { $anlass = null; } else { $probenart = null; }
        foreach ($ids as $aid) {
            Database::getInstance()->execute("UPDATE ausrueckungen SET bmv_anlass = ?, probenart = ? WHERE id = ?", [$anlass, $probenart, (int)$aid]);
            // Homepage: nur wenn das Häkchen angezeigt wurde (Modul aktiv)
            if (isset($_POST['homepage_feld'])) {
                Database::getInstance()->execute("UPDATE ausrueckungen SET homepage = ? WHERE id = ?", [isset($_POST['homepage']) ? 1 : 0, (int)$aid]);
            }
        }
        header('Location: ausrueckung_detail.php?id=' . $id);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
        // Eingaben behalten (neue Ausrückung)
        if (!$isEdit) $ausrueckung = $data + ['homepage' => isset($_POST['homepage']) ? 1 : 0];
    }
}

// Serie: Rhythmus und wie viele Termine ab diesem folgen
$serie = $isEdit ? $ausrueckungObj->serie(isset($ausrueckung['serie_id']) ? (int)$ausrueckung['serie_id'] : null) : null;
$serieFolgende = $serie ? count($ausrueckungObj->serieFolgende((int)$id)) : 0;

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2">
        <i class="bi bi-flag"></i> <?php echo $isEdit ? 'Ausrückung bearbeiten' : 'Neue Ausrückung'; ?>
    </h1>
    <a href="ausrueckungen.php" class="btn btn-secondary">
        <i class="bi bi-arrow-left"></i> Zurück
    </a>
</div>

<?php if (isset($error)): ?>
<div class="alert alert-danger">
    <i class="bi bi-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" class="needs-validation" novalidate>
            <div class="row">
                <!-- Titel -->
                <div class="col-md-8 mb-3">
                    <label for="titel" class="form-label">Titel *</label>
                    <input type="text" class="form-control" id="titel" name="titel" 
                           value="<?php echo htmlspecialchars($ausrueckung['titel'] ?? ''); ?>" required>
                </div>
                
                <!-- Typ -->
                <div class="col-md-4 mb-3">
                    <label for="typ" class="form-label">Typ *</label>
                    <select class="form-select" id="typ" name="typ" required>
                        <option value="">Bitte wählen</option>
                        <option value="Probe" <?php echo ($ausrueckung['typ'] ?? '') === 'Probe' ? 'selected' : ''; ?>>Probe</option>
                        <option value="Konzert" <?php echo ($ausrueckung['typ'] ?? '') === 'Konzert' ? 'selected' : ''; ?>>Konzert</option>
                        <option value="Ausrückung" <?php echo ($ausrueckung['typ'] ?? '') === 'Ausrückung' ? 'selected' : ''; ?>>Ausrückung</option>
                        <option value="Fest" <?php echo ($ausrueckung['typ'] ?? '') === 'Fest' ? 'selected' : ''; ?>>Fest</option>
                        <option value="Wertung" <?php echo ($ausrueckung['typ'] ?? '') === 'Wertung' ? 'selected' : ''; ?>>Wertung</option>
                        <option value="Sonstiges" <?php echo ($ausrueckung['typ'] ?? '') === 'Sonstiges' ? 'selected' : ''; ?>>Sonstiges</option>
                    </select>
                </div>
            </div>
            
            <?php if (!empty($alleFormationen)): ?>
            <div class="mb-3">
                <label for="formation_id" class="form-label">Formation</label>
                <select class="form-select" id="formation_id" name="formation_id">
                    <?php if (Session::isAdmin()): ?>
                    <option value="">– Alle Formationen –</option>
                    <?php endif; ?>
                    <?php
                    $selFormationId = $ausrueckung['formation_id'] ?? Session::getFormationId();
                    foreach ($alleFormationen as $f):
                    ?>
                    <option value="<?php echo $f['id']; ?>"
                        <?php echo $selFormationId == $f['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($f['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Nur Mitglieder dieser Formation werden zur Anwesenheit eingeladen.</div>
            </div>
            <?php endif; ?>

            <!-- BMV-Jahresbericht -->
            <div class="row">
                <div class="col-md-8 mb-3" id="bmv-anlass-feld">
                    <label for="bmv_anlass" class="form-label">BMV-Anlass <span class="text-muted small">(für den Jahresbericht)</span></label>
                    <select class="form-select" id="bmv_anlass" name="bmv_anlass">
                        <option value="">automatisch aus dem Typ</option>
                        <optgroup label="Ausrückung">
                        <?php foreach (BmvJahresbericht::ANLAESSE as $av => $al): ?>
                        <option value="<?php echo $av; ?>" <?php echo ($ausrueckung['bmv_anlass'] ?? '') === $av ? 'selected' : ''; ?>><?php echo htmlspecialchars($al); ?></option>
                        <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="Sonstiges">
                        <?php foreach (BmvJahresbericht::ANLAESSE_EXTRA as $av => $al): ?>
                        <option value="<?php echo $av; ?>" <?php echo ($ausrueckung['bmv_anlass'] ?? '') === $av ? 'selected' : ''; ?>><?php echo htmlspecialchars($al); ?></option>
                        <?php endforeach; ?>
                        </optgroup>
                    </select>
                    <div class="form-text" id="bmv-anlass-hinweis"></div>
                </div>
                <div class="col-md-4 mb-3" id="probenart-feld">
                    <label for="probenart" class="form-label">Probenart</label>
                    <select class="form-select" id="probenart" name="probenart">
                        <?php foreach (BmvJahresbericht::PROBENARTEN as $pv => $pl): ?>
                        <option value="<?php echo $pv; ?>" <?php echo ($ausrueckung['probenart'] ?? 'voll') === $pv ? 'selected' : ''; ?>><?php echo $pl; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <script>
            (function () {
                var typ = document.getElementById('typ'), standard = <?php echo json_encode(array_map(fn($t) => BmvJahresbericht::ANLAESSE[BmvJahresbericht::anlassStandard($t)] ?? '', ['Konzert' => 'Konzert', 'Ausrückung' => 'Ausrückung', 'Fest' => 'Fest', 'Wertung' => 'Wertung', 'Sonstiges' => 'Sonstiges']), JSON_UNESCAPED_UNICODE); ?>;
                function zeigen() {
                    var probe = typ.value === 'Probe';
                    document.getElementById('bmv-anlass-feld').style.display = probe || !typ.value ? 'none' : '';
                    document.getElementById('probenart-feld').style.display = probe ? '' : 'none';
                    document.getElementById('bmv-anlass-hinweis').textContent = standard[typ.value] ? 'Automatisch: „' + standard[typ.value] + '“' : '';
                }
                typ.addEventListener('change', zeigen); zeigen();
            })();
            </script>

            <div class="row">
                <!-- Start Datum/Zeit -->
                <div class="col-md-6 mb-3">
                    <label for="start_datum" class="form-label">Start Datum/Zeit *</label>
                    <input type="datetime-local" class="form-control" id="start_datum" name="start_datum" 
                           value="<?php echo isset($ausrueckung['start_datum']) ? date('Y-m-d\TH:i', strtotime($ausrueckung['start_datum'])) : ''; ?>" required>
                </div>
                
                <!-- Ende Datum/Zeit -->
                <div class="col-md-6 mb-3">
                    <label for="ende_datum" class="form-label">Ende Datum/Zeit</label>
                    <input type="datetime-local" class="form-control" id="ende_datum" name="ende_datum" 
                           value="<?php echo isset($ausrueckung['ende_datum']) ? date('Y-m-d\TH:i', strtotime($ausrueckung['ende_datum'])) : ''; ?>">
                </div>
            </div>
            
            <div class="row">
                <!-- Status -->
                <div class="col-md-4 mb-3">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="geplant" <?php echo ($ausrueckung['status'] ?? 'geplant') === 'geplant' ? 'selected' : ''; ?>>Geplant</option>
                        <option value="bestaetigt" <?php echo ($ausrueckung['status'] ?? '') === 'bestaetigt' ? 'selected' : ''; ?>>Bestätigt</option>
                        <option value="abgesagt" <?php echo ($ausrueckung['status'] ?? '') === 'abgesagt' ? 'selected' : ''; ?>>Abgesagt</option>
                    </select>
                </div>
                
                <!-- Checkboxen -->
                <div class="col-md-8 mb-3">
                    <label class="form-label d-block">Optionen</label>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="ganztaegig" name="ganztaegig" 
                               <?php echo ($ausrueckung['ganztaegig'] ?? 0) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="ganztaegig">Ganztägig</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="uniform" name="uniform" 
                               <?php echo ($ausrueckung['uniform'] ?? 1) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="uniform">Uniform erforderlich</label>
                    </div>
                    <?php if (Homepage::aktiv()):
                        $hpWert = isset($ausrueckung['homepage']) ? (int)$ausrueckung['homepage'] : Homepage::standardFuerTyp($ausrueckung['typ'] ?? 'Ausrückung'); ?>
                    <div class="form-check form-check-inline">
                        <input type="hidden" name="homepage_feld" value="1">
                        <input class="form-check-input" type="checkbox" id="homepage" name="homepage" value="1" <?php echo $hpWert ? 'checked' : ''; ?>
                               data-neu="<?php echo isset($ausrueckung['id']) ? 0 : 1; ?>">
                        <label class="form-check-label" for="homepage" title="Erscheint öffentlich auf der Vereins-Homepage (ohne Notizen)">
                            <i class="bi bi-globe"></i> Auf der Homepage zeigen
                        </label>
                    </div>
                    <script>
                    // Neue Ausrückung: Häkchen folgt dem Typ (Konzert, Fest … ja; Probe nein), bis man es selbst ändert
                    (function () {
                        var box = document.getElementById('homepage'), typ = document.getElementById('typ');
                        if (!box || !typ || box.dataset.neu !== '1') return;
                        var selbst = false;
                        box.addEventListener('change', function () { selbst = true; });
                        typ.addEventListener('change', function () {
                            if (!selbst) box.checked = ['Konzert', 'Fest', 'Ausrückung', 'Wertung'].indexOf(typ.value) !== -1;
                        });
                    })();
                    </script>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (!$isEdit): ?>
            <!-- Wiederholen (nur beim Anlegen) -->
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="wiederholung" class="form-label"><i class="bi bi-arrow-repeat"></i> Wiederholen</label>
                    <select class="form-select" id="wiederholung" name="wiederholung">
                        <option value="">Nicht wiederholen</option>
                        <?php foreach (Ausrueckung::RHYTHMEN as $rv => $rl): ?>
                        <option value="<?php echo $rv; ?>" <?php echo ($_POST['wiederholung'] ?? '') === $rv ? 'selected' : ''; ?>><?php echo htmlspecialchars($rl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3" id="wiederholung_bis_feld">
                    <label for="wiederholung_bis" class="form-label">Bis (einschließlich)</label>
                    <input type="date" class="form-control" id="wiederholung_bis" name="wiederholung_bis" value="<?php echo htmlspecialchars((string)($_POST['wiederholung_bis'] ?? '')); ?>">
                    <div class="form-text" id="wiederholung_info">Jeder Termin wird eine eigene Ausrückung mit eigener Anmeldeliste (höchstens <?php echo Ausrueckung::SERIE_MAX; ?>).</div>
                </div>
            </div>
            <script>
            (function () {
                var w = document.getElementById('wiederholung'), feld = document.getElementById('wiederholung_bis_feld'), bis = document.getElementById('wiederholung_bis');
                function zeigen() { feld.style.display = w.value ? '' : 'none'; bis.required = !!w.value; }
                w.addEventListener('change', zeigen); zeigen();
            })();
            </script>
            <?php elseif ($serie): ?>
            <!-- Teil einer Serie -->
            <div class="alert alert-info alert-permanent mb-3">
                <div class="mb-2"><i class="bi bi-arrow-repeat"></i> Diese Ausrückung gehört zu einer Serie
                    (<?php echo htmlspecialchars(Ausrueckung::RHYTHMEN[$serie['rhythmus']] ?? $serie['rhythmus']); ?>, bis <?php echo date('d.m.Y', strtotime($serie['bis_datum'])); ?>).</div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="serie_umfang" id="serie_nur" value="nur" checked>
                    <label class="form-check-label" for="serie_nur">Änderungen nur für diesen Termin</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="serie_umfang" id="serie_folgende" value="folgende">
                    <label class="form-check-label" for="serie_folgende">Für diesen und alle folgenden Termine der Serie (<?php echo $serieFolgende; ?>)</label>
                    <div class="form-text mt-0">Die Termine behalten ihren Tag; Uhrzeit, Dauer und alle Angaben werden übernommen. Wird das Datum verschoben, verschieben sich die folgenden um gleich viele Tage.</div>
                </div>
                <?php if (Session::checkPermission('ausrueckungen', 'loeschen')): ?>
                <a href="ausrueckung_loeschen.php?id=<?php echo (int)$id; ?>&amp;serie=folgende" class="btn btn-sm btn-outline-danger mt-2"
                   onclick="return confirmDelete('Diese und alle folgenden Ausrückungen der Serie (<?php echo $serieFolgende; ?>) wirklich löschen? Auch die An- und Abmeldungen gehen verloren.')">
                    <i class="bi bi-trash"></i> Diesen und alle folgenden löschen (<?php echo $serieFolgende; ?>)</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Beschreibung -->
            <div class="mb-3">
                <label for="beschreibung" class="form-label">Beschreibung</label>
                <textarea class="form-control" id="beschreibung" name="beschreibung" rows="3"><?php echo htmlspecialchars($ausrueckung['beschreibung'] ?? ''); ?></textarea>
            </div>
            
            <div class="row">
                <!-- Ort -->
                <div class="col-md-6 mb-3">
                    <label for="ort" class="form-label">Ort</label>
                    <input type="text" class="form-control" id="ort" name="ort" 
                           value="<?php echo htmlspecialchars($ausrueckung['ort'] ?? ''); ?>">
                </div>
                
                <!-- Adresse -->
                <div class="col-md-6 mb-3">
                    <label for="adresse" class="form-label">Adresse</label>
                    <input type="text" class="form-control" id="adresse" name="adresse" 
                           value="<?php echo htmlspecialchars($ausrueckung['adresse'] ?? ''); ?>">
                </div>
            </div>
            
            <div class="row">
                <!-- Treffpunkt -->
                <div class="col-md-6 mb-3">
                    <label for="treffpunkt" class="form-label">Treffpunkt</label>
                    <input type="text" class="form-control" id="treffpunkt" name="treffpunkt" 
                           value="<?php echo htmlspecialchars($ausrueckung['treffpunkt'] ?? ''); ?>">
                </div>
                
                <!-- Treffpunkt Zeit -->
                <div class="col-md-6 mb-3">
                    <label for="treffpunkt_zeit" class="form-label">Treffpunkt Zeit</label>
                    <input type="time" class="form-control" id="treffpunkt_zeit" name="treffpunkt_zeit" 
                           value="<?php echo htmlspecialchars($ausrueckung['treffpunkt_zeit'] ?? ''); ?>">
                </div>
            </div>
            
            <!-- Notizen -->
            <div class="mb-3">
                <label for="notizen" class="form-label">Notizen (intern)</label>
                <textarea class="form-control" id="notizen" name="notizen" rows="3"><?php echo htmlspecialchars($ausrueckung['notizen'] ?? ''); ?></textarea>
            </div>
            
            <div class="d-flex justify-content-between page-actions-sticky">
                <a href="ausrueckungen.php" class="btn btn-secondary">
                    <i class="bi bi-x"></i> Abbrechen
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save"></i> <?php echo $isEdit ? 'Aktualisieren' : 'Erstellen'; ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Ganztägig Toggle
document.getElementById('ganztaegig').addEventListener('change', function() {
    const startInput = document.getElementById('start_datum');
    const endeInput = document.getElementById('ende_datum');
    // Werte VOR dem Typwechsel merken – sonst leert der Browser sie (z. B. „2026-08-08T10:00“ ist kein gültiges Datum)
    const s = startInput.value, e = endeInput.value;
    const mitZeit = v => v ? (v.includes('T') ? v : v + 'T00:00') : '';
    if (this.checked) {
        startInput.type = 'date';
        endeInput.type = 'date';
        startInput.value = s.split('T')[0];
        endeInput.value = e.split('T')[0];
    } else {
        startInput.type = 'datetime-local';
        endeInput.type = 'datetime-local';
        startInput.value = mitZeit(s);
        endeInput.value = mitZeit(e);
    }
});
// Gespeicherter ganztägiger Termin: gleich nur Datumsfelder zeigen
if (document.getElementById('ganztaegig').checked) document.getElementById('ganztaegig').dispatchEvent(new Event('change'));
</script>

<?php include 'includes/footer.php'; ?>
