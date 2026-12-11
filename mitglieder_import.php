<?php
// mitglieder_import.php – Mitglieder aus einer Tabelle (CSV/Excel-Text) übernehmen: hochladen → Vorschau → übernehmen
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
Session::requirePermission('mitglieder', 'schreiben');

$arten = Mitgliedsart::alle();
$fehler = null;
$vorschau = null;
$optionen = [
    'reihenfolge'  => 'nachname_vorname',
    'standard_ort' => '',
    'standard_art' => (string)(array_key_first(array_filter($arten, fn($a) => !$a['gast'])) ?? ''),
    'art_ab'       => date('Y') . '-01-01',
    'nummern'      => 'neu',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';
    if ($aktion === 'pruefen') {
        $optionen = [
            'reihenfolge'  => ($_POST['reihenfolge'] ?? '') === 'vorname_nachname' ? 'vorname_nachname' : 'nachname_vorname',
            'standard_ort' => mb_substr(trim((string)($_POST['standard_ort'] ?? '')), 0, 100),
            'standard_art' => isset($arten[(int)($_POST['standard_art'] ?? 0)]) ? (string)(int)$_POST['standard_art'] : '',
            'art_ab'       => MitgliederImport::datum((string)($_POST['art_ab'] ?? '')) ?? date('Y-m-d'),
            'nummern'      => ($_POST['nummern'] ?? '') === 'datei' ? 'datei' : 'neu',
        ];
        try {
            if (!empty($_FILES['datei']['tmp_name']) && $_FILES['datei']['error'] === UPLOAD_ERR_OK) {
                if ($_FILES['datei']['size'] > 5 * 1024 * 1024) throw new RuntimeException('Die Datei ist zu groß (höchstens 5 MB).');
                if (preg_match('/\.xlsx?$/i', $_FILES['datei']['name'] ?? '')) {
                    throw new RuntimeException('Excel-Dateien bitte in Excel als „CSV UTF-8 (Trennzeichen-getrennt)“ speichern – oder die Zellen kopieren und unten einfügen.');
                }
                $inhalt = file_get_contents($_FILES['datei']['tmp_name']);
            } else {
                $inhalt = (string)($_POST['text'] ?? '');
            }
            $gelesen = MitgliederImport::lesen($inhalt);
            $vorschau = MitgliederImport::vorschau($gelesen, $optionen);
            $_SESSION['mitglieder_import'] = ['vorschau' => $vorschau, 'optionen' => $optionen,
                                              'spalten' => array_values($gelesen['spalten']), 'unbekannt' => $gelesen['unbekannt']];
        } catch (RuntimeException $e) {
            $fehler = $e->getMessage();
        }
    } elseif ($aktion === 'uebernehmen') {
        $gemerkt = $_SESSION['mitglieder_import'] ?? null;
        if (!$gemerkt) {
            Session::setFlashMessage('danger', 'Die Vorschau ist abgelaufen – bitte die Datei noch einmal prüfen.');
            header('Location: mitglieder_import.php');
            exit;
        }
        try {
            $e = MitgliederImport::importieren($gemerkt['vorschau'], (array)($_POST['auswahl'] ?? []));
            unset($_SESSION['mitglieder_import']);
            $text = $e['neu'] . ' Mitglieder angelegt';
            if ($e['nummern']) $text .= ' (' . reset($e['nummern']) . ' bis ' . end($e['nummern']) . ')';
            $text .= ', ' . $e['ergaenzt'] . ' vorhandene ergänzt, ' . $e['uebersprungen'] . ' übersprungen.';
            Session::setFlashMessage('success', $text);
            header('Location: mitglieder.php');
            exit;
        } catch (\Throwable $ex) {
            $fehler = 'Übernehmen fehlgeschlagen, es wurde nichts geändert: ' . $ex->getMessage();
            $vorschau = $gemerkt['vorschau'];
            $optionen = $gemerkt['optionen'];
        }
    } elseif ($aktion === 'verwerfen') {
        unset($_SESSION['mitglieder_import']);
        header('Location: mitglieder_import.php');
        exit;
    }
}
if ($fehler) Session::setFlashMessage('danger', $fehler);

$anzahl = ['neu' => 0, 'vorhanden' => 0, 'fehler' => 0];
foreach ($vorschau ?? [] as $z) $anzahl[$z['aktion']]++;
$artName = fn($code) => $code ? ($arten[$code]['name'] ?? (string)$code) : 'keine (ausgetreten)';

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <h1 class="h2 mb-0"><i class="bi bi-upload"></i> Mitglieder importieren</h1>
    <a href="mitglieder.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Zurück</a>
