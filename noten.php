<?php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('noten', 'lesen');

$notenObj = new Noten();

$filter = [];
if (!empty($_GET['search'])) $filter['search'] = $_GET['search'];
if (!empty($_GET['genre'])) $filter['genre'] = $_GET['genre'];
if (!empty($_GET['schwierigkeitsgrad'])) $filter['schwierigkeitsgrad'] = $_GET['schwierigkeitsgrad'];

$noten = $notenObj->getAll($filter);
$genres = $notenObj->getGenres();
$akmPflicht = AkmWerke::pflicht();
$ohneAkm = $akmPflicht ? count(array_filter($noten, fn($n) => !$n['akm_adresse'])) : 0;

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2"><i class="bi bi-music-note-list"></i> Noten</h1>
    <?php if (Session::checkPermission('noten', 'schreiben')): ?>
    <div class="d-flex flex-wrap justify-content-end gap-2">
        <?php if ($akmPflicht): ?>
        <a href="noten_akm.php" class="btn btn-outline-primary">
            <i class="bi bi-patch-check"></i> AKM-Zuweisung<?php if ($ohneAkm): ?> <span class="badge bg-warning text-dark"><?php echo (int)$ohneAkm; ?> offen</span><?php endif; ?>
        </a>
        <?php endif; ?>
        <a href="noten_bearbeiten.php" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Neue Noten
        </a>
    </div>
    <?php endif; ?>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <input type="text" class="form-control" name="search" placeholder="Titel, Komponist, Arrangeur..." 
                       value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
            </div>
            <div class="col-md-3">
                <select class="form-select" name="genre">
                    <option value="">Alle Genres</option>
                    <?php foreach ($genres as $genre): ?>
                    <option value="<?php echo htmlspecialchars($genre); ?>" <?php echo ($_GET['genre'] ?? '') === $genre ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($genre); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select class="form-select" name="schwierigkeitsgrad">
                    <option value="">Alle Schwierigkeitsgrade</option>
                    <?php for ($i = 1; $i <= 6; $i++): ?>
                    <option value="<?php echo $i; ?>" <?php echo ($_GET['schwierigkeitsgrad'] ?? '') == $i ? 'selected' : ''; ?>>
                        Grad <?php echo $i; ?>
                    </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary me-2"><i class="bi bi-search"></i> Filtern</button>
                <a href="noten.php" class="btn btn-secondary"><i class="bi bi-x"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <table class="table table-hover" id="notenTable">
            <thead>
                <tr>
                    <th>Archiv-Nr.</th>
                    <th>Titel</th>
                    <th>Komponist</th>
                    <th>Genre</th>
                    <th>Schwierigkeit</th>
                    <th>Formation</th>
                    <th class="text-center">PDFs</th>
                    <th class="text-end">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($noten as $note): ?>
                <tr>
                    <td>
                        <small><?php echo htmlspecialchars($note['archiv_nummer']); ?></small>
                        <?php if (!empty($note['bmv_noten_id'])): ?>
                        <i class="bi bi-cloud-check text-primary ms-1" data-bs-toggle="tooltip" title="Aus dem BMV übernommen<?php echo $note['bmv_nummer'] ? ' (BMV-Nr. ' . htmlspecialchars($note['bmv_nummer']) . ')' : ''; ?>"></i>
                        <?php endif; ?>
                    </td>
                    <td>
                        <strong><?php echo htmlspecialchars($note['titel']); ?></strong>
                        <?php if ($akmPflicht && !$note['akm_adresse']): ?> <span class="badge bg-warning-subtle text-warning-emphasis" title="Bei Ausrückungen nicht wählbar">ohne AKM</span><?php endif; ?>
                        <?php if ($note['untertitel']): ?>
                        <br><small class="text-muted"><?php echo htmlspecialchars($note['untertitel']); ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($note['komponist'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($note['genre'] ?? '-'); ?></td>
                    <td>
                        <div class="progress" style="height: 20px;">
                            <div class="progress-bar" role="progressbar" style="width: <?php echo ($note['schwierigkeitsgrad'] / 6) * 100; ?>%">
                                <?php echo $note['schwierigkeitsgrad']; ?>/6
                            </div>
                        </div>
                    </td>
                    <td>
                        <?php if (!empty($note['formation_name'])): ?>
                        <span class="badge" style="background-color:<?php echo htmlspecialchars($note['formation_farbe']); ?>;color:#fff">
                            <?php echo htmlspecialchars($note['formation_kuerzel'] ?: $note['formation_name']); ?>
                        </span>
                        <?php else: ?>
                        <span class="text-muted">–</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if (($note['anzahl_dateien'] ?? 0) > 0): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-show-pdfs" 
                                data-id="<?php echo $note['id']; ?>" 
                                data-titel="<?php echo htmlspecialchars($note['titel']); ?>"
                                title="<?php echo $note['anzahl_dateien']; ?> PDF(s) verfügbar">
                            <i class="bi bi-file-earmark-pdf"></i>
                            <span class="badge bg-danger"><?php echo $note['anzahl_dateien']; ?></span>
                        </button>
                        <?php else: ?>
                        <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if (Session::checkPermission('noten', 'schreiben')): ?>
                        <a href="noten_bearbeiten.php?id=<?php echo $note['id']; ?>" class="btn btn-sm btn-primary" title="Bearbeiten">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <?php endif; ?>
                        <?php if (Session::checkPermission('noten', 'loeschen')): ?>
                        <a href="noten_loeschen.php?id=<?php echo $note['id']; ?>" class="btn btn-sm btn-danger" title="Löschen"
                           onclick="return confirm('Noten wirklich löschen? Alle zugehörigen Dateien werden ebenfalls gelöscht!')">
                            <i class="bi bi-trash"></i>
                        </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal für PDF-Download -->
<div class="modal fade" id="pdfModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-file-earmark-pdf text-danger"></i> PDF-Dateien</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <h6 id="pdfModalTitel" class="mb-3"></h6>
                <div id="pdfModalListe">
                    <div class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Lädt...</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Schließen</button>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script>
// Script NACH footer.php, damit jQuery geladen ist
(function() {
    // DataTable initialisieren
    if (typeof $ !== 'undefined' && $.fn.DataTable) {
        $('#notenTable').DataTable({
            order: [[1, 'asc']]
        });
    }
    
    // PDF-Modal öffnen
    document.querySelectorAll('.btn-show-pdfs').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var notenId = this.getAttribute('data-id');
            var titel = this.getAttribute('data-titel');
            
            document.getElementById('pdfModalTitel').textContent = titel;
            document.getElementById('pdfModalListe').innerHTML = '<div class="text-center"><div class="spinner-border text-primary" role="status"></div></div>';
            
            // Modal öffnen
            var modal = new bootstrap.Modal(document.getElementById('pdfModal'));
            modal.show();
            
            // PDFs laden
            fetch('api/noten_dateien.php?noten_id=' + notenId)
                .then(function(response) { return response.json(); })
                .then(function(data) {
                    if (data.success && data.dateien.length > 0) {
                        var html = '<ul class="list-group">';
                        data.dateien.forEach(function(datei) {
                            var size = (datei.dateigroesse / 1024).toFixed(1);
                            html += '<li class="list-group-item d-flex justify-content-between align-items-center">';
                            html += '<div>';
                            html += '<i class="bi bi-file-earmark-pdf text-danger me-2"></i>';
                            html += '<span>' + datei.original_name + '</span>';
                            html += '<br><small class="text-muted">' + size + ' KB</small>';
                            html += '</div>';
                            html += '<div class="d-flex gap-1">';
                            html += '<a href="api/noten_download.php?id=' + datei.id + '&view=1" class="btn btn-sm btn-outline-secondary" target="_blank" title="Im Browser ansehen">';
                            html += '<i class="bi bi-eye"></i></a>';
                            html += '<a href="api/noten_download.php?id=' + datei.id + '" class="btn btn-sm btn-primary" title="Herunterladen">';
                            html += '<i class="bi bi-download"></i></a>';
                            html += '</div>';
                            html += '</li>';
                        });
                        html += '</ul>';
                        document.getElementById('pdfModalListe').innerHTML = html;
                    } else {
                        document.getElementById('pdfModalListe').innerHTML = '<p class="text-muted text-center">Keine Dateien gefunden</p>';
                    }
                })
                .catch(function(error) {
                    console.error('Fehler:', error);
                    document.getElementById('pdfModalListe').innerHTML = '<p class="text-danger text-center">Fehler beim Laden</p>';
                });
        });
    });
})();
</script>