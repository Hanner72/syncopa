<?php
// registerprobe.php
// Registerprobe: Block-Puzzle mit Musikinstrumenten, Stufen und Rangliste der Mitglieder (Woche, Jahr, ewig).
// Spiel, in den Einstellungen ein- und ausschaltbar. Rahmen: includes/spiel_rahmen.php, Logik: assets/spiele/registerprobe.js
require_once 'config.php';
require_once 'includes.php';
require_once 'includes/spiel_rahmen.php';

spielPruefen('registerprobe');

include 'includes/header.php';
?>
<link rel="stylesheet" href="<?php echo spielDatei('spiele.css'); ?>">
<link rel="stylesheet" href="<?php echo spielDatei('registerprobe.css'); ?>">
<?php spielAnfang('registerprobe',
    '<button type="button" class="btn btn-outline-secondary btn-sm rp-ton" aria-pressed="true" title="Ton aus"><i class="bi bi-volume-up"></i><span class="d-none d-sm-inline"> Ton</span></button>'
    . '<button type="button" class="btn btn-primary btn-sm rp-neu"><i class="bi bi-arrow-repeat"></i> Neues Spiel</button>'); ?>
                    <div class="rp-stufe">
                        <div class="d-flex justify-content-between align-items-baseline gap-2">
                            <span class="rp-stufe-name">Stufe 1 · Einspielen</span>
                            <small class="rp-stufe-naechste"></small>
                        </div>
                        <div class="progress" role="progressbar" aria-label="Fortschritt zur nächsten Stufe"><div class="progress-bar rp-stufe-bar" style="width:0%"></div></div>
                    </div>
                    <div class="rp-brett"><div class="rp-board"></div></div>
                    <div class="rp-tray"></div>
                    <p class="ms-hint">Instrumente aufs Notenpult ziehen. Volle Reihen, Spalten und 3×3-Felder klingen ab.
                        Ist eine Reihe nur aus einem Instrument, gibt es den <strong>Registerbonus</strong>.
                        Instrument antippen oder <i class="bi bi-arrow-clockwise"></i> dreht es (Stufe 1 beliebig oft, Stufe 2 einmal).
                        Je mehr Punkte, desto höher die Stufe: größere Formen und Notenständer im Weg, dafür mehr Registerbonus.</p>
                    <div class="ms-over rp-info" role="dialog" aria-modal="true" aria-labelledby="rp-info-titel">
                        <div class="ms-karte">
                            <i class="bi bi-arrow-up-circle ms-karte-symbol"></i>
                            <h2 class="rp-info-titel" id="rp-info-titel"></h2>
                            <p class="small text-muted mb-1">Ab jetzt gilt:</p>
                            <ul class="rp-info-liste"></ul>
                            <button type="button" class="btn btn-primary w-100 rp-info-weiter"><i class="bi bi-play-fill"></i> Weiter spielen</button>
                        </div>
                    </div>
<?php spielEnde(); ?>

<?php include 'includes/footer.php'; ?>
<script src="<?php echo spielDatei('spiele.js'); ?>"></script>
<script src="<?php echo spielDatei('registerprobe.js'); ?>"></script>
