<?php
// beitraege_verwalten.php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('finanzen', 'schreiben');

$db = Database::getInstance();

// Einstellungen laden
$einstellungen = $db->fetchAll("SELECT * FROM einstellungen WHERE schluessel LIKE 'beitrag%' OR schluessel = 'mitgliedsbeitrag_jahr'");
$settings = [];
foreach ($einstellungen as $e) {
    $settings[$e['schluessel']] = $e['wert'];
}

$jahr = (int)($_GET['jahr'] ?? date('Y'));

// Beiträge generieren für ein Jahr
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_beitraege'])) {
    $generierungsJahr = $_POST['jahr'];
    
    // Wer zahlt und wie viel, steht bei der Mitgliedsart (Stammdaten → Mitgliedsarten)
    $pflichtArten = array_filter(Mitgliedsart::alle(), fn($a) => $a['beitragspflichtig'] && !$a['gast']);
    if (empty($pflichtArten)) {
        Session::setFlashMessage('danger', 'Keine Mitgliedsart ist beitragspflichtig. Bitte unter Stammdaten → Mitgliedsarten festlegen.');
        header('Location: beitraege_verwalten.php');
        exit;
    }

    try {
        // Aktuelle Mitglieder mit beitragspflichtiger Mitgliedsart
        $mitglieder = $db->fetchAll(
            "SELECT * FROM mitglieder WHERE mitgliedsart_code IN (" . implode(',', array_map('intval', array_keys($pflichtArten))) . ")
             ORDER BY nachname, vorname"
        );

        $standardBeitrag = floatval($settings['mitgliedsbeitrag_jahr'] ?? 120);
        $generiert = 0;
        $bereits_vorhanden = 0;
        
        foreach ($mitglieder as $m) {
            // Prüfen ob schon vorhanden
            $exists = $db->fetchOne("SELECT id FROM beitraege WHERE mitglied_id = ? AND jahr = ?", [$m['id'], $generierungsJahr]);
            
            if (!$exists) {
                // Betrag der Mitgliedsart, sonst der Standardbeitrag
                $artBetrag = $pflichtArten[(int)$m['mitgliedsart_code']]['beitrag'] ?? null;
                $betrag = $artBetrag !== null ? (float)$artBetrag : $standardBeitrag;
                
                $db->execute(
                    "INSERT INTO beitraege (mitglied_id, jahr, betrag, bezahlt, erstellt_am) VALUES (?, ?, ?, 0, NOW())",
                    [$m['id'], $generierungsJahr, $betrag]
                );
                $generiert++;
            } else {
                $bereits_vorhanden++;
            }
        }
        
        Session::setFlashMessage('success', "Beiträge generiert: $generiert neu, $bereits_vorhanden bereits vorhanden");
        header('Location: beitraege_verwalten.php?jahr=' . $generierungsJahr);
        exit;
    } catch (Exception $e) {
        Session::setFlashMessage('danger', 'Fehler: ' . $e->getMessage());
    }
}

// Bezahlte Beiträge ins Kassabuch übernehmen (gesammelt oder einzeln)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kassabuch_uebernehmen'])) {
    try {
        $sammel = ($_POST['art'] ?? 'sammel') !== 'einzeln';
        $betragEingabe = trim((string)($_POST['betrag'] ?? ''));
        $n = Kassabuch::beitraegeUebernehmen((array)($_POST['beitraege'] ?? []), $sammel, (int)($_POST['konto_id'] ?? 0),
            (string)($_POST['datum'] ?? '') ?: date('Y-m-d'), $sammel && $betragEingabe !== '' ? (float)str_replace(',', '.', $betragEingabe) : null, (string)($_POST['beschreibung'] ?? ''));
        Session::setFlashMessage('success', $sammel ? "$n Beiträge als Sammelbuchung ins Kassabuch übernommen." : "$n Beiträge einzeln ins Kassabuch übernommen.");
    } catch (RuntimeException $e) {
        Session::setFlashMessage('danger', 'Nicht übernommen: ' . $e->getMessage());
    }
    header('Location: beitraege_verwalten.php?jahr=' . $jahr);
    exit;
}

