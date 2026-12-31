<?php defined('APP') or exit;
$nav = $nav ?? '';
[$nameOben, $nameGross] = Homepage::namensteile();
$vereinsname = Homepage::vereinsname();
// Menü: unter „Verein“ Chronik plus eigene Einträge aus den Einstellungen („Titel|Pfad“) und Seiten mit „im Menü“
$vereinMenue = [];
$mitMusikern = (bool)qv('SELECT COUNT(*) FROM hp_register') || Homepage::wert('hp_funktionen') !== '';
if ($mitMusikern) $vereinMenue[] = ['mitglieder', 'Mitglieder'];
if (qv('SELECT COUNT(*) FROM hp_chronik')) $vereinMenue[] = ['chronik', 'Chronik'];
foreach (q("SELECT slug, titel FROM hp_seiten WHERE im_menue = 1 AND veroeffentlicht = 1 ORDER BY sortierung, titel") as $s) {
    $vereinMenue[] = ['seite/' . $s['slug'], $s['titel']];
}
foreach (explode("\n", Homepage::wert('hp_menue_verein')) as $zeile) {
    [$text, $pfad] = array_map('trim', explode('|', $zeile, 2) + [1 => '']);
    if ($text !== '' && $pfad !== '' && !preg_match('#^(javascript|data|vbscript):#i', $pfad)) $vereinMenue[] = [$pfad, $text];
}
$medien = [];
if (qv('SELECT COUNT(*) FROM hp_videos')) $medien[] = ['videos', 'Videos'];
if (qv('SELECT COUNT(*) FROM hp_aufnahmen')) $medien[] = ['aufnahmen', 'Aufnahmen'];
$menu = ['home' => ['', 'Start'], 'termine' => ['termine', 'Termine']];
if (qv('SELECT COUNT(*) FROM hp_galerien WHERE veroeffentlicht = 1')) $menu['galerien'] = ['galerien', 'Bilder'];
if ($medien) $menu['medien'] = [null, 'Medien', $medien];
if ($vereinMenue) $menu['verein'] = [null, 'Verein', $vereinMenue];
$menuUrl = fn($pfad) => preg_match('#^https?://#i', $pfad) ? $pfad : url($pfad);
$address = Homepage::adresse();
$partnerLogo = Homepage::wert('hp_partner_logo');
?><!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title ? e($title) . ' · ' : '' ?><?= e($vereinsname) ?></title>
    <meta name="description" content="<?= e($description ?? $vereinsname . (Homepage::wert('hp_leitspruch') !== '' ? ' – ' . Homepage::wert('hp_leitspruch') : '')) ?>">
    <link rel="icon" href="<?= site_logo() ?>">
    <!-- Installierbare App -->
    <link rel="manifest" href="<?= url('manifest.webmanifest') ?>">
    <meta name="theme-color" content="<?= e(Homepage::farben()['haupt-600']) ?>">
    <link rel="apple-touch-icon" href="<?= url('app-icon/apple-180.png', ['v' => substr(md5(site_logo()), 0, 8)]) ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?= e(Homepage::kurzname()) ?>">
    <meta name="sw" content="<?= e(url('sw.js', ['app' => syncopa_path()])) ?>">
    <meta name="sw-scope" content="<?= base_path() ?>/">
    <link rel="stylesheet" href="<?= asset('assets/homepage/css/site.css') ?>">
    <style><?= schriften_css() ?><?= Homepage::cssVariablen() ?></style>
    <link rel="alternate" type="text/calendar" title="Termine" href="<?= url('termine.ics') ?>">
</head>
<body>
<a class="skip" href="#inhalt">Zum Inhalt springen</a>

