<?php
// includes/spiel_rahmen.php
// Gemeinsamer Rahmen der Spielseiten (registerprobe.php, verstimmt.php, ventilheld.php):
// Seitentitel, Spiel-Karte mit Punkten und Bestwert, Ergebnis-Fenster und Ranglisten-Karte (Woche, Jahr, ewig).
// Das zugehörige Verhalten steckt in assets/spiele/spiele.js (MS.rangliste, MS.abschluss, MS.bestwert).

/** Prüft Anmeldung und Schalter; leitet sonst weiter. */
function spielPruefen(string $spiel): void {
    Session::requireLogin();
    if (!Spiele::aktiv($spiel)) {
        Session::setFlashMessage('danger', 'Dieses Spiel ist in den Einstellungen ausgeschaltet.');
        header('Location: index.php');
        exit;
    }
}

/** Adresse einer Spieldatei mit Cache-Zusatz aus dem Änderungsdatum (geänderte Dateien werden sofort geladen) */
function spielDatei(string $datei): string {
    $pfad = __DIR__ . '/../assets/spiele/' . basename($datei);
    return 'assets/spiele/' . rawurlencode(basename($datei)) . '?v=' . (int)@filemtime($pfad);
}

/**
 * Öffnet den Spielrahmen. $knoepfe: feste Knöpfe für die Titelzeile (nur Markup aus der Spielseite selbst).
 */
function spielAnfang(string $spiel, string $knoepfe = ''): void {
    $s = Spiele::SPIELE[$spiel];
    $uid = (int)Session::getUserId();
    $name = (new Spiele())->name($uid);
    ?>
<div id="<?php echo htmlspecialchars($spiel); ?>" class="ms" data-api="api/spiele.php" data-spiel="<?php echo htmlspecialchars($spiel); ?>" data-uid="<?php echo $uid; ?>">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="bi <?php echo htmlspecialchars($s['icon']); ?>"></i> <?php echo htmlspecialchars($s['titel']); ?></h1>
            <div class="text-muted small d-none d-sm-block">Du spielst als <?php echo htmlspecialchars($name); ?></div>
        </div>
        <div class="d-flex gap-2"><?php echo $knoepfe; // nosemgrep: festes Markup der Spielseite, keine Benutzereingabe ?></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8 col-xl-7">
            <div class="card ms-spiel mb-0">
                <div class="card-body">
                    <div class="ms-kopf">
                        <div class="ms-zahl"><small>Punkte</small><b class="ms-score">0</b></div>
                        <span class="ms-status small text-muted" role="status"></span>
                        <div class="ms-zahl text-end"><small>Dein Bestwert</small><b class="ms-best">0</b></div>
                    </div>
<?php
}

/** Schließt den Spielrahmen: Ergebnis-Fenster und Rangliste */
function spielEnde(array $varianten = []): void {
    ?>
                    <div class="ms-over ms-ende" role="dialog" aria-modal="true" aria-labelledby="ms-ende-titel">
                        <div class="ms-karte">
                            <i class="bi bi-music-note-beamed ms-karte-symbol"></i>
                            <h2 class="ms-titel" id="ms-ende-titel"></h2>
                            <p class="ms-grund"></p>
                            <p class="ms-res"></p>
                            <p class="ms-platz"></p>
                            <button type="button" class="btn btn-primary w-100 ms-again"><i class="bi bi-arrow-repeat"></i> Nochmal spielen</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 col-xl-5">
            <div class="card ms-rang mb-0">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><i class="bi bi-trophy"></i> Rangliste</span>
                    <div class="btn-group btn-group-sm ms-tabs" role="tablist" aria-label="Zeitraum">
                        <button type="button" class="btn btn-outline-primary active" role="tab" data-z="woche" aria-selected="true">Woche</button>
                        <button type="button" class="btn btn-outline-primary" role="tab" data-z="jahr" aria-selected="false">Jahr</button>
                        <button type="button" class="btn btn-outline-primary" role="tab" data-z="ewig" aria-selected="false">Ewig</button>
                    </div>
                    <?php if (count($varianten) > 1): ?>
                    <div class="btn-group btn-group-sm w-100 ms-varianten" role="tablist" aria-label="Rangliste">
                        <?php $erste = true; foreach ($varianten as $vKey => $vText): ?>
                        <button type="button" class="btn btn-outline-secondary<?= $erste ? ' active' : '' ?>" role="tab" data-v="<?= htmlspecialchars((string)$vKey) ?>" aria-selected="<?= $erste ? 'true' : 'false' ?>"><?= htmlspecialchars($vText) ?></button>
                        <?php $erste = false; endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <ol class="ms-liste"><li class="ms-leer">Wird geladen …</li></ol>
                <div class="card-footer ms-ich small text-muted"></div>
            </div>
        </div>
    </div>
</div>
<?php
}
