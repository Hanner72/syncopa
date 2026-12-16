<?php
// ventilheld.php
// Ventil-Held: Noten lesen unter Zeitdruck. Ventile 1–2–3 halten und blasen, bevor die Note die Linie erreicht.
// Spiel, in den Einstellungen ein- und ausschaltbar. Rahmen: includes/spiel_rahmen.php, Logik: assets/spiele/ventilheld.js
require_once 'config.php';
require_once 'includes.php';
require_once 'includes/spiel_rahmen.php';

spielPruefen('ventilheld');

include 'includes/header.php';
?>
<link rel="stylesheet" href="<?php echo spielDatei('spiele.css'); ?>">
<link rel="stylesheet" href="<?php echo spielDatei('ventilheld.css'); ?>">
<?php spielAnfang('ventilheld'); ?>
                    <div class="ms-infozeile vh-info">
                        <span>Stufe <b class="vh-stufe">1</b></span>
                        <span>Serie <b class="vh-serie">0</b> <b class="vh-mult">×1</b></span>
                        <span class="vh-luft-wrap">Luft <span class="vh-luft" aria-label="5 von 5"></span></span>
                    </div>
                    <div class="vh-feld">
                        <canvas class="vh-noten" aria-label="Notenzeile mit heranlaufenden Noten"></canvas>
                        <div class="vh-blitz" role="status" aria-live="polite"></div>
                    </div>
                    <div class="vh-ventile">
                        <button type="button" class="vh-v" data-v="1">1<small>J</small></button>
                        <button type="button" class="vh-v" data-v="2">2<small>K</small></button>
                        <button type="button" class="vh-v" data-v="3">3<small>L</small></button>
                        <button type="button" class="vh-blasen">Blasen<small>Leertaste</small></button>
                    </div>
                    <p class="ms-hint">Ventile gedrückt halten und <strong>Blasen</strong> tippen, bevor die Note die goldene Linie erreicht. Leergriff: nur blasen.
                        <span class="d-none d-md-inline">Tastatur: Ventile <kbd>J</kbd> <kbd>K</kbd> <kbd>L</kbd> (oder <kbd>1</kbd> <kbd>2</kbd> <kbd>3</kbd>), blasen mit der <kbd>Leertaste</kbd>.</span></p>

                    <div class="ms-dialog vh-setup">
                        <div class="ms-karte">
                            <i class="bi bi-music-note-beamed ms-karte-symbol"></i>
                            <h2>Welches Instrument?</h2>
                            <p class="text-muted">Gegriffen wird wie auf einem Instrument mit drei Ventilen.</p>
                            <div class="ms-wahl vh-wahl">
                                <button type="button" class="wahl" data-i="trompete" aria-pressed="true">Violinschlüssel in B<small>Trompete, Flügelhorn, Tenorhorn</small></button>
                                <button type="button" class="wahl" data-i="bariton" aria-pressed="false">Bassschlüssel klingend<small>Bariton, Tenorhorn</small></button>
                                <button type="button" class="wahl" data-i="tuba" aria-pressed="false">Tuba in B<small>Bassschlüssel klingend</small></button>
                            </div>
                            <button type="button" class="wahl vh-hilfe" aria-pressed="false">Griffhilfe anzeigen<small>zum Lernen, nur ein Drittel der Punkte</small></button>
                            <div class="vh-seite-wahl">
                                <span class="small text-muted">Blasen-Knopf</span>
                                <div class="ms-wahl vh-seiten">
                                    <button type="button" class="wahl" data-s="links" aria-pressed="false">links<small>Ventile rechte Hand</small></button>
                                    <button type="button" class="wahl" data-s="rechts" aria-pressed="true">rechts<small>Ventile linke Hand</small></button>
                                </div>
                            </div>
                            <button type="button" class="btn btn-primary w-100 vh-los"><i class="bi bi-play-fill"></i> Los geht's</button>
                        </div>
                    </div>
<?php spielEnde(Spiele::varianten('ventilheld')); ?>

<?php include 'includes/footer.php'; ?>
<script src="<?php echo spielDatei('spiele.js'); ?>"></script>
<script src="<?php echo spielDatei('ventilheld.js'); ?>"></script>
