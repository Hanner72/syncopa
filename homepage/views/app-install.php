<?php defined('APP') or exit; ?>
<?= render('partials/page-head', [
    'eyebrow' => 'Für Handy, Tablet & PC',
    'heading' => 'Als App installieren',
    'lead' => 'Unsere Homepage wie eine App nutzen: mit eigenem Symbol am Startbildschirm, ohne Adressleiste und schnell geöffnet. Kostenlos, ohne App-Store und ohne Anmeldung.',
]) ?>

<section class="section section-tight">
    <div class="wrap narrow cal-help app-install">
        <div class="app-installed" data-installed hidden>
            <strong>✓ Du verwendest bereits die App.</strong>
        </div>

        <div class="cal-quick" data-install-box>
            <div class="app-hero">
                <img src="<?= url('app-icon/192.png') ?>" alt="" width="72" height="72">
                <div>
                    <strong><?= e(Homepage::vereinsname()) ?></strong>
                    <span class="muted small">Termine · Fotos · Videos · Aufnahmen</span>
                </div>
            </div>
            <button type="button" class="btn btn-accent app-install-btn" data-install hidden>Jetzt installieren</button>
            <p class="muted small" data-install-hint>Je nach Gerät geht das mit einem Knopf oder über das Menü des Browsers – Anleitung unten.</p>
        </div>


        <h2>Anleitung</h2>

        <details class="cal-guide" data-device="ios">
            <summary>iPhone &amp; iPad</summary>
            <ol>
                <li>Diese Seite in <strong>Safari</strong> öffnen (in anderen Browsern am iPhone geht es je nach Version nicht).</li>
                <li>Unten (iPad: oben) auf <strong>Teilen</strong> tippen – das Viereck mit dem Pfeil nach oben <span aria-hidden="true">⬆︎</span>.</li>
                <li>Nach unten wischen und <strong>„Zum Home-Bildschirm“</strong> wählen.</li>
                <li>Rechts oben auf <strong>Hinzufügen</strong> tippen.</li>
            </ol>
            <p class="muted small">Die App erscheint dann mit dem Vereinslogo am Home-Bildschirm.</p>
        </details>

        <details class="cal-guide" data-device="android">
            <summary>Android (Samsung, Xiaomi, Google Pixel …)</summary>
            <ol>
                <li>Diese Seite in <strong>Chrome</strong> öffnen.</li>
                <li>Oben auf <strong>„Jetzt installieren“</strong> tippen – oder rechts oben auf <strong>⋮</strong> → <strong>„App installieren“</strong>
                    (manchmal „Zum Startbildschirm hinzufügen“).</li>
                <li>Mit <strong>Installieren</strong> bestätigen.</li>
            </ol>
            <p class="muted small">Im Samsung-Internet-Browser: Menü <strong>☰</strong> → <strong>„Seite hinzufügen zu“</strong> → <strong>Startbildschirm</strong>.</p>
        </details>

        <details class="cal-guide" data-device="pc">
            <summary>Windows-PC (Chrome oder Edge)</summary>
            <ol>
                <li>Oben auf <strong>„Jetzt installieren“</strong> klicken – oder in der Adressleiste rechts auf das Symbol
                    <strong>„App verfügbar – Installieren“</strong> (Bildschirm mit Pfeil).</li>
                <li>In <strong>Edge</strong> alternativ: <strong>…</strong> → <strong>Apps</strong> → <strong>„Diese Website als App installieren“</strong>.</li>
                <li>Die App erscheint im Startmenü und kann an die Taskleiste angeheftet werden.</li>
            </ol>
        </details>

        <details class="cal-guide" data-device="mac">
            <summary>Mac</summary>
            <ol>
                <li><strong>Safari</strong>: Menü <strong>Ablage</strong> → <strong>„Zum Dock hinzufügen …“</strong> → <strong>Hinzufügen</strong>.</li>
                <li><strong>Chrome</strong>: in der Adressleiste auf das Installieren-Symbol klicken.</li>
            </ol>
        </details>

        <h2>Wieder entfernen</h2>
        <ul>
            <li><strong>iPhone / Android:</strong> Symbol lange drücken → <strong>App entfernen</strong> bzw. <strong>Deinstallieren</strong>.</li>
            <li><strong>PC:</strong> App öffnen → <strong>…</strong> oben rechts → <strong>Deinstallieren</strong>.</li>
        </ul>
    </div>
</section>
