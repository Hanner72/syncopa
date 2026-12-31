<?php
// index.php - Dashboard
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();

setlocale(LC_TIME, 'de_AT.utf8', 'de_AT', 'German_Austria');

$db = Database::getInstance();
$mitglied = new Mitglied();
$ausrueckung = new Ausrueckung();
$noten = new Noten();
$instrument = new Instrument();

// Statistiken laden
$mitgliederStats = $mitglied->getStatistik();
$notenStats = $noten->getStatistik();
$instrumentStats = $instrument->getStatistik();
$naechsteAusrueckungen = $ausrueckung->getUpcoming(5);
$faelligeWartungen = $instrument->getFaelligeWartungen();

// Geburtstage diesen Monat – mit Formationsfilter
$formationId = Session::getFormationId();
$joinFormation = '';
$paramsGeb = [];
if ($formationId) {
    $joinFormation = "JOIN mitglied_formationen mf_geb ON mf_geb.mitglied_id = m.id AND mf_geb.formation_id = ?";
    $paramsGeb[] = $formationId;
}
$sql = "SELECT m.vorname, m.nachname, m.geburtsdatum,
        DAY(m.geburtsdatum) as tag, MONTH(m.geburtsdatum) as monat
        FROM mitglieder m
        {$joinFormation}
        WHERE m.mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE aktiv = 1 AND gast = 0)
        AND MONTH(m.geburtsdatum) BETWEEN MONTH(CURDATE()) AND MONTH(CURDATE()) + 1
        ORDER BY MONTH(m.geburtsdatum), DAY(m.geburtsdatum)";
$geburtstage = $db->fetchAll($sql, $paramsGeb);

// Neue Benutzer mit Rolle "user" (nur für Admin und Obmann)
$neueBenutzer = [];
$currentRole = Session::getRole();
if ($currentRole === 'admin' || $currentRole === 'obmann') {
    $sql = "SELECT id, benutzername, email, erstellt_am FROM benutzer WHERE rolle = 'user' AND aktiv = 1 ORDER BY erstellt_am DESC";
    $neueBenutzer = $db->fetchAll($sql);
}

// Erinnerung: BMV-Jahresbericht des Vorjahres noch nicht abgeschlossen
$bmvVorjahr = null;
if (Session::checkPermission('bmv', 'schreiben')) {
    $bmvVorjahr = (int)date('Y') - 1;
    $bmvBericht = BmvJahresbericht::laden($bmvVorjahr);
    if ($bmvBericht && $bmvBericht['abgeschlossen_am']) $bmvVorjahr = null;
}

// Spiele: die ersten 5 der ewigen Rangliste je aktivem Spiel (und je Variante, z. B. mit/ohne Griffhilfe)
$spielRanglisten = [];
if (Spiele::aktive()) {
    $spieleObj = new Spiele();
    foreach (Spiele::aktive() as $spielKey => $spielInfo) {
        $spielRanglisten[$spielKey] = $spielInfo + ['listen' => []];
        foreach (Spiele::varianten($spielKey) as $vKey => $vText) {
            $spielRanglisten[$spielKey]['listen'][(string)$vKey] = ['text' => $vText]
                + $spieleObj->rangliste($spielKey, 'ewig', (int)Session::getUserId(), 5, (string)$vKey);
        }
    }
}

// Daten für Charts vorbereiten
$registerLabels = array_column($mitgliederStats['register'] ?? [], 'name');
$registerData = array_column($mitgliederStats['register'] ?? [], 'anzahl');

// Monatsname
$monatsnamen = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 
                'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$aktuellerMonat = $monatsnamen[date('n')];

// Datumformatter für österreichische Monatsnamen (Langform: Jänner, Februar...)
$fmtLang = new IntlDateFormatter(
    'de_AT',
    IntlDateFormatter::NONE,
    IntlDateFormatter::NONE,
    'Europe/Vienna',
    IntlDateFormatter::GREGORIAN,
    'd. MMMM' // ergibt 8. Jänner
);


include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2">
        <i class="bi bi-grid"></i> Dashboard
    </h1>
    <div class="text-muted" style="font-size: 12px;">
        <i class="bi bi-calendar3"></i> <?php echo date('d.m.Y'); ?>
    </div>
</div>

<?php if (Session::getRole() === 'user'): ?>
<div class="alert alert-danger alert-permanent d-flex align-items-center mb-4">
    <i class="bi bi-exclamation-triangle-fill me-3" style="font-size: 20px;"></i>
    <div>
        <strong>Konto noch nicht freigeschaltet!</strong><br>
        <small>Ihr Benutzerkonto muss erst von einem Administrator freigeschaltet werden.</small>
    </div>
