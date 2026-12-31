<?php defined('APP') or exit; ?>
<?= render('partials/page-head', [
    'eyebrow' => $year ? 'Archiv' : 'Kalender',
    'heading' => $year ? "Termine $year" : 'Termine',
    'lead' => 'Auftritte, Konzerte und Feste. <a href="' . url('kalender') . '">Termine am Handy oder PC abonnieren</a>'
        . (WhatsApp::homepageEinladungen() ? ' · <a href="' . url('whatsapp') . '">Nichts verpassen: Infos per ' . e(WhatsApp::homepageEinladungName()) . '</a>' : ''),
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
                    $past = event_past($ev); ?>
                    <li class="<?= $past ? 'past' : '' ?>">
                        <a href="<?= url('termin/' . $ev['slug']) ?>">
                            <div class="date-badge small">
                                <span class="d<?= event_last_day($ev) ? ' lang' : '' ?>"><?= e(event_badge_day($ev)) ?></span>
                                <span class="m<?= str_contains(event_badge_month($ev), '–') ? ' lang' : '' ?>"><?= e(event_badge_month($ev)) ?></span>
                            </div>
                            <div class="event-list-main">
                                <h3><?= e($ev['title']) ?></h3>
                                <p class="muted small">
                                    <?= e(event_weekday($ev)) ?><?= ($t = event_time($ev)) ? ' · ' . e($t) : '' ?>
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
