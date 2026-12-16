<?php defined('APP') or exit; ?>
<?= render('partials/page-head', [
    'eyebrow' => 'Termine',
    'heading' => 'Kalender abonnieren',
    'lead' => 'Alle Termine automatisch in deinem Kalender – neue, geänderte und abgesagte Termine werden von selbst übernommen.',
]) ?>

<section class="section section-tight">
    <div class="wrap narrow cal-help">

        <div class="cal-quick">
            <h2>Mit einem Klick abonnieren</h2>
            <div class="cal-buttons">
                <a class="cal-btn" href="<?= e($webcal) ?>">
                    <strong>iPhone, iPad &amp; Mac</strong><span>Apple Kalender – auch Outlook am PC</span>
                </a>
                <a class="cal-btn" href="<?= e($google) ?>" target="_blank" rel="noopener">
                    <strong>Google Kalender</strong><span>für Android-Handys (Samsung, Xiaomi …)</span>
                </a>
                <a class="cal-btn" href="<?= e($outlook) ?>" target="_blank" rel="noopener">
                    <strong>Outlook.com / neues Outlook</strong><span>Microsoft-Konto im Browser</span>
                </a>
            </div>

            <label class="cal-url-label" for="cal-url">Oder Adresse kopieren und im Kalender einfügen:</label>
            <div class="cal-url">
                <input id="cal-url" type="text" readonly value="<?= e($feed) ?>">
                <button type="button" class="btn btn-accent" data-copy="#cal-url">Kopieren</button>
            </div>
        </div>

        <div class="cal-note">
            <strong>Wichtig: „Abonnieren“, nicht „Importieren“.</strong>
            Wer die Termin-Datei nur herunterlädt und importiert, bekommt eine einmalige Kopie – spätere Änderungen kommen dann
            <em>nicht</em> an. Nur über die Links und Anleitungen auf dieser Seite wird der Kalender laufend aktualisiert.
        </div>

        <h2>Wie schnell kommen Änderungen an?</h2>
        <p>Der Kalender auf deinem Gerät fragt in regelmäßigen Abständen bei uns nach. Wie oft, bestimmt die Kalender-App:</p>
        <table class="cal-table">
            <thead><tr><th>Kalender</th><th>Aktualisierung</th><th>Einstellbar?</th></tr></thead>
            <tbody>
                <tr><td>iPhone / iPad</td><td>meist innerhalb 1 Stunde</td><td>Ja (siehe unten)</td></tr>
                <tr><td>Mac (Apple Kalender)</td><td>alle 5 Min. bis 1× pro Woche</td><td>Ja, beim Abonnieren</td></tr>
                <tr><td>Google Kalender / Android</td><td>alle paar Stunden, spätestens nach ca. 24 Std.</td><td>Nein (von Google vorgegeben)</td></tr>
                <tr><td>Outlook (Windows-Programm)</td><td>ca. stündlich bis alle paar Stunden</td><td>Teilweise</td></tr>
                <tr><td>Outlook.com / neues Outlook</td><td>alle paar Stunden</td><td>Nein</td></tr>
                <tr><td>Thunderbird</td><td>frei wählbar (z.B. alle 30 Min.)</td><td>Ja</td></tr>
            </tbody>
        </table>
        <div class="cal-note">
            <strong>Kurzfristige Änderungen</strong> können – vor allem bei Google – einige Stunden brauchen,
            bis sie im Kalender am Handy erscheinen.
        </div>

        <h2>Anleitungen Schritt für Schritt</h2>

        <details class="cal-guide" data-device="ios">
            <summary>iPhone &amp; iPad</summary>
            <h3>Variante A – per Klick</h3>
            <ol>
                <li>Diese Seite am iPhone in Safari öffnen.</li>
                <li>Oben auf <strong>„iPhone, iPad &amp; Mac“</strong> tippen.</li>
                <li>Bei der Frage „Kalender abonnieren?“ auf <strong>Abonnieren</strong> tippen.</li>
                <li>Im nächsten Fenster bei <strong>Account</strong> am besten <strong>iCloud</strong> wählen (dann erscheint der Kalender auch am Mac/iPad) und rechts oben auf <strong>Hinzufügen</strong> tippen.</li>
            </ol>
            <h3>Variante B – von Hand</h3>
            <ol>
                <li>Oben auf <strong>„Kopieren“</strong> tippen, um die Adresse zu kopieren.</li>
                <li><strong>Einstellungen</strong> → <strong>Apps</strong> → <strong>Kalender</strong> → <strong>Kalenderaccounts</strong> → <strong>Account hinzufügen</strong> → <strong>Andere</strong> → <strong>Kalenderabo hinzufügen</strong>.<br>
                    <span class="muted small">Bei älteren iOS-Versionen: Einstellungen → Kalender → Accounts → Account hinzufügen → Andere → Kalenderabo hinzufügen.</span></li>
                <li>Adresse einfügen → <strong>Weiter</strong> → <strong>Sichern</strong>.</li>
            </ol>
            <h3>Öfter aktualisieren</h3>
            <p><strong>Einstellungen</strong> → <strong>Apps</strong> → <strong>Kalender</strong> → <strong>Kalenderaccounts</strong> → <strong>Datenabgleich</strong> (bzw. „Neue Daten abrufen“) → <strong>Stündlich</strong> oder <strong>Alle 15 Minuten</strong> wählen.</p>
        </details>

        <details class="cal-guide" data-device="android">
            <summary>Android (Samsung, Xiaomi, Huawei, Pixel …)</summary>
            <p>Android-Handys verwenden meist den <strong>Google Kalender</strong>. Ein Abo lässt sich dort leider nur über die Google-Webseite hinzufügen, danach erscheint es automatisch am Handy.</p>
            <ol>
                <li>Oben auf <strong>„Google Kalender“</strong> tippen. Falls die Google-Kalender-App aufgeht statt der Webseite: lange auf den Knopf drücken → <strong>In neuem Tab öffnen</strong>, oder die Anleitung am PC machen.</li>
                <li>Mit dem <strong>gleichen Google-Konto</strong> anmelden, das auch am Handy verwendet wird.</li>
                <li>Bei „Kalender hinzufügen?“ auf <strong>Hinzufügen</strong> klicken.</li>
                <li>Am Handy die <strong>Google Kalender-App</strong> öffnen → Menü <strong>☰</strong> → ganz unten <strong>Einstellungen</strong> → <strong><?= e(Homepage::vereinsname()) ?></strong> antippen → <strong>Synchronisieren</strong> einschalten. (Steht der Kalender nicht da: erst auf „Mehr anzeigen“ tippen.)</li>
            </ol>
            <p><strong>Samsung Kalender:</strong> zeigt Google-Kalender automatisch an, wenn das Google-Konto verbunden ist (Samsung Kalender → ☰ → Zahnrad → Kalender verwalten → Google-Konto → „<?= e(Homepage::vereinsname()) ?>“ einschalten).</p>
            <p class="muted small">Alternative für häufigere Aktualisierung ohne Google: die kostenlose App <strong>ICSx⁵</strong> (Play Store) installieren, „+“ tippen, die oben kopierte Adresse einfügen und das Intervall wählen.</p>
        </details>

        <details class="cal-guide" data-device="pc">
            <summary>PC: Outlook (Windows-Programm)</summary>
            <ol>
                <li>Oben auf <strong>„Kopieren“</strong> klicken.</li>
                <li>In Outlook links unten auf das <strong>Kalender-Symbol</strong> wechseln.</li>
                <li>Oben <strong>Kalender hinzufügen</strong> → <strong>Aus dem Internet …</strong> wählen
                    <span class="muted small">(in manchen Versionen: Rechtsklick auf „Meine Kalender“ → Kalender hinzufügen → Aus dem Internet)</span>.</li>
                <li>Adresse einfügen → <strong>OK</strong> → Frage „Diesen Internetkalender hinzufügen und Updates abonnieren?“ mit <strong>Ja</strong> bestätigen.</li>
            </ol>
            <p class="muted small">Alternativ funktioniert auch der Knopf „iPhone, iPad &amp; Mac“ oben – er öffnet das Abo direkt in Outlook, wenn Outlook als Kalenderprogramm eingestellt ist.</p>
        </details>

        <details class="cal-guide" data-device="pc">
            <summary>PC: Outlook.com / neues Outlook / Microsoft 365 im Browser</summary>
            <ol>
                <li>Oben auf <strong>„Outlook.com / neues Outlook“</strong> klicken und mit dem Microsoft-Konto anmelden.</li>
                <li>Name prüfen und auf <strong>Importieren</strong> klicken (heißt dort so, ist aber ein Abo).</li>
            </ol>
            <p>Von Hand: im Kalender links <strong>Kalender hinzufügen</strong> → <strong>Aus dem Internet abonnieren</strong> → Adresse einfügen → Name „<?= e(Homepage::vereinsname()) ?>“ → <strong>Importieren</strong>.</p>
        </details>

        <details class="cal-guide" data-device="pc">
            <summary>PC: Google Kalender im Browser</summary>
            <ol>
                <li>Oben auf <strong>„Google Kalender“</strong> klicken → <strong>Hinzufügen</strong>.</li>
            </ol>
            <p>Von Hand: <a href="https://calendar.google.com" target="_blank" rel="noopener">calendar.google.com</a> öffnen → links bei <strong>Weitere Kalender</strong> auf <strong>+</strong> → <strong>Per URL</strong> → Adresse einfügen → <strong>Kalender hinzufügen</strong>.</p>
            <p class="muted small">Der Kalender erscheint danach auf allen Geräten mit diesem Google-Konto (am Handy ggf. Synchronisieren einschalten, siehe Android).</p>
        </details>

        <details class="cal-guide" data-device="mac">
            <summary>Mac (Apple Kalender)</summary>
            <ol>
                <li>Oben auf <strong>„iPhone, iPad &amp; Mac“</strong> klicken – oder im Kalender <strong>Ablage</strong> → <strong>Neues Kalenderabonnement …</strong> und die Adresse einfügen.</li>
                <li><strong>Abonnieren</strong> klicken.</li>
                <li>Bei <strong>Ort</strong> <strong>iCloud</strong> wählen (dann auch am iPhone sichtbar) und bei <strong>Automatisch aktualisieren</strong> z.B. <strong>Jede Stunde</strong> einstellen → <strong>OK</strong>.</li>
            </ol>
        </details>

        <details class="cal-guide" data-device="pc">
            <summary>PC: Thunderbird</summary>
            <ol>
                <li>Kalender öffnen → links <strong>Neuer Kalender</strong> → <strong>Im Netzwerk</strong> → <strong>Weiter</strong>.</li>
                <li>Adresse einfügen → <strong>Kalender suchen</strong> → <strong>Abonnieren</strong>.</li>
                <li>Intervall: Rechtsklick auf den Kalender → <strong>Eigenschaften</strong> → <strong>Kalender aktualisieren</strong> z.B. alle 30 Minuten.</li>
            </ol>
        </details>

        <h2>Abo wieder entfernen</h2>
        <ul>
            <li><strong>iPhone:</strong> Kalender-App → unten <strong>Kalender</strong> → bei „<?= e(Homepage::vereinsname()) ?>“ auf ⓘ → <strong>Kalender löschen</strong>.</li>
            <li><strong>Google / Android:</strong> calendar.google.com → bei „<?= e(Homepage::vereinsname()) ?>“ auf ⋮ → <strong>Einstellungen</strong> → <strong>Abo beenden</strong>.</li>
            <li><strong>Outlook:</strong> Rechtsklick auf den Kalender → <strong>Kalender löschen</strong>.</li>
        </ul>

        <p class="ev-actions">
            <a class="link-arrow back" href="<?= url('termine') ?>">Zurück zu den Terminen</a>
        </p>
    </div>
</section>