</div>
<?php endif; ?>

<?php if ($bmvVorjahr): ?>
<div class="alert alert-warning alert-permanent d-flex align-items-center flex-wrap gap-2 mb-4">
    <i class="bi bi-file-earmark-text me-2" style="font-size: 20px;"></i>
    <div class="flex-grow-1">
        <strong>BMV-Jahresbericht <?php echo $bmvVorjahr; ?> noch nicht erledigt</strong><br>
        <small>Der Jahresbericht <?php echo $bmvVorjahr; ?> wurde noch nicht abgeschlossen und an den BMV gesendet.</small>
    </div>
    <a href="bmv_jahresbericht.php?jahr=<?php echo $bmvVorjahr; ?>" class="btn btn-sm btn-warning"><i class="bi bi-pencil-square"></i> Jetzt ausfüllen</a>
</div>
<?php endif; ?>

<?php if (!empty($neueBenutzer)): ?>
<div class="alert alert-warning mb-4">
    <div class="d-flex align-items-center mb-2">
        <i class="bi bi-person-plus-fill me-2" style="font-size: 18px;"></i>
        <strong><?php echo count($neueBenutzer); ?> neue(r) Benutzer warte(n) auf Freischaltung</strong>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0" style="font-size: 12px;">
            <thead>
                <tr>
                    <th>Benutzername</th>
                    <th>E-Mail</th>
                    <th>Registriert</th>
                    <th class="text-end">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($neueBenutzer as $neuerUser): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($neuerUser['benutzername']); ?></strong></td>
                    <td><?php echo htmlspecialchars($neuerUser['email']); ?></td>
                    <td><?php echo date('d.m.Y', strtotime($neuerUser['erstellt_am'])); ?></td>
                    <td class="text-end">
                        <form method="POST" action="benutzer_befoerdern.php" class="d-inline">
                            <input type="hidden" name="id" value="<?php echo $neuerUser['id']; ?>">
                            <button type="submit" class="btn btn-success btn-sm">
                                <i class="bi bi-check"></i> Freischalten
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
// Fällige Erinnerungen je Dienst; Telegram nur, wenn sie nicht ohnehin automatisch gesendet werden
$waFaellig = [];
if (WhatsApp::darfTeilen()) {
    foreach (WhatsApp::dienste() as $waDienst) {
        if ($waDienst === 'telegram' && Telegram::autoErinnerung()) continue;
        $waFaellig = array_merge($waFaellig, WhatsApp::faelligeErinnerungen($waDienst));
    }
    usort($waFaellig, fn($x, $y) => strcmp($x['start_datum'], $y['start_datum']));
}
$waZweiDienste = count(WhatsApp::dienste()) === 2;
if ($waFaellig): ?>
<!-- WhatsApp/Telegram: fällige Erinnerungen -->
<div class="card border-success mb-4" id="waErinnerungen">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi <?php echo WhatsApp::dienstIcon(); ?> text-success me-2"></i>Erinnerungen fällig</span>
        <a href="whatsapp.php" class="btn btn-sm btn-outline-success"><?php echo htmlspecialchars(WhatsApp::dienstName()); ?></a>
    </div>
    <ul class="list-group list-group-flush">
        <?php foreach ($waFaellig as $wf): ?>
        <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2" data-wa-zeile="<?php echo htmlspecialchars($wf['quelle'] . ':' . (int)$wf['id'] . ':' . $wf['dienst']); ?>">
            <span><strong><?php echo htmlspecialchars($wf['titel']); ?></strong>
                <span class="text-muted small ms-1"><?php echo htmlspecialchars(format_date_german($wf['start_datum'], 'EEE, d. MMMM') . ', ' . date('H:i', strtotime($wf['start_datum']))); ?> Uhr</span></span>
            <button type="button" class="btn btn-sm btn-success" data-whatsapp-quelle="<?php echo htmlspecialchars($wf['quelle']); ?>" data-whatsapp-id="<?php echo (int)$wf['id']; ?>" data-whatsapp-anlass="erinnerung" data-whatsapp-dienst="<?php echo htmlspecialchars($wf['dienst']); ?>">
                <i class="bi <?php echo $wf['dienst'] === 'telegram' ? 'bi-telegram' : 'bi-whatsapp'; ?>"></i> Erinnerung <?php echo $waZweiDienste ? ($wf['dienst'] === 'telegram' ? 'in Telegram' : 'in WhatsApp') : 'teilen'; ?>
            </button>
        </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<!-- Statistik-Karten -->
