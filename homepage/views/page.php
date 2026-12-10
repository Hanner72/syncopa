<?php defined('APP') or exit; ?>
<?= render('partials/page-head', ['heading' => $page['title']]) ?>

<section class="section section-tight">
    <div class="wrap narrow">
        <?php if ($page['image']): ?>
            <img class="page-img" src="<?= upload_url($page['image']) ?>" alt="">
        <?php endif ?>
        <div class="prose"><?= html_out($page['body']) ?></div>
    </div>
</section>
