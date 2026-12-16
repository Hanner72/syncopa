<?php defined('APP') or exit; ?>
<?= render('partials/page-head', ['eyebrow' => 'Medien', 'heading' => 'Aufnahmen', 'lead' => 'Zum Reinhören – Mitschnitte unserer Konzerte.']) ?>

<section class="section section-tight">
    <div class="wrap narrow">
        <?php foreach ($grouped as $album => $tracks): ?>
            <div class="album">
                <h2><?= e($album) ?></h2>
                <ol class="tracks" data-player>
                    <?php foreach ($tracks as $i => $t): ?>
                        <li>
                            <button type="button" class="track" data-src="<?= upload_url($t['file']) ?>">
                                <span class="track-no"><?= $i + 1 ?></span>
                                <span class="track-title"><?= e($t['title']) ?></span>
                                <span class="track-icon" aria-hidden="true"></span>
                            </button>
                        </li>
                    <?php endforeach ?>
                </ol>
            </div>
        <?php endforeach ?>
        <audio class="audio-bar" controls preload="none"></audio>
    </div>
</section>