<div class="row mb-4">
    <div class="col-6 col-md-3 mb-3">
        <div class="card stat-card border-primary h-100">
            <div class="card-body">
                <div>
                    <h6>Aktive Mitglieder</h6>
                    <h2><?php echo $mitgliederStats['total'] ?? 0; ?></h2>
                </div>
                <div class="stat-icon text-primary">
                    <i class="bi bi-people"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-3 mb-3">
        <div class="card stat-card border-success h-100">
            <div class="card-body">
                <div>
                    <h6>Noten im Archiv</h6>
                    <h2><?php echo $notenStats['total'] ?? 0; ?></h2>
                </div>
                <div class="stat-icon text-success">
                    <i class="bi bi-music-note-list"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-6 col-md-3 mb-3">
        <div class="card stat-card border-warning h-100">
            <div class="card-body">
                <div>
                    <h6>Instrumente</h6>
                    <h2><?php echo $instrumentStats['total'] ?? 0; ?></h2>
                    <small><?php echo $instrumentStats['ausgeliehen'] ?? 0; ?> verliehen</small>
                </div>
                <div class="stat-icon text-warning">
                    <i class="bi bi-disc"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-6 col-md-3 mb-3">
        <div class="card stat-card border-info h-100">
            <div class="card-body">
                <div>
                    <h6>Instrumentenwert</h6>
                    <h2>€ <?php echo number_format($instrumentStats['gesamtwert'] ?? 0, 0, ',', '.'); ?></h2>
                </div>
                <div class="stat-icon text-info">
                    <i class="bi bi-currency-euro"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Nächste Ausrückungen -->
    <div class="col-lg-6">
        <div class="card border-success">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-calendar-event me-2"></i>Nächste Ausrückungen
                    <?php
                    if (Session::getRole() === 'user'){
                        echo '<br><span class="text-muted" style="font-size: 11px;"> (Erst ganz sichtbar wenn dein Konto freigeschaltet ist.)</span>';
                    } ?></span>
                <a href="ausrueckungen.php" class="btn btn-sm btn-outline-success">Ausrückungen</a>
            </div>
            <div class="card-body">
                <?php if (empty($naechsteAusrueckungen)): ?>
                    <p class="text-muted mb-0">Keine bevorstehenden Termine</p>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($naechsteAusrueckungen as $termin): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-start">
                            <div>
                                <?php
                                    if (Session::getRole() === 'user'){ ?>
                                        <strong style="font-size: 13px;"><?php echo substr(htmlspecialchars($termin['titel']),0,5) . 'xxxxx'; ?></strong>
                                    <?php }else{ ?>
                                        <strong style="font-size: 13px;"><?php echo htmlspecialchars($termin['titel']); ?></strong>
                                    <?php }
                                ?>
                                <!-- <strong style="font-size: 13px;"><?php echo htmlspecialchars($termin['titel']); ?></strong> -->
                                <div class="text-muted" style="font-size: 11px;">
                                    <i class="bi bi-clock"></i> <?php echo TerminZeitraum::text($termin['start_datum'], $termin['ende_datum'] ?? null, $termin['ganztaegig'] ?? 0); ?>
                                    <?php if ($termin['ort']): ?>
                                    · <i class="bi bi-geo-alt"></i> 
                                    <?php
                                        if (Session::getRole() === 'user'){
                                            echo substr(htmlspecialchars($termin['ort']),0,1) . 'xxxxx'; 
                                        }else{
                                            echo htmlspecialchars($termin['ort']); 
                                        }
                                    ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <span class="badge bg-<?php 
                                echo $termin['typ'] === 'Probe' ? 'secondary' : 
                                    ($termin['typ'] === 'Konzert' ? 'primary' : 'success'); 
                            ?>"><?php echo htmlspecialchars($termin['typ']); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if (!empty($geburtstage)): ?>
        <div class="card border-info">
            <div class="card-header">
                <i class="bi bi-gift me-2"></i>nächste Geburtstage <!-- im <?php echo $aktuellerMonat; ?> -->
                <?php
                if (Session::getRole() === 'user'){
                    echo '<br><span class="text-muted" style="font-size: 11px;"> (nur Initialen sichtbar, Namen sind erst sichtbar wenn dein Konto freigeschaltet ist.)</span>';
                } ?>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <?php foreach ($geburtstage as $geburtstag): ?>
                        <div class="list-group-item" style="font-size: 12px;">
                            <i class="bi bi-cake2-fill text-danger me-1"></i>
                            <?php
                                // Name
                                // Nur anzeigen wenn Benutzerrole > User, ansonsten nur Initialen + "xxx"
                                if (Session::getRole() === 'user'){
                                    $name = htmlspecialchars(substr($geburtstag['vorname'],0,1) . 'xxx ' . substr($geburtstag['nachname'], 0, 1) . 'XXX');
                                }else{
                                    $name = htmlspecialchars($geburtstag['vorname'] . ' ' . strtoupper($geburtstag['nachname']));
                                }
                                /* $name = htmlspecialchars($geburtstag['vorname'] . ' ' . strtoupper($geburtstag['nachname'])); */
                                // Datum richtig formatiert
                                $datum = new DateTime($geburtstag['geburtsdatum']);
                                $geburtstagFormatiert = $fmtLang->format($datum); // zB: 8. Jänner
                                // Alter berechnen, das die Person am kommenden Geburtstag erreicht
                                $heute = new DateTime();
                                $naechstesJahr = (int)$heute->format('Y');
                                if ((int)$datum->format('md') < (int)$heute->format('md')) {
                                    $naechstesJahr++;
                                }
                                $alter = $naechstesJahr - (int)$datum->format('Y');
                                // Runde Geburtstage dezent hervorheben
                                if ($alter > 0 && $alter % 10 === 0) {
                                    $alterClass = 'badge bg-danger-subtle text-danger-emphasis fw-normal';
                                } elseif ($alter > 0 && $alter % 5 === 0) {
                                    $alterClass = 'badge bg-primary-subtle text-primary-emphasis fw-normal';
                                } else {
                                    $alterClass = 'text-muted';
                                }
                            ?>
                            <strong><?= $name ?></strong> – <?= $geburtstagFormatiert ?> <span class="<?= $alterClass ?>"> (wird <?= $alter ?> Jahre) </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Registerverteilung & Wartungen -->
    <div class="col-lg-6">
        <div class="card border-warning">
            <div class="card-header">
                <i class="bi bi-pie-chart me-2"></i>Registerverteilung
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="registerChart"></canvas>
                </div>
            </div>
        </div>
        
        <?php if (!empty($faelligeWartungen)): ?>
        <div class="card">
            <div class="card-header" style="background: #fef6e6; color: #8a6d1b;">
                <i class="bi bi-exclamation-triangle me-2"></i>
                Fällige Wartungen (<?php echo count($faelligeWartungen); ?>)
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <?php foreach (array_slice($faelligeWartungen, 0, 5) as $wartung): ?>
                    <div class="list-group-item d-flex justify-content-between" style="font-size: 12px;">
                        <div>
                            <strong><?php echo htmlspecialchars($wartung['inventar_nummer']); ?></strong>
                            – <?php echo htmlspecialchars($wartung['instrument_name']); ?>
                        </div>
                        <small class="text-muted">
                            <?php echo date('d.m.Y', strtotime($wartung['naechste_wartung'])); ?>
                        </small>
                    </div>
                    <?php endforeach; ?>
                </div>
                <a href="instrumente.php" class="btn btn-sm btn-warning mt-3">
                    <i class="bi bi-tools"></i> Alle anzeigen
                </a>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (Session::checkPermission('ausrueckungen', 'schreiben')): ?>
        <div class="card border-danger">
            <div class="card-header">
                <i class="bi bi-lightning me-2"></i>Schnellaktionen
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2">
                    <a href="ausrueckung_bearbeiten.php" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus"></i> Ausrückung
                    </a>
                    <?php if (Session::checkPermission('mitglieder', 'schreiben')): ?>
                    <a href="mitglied_bearbeiten.php" class="btn btn-success btn-sm">
                        <i class="bi bi-person-plus"></i> Mitglied
                    </a>
                    <?php endif; ?>
                    <?php if (Session::checkPermission('noten', 'schreiben')): ?>
                    <a href="noten_bearbeiten.php" class="btn btn-info btn-sm">
                        <i class="bi bi-music-note"></i> Noten
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($spielRanglisten): ?>
<!-- Spiele: ewige Ranglisten (Top 5) -->
<div class="row">
    <?php foreach ($spielRanglisten as $spielKey => $sr): ?>
    <div class="col-md-6 col-xl-4">
        <div class="card border-primary">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi <?= htmlspecialchars($sr['icon']) ?> me-2"></i><?= htmlspecialchars($sr['titel']) ?></span>
                <a href="<?= htmlspecialchars($spielKey) ?>.php" class="btn btn-sm btn-outline-primary py-0">Spielen</a>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="small text-muted"><i class="bi bi-trophy me-1"></i>Ewige Rangliste</span>
                    <?php if (count($sr['listen']) > 1): ?>
                    <div class="btn-group btn-group-sm" role="tablist">
                        <?php $erste = true; foreach ($sr['listen'] as $vKey => $sl): ?>
                        <button type="button" class="btn btn-outline-secondary py-0<?= $erste ? ' active' : '' ?>" style="font-size: 11px;"
                                data-bs-toggle="tab" data-bs-target="#rang-<?= htmlspecialchars($spielKey) ?>-<?= $vKey === '' ? 'standard' : htmlspecialchars($vKey) ?>"
                                role="tab" aria-selected="<?= $erste ? 'true' : 'false' ?>"><?= htmlspecialchars($sl['text']) ?></button>
                        <?php $erste = false; endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="tab-content">
                <?php $erste = true; foreach ($sr['listen'] as $vKey => $sl): ?>
                <div class="tab-pane<?= $erste ? ' show active' : '' ?>" id="rang-<?= htmlspecialchars($spielKey) ?>-<?= $vKey === '' ? 'standard' : htmlspecialchars($vKey) ?>" role="tabpanel">
                <?php $erste = false; ?>
                <?php if (empty($sl['liste'])): ?>
                    <p class="text-muted small mb-0">Noch keine gewerteten Spiele – sei die oder der Erste!</p>
                <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($sl['liste'] as $i => $z): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center px-0<?= $z['ich'] ? ' fw-semibold' : '' ?>" style="font-size: 12px;">
                        <span>
                            <span class="d-inline-block text-end me-2" style="width: 1.6em;"><?= $i < 3 ? ['🥇', '🥈', '🥉'][$i] : ($i + 1) . '.' ?></span>
                            <?= htmlspecialchars($z['name']) ?>
                            <?php if ($z['stufe']): ?><span class="text-muted fw-normal ms-1">(<?= htmlspecialchars($z['stufe']) ?>)</span><?php endif; ?>
                        </span>
                        <span class="badge bg-primary-subtle text-primary-emphasis"><?= number_format($z['punkte'], 0, ',', '.') ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($sl['ich'] && $sl['ich']['platz'] > count($sl['liste'])): ?>
                    <div class="small text-muted mt-2">Dein Platz: <?= (int)$sl['ich']['platz'] ?> mit <?= number_format($sl['ich']['best'], 0, ',', '.') ?> Punkten</div>
                <?php endif; ?>
                <?php endif; ?>
                </div>
                <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
