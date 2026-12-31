<?php
// homepage_musiker.php – Homepage: Musiker-Seite (Ansicht, Funktionäre, Register mit Foto, Instrumenten und Funktionen)
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('homepage', 'lesen');
$darfSchreiben = Session::checkPermission('homepage', 'schreiben');
$db = Database::getInstance();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$darfSchreiben) throw new RuntimeException('Keine Berechtigung zum Ändern.');
        $aktion = $_POST['aktion'] ?? '';
        switch ($aktion) {
            case 'ansicht':
                $ansicht = isset(HomepageMusiker::ANSICHTEN[$_POST['ansicht'] ?? '']) ? $_POST['ansicht'] : 'register';
                $funktionen = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['funktionen'] ?? [])))));
                Homepage::speichern(['hp_musiker_ansicht' => $ansicht, 'hp_funktionen' => implode(',', $funktionen)]);
                Session::setFlashMessage('success', 'Gespeichert.');
                break;
            case 'register':
                $id = (int)($_POST['id'] ?? 0);
                $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 200);
                if ($name === '') throw new RuntimeException('Bitte einen Namen angeben.');
                if ($id) {
                    if (!$db->fetchOne("SELECT id FROM hp_register WHERE id = ?", [$id])) throw new RuntimeException('Register nicht gefunden.');
                    $db->execute("UPDATE hp_register SET name = ? WHERE id = ?", [$name, $id]);
                } else {
                    $sort = (int)$db->fetchOne("SELECT COALESCE(MAX(sortierung), 0) + 10 AS s FROM hp_register")['s'];
                    $db->execute("INSERT INTO hp_register (name, sortierung) VALUES (?, ?)", [$name, $sort]);
                    $id = (int)$db->lastInsertId();
                }
                $instr = (array)($_POST['instrumente'] ?? []);
                $funk = (array)($_POST['funktionen'] ?? []);
                if (!$instr && !$funk && empty($_POST['id'])) {
                    $vorschlag = HomepageMusiker::passendZuName($name);
                    $instr = $vorschlag['instrumente']; $funk = $vorschlag['funktionen'];
                }
                HomepageMusiker::inhaltSpeichern($id, $instr, $funk);
                $f = $_FILES['bild'] ?? null;
                if ($f && $f['error'] === UPLOAD_ERR_OK) {
                    $neu = HomepageInhalte::einzelbildSpeichern($f['tmp_name'], 'register', $f['name'], 1600);
                    $alt = $db->fetchOne("SELECT bild FROM hp_register WHERE id = ?", [$id])['bild'] ?? null;
                    $db->execute("UPDATE hp_register SET bild = ? WHERE id = ?", [$neu, $id]);
                    HomepageInhalte::dateiLoeschen($alt);
                } elseif (!empty($_POST['bild_entfernen'])) {
                    $alt = $db->fetchOne("SELECT bild FROM hp_register WHERE id = ?", [$id])['bild'] ?? null;
                    $db->execute("UPDATE hp_register SET bild = NULL WHERE id = ?", [$id]);
                    HomepageInhalte::dateiLoeschen($alt);
                }
                Session::setFlashMessage('success', 'Register „' . $name . '“ gespeichert.');
                break;
            case 'register_loeschen':
                if (!Session::checkPermission('homepage', 'loeschen')) throw new RuntimeException('Keine Berechtigung zum Löschen.');
                $r = $db->fetchOne("SELECT * FROM hp_register WHERE id = ?", [(int)($_POST['id'] ?? 0)]);
                if (!$r) throw new RuntimeException('Register nicht gefunden.');
                $db->execute("DELETE FROM hp_register WHERE id = ?", [$r['id']]);
                HomepageInhalte::dateiLoeschen($r['bild']);
                Session::setFlashMessage('success', 'Register „' . $r['name'] . '“ gelöscht.');
                break;
            case 'reihenfolge':
                foreach (array_values(array_map('intval', explode(',', (string)($_POST['reihenfolge'] ?? '')))) as $i => $rid) {
                    $db->execute("UPDATE hp_register SET sortierung = ? WHERE id = ?", [($i + 1) * 10, $rid]);
                }
                Session::setFlashMessage('success', 'Reihenfolge gespeichert.');
                break;
            case 'aus_syncopa':
                $n = HomepageMusiker::ausSyncopaRegistern();
                Session::setFlashMessage('success', $n ? "$n Register aus Syncopa übernommen." : 'Alle Syncopa-Register sind schon vorhanden.');
                break;
        }
    } catch (RuntimeException $e) {
        Session::setFlashMessage('danger', $e->getMessage());
    }
    header('Location: homepage_musiker.php');
    exit;
}

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$d = HomepageMusiker::daten();
$register = $d['register'];
$funktionsnamen = HomepageMusiker::funktionsnamen();
$gewaehlt = HomepageMusiker::gewaehlteFunktionen();
$laufend = [];
foreach (HomepageMusiker::laufendeFunktionen() as $codes) foreach ($codes as $c) $laufend[$c] = ($laufend[$c] ?? 0) + 1;
// Gewählte zuerst (in ihrer Reihenfolge), dann Funktionen mit Inhabern, dann der Rest
$funktionsliste = $gewaehlt;
foreach (array_keys($laufend) as $c) if (!in_array($c, $funktionsliste, true)) $funktionsliste[] = $c;
foreach (array_keys($funktionsnamen) as $c) if (!in_array((int)$c, $funktionsliste, true)) $funktionsliste[] = (int)$c;
$instrumente = $db->fetchAll("SELECT t.id, t.name, r.name AS register FROM instrument_typen t LEFT JOIN register r ON r.id = t.register_id ORDER BY r.sortierung, t.name");
$ansicht = Homepage::wert('hp_musiker_ansicht');
$keineZustimmung = (int)$db->fetchOne("SELECT COUNT(*) AS n FROM mitglieder WHERE homepage = 0 AND mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE aktiv = 1 AND gast = 0)")['n'];

