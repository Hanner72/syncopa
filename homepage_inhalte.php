<?php
// homepage_inhalte.php – Homepage: Seiten, Chronik, Videos, Aufnahmen verwalten (Liste + Formular)
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('homepage', 'lesen');
$darfSchreiben = Session::checkPermission('homepage', 'schreiben');
$darfLoeschen = Session::checkPermission('homepage', 'loeschen');

$bereiche = HomepageInhalte::bereiche();
$bereich = 'seiten';
foreach (array_keys($bereiche) as $k) if (($_GET['bereich'] ?? '') === $k) $bereich = $k; // nur bekannte Bereiche
$b = $bereiche[$bereich];
$tabelle = $b['tabelle']; // feste Liste – nie aus der Anfrage
$db = Database::getInstance();
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$neu = isset($_GET['neu']);
$liste = 'homepage_inhalte.php?bereich=' . $bereich;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $aktion = $_POST['aktion'] ?? 'speichern';
        if ($aktion === 'loeschen') {
            if (!$darfLoeschen) throw new RuntimeException('Keine Berechtigung zum Löschen.');
            $alt = $db->fetchOne("SELECT * FROM `$tabelle` WHERE id = ?", [(int)$_POST['id']]);
            if (!$alt) throw new RuntimeException('Eintrag nicht gefunden.');
            if (isset($b['fest'][$alt['slug'] ?? ''])) throw new RuntimeException('Diese Seite wird gebraucht und kann nicht gelöscht werden.');
            $db->execute("DELETE FROM `$tabelle` WHERE id = ?", [(int)$alt['id']]);
            foreach ($b['felder'] as $spalte => [$typ]) {
                if (in_array($typ, ['bild', 'mp3'], true)) HomepageInhalte::dateiLoeschen($alt[$spalte] ?? null);
            }
            Session::setFlashMessage('success', $b['einzahl'] . ' gelöscht.');
            header('Location: ' . $liste);
            exit;
        }
        if (!$darfSchreiben) throw new RuntimeException('Keine Berechtigung zum Ändern.');
        $alt = $id ? $db->fetchOne("SELECT * FROM `$tabelle` WHERE id = ?", [$id]) : null;
        if ($id && !$alt) throw new RuntimeException('Eintrag nicht gefunden.');
        $werte = [];
        $neueDateien = [];
        foreach ($b['felder'] as $spalte => [$typ, $name, $opt]) {
            $v = $_POST[$spalte] ?? null;
            switch ($typ) {
                case 'haken':
                    $werte[$spalte] = !empty($v) ? 1 : 0;
                    break;
                case 'zahl':
                    $werte[$spalte] = (int)($v ?? ($opt['standard'] ?? 0));
                    break;
                case 'html':
                    $werte[$spalte] = HomepageHtml::sauber((string)$v);
                    break;
                case 'youtube':
                    $yt = HomepageInhalte::youtubeId((string)$v);
                    if (!$yt) throw new RuntimeException('Das ist kein gültiger YouTube-Link.');
                    $werte[$spalte] = $yt;
                    break;
                case 'slug':
                    $text = trim((string)$v) !== '' ? (string)$v : (string)($_POST['titel'] ?? '');
                    if ($alt && isset($b['fest'][$alt['slug']])) $werte[$spalte] = $alt['slug']; // feste Seiten behalten ihre Adresse
                    else $werte[$spalte] = HomepageInhalte::eindeutigerSlug($tabelle, $text, $id);
                    break;
                case 'bild':
                case 'mp3':
                    $werte[$spalte] = $alt[$spalte] ?? null;
                    if (!empty($_POST[$spalte . '_entfernen'])) $werte[$spalte] = null;
                    $f = $_FILES[$spalte] ?? null;
                    if ($f && $f['error'] === UPLOAD_ERR_OK) {
                        $neuePfad = $typ === 'bild'
                            ? HomepageInhalte::einzelbildSpeichern($f['tmp_name'], $opt['ordner'], $f['name'])
                            : HomepageInhalte::mp3Speichern($f['tmp_name'], $f['name']);
                        $neueDateien[] = $neuePfad;
                        $werte[$spalte] = $neuePfad;
                    } elseif ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
                        throw new RuntimeException("$name: Hochladen fehlgeschlagen (zu groß?).");
                    }
                    if (!empty($opt['pflicht']) && !$werte[$spalte]) throw new RuntimeException("Bitte $name angeben.");
                    break;
                default: // text, textarea
                    $werte[$spalte] = trim((string)$v);
                    if (!empty($opt['pflicht']) && $werte[$spalte] === '') throw new RuntimeException("Bitte $name angeben.");
            }
        }
        if ($tabelle === 'hp_seiten') $werte['aktualisiert_am'] = date('Y-m-d H:i:s');
        if ($tabelle === 'hp_videos' && !$alt) $werte['erstellt_am'] = date('Y-m-d H:i:s');
        // Spaltennamen nur aus der festen Felderliste (nie aus der Anfrage), Werte in derselben Reihenfolge
        $spalten = array_keys($b['felder']);
        if ($tabelle === 'hp_seiten') $spalten[] = 'aktualisiert_am';
        if ($tabelle === 'hp_videos' && !$alt) $spalten[] = 'erstellt_am';
        $werteListe = array_map(fn($s) => $werte[$s] ?? null, $spalten);
        if ($alt) {
            $db->execute("UPDATE `$tabelle` SET " . implode(', ', array_map(fn($s) => "`$s` = ?", $spalten)) . " WHERE id = ?", [...$werteListe, $id]);
            // Ersetzte Dateien aufräumen
            foreach ($b['felder'] as $spalte => [$typ]) {
                if (in_array($typ, ['bild', 'mp3'], true) && ($alt[$spalte] ?? null) && $alt[$spalte] !== $werte[$spalte]) HomepageInhalte::dateiLoeschen($alt[$spalte]);
            }
        } else {
            $db->execute("INSERT INTO `$tabelle` (" . implode(', ', array_map(fn($s) => "`$s`", $spalten)) . ") VALUES (" . implode(', ', array_fill(0, count($spalten), '?')) . ")", $werteListe);
        }
        Session::setFlashMessage('success', $b['einzahl'] . ' gespeichert.');
        header('Location: ' . $liste);
        exit;
    } catch (RuntimeException $e) {
        foreach ($neueDateien ?? [] as $p) HomepageInhalte::dateiLoeschen($p);
        Session::setFlashMessage('danger', $e->getMessage());
        header('Location: ' . $liste . ($id ? '&id=' . $id : '&neu=1'));
        exit;
    }
}

