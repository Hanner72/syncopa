<?php defined('APP') or exit; ?>
<?php $mehrere = count($einladungen) > 1; ?>
<?= render('partials/page-head', [
    'eyebrow' => 'Nichts verpassen',
    'heading' => 'Infos per ' . WhatsApp::homepageEinladungName(),
    'lead' => 'Termine, Konzerte, Feste und kurzfristige Änderungen direkt aufs Handy' . ($mehrere ? ' – wähle, was du lieber nutzt.' : '.'),
]) ?>

<section class="section section-tight">
    <div class="wrap narrow cal-help">
        <?php foreach ($einladungen as $e): $tg = $e['dienst'] === 'telegram'; ?>
        <div class="cal-quick wa-einladung">
            <h2><?= $tg ? 'Über Telegram' : ($mehrere ? 'Über WhatsApp' : 'So bist du dabei') ?></h2>
            <ol>
                <?php if ($tg): ?>
                <li>Auf <strong>„Bei Telegram beitreten“</strong> tippen – oder am PC den QR-Code mit der Handy-Kamera scannen.</li>
                <li>Telegram öffnet sich: auf <strong>Beitreten</strong> tippen.</li>
                <li>Fertig. Neuigkeiten kommen automatisch.</li>
                <?php else: ?>
                <li>Auf <strong>„Der Community beitreten“</strong> tippen – oder am PC den QR-Code mit der Handy-Kamera scannen.</li>
                <li>WhatsApp öffnet sich: auf <strong>Beitreten</strong> tippen.</li>
                <li>Fertig. Neuigkeiten kommen in der Gruppe <strong><?= e(WhatsApp::standardgruppe()) ?></strong>.</li>
                <?php endif ?>
            </ol>
            <div class="cal-buttons">
                <a class="cal-btn" href="<?= e($e['link']) ?>" rel="noopener">
                    <strong><?= $tg ? 'Bei Telegram beitreten' : 'Der Community beitreten' ?></strong><span><?= $tg ? 'öffnet Telegram' : 'öffnet WhatsApp' ?></span>
                </a>
            </div>
            <div class="wa-qr" aria-hidden="true"><?= $e['qr'] ?></div>
        </div>
        <?php endforeach ?>

        <div class="cal-note">
            <strong>Gut zu wissen:</strong> Hier schreiben nur wir – du bekommst Infos, aber keine Nachrichtenflut.
            <?php foreach ($einladungen as $e): ?>
            <?php if ($e['dienst'] === 'telegram'): ?>
            Bei Telegram sehen andere deine Telefonnummer standardmäßig nicht; Austreten jederzeit über <em>Verlassen</em>.
            <?php else: ?>
            Bei WhatsApp sehen deine Telefonnummer nur die Administratoren der Community; Austreten jederzeit in WhatsApp (Community-Info → <em>Community verlassen</em>).
            <?php endif ?>
            <?php endforeach ?>
        </div>
    </div>
</section>
<style>
.wa-einladung { margin-bottom: 24px; }
.wa-einladung ol { padding-left: 1.2em; line-height: 1.6; }
.wa-qr { margin: 20px auto 0; width: 200px; background: #fff; padding: 8px; border-radius: 8px; }
.wa-qr svg { display: block; width: 100%; height: auto; }
@media (max-width: 640px) { .wa-qr { display: none; } }
</style>
