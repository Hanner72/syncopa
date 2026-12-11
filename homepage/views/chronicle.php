<?php defined('APP') or exit; ?>
<?= render('partials/page-head', ['eyebrow' => 'Geschichte', 'heading' => 'Chronik', 'lead' => Homepage::wert('hp_chronik_text')]) ?>

<section class="section section-tight">
    <div class="wrap">
        <ol class="timeline">
            <?php foreach ($entries as $c): ?>
                <li>
                    <div class="tl-year"><?= e($c['year']) ?></div>
                    <div class="tl-body">
                        <?php if ($c['image']): ?>
                            <a class="tl-img" href="<?= upload_url($c['image']) ?>" data-lightbox-single>
                                <img src="<?= upload_url($c['image']) ?>" alt="Chronik <?= e($c['year']) ?>" loading="lazy">
                            </a>
                        <?php endif ?>
                        <div class="prose"><?= html_out($c['body']) ?></div>
                    </div>
                </li>
            <?php endforeach ?>
        </ol>
    </div>
</section>
