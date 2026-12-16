<?php
// mitglied_bearbeiten.php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();

$mitgliedObj = new Mitglied();
$db = Database::getInstance();

$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$isEdit = !empty($id);

if ($isEdit) {
    Session::requirePermission('mitglieder', 'schreiben');
    $mitglied = $mitgliedObj->getById($id);
    if (!$mitglied) {
        Session::setFlashMessage('danger', 'Mitglied nicht gefunden');
        header('Location: mitglieder.php');
        exit;
    }
} else {
    Session::requirePermission('mitglieder', 'schreiben');
    $mitglied = [];
}

// Register laden
$register = $db->fetchAll("SELECT * FROM register ORDER BY sortierung");

// Vorhandene Ortsteile als Vorschläge
$ortsteile = array_column($db->fetchAll("SELECT DISTINCT ortsteil FROM mitglieder WHERE ortsteil IS NOT NULL AND ortsteil <> '' ORDER BY ortsteil"), 'ortsteil');

// Formationsspezifisches Register
$activeFormationId = Session::getFormationId();
$activeFormation   = null;
$formationRegister = null;
if ($activeFormationId) {
    try {
        $activeFormation = (new Formation())->getById($activeFormationId);
    } catch (\Throwable $e) {}
    if ($isEdit) {
        $mfRow = $db->fetchOne(
            "SELECT register_id FROM mitglied_formationen WHERE mitglied_id = ? AND formation_id = ?",
            [$id, $activeFormationId]
        );
        $formationRegister = $mfRow['register_id'] ?? null;
    }
}

// Nummernkreis: nächste Mitgliedsnummer vorberechnen
require_once __DIR__ . '/classes/Nummernkreis.php';
$nkObj = new Nummernkreis();
$naechsteMitgliedsnummer = $nkObj->naechsteNummer('mitglieder');

