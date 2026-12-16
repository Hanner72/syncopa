<?php
// ausrueckung_stuecke.php
// Gespielte Stücke einer Ausrückung eintragen – für das Handy gemacht: Stück suchen, antippen, fertig (sofort gespeichert)
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('ausrueckungen', 'schreiben');

$id  = (int)($_GET['id'] ?? 0);
$obj = new Ausrueckung();
$ausrueckung = $id ? $obj->getById($id) : null;
if (!$ausrueckung) {
    Session::setFlashMessage('danger', 'Ausrückung nicht gefunden');
    header('Location: ausrueckungen.php');
    exit;
}
if ($obj->akmGemeldetAm($id)) {
    Session::setFlashMessage('danger', 'Diese Ausrückung wurde schon an die AKM gemeldet. Stücke können nicht mehr geändert werden.');
    header('Location: ausrueckung_detail.php?id=' . $id);
    exit;
}

$gewaehlt = array_column($obj->getNoten($id), null, 'noten_id');
$pflicht  = AkmWerke::pflicht();
$alle     = (new Noten())->getAll();
$ohneAkm  = $pflicht ? count(array_filter($alle, fn($n) => !$n['akm_adresse'])) : 0;

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h3 mb-1"><i class="bi bi-music-note-list"></i> Stücke eintragen</h1>
        <div class="text-muted"><?php echo htmlspecialchars($ausrueckung['titel']); ?>, <?php echo htmlspecialchars(TerminZeitraum::datum($ausrueckung['start_datum'], $ausrueckung['ende_datum'], $ausrueckung['ganztaegig'])); ?></div>
    </div>
    <a href="ausrueckung_detail.php?id=<?php echo (int)$id; ?>" class="btn btn-success flex-shrink-0"><i class="bi bi-check-lg"></i> Fertig</a>
</div>

<div class="stk-kopf">
    <input type="search" class="form-control form-control-lg" id="stkSuche" placeholder="Titel oder Komponist suchen …" autocomplete="off" aria-label="Stück suchen">
    <div class="btn-group w-100 mt-2" role="group" aria-label="Anzeige">
        <button type="button" class="btn btn-outline-primary active" data-ansicht="alle" aria-pressed="true">Alle Stücke</button>
        <button type="button" class="btn btn-outline-primary" data-ansicht="gewaehlt" aria-pressed="false">Gespielt (<span id="stkZahl"><?php echo count($gewaehlt); ?></span>)</button>
    </div>
</div>

<div class="card"><ul class="list-group list-group-flush" id="stkListe">
    <?php foreach ($alle as $n):
        $nid = (int)$n['id'];
        $an  = isset($gewaehlt[$nid]);
        $gesperrt = $pflicht && !$n['akm_adresse'] && !$an;
        $zusatz = implode(', ', array_filter([$n['komponist'], $n['arrangeur'] ? 'Bearb. ' . $n['arrangeur'] : null])); ?>
    <li class="list-group-item stk<?php echo $an ? ' an' : ''; ?><?php echo $gesperrt ? ' gesperrt' : ''; ?>" data-id="<?php echo $nid; ?>"
        data-such="<?php echo htmlspecialchars(AkmWerke::normal($n['titel'] . ' ' . $n['komponist'] . ' ' . $n['arrangeur'] . ' ' . $n['archiv_nummer'])); ?>">
        <button type="button" class="stk-wahl" aria-pressed="<?php echo $an ? 'true' : 'false'; ?>" <?php echo $gesperrt ? 'disabled' : ''; ?>>
            <i class="bi <?php echo $gesperrt ? 'bi-lock' : ($an ? 'bi-check-circle-fill' : 'bi-circle'); ?>"></i>
            <span><strong><?php echo htmlspecialchars($n['titel']); ?></strong><?php if ($zusatz !== ''): ?><small class="d-block text-muted"><?php echo htmlspecialchars($zusatz); ?></small><?php endif; ?></span>
        </button>
        <?php if ($gesperrt): ?>
            <?php if (Session::checkPermission('noten', 'schreiben')): ?>
            <a class="btn btn-sm btn-outline-secondary flex-shrink-0" href="noten_bearbeiten.php?id=<?php echo $nid; ?>#akm">AKM zuweisen</a>
            <?php else: ?><small class="text-muted flex-shrink-0">AKM fehlt</small><?php endif; ?>
        <?php else: ?>
        <div class="stk-anzahl">
            <button type="button" class="btn btn-outline-secondary" data-schritt="-1" aria-label="Einmal weniger">−</button>
            <output aria-label="Wie oft gespielt"><?php echo $an ? (int)$gewaehlt[$nid]['anzahl'] : 1; ?></output>
            <button type="button" class="btn btn-outline-secondary" data-schritt="1" aria-label="Einmal öfter">+</button>
        </div>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
    <li class="list-group-item text-muted d-none" id="stkLeer">Kein Stück gefunden.</li>
</ul></div>