<?php include 'includes/whatsapp_teilen.php'; ?>
<script>
// Erledigte Erinnerung aus der Liste nehmen
document.addEventListener('whatsapp:geteilt', function (e) {
    if (e.detail.anlass !== 'erinnerung' && e.detail.anlass !== 'absage') return;
    var z = document.querySelector('[data-wa-zeile="' + e.detail.quelle + ':' + e.detail.id + ':' + (e.detail.dienst || 'whatsapp') + '"]');
    if (!z) return;
    var liste = z.parentNode; z.remove();
    if (!liste.children.length) document.getElementById('waErinnerungen').remove();
});
</script>

<script>
// Chart nach DOM-Load initialisieren
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('registerChart');
    if (ctx && typeof Chart !== 'undefined') {
        const labels = <?php echo json_encode($registerLabels); ?>;
        const data = <?php echo json_encode($registerData); ?>;
        
        // Prüfen ob Daten vorhanden sind
        if (labels.length > 0 && data.some(v => v > 0)) {
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        data: data,
                        backgroundColor: [
                            '#4f6d7a', '#5b8a72', '#c9a227', '#6b8cae',
                            '#b54a4a', '#7a8f6d', '#8a6d5b', '#5a7a8f'
                        ],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 12,
                                padding: 10,
                                font: { size: 11 }
                            }
                        }
                    }
                }
            });
        } else {
            ctx.parentElement.innerHTML = '<p class="text-muted text-center mb-0" style="padding: 40px 0;">Keine Registerdaten vorhanden</p>';
        }
    }
});
</script>
