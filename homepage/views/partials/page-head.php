<?php defined('APP') or exit; ?>
<section class="page-head">
    <div class="wrap">
        <?php if (!empty($eyebrow)): ?><p class="eyebrow"><?= e($eyebrow) ?></p><?php endif ?>
        <h1><?= e($heading) ?></h1>
        <?php if (!empty($lead)): ?><p class="lead"><?= $lead ?></p><?php endif ?>
    </div>
</section>