<?php if ($ohneAkm): ?>
<p class="text-muted small mt-3"><i class="bi bi-lock"></i> <?php echo (int)$ohneAkm; ?> Stücke haben keine AKM-Zuweisung und können nicht gewählt werden.
    <?php if (Session::checkPermission('noten', 'schreiben')): ?><a href="noten_akm.php">AKM-Zuweisung öffnen</a><?php endif; ?></p>
<?php endif; ?>

<style>
.stk-kopf { position: sticky; top: var(--topbar-h); z-index: 5; background: var(--bs-body-bg); padding: .5rem 0 .75rem; }
.stk { display: flex; align-items: center; gap: .5rem; padding: .25rem .75rem; }
.stk-wahl { flex: 1 1 auto; min-width: 0; min-height: 3rem; display: flex; align-items: center; gap: .75rem; background: none; border: 0; padding: .35rem 0; text-align: left; color: inherit; }
.stk-wahl > i { font-size: 1.4rem; color: var(--bs-secondary-color); }
.stk-wahl span { min-width: 0; overflow-wrap: anywhere; }
.stk.an { background: rgba(var(--bs-success-rgb), .1); }
.stk.an .stk-wahl > i { color: var(--bs-success); }
.stk.gesperrt .stk-wahl { opacity: .55; }
.stk-anzahl { display: none; align-items: center; gap: .25rem; flex-shrink: 0; }
.stk.an .stk-anzahl { display: flex; }
.stk-anzahl .btn { width: 2.5rem; height: 2.5rem; padding: 0; font-size: 1.2rem; line-height: 1; }
.stk-anzahl output { min-width: 1.6rem; text-align: center; font-weight: 600; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const ausrueckungId = <?php echo (int)$id; ?>;
    const suche = document.getElementById('stkSuche');
    const zeilen = Array.from(document.querySelectorAll('.stk'));
    let ansicht = 'alle';

    // wie AkmWerke::normal(): Umlaute ausschreiben, Sonderzeichen weglassen
    function normal(s) {
        return s.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
            .normalize('NFD').replace(/[̀-ͯ'’]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
    }
    function filtern() {
        const woerter = normal(suche.value).split(' ').filter(Boolean);
        let sichtbar = 0;
        zeilen.forEach(function (z) {
            const zeigen = (ansicht === 'alle' || z.classList.contains('an')) && woerter.every(function (w) { return z.dataset.such.includes(w); });
            z.classList.toggle('d-none', !zeigen);
            if (zeigen) sichtbar++;
        });
        document.getElementById('stkLeer').classList.toggle('d-none', sichtbar > 0);
    }
    function senden(z, daten) {
        daten.ausrueckung_id = ausrueckungId;
        daten.noten_id = z.dataset.id;
        return fetch('api/ausrueckung_stuecke.php', { method: 'POST', body: new URLSearchParams(daten) })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (!d.success) throw new Error(d.message || 'Nicht gespeichert'); window.bmvAbgleichBald?.(); });
    }
    function setzen(z, an) {
        z.classList.toggle('an', an);
        const knopf = z.querySelector('.stk-wahl');
        knopf.setAttribute('aria-pressed', an ? 'true' : 'false');
        knopf.querySelector('i').className = 'bi ' + (an ? 'bi-check-circle-fill' : 'bi-circle');
        document.getElementById('stkZahl').textContent = document.querySelectorAll('.stk.an').length;
    }
    function fehler(e) {
        showToast(e instanceof TypeError || e instanceof SyntaxError ? 'Nicht gespeichert. Bitte die Verbindung prüfen.' : e.message, 'danger');
    }

    zeilen.forEach(function (z) {
        const knopf = z.querySelector('.stk-wahl');
        knopf.addEventListener('click', function () {
            if (z._laeuft) return;
            const an = !z.classList.contains('an');
            z._laeuft = true;
            setzen(z, an);
            senden(z, { aktion: an ? 'dazu' : 'weg' })
                .then(function () { if (!an) z.querySelector('output').textContent = '1'; })
                .catch(function (e) { setzen(z, !an); fehler(e); })
                .finally(function () { z._laeuft = false; });
        });
        z.querySelectorAll('[data-schritt]').forEach(function (b) {
            b.addEventListener('click', function () {
                if (z._laeuft) return;
                const feld = z.querySelector('output');
                const alt = parseInt(feld.textContent, 10);
                const neu = Math.min(99, Math.max(1, alt + parseInt(b.dataset.schritt, 10)));
                if (neu === alt) return;
                z._laeuft = true;
                feld.textContent = neu;
                senden(z, { aktion: 'anzahl', anzahl: neu })
                    .catch(function (e) { feld.textContent = alt; fehler(e); })
                    .finally(function () { z._laeuft = false; });
            });
        });
    });
    suche.addEventListener('input', filtern);
    document.querySelectorAll('[data-ansicht]').forEach(function (b) {
        b.addEventListener('click', function () {
            ansicht = b.dataset.ansicht;
            document.querySelectorAll('[data-ansicht]').forEach(function (x) { x.classList.toggle('active', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
            filtern();
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
