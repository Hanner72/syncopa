<?php defined('APP') or exit; ?>
<?= render('partials/page-head', [
    'eyebrow' => 'Offline',
    'heading' => 'Keine Internetverbindung',
    'lead' => 'Diese Seite ist auf deinem Gerät noch nicht gespeichert. Seiten, die du schon einmal geöffnet hast, funktionieren auch ohne Internet.',
]) ?>
<section class="section section-tight">
    <div class="wrap narrow">
        <p><a class="btn btn-accent" href="<?= url() ?>" onclick="location.reload(); return false;">Nochmal versuchen</a></p>
    </div>
</section>
