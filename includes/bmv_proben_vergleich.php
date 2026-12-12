<?php
// includes/bmv_proben_vergleich.php
// Reiter „Proben & Ausrückungen“ in bmv_daten.php: Vergleich BMV ↔ Syncopa, nur Anzeige.
// Erwartet: $probenVergleich (BmvProben::vergleich), $probenJahre, $probenJahr
$h          = fn($s) => htmlspecialchars((string)$s);
$tag        = fn(?string $d) => $d ? date('d.m.Y', strtotime($d)) : '–';
$paare      = $probenVergleich['paare'];
$abweichend = count(array_filter($paare, [BmvProben::class, 'hatAbweichung']));
$luecken    = count(array_filter($paare, fn($p) => !BmvProben::hatAbweichung($p) && BmvProben::hatLuecken($p)));
$fehlt      = count(array_filter($probenVergleich['nur_syncopa'], fn($t) => $t['grund'] === 'fehlt'));
$statusText = fn(?string $s) => $s === null || $s === '' ? 'nicht eingetragen' : (BmvProben::STATUS[$s] ?? $s);
$akm        = function (array $b) use ($h, $tag): string {
    return $b['akm_gemeldet']
        ? '<span class="badge bg-secondary" data-bs-toggle="tooltip" title="Vom BMV an die AKM gemeldet"><i class="bi bi-lock-fill"></i> ' . $h($tag($b['akm_gemeldet'])) . '</span>'
        : '<span class="text-muted">–</span>';
};
$gruende = [
    'fehlt'      => ['fehlt im BMV', 'warning text-dark'],
    'kommt_noch' => ['Termin kommt noch', 'light text-dark border'],
    'abgesagt'   => ['abgesagt', 'secondary'],
    'ohne_haken' => ['wird nicht übertragen', 'light text-dark border'],
];
?>
<div class="alert alert-permanent alert-secondary small">
    <i class="bi bi-info-circle"></i>
    <strong>Nur ein Vergleich.</strong> Übertragen und geholt wird automatisch bei den <a href="ausrueckungen.php">Ausrückungen</a>, wenn der Abgleich in den Einstellungen eingeschaltet ist.
    Zugeordnet wird nach Datum, Art, Bezeichnung und Beginn. Teilnehmer werden verglichen, sobald in Syncopa Meldungen eingetragen sind:
    Zusage = anwesend, Absage mit Grund oder keine Antwort = entschuldigt, Absage ohne Grund = unentschuldigt.
</div>

<div class="btn-group flex-wrap mb-3" role="group" aria-label="Jahr">
    <?php foreach ($probenJahre as $j): ?>
    <a class="btn btn-sm btn-<?php echo $j === $probenJahr ? 'primary' : 'outline-primary'; ?>" href="bmv_daten.php?bereich=proben&amp;jahr=<?php echo (int)$j; ?>"><?php echo (int)$j; ?></a>
    <?php endforeach; ?>
</div>

<?php if (Session::getFormationId() !== null): ?>
<div class="alert alert-permanent alert-warning small"><i class="bi bi-funnel"></i> Es ist eine Formation ausgewählt. Termine anderer Formationen scheinen deshalb als „Nur im BMV“ auf.</div>
<?php endif; ?>

