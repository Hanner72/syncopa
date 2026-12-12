<?php
// noten_akm.php
// AKM-Zuweisung: zu jedem Stück das Werk aus dem AKM-Verzeichnis wählen – mit Vorschlägen, sichere auf einmal
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('noten', 'schreiben');

if (!AkmWerke::pflicht()) {
    Session::setFlashMessage('danger', 'Das AKM-Verzeichnis kommt aus dem BMV. Bitte zuerst unter Einstellungen den BMV einrichten.');
    header('Location: noten.php');
    exit;
}

$fehler = null;
try {
    AkmWerke::holenFallsNoetig();
} catch (RuntimeException $e) {
    $fehler = $e->getMessage();
}

$vorschlaegeFuer = fn(array $n, int $anzahl) => AkmWerke::vorschlaege($n['titel'], $n['komponist'], $n['arrangeur'], $anzahl);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['aktion'] ?? '') === 'sichere') {
            // Nur die angehakten Stücke; das Werk wird neu ermittelt und nicht aus dem Formular übernommen
            $ids = array_flip(array_map('intval', (array)($_POST['noten'] ?? [])));
            $anzahl = 0;
            $db = Database::getInstance();
            $db->beginTransaction();
            try {
                foreach ((new Noten())->getAll() as $n) {
                    if ($n['akm_adresse'] || !isset($ids[(int)$n['id']])) continue;
                    $v = $vorschlaegeFuer($n, 1)[0] ?? null;
                    if ($v && $v['sicher']) { AkmWerke::zuweisen((int)$n['id'], $v['adresse']); $anzahl++; }
                }
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollback();
                throw $e;
            }
            Session::setFlashMessage('success', $anzahl === 1 ? '1 Stück zugewiesen.' : $anzahl . ' Stücke zugewiesen.');
        } elseif (($_POST['aktion'] ?? '') === 'verzeichnis') {
            Session::setFlashMessage('success', 'AKM-Verzeichnis erneuert: ' . number_format(AkmWerke::holen(new BmvApi()), 0, ',', '.') . ' Werke.');
        }
    } catch (RuntimeException $e) {
        Session::setFlashMessage('danger', $e->getMessage());
    }
    header('Location: noten_akm.php');
    exit;
}

$sicher = $offen = $zugewiesen = [];
foreach ((new Noten())->getAll() as $n) {
    if ($n['akm_adresse']) { $zugewiesen[] = $n; continue; }
    $n['vorschlaege'] = $fehler ? [] : $vorschlaegeFuer($n, 3);
    if ($n['vorschlaege'] && $n['vorschlaege'][0]['sicher']) $sicher[] = $n; else $offen[] = $n;
}
$h       = fn($s) => htmlspecialchars((string)$s);
$von     = fn($n) => implode(', ', array_filter([$n['komponist'], $n['arrangeur'] ? 'Bearb. ' . $n['arrangeur'] : null])) ?: 'ohne Komponist';
$werkZu  = fn($w) => implode(' · ', array_filter([$w['komponist'] ?: 'Komponist nicht angegeben', $w['arrangeur'] ? 'Bearb. ' . $w['arrangeur'] : null, 'Werk-Nr. ' . $w['nummer']]));

include 'includes/header.php';
?>

<div class="page-header">
    <h1 class="page-title"><i class="bi bi-patch-check"></i> AKM-Zuweisung</h1>
    <a href="noten.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Zu den Noten</a>
</div>

<?php if ($fehler): ?>
<div class="alert alert-permanent alert-danger"><i class="bi bi-exclamation-triangle"></i> <?php echo $h($fehler); ?></div>
<?php endif; ?>

<p class="text-muted">
    Nur Stücke mit AKM-Zuweisung können bei Ausrückungen gewählt werden.
    Zugewiesen: <strong id="akmFertig"><?php echo count($zugewiesen); ?></strong> von <?php echo count($zugewiesen) + count($sicher) + count($offen); ?>.
</p>

