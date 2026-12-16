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

// Beitrag als bezahlt markieren
if (isset($_GET['bezahlt']) && isset($_GET['beitrag_id'])) {
    Protokoll::starten(true); // Änderung über einen Link (GET) – trotzdem mitschreiben
    try {
        $bezahlt = $_GET['bezahlt'] == '1' ? 1 : 0;
        $datum = $bezahlt ? date('Y-m-d') : null;
        
        // Kassabuch: Buchung zuerst entfernen (scheitert bei abgeschlossenem Jahr), beim Bezahlen danach anlegen
        if (!$bezahlt) Kassabuch::beitragBuchen((int)$_GET['beitrag_id'], false);
        $db->execute(
            "UPDATE beitraege SET bezahlt = ?, bezahlt_am = ? WHERE id = ?",
            [$bezahlt, $datum, $_GET['beitrag_id']]
        );
        $hinweis = '';
        if ($bezahlt) {
            try {
                Kassabuch::beitragBuchen((int)$_GET['beitrag_id'], true);
                $hinweis = ' und im Kassabuch gebucht';
            } catch (RuntimeException $e) {
                $hinweis = ' (nicht im Kassabuch gebucht: ' . $e->getMessage() . ')';
            }
        }

        Session::setFlashMessage('success', ($bezahlt ? 'Als bezahlt markiert' : 'Als unbezahlt markiert, Buchung im Kassabuch entfernt') . $hinweis);
        header('Location: beitraege_verwalten.php?jahr=' . $jahr);
        exit;
    } catch (Exception $e) {
        Session::setFlashMessage('danger', 'Fehler: ' . $e->getMessage());
    }
}

// Alle Beiträge des Jahres laden
$beitraege = $db->fetchAll("
    SELECT b.*, m.vorname, m.nachname, m.mitgliedsnummer, m.mitgliedsart_code, m.email
    FROM beitraege b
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
                        <th>Mitgliedsnr.</th>
                        <th>Name</th>
                        <th>Mitgliedsart</th>
                        <th>Betrag</th>
                        <th>Bezahlt</th>
                        <th>Bezahlt am</th>
                        <th>E-Mail</th>
                        <th class="text-end">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($beitraege as $b): ?>
                    <tr class="<?php echo $b['bezahlt'] ? 'table-success' : ''; ?>">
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
    $('#beitraegeTable').DataTable({
        order: [[4, 'asc'], [1, 'asc']] // Erst nach Status (offen zuerst), dann Name
    });
});
</script>

<?php include 'includes/footer.php'; ?>