<div class="row mb-3">
    <?php foreach ([
        ['Stimmt überein', 'success', count($paare) - $abweichend - $luecken],
        ['Angaben fehlen in Syncopa', 'secondary', $luecken],
        ['Mit Abweichung', 'warning', $abweichend],
        ['Nur im BMV', 'info', count($probenVergleich['nur_bmv'])],
        ['Fehlt im BMV', 'danger', $fehlt],
    ] as [$titel, $farbe, $zahl]): ?>
    <div class="col-6 col-md mb-2">
        <div class="card stat-card border-<?php echo $farbe; ?>"><div class="card-body"><div>
            <h6><?php echo $titel; ?></h6><h2><?php echo (int)$zahl; ?></h2>
        </div></div></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card mb-3">
    <div class="card-header"><h5 class="mb-0">In beiden vorhanden <span class="text-muted">(<?php echo count($paare); ?>)</span></h5></div>
    <?php if (!$paare): ?>
    <div class="card-body text-muted">Für <?php echo (int)$probenJahr; ?> wurde kein Termin gefunden, der in beiden vorkommt.</div>
    <?php else: ?>
    <div class="card-body p-0"><div class="table-responsive">
    <table class="table table-sm align-top mb-0">
        <thead><tr><th class="ps-3">Datum</th><th>Termin in Syncopa</th><th>Abweichungen</th><th>Anwesend</th><th>Stücke</th><th class="pe-3">AKM-Meldung</th></tr></thead>
        <tbody>
        <?php foreach ($paare as $p): $b = $p['bmv']; $t = $p['termin']; $tn = $p['teilnehmer']; $st = $p['stuecke']; ?>
        <tr>
            <td class="ps-3 text-nowrap"><?php echo $h($tag($b['datum'])); ?></td>
            <td>
                <a href="ausrueckung_detail.php?id=<?php echo (int)$t['id']; ?>"><?php echo $h($t['titel']); ?></a>
                <div class="text-muted small"><?php echo $h($t['typ']); ?> · BMV: <?php echo $h($b['art_text']); ?></div>
            </td>
            <td class="small">
                <?php if (!BmvProben::hatAbweichung($p) && !BmvProben::hatLuecken($p)): ?>
                <span class="text-success"><i class="bi bi-check-lg"></i> keine</span>
                <?php endif; ?>
                <?php foreach ($p['unterschiede'] as $u): if ($u['leer']) continue; ?>
                <div><strong><?php echo $h($u['feld']); ?>:</strong> BMV „<?php echo $h($u['bmv']); ?>“, Syncopa „<?php echo $h($u['syncopa']); ?>“</div>
                <?php endforeach; ?>
                <?php if ($tn['abweichend']): ?>
                <details><summary><strong>Teilnehmer:</strong> <?php echo count($tn['abweichend']); ?> abweichend</summary>
                    <ul class="mb-1 ps-3"><?php foreach ($tn['abweichend'] as $a): ?><li><?php echo $h($a['name']); ?>: BMV <?php echo $h($statusText($a['bmv'])); ?>, Syncopa <?php echo $h($statusText($a['syncopa'])); ?></li><?php endforeach; ?></ul>
                </details>
                <?php endif; ?>
                <?php foreach (['nur_bmv' => $st['leer'] ? 'Stücke im BMV, in Syncopa keine eingetragen' : 'Stücke nur im BMV', 'nur_syncopa' => 'Stücke nur in Syncopa'] as $k => $text): if (!$st[$k]) continue; ?>
                <details><summary><strong><?php echo $text; ?>:</strong> <?php echo count($st[$k]); ?></summary>
                    <ul class="mb-1 ps-3"><?php foreach ($st[$k] as $s): ?><li><?php echo $h($s['titel']); ?><?php if ($s['komponist']): ?> <span class="text-muted">(<?php echo $h($s['komponist']); ?>)</span><?php endif; ?></li><?php endforeach; ?></ul>
                </details>
                <?php endforeach; ?>
                <?php $leer = array_map(fn($u) => $u['feld'] . ' (BMV: ' . $u['bmv'] . ')', array_filter($p['unterschiede'], fn($u) => $u['leer'])); ?>
                <?php if ($leer): ?>
                <div class="text-muted">In Syncopa nicht eingetragen: <?php echo $h(implode(', ', $leer)); ?></div>
                <?php endif; ?>
                <?php if ($tn['ohne_bmv']): ?>
                <div class="text-muted">Ohne BMV-Nummer: <?php echo $h(implode(', ', $tn['ohne_bmv'])); ?></div>
                <?php endif; ?>
            </td>
            <td class="small text-nowrap">BMV <?php echo $b['teilnehmer'] ? (int)$tn['anwesend_bmv'] : '–'; ?><br>Syncopa <?php echo $tn['gemeldet'] ? (int)$tn['anwesend_syncopa'] : '–'; ?><?php if ($tn['offen']): ?> <span class="text-muted">(<?php echo (int)$tn['offen']; ?> ohne Antwort)</span><?php endif; ?></td>
            <td class="small text-nowrap">BMV <?php echo count($b['stuecke']); ?><br>Syncopa <?php echo (int)$st['gleich'] + count($st['nur_syncopa']); ?></td>
            <td class="pe-3"><?php echo $akm($b); ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div></div>
    <?php endif; ?>
