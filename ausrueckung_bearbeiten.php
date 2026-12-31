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
        'adresse_plz'    => $_POST['adresse_plz'] ?? null,
        'adresse_ort'    => $_POST['adresse_ort'] ?? null,
        'treffpunkt'     => $_POST['treffpunkt'] ?? null,
        'treffpunkt_zeit' => $_POST['treffpunkt_zeit'] ?? null,
        'uniform'        => isset($_POST['uniform']) ? 1 : 0,
        'notizen'        => $_POST['notizen'] ?? null,
        'status'         => $_POST['status'] ?? 'geplant'
    ];
    if (isset($_POST['bmv_feld'])) $data['bmv_senden'] = isset($_POST['bmv_senden']) ? 1 : 0; // nur wenn der Haken angezeigt wurde
    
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
                $waLink = WhatsApp::darfTeilen() && strtotime((string)$data['start_datum']) > time()
                    ? ' · <a href="ausrueckung_detail.php?id=' . (int)$id . '&amp;whatsapp=aenderung" class="alert-link"><i class="bi ' . WhatsApp::dienstIcon() . '"></i> Änderung in ' . htmlspecialchars(WhatsApp::dienstName()) . ' teilen</a>' : '';
                Session::setFlashMessage('success', 'Ausrückung erfolgreich aktualisiert' . $waLink, $waLink !== '');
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
            $waLink = WhatsApp::darfTeilen() ? ' · <a href="ausrueckung_detail.php?id=' . (int)$id . '&amp;whatsapp=1" class="alert-link"><i class="bi ' . WhatsApp::dienstIcon() . '"></i> In ' . htmlspecialchars(WhatsApp::dienstName()) . ' ankündigen</a>' : '';
            Session::setFlashMessage('success', 'Ausrückung erfolgreich erstellt' . $waLink, $waLink !== '');
        }
        // Angaben für den BMV-Jahresbericht
        $anlass = $_POST['bmv_anlass'] ?? '';
        $anlass = isset(BmvJahresbericht::ANLAESSE[$anlass]) || isset(BmvJahresbericht::ANLAESSE_EXTRA[$anlass]) ? $anlass : null;
        $probenart = isset(BmvJahresbericht::PROBENARTEN[$_POST['probenart'] ?? '']) ? $_POST['probenart'] : null;
        if ($data['typ'] === 'Probe') { $anlass = null; } else { $probenart = null; }
        // AKM-Angaben und Veranstalter (nur wenn das Feld angezeigt wurde); nach der AKM-Meldung unveränderlich
        $akm = null;
        if (isset($_POST['akm_feld'])) {
            $feld = fn(string $k, int $max) => is_string($_POST[$k] ?? null) && trim($_POST[$k]) !== '' ? mb_substr(trim($_POST[$k]), 0, $max) : null;
            $pflichtig = $data['typ'] !== 'Probe' && isset($_POST['akm_pflichtig']) ? 1 : 0;
            $akm = [$pflichtig, $pflichtig && isset($_POST['akm_kopfquote']) ? 1 : 0,
                $feld('veranstalter', 150), $feld('veranstalter_strasse', 150), $feld('veranstalter_plz', 15), $feld('veranstalter_ort', 150)];
        }
        foreach ($ids as $aid) {
            if ($akm) {
                Database::getInstance()->execute("UPDATE ausrueckungen SET akm_pflichtig = ?, akm_kopfquote = ?, veranstalter = ?, veranstalter_strasse = ?, veranstalter_plz = ?, veranstalter_ort = ?
                    WHERE id = ? AND akm_gemeldet_am IS NULL", array_merge($akm, [(int)$aid]));
            }
            Database::getInstance()->execute("UPDATE ausrueckungen SET bmv_anlass = ?, probenart = ? WHERE id = ?", [$anlass, $probenart, (int)$aid]);
            // Homepage: nur wenn das Häkchen angezeigt wurde (Modul aktiv)
            if (isset($_POST['homepage_feld'])) {
                Database::getInstance()->execute("UPDATE ausrueckungen SET homepage = ? WHERE id = ?", [isset($_POST['homepage']) ? 1 : 0, (int)$aid]);
            }
            BmvAbgleich::vormerken((int)$aid); // die Angaben oben kamen erst nach dem Speichern dazu
        }
        header('Location: ausrueckung_detail.php?id=' . $id);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
        // Eingaben behalten (neue Ausrückung)
        if (!$isEdit) $ausrueckung = $data + ['homepage' => isset($_POST['homepage']) ? 1 : 0, 'akm_pflichtig' => isset($_POST['akm_pflichtig']) ? 1 : 0, 'akm_kopfquote' => isset($_POST['akm_kopfquote']) ? 1 : 0]
            + array_intersect_key($_POST, array_flip(['veranstalter', 'veranstalter_strasse', 'veranstalter_plz', 'veranstalter_ort']));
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
                   onclick="return confirmDelete('Diese und alle folgenden Ausrückungen der Serie (<?php echo $serieFolgende; ?>) wirklich löschen? Auch die An- und Abmeldungen gehen verloren.<?php echo BmvAbgleich::aktiv() ? ' Im BMV werden sie ebenfalls gelöscht.' : ''; ?>')">
                    <i class="bi bi-trash"></i> Diesen und alle folgenden löschen (<?php echo $serieFolgende; ?>)</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Beschreibung -->
            <div class="mb-3">
                <label for="beschreibung" class="form-label">Beschreibung</label>
                <textarea class="form-control" id="beschreibung" name="beschreibung" rows="3"><?php echo htmlspecialchars($ausrueckung['beschreibung'] ?? ''); ?></textarea>
            </div>
            
            <!-- Veranstaltungsort (Felder wie im BMV) -->
            <?php $orte = $ausrueckungObj->orteListe(); ?>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="ort" class="form-label">Veranstaltungsort</label>
                    <input type="text" class="form-control" id="ort" name="ort" maxlength="150" list="orteListe" autocomplete="off" placeholder="z. B. Musikheim, Festzelt, Pfarrkirche"
                           value="<?php echo htmlspecialchars($ausrueckung['ort'] ?? ''); ?>">
                    <datalist id="orteListe"><?php foreach (array_keys($orte) as $o): ?><option value="<?php echo htmlspecialchars((string)$o); ?>"><?php endforeach; ?></datalist>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="adresse" class="form-label">Straße</label>
                    <input type="text" class="form-control" id="adresse" name="adresse" maxlength="150"
                           value="<?php echo htmlspecialchars($ausrueckung['adresse'] ?? ''); ?>">
                </div>
                <div class="col-4 col-md-2 mb-3">
                    <label for="adresse_plz" class="form-label">PLZ</label>
                    <input type="text" class="form-control" id="adresse_plz" name="adresse_plz" maxlength="15"
                           value="<?php echo htmlspecialchars($ausrueckung['adresse_plz'] ?? ''); ?>">
                </div>
                <div class="col-8 col-md-4 mb-3">
                    <label for="adresse_ort" class="form-label">Ort</label>
                    <input type="text" class="form-control" id="adresse_ort" name="adresse_ort" maxlength="150"
                           value="<?php echo htmlspecialchars($ausrueckung['adresse_ort'] ?? ''); ?>">
                </div>
            </div>
            <script>
            // Schon verwendeten Veranstaltungsort gewählt: Straße, PLZ und Ort mit ausfüllen
            (function () {
                const orte = <?php echo json_encode((object)$orte, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                const ort = document.getElementById('ort');
                const felder = { s: document.getElementById('adresse'), p: document.getElementById('adresse_plz'), o: document.getElementById('adresse_ort') };
                const bekannt = function (n) { return Object.prototype.hasOwnProperty.call(orte, n) ? orte[n] : null; };
                let vorher = ort.value.trim();
                function gewaehlt() {
                    const name = ort.value.trim(), neu = bekannt(name), alt = bekannt(vorher);
                    if (name === vorher || !neu) return;
                    const nochAlt = alt && Object.keys(felder).every(function (k) { return felder[k].value.trim() === alt[k].trim(); });
                    // Ohne gespeicherte Adresse nur leeren, was noch vom vorigen Ort stammt
                    if (neu.s || neu.p || neu.o || nochAlt) Object.keys(felder).forEach(function (k) { felder[k].value = neu[k]; });
                    vorher = name;
                }
                ort.addEventListener('change', gewaehlt);
                // Auswahl aus der Liste meldet sich sofort, Tippen erst beim Verlassen des Feldes
                ort.addEventListener('input', function (e) { if (!e.inputType || e.inputType === 'insertReplacementText') gewaehlt(); });
            })();
            </script>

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
            
            <?php if (BmvAbgleich::aktiv()): $bmvFix = !empty($ausrueckung['akm_gemeldet_am']); ?>
            <!-- Haken: in den BMV übertragen -->
            <div class="border rounded p-3 mb-3 abschnitt-wichtig">
                <?php if (!$bmvFix): ?><input type="hidden" name="bmv_feld" value="1"><?php endif; ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="bmv_senden" name="bmv_senden" value="1" <?php echo $ausrueckung['bmv_senden'] ?? 1 ? 'checked' : ''; ?> <?php echo $bmvFix ? 'disabled' : ''; ?>>
                    <label class="form-check-label" for="bmv_senden">In den BMV übertragen</label>
                    <div class="form-text mt-0"><?php echo $bmvFix ? 'Schon an die AKM gemeldet, nicht mehr änderbar.' : 'Ohne Haken bleibt die Ausrückung nur in Syncopa.'; ?></div>
                </div>
                <?php if (!$bmvFix && !empty($ausrueckung['bmv_proben_id'])): ?>
                <div class="text-danger small mt-2 <?php echo $ausrueckung['bmv_senden'] ? 'd-none' : ''; ?>" id="bmvSendenHinweis"><i class="bi bi-exclamation-triangle"></i> Beim Speichern wird der Eintrag im BMV gelöscht. In Syncopa bleibt die Ausrückung erhalten.</div>
                <script>
                document.getElementById('bmv_senden').addEventListener('change', function () { document.getElementById('bmvSendenHinweis').classList.toggle('d-none', this.checked); });
                </script>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (AkmWerke::pflicht()):
                $akmFix = !empty($ausrueckung['akm_gemeldet_am']);
                $eigen = array_column($db->fetchAll("SELECT schluessel, wert FROM einstellungen WHERE schluessel IN ('verein_name', 'verein_adresse', 'verein_plz', 'verein_ort')"), 'wert', 'schluessel'); ?>
            <!-- Veranstalter und AKM (wird an den BMV übertragen) -->
            <fieldset class="border rounded p-3 mb-3 abschnitt-wichtig" id="akm-feld" <?php echo $akmFix ? 'disabled' : ''; ?>>
                <legend class="float-none w-auto px-2 fs-6 mb-0">Veranstalter und AKM</legend>
                <?php if ($akmFix): ?><p class="text-muted small"><i class="bi bi-lock-fill"></i> Am <?php echo date('d.m.Y', strtotime($ausrueckung['akm_gemeldet_am'])); ?> an die AKM gemeldet, nicht mehr änderbar.</p><?php endif; ?>
                <input type="hidden" name="akm_feld" value="1">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="akm_pflichtig" name="akm_pflichtig" value="1" <?php echo !empty($ausrueckung['akm_pflichtig']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="akm_pflichtig">AKM-Programmmeldepflicht</label>
                    <div class="form-text mt-0">Nur damit meldet der BMV die Veranstaltung an die AKM. Das weiß der Veranstalter.</div>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="akm_kopfquote" name="akm_kopfquote" value="1" <?php echo !empty($ausrueckung['akm_kopfquote']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="akm_kopfquote">AKM-Kopfquote</label>
                </div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label for="veranstalter" class="form-label">Veranstalter</label>
                        <input type="text" class="form-control" id="veranstalter" name="veranstalter" maxlength="150" list="veranstalterListe" value="<?php echo htmlspecialchars($ausrueckung['veranstalter'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="veranstalter_strasse" class="form-label">Straße</label>
                        <input type="text" class="form-control" id="veranstalter_strasse" name="veranstalter_strasse" maxlength="150" value="<?php echo htmlspecialchars($ausrueckung['veranstalter_strasse'] ?? ''); ?>">
                    </div>
                    <div class="col-4 col-md-2">
                        <label for="veranstalter_plz" class="form-label">PLZ</label>
                        <input type="text" class="form-control" id="veranstalter_plz" name="veranstalter_plz" maxlength="15" value="<?php echo htmlspecialchars($ausrueckung['veranstalter_plz'] ?? ''); ?>">
                    </div>
                    <div class="col-8 col-md-4">
                        <label for="veranstalter_ort" class="form-label">Ort</label>
                        <input type="text" class="form-control" id="veranstalter_ort" name="veranstalter_ort" maxlength="150" value="<?php echo htmlspecialchars($ausrueckung['veranstalter_ort'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="button" class="btn btn-outline-secondary" id="veranstalterWir">Wir sind der Veranstalter</button>
                    </div>
                </div>
                <?php
                // Frühere Veranstalter als Vorschlag; bei Auswahl wird die Adresse mit ausgefüllt
                $veranstalterListe = [];
                foreach ($db->fetchAll("SELECT veranstalter n, veranstalter_strasse s, veranstalter_plz p, veranstalter_ort o FROM ausrueckungen WHERE veranstalter IS NOT NULL ORDER BY start_datum") as $v) $veranstalterListe[$v['n']] = $v;
                ksort($veranstalterListe); ?>
                <datalist id="veranstalterListe"><?php foreach (array_keys($veranstalterListe) as $v): ?><option value="<?php echo htmlspecialchars((string)$v); ?>"><?php endforeach; ?></datalist>
                <script>
                (function () {
                    const f = function (id) { return document.getElementById(id); };
                    const bekannt = <?php echo json_encode((object)$veranstalterListe, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                    const wir = <?php echo json_encode(['n' => $eigen['verein_name'] ?? '', 's' => $eigen['verein_adresse'] ?? '', 'p' => $eigen['verein_plz'] ?? '', 'o' => $eigen['verein_ort'] ?? ''], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                    function setzen(v) { f('veranstalter').value = v.n || ''; f('veranstalter_strasse').value = v.s || ''; f('veranstalter_plz').value = v.p || ''; f('veranstalter_ort').value = v.o || ''; }
                    function quote() { f('akm_kopfquote').disabled = !f('akm_pflichtig').checked; }
                    function typ() { f('akm-feld').classList.toggle('d-none', f('typ').value === 'Probe'); }
                    f('veranstalterWir').addEventListener('click', function () { setzen(wir); });
                    f('veranstalter').addEventListener('change', function () {
                        if (Object.prototype.hasOwnProperty.call(bekannt, this.value) && !f('veranstalter_strasse').value && !f('veranstalter_ort').value) setzen(bekannt[this.value]);
                    });
                    f('akm_pflichtig').addEventListener('change', quote); quote();
                    f('typ').addEventListener('change', typ); typ();
                })();
                </script>
            </fieldset>
            <?php endif; ?>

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
