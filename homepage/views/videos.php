<?php defined('APP') or exit; ?>
<?= render('partials/page-head', ['eyebrow' => 'Medien', 'heading' => 'Videos']) ?>

<section class="section section-tight">
    <div class="wrap">
        <div class="video-grid">
            <?php foreach ($videos as $v): ?>
                <article>
                    <?= render('partials/youtube', ['v' => $v]) ?>
                    <h3><?= e($v['title']) ?></h3>
                    <?php if ($v['description']): ?><p class="muted"><?= nl2br(e($v['description'])) ?></p><?php endif ?>
                </article>
            <?php endforeach ?>
        </div>
    </div>
</section>