// Beitrag als bezahlt markieren
if (isset($_GET['bezahlt']) && isset($_GET['beitrag_id'])) {
    Protokoll::starten(true); // Änderung über einen Link (GET) – trotzdem mitschreiben
    try {
        $bezahlt = $_GET['bezahlt'] == '1' ? 1 : 0;
        $datum = $bezahlt ? date('Y-m-d') : null;
        
        // Kassabuch: Buchung zuerst entfernen (scheitert bei abgeschlossenem Jahr), beim Bezahlen danach anlegen
        $vorher = $db->fetchOne("SELECT * FROM beitraege WHERE id = ?", [(int)$_GET['beitrag_id']]);
        $warGebucht = $vorher ? Kassabuch::beitragGebucht($vorher) : null;
        if (!$bezahlt) Kassabuch::beitragBuchen((int)$_GET['beitrag_id'], false);
        $db->execute(
            "UPDATE beitraege SET bezahlt = ?, bezahlt_am = ? WHERE id = ?",
            [$bezahlt, $datum, $_GET['beitrag_id']]
        );
        $hinweis = '';
        if ($bezahlt && !Kassabuch::beitraegeAutomatisch()) {
            $hinweis = ' – noch nicht im Kassabuch';
        } elseif ($bezahlt) {
            try {
                Kassabuch::beitragBuchen((int)$_GET['beitrag_id'], true);
                $hinweis = ' und im Kassabuch gebucht';
            } catch (RuntimeException $e) {
                $hinweis = ' (nicht im Kassabuch gebucht: ' . $e->getMessage() . ')';
            }
        }

        $text = $bezahlt ? 'Als bezahlt markiert'
            : ('Als unbezahlt markiert' . (!$warGebucht ? '' : ($warGebucht['sammel']
                ? '. Achtung: Der Beitrag war in der Sammelbuchung ' . ($warGebucht['beleg_nummer'] ?? '') . ' vom ' . date('d.m.Y', strtotime($warGebucht['datum'])) . ' enthalten – deren Betrag bitte im Kassabuch prüfen'
                : ', Buchung im Kassabuch entfernt')));
        Session::setFlashMessage('success', $text . $hinweis);
        header('Location: beitraege_verwalten.php?jahr=' . $jahr);
        exit;
    } catch (Exception $e) {
        Session::setFlashMessage('danger', 'Fehler: ' . $e->getMessage());
    }
}