// Formular verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'vorname' => $_POST['vorname'],
        'nachname' => $_POST['nachname'],
        'geburtsdatum' => $_POST['geburtsdatum'] ?? null,
        'geschlecht' => $_POST['geschlecht'] ?? 'd',
        'strasse' => $_POST['strasse'] ?? null,
        'plz' => $_POST['plz'] ?? null,
        'ort' => $_POST['ort'] ?? null,
        'land' => $_POST['land'] ?? 'Österreich',
        'telefon' => $_POST['telefon'] ?? null,
        'mobil' => $_POST['mobil'] ?? null,
        'email' => $_POST['email'] ?? null,
        'register_id' => $_POST['register_id'] ?? null,
        'notizen' => $_POST['notizen'] ?? null,
        'ortsteil' => $_POST['ortsteil'] ?? null
    ];
    foreach (['bmv_anrede', 'bmv_titel', 'bmv_titeln', 'bmv_telefon2', 'bmv_fax', 'bmv_telefon_firma',
              'bmv_email2', 'bmv_beruf', 'bmv_firma', 'bmv_bemerkung'] as $feld) {
        $data[$feld] = trim((string)($_POST[$feld] ?? '')) ?: null;
    }
    foreach (['bmv_exp_telnr1', 'bmv_exp_telnr2', 'bmv_exp_email1', 'bmv_exp_email2', 'bmv_exp_adresse', 'bmv_exp_internet'] as $feld) {
        $data[$feld] = isset($_POST[$feld]) ? 1 : 0;
    }
    // Leere Formularfelder als NULL speichern (Zahlen- und Datumsspalten vertragen keinen Leerstring)
    $data = array_map(fn($wert) => is_string($wert) && trim($wert) === '' ? null : $wert, $data);
    $data['register_id'] = !empty($_POST['register_id']) ? (int)$_POST['register_id'] : null;

    if (!$isEdit) {
        $data['mitgliedsnummer'] = trim($_POST['mitgliedsnummer'] ?? '');
        // Leer → automatisch aus Nummernkreis
        if ($data['mitgliedsnummer'] === '') {
            $data['mitgliedsnummer'] = $nkObj->naechsteNummer('mitglieder');
        }
        $data['eintritt_datum'] = $_POST['eintritt_datum'] ?? date('Y-m-d');
    }
    
    try {
        // Foto: bestehendes beibehalten, neues hochladen (BMV-Format) oder entfernen
        $data['bmv_foto'] = $isEdit ? ($mitglied['bmv_foto'] ?? null) : null;
        if (isset($_POST['foto_entfernen'])) {
            $data['bmv_foto'] = null;
        }
        $fotoTmp = null;
        if (!empty($_FILES['foto']['tmp_name']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $data['bmv_foto'] = BmvMitgliederSync::fotoAusDatei($_FILES['foto']['tmp_name']);
            $fotoTmp = $_FILES['foto']['tmp_name'];
        }
        // Originalbild lokal behalten; die alte Datei wird nach dem Speichern entfernt
        $alteFotoDatei = $isEdit ? ($mitglied['foto'] ?? null) : null;
        $data['foto'] = $alteFotoDatei;
        if (isset($_POST['foto_entfernen'])) {
            $data['foto'] = null;
        }

        // BMV-Felder werden nur in Syncopa gespeichert – an den BMV wird nichts gesendet.
        // Beim nächsten „BMV Daten holen“ werden sie wieder mit dem BMV-Stand überschrieben (außer das Holen ist ausgeschaltet).
        $data['bmv_nicht_uebertragen'] = 0;

        if ($fotoTmp !== null) {
            $data['foto'] = Mitglied::fotoSpeichern($fotoTmp);
        }

        // Mitgliedsart (ersetzt den früheren Status)
        $artWahl = (string)($_POST['mitgliedsart'] ?? '');
        $artAb = $_POST['mitgliedsart_ab'] ?? date('Y-m-d');

        if ($isEdit) {
            Mitgliedsart::aendern((int)$id, $artWahl, $artAb);
            $mitgliedObj->update($id, $data);
            if ($alteFotoDatei && $alteFotoDatei !== $data['foto']) {
                Mitglied::fotoLoeschen($alteFotoDatei);
            }
            // Formationsspezifisches Register speichern
            if ($activeFormationId) {
                $formRegId = !empty($_POST['formation_register_id']) ? (int)$_POST['formation_register_id'] : null;
                $db->execute(
                    "UPDATE mitglied_formationen SET register_id = ? WHERE mitglied_id = ? AND formation_id = ?",
                    [$formRegId, $id, $activeFormationId]
                );
            }
            Session::setFlashMessage('success', 'Mitglied erfolgreich aktualisiert');
        } else {
            $id = $mitgliedObj->create($data);
            if (ctype_digit($artWahl)) {
                Mitgliedsart::setzen((int)$id, (int)$artWahl, $data['eintritt_datum'] ?: date('Y-m-d'));
            }
            Session::setFlashMessage('success', 'Mitglied erfolgreich erstellt');
        }
        // Homepage: Zustimmung und eigenes Homepage-Foto (nur wenn das Modul eingeschaltet ist)
        if (isset($_POST['hp_feld']) && Homepage::aktiv()) {
            $hpAlt = $db->fetchOne("SELECT homepage_foto FROM mitglieder WHERE id = ?", [$id])['homepage_foto'] ?? null;
            $hpFoto = !empty($_POST['hp_foto_entfernen']) ? null : $hpAlt;
            if (!empty($_FILES['hp_foto']['tmp_name']) && $_FILES['hp_foto']['error'] === UPLOAD_ERR_OK) {
                $hpFoto = HomepageInhalte::einzelbildSpeichern($_FILES['hp_foto']['tmp_name'], 'musiker', 'musiker', 800);
            }
            $db->execute("UPDATE mitglieder SET homepage = ?, homepage_foto = ? WHERE id = ?", [isset($_POST['hp_zeigen']) ? 1 : 0, $hpFoto, $id]);
            HomepageMusiker::registerSpeichern((int)$id, ($_POST['hp_register_modus'] ?? '') === 'fest', (array)($_POST['hp_register'] ?? []));
            if ($hpAlt && $hpAlt !== $hpFoto) HomepageInhalte::dateiLoeschen($hpAlt);
        }
        // „Speichern & weiter“: gleich das nächste Mitglied bearbeiten
        $weiterId = (int)($_POST['weiter_id'] ?? 0);
        if ($isEdit && ($_POST['danach'] ?? '') === 'weiter' && $weiterId > 0 && $mitgliedObj->getById($weiterId)) {
            header('Location: mitglied_bearbeiten.php?id=' . $weiterId);
            exit;
        }
        header('Location: mitglied_detail.php?id=' . $id);
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Reihenfolge für „Vorige/Nächste“: wie die Mitgliederliste mit den gemerkten Filtern. Hat die Liste im Browser
// eine eigene Reihenfolge gemerkt (Suche, Sortierung), nimmt das Skript unten diese.
$navListe = [];
if ($isEdit) {
    $navFilter = $_SESSION['mitglieder_filter'] ?? [];
    $navArgs = ['mitgliedsart' => $navFilter['mitgliedsart'] ?? 'mitglieder'];
    if (($navFilter['register'] ?? '') !== '') $navArgs['register'] = $navFilter['register'];
    if (($navFilter['ortsteil'] ?? '') !== '') $navArgs['ortsteil'] = $navFilter['ortsteil'];
    foreach ($mitgliedObj->getAll($navArgs) as $m) {
        $navListe[] = [(int)$m['id'], $m['nachname'] . ' ' . $m['vorname']];
    }
}

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <h1 class="h2 mb-0">
        <i class="bi bi-person"></i> <?php echo $isEdit ? 'Mitglied bearbeiten' : 'Neues Mitglied'; ?>
    </h1>
    <div class="d-flex align-items-center gap-2">
        <?php if ($isEdit): ?>
        <div class="btn-group d-none" id="mitgliedNav" role="group" aria-label="Zwischen Mitgliedern blättern">
            <a class="btn btn-outline-secondary" id="navVorige" title="Voriges Mitglied (Alt+←)"><i class="bi bi-chevron-left"></i></a>
            <span class="btn btn-outline-secondary disabled text-body" id="navPosition"></span>
            <a class="btn btn-outline-secondary" id="navNaechste" title="Nächstes Mitglied (Alt+→)"><i class="bi bi-chevron-right"></i></a>
        </div>
        <?php endif; ?>
        <a href="mitglieder.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i> Zurück
        </a>
    </div>
</div>

<?php if (isset($error)): ?>
<div class="alert alert-danger">
    <i class="bi bi-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
</div>
<?php endif; ?>

<form method="POST" class="needs-validation" novalidate enctype="multipart/form-data">
    <div class="row">
        <!-- Stammdaten -->
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0">Stammdaten</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="bmv_anrede" class="form-label">Anrede</label>
                            <input type="text" class="form-control" id="bmv_anrede" name="bmv_anrede"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_anrede'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="bmv_titel" class="form-label">Titel</label>
                            <input type="text" class="form-control" id="bmv_titel" name="bmv_titel"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_titel'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="bmv_titeln" class="form-label">Titel nachgestellt</label>
                            <input type="text" class="form-control" id="bmv_titeln" name="bmv_titeln"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_titeln'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="vorname" class="form-label">Vorname *</label>
                            <input type="text" class="form-control" id="vorname" name="vorname" 
                                   value="<?php echo htmlspecialchars($mitglied['vorname'] ?? ''); ?>" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="nachname" class="form-label">Nachname *</label>
                            <input type="text" class="form-control" id="nachname" name="nachname" 
                                   value="<?php echo htmlspecialchars($mitglied['nachname'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <?php if (!$isEdit): ?>
                        <div class="col-md-4 mb-3">
                            <label for="mitgliedsnummer" class="form-label">Mitgliedsnummer</label>
                            <input type="text" class="form-control" id="mitgliedsnummer" name="mitgliedsnummer" 
                                   value="<?php echo htmlspecialchars($mitglied['mitgliedsnummer'] ?? ''); ?>"
                                   placeholder="<?php echo htmlspecialchars($naechsteMitgliedsnummer); ?>">
                            <small class="text-muted">Leer lassen für automatische Vergabe (nächste: <strong><?php echo htmlspecialchars($naechsteMitgliedsnummer); ?></strong>)</small>
                        </div>
                        <?php endif; ?>
                        
                        <div class="col-md-4 mb-3">
                            <label for="geburtsdatum" class="form-label">Geburtsdatum</label>
                            <input type="date" class="form-control" id="geburtsdatum" name="geburtsdatum"
                                   value="<?php echo htmlspecialchars($mitglied['geburtsdatum'] ?? ''); ?>">
                        </div>

                        <div class="col-md-4 mb-3">
                            <label for="geschlecht" class="form-label">Geschlecht</label>
                            <select class="form-select" id="geschlecht" name="geschlecht">
                                <option value="d" <?php echo ($mitglied['geschlecht'] ?? 'd') === 'd' ? 'selected' : ''; ?>>Divers</option>
                                <option value="m" <?php echo ($mitglied['geschlecht'] ?? '') === 'm' ? 'selected' : ''; ?>>Männlich</option>
                                <option value="w" <?php echo ($mitglied['geschlecht'] ?? '') === 'w' ? 'selected' : ''; ?>>Weiblich</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="bmv_beruf" class="form-label">Beruf</label>
                            <input type="text" class="form-control" id="bmv_beruf" name="bmv_beruf"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_beruf'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="bmv_firma" class="form-label">Firma</label>
                            <input type="text" class="form-control" id="bmv_firma" name="bmv_firma"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_firma'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label for="strasse" class="form-label">Straße</label>
                            <input type="text" class="form-control" id="strasse" name="strasse" 
                                   value="<?php echo htmlspecialchars($mitglied['strasse'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="ortsteil" class="form-label">Ortsteil</label>
                            <input type="text" class="form-control" id="ortsteil" name="ortsteil" list="ortsteilListe" autocomplete="off"
                                   value="<?php echo htmlspecialchars($mitglied['ortsteil'] ?? ''); ?>">
                            <datalist id="ortsteilListe">
                                <?php foreach ($ortsteile as $ot): ?>
                                <option value="<?php echo htmlspecialchars($ot); ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="plz" class="form-label">PLZ</label>
                            <input type="text" class="form-control" id="plz" name="plz" 
                                   value="<?php echo htmlspecialchars($mitglied['plz'] ?? ''); ?>">
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label for="ort" class="form-label">Ort</label>
                            <input type="text" class="form-control" id="ort" name="ort" 
                                   value="<?php echo htmlspecialchars($mitglied['ort'] ?? ''); ?>">
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label for="land" class="form-label">Land</label>
                            <input type="text" class="form-control" id="land" name="land" 
                                   value="<?php echo htmlspecialchars($mitglied['land'] ?? 'Österreich'); ?>">
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Kontaktdaten -->
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0">Kontaktdaten</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="telefon" class="form-label">Telefon</label>
                            <input type="tel" class="form-control" id="telefon" name="telefon" 
                                   value="<?php echo htmlspecialchars($mitglied['telefon'] ?? ''); ?>">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="mobil" class="form-label">Mobil</label>
                            <input type="tel" class="form-control" id="mobil" name="mobil" 
                                   value="<?php echo htmlspecialchars($mitglied['mobil'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="bmv_telefon2" class="form-label">Telefon 2</label>
                            <input type="tel" class="form-control" id="bmv_telefon2" name="bmv_telefon2"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_telefon2'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="bmv_telefon_firma" class="form-label">Telefon Firma</label>
                            <input type="tel" class="form-control" id="bmv_telefon_firma" name="bmv_telefon_firma"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_telefon_firma'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="bmv_fax" class="form-label">Fax</label>
                            <input type="tel" class="form-control" id="bmv_fax" name="bmv_fax"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_fax'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label">E-Mail</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?php echo htmlspecialchars($mitglied['email'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="bmv_email2" class="form-label">E-Mail 2</label>
                            <input type="email" class="form-control" id="bmv_email2" name="bmv_email2"
                                   value="<?php echo htmlspecialchars($mitglied['bmv_email2'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Notizen -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Notizen</h5>
                </div>
                <div class="card-body">
                    <textarea class="form-control mb-3" id="notizen" name="notizen" rows="4"><?php echo htmlspecialchars($mitglied['notizen'] ?? ''); ?></textarea>
                    <label for="bmv_bemerkung" class="form-label">Bemerkung (BMV)</label>
                    <textarea class="form-control" id="bmv_bemerkung" name="bmv_bemerkung" rows="2"><?php echo htmlspecialchars($mitglied['bmv_bemerkung'] ?? ''); ?></textarea>
                </div>
            </div>
        </div>
        
        <!-- Foto + Vereinsdaten -->
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0">Foto</h5>
                </div>
                <div class="card-body text-center">
                    <?php if (!empty($mitglied['foto']) || !empty($mitglied['bmv_foto'])): ?>
                    <img src="api/mitglied_foto.php?id=<?php echo (int)$mitglied['id']; ?>&amp;v=<?php echo strtotime($mitglied['aktualisiert_am']); ?>" alt="Foto"
                         class="rounded border mb-2" style="width:128px;height:128px;object-fit:cover">
                    <div class="form-check small d-inline-block mb-2">
                        <input class="form-check-input" type="checkbox" id="foto_entfernen" name="foto_entfernen">
                        <label class="form-check-label" for="foto_entfernen">Foto entfernen</label>
                    </div>
                    <?php else: ?>
                    <div class="bg-light rounded border d-flex align-items-center justify-content-center mb-2 mx-auto"
                         style="width:128px;height:128px"><i class="bi bi-person fs-1 text-muted"></i></div>
                    <?php endif; ?>
                    <input type="file" class="form-control form-control-sm" id="foto" name="foto" accept="image/png,image/jpeg,image/gif,image/webp">
                    <div class="form-text">Wird quadratisch auf 128×128 Pixel zugeschnitten (max. 5 MB).</div>
                </div>
            </div>

            <?php if (Homepage::aktiv()): ?>
            <div class="card mb-3">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-globe"></i> Homepage</h5></div>
                <div class="card-body">
                    <input type="hidden" name="hp_feld" value="1">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="hp_zeigen" name="hp_zeigen" value="1" <?php echo ($mitglied['homepage'] ?? 1) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="hp_zeigen">Auf der Homepage zeigen</label>
                        <div class="form-text">Name (und Homepage-Foto) auf der Musiker-Seite – nur mit Zustimmung.</div>
                    </div>
                    <?php if (!empty($mitglied['homepage_foto']) && Homepage::datei($mitglied['homepage_foto'])): ?>
                    <img src="uploads/<?php echo htmlspecialchars($mitglied['homepage_foto']); ?>" alt="" class="rounded border mb-2" style="width:96px;height:96px;object-fit:cover">
                    <div class="form-check small"><input class="form-check-input" type="checkbox" id="hp_foto_entfernen" name="hp_foto_entfernen" value="1"><label class="form-check-label" for="hp_foto_entfernen">Homepage-Foto entfernen</label></div>
                    <?php endif; ?>
                    <label class="form-label small mt-1" for="hp_foto">Homepage-Foto</label>
                    <input type="file" class="form-control form-control-sm" id="hp_foto" name="hp_foto" accept="image/png,image/jpeg,image/webp">
                    <div class="form-text">Eigenes Foto für die Homepage – das Foto oben (BMV) wird dort nie gezeigt.</div>
                    <?php
                    $hpRegister = HomepageMusiker::register();
                    if ($hpRegister):
                        $hpMid = (int)($mitglied['id'] ?? 0);
                        $hpFest = !empty($mitglied['homepage_register_fest']);
                        $hpGewaehlt = $hpMid ? (HomepageMusiker::festeRegister($hpMid)[$hpMid] ?? []) : [];
                        $hpAuto = $hpMid ? HomepageMusiker::automatischeRegister($hpMid) : [];
                        $hpAutoNamen = array_column(array_filter($hpRegister, fn($r) => in_array((int)$r['id'], $hpAuto, true)), 'name');
                    ?>
                    <div class="mt-3 pt-2 border-top" id="hp_register_box">
                        <label class="form-label small mb-1">Register auf der Musiker-Seite</label>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" name="hp_register_modus" id="hp_register_auto" value="auto" <?php echo $hpFest ? '' : 'checked'; ?>>
                            <label class="form-check-label" for="hp_register_auto">Automatisch (nach Hauptinstrument bzw. Funktion)</label>
                            <div class="form-text mt-0"><?php echo $hpAutoNamen ? 'Derzeit: ' . htmlspecialchars(implode(', ', $hpAutoNamen)) : ($hpMid ? 'Derzeit in keinem Register' : 'Nach dem Speichern'); ?></div>
                        </div>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" name="hp_register_modus" id="hp_register_fest" value="fest" <?php echo $hpFest ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="hp_register_fest">Selbst wählen</label>
                        </div>
                        <div class="ms-4 mt-1" id="hp_register_liste">
                            <?php foreach ($hpRegister as $r): $rid = (int)$r['id']; ?>
                            <div class="form-check small">
                                <input class="form-check-input" type="checkbox" name="hp_register[]" id="hp_register_<?php echo $rid; ?>" value="<?php echo $rid; ?>"
                                    <?php echo in_array($rid, $hpFest ? $hpGewaehlt : $hpAuto, true) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="hp_register_<?php echo $rid; ?>"><?php echo htmlspecialchars($r['name']); ?></label>
                            </div>
                            <?php endforeach; ?>
                            <div class="form-text mt-0">Keines gewählt = in keinem Register (z. B. nur als Funktionär).</div>
                        </div>
                    </div>
                    <script>
                    (function () {
                        var box = document.getElementById('hp_register_box');
                        function umschalten() {
                            var fest = document.getElementById('hp_register_fest').checked;
                            box.querySelectorAll('#hp_register_liste input').forEach(function (c) { c.disabled = !fest; });
                            document.getElementById('hp_register_liste').style.opacity = fest ? '' : '.55';
                        }
                        box.querySelectorAll('input[name="hp_register_modus"]').forEach(function (r) { r.addEventListener('change', umschalten); });
                        umschalten();
                    })();
                    </script>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0">Vereinsdaten</h5>
                </div>
                <div class="card-body">
                    <?php if (!$isEdit): ?>
                    <div class="mb-3">
                        <label for="eintritt_datum" class="form-label">Eintrittsdatum</label>
                        <input type="date" class="form-control" id="eintritt_datum" name="eintritt_datum" 
                               value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label for="register_id" class="form-label">
                            Register
                            <?php if ($activeFormation): ?>
                            <small class="text-muted">(Standard / formationsübergreifend)</small>
                            <?php endif; ?>
                        </label>
                        <select class="form-select" id="register_id" name="register_id">
                            <option value="">Kein Register</option>
                            <?php foreach ($register as $reg): ?>
                            <option value="<?php echo $reg['id']; ?>"
                                    <?php echo ($mitglied['register_id'] ?? '') == $reg['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($reg['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($activeFormation && $isEdit): ?>
                    <div class="mb-3">
                        <label for="formation_register_id" class="form-label">
                            Register in
                            <span class="badge ms-1" style="background-color:<?php echo htmlspecialchars($activeFormation['farbe']); ?>;color:#fff">
                                <?php echo htmlspecialchars($activeFormation['kuerzel'] ?: $activeFormation['name']); ?>
                            </span>
                            <?php echo htmlspecialchars($activeFormation['name']); ?>
                        </label>
                        <select class="form-select" id="formation_register_id" name="formation_register_id">
                            <option value="">– Standard verwenden –</option>
                            <?php foreach ($register as $reg): ?>
                            <option value="<?php echo $reg['id']; ?>"
                                    <?php echo ($formationRegister ?? '') == $reg['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($reg['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Überschreibt das Standard-Register nur für diese Formation.</small>
                    </div>
                    <?php endif; ?>
                    
                    <?php
                    $artAktuell = $isEdit ? ($mitglied['mitgliedsart_code'] !== null ? (string)(int)$mitglied['mitgliedsart_code'] : 'ausgetreten')
                        : (string)(array_key_first(array_filter(Mitgliedsart::alle(), fn($a) => $a['aktiv'])) ?? '');
                    $artSeit = $isEdit && $mitglied['mitgliedsart_code'] !== null ? Mitgliedsart::seit((int)$id) : null;
                    ?>
                    <div class="mb-3">
                        <label for="mitgliedsart" class="form-label">Mitgliedsart<?php echo $isEdit ? '' : ' *'; ?></label>
                        <select class="form-select" id="mitgliedsart" name="mitgliedsart" data-aktuell="<?php echo htmlspecialchars($artAktuell); ?>">
                            <?php foreach (Mitgliedsart::alle() as $code => $a): ?>
                            <option value="<?php echo $code; ?>" <?php echo $artAktuell === (string)$code ? 'selected' : ''; ?>><?php echo htmlspecialchars($a['name']); ?></option>
                            <?php endforeach; ?>
                            <?php if ($isEdit): ?>
                            <option value="ausgetreten" <?php echo $artAktuell === 'ausgetreten' ? 'selected' : ''; ?>>Ausgetreten</option>
                            <?php endif; ?>
                        </select>
                        <div class="form-text">
                            <?php if ($isEdit): ?>
                            <?php echo $artSeit ? 'Seit ' . date('d.m.Y', strtotime($artSeit)) . '. ' : ''; ?>Den ganzen Verlauf siehst du beim Mitglied im Reiter „Mitgliedsart“.
                            <?php else: ?>
                            Gilt ab dem Eintrittsdatum. Für Gastmusiker/innen die Gast-Mitgliedsart wählen und sie danach ihrer Formation zuordnen.
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($isEdit): ?>
                    <div class="mb-3 d-none" id="mitgliedsartAbFeld">
                        <label for="mitgliedsart_ab" class="form-label">Neue Mitgliedsart gilt ab</label>
                        <input type="date" class="form-control" id="mitgliedsart_ab" name="mitgliedsart_ab" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <script>
                    document.getElementById('mitgliedsart').addEventListener('change', function () {
                        document.getElementById('mitgliedsartAbFeld').classList.toggle('d-none', this.value === this.dataset.aktuell);
                    });
                    </script>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if ($isEdit): ?>
            <div class="card bg-light">
                <div class="card-body">
                    <h6>Mitgliedsnummer</h6>
                    <p class="h4"><?php echo htmlspecialchars($mitglied['mitgliedsnummer']); ?></p>
                    
                    <?php if ($mitglied['eintritt_datum']): ?>
                    <hr>
                    <h6>Mitglied seit</h6>
                    <p><?php echo date('d.m.Y', strtotime($mitglied['eintritt_datum'])); ?></p>
                    <?php
                    $jahre = date_diff(date_create($mitglied['eintritt_datum']), date_create('today'))->y;
                    echo "<small class='text-muted'>{$jahre} Jahre</small>";
                    ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="card mt-3">
        <div class="card-header p-0">
            <button class="btn btn-link w-100 text-start text-decoration-none d-flex justify-content-between align-items-center px-3 py-2 collapsed"
                    type="button" data-bs-toggle="collapse" data-bs-target="#bmvDetails" aria-expanded="false" aria-controls="bmvDetails">
                <span class="h5 mb-0"><i class="bi bi-cloud"></i> BMV-Details</span>
                <i class="bi bi-chevron-down"></i>
            </button>
        </div>
        <div class="collapse" id="bmvDetails">
        <div class="card-body">
            <p class="text-muted small">
                Änderungen werden nur in Syncopa gespeichert, nicht im BMV.
                <?php if (BmvDaten::holenAktiv('mitglieder')): ?>
                Bei Mitgliedern aus dem BMV werden sie beim nächsten „BMV Daten holen“ wieder mit dem BMV-Stand überschrieben.
                <?php else: ?>
                Das Holen der Mitglieder aus dem BMV ist ausgeschaltet, die Änderungen bleiben erhalten.
                <?php endif; ?>
            </p>
            <h6>Datenschutz-Freigaben (BMV)</h6>
            <div class="row mb-3">
                <?php
                $bmvFreigaben = [
                    'bmv_exp_telnr1' => 'Telefon 1 darf exportiert werden',
                    'bmv_exp_telnr2' => 'Telefon 2 darf exportiert werden',
                    'bmv_exp_email1' => 'E-Mail 1 darf exportiert werden',
                    'bmv_exp_email2' => 'E-Mail 2 darf exportiert werden',
                    'bmv_exp_adresse' => 'Adresse darf exportiert werden',
                    'bmv_exp_internet' => 'Im Internet veröffentlichen',
                ];
                foreach ($bmvFreigaben as $feld => $label): ?>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="<?php echo $feld; ?>" name="<?php echo $feld; ?>"
                               <?php echo (!$isEdit || !empty($mitglied[$feld])) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="<?php echo $feld; ?>"><?php echo $label; ?></label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <h6>Nur lesend (vom BMV)</h6>
            <dl class="row small mb-0">
                <dt class="col-sm-3">BMV-ID</dt>
                <dd class="col-sm-9"><?php echo htmlspecialchars($mitglied['bmv_id'] ?? '–'); ?></dd>
                <dt class="col-sm-3">BMV-Status (Rohwert)</dt>
                <dd class="col-sm-9"><?php echo htmlspecialchars($mitglied['bmv_status'] ?? '–'); ?></dd>
                <dt class="col-sm-3">Verein-ID (BMV)</dt>
                <dd class="col-sm-9"><?php echo htmlspecialchars((string)($mitglied['bmv_verein_id'] ?? '–')); ?></dd>
                <dt class="col-sm-3">Letzte Änderung (BMV)</dt>
                <dd class="col-sm-9"><?php echo !empty($mitglied['bmv_aenderung']) ? date('d.m.Y H:i', strtotime($mitglied['bmv_aenderung'])) : '–'; ?></dd>
                <dt class="col-sm-3">Angelegt von (BMV)</dt>
                <dd class="col-sm-9"><?php echo htmlspecialchars($mitglied['bmv_pcanmeldename'] ?? '–'); ?></dd>
            </dl>
        </div>
        </div>
    </div>

    <div class="d-flex justify-content-between mt-3 page-actions-sticky">
        <a href="mitglieder.php" class="btn btn-secondary">
            <i class="bi bi-x"></i> Abbrechen
        </a>
        <div class="d-flex gap-2">
            <?php if ($isEdit): ?>
            <input type="hidden" name="weiter_id" id="weiterId" value="">
            <button type="submit" name="danach" value="weiter" class="btn btn-outline-primary d-none" id="speichernWeiter">
                <i class="bi bi-save"></i> Aktualisieren &amp; nächstes <i class="bi bi-chevron-right"></i>
            </button>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-save"></i> <?php echo $isEdit ? 'Aktualisieren' : 'Erstellen'; ?>
            </button>
        </div>
    </div>
</form>

<?php include 'includes/footer.php'; ?>
<?php if ($isEdit): ?>
<script>
// Vorige/Nächste: Reihenfolge der Mitgliederliste (Suche, Sortierung, Filter), sonst die vom Server
(function () {
    const aktuell = <?php echo (int)$id; ?>;
    let liste = <?php echo json_encode($navListe, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
    try {
        const gemerkt = JSON.parse(sessionStorage.getItem('mitglieder_reihenfolge') || 'null');
        if (Array.isArray(gemerkt) && gemerkt.some(e => e[0] === aktuell)) liste = gemerkt;
    } catch (e) { /* Server-Reihenfolge */ }
    const pos = liste.findIndex(e => e[0] === aktuell);
    if (pos < 0 || liste.length < 2) return;

    const form = document.querySelector('form.needs-validation');
    let geaendert = false;
    form.addEventListener('input', () => { geaendert = true; });
    form.addEventListener('change', () => { geaendert = true; });

    const knopf = (el, eintrag) => {
        if (!eintrag) { el.classList.add('disabled'); el.setAttribute('aria-disabled', 'true'); return; }
        el.href = 'mitglied_bearbeiten.php?id=' + eintrag[0];
        el.title += ': ' + eintrag[1];
        el.addEventListener('click', e => {
            if (geaendert && !confirm('Die Änderungen sind noch nicht gespeichert. Verwerfen und zu ' + eintrag[1] + ' wechseln?')) e.preventDefault();
        });
    };
    const vorige = liste[pos - 1], naechste = liste[pos + 1];
    knopf(document.getElementById('navVorige'), vorige);
    knopf(document.getElementById('navNaechste'), naechste);
    document.getElementById('navPosition').textContent = (pos + 1) + ' / ' + liste.length;
    document.getElementById('mitgliedNav').classList.remove('d-none');
    if (naechste) {
        document.getElementById('weiterId').value = naechste[0];
        const weiter = document.getElementById('speichernWeiter');
        weiter.title = 'Speichern und ' + naechste[1] + ' bearbeiten';
        weiter.classList.remove('d-none');
    }
    // Alt+← / Alt+→
    document.addEventListener('keydown', e => {
        if (!e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
        const ziel = e.key === 'ArrowLeft' ? 'navVorige' : e.key === 'ArrowRight' ? 'navNaechste' : null;
        const el = ziel && document.getElementById(ziel);
        if (el && !el.classList.contains('disabled')) { e.preventDefault(); el.click(); }
    });
})();
</script>
<?php endif; ?>
