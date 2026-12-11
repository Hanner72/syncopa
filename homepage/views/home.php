<?php defined('APP') or exit; ?>

<section class="hero">
    <?php if ($hero && $hero['cover_big']): ?>
        <img class="hero-bg" src="<?= upload_url($hero['cover_big']) ?>" alt=""<?= focus_style($hero['cover_fx'], $hero['cover_fy']) ?>>
    <?php endif ?>
    <div class="hero-shade"></div>
    <div class="wrap hero-content">
        <?php [$nameOben, $nameGross] = Homepage::namensteile(); ?>
        <?php if (($unterzeile = Homepage::unterzeile()) !== ''): ?><p class="eyebrow"><?= e($unterzeile) ?></p><?php endif ?>
        <h1><?php if ($nameOben !== ''): ?><?= e($nameOben) ?><br><?php endif ?><em><?= e($nameGross) ?></em></h1>
        <p class="hero-lead"><?= e(Homepage::wert('hp_leitspruch')) ?></p>
        <div class="hero-actions">
            <a class="btn btn-accent" href="<?= url('termine') ?>">Nächste Termine</a>
            <a class="btn btn-ghost" href="<?= url('galerien') ?>">Bildergalerien</a>
        </div>
    </div>
    <?php if ($hero): ?>
        <a class="hero-credit" href="<?= url('galerie/' . $hero['slug']) ?>">Foto: <?= e($hero['title']) ?> <?= e($hero['year']) ?> →</a>
    <?php endif ?>
</section>

<section class="section">
    <div class="wrap">
        <div class="section-head">
            <div>
                <p class="eyebrow">Kalender</p>
                <h2>Nächste Termine</h2>
            </div>
            <a class="link-arrow" href="<?= url('termine') ?>">Alle Termine</a>
        </div>
        <?php if ($events): ?>
            <div class="event-cards">
                <?php foreach ($events as $ev): ?>
                    <a class="event-card" href="<?= url('termin/' . $ev['slug']) ?>">
                        <div class="date-badge">
                            <span class="d<?= event_last_day($ev) ? ' lang' : '' ?>"><?= e(event_badge_day($ev)) ?></span>
                            <span class="m<?= str_contains(event_badge_month($ev), '–') ? ' lang' : '' ?>"><?= e(event_badge_month($ev)) ?></span>
                        </div>
                        <div>
                            <h3><?= e($ev['title']) ?><?php if ($ev['abgesagt']): ?> <span class="tag tag-internal">Abgesagt</span><?php endif ?></h3>
                            <p class="muted"><?= e(event_weekday($ev)) ?><?= ($t = event_time($ev)) ? ' · ' . e($t) : '' ?></p>
                            <?php if ($ev['location']): ?><p class="muted small"><?= e($ev['location']) ?></p><?php endif ?>
                        </div>
                    </a>
                <?php endforeach ?>
            </div>
        <?php else: ?>
            <p class="muted">Derzeit sind keine Termine eingetragen.</p>
        <?php endif ?>
    </div>
</section>

<?php if ($welcome): ?>
<section class="section section-tint">
    <div class="wrap welcome">
        <?php if ($welcome['image']): ?>
            <figure class="welcome-img">
                <img src="<?= upload_url($welcome['image']) ?>" alt="Gruppenfoto <?= e(Homepage::vereinsname()) ?>" loading="lazy">
            </figure>
        <?php endif ?>
        <div class="welcome-text">
            <p class="eyebrow">Über uns</p>
            <h2><?= e($welcome['title']) ?></h2>
            <div class="prose"><?= html_out($welcome['body']) ?></div>
            <div class="stats">
                <?php if ($stats['founded']): ?><div><strong><?= date('Y') - $stats['founded'] ?></strong><span>Jahre Blasmusik</span></div><?php endif ?>
                <div><strong><?= (int) $stats['members'] ?></strong><span>Musikerinnen &amp; Musiker</span></div>
                <div><strong><?= (int) $stats['galleries'] ?></strong><span>Bildergalerien</span></div>
            </div>
            <?php if (qv('SELECT COUNT(*) FROM hp_register') || Homepage::wert('hp_funktionen') !== ''): ?><a class="link-arrow" href="<?= url('mitglieder') ?>">Unsere Mitglieder</a><?php endif ?>
        </div>
    </div>
</section>
<?php endif ?>

<?php if ($galleries): ?>
<section class="section">
    <div class="wrap">
        <div class="section-head">
            <div>
                <p class="eyebrow">Bilder</p>
                <h2>Neueste Galerien</h2>
            </div>
            <a class="link-arrow" href="<?= url('galerien') ?>">Alle Galerien</a>
        </div>
        <div class="gallery-cards three">
            <?php foreach ($galleries as $g): ?>
                <?= render('partials/gallery-card', ['g' => $g]) ?>
            <?php endforeach ?>
        </div>
    </div>
</section>
<?php endif ?>

<?php $radio = array_filter(array_map(fn($l) => array_map('trim', explode('|', $l, 2) + [1 => '']), explode("\n", Homepage::wert('hp_radio'))), fn($r) => $r[1] !== '');
      $aufnahmen = (int)qv('SELECT COUNT(*) FROM hp_aufnahmen'); ?>
<?php if ($video || $radio || $aufnahmen): ?>
<section class="section section-dark">
    <div class="wrap media-split">
        <?php if ($video): ?>
            <div>
                <p class="eyebrow">Video</p>
                <h2><?= e($video['title']) ?></h2>
                <?= render('partials/youtube', ['v' => $video]) ?>
                <a class="link-arrow light" href="<?= url('videos') ?>">Alle Videos</a>
            </div>
        <?php endif ?>
        <?php if ($radio || $aufnahmen): ?>
        <div>
            <p class="eyebrow">Zum Hören</p>
            <?php if ($radio): ?>
            <h2>Blasmusik-Radio</h2>
            <p class="muted-light">Rund um die Uhr Blasmusik im Livestream.</p>
            <div class="radio-list">
                <?php foreach ($radio as [$name, $src]): ?>
                    <details class="radio">
                        <summary><span class="radio-dot"></span><?= e($name) ?><span class="radio-hint">Player öffnen</span></summary>
                        <iframe data-src="<?= e($src) ?>" title="<?= e($name) ?>" loading="lazy"></iframe>
                    </details>
                <?php endforeach ?>
            </div>
            <?php else: ?>
            <h2>Aufnahmen</h2>
            <?php endif ?>
            <?php if ($aufnahmen): ?><a class="link-arrow light" href="<?= url('aufnahmen') ?>">Eigene Aufnahmen anhören</a><?php endif ?>
        </div>
        <?php endif ?>
    </div>
</section>
<?php endif ?>
