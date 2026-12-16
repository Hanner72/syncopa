<?php defined('APP') or exit; ?>
<?= render('partials/page-head', ['eyebrow' => 'Bilder', 'heading' => 'Bildergalerien', 'lead' => rtrim(Homepage::wert('hp_galerien_text'), '. ') . ($firstYear ? ' – zurück bis ' . $firstYear . '.' : '.')]) ?>

<section class="section section-tight">
    <div class="wrap">
        <nav class="chips" aria-label="Jahr wählen">
            <a class="chip <?= !$year ? 'active' : '' ?>" href="<?= url('galerien') ?>">Alle</a>
            <?php foreach ($years as $y): ?>
                <a class="chip <?= $year == $y ? 'active' : '' ?>" href="<?= url('galerien', ['jahr' => $y]) ?>"><?= e($y) ?></a>
            <?php endforeach ?>
        </nav>
        <?php foreach ($grouped as $y => $list): ?>
            <h2 class="year-title"><span><?= e($y) ?></span></h2>
            <div class="gallery-cards">
                <?php foreach ($list as $g): ?>
                    <?= render('partials/gallery-card', ['g' => $g]) ?>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
    </div>
</section>
