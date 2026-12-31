<?php
// homepage_galerien.php – Homepage: Bildergalerien (Liste, Galerie bearbeiten, Bilder hochladen und ordnen)
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('homepage', 'lesen');
$darfSchreiben = Session::checkPermission('homepage', 'schreiben');
$darfLoeschen = Session::checkPermission('homepage', 'loeschen');
$db = Database::getInstance();
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$neu = isset($_GET['neu']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $aktion = $_POST['aktion'] ?? 'speichern';
        if ($aktion === 'loeschen') {
            if (!$darfLoeschen) throw new RuntimeException('Keine Berechtigung zum Löschen.');
            $g = $db->fetchOne("SELECT id, titel FROM hp_galerien WHERE id = ?", [(int)$_POST['id']]);
            if (!$g) throw new RuntimeException('Galerie nicht gefunden.');
            $bilder = $db->fetchAll("SELECT datei, vorschau FROM hp_galerie_bilder WHERE galerie_id = ?", [$g['id']]);
            $db->execute("DELETE FROM hp_galerien WHERE id = ?", [$g['id']]); // Bilder fallen mit (Fremdschlüssel)
            foreach ($bilder as $b) { HomepageInhalte::dateiLoeschen($b['datei']); HomepageInhalte::dateiLoeschen($b['vorschau']); }
            @rmdir(UPLOAD_DIR . '/' . Homepage::ORDNER . '/galerien/' . (int)$g['id'] . '/thumbs');
            @rmdir(UPLOAD_DIR . '/' . Homepage::ORDNER . '/galerien/' . (int)$g['id']);
            Session::setFlashMessage('success', 'Galerie „' . $g['titel'] . '“ mit ' . count($bilder) . ' Bildern gelöscht.');
            header('Location: homepage_galerien.php');
            exit;
        }
        if (!$darfSchreiben) throw new RuntimeException('Keine Berechtigung zum Ändern.');
        if ($aktion === 'startbild_automatisch') {
            Homepage::speichern(['hp_startbild' => '']);
            Session::setFlashMessage('success', 'Titelbild der Startseite: wieder automatisch (neueste Galerie).');
            header('Location: homepage_galerien.php');
            exit;
        }
        $titel = trim((string)($_POST['titel'] ?? ''));
        if ($titel === '') throw new RuntimeException('Bitte einen Titel angeben.');
        $datum = trim((string)($_POST['datum'] ?? ''));
        if ($datum !== '' && !DateTime::createFromFormat('Y-m-d', $datum)) throw new RuntimeException('Datum ungültig.');
        $jahr = (int)($_POST['jahr'] ?? 0) ?: ($datum !== '' ? (int)substr($datum, 0, 4) : (int)date('Y'));
        $werte = [$titel, $jahr, $datum ?: null, HomepageHtml::sauber((string)($_POST['beschreibung'] ?? '')), !empty($_POST['veroeffentlicht']) ? 1 : 0, (int)($_POST['sortierung'] ?? 0)];
        if ($id) {
            $slug = trim((string)($_POST['slug'] ?? '')) !== '' ? HomepageInhalte::eindeutigerSlug('hp_galerien', (string)$_POST['slug'], $id)
                  : (string)$db->fetchOne("SELECT slug FROM hp_galerien WHERE id = ?", [$id])['slug'];
            $db->execute("UPDATE hp_galerien SET titel = ?, jahr = ?, datum = ?, beschreibung = ?, veroeffentlicht = ?, sortierung = ?, slug = ? WHERE id = ?", [...$werte, $slug, $id]);
            Session::setFlashMessage('success', 'Galerie gespeichert.');
        } else {
            $slug = HomepageInhalte::eindeutigerSlug('hp_galerien', $jahr . '-' . $titel);
            $db->execute("INSERT INTO hp_galerien (titel, jahr, datum, beschreibung, veroeffentlicht, sortierung, slug, erstellt_am) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [...$werte, $slug]);
            $id = (int)$db->lastInsertId();
            Session::setFlashMessage('success', 'Galerie angelegt – jetzt Bilder hinzufügen.');
        }
        header('Location: homepage_galerien.php?id=' . $id);
        exit;
    } catch (RuntimeException $e) {
        Session::setFlashMessage('danger', $e->getMessage());
        header('Location: homepage_galerien.php' . ($id ? '?id=' . $id : '?neu=1'));
        exit;
    }
}

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
// Titelbild der Startseite (Einstellung hp_startbild; leer = neueste Galerie)
$startbildId = (int)Homepage::wert('hp_startbild');
$startbild = $startbildId ? $db->fetchOne("SELECT b.id, b.vorschau, g.id AS galerie_id, g.titel, g.jahr, g.veroeffentlicht FROM hp_galerie_bilder b JOIN hp_galerien g ON g.id = b.galerie_id WHERE b.id = ?", [$startbildId]) : null;
$galerie = $id ? $db->fetchOne("SELECT * FROM hp_galerien WHERE id = ?", [$id]) : null;
if ($id && !$galerie) { Session::setFlashMessage('danger', 'Galerie nicht gefunden.'); header('Location: homepage_galerien.php'); exit; }
$bilder = $galerie ? $db->fetchAll("SELECT * FROM hp_galerie_bilder WHERE galerie_id = ? ORDER BY sortierung, id", [$id]) : [];
$liste = (!$galerie && !$neu) ? $db->fetchAll(
    "SELECT g.*, (SELECT COUNT(*) FROM hp_galerie_bilder b WHERE b.galerie_id = g.id) AS anzahl,
            COALESCE((SELECT vorschau FROM hp_galerie_bilder b WHERE b.id = g.titelbild_id),
                     (SELECT vorschau FROM hp_galerie_bilder b WHERE b.galerie_id = g.id ORDER BY sortierung, id LIMIT 1)) AS titelbild
     FROM hp_galerien g ORDER BY g.jahr DESC, COALESCE(g.datum, '1000-01-01') DESC, g.sortierung DESC, g.id DESC") : [];

include 'includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h2 mb-0"><i class="bi bi-images"></i> Homepage – Galerien</h1>
    <div class="d-flex gap-2">
        <?php if ($galerie || $neu): ?>
        <a href="homepage_galerien.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Alle Galerien</a>
        <?php elseif ($darfSchreiben): ?>
        <a href="homepage_galerien.php?neu=1" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Galerie anlegen</a>
        <?php endif; ?>
    </div>
</div>

<ul class="nav nav-tabs mb-3">
    <?php foreach (HomepageInhalte::bereiche() as $k => $x): ?>
    <li class="nav-item"><a class="nav-link" href="homepage_inhalte.php?bereich=<?php echo $k; ?>"><i class="bi <?php echo $x['icon']; ?>"></i> <?php echo $h($x['titel']); ?></a></li>
    <?php endforeach; ?>
    <li class="nav-item"><a class="nav-link active" href="homepage_galerien.php"><i class="bi bi-images"></i> Galerien</a></li>
</ul>

<?php if (!$galerie && !$neu): ?>
<?php $automatisch = $liste ? array_values(array_filter($liste, fn($x) => $x['veroeffentlicht'] && $x['titelbild']))[0] ?? null : null; ?>
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-2">
        <div class="bg-light rounded overflow-hidden" style="width:120px;height:68px">
            <?php $vorschau = $startbild ? $startbild['vorschau'] : ($automatisch['titelbild'] ?? ''); if ($vorschau): ?><img src="uploads/<?php echo $h($vorschau); ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php endif; ?>
        </div>
        <div class="me-auto">
            <div class="fw-semibold"><i class="bi bi-house"></i> Titelbild der Startseite</div>
            <?php if ($startbild): ?>
            <div class="small">Festgelegt: Bild aus <a href="homepage_galerien.php?id=<?php echo (int)$startbild['galerie_id']; ?>">„<?php echo $h($startbild['titel']); ?>“ <?php echo $h($startbild['jahr']); ?></a>
                <?php if (!$startbild['veroeffentlicht']): ?><span class="text-danger">– Galerie ist versteckt, darum gilt derzeit die neueste Galerie</span><?php endif; ?></div>
            <?php else: ?>
            <div class="small text-muted">Automatisch: Titelbild der neuesten Galerie<?php echo $automatisch ? ' (derzeit „' . $h($automatisch['titel']) . '“)' : ''; ?>.
                Festlegen: Galerie öffnen und beim gewünschten Bild auf <i class="bi bi-house"></i> klicken.</div>
            <?php endif; ?>
        </div>
        <?php if ($startbild && $darfSchreiben): ?>
        <form method="POST" class="m-0"><input type="hidden" name="aktion" value="startbild_automatisch">
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i> Wieder automatisch</button></form>
        <?php endif; ?>
    </div>
</div>
<div class="row g-3">
    <?php if (!$liste): ?><div class="col-12 text-muted">Noch keine Galerien.</div><?php endif; ?>
    <?php $jahr = null; foreach ($liste as $g): ?>
        <?php if ($g['jahr'] !== $jahr): $jahr = $g['jahr']; ?><div class="col-12"><h5 class="mt-2 mb-0"><?php echo $h($jahr ?: 'ohne Jahr'); ?></h5></div><?php endif; ?>
        <div class="col-6 col-md-4 col-lg-3">
            <a href="homepage_galerien.php?id=<?php echo (int)$g['id']; ?>" class="card h-100 text-decoration-none text-body">
                <div class="ratio ratio-4x3 bg-light rounded-top overflow-hidden">
                    <?php if ($g['titelbild']): ?><img src="uploads/<?php echo $h($g['titelbild']); ?>" alt="" loading="lazy" style="object-fit:cover"><?php endif; ?>
                </div>
                <div class="card-body py-2">
                    <div class="fw-semibold small"><?php echo $h($g['titel']); ?></div>
                    <div class="small text-muted"><?php echo (int)$g['anzahl']; ?> Bilder<?php echo $g['veroeffentlicht'] ? '' : ' · <span class="text-danger">versteckt</span>'; ?></div>
                    <?php if ($startbild && (int)$startbild['galerie_id'] === (int)$g['id']): ?><span class="badge bg-primary"><i class="bi bi-house-fill"></i> Startseite</span><?php endif; ?>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<?php else: ?>
<div class="row g-3">
    <div class="col-lg-4">
        <form method="POST" class="card">
            <div class="card-header"><h5 class="mb-0"><?php echo $galerie ? 'Galerie' : 'Neue Galerie'; ?></h5></div>
            <fieldset class="card-body" <?php echo $darfSchreiben ? '' : 'disabled'; ?>>
                <div class="mb-2"><label class="form-label">Titel *</label><input class="form-control" name="titel" required value="<?php echo $h($galerie['titel'] ?? ''); ?>"></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label">Datum</label><input type="date" class="form-control" name="datum" value="<?php echo $h($galerie['datum'] ?? ''); ?>"></div>
                    <div class="col-6"><label class="form-label">Jahr</label><input type="number" class="form-control" name="jahr" value="<?php echo $h($galerie['jahr'] ?? ''); ?>" placeholder="aus Datum"></div>
                </div>
                <div class="mb-2"><label class="form-label">Beschreibung</label>
                    <div data-editor><textarea name="beschreibung" hidden><?php echo $h(HomepageHtml::ausgeben((string)($galerie['beschreibung'] ?? ''), 'uploads/')); ?></textarea></div></div>
                <?php if ($galerie): ?>
                <div class="mb-2"><label class="form-label">Adresse</label><input class="form-control form-control-sm" name="slug" value="<?php echo $h($galerie['slug']); ?>">
                    <div class="form-text">…/galerie/<?php echo $h($galerie['slug']); ?></div></div>
                <?php endif; ?>
                <div class="row g-2 align-items-center">
                    <div class="col-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="veroeffentlicht" value="1" id="vo" <?php echo ($galerie['veroeffentlicht'] ?? 1) ? 'checked' : ''; ?>><label class="form-check-label" for="vo">Sichtbar</label></div></div>
                    <div class="col-6"><input type="number" class="form-control form-control-sm" name="sortierung" value="<?php echo (int)($galerie['sortierung'] ?? 0); ?>" title="Reihenfolge innerhalb eines Tages"></div>
                </div>
                <button class="btn btn-primary w-100 mt-3"><i class="bi bi-save"></i> Speichern</button>
            </fieldset>
        </form>
        <?php if ($galerie && $darfLoeschen): ?>
        <form method="POST" class="mt-2" onsubmit="return confirm('Galerie samt <?php echo count($bilder); ?> Bildern endgültig löschen?');">
            <input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="id" value="<?php echo (int)$galerie['id']; ?>">
            <button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-trash"></i> Galerie löschen</button>
        </form>
        <?php endif; ?>
    </div>

    <?php if ($galerie): ?>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                <h5 class="mb-0 me-auto">Bilder <span class="badge bg-secondary" id="gaAnzahl"><?php echo count($bilder); ?></span></h5>
                <?php if ($darfSchreiben): ?>
                <label class="btn btn-primary btn-sm mb-0"><i class="bi bi-upload"></i> Bilder hinzufügen
                    <input type="file" id="gaUpload" accept="image/jpeg,image/png,image/webp" multiple hidden></label>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="small text-muted mb-2" id="gaStatus">
                    Ziehen = Reihenfolge · <i class="bi bi-star"></i> = Titelbild der Galerie · <i class="bi bi-house"></i> = Titelbild der Startseite<?php echo !$galerie['veroeffentlicht'] ? ' (erst wenn die Galerie veröffentlicht ist)' : ''; ?> · Klick ins Bild = Bildausschnitt (bleibt beim Zuschneiden sichtbar)
                </div>
                <div class="progress mb-2 d-none" id="gaFortschritt"><div class="progress-bar" style="width:0%"></div></div>
                <div class="ga-raster" id="gaRaster" data-galerie="<?php echo (int)$galerie['id']; ?>">
                    <?php foreach ($bilder as $b): ?>
                    <div class="ga-bild" data-id="<?php echo (int)$b['id']; ?>">
                        <div class="ga-rahmen">
                            <img src="uploads/<?php echo $h($b['vorschau']); ?>" alt="" loading="lazy"
                                 <?php if ($b['fokus_x'] !== null): ?>style="object-position:<?php echo (int)$b['fokus_x']; ?>% <?php echo (int)$b['fokus_y']; ?>%"<?php endif; ?>>
                            <?php if ($b['fokus_x'] !== null): ?><span class="ga-fokus" style="left:<?php echo (int)$b['fokus_x']; ?>%;top:<?php echo (int)$b['fokus_y']; ?>%"></span><?php endif; ?>
                        </div>
                        <div class="ga-leiste">
                            <button type="button" class="btn btn-sm <?php echo (int)$galerie['titelbild_id'] === (int)$b['id'] ? 'btn-warning' : 'btn-light'; ?>" data-titel title="Als Titelbild"><i class="bi bi-star<?php echo (int)$galerie['titelbild_id'] === (int)$b['id'] ? '-fill' : ''; ?>"></i></button>
                            <?php $istStart = $startbildId === (int)$b['id']; ?>
                            <button type="button" class="btn btn-sm <?php echo $istStart ? 'btn-primary' : 'btn-light'; ?>" data-start title="Titelbild der Startseite"><i class="bi bi-house<?php echo $istStart ? '-fill' : ''; ?>"></i></button>
                            <input class="form-control form-control-sm" data-text value="<?php echo $h($b['beschriftung']); ?>" placeholder="Beschriftung">
                            <?php if ($darfLoeschen): ?><button type="button" class="btn btn-sm btn-light text-danger" data-weg title="Löschen"><i class="bi bi-trash"></i></button><?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<style>
    .ga-raster { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
    .ga-bild { border: 1px solid var(--bs-border-color); border-radius: 8px; overflow: hidden; background: var(--bs-body-bg); }
    .ga-rahmen { position: relative; aspect-ratio: 4 / 3; cursor: crosshair; background: var(--bs-tertiary-bg); }
    .ga-rahmen img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .ga-fokus { position: absolute; width: 16px; height: 16px; margin: -8px 0 0 -8px; border: 2px solid #fff; border-radius: 50%; box-shadow: 0 0 0 2px rgba(0,0,0,.5); pointer-events: none; }
    .ga-leiste { display: flex; gap: 4px; padding: 4px; }
    .ga-leiste input { min-width: 0; }
    .ga-geist { opacity: .4; }
    .hp-editor-flaeche { min-height: 120px; overflow: auto; }
</style>
<script src="assets/js/homepage-editor.js?v=<?php echo filemtime(__DIR__ . '/assets/js/homepage-editor.js'); ?>"></script>
<?php if ($galerie): ?>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
(function () {
    const raster = document.getElementById('gaRaster');
    const galerie = raster.dataset.galerie;
    const status = document.getElementById('gaStatus');
    const meldung = (t, art) => window.showToast ? showToast(t, art || 'danger') : alert(t);
    async function senden(daten, datei) {
        const fd = new FormData();
        fd.append('galerie', galerie);
        Object.entries(daten).forEach(([k, v]) => fd.append(k, v));
        if (datei) fd.append('bild', datei, daten.name || 'bild.jpg');
        const r = await fetch('api/homepage_galerie.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        const j = await r.json().catch(() => ({ success: false, error: 'Antwort unlesbar (HTTP ' + r.status + ')' }));
        if (!j.success) throw new Error(j.error || 'Fehler');
        return j;
    }
    const anzahl = () => { document.getElementById('gaAnzahl').textContent = raster.querySelectorAll('.ga-bild').length; };

    // Bild im Browser verkleinern → schneller Upload, keine Probleme mit Upload-Grenzen am Server
    function verkleinern(datei, max) {
        return new Promise(resolve => {
            const url = URL.createObjectURL(datei), img = new Image();
            img.onload = () => {
                URL.revokeObjectURL(url);
                const f = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
                if (f === 1 && datei.type === 'image/jpeg') return resolve(datei);
                const c = document.createElement('canvas');
                c.width = Math.round(img.naturalWidth * f); c.height = Math.round(img.naturalHeight * f);
                const ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
                ctx.drawImage(img, 0, 0, c.width, c.height);
                c.toBlob(b => resolve(b || datei), 'image/jpeg', 0.88);
            };
            img.onerror = () => { URL.revokeObjectURL(url); resolve(datei); };
            img.src = url;
        });
    }
    function bildEinbauen(id, vorschau) {
        const d = document.createElement('div');
        d.className = 'ga-bild'; d.dataset.id = id;
        d.innerHTML = '<div class="ga-rahmen"><img alt="" src=""></div><div class="ga-leiste">'
            + '<button type="button" class="btn btn-sm btn-light" data-titel title="Als Titelbild"><i class="bi bi-star"></i></button>'
            + '<button type="button" class="btn btn-sm btn-light" data-start title="Titelbild der Startseite"><i class="bi bi-house"></i></button>'
            + '<input class="form-control form-control-sm" data-text placeholder="Beschriftung">'
            + '<button type="button" class="btn btn-sm btn-light text-danger" data-weg title="Löschen"><i class="bi bi-trash"></i></button></div>';
        d.querySelector('img').src = vorschau;
        raster.appendChild(d);
        anzahl();
    }
    const upload = document.getElementById('gaUpload');
    if (upload) upload.addEventListener('change', async () => {
        const dateien = [...upload.files];
        const balken = document.getElementById('gaFortschritt');
        balken.classList.remove('d-none');
        let fertig = 0, fehler = 0;
        for (const f of dateien) {
            try {
                const klein = await verkleinern(f, 1920);
                const j = await senden({ aktion: 'hochladen', name: f.name }, klein);
                bildEinbauen(j.id, j.vorschau);
            } catch (e) { fehler++; meldung(f.name + ': ' + e.message); }
            fertig++;
            balken.firstElementChild.style.width = Math.round(fertig / dateien.length * 100) + '%';
            status.textContent = fertig + ' von ' + dateien.length + ' hochgeladen' + (fehler ? ', ' + fehler + ' Fehler' : '');
        }
        upload.value = '';
        setTimeout(() => balken.classList.add('d-none'), 1200);
    });
    raster.addEventListener('click', async e => {
        const bild = e.target.closest('.ga-bild'); if (!bild) return;
        const id = bild.dataset.id;
        try {
            if (e.target.closest('[data-titel]')) {
                await senden({ aktion: 'titelbild', bild: id });
                raster.querySelectorAll('[data-titel]').forEach(b => { b.className = 'btn btn-sm btn-light'; b.innerHTML = '<i class="bi bi-star"></i>'; });
                const b = bild.querySelector('[data-titel]'); b.className = 'btn btn-sm btn-warning'; b.innerHTML = '<i class="bi bi-star-fill"></i>';
            } else if (e.target.closest('[data-start]')) {
                const j = await senden({ aktion: 'startbild', bild: id });
                raster.querySelectorAll('[data-start]').forEach(b => { b.className = 'btn btn-sm btn-light'; b.innerHTML = '<i class="bi bi-house"></i>'; });
                if (j.startbild) { const b = bild.querySelector('[data-start]'); b.className = 'btn btn-sm btn-primary'; b.innerHTML = '<i class="bi bi-house-fill"></i>'; }
                showToast(j.startbild ? 'Titelbild der Startseite festgelegt.' : 'Titelbild der Startseite wieder automatisch (neueste Galerie).', 'success');
            } else if (e.target.closest('[data-weg]')) {
                if (!confirm('Bild löschen?')) return;
                await senden({ aktion: 'loeschen', bild: id });
                bild.remove(); anzahl();
            } else if (e.target.closest('.ga-rahmen')) {
                const r = bild.querySelector('.ga-rahmen').getBoundingClientRect();
                const x = Math.round((e.clientX - r.left) / r.width * 100), y = Math.round((e.clientY - r.top) / r.height * 100);
                const j = await senden({ aktion: 'fokus', bild: id, x, y });
                let p = bild.querySelector('.ga-fokus');
                if (!p) { p = document.createElement('span'); p.className = 'ga-fokus'; bild.querySelector('.ga-rahmen').appendChild(p); }
                p.style.left = j.x + '%'; p.style.top = j.y + '%';
                bild.querySelector('img').style.objectPosition = j.x + '% ' + j.y + '%';
            }
        } catch (err) { meldung(err.message); }
    });
    raster.addEventListener('change', async e => {
        if (!e.target.matches('[data-text]')) return;
        try { await senden({ aktion: 'beschriftung', bild: e.target.closest('.ga-bild').dataset.id, text: e.target.value }); }
        catch (err) { meldung(err.message); }
    });
    if (window.Sortable) Sortable.create(raster, {
        animation: 150, ghostClass: 'ga-geist', filter: 'input,button', preventOnFilter: false,
        onEnd: async () => {
            try { await senden({ aktion: 'sortieren', reihenfolge: [...raster.children].map(c => c.dataset.id).join(',') }); }
            catch (err) { meldung(err.message); }
        }
    });
})();
</script>
<?php endif; ?>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
