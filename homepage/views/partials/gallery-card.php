<?php defined('APP') or exit; ?>
<a class="gallery-card" href="<?= url('galerie/' . $g['slug']) ?>">
    <div class="gallery-card-img">
        <?php if ($g['cover']): ?>
            <img src="<?= upload_url($g['cover']) ?>" alt="" loading="lazy"<?= focus_style($g['cover_fx'] ?? null, $g['cover_fy'] ?? null) ?>>
        <?php endif ?>
        <span class="count"><?= (int) $g['image_count'] ?> Fotos</span>
    </div>
    <div class="gallery-card-body">
        <span class="muted small"><?= $g['event_date'] ? de_date($g['event_date'], 'short') : e($g['year']) ?></span>
        <h3><?= e($g['title']) ?></h3>
    </div>
</a>
