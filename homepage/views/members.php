<?php defined('APP') or exit; ?>
<?= render('partials/page-head', ['eyebrow' => 'Verein', 'heading' => 'Mitglieder']) ?>

<section class="section section-tight">
    <div class="wrap">
        <?php if ($board): ?>
        <h2 class="year-title"><span>Vorstand</span></h2>
        <div class="board">
            <?php foreach ($board as $m): ?>
                <div class="person">
                    <?php if ($foto = member_photo($m)): ?>
                        <img src="<?= $foto ?>" alt="<?= e(member_name($m)) ?>" loading="lazy">
                    <?php else: ?>
                        <div class="avatar"><?= e(initials($m)) ?></div>
                    <?php endif ?>
                    <strong><?= e(member_name($m)) ?></strong>
                    <?php foreach ($m['funktionen'] as $fn): ?><span><?= e($fn) ?></span><?php endforeach ?>
                </div>
            <?php endforeach ?>
        </div>
        <?php endif ?>

        <h2 class="year-title"><span>Musikantinnen &amp; Musikanten</span></h2>
        <?php if ($ansicht === 'einzeln'): ?>
            <?php foreach ($registers as $r):
                if (!$r['mitglieder']) continue; ?>
                <h3 class="month-title"><?= e($r['name']) ?></h3>
                <div class="board">
                    <?php foreach ($r['mitglieder'] as $m): ?>
                        <div class="person">
                            <?php if ($foto = member_photo($m)): ?>
                                <img src="<?= $foto ?>" alt="<?= e(member_name($m)) ?>" loading="lazy">
                            <?php else: ?>
                                <div class="avatar"><?= e(initials($m)) ?></div>
                            <?php endif ?>
                            <strong><?= e(member_name($m)) ?></strong>
                        </div>
                    <?php endforeach ?>
                </div>
            <?php endforeach ?>
        <?php else: ?>
        <div class="registers">
            <?php foreach ($registers as $r):
                if (!$r['mitglieder']) continue;
                $bild = !empty($r['bild']) && Homepage::datei($r['bild']) ? upload_url($r['bild']) : ''; ?>
                <article class="register <?= $bild ? 'has-img' : '' ?>">
                    <?php if ($bild): ?>
                        <a href="<?= $bild ?>" data-lightbox-single><img src="<?= $bild ?>" alt="Register <?= e($r['name']) ?>" loading="lazy"></a>
                    <?php endif ?>
                    <div class="register-body">
                        <h3><?= e($r['name']) ?></h3>
                        <ul>
                            <?php foreach ($r['mitglieder'] as $m): ?>
                                <li><?= e(member_name($m)) ?></li>
                            <?php endforeach ?>
                        </ul>
                    </div>
                </article>
            <?php endforeach ?>
        </div>
        <?php endif ?>
    </div>
</section>
