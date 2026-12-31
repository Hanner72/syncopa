<?php defined('APP') or exit;
/* Video wird erst nach Klick von YouTube geladen (Datenschutz: vorher keine Verbindung zu Google). */ ?>
<div class="yt" data-id="<?= e($v['youtube_id']) ?>">
    <button type="button" class="yt-play" aria-label="Video abspielen: <?= e($v['title']) ?>">
        <span class="yt-icon"><svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true"><path d="M8 5v14l11-7z" fill="currentColor"/></svg></span>
        <span class="yt-title"><?= e($v['title']) ?></span>
        <span class="yt-note">Beim Abspielen werden Daten an YouTube übertragen.</span>
    </button>
</div>