include 'includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h2 mb-0"><i class="bi bi-people"></i> Homepage – Musiker</h1>
    <a href="../index.php/mitglieder" target="_blank" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up-right"></i> Seite ansehen</a>
</div>
<p class="small text-muted">
    Gezeigt werden <strong><?php echo (int)$d['anzahl']; ?></strong> aktive Musikerinnen und Musiker (Mitgliedsart „zählt als aktiv“).
    <?php if ($keineZustimmung): ?><?php echo $keineZustimmung; ?> weitere haben beim Mitglied „Auf der Homepage zeigen“ ausgeschaltet.<?php endif; ?>
    Fotos erscheinen nur, wenn beim Mitglied ein <strong>Homepage-Foto</strong> hinterlegt ist.
</p>

<div class="row g-3">
    <div class="col-lg-5">
        <form method="POST" class="card mb-3">
            <input type="hidden" name="aktion" value="ansicht">
            <div class="card-header"><h5 class="mb-0">Ansicht & Funktionäre</h5></div>
            <fieldset class="card-body" <?php echo $darfSchreiben ? '' : 'disabled'; ?>>
                <?php foreach (HomepageMusiker::ANSICHTEN as $k => $n): ?>
                <div class="form-check"><input class="form-check-input" type="radio" name="ansicht" value="<?php echo $k; ?>" id="a_<?php echo $k; ?>" <?php echo $ansicht === $k ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="a_<?php echo $k; ?>"><?php echo $h($n); ?></label></div>
                <?php endforeach; ?>
                <div class="small text-muted mt-3 mb-1">Funktionäre („Vorstand“) – anhaken und in die gewünschte Reihenfolge ziehen:</div>
                <ul class="list-group" id="funktionsListe" style="max-height:420px;overflow:auto">
                    <?php foreach ($funktionsliste as $c): if (!isset($funktionsnamen[$c])) continue; ?>
                    <li class="list-group-item py-1 d-flex align-items-center gap-2">
                        <i class="bi bi-grip-vertical text-muted fl-griff" style="cursor:grab"></i>
                        <input class="form-check-input mt-0" type="checkbox" name="funktionen[]" value="<?php echo (int)$c; ?>" id="f_<?php echo (int)$c; ?>" <?php echo in_array($c, $gewaehlt, true) ? 'checked' : ''; ?>>
                        <label class="form-check-label small flex-grow-1" for="f_<?php echo (int)$c; ?>"><?php echo $h($funktionsnamen[$c]); ?></label>
                        <?php if (!empty($laufend[$c])): ?><span class="badge bg-light text-dark border"><?php echo $laufend[$c]; ?></span><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <div class="form-text">Die Zahl zeigt, wie viele Mitglieder die Funktion gerade haben (laut BMV bzw. Laufbahn beim Mitglied).</div>
                <button class="btn btn-primary mt-3"><i class="bi bi-save"></i> Speichern</button>
            </fieldset>
        </form>

        <?php if (!empty($d['ohne_hauptinstrument'])): ?>
        <div class="card mb-3"><div class="card-header"><h5 class="mb-0 text-warning-emphasis"><i class="bi bi-star"></i> Kein Hauptinstrument markiert (<?php echo count($d['ohne_hauptinstrument']); ?>)</h5></div>
            <div class="card-body small">
                <?php foreach ($d['ohne_hauptinstrument'] as $i => $m): ?><?php echo $i ? ', ' : ''; ?><a href="mitglied_detail.php?id=<?php echo (int)$m['id']; ?>#laufbahn"><?php echo $h(HomepageMusiker::vollerName($m)); ?></a><?php endforeach; ?>
                <div class="text-muted mt-1">Diese Personen haben mehrere Instrumente, aber keines mit Stern. Auf der Homepage stehen sie beim zuletzt begonnenen Instrument, das sie gerade spielen. Name anklicken und in der Laufbahn beim Instrument „Hauptinstrument“ anhaken.</div>
            </div></div>
        <?php endif; ?>

        <?php if ($d['ohne_register']): ?>
        <div class="card"><div class="card-header"><h5 class="mb-0 text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i> In keinem Register (<?php echo count($d['ohne_register']); ?>)</h5></div>
            <div class="card-body small">
                <?php echo $h(implode(', ', array_map([HomepageMusiker::class, 'vollerName'], $d['ohne_register']))); ?>
                <div class="text-muted mt-1">Ihr Instrument bzw. ihre Funktion ist keinem Register zugeordnet – bei einem Register ergänzen, beim Mitglied das Instrument eintragen oder dort das Register selbst wählen.</div>
            </div></div>
        <?php endif; ?>
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                <h5 class="mb-0 me-auto">Register</h5>
                <?php if ($darfSchreiben): ?>
                <form method="POST"><input type="hidden" name="aktion" value="aus_syncopa"><button class="btn btn-sm btn-outline-secondary" title="Je Syncopa-Register ein Homepage-Register mit dessen Instrumenten"><i class="bi bi-magic"></i> Aus Syncopa-Registern</button></form>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <p class="small text-muted">Ein Register auf der Homepage kann mehrere Instrumente und Funktionen zusammenfassen (z. B. „Kapellmeister, Stabführer, Marketenderin“). Musiker stehen im Register ihres <strong>Hauptinstruments</strong>; Funktionen gelten zusätzlich (dadurch auch in mehreren Registern). Beim Mitglied lässt sich das Register auch selbst wählen.</p>
                <div id="registerListe">
                <?php foreach ($register as $r): ?>
                    <details class="border rounded mb-2" data-id="<?php echo (int)$r['id']; ?>">
                        <summary class="p-2 d-flex align-items-center gap-2">
                            <i class="bi bi-grip-vertical text-muted rl-griff" style="cursor:grab"></i>
                            <?php if ($r['bild'] && Homepage::datei($r['bild'])): ?><img src="uploads/<?php echo $h($r['bild']); ?>" alt="" style="width:48px;height:32px;object-fit:cover" class="rounded"><?php endif; ?>
                            <strong class="me-auto"><?php echo $h($r['name']); ?></strong>
                            <span class="badge bg-secondary"><?php echo count($r['mitglieder']); ?> Personen</span>
                        </summary>
                        <form method="POST" enctype="multipart/form-data" class="p-2 border-top">
                            <input type="hidden" name="aktion" value="register"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <fieldset <?php echo $darfSchreiben ? '' : 'disabled'; ?>>
                            <div class="row g-2">
                                <div class="col-md-7"><label class="form-label small">Name</label><input class="form-control form-control-sm" name="name" value="<?php echo $h($r['name']); ?>" required></div>
                                <div class="col-md-5"><label class="form-label small">Foto</label><input type="file" class="form-control form-control-sm" name="bild" accept="image/jpeg,image/png,image/webp">
                                    <?php if ($r['bild']): ?><div class="form-check small"><input class="form-check-input" type="checkbox" name="bild_entfernen" value="1" id="be_<?php echo (int)$r['id']; ?>"><label class="form-check-label" for="be_<?php echo (int)$r['id']; ?>">Foto entfernen</label></div><?php endif; ?></div>
                                <div class="col-md-7"><label class="form-label small">Instrumente</label>
                                    <select class="form-select form-select-sm" name="instrumente[]" multiple size="8">
                                        <?php $grp = null; foreach ($instrumente as $t): if ($t['register'] !== $grp): if ($grp !== null) echo '</optgroup>'; $grp = $t['register']; echo '<optgroup label="' . $h($grp ?: 'ohne Register') . '">'; endif; ?>
                                        <option value="<?php echo (int)$t['id']; ?>" <?php echo in_array((int)$t['id'], $r['instrumente'], true) ? 'selected' : ''; ?>><?php echo $h($t['name']); ?></option>
                                        <?php endforeach; if ($grp !== null) echo '</optgroup>'; ?>
                                    </select></div>
                                <div class="col-md-5"><label class="form-label small">Funktionen</label>
                                    <select class="form-select form-select-sm" name="funktionen[]" multiple size="8">
                                        <?php foreach ($funktionsnamen as $c => $n): ?><option value="<?php echo (int)$c; ?>" <?php echo in_array((int)$c, $r['funktionen'], true) ? 'selected' : ''; ?>><?php echo $h($n); ?></option><?php endforeach; ?>
                                    </select></div>
                            </div>
                            <div class="form-text">Mehrfachauswahl mit Strg bzw. ⌘.</div>
                            <div class="small mt-1"><strong>Darin:</strong> <?php echo $r['mitglieder'] ? $h(implode(', ', array_map([HomepageMusiker::class, 'vollerName'], $r['mitglieder']))) : '<span class="text-muted">niemand</span>'; ?></div>
                            <div class="d-flex justify-content-between mt-2">
                                <button class="btn btn-primary btn-sm"><i class="bi bi-save"></i> Speichern</button>
                                <button type="submit" form="rl_<?php echo (int)$r['id']; ?>" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                            </div>
                            </fieldset>
                        </form>
                        <form method="POST" id="rl_<?php echo (int)$r['id']; ?>" onsubmit="return confirm('Register „<?php echo $h(addslashes($r['name'])); ?>“ löschen?');">
                            <input type="hidden" name="aktion" value="register_loeschen"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"></form>
                    </details>
                <?php endforeach; ?>
                </div>
                <?php if ($darfSchreiben): ?>
                <form method="POST" class="d-flex gap-2 mt-3">
                    <input type="hidden" name="aktion" value="register">
                    <input class="form-control form-control-sm" name="name" placeholder="Neues Register, z. B. Flügelhorn" required>
                    <button class="btn btn-outline-primary btn-sm text-nowrap"><i class="bi bi-plus-lg"></i> Anlegen</button>
                </form>
                <div class="form-text">Instrumente und Funktionen, die zum Namen passen, werden vorgeschlagen und lassen sich danach ändern.</div>
                <form method="POST" id="reihenfolgeForm"><input type="hidden" name="aktion" value="reihenfolge"><input type="hidden" name="reihenfolge" id="reihenfolgeWert"></form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
(function () {
    if (!window.Sortable) return;
    Sortable.create(document.getElementById('funktionsListe'), { handle: '.fl-griff', animation: 150 });
    const rl = document.getElementById('registerListe'), form = document.getElementById('reihenfolgeForm');
    if (rl && form) Sortable.create(rl, { handle: '.rl-griff', animation: 150, onEnd: () => {
        document.getElementById('reihenfolgeWert').value = [...rl.children].map(d => d.dataset.id).join(',');
        form.submit();
    } });
})();
</script>

<?php include 'includes/footer.php'; ?>