$eintrag = $id ? $db->fetchOne("SELECT * FROM `$tabelle` WHERE id = ?", [$id]) : null;
$zeigeFormular = $neu || $eintrag;
$eintraege = $zeigeFormular ? [] : $db->fetchAll("SELECT * FROM `$tabelle` ORDER BY " . $b['reihenfolge']);
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$homepageUrl = '../';

include 'includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h2 mb-0"><i class="bi <?php echo $b['icon']; ?>"></i> Homepage – <?php echo $h($b['titel']); ?></h1>
    <div class="d-flex gap-2">
        <?php if ($zeigeFormular): ?>
        <a href="<?php echo $liste; ?>" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Zurück</a>
        <?php elseif ($darfSchreiben): ?>
        <a href="<?php echo $liste; ?>&amp;neu=1" class="btn btn-primary"><i class="bi bi-plus-lg"></i> <?php echo $h($b['einzahl']); ?> hinzufügen</a>
        <?php endif; ?>
    </div>
</div>

<ul class="nav nav-tabs mb-3">
    <?php foreach ($bereiche as $k => $x): ?>
    <li class="nav-item"><a class="nav-link <?php echo $k === $bereich ? 'active' : ''; ?>" href="homepage_inhalte.php?bereich=<?php echo $k; ?>"><i class="bi <?php echo $x['icon']; ?>"></i> <?php echo $h($x['titel']); ?></a></li>
    <?php endforeach; ?>
    <li class="nav-item"><a class="nav-link" href="homepage_galerien.php"><i class="bi bi-images"></i> Galerien</a></li>
</ul>