// Alle Beiträge des Jahres laden
$beitraege = $db->fetchAll("
    SELECT b.*, m.vorname, m.nachname, m.mitgliedsnummer, m.mitgliedsart_code, m.email,
           COALESCE(fe.id, fs.id) AS gebucht_id, COALESCE(fe.beleg_nummer, fs.beleg_nummer) AS gebucht_beleg, fs.id IS NOT NULL AND fe.id IS NULL AS gebucht_sammel
    FROM beitraege b
    LEFT JOIN finanzen fe ON fe.beitrag_id = b.id
    LEFT JOIN finanzen fs ON fs.id = b.finanz_id
    JOIN mitglieder m ON b.mitglied_id = m.id
    WHERE b.jahr = ?
    ORDER BY b.bezahlt ASC, m.nachname, m.vorname
", [$jahr]);

// Statistiken
$stats = $db->fetchOne("
    SELECT 
        COUNT(*) as gesamt,
        SUM(CASE WHEN bezahlt = 1 THEN 1 ELSE 0 END) as bezahlt_anzahl,
        SUM(CASE WHEN bezahlt = 0 THEN 1 ELSE 0 END) as offen_anzahl,
        SUM(betrag) as summe_gesamt,
        SUM(CASE WHEN bezahlt = 1 THEN betrag ELSE 0 END) as summe_bezahlt,
        SUM(CASE WHEN bezahlt = 0 THEN betrag ELSE 0 END) as summe_offen
    FROM beitraege
    WHERE jahr = ?
", [$jahr]);

// Bezahlt, aber noch nicht im Kassabuch
$ungebucht = array_values(array_filter($beitraege, fn($b) => $b['bezahlt'] && !$b['gebucht_id']));
$ungebuchtSumme = array_sum(array_map(fn($b) => (float)$b['betrag'], $ungebucht));
$automatisch = Kassabuch::beitraegeAutomatisch();
$konten = Kassabuch::konten();
$kontoStandard = Kassabuch::standardKonto(false);

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2"><i class="bi bi-currency-euro"></i> Mitgliedsbeiträge verwalten</h1>
    <a href="finanzen.php" class="btn btn-secondary">
        <i class="bi bi-arrow-left"></i> Zurück zu Finanzen
    </a>
</div>

<!-- Statistik -->
<?php if (!empty($beitraege)): ?>
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card border-start border-primary border-4">
            <div class="card-body">
                <h6 class="text-muted">Gesamt</h6>
                <h2><?php echo $stats['gesamt']; ?> Mitglieder</h2>
                <p class="mb-0">€ <?php echo number_format($stats['summe_gesamt'], 2, ',', '.'); ?></p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card border-start border-success border-4">
            <div class="card-body">
                <h6 class="text-muted">Bezahlt</h6>
                <h2 class="text-success"><?php echo $stats['bezahlt_anzahl']; ?></h2>
                <p class="mb-0">€ <?php echo number_format($stats['summe_bezahlt'], 2, ',', '.'); ?></p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card border-start border-warning border-4">
            <div class="card-body">
                <h6 class="text-muted">Offen</h6>
                <h2 class="text-warning"><?php echo $stats['offen_anzahl']; ?></h2>
                <p class="mb-0">€ <?php echo number_format($stats['summe_offen'], 2, ',', '.'); ?></p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card border-start border-info border-4">
            <div class="card-body">
                <h6 class="text-muted">Quote</h6>
                <h2 class="text-info">
                    <?php echo $stats['gesamt'] > 0 ? round(($stats['bezahlt_anzahl'] / $stats['gesamt']) * 100) : 0; ?>%
                </h2>
                <p class="mb-0">bezahlt</p>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Jahr auswählen & Generieren -->
<div class="card mb-4">
    <div class="card-body">
        <div class="row align-items-end">
            <div class="col-md-3">
                <label class="form-label">Jahr anzeigen</label>
                <select class="form-select" onchange="window.location.href='?jahr='+this.value">
                    <?php for ($y = date('Y') + 1; $y >= date('Y') - 5; $y--): ?>
                    <option value="<?php echo $y; ?>" <?php echo $jahr == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            
            <div class="col-md-6">
                <form method="POST" class="d-inline">
                    <input type="hidden" name="jahr" value="<?php echo $jahr; ?>">
                    <button type="submit" name="generate_beitraege" class="btn btn-primary" 
                            onclick="return confirm('Beiträge für <?php echo $jahr; ?> generieren?\n\nBereits vorhandene Beiträge werden übersprungen.')">
                        <i class="bi bi-plus-circle"></i> Beiträge für <?php echo $jahr; ?> generieren
                    </button>
                    <small class="text-muted d-block mt-1">
                        Generiert Beiträge für alle beitragspflichtigen Mitglieder
                    </small>
                </form>
            </div>
            
            <div class="col-md-3 text-end">
                <a href="einstellungen.php" class="btn btn-secondary">
                    <i class="bi bi-gear"></i> Einstellungen
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Info wenn noch keine Beiträge -->
<?php if (empty($beitraege)): ?>
<div class="alert alert-info">
    <h5><i class="bi bi-info-circle"></i> Keine Beiträge für <?php echo $jahr; ?> vorhanden</h5>
    <p class="mb-0">
        Klicke auf "Beiträge generieren" um automatisch für alle beitragspflichtigen Mitglieder Beiträge zu erstellen.
        <br>
        <small class="text-muted">
            Welche Mitgliedsarten zahlen und wie viel, legst du unter <a href="stammdaten.php?tab=mitgliedsarten">Stammdaten → Mitgliedsarten</a> fest.
        </small>
    </p>
</div>
<?php else: ?>

<?php if ($ungebucht): ?>
<!-- Bezahlt, aber noch nicht im Kassabuch -->
<form method="POST" class="card mb-4 border-warning" id="uebernahme">
    <input type="hidden" name="kassabuch_uebernehmen" value="1">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0"><i class="bi bi-journal-plus"></i> Ins Kassabuch übernehmen</h5>
        <span class="small text-muted"><?php echo count($ungebucht); ?> bezahlte Beiträge (€ <?php echo number_format($ungebuchtSumme, 2, ',', '.'); ?>) sind noch nicht im Kassabuch<?php echo $automatisch ? ' – z. B. weil die Buchung nicht möglich war' : ''; ?></span>
    </div>
    <div class="card-body">
        <p class="small mb-3">In der Liste unten die Beiträge anhaken (<a href="#" id="alle-ungebucht">alle noch nicht gebuchten auswählen</a>), dann übernehmen.
            Ausgewählt: <strong id="auswahl-anzahl">0</strong> · <strong id="auswahl-summe">€ 0,00</strong></p>
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Art</label>
                <select class="form-select" name="art" id="uebernahme-art">
                    <option value="sammel">Eine Sammelbuchung</option>
                    <option value="einzeln">Je Mitglied eine Buchung</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Konto</label>
                <select class="form-select" name="konto_id" required>
                    <?php foreach ($konten as $k): ?>
                    <option value="<?php echo (int)$k['id']; ?>" <?php echo (int)$k['id'] === (int)$kontoStandard ? 'selected' : ''; ?>><?php echo htmlspecialchars($k['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 sammel-feld">
                <label class="form-label">Datum</label>
                <input type="date" class="form-control" name="datum" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="col-md-2 sammel-feld">
                <label class="form-label">Betrag (€)</label>
                <input type="number" step="0.01" min="0.01" class="form-control" name="betrag" id="uebernahme-betrag" placeholder="Summe der Auswahl">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100" id="uebernahme-los" disabled><i class="bi bi-journal-plus"></i> Übernehmen</button>
            </div>
            <div class="col-12 sammel-feld">
                <input type="text" class="form-control" name="beschreibung" maxlength="255" placeholder="Beschreibung (leer: „Mitgliedsbeiträge <?php echo $jahr; ?> (… Mitglieder)“)">
                <small class="text-muted">Der Betrag ist vorausgefüllt mit der Summe der Auswahl und kann geändert werden, z. B. auf das tatsächlich abgegebene Geld.</small>
            </div>
            <div class="col-12 einzeln-feld" hidden><small class="text-muted">Jeder Beitrag wird mit seinem Betrag und dem Datum der Zahlung gebucht.</small></div>
        </div>
        <div id="auswahl-felder"></div>
    </div>
</form>
<?php endif; ?>

<!-- Beitragsliste -->
<div class="card">
    <div class="card-header">
        <h5 class="mb-0">Beiträge <?php echo $jahr; ?></h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover" id="beitraegeTable">
                <thead>
                    <tr>
                        <th class="text-center" style="width:32px" title="Zum Übernehmen ins Kassabuch auswählen"><i class="bi bi-check2-square"></i></th>
                        <th>Mitgliedsnr.</th>
                        <th>Name</th>
                        <th>Mitgliedsart</th>
                        <th>Betrag</th>
                        <th>Bezahlt</th>
                        <th>Bezahlt am</th>
                        <th>Kassabuch</th>
                        <th>E-Mail</th>
                        <th class="text-end">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($beitraege as $b): ?>
                    <tr class="<?php echo $b['bezahlt'] ? 'table-success' : ''; ?>">
                        <td class="text-center">
                            <?php if ($b['bezahlt'] && !$b['gebucht_id']): ?>
                            <input type="checkbox" class="form-check-input beitrag-wahl" value="<?php echo (int)$b['id']; ?>" data-betrag="<?php echo htmlspecialchars((string)$b['betrag']); ?>" aria-label="Auswählen">
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($b['mitgliedsnummer']); ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($b['nachname'] . ' ' . $b['vorname']); ?></strong>
                        </td>
                        <td>
                            <?php echo Mitgliedsart::badge($b['mitgliedsart_code']); ?>
                        </td>
                        <td><strong>€ <?php echo number_format($b['betrag'], 2, ',', '.'); ?></strong></td>
                        <td>
                            <?php if ($b['bezahlt']): ?>
                            <span class="badge bg-success">Bezahlt</span>
                            <?php else: ?>
                            <span class="badge bg-warning text-dark">Offen</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($b['bezahlt_am']): ?>
                            <small><?php echo date('d.m.Y', strtotime($b['bezahlt_am'])); ?></small>
                            <?php else: ?>
                            <small class="text-muted">-</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($b['gebucht_id']): ?>
                            <small><i class="bi bi-journal-check text-success"></i> <?php echo $b['gebucht_sammel'] ? 'Sammelbuchung' : 'gebucht'; ?> <?php echo htmlspecialchars((string)$b['gebucht_beleg']); ?></small>
                            <?php elseif ($b['bezahlt']): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis">noch nicht gebucht</span>
                            <?php else: ?>
                            <small class="text-muted">-</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($b['email']): ?>
                            <a href="mailto:<?php echo htmlspecialchars($b['email']); ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-envelope"></i>
                            </a>
                            <?php else: ?>
                            <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if ($b['bezahlt']): ?>
                            <a href="?jahr=<?php echo $jahr; ?>&beitrag_id=<?php echo $b['id']; ?>&bezahlt=0" 
                               class="btn btn-sm btn-warning"
                               onclick="return confirm('Als UNBEZAHLT markieren?')">
                                <i class="bi bi-x-circle"></i> Unbezahlt
                            </a>
                            <?php else: ?>
                            <a href="?jahr=<?php echo $jahr; ?>&beitrag_id=<?php echo $b['id']; ?>&bezahlt=1" 
                               class="btn btn-sm btn-success">
                                <i class="bi bi-check-circle"></i> Bezahlt
                            </a>
                            <?php endif; ?>
                            
                            <a href="mitglied_detail.php?id=<?php echo $b['mitglied_id']; ?>" 
                               class="btn btn-sm btn-info" title="Mitglied anzeigen">
                                <i class="bi bi-person"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php endif; ?>

<script>
// jQuery und DataTables kommen erst mit dem Footer – deshalb auf DOMContentLoaded warten
document.addEventListener('DOMContentLoaded', function() {
    const tabelle = $('#beitraegeTable').DataTable({
        order: [[5, 'asc'], [2, 'asc']], // Erst nach Status (offen zuerst), dann Name
        columnDefs: [{ targets: 0, orderable: false, searchable: false }]
    });

    // Auswahl fürs Kassabuch – über alle Seiten der Tabelle
    const form = document.getElementById('uebernahme');
    if (!form) return;
    const alle = () => tabelle.$('input.beitrag-wahl'), gewaehlt = () => tabelle.$('input.beitrag-wahl:checked');
    const euro = n => '€ ' + n.toLocaleString('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const betrag = document.getElementById('uebernahme-betrag');
    function aktualisieren() {
        let summe = 0; gewaehlt().each(function () { summe += parseFloat(this.dataset.betrag) || 0; });
        document.getElementById('auswahl-anzahl').textContent = gewaehlt().length;
        document.getElementById('auswahl-summe').textContent = euro(summe);
        betrag.placeholder = summe ? summe.toFixed(2) : 'Summe der Auswahl';
        if (!betrag.dataset.geaendert) betrag.value = summe ? summe.toFixed(2) : '';
        document.getElementById('uebernahme-los').disabled = !gewaehlt().length;
    }
    betrag.addEventListener('input', () => { betrag.dataset.geaendert = betrag.value ? '1' : ''; });
    $('#beitraegeTable').on('change', 'input.beitrag-wahl', aktualisieren);
    document.getElementById('alle-ungebucht').addEventListener('click', e => {
        e.preventDefault();
        const an = gewaehlt().length < alle().length;
        alle().prop('checked', an); aktualisieren();
    });
    const art = document.getElementById('uebernahme-art');
    art.addEventListener('change', () => {
        const sammel = art.value === 'sammel';
        form.querySelectorAll('.sammel-feld').forEach(el => { el.hidden = !sammel; el.querySelectorAll('input').forEach(i => i.disabled = !sammel); });
        form.querySelectorAll('.einzeln-feld').forEach(el => { el.hidden = sammel; });
    });
    form.addEventListener('submit', () => {
        const ziel = document.getElementById('auswahl-felder'); ziel.textContent = '';
        gewaehlt().each(function () { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'beitraege[]'; i.value = this.value; ziel.appendChild(i); });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
