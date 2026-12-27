<?php
require_once 'config.php';
require_once 'includes.php';

Session::requireLogin();
if (Session::getRole() !== 'admin') {
    Session::setFlashMessage('danger', 'Nur Administratoren haben Zugriff');
    header('Location: index.php');
    exit;
}

$db = Database::getInstance();

// Einstellungen laden
$einstellungen = $db->fetchAll("SELECT * FROM einstellungen");
$settings = [];
foreach ($einstellungen as $e) {
    $settings[$e['schluessel']] = $e['wert'];
}

// Spiele: alle Ergebnisse eines Spiels löschen (eigenes Formular, nicht mit den Einstellungen speichern)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'spiel_zuruecksetzen') {
    $spiel = (string)($_POST['spiel'] ?? '');
    if (isset(Spiele::SPIELE[$spiel])) {
        $n = (new Spiele())->zuruecksetzen($spiel);
        $titel = Spiele::SPIELE[$spiel]['titel'];
        Protokoll::ereignis('spiel_zuruecksetzen', 'Ranglisten von „' . $titel . '“ zurückgesetzt (' . $n . ' Runden gelöscht)');
        Session::setFlashMessage('success', 'Ranglisten von „' . $titel . '“ zurückgesetzt.');
    }
    header('Location: einstellungen.php');
    exit;
}

