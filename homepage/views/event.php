<?php defined('APP') or exit;
$past = strtotime($ev['ends_at'] ?: $ev['starts_at']) < strtotime('today');
$time = event_time($ev);
$hasInfo = trim(strip_tags($ev['description'])) !== '';
$icon = fn($path) => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
?>
<?= render('partials/page-head', ['eyebrow' => $ev['category'] ?: 'Termin', 'heading' => $ev['title']]) ?>

<section class="section section-tight">
    <div class="wrap narrow">
        <article class="ev">
            <?php if ($ev['abgesagt']): ?>
                <p class="ev-internal">Dieser Termin ist abgesagt.</p>
            <?php endif ?>
            <?php if ($past): ?>
                <p class="ev-past">Dieser Termin liegt in der Vergangenheit.</p>
            <?php endif ?>

            <header class="ev-when">
                <div class="date-badge large">
                    <span class="d"><?= de_date($ev['starts_at'], 'day') ?></span>
                    <span class="m"><?= de_date($ev['starts_at'], 'month') ?></span>
                </div>
                <div>
                    <p class="ev-weekday"><?= de_date($ev['starts_at'], 'weekday') ?></p>
                    <p class="ev-date"><?= de_date($ev['starts_at'], 'j') ?>. <?= de_date($ev['starts_at'], 'monthyear') ?></p>
                    <?php if ($time): ?><p class="ev-time"><?= e($time) ?></p><?php endif ?>
                </div>
            </header>

            <?php if ($ev['meeting_point'] || $ev['location']): ?>
                <dl class="ev-facts">
                    <?php if ($ev['meeting_point']): ?>
                        <div>
                            <dt><?= $icon('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>') ?>Treffpunkt</dt>
                            <dd><?= e($ev['meeting_point']) ?></dd>
                        </div>
                    <?php endif ?>
                    <?php if ($ev['location']): ?>
                        <div>
                            <dt><?= $icon('<path d="M12 21s-7-6.2-7-11.5A7 7 0 0119 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>') ?>Ort</dt>
                            <dd><?= e($ev['location']) ?></dd>
                        </div>
                    <?php endif ?>
                </dl>
            <?php endif ?>

            <?php if ($hasInfo): ?>
                <div class="ev-info">
                    <h2>Informationen</h2>
                    <div class="prose"><?= html_out($ev['description']) ?></div>
                </div>
            <?php endif ?>
        </article>

        <nav class="ev-actions">
            <a class="link-arrow back" href="<?= url('termine') ?>">Alle Termine</a>
            <a class="link-arrow" href="<?= url('kalender') ?>">Termine im Handy-Kalender abonnieren</a>
        </nav>
    </div>
</section>