</div>

<?php if ($vorschau === null): ?>
<form method="POST" enctype="multipart/form-data" class="row g-3">
    <input type="hidden" name="aktion" value="pruefen">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">1. Tabelle</h5></div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="datei" class="form-label">CSV-Datei</label>
                    <input type="file" class="form-control" id="datei" name="datei" accept=".csv,.txt,text/csv,text/plain">
                    <div class="form-text">z. B. der <a href="mitglieder_export.php">Mitglieder-Export</a> einer anderen Syncopa-Installation, oder aus Excel „Speichern unter → CSV UTF-8“.</div>
                </div>
                <div class="mb-2">
                    <label for="text" class="form-label">… oder Zellen aus Excel einfügen</label>
                    <textarea class="form-control font-monospace" id="text" name="text" rows="10" placeholder="Name&#9;Ortsteil&#9;Ort&#10;Muster Max&#9;Siedlung&#9;"></textarea>
                </div>
                <div class="form-text">
                    Die <strong>erste Zeile</strong> muss Überschriften enthalten. Erkannt werden:
                    <?php echo htmlspecialchars(implode(', ', MitgliederImport::NAMEN)); ?>.
                    Nötig ist „Nachname“ und „Vorname“ oder eine Spalte „Name“. Andere Spalten werden ignoriert.
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">2. Einstellungen</h5></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Spalte „Name“ enthält</label>
                    <select class="form-select" name="reihenfolge">
                        <option value="nachname_vorname">Nachname Vorname</option>
                        <option value="vorname_nachname">Vorname Nachname</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="standard_ort" class="form-label">Ort, wenn leer</label>
                    <input type="text" class="form-control" id="standard_ort" name="standard_ort" placeholder="z. B. Palfau">
                </div>
                <div class="mb-3">
                    <label for="standard_art" class="form-label">Mitgliedsart, wenn keine Spalte „Mitgliedsart“</label>
                    <select class="form-select" id="standard_art" name="standard_art">
                        <?php foreach ($arten as $code => $a): ?>
                        <option value="<?php echo (int)$code; ?>" <?php echo (string)$code === $optionen['standard_art'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($a['name']); ?></option>
                        <?php endforeach; ?>
                        <option value="">keine (ausgetreten)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="art_ab" class="form-label">Mitgliedsart gilt ab (wenn kein Eintritt angegeben)</label>
                    <input type="date" class="form-control" id="art_ab" name="art_ab" value="<?php echo htmlspecialchars($optionen['art_ab']); ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">Mitgliedsnummern</label>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="nummern" id="nummernNeu" value="neu" checked>
                        <label class="form-check-label" for="nummernNeu">neu vergeben – fortlaufend aus dem Nummernkreis dieser Installation (nächste: <?php echo htmlspecialchars((new Nummernkreis())->naechsteNummer('mitglieder')); ?>)</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="nummern" id="nummernDatei" value="datei">
                        <label class="form-check-label" for="nummernDatei">aus der Datei übernehmen (Spalte „Mitgliedsnummer“) – ist eine Nummer schon vergeben oder fehlt sie, wird eine neue vergeben</label>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Prüfen</button>
                <div class="form-text mt-2">Noch wird nichts gespeichert – zuerst kommt eine Vorschau.</div>
            </div>
        </div>
    </div>
</form>

<?php else: $gemerkt = $_SESSION['mitglieder_import'] ?? []; ?>
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap gap-3 align-items-center">
        <span class="badge bg-success fs-6"><?php echo $anzahl['neu']; ?> neu</span>
        <span class="badge bg-info text-dark fs-6"><?php echo $anzahl['vorhanden']; ?> schon vorhanden</span>
        <?php if ($anzahl['fehler']): ?><span class="badge bg-danger fs-6"><?php echo $anzahl['fehler']; ?> mit Fehler</span><?php endif; ?>
        <span class="badge bg-light text-dark border fs-6"><i class="bi bi-123"></i> <?php echo ($gemerkt['optionen']['nummern'] ?? 'neu') === 'datei' ? 'Nummern aus der Datei (wenn frei)' : 'Nummern neu vergeben'; ?></span>
        <span class="text-muted small">
            Erkannte Spalten: <?php echo htmlspecialchars(implode(', ', array_map(fn($f) => MitgliederImport::NAMEN[$f], $gemerkt['spalten'] ?? []))); ?>
            <?php if (!empty($gemerkt['unbekannt'])): ?> · ignoriert: <?php echo htmlspecialchars(implode(', ', $gemerkt['unbekannt'])); ?><?php endif; ?>
        </span>
    </div>
</div>

<form method="POST" id="importForm">
    <input type="hidden" name="aktion" value="uebernehmen">
    <div class="alert alert-info alert-permanent small">
        <strong>Neu</strong> angehakt: wird angelegt, die Mitgliedsnummer läuft weiter (oder aus der Datei, wenn frei).
        <strong>Vorhanden</strong> angehakt: es werden nur <em>leere</em> Felder ergänzt (z. B. Ortsteil) und – falls die Person keine laufende Mitgliedsart hat – die Mitgliedsart gesetzt. Nicht angehakt: wird übersprungen.
    </div>
    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-waehle="neu">Alle neuen</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-waehle="vorhanden">Alle vorhandenen</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-waehle="keine">Keine</button>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle" id="importTabelle">
                    <thead>
                        <tr>
                            <th></th><th>Zeile</th><th>Was passiert</th><th>Nachname</th><th>Vorname</th><th>Titel</th>
                            <th>Straße</th><th>Ortsteil</th><th>Ort</th><th>Mitgliedsart</th><th>ab</th><th>Hinweise</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($vorschau as $z): $d = $z['daten']; ?>
                        <tr data-aktion="<?php echo $z['aktion']; ?>">
                            <td>
                                <?php if ($z['aktion'] !== 'fehler'): ?>
                                <input type="checkbox" class="form-check-input" name="auswahl[]" value="<?php echo (int)$z['zeile']; ?>" <?php echo $z['aktion'] === 'neu' ? 'checked' : ''; ?>>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted"><?php echo (int)$z['zeile']; ?></td>
                            <td>
                                <?php if ($z['aktion'] === 'neu'): ?>
                                <span class="badge bg-success">neu</span> <small class="text-muted"><?php echo $d['mitgliedsnummer'] !== '' ? htmlspecialchars($d['mitgliedsnummer']) : 'neue Nr.'; ?></small>
                                <?php elseif ($z['aktion'] === 'vorhanden'): ?>
                                <a href="mitglied_detail.php?id=<?php echo (int)$z['vorhanden']['id']; ?>" target="_blank" class="badge bg-info text-dark text-decoration-none">vorhanden <?php echo htmlspecialchars((string)$z['vorhanden']['nummer']); ?></a>
                                <?php else: ?>
                                <span class="badge bg-danger">Fehler</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($d['nachname']); ?></td>
                            <td><?php echo htmlspecialchars($d['vorname']); ?></td>
                            <td><?php echo htmlspecialchars($d['titel']); ?></td>
                            <td><?php echo htmlspecialchars($d['strasse']); ?></td>
                            <td><?php echo htmlspecialchars($d['ortsteil']); ?></td>
                            <td><?php echo htmlspecialchars(trim($d['plz'] . ' ' . $d['ort'])); ?></td>
                            <td><?php echo htmlspecialchars($artName($z['art_code'])); ?></td>
                            <td><?php echo $z['art_code'] ? date('d.m.Y', strtotime($z['art_ab'])) : ''; ?></td>
                            <td class="small"><?php echo htmlspecialchars(implode('; ', $z['hinweise'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="d-flex justify-content-between mt-3 page-actions-sticky">
        <button type="submit" form="verwerfenForm" class="btn btn-secondary"><i class="bi bi-x"></i> Verwerfen</button>
        <button type="submit" class="btn btn-primary" id="uebernehmenKnopf"><i class="bi bi-check2"></i> <span>Übernehmen</span></button>
    </div>
</form>
<form method="POST" id="verwerfenForm"><input type="hidden" name="aktion" value="verwerfen"></form>

<script>
(function () {
    const boxen = () => document.querySelectorAll('#importTabelle input[name="auswahl[]"]');
    const zaehlen = () => {
        const n = [...boxen()].filter(b => b.checked).length;
        document.querySelector('#uebernehmenKnopf span').textContent = n + ' übernehmen';
        document.getElementById('uebernehmenKnopf').disabled = n === 0;
    };
    document.querySelectorAll('[data-waehle]').forEach(k => k.addEventListener('click', () => {
        const w = k.dataset.waehle;
        boxen().forEach(b => {
            const aktion = b.closest('tr').dataset.aktion;
            if (w === 'keine') b.checked = false; else if (aktion === w) b.checked = true;
        });
        zaehlen();
    }));
    document.getElementById('importTabelle').addEventListener('change', zaehlen);
    zaehlen();
})();
</script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