<header class="site-header">
    <div class="wrap header-inner">
        <a class="brand" href="<?= url() ?>">
            <img src="<?= site_logo() ?>" alt="" width="56" height="56">
            <span><?php if ($nameOben !== ''): ?><small><?= e($nameOben) ?></small><?php endif ?><?= e($nameGross) ?></span>
        </a>
        <button class="nav-toggle" aria-expanded="false" aria-controls="hauptmenue" aria-label="Menü öffnen">
            <span></span><span></span><span></span>
        </button>
        <nav id="hauptmenue" class="main-nav" aria-label="Hauptmenü">
            <ul>
                <?php foreach ($menu as $key => $item): ?>
                    <?php if (isset($item[2])): ?>
                        <li class="has-sub <?= $nav === $key ? 'active' : '' ?>">
                            <button type="button" aria-expanded="false"><?= e($item[1]) ?>
                                <svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M1 3l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>
                            </button>
                            <ul>
                                <?php foreach ($item[2] as [$path, $label]): ?>
                                    <li><a href="<?= e($menuUrl($path)) ?>"><?= e($label) ?></a></li>
                                <?php endforeach ?>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="<?= $nav === $key ? 'active' : '' ?>"><a href="<?= url($item[0]) ?>"><?= e($item[1]) ?></a></li>
                    <?php endif ?>
                <?php endforeach ?>
            </ul>
        </nav>
    </div>
</header>

<main id="inhalt">
    <?= $content ?>
</main>

<footer class="site-footer">
    <div class="wrap footer-grid">
        <div>
            <div class="brand brand-footer">
                <img src="<?= site_logo() ?>" alt="" width="56" height="56">
                <span><?php if ($nameOben !== ''): ?><small><?= e($nameOben) ?></small><?php endif ?><?= e($nameGross) ?></span>
            </div>
            <p class="muted"><?= e(Homepage::wert('hp_leitspruch')) ?></p>
        </div>
        <div>
            <h3>Kontakt</h3>
            <p><?= nl2br(e($address)) ?></p>
            <?php if ($mail = Homepage::email()): ?><p><a href="mailto:<?= e($mail) ?>"><?= e($mail) ?></a></p><?php endif ?>
            <?php if ($phone = Homepage::wert('hp_telefon')): ?><p><?= e($phone) ?></p><?php endif ?>
        </div>
        <div>
            <h3>Seiten</h3>
            <ul class="footer-links">
                <li><a href="<?= url('termine') ?>">Termine</a></li>
                <?php if (isset($menu['galerien'])): ?><li><a href="<?= url('galerien') ?>">Bildergalerien</a></li><?php endif ?>
                <?php if ($mitMusikern): ?><li><a href="<?= url('mitglieder') ?>">Mitglieder</a></li><?php endif ?>
                <?php if (qv('SELECT COUNT(*) FROM hp_chronik')): ?><li><a href="<?= url('chronik') ?>">Chronik</a></li><?php endif ?>
            </ul>
        </div>
        <div>
            <h3>Mehr</h3>
            <ul class="footer-links">
                <li><a href="<?= url('kalender') ?>">Kalender abonnieren</a></li>
                <?php if (WhatsApp::homepageEinladungen()): ?><li><a href="<?= url('whatsapp') ?>">Infos per <?= e(WhatsApp::homepageEinladungName()) ?></a></li><?php endif ?>
                <li data-hide-in-app><a href="<?= url('app') ?>">Als App installieren</a></li>
                <?php if (($fb = Homepage::wert('hp_facebook')) && preg_match('#^https://#i', $fb)): ?><li><a href="<?= e($fb) ?>" rel="noopener">Facebook</a></li><?php endif ?>
                <?php if (($ig = Homepage::wert('hp_instagram')) && preg_match('#^https://#i', $ig)): ?><li><a href="<?= e($ig) ?>" rel="noopener">Instagram</a></li><?php endif ?>
                <li><a href="<?= url('seite/impressum') ?>">Impressum &amp; Datenschutz</a></li>
                <li><a href="<?= e(app_url()) ?>">Verwaltung</a></li>
            </ul>
        </div>
    </div>
    <div class="wrap footer-bottom">
        <span>© <?= date('Y') ?> <?= e($vereinsname) ?></span>
        <?php if ($partnerLogo && Homepage::datei($partnerLogo)): ?>
            <img src="<?= upload_url($partnerLogo) ?>" alt="<?= e(Homepage::wert('hp_partner_name')) ?>" height="56">
        <?php endif ?>
    </div>
</footer>

<script src="<?= asset('assets/homepage/js/site.js') ?>" defer></script>
</body>
</html>
