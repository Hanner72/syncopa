<?php defined('APP') or exit; ?>
<?= render('partials/page-head', [
    'eyebrow' => ($g['event_date'] ? de_date($g['event_date']) : $g['year']) . ' · ' . count($images) . ' Fotos',
    'heading' => $g['title'],
]) ?>

<section class="section section-tight">
    <div class="wrap">
        <?php if (trim(strip_tags($g['description']))): ?>
            <div class="prose narrow"><?= html_out($g['description']) ?></div>
        <?php endif ?>

        <div class="photo-grid" data-lightbox>
            <?php foreach ($images as $i => $img): ?>
                <a href="<?= upload_url($img['file']) ?>" data-caption="<?= e($img['caption']) ?>"
                   style="--ar: <?= $img['width'] && $img['height'] ? round($img['width'] / $img['height'], 3) : 1.5 ?>">
                    <img src="<?= upload_url($img['thumb']) ?>" alt="<?= e($img['caption'] ?: $g['title'] . ' – Foto ' . ($i + 1)) ?>" loading="lazy">
                </a>
            <?php endforeach ?>
        </div>

        <nav class="pager-nav">
            <?php if ($prev): ?><a class="link-arrow back" href="<?= url('galerie/' . $prev['slug']) ?>"><?= e($prev['title']) ?></a><?php else: ?><span></span><?php endif ?>
            <a href="<?= url('galerien') ?>">Alle Galerien</a>
            <?php if ($next): ?><a class="link-arrow" href="<?= url('galerie/' . $next['slug']) ?>"><?= e($next['title']) ?></a><?php else: ?><span></span><?php endif ?>
        </nav>
    </div>
</section>