<?php if ($zeigeFormular): ?>
<form method="POST" enctype="multipart/form-data">
    <fieldset <?php echo $darfSchreiben ? '' : 'disabled'; ?>>
    <div class="card"><div class="card-body">
        <?php if ($eintrag && isset($b['fest'][$eintrag['slug'] ?? ''])): ?>
        <div class="alert alert-info alert-permanent small"><?php echo $h($b['fest'][$eintrag['slug']]); ?></div>
        <?php endif; ?>
        <?php foreach ($b['felder'] as $spalte => [$typ, $name, $opt]):
            $wert = $eintrag[$spalte] ?? ($opt['standard'] ?? ''); ?>
        <div class="mb-3">
            <?php if ($typ === 'haken'): ?>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="<?php echo $spalte; ?>" id="f_<?php echo $spalte; ?>" value="1" <?php echo $wert ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="f_<?php echo $spalte; ?>"><?php echo $h($name); ?></label></div>
            <?php else: ?>
                <label class="form-label" for="f_<?php echo $spalte; ?>"><?php echo $h($name); ?><?php echo !empty($opt['pflicht']) ? ' *' : ''; ?></label>
                <?php if ($typ === 'html'): ?>
                    <div data-editor><textarea name="<?php echo $spalte; ?>" id="f_<?php echo $spalte; ?>" hidden><?php echo $h(HomepageHtml::ausgeben((string)$wert, 'uploads/')); ?></textarea></div>
                <?php elseif ($typ === 'textarea'): ?>
                    <textarea class="form-control" name="<?php echo $spalte; ?>" id="f_<?php echo $spalte; ?>" rows="3"><?php echo $h($wert); ?></textarea>
                <?php elseif ($typ === 'zahl'): ?>
                    <input type="number" class="form-control" style="max-width:160px" name="<?php echo $spalte; ?>" id="f_<?php echo $spalte; ?>" value="<?php echo (int)$wert; ?>">
                <?php elseif ($typ === 'bild' || $typ === 'mp3'): ?>
                    <?php if ($wert && Homepage::datei($wert)): ?>
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <?php if ($typ === 'bild'): ?><img src="uploads/<?php echo $h($wert); ?>" alt="" style="max-height:90px" class="rounded border">
                            <?php else: ?><audio controls preload="none" src="uploads/<?php echo $h($wert); ?>"></audio><?php endif; ?>
                            <?php if ($typ === 'bild'): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="<?php echo $spalte; ?>_entfernen" value="1" id="e_<?php echo $spalte; ?>">
                                <label class="form-check-label small" for="e_<?php echo $spalte; ?>">entfernen</label></div><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <input type="file" class="form-control" name="<?php echo $spalte; ?>" id="f_<?php echo $spalte; ?>" accept="<?php echo $typ === 'bild' ? 'image/jpeg,image/png,image/webp,image/gif' : '.mp3,audio/mpeg'; ?>">
                <?php elseif ($typ === 'youtube'): ?>
                    <input type="text" class="form-control" name="<?php echo $spalte; ?>" id="f_<?php echo $spalte; ?>" value="<?php echo $wert ? 'https://youtu.be/' . $h($wert) : ''; ?>">
                <?php else: ?>
                    <input type="text" class="form-control" name="<?php echo $spalte; ?>" id="f_<?php echo $spalte; ?>" value="<?php echo $h($wert); ?>"
                        <?php echo $typ === 'slug' && $eintrag && isset($b['fest'][$eintrag['slug']]) ? 'readonly' : ''; ?>>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($opt['hilfe'])): ?><div class="form-text"><?php echo $h($opt['hilfe']); ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div></div>
    <div class="d-flex justify-content-between mt-3 page-actions-sticky">
        <span>
        <?php if ($eintrag && $darfLoeschen && !isset($b['fest'][$eintrag['slug'] ?? ''])): ?>
            <button type="submit" form="loeschForm" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Löschen</button>
        <?php endif; ?>
        </span>
        <button class="btn btn-primary"><i class="bi bi-save"></i> Speichern</button>
    </div>
    </fieldset>
</form>
<?php if ($eintrag): ?>
<form method="POST" id="loeschForm" onsubmit="return confirm('<?php echo $h($b['einzahl']); ?> wirklich löschen?');">
    <input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="id" value="<?php echo (int)$eintrag['id']; ?>">
</form>
<?php endif; ?>
<style>.hp-editor-flaeche { min-height: 220px; overflow: auto; } .hp-editor-flaeche p { margin-bottom: .6em; }</style>
<script src="assets/js/homepage-editor.js?v=<?php echo filemtime(__DIR__ . '/assets/js/homepage-editor.js'); ?>"></script>

<?php else: ?>
<div class="card">
    <?php if (!$eintraege): ?>
    <div class="card-body text-muted">Noch keine Einträge.</div>
    <?php else: ?>
    <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><?php foreach ($b['liste'] as $n): ?><th><?php echo $h($n); ?></th><?php endforeach; ?><th></th></tr></thead>
        <tbody>
        <?php foreach ($eintraege as $e): ?>
            <tr>
                <?php foreach (array_keys($b['liste']) as $spalte): $v = $e[$spalte] ?? ''; ?>
                <td>
                    <?php if (in_array($spalte, ['im_menue', 'veroeffentlicht'], true)): ?>
                        <?php echo $v ? '<i class="bi bi-check-lg text-success"></i>' : '<span class="text-muted">–</span>'; ?>
                    <?php elseif ($spalte === 'inhalt'): ?>
                        <span class="small text-muted"><?php echo $h(mb_strimwidth(trim(html_entity_decode(strip_tags((string)$v), ENT_QUOTES, 'UTF-8')), 0, 110, '…')); ?></span>
                    <?php elseif ($spalte === 'youtube_id'): ?>
                        <a href="https://youtu.be/<?php echo $h($v); ?>" target="_blank" rel="noopener" class="small"><?php echo $h($v); ?></a>
                    <?php elseif ($spalte === 'slug'): ?>
                        <code class="small">seite/<?php echo $h($v); ?></code>
                        <?php if (isset($b['fest'][$v])): ?><span class="badge bg-light text-dark border">fest</span><?php endif; ?>
                    <?php else: ?>
                        <?php echo $h($v); ?>
                    <?php endif; ?>
                </td>
                <?php endforeach; ?>
                <td class="text-end text-nowrap">
                    <a href="<?php echo $liste; ?>&amp;id=<?php echo (int)$e['id']; ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