// Speichern
$bmvStandardUrl = 'https://datenservice.blasmusik.at';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bmvLand     = strtoupper(trim($_POST['bmv_land'] ?? ''));
    $bmvBezirk   = trim($_POST['bmv_bezirk'] ?? '');
    $bmvVerein   = trim($_POST['bmv_verein'] ?? '');
    $bmvEmail    = trim($_POST['bmv_email'] ?? '');
    $bmvUrl      = trim($_POST['bmv_api_url'] ?? '');
    $bmvPasswort = $_POST['bmv_passwort'] ?? '';

    $bmvFehler = null;
    if ($bmvLand !== '' && !preg_match('/^[A-Z]{2}$/', $bmvLand)) {
        $bmvFehler = 'BMV Land: bitte genau 2 Buchstaben eingeben (z.B. ST).';
    } elseif ($bmvBezirk !== '' && !preg_match('/^\d{1,2}$/', $bmvBezirk)) {
        $bmvFehler = 'BMV Bezirk: bitte eine 1- bis 2-stellige Zahl eingeben.';
    } elseif ($bmvVerein !== '' && !preg_match('/^\d{1,2}$/', $bmvVerein)) {
        $bmvFehler = 'BMV Verein: bitte eine 1- bis 2-stellige Zahl eingeben.';
    } elseif (($bmvLand !== '' || $bmvBezirk !== '' || $bmvVerein !== '') && ($bmvLand === '' || $bmvBezirk === '' || $bmvVerein === '')) {
        $bmvFehler = 'BMV Zugangsdaten: Land, Bezirk und Verein müssen vollständig ausgefüllt sein.';
    } elseif ($bmvEmail !== '' && !filter_var($bmvEmail, FILTER_VALIDATE_EMAIL)) {
        $bmvFehler = 'BMV E-Mail: die Adresse ist ungültig.';
    } elseif ($bmvUrl !== '' && !filter_var($bmvUrl, FILTER_VALIDATE_URL)) {
        $bmvFehler = 'BMV API-Link: die Adresse ist ungültig.';
    } elseif (trim($_POST['bmv_jahresbericht_email'] ?? '') !== '' && !filter_var(trim($_POST['bmv_jahresbericht_email']), FILTER_VALIDATE_EMAIL)) {
        $bmvFehler = 'Jahresbericht senden an: die Adresse ist ungültig.';
    }

    if ($bmvFehler) {
        $error = $bmvFehler;
        $settings['bmv_land']    = $bmvLand;
        $settings['bmv_bezirk']  = $bmvBezirk;
        $settings['bmv_verein']  = $bmvVerein;
        $settings['bmv_email']   = $bmvEmail;
        $settings['bmv_api_url'] = $bmvUrl;
    } else {
        $_POST['bmv_land']    = $bmvLand;
        $_POST['bmv_bezirk']  = $bmvBezirk !== '' ? str_pad($bmvBezirk, 2, '0', STR_PAD_LEFT) : '';
        $_POST['bmv_verein']  = $bmvVerein !== '' ? str_pad($bmvVerein, 2, '0', STR_PAD_LEFT) : '';
        $_POST['bmv_api_url'] = $bmvUrl !== '' ? rtrim($bmvUrl, '/') : $bmvStandardUrl;
        if ($bmvPasswort === '') {
            unset($_POST['bmv_passwort']); // leer = gespeichertes Passwort behalten
        } else {
            $_POST['bmv_passwort'] = Sicherheit::geheimVerschluesseln($bmvPasswort); // nie im Klartext speichern
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($error)) {
    try {
        // Normale Einstellungen
        foreach ($_POST as $key => $value) {
            if ($key !== 'submit') {
                $db->execute(
                    "INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = ?",
                    [$key, $value, $value]
                );
            }
        }

        // Checkboxen (die nicht in POST sind wenn nicht angeklickt)
        $bmvHolen = array_map(fn($modul) => 'bmv_holen_' . $modul, array_keys(BmvDaten::HOLEN_MODULE));
        $checkboxen = array_merge(['telemetry_enabled', 'bmv_aktiv', 'bmv_ausrueckungen_abgleich', 'registrierung_aktiv', 'passwort_vergessen_aktiv'], $bmvHolen, array_map([Spiele::class, 'schalter'], array_keys(Spiele::SPIELE)));
        foreach ($checkboxen as $checkbox) {
            $wert = isset($_POST[$checkbox]) ? '1' : '0';
            $db->execute(
                "INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = ?",
                [$checkbox, $wert, $wert]
            );
        }

        // Geänderte BMV-Zugangsdaten oder Schalter: alte Prüfung verwerfen, damit beim nächsten Laden neu geprüft wird
        $bmvZugang = ['bmv_api_url', 'bmv_email', 'bmv_land', 'bmv_bezirk', 'bmv_verein'];
        $zugangGeaendert = isset($_POST['bmv_passwort'])
            || (isset($_POST['bmv_aktiv']) ? '1' : '0') !== ($settings['bmv_aktiv'] ?? '0');
        foreach ($bmvZugang as $schluessel) {
            if (isset($_POST[$schluessel]) && (string)$_POST[$schluessel] !== (string)($settings[$schluessel] ?? '')) {
                $zugangGeaendert = true;
            }
        }
        foreach ($bmvHolen as $schluessel) {
            if ((isset($_POST[$schluessel]) ? '1' : '0') !== ($settings[$schluessel] ?? '1')) {
                $zugangGeaendert = true;
            }
        }
        if ($zugangGeaendert) {
            BmvDaten::pruefungVerwerfen();
        }

        Session::setFlashMessage('success', 'Einstellungen gespeichert');
        header('Location: einstellungen.php');
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// BMV: regelmäßig prüfen, ob es dort neue Daten gibt (nur lesend), für den Hinweis unten
$bmvApi = new BmvApi();
if (isset($_GET['bmv_pruefen']) && $bmvApi->istKonfiguriert()) {
    BmvDaten::pruefen($bmvApi);
    header('Location: einstellungen.php');
    exit;
}
$bmvPruefung = BmvDaten::pruefenFallsFaellig();
$bmvNeuigkeiten = BmvDaten::anzahlNeuigkeiten($bmvPruefung);

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2"><i class="bi bi-gear"></i> Einstellungen</h1>
</div>

<?php if ($bmvPruefung && isset($bmvPruefung['fehler'])): ?>
<div class="alert alert-permanent alert-secondary small py-2">
    <i class="bi bi-cloud-slash"></i>
    BMV konnte nicht geprüft werden: <?php echo htmlspecialchars($bmvPruefung['fehler']); ?>
    <a href="einstellungen.php?bmv_pruefen=1" class="ms-1">Erneut prüfen</a>
</div>
<?php elseif ($bmvNeuigkeiten > 0): ?>
<div class="alert alert-permanent alert-warning small py-2 d-flex flex-wrap align-items-center gap-2">
    <i class="bi bi-cloud-arrow-down"></i>
    <span>
        <strong>Neue Daten im BMV:</strong>
        <?php
        $teile = [];
        if (($bmvPruefung['verein'] ?? 0) > 0) $teile[] = '<a href="bmv_daten.php?bereich=verein">Vereinsdaten geändert</a>';
        $neu = (int)($bmvPruefung['mitglieder_neu'] ?? 0);
        $geaendert = (int)($bmvPruefung['mitglieder_geaendert'] ?? 0);
        if ($neu > 0) $teile[] = '<a href="bmv_daten.php?bereich=mitglieder">' . $neu . ($neu === 1 ? ' neues Mitglied' : ' neue Mitglieder') . '</a>';
        if ($geaendert > 0) $teile[] = '<a href="bmv_daten.php?bereich=mitglieder">' . $geaendert . ($geaendert === 1 ? ' geändertes Mitglied' : ' geänderte Mitglieder') . '</a>';
        $zusatz = (int)($bmvPruefung['zusatz'] ?? 0);
        if ($zusatz > 0) $teile[] = '<a href="bmv_daten.php?bereich=mitglieder">' . $zusatz . ' Änderungen bei Ehrungen, Funktionen u. a.</a>';
        $notenNeu = (int)($bmvPruefung['noten_neu'] ?? 0);
        if ($notenNeu > 0) $teile[] = '<a href="bmv_daten.php?bereich=noten">' . $notenNeu . ($notenNeu === 1 ? ' neues Stück' : ' neue Stücke') . ' im Notenarchiv</a>';
        echo implode(' · ', $teile);
        ?>
    </span>
    <span class="text-muted ms-auto">Geprüft <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime($bmvPruefung['zeitpunkt']))); ?></span>
</div>
<?php endif; ?>

<?php if (isset($error)): ?>
<div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<form method="POST">
    <!-- Allgemeine Einstellungen -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Allgemeine Einstellungen</h5>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                Änderungen hier werden nur in Syncopa gespeichert, nicht im BMV.
                Die Vereinsdaten aus dem BMV holst du unter <a href="bmv_daten.php?bereich=verein">BMV Daten holen</a>.
            </p>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="verein_name" class="form-label">Vereinsname</label>
                    <input type="text" class="form-control" id="verein_name" name="verein_name"
                           value="<?php echo htmlspecialchars($settings['verein_name'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="verein_kontaktperson" class="form-label">Kontaktperson</label>
                    <input type="text" class="form-control" id="verein_kontaktperson" name="verein_kontaktperson"
                           value="<?php echo htmlspecialchars($settings['verein_kontaktperson'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="verein_adresse" class="form-label">Straße</label>
                    <input type="text" class="form-control" id="verein_adresse" name="verein_adresse"
                           value="<?php echo htmlspecialchars($settings['verein_adresse'] ?? ''); ?>">
                </div>

                <div class="col-md-2 mb-3">
                    <label for="verein_plz" class="form-label">PLZ</label>
                    <input type="text" class="form-control" id="verein_plz" name="verein_plz"
                           value="<?php echo htmlspecialchars($settings['verein_plz'] ?? ''); ?>">
                </div>

                <div class="col-md-4 mb-3">
                    <label for="verein_ort" class="form-label">Ort</label>
                    <input type="text" class="form-control" id="verein_ort" name="verein_ort"
                           value="<?php echo htmlspecialchars($settings['verein_ort'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="verein_gemeinde" class="form-label">Gemeinde</label>
                    <input type="text" class="form-control" id="verein_gemeinde" name="verein_gemeinde"
                           value="<?php echo htmlspecialchars($settings['verein_gemeinde'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="verein_email" class="form-label">E-Mail</label>
                    <input type="email" class="form-control" id="verein_email" name="verein_email"
                           value="<?php echo htmlspecialchars($settings['verein_email'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="verein_telefon" class="form-label">Telefon</label>
                    <input type="text" class="form-control" id="verein_telefon" name="verein_telefon"
                           value="<?php echo htmlspecialchars($settings['verein_telefon'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="verein_website" class="form-label">Website</label>
                    <input type="text" class="form-control" id="verein_website" name="verein_website"
                           value="<?php echo htmlspecialchars($settings['verein_website'] ?? ''); ?>">
                </div>

                <div class="col-md-4 mb-3">
                    <label for="verein_zvr_nr" class="form-label">ZVR-Nummer</label>
                    <input type="text" class="form-control" id="verein_zvr_nr" name="verein_zvr_nr"
                           value="<?php echo htmlspecialchars($settings['verein_zvr_nr'] ?? ''); ?>">
                </div>

                <div class="col-md-4 mb-3">
                    <label for="verein_gruendungsjahr" class="form-label">Gründungsjahr</label>
                    <input type="text" class="form-control" id="verein_gruendungsjahr" name="verein_gruendungsjahr"
                           value="<?php echo htmlspecialchars($settings['verein_gruendungsjahr'] ?? ''); ?>">
                </div>

                <div class="col-md-4 mb-3">
                    <label for="verein_kontoname" class="form-label">Kontobezeichnung</label>
                    <input type="text" class="form-control" id="verein_kontoname" name="verein_kontoname"
                           value="<?php echo htmlspecialchars($settings['verein_kontoname'] ?? ''); ?>">
                </div>

                <div class="col-md-8 mb-3">
                    <label for="verein_iban" class="form-label">IBAN</label>
                    <input type="text" class="form-control" id="verein_iban" name="verein_iban"
                           value="<?php echo htmlspecialchars($settings['verein_iban'] ?? ''); ?>">
                </div>

                <div class="col-md-4 mb-3">
                    <label for="verein_bic" class="form-label">BIC</label>
                    <input type="text" class="form-control" id="verein_bic" name="verein_bic"
                           value="<?php echo htmlspecialchars($settings['verein_bic'] ?? ''); ?>">
                </div>
            </div>
        </div>
    </div>
    
    <!-- Mitgliedsbeiträge -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Mitgliedsbeiträge</h5>
        </div>
        <div class="card-body">
            <div class="alert alert-permanent alert-info small">
                <i class="bi bi-info-circle"></i>
                Welche Mitglieder Beitrag zahlen und wie viel, steht bei der Mitgliedsart unter
                <a href="stammdaten.php?tab=mitgliedsarten" class="alert-link">Stammdaten → Mitgliedsarten</a>.
                Unter <a href="beitraege_verwalten.php" class="alert-link">Beiträge verwalten</a> erzeugst du dann die Beiträge eines Jahres.
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="mitgliedsbeitrag_jahr" class="form-label">Standardbeitrag pro Jahr (€)</label>
                    <input type="number" class="form-control" id="mitgliedsbeitrag_jahr" name="mitgliedsbeitrag_jahr"
                           step="0.01" value="<?php echo htmlspecialchars($settings['mitgliedsbeitrag_jahr'] ?? '120.00'); ?>">
                    <small class="text-muted">Gilt für beitragspflichtige Mitgliedsarten ohne eigenen Beitrag</small>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="beitrag_faelligkeit_monat" class="form-label">Fälligkeit im Monat</label>
                    <select class="form-select" id="beitrag_faelligkeit_monat" name="beitrag_faelligkeit_monat">
                        <?php
                        $monate = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
                        $ausgewaehlt = $settings['beitrag_faelligkeit_monat'] ?? '1';
                        for ($i = 1; $i <= 12; $i++):
                        ?>
                        <option value="<?php echo $i; ?>" <?php echo $ausgewaehlt == $i ? 'selected' : ''; ?>>
                            <?php echo $monate[$i-1]; ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="col-12 mb-3">
                    <label for="beitrag_kassabuch" class="form-label">Bezahlte Beiträge ins Kassabuch</label>
                    <?php $beitragKassa = ($settings['beitrag_kassabuch'] ?? 'automatisch') === 'selbst' ? 'selbst' : 'automatisch'; ?>
                    <select class="form-select" id="beitrag_kassabuch" name="beitrag_kassabuch">
                        <option value="automatisch" <?php echo $beitragKassa === 'automatisch' ? 'selected' : ''; ?>>Automatisch – jeder als bezahlt markierte Beitrag wird sofort einzeln gebucht</option>
                        <option value="selbst" <?php echo $beitragKassa === 'selbst' ? 'selected' : ''; ?>>Selbst übernehmen – nur als bezahlt markieren, ins Kassabuch später gesammelt oder ausgewählt</option>
                    </select>
                    <small class="text-muted">Bei „Selbst übernehmen“ wählst du unter Beiträge verwalten die bezahlten Beiträge aus und buchst sie als eine Sammelbuchung (mit frei wählbarem Betrag) oder einzeln.</small>
                </div>
            </div>
        </div>
    </div>
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">E-Mail Einstellungen</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="email_smtp_host" class="form-label">SMTP Server</label>
                    <input type="text" class="form-control" id="email_smtp_host" name="email_smtp_host" 
                           value="<?php echo htmlspecialchars($settings['email_smtp_host'] ?? ''); ?>"
                           placeholder="smtp.gmail.com">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="email_smtp_port" class="form-label">SMTP Port</label>
                    <input type="number" class="form-control" id="email_smtp_port" name="email_smtp_port" 
                           value="<?php echo htmlspecialchars($settings['email_smtp_port'] ?? '587'); ?>">
                </div>
            </div>
            
            <div class="mb-3">
                <label for="email_from" class="form-label">Absender E-Mail</label>
                <input type="email" class="form-control" id="email_from" name="email_from" 
                       value="<?php echo htmlspecialchars($settings['email_from'] ?? ''); ?>"
                       placeholder="verein@beispiel.at">
            </div>
        </div>
    </div>
    
    <!-- Selbst registrieren -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Registrieren und Passwort vergessen</h5>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                Auf der Login-Seite erscheint „Registrieren“. Neue Benutzer geben Name, E-Mail und Passwort ein und bestätigen ihre Adresse
                über einen Link. Danach sehen sie nur das Dashboard, bis ein Administrator sie dort freischaltet.
                Mit „Passwort vergessen?“ legt jeder Benutzer mit E-Mail-Adresse über einen Link selbst ein neues Passwort fest.
            </p>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="registrierung_aktiv" name="registrierung_aktiv" value="1"
                       <?php echo ($settings['registrierung_aktiv'] ?? '0') === '1' ? 'checked' : ''; ?>>
                <label class="form-check-label fw-semibold" for="registrierung_aktiv">Registrieren mit E-Mail erlauben</label>
            </div>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="passwort_vergessen_aktiv" name="passwort_vergessen_aktiv" value="1"
                       <?php echo ($settings['passwort_vergessen_aktiv'] ?? '1') !== '0' ? 'checked' : ''; ?>>
                <label class="form-check-label fw-semibold" for="passwort_vergessen_aktiv">„Passwort vergessen?“ anbieten</label>
            </div>
            <div class="mb-2">
                <label for="benutzer_mail_konto" class="form-label">E-Mails versenden über</label>
                <select class="form-select" id="benutzer_mail_konto" name="benutzer_mail_konto">
                    <option value="">– kein Postfach –</option>
                    <?php foreach (MailKonto::funktionsPostfaecher() as $postfach): ?>
                    <option value="<?php echo (int)$postfach['id']; ?>" <?php echo (int)($settings['benutzer_mail_konto'] ?? 0) === (int)$postfach['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(($postfach['bezeichnung'] ?? '') . ' (' . $postfach['email'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Ein <a href="mail_konten.php">Funktions-Postfach</a> aus dem E-Mail-Programm.</div>
            </div>
            <?php if ((($settings['registrierung_aktiv'] ?? '0') === '1' || ($settings['passwort_vergessen_aktiv'] ?? '1') !== '0')
                      && ($fehltRegistrierung = KontoMail::fehlt())): ?>
            <div class="alert alert-permanent alert-warning small py-2 mb-0">
                <i class="bi bi-exclamation-triangle"></i> Registrieren und „Passwort vergessen?“ werden noch nicht angeboten. Es fehlt:
                <?php echo htmlspecialchars(implode('; ', $fehltRegistrierung)); ?>.
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Spiele -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Spiele</h5>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                Spiele für alle angemeldeten Benutzer, jedes mit eigener Rangliste für die Woche, das Jahr und ewig.
                Eingeschaltete Spiele stehen im Menü in der Gruppe „Spiele“.
            </p>
            <?php $spielRunden = (new Spiele())->anzahlRunden(); ?>
            <?php foreach (Spiele::SPIELE as $spielKey => $spielInfo):
                $schalter = Spiele::schalter($spielKey);
                $runden = $spielRunden[$spielKey] ?? 0; ?>
            <div class="mb-3">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="<?php echo $schalter; ?>" name="<?php echo $schalter; ?>" value="1"
                           <?php echo ($settings[$schalter] ?? '0') === '1' ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-semibold" for="<?php echo $schalter; ?>">
                        <i class="bi <?php echo htmlspecialchars($spielInfo['icon']); ?>"></i> <?php echo htmlspecialchars($spielInfo['titel']); ?>
                    </label>
                </div>
                <div class="small text-muted ms-5">
                    <?php echo htmlspecialchars($spielInfo['text']); ?>
                    <?php if ($runden > 0): ?>
                    <br><?php echo $runden; ?> gewertete <?php echo $runden === 1 ? 'Runde' : 'Runden'; ?> ·
                    <button type="submit" form="spiel-zuruecksetzen" name="spiel" value="<?php echo htmlspecialchars($spielKey); ?>"
                            class="btn btn-link btn-sm p-0 align-baseline text-danger"
                            onclick="return confirm('Alle Ergebnisse von „<?php echo htmlspecialchars($spielInfo['titel']); ?>“ löschen? Die Ranglisten beginnen dann von vorne.')">Ranglisten zurücksetzen</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Google Calendar -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Google Calendar Integration</h5>
        </div>
        <div class="card-body">
            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i>
                Um Google Calendar zu nutzen, benötigen Sie einen API-Schlüssel von der Google Cloud Console.
            </div>
            
            <div class="mb-3">
                <label for="google_calendar_api_key" class="form-label">API-Schlüssel</label>
                <input type="text" class="form-control" id="google_calendar_api_key" name="google_calendar_api_key" 
                       value="<?php echo htmlspecialchars($settings['google_calendar_api_key'] ?? ''); ?>">
            </div>
            
            <div class="mb-3">
                <label for="google_calendar_id" class="form-label">Kalender-ID</label>
                <input type="text" class="form-control" id="google_calendar_id" name="google_calendar_id" 
                       value="<?php echo htmlspecialchars($settings['google_calendar_id'] ?? ''); ?>"
                       placeholder="ihre-kalender-id@group.calendar.google.com">
            </div>
        </div>
    </div>
    
    <!-- BMV Zugangsdaten -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">BMV Zugangsdaten</h5>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                Zugangsdaten für den Datenservice des Blasmusikverbands. Syncopa holt damit Daten aus dem BMV.
                Geändert werden im BMV nur Proben und Ausrückungen, und nur wenn der automatische Abgleich eingeschaltet ist. Ohne Eingabe funktioniert Syncopa wie bisher.
            </p>

            <div class="p-3 border rounded mb-3">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="bmv_aktiv" name="bmv_aktiv" value="1"
                           <?php echo ($settings['bmv_aktiv'] ?? '0') === '1' ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-semibold" for="bmv_aktiv">BMV-Anbindung aktiv</label>
                </div>
                <div class="text-muted small mt-1">
                    Schaltet alle BMV-Funktionen auf einmal frei bzw. ab (Daten holen und Prüfung auf neue Daten).
                    Die Zugangsdaten bleiben dabei gespeichert.
                </div>
                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" id="bmv_ausrueckungen_abgleich" name="bmv_ausrueckungen_abgleich" value="1"
                           <?php echo ($settings['bmv_ausrueckungen_abgleich'] ?? '0') === '1' ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-semibold" for="bmv_ausrueckungen_abgleich">Ausrückungen automatisch mit dem BMV abgleichen</label>
                </div>
                <div class="text-muted small mt-1">
                    Jede gespeicherte Ausrückung wird samt Anwesenheit und Stücken an den BMV übertragen. Einmal am Tag und nach jeder Anmeldung
                    holt Syncopa die Einträge des laufenden Jahres und legt fehlende Ausrückungen an.
                    <strong>Nur in einer Installation einschalten</strong>, nicht zusätzlich auf einem Testserver: beide würden in denselben BMV-Verein schreiben.
                </div>
            </div>

            <div class="p-3 border rounded mb-3">
                <div class="fw-semibold">Daten aus dem BMV holen</div>
                <div class="text-muted small mb-2">
                    Ausschalten, wenn die Daten in Syncopa verwaltet werden. Dann überschreibt der BMV hier nichts mehr.
                </div>
                <?php foreach (BmvDaten::HOLEN_MODULE as $modul => $modulName): $schluessel = 'bmv_holen_' . $modul; ?>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="<?php echo $schluessel; ?>" name="<?php echo $schluessel; ?>" value="1"
                           <?php echo ($settings[$schluessel] ?? '1') !== '0' ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="<?php echo $schluessel; ?>"><?php echo htmlspecialchars($modulName); ?></label>
                </div>
                <?php endforeach; ?>
                <div class="text-muted small mt-2">
                    Wird das Holen später wieder eingeschaltet, überschreibt „Mitglieder übernehmen“ die Änderungen aus Syncopa mit dem BMV-Stand.
                </div>
            </div>

            <div class="row">
                <div class="col-md-12 mb-3">
                    <label for="bmv_api_url" class="form-label">API-Link</label>
                    <input type="url" class="form-control" id="bmv_api_url" name="bmv_api_url"
                           value="<?php echo htmlspecialchars(($settings['bmv_api_url'] ?? '') ?: $bmvStandardUrl); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="bmv_email" class="form-label">E-Mail</label>
                    <input type="email" class="form-control" id="bmv_email" name="bmv_email" autocomplete="off"
                           value="<?php echo htmlspecialchars($settings['bmv_email'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="bmv_passwort" class="form-label">Passwort</label>
                    <input type="password" class="form-control" id="bmv_passwort" name="bmv_passwort" autocomplete="new-password"
                           placeholder="<?php echo !empty($settings['bmv_passwort']) ? 'gespeichert – leer lassen zum Beibehalten' : ''; ?>">
                </div>

                <div class="col-md-4 mb-3">
                    <label for="bmv_land" class="form-label">Land</label>
                    <input type="text" class="form-control text-uppercase" id="bmv_land" name="bmv_land"
                           maxlength="2" placeholder="ST"
                           value="<?php echo htmlspecialchars($settings['bmv_land'] ?? ''); ?>">
                    <small class="text-muted">2 Buchstaben, z.B. ST</small>
                </div>

                <div class="col-md-4 mb-3">
                    <label for="bmv_bezirk" class="form-label">Bezirk</label>
                    <input type="text" class="form-control" id="bmv_bezirk" name="bmv_bezirk"
                           inputmode="numeric" maxlength="2" placeholder="16"
                           value="<?php echo htmlspecialchars($settings['bmv_bezirk'] ?? ''); ?>">
                    <small class="text-muted">2-stellige Zahl, z.B. 16</small>
                </div>

                <div class="col-md-4 mb-3">
                    <label for="bmv_verein" class="form-label">Verein</label>
                    <input type="text" class="form-control" id="bmv_verein" name="bmv_verein"
                           inputmode="numeric" maxlength="2" placeholder="13"
                           value="<?php echo htmlspecialchars($settings['bmv_verein'] ?? ''); ?>">
                    <small class="text-muted">2-stellige Zahl, z.B. 13</small>
                </div>

                <div class="col-md-4 mb-3">
                    <label for="bmv_sync_intervall_stunden" class="form-label">Auf neue Daten im BMV prüfen alle (Stunden)</label>
                    <input type="number" class="form-control" id="bmv_sync_intervall_stunden" name="bmv_sync_intervall_stunden"
                           min="1" max="168" value="<?php echo htmlspecialchars($settings['bmv_sync_intervall_stunden'] ?? '24'); ?>">
                    <small class="text-muted">z.B. 24 = einmal täglich. Geprüft wird beim Öffnen der Einstellungen. Gibt es Neues, erscheint oben ein Hinweis.</small>
                </div>

                <div class="col-md-8 mb-3">
                    <label for="bmv_jahresbericht_email" class="form-label">Jahresbericht senden an</label>
                    <input type="email" class="form-control" id="bmv_jahresbericht_email" name="bmv_jahresbericht_email"
                           placeholder="E-Mail-Adresse des Bezirks- oder Landesverbands"
                           value="<?php echo htmlspecialchars($settings['bmv_jahresbericht_email'] ?? ''); ?>">
                    <small class="text-muted">An diese Adresse wird der abgeschlossene <a href="bmv_jahresbericht.php">Jahresbericht</a> als PDF geschickt.</small>
                </div>
            </div>

            <div class="alert alert-permanent alert-secondary mb-3">
                <i class="bi bi-person-badge"></i>
                Vereinskennung (Teil des API-Logins): <strong id="bmv_login_vorschau">–</strong>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="bmv_daten.php" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-cloud-download"></i> BMV Daten holen
                </a>
                <?php if ($bmvPruefung && !isset($bmvPruefung['fehler'])): ?>
                <span class="text-muted small">
                    Zuletzt geprüft: <?php echo htmlspecialchars(date('d.m.Y H:i', strtotime($bmvPruefung['zeitpunkt']))); ?>
                    <?php echo $bmvNeuigkeiten === 0 ? '– keine neuen Daten.' : ''; ?>
                </span>
                <?php endif; ?>
                <?php if ($bmvApi->istKonfiguriert()): ?>
                <a href="einstellungen.php?bmv_pruefen=1" class="small">Jetzt prüfen</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <script>
    (function() {
        var land   = document.getElementById('bmv_land');
        var bezirk = document.getElementById('bmv_bezirk');
        var verein = document.getElementById('bmv_verein');
        var vorschau = document.getElementById('bmv_login_vorschau');
        function aktualisieren() {
            var l = land.value.trim().toUpperCase();
            var b = bezirk.value.trim();
            var v = verein.value.trim();
            if (!l || !b || !v) { vorschau.textContent = '–'; return; }
            vorschau.textContent = l + '-' + b.padStart(2, '0') + '-' + v.padStart(3, '0');
        }
        [land, bezirk, verein].forEach(function(el) { el.addEventListener('input', aktualisieren); });
        aktualisieren();
    })();
    </script>

    <!-- Telemetrie -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Nutzungsstatistik</h5>
        </div>
        <div class="card-body">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="telemetry_enabled" name="telemetry_enabled"
                       value="1" <?php echo ($settings['telemetry_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
                <label class="form-check-label" for="telemetry_enabled">
                    Anonyme Nutzungsstatistik senden
                </label>
            </div>
            <div class="text-muted small mt-1">
                Sendet einmal täglich die Versionsnummer und den Vereinsnamen anonym an den Syncopa-Server.
                Keine personenbezogenen Daten. Kann jederzeit deaktiviert werden.
            </div>
        </div>
    </div>

    <!-- Noten / PDF-Aufteilung -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Noten-Aufteilung</h5>
        </div>
        <div class="card-body">
            <p class="text-muted mb-3">Definiere, welche Instrumente beim automatischen PDF-Aufteilen erkannt werden sollen und in welcher Reihenfolge die Muster geprüft werden.</p>
            <a href="noten_instrumente.php" class="btn btn-outline-primary">
                <i class="bi bi-music-note"></i> Instrument-Pattern verwalten
            </a>
        </div>
    </div>

    <!-- Rollen & Berechtigungen -->
    <div class="card mb-3">
        <div class="card-header">
            <h5 class="mb-0">Rollen &amp; Berechtigungen</h5>
        </div>
        <div class="card-body">
            <p class="text-muted mb-3">Verwalte Rollen und lege fest, welche Rolle auf welche Module zugreifen darf.</p>
            <div class="d-flex gap-2 flex-wrap">
                <a href="rollen.php" class="btn btn-outline-secondary">
                    <i class="bi bi-shield-lock"></i> Rollen verwalten
                </a>
                <a href="berechtigungen_matrix.php" class="btn btn-outline-primary">
                    <i class="bi bi-grid-3x3-gap"></i> Berechtigungs-Matrix
                </a>
            </div>
        </div>
    </div>

    <!-- System-Informationen -->
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">System-Informationen</h5>
            <a href="update.php" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-cloud-download"></i> System-Update
            </a>
        </div>
        <div class="card-body">
            <dl class="row">
                <dt class="col-sm-3">PHP Version:</dt>
                <dd class="col-sm-9"><?php echo PHP_VERSION; ?></dd>

                <dt class="col-sm-3">MySQL Version:</dt>
                <dd class="col-sm-9">
                    <?php
                    $version = $db->fetchOne("SELECT VERSION() as version");
                    echo htmlspecialchars($version['version']);
                    ?>
                </dd>

                <dt class="col-sm-3">Anwendungs-Version:</dt>
                <dd class="col-sm-9">
                    <?php echo APP_VERSION; ?>
                    <a href="update.php" class="ms-2 badge bg-primary text-decoration-none">
                        <i class="bi bi-cloud-download"></i> Update prüfen
                    </a>
                </dd>

                <dt class="col-sm-3">Upload-Verzeichnis:</dt>
                <dd class="col-sm-9">
                    <?php echo UPLOAD_DIR; ?>
                    <?php if (is_writable(UPLOAD_DIR)): ?>
                    <span class="badge bg-success">Beschreibbar</span>
                    <?php else: ?>
                    <span class="badge bg-danger">Nicht beschreibbar</span>
                    <?php endif; ?>
                </dd>
            </dl>
        </div>
    </div>
    
    <div class="d-flex justify-content-end">
        <button type="submit" name="submit" class="btn btn-primary btn-lg">
            <i class="bi bi-save"></i> Einstellungen speichern
        </button>
    </div>
</form>

<form method="POST" id="spiel-zuruecksetzen" class="d-none">
    <input type="hidden" name="aktion" value="spiel_zuruecksetzen">
</form>

<?php include 'includes/footer.php'; ?>
