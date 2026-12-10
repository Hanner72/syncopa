<?php defined('APP') or exit; ?>
<?= render('partials/page-head', [
    'eyebrow' => $year ? 'Archiv' : 'Kalender',
    'heading' => $year ? "Termine $year" : 'Termine',
    'lead' => 'Auftritte, Konzerte und Feste. <a href="' . url('kalender') . '">Termine am Handy oder PC abonnieren</a>',
]) ?>

<section class="section section-tight">
    <div class="wrap">
        <nav class="chips" aria-label="Jahr wählen">
            <a class="chip <?= !$year ? 'active' : '' ?>" href="<?= url('termine') ?>">Kommende</a>
            <?php foreach ($years as $y): ?>
                <a class="chip <?= $year == $y ? 'active' : '' ?>" href="<?= url('termine', ['jahr' => $y]) ?>"><?= e($y) ?></a>
            <?php endforeach ?>
        </nav>

        <?php if (!$grouped): ?>
            <p class="empty">Keine Termine gefunden.</p>
        <?php endif ?>

        <?php foreach ($grouped as $month => $events): ?>
            <h2 class="month-title"><?= e($month) ?></h2>
            <ul class="event-list">
                <?php foreach ($events as $ev):
                    $past = strtotime($ev['starts_at']) < strtotime('today'); ?>
                    <li class="<?= $past ? 'past' : '' ?>">
                        <a href="<?= url('termin/' . $ev['slug']) ?>">
                            <div class="date-badge small">
                                <span class="d"><?= de_date($ev['starts_at'], 'day') ?></span>
                                <span class="m"><?= de_date($ev['starts_at'], 'month') ?></span>
                            </div>
                            <div class="event-list-main">
                                <h3><?= e($ev['title']) ?></h3>
                                <p class="muted small">
                                    <?= de_date($ev['starts_at'], 'weekday') ?><?= ($t = event_time($ev)) ? ' · ' . e($t) : '' ?>
                                    <?= $ev['location'] ? ' · ' . e($ev['location']) : '' ?>
                                </p>
                            </div>
                            <?php if ($ev['abgesagt']): ?><span class="tag tag-internal">Abgesagt</span><?php endif ?>
                            <?php if ($ev['category']): ?><span class="tag"><?= e($ev['category']) ?></span><?php endif ?>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endforeach ?>
    </div>
</section>
