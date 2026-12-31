<?php
// verstimmt.php
// Wer ist verstimmt?: Gehörtraining mit Rangliste. Ein Akkord aus 3–5 Instrumenten erklingt, eines ist verstimmt.
// Spiel, in den Einstellungen ein- und ausschaltbar. Rahmen: includes/spiel_rahmen.php, Logik: assets/spiele/verstimmt.js
require_once 'config.php';
require_once 'includes.php';
require_once 'includes/spiel_rahmen.php';

spielPruefen('verstimmt');

include 'includes/header.php';
?>
<link rel="stylesheet" href="<?php echo spielDatei('spiele.css'); ?>">
<link rel="stylesheet" href="<?php echo spielDatei('verstimmt.css'); ?>">
<?php spielAnfang('verstimmt'); ?>
                    <div class="ms-infozeile vs-info">
                        <span>Stufe <b class="vs-stufe">1</b></span>
                        <span>Verstimmung <b class="vs-cent">±90 Cent</b></span>
                        <span>Leben <b class="vs-leben" aria-label="3 Leben">●●●</b></span>
                    </div>
                    <div class="vs-buehne"></div>
                    <div class="vs-panel">
                        <p class="vs-msg" role="status">Ein Akkord erklingt, ein Instrument darin ist verstimmt. Finde es!
                            Die Instrumente setzen nacheinander ein, die Karte leuchtet, solange ihr Instrument klingt. Mit jeder Stufe wird die Verstimmung feiner.</p>
                        <div class="vs-knoepfe"><button type="button" class="btn btn-primary ms-haupt vs-start"><i class="bi bi-play-fill"></i> Probe starten</button></div>
                    </div>
                    <div class="vs-tools">
                        <button type="button" class="btn btn-outline-secondary btn-sm vs-nochmal" disabled><i class="bi bi-arrow-counterclockwise"></i> Nochmal anhören</button>
                    </div>
                    <p class="ms-hint">Kopfhörer empfohlen – jedes Instrument klingt von seinem Platz auf der Bühne (links/rechts). Erst das verstimmte Instrument antippen, dann sagen, ob es zu hoch oder zu tief war. 3 Leben.
                        <span class="d-none d-md-inline">Tasten: <kbd>1</kbd>–<kbd>5</kbd> Instrument, <kbd>↑</kbd>/<kbd>↓</kbd> zu hoch/zu tief,
                        <kbd>Leertaste</kbd> nochmal anhören, <kbd>Enter</kbd> weiter.</span></p>
<?php spielEnde(); ?>

<?php include 'includes/footer.php'; ?>
<script src="<?php echo spielDatei('spiele.js'); ?>"></script>
<script src="<?php echo spielDatei('verstimmt.js'); ?>"></script>