<?php if ($sicher): ?>
<form method="POST" class="card mb-4" id="akmSichere">
    <input type="hidden" name="aktion" value="sichere">
    <div class="card-header"><h5 class="mb-0">Sichere Treffer <span class="text-muted">(<?php echo count($sicher); ?>)</span></h5>
        <small class="text-muted">Titel und Komponist stimmen überein. Was nicht passt, abhaken.</small></div>
    <div class="list-group list-group-flush" style="max-height:420px; overflow-y:auto">
        <?php foreach ($sicher as $n): $w = $n['vorschlaege'][0]; ?>
        <label class="list-group-item d-flex gap-3">
            <input class="form-check-input flex-shrink-0" type="checkbox" name="noten[]" value="<?php echo (int)$n['id']; ?>" checked>
            <span><strong><?php echo $h($n['titel']); ?></strong> <span class="text-muted"><?php echo $h($von($n)); ?></span>
                <small class="d-block text-muted"><i class="bi bi-arrow-right"></i> <?php echo $h($w['titel']); ?> · <?php echo $h($werkZu($w)); ?></small></span>
        </label>
        <?php endforeach; ?>
    </div>
    <div class="card-footer text-end"><button type="submit" class="btn btn-primary"><i class="bi bi-check2-all"></i> Angehakte zuweisen</button></div>
</form>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0">Selbst auswählen <span class="text-muted">(<span id="akmOffen"><?php echo count($offen); ?></span>)</span></h5>
        <input type="search" class="form-control form-control-sm akm-filter" data-liste="akmListeOffen" style="max-width:240px" placeholder="Stück suchen …" aria-label="Stück suchen">
    </div>
    <?php if (!$offen): ?><div class="card-body text-muted">Hier ist nichts mehr offen.</div><?php endif; ?>
    <div class="list-group list-group-flush" id="akmListeOffen">
        <?php foreach ($offen as $n): ?>
        <div class="list-group-item akm-stueck" data-id="<?php echo (int)$n['id']; ?>" data-titel="<?php echo $h($n['titel']); ?>" data-komponist="<?php echo $h($n['komponist']); ?>" data-arrangeur="<?php echo $h($n['arrangeur']); ?>">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div><strong><?php echo $h($n['titel']); ?></strong><div class="small text-muted"><?php echo $h($von($n)); ?></div></div>
                <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0 akm-suchen"><i class="bi bi-search"></i> Suchen</button>
            </div>
            <?php if ($n['vorschlaege']): ?>
            <div class="d-flex flex-column gap-1 mt-2">
                <?php foreach ($n['vorschlaege'] as $w): ?>
                <button type="button" class="btn btn-sm btn-outline-primary text-start akm-nehmen" data-adresse="<?php echo $h($w['adresse']); ?>">
                    <?php echo $h($w['titel']); ?> <small>· <?php echo $h($werkZu($w)); ?></small><?php if ($w['anderer_komponist']): ?> <span class="badge bg-warning text-dark">anderer Komponist</span><?php endif; ?>
                </button>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="small text-muted mt-1">Kein Vorschlag im Verzeichnis gefunden.</div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($zugewiesen): ?>
<details class="card mb-4">
    <summary class="card-header"><strong>Schon zugewiesen</strong> <span class="text-muted">(<?php echo count($zugewiesen); ?>)</span></summary>
    <div class="card-body pb-2"><input type="search" class="form-control form-control-sm akm-filter" data-liste="akmListeFertig" style="max-width:240px" placeholder="Stück suchen …" aria-label="Zugewiesenes Stück suchen"></div>
    <div class="list-group list-group-flush" id="akmListeFertig">
        <?php foreach ($zugewiesen as $n): ?>
        <div class="list-group-item d-flex justify-content-between align-items-start gap-2 akm-stueck" data-id="<?php echo (int)$n['id']; ?>" data-titel="<?php echo $h($n['titel']); ?>" data-komponist="<?php echo $h($n['komponist']); ?>" data-arrangeur="<?php echo $h($n['arrangeur']); ?>">
            <div><strong><?php echo $h($n['titel']); ?></strong> <span class="text-muted"><?php echo $h($von($n)); ?></span>
                <div class="small text-muted"><i class="bi bi-arrow-right"></i> <?php echo $h($n['akm_titel']); ?> · <?php echo $h($werkZu(['komponist' => $n['akm_komponist'], 'arrangeur' => $n['akm_arrangeur'], 'nummer' => $n['akm_nummer']])); ?></div></div>
            <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0 akm-suchen"><i class="bi bi-pencil"></i> Ändern</button>
        </div>
        <?php endforeach; ?>
    </div>