</div>

<div class="card mb-3">
    <div class="card-header"><h5 class="mb-0">Nur im BMV <span class="text-muted">(<?php echo count($probenVergleich['nur_bmv']); ?>)</span></h5></div>
    <?php if (!$probenVergleich['nur_bmv']): ?>
    <div class="card-body text-muted">Alle BMV-Einträge für <?php echo (int)$probenJahr; ?> gibt es auch in Syncopa.</div>
    <?php else: ?>
    <div class="card-body p-0"><div class="table-responsive" style="max-height:520px">
    <table class="table table-sm align-middle mb-0">
        <thead class="sticky-top"><tr><th class="ps-3">Datum</th><th>Zeit</th><th>Bezeichnung</th><th>Art</th><th>Ort</th><th class="text-end">Anwesend</th><th class="text-end">Stücke</th><th class="pe-3">AKM-Meldung</th></tr></thead>
        <tbody>
        <?php foreach ($probenVergleich['nur_bmv'] as $b): ?>
        <tr>
            <td class="ps-3 text-nowrap"><?php echo $h($tag($b['datum'])); ?></td>
            <td class="text-nowrap small"><?php echo $h(implode(' – ', array_filter([$b['von'], $b['bis']]))); ?></td>
            <td><?php echo $h($b['titel']); ?><?php if ($b['abgesagt']): ?> <span class="badge bg-secondary">abgesagt</span><?php endif; ?></td>
            <td class="small"><?php echo $h($b['art_text'] ?: (BmvProben::ARTEN[$b['art']] ?? $b['art'])); ?></td>
            <td class="small"><?php echo $h(implode(', ', array_filter([$b['lokal'], $b['ort']]))); ?></td>
            <td class="text-end"><?php echo $b['teilnehmer'] ? count(array_filter($b['teilnehmer'], fn($x) => in_array($x['status'], ['A', 'V'], true))) : '–'; ?></td>
            <td class="text-end"><?php echo count($b['stuecke']) ?: '–'; ?></td>
            <td class="pe-3"><?php echo $akm($b); ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div></div>
    <?php endif; ?>
</div>

<div class="card mb-3">
    <div class="card-header"><h5 class="mb-0">Nur in Syncopa <span class="text-muted">(<?php echo count($probenVergleich['nur_syncopa']); ?>)</span></h5></div>
    <?php if (!$probenVergleich['nur_syncopa']): ?>
    <div class="card-body text-muted">Alle Termine aus Syncopa für <?php echo (int)$probenJahr; ?> stehen auch im BMV.</div>
    <?php else: ?>
    <div class="card-body p-0"><div class="table-responsive" style="max-height:520px">
    <table class="table table-sm align-middle mb-0">
        <thead class="sticky-top"><tr><th class="ps-3">Datum</th><th>Titel</th><th>Typ</th><th>Ort</th><th class="pe-3">Stand</th></tr></thead>
        <tbody>
        <?php foreach ($probenVergleich['nur_syncopa'] as $t): [$text, $farbe] = $gruende[$t['grund']]; ?>
        <tr>
            <td class="ps-3 text-nowrap"><?php echo $h(TerminZeitraum::datum($t['start_datum'], $t['ende_datum'], $t['ganztaegig'])); ?></td>
            <td><a href="ausrueckung_detail.php?id=<?php echo (int)$t['id']; ?>"><?php echo $h($t['titel']); ?></a></td>
            <td class="small"><?php echo $h($t['typ']); ?></td>
            <td class="small"><?php echo $h($t['ort']); ?></td>
            <td class="pe-3"><span class="badge bg-<?php echo $farbe; ?>"><?php echo $text; ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div></div>
    <?php endif; ?>
</div>

<?php if ($probenVergleich['ohne_datum']): ?>
<p class="text-muted small">Im BMV gibt es <?php echo (int)$probenVergleich['ohne_datum']; ?> Einträge ohne Datum. Sie werden hier nicht verglichen.</p>
<?php endif; ?>