</details>
<?php endif; ?>

<form method="POST" class="text-muted small d-flex flex-wrap align-items-center gap-2">
    <input type="hidden" name="aktion" value="verzeichnis">
    <span>AKM-Verzeichnis: <?php echo number_format(AkmWerke::anzahl(), 0, ',', '.'); ?> Werke<?php if ($stand = AkmWerke::stand()): ?>, geholt am <?php echo date('d.m.Y', strtotime($stand)); ?><?php endif; ?>. Es wird wöchentlich erneuert.</span>
    <button type="submit" class="btn btn-sm btn-outline-secondary">Jetzt erneuern</button>
</form>

<div class="modal fade" id="akmModal" tabindex="-1" aria-labelledby="akmModalTitel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="akmModalTitel"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button></div>
        <div class="modal-body">
            <input type="search" class="form-control mb-3" id="akmSuche" placeholder="Titel, Komponist oder Bearbeiter …" autocomplete="off" aria-label="AKM-Werk suchen">
            <div id="akmTreffer"></div>
        </div>
    </div></div>
</div>

<script src="assets/js/akm.js?v=<?php echo urlencode(APP_VERSION); ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    let zeile = null;
    const fenster = document.getElementById('akmModal');
    const feld = document.getElementById('akmSuche');

    function zuweisen(z, adresse) {
        return fetch('api/noten_akm.php', { method: 'POST', body: new URLSearchParams({ noten_id: z.dataset.id, adresse: adresse }) })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.success) throw new Error(d.message);
                showToast('„' + z.dataset.titel + '“ zugewiesen.', 'success');
                if (z.closest('#akmListeOffen')) {
                    z.remove();
                    const offen = document.getElementById('akmOffen'), fertig = document.getElementById('akmFertig');
                    offen.textContent = parseInt(offen.textContent, 10) - 1;
                    fertig.textContent = parseInt(fertig.textContent, 10) + 1;
                } else {
                    location.reload();
                }
            })
            .catch(function (e) { showToast(e instanceof TypeError || e instanceof SyntaxError ? 'Nicht gespeichert. Bitte die Verbindung prüfen.' : e.message, 'danger'); });
    }
    const suche = AkmAuswahl.verbinden(feld, document.getElementById('akmTreffer'),
        function () { return zeile ? { titel: zeile.dataset.titel, komponist: zeile.dataset.komponist, arrangeur: zeile.dataset.arrangeur } : {}; },
        function (w) { bootstrap.Modal.getOrCreateInstance(fenster).hide(); zuweisen(zeile, w.adresse); });

    document.querySelectorAll('.akm-nehmen').forEach(function (b) {
        b.addEventListener('click', function () { b.disabled = true; zuweisen(b.closest('.akm-stueck'), b.dataset.adresse).finally(function () { b.disabled = false; }); });
    });
    document.querySelectorAll('.akm-suchen').forEach(function (b) {
        b.addEventListener('click', function () {
            zeile = b.closest('.akm-stueck');
            document.getElementById('akmModalTitel').textContent = zeile.dataset.titel;
            feld.value = '';
            suche.laden();
            bootstrap.Modal.getOrCreateInstance(fenster).show();
        });
    });
    fenster.addEventListener('shown.bs.modal', function () { feld.focus(); });
    document.querySelectorAll('.akm-filter').forEach(function (f) {
        f.addEventListener('input', function () {
            const q = f.value.toLowerCase();
            document.querySelectorAll('#' + f.dataset.liste + ' .akm-stueck').forEach(function (z) {
                z.classList.toggle('d-none', q !== '' && !(z.dataset.titel + ' ' + z.dataset.komponist + ' ' + z.dataset.arrangeur).toLowerCase().includes(q));
            });
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
