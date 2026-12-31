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

// Telegram: Token verschlüsselt (leer = bisheriger bleibt), Ziele als JSON, Links prüfen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($error) && isset($_POST['tg_standardziel'])) {
    $tgFehler = [];
    $tgToken = trim((string)($_POST['tg_bot_token'] ?? ''));
    if (!empty($_POST['tg_token_loeschen'])) {
        $_POST['tg_bot_token'] = '';
    } elseif ($tgToken === '') {
        unset($_POST['tg_bot_token']);                       // nichts eingegeben: gespeicherten Token behalten
    } elseif (!Telegram::tokenGueltig($tgToken)) {
        $tgFehler[] = 'Bot-Token ungültig (Form 123456789:ABC…, von @BotFather)';
    } else {
        $_POST['tg_bot_token'] = Telegram::tokenVerschluesseln($tgToken); // nie im Klartext speichern
    }
    unset($_POST['tg_token_loeschen']);
    $tgZiele = [];
    foreach (is_array($_POST['tg_ziele'] ?? null) ? $_POST['tg_ziele'] : [] as $tgZeile) {
        if (!is_array($tgZeile)) continue;
        $tgName = trim(mb_substr((string)($tgZeile['name'] ?? ''), 0, 60));
        $tgChat = trim((string)($tgZeile['chat'] ?? ''));
        if ($tgName === '' && $tgChat === '') continue;
        if ($tgName === '') { $tgFehler[] = 'Chat-ID ohne Namen'; continue; }
        if (!Telegram::chatGueltig($tgChat)) $tgFehler[] = 'ungültige Chat-ID bei „' . $tgName . '“ (@kanalname oder -100…)';
        $tgArten = is_array($tgZeile['erinnerung'] ?? null) ? array_values(array_intersect(Telegram::arten(), array_map('strval', $tgZeile['erinnerung']))) : [];
        $tgLink = trim((string)($tgZeile['link'] ?? ''));
        if (!Telegram::einladungGueltig($tgLink)) $tgFehler[] = 'ungültiger Einladungslink bei „' . $tgName . '“ (beginnt mit https://t.me/)';
        $tgZiele[] = ['name' => $tgName, 'chat' => $tgChat, 'link' => $tgLink, 'homepage' => !empty($tgZeile['homepage']) && $tgLink !== '', 'abstimmen' => !empty($tgZeile['abstimmen']), 'infolink' => !empty($tgZeile['infolink']), 'erinnerung' => $tgArten, 'einladung' => !empty($tgZeile['einladung'])];
    }
    $_POST['tg_ziele'] = json_encode(array_slice($tgZiele, 0, 20), JSON_UNESCAPED_UNICODE);
    $_POST['tg_standardziel'] = trim(mb_substr((string)$_POST['tg_standardziel'], 0, 60));
    $_POST['tg_einladung'] = '';   // früherer gemeinsamer Link – jetzt je Kanal bzw. Gruppe
    $_POST['tg_erinnerung_stunde'] = (string)max(0, min(23, (int)($_POST['tg_erinnerung_stunde'] ?? 18)));
    if (isset($_POST['tg_aktiv']) && $tgZiele === [] ) $tgFehler[] = 'zum Einschalten mindestens einen Kanal bzw. eine Gruppe eintragen';
    if (isset($_POST['tg_aktiv']) && !isset($_POST['tg_bot_token']) && ($settings['tg_bot_token'] ?? '') === '') $tgFehler[] = 'zum Einschalten den Bot-Token eintragen';
    if (isset($_POST['tg_aktiv']) && ($_POST['tg_bot_token'] ?? null) === '') $tgFehler[] = 'ohne Bot-Token kann Telegram nicht eingeschaltet sein';
    if ($tgFehler) {
        $error = 'Telegram: ' . implode('; ', $tgFehler) . '.';
        foreach ($_POST as $tgFeld => $tgWert) if (str_starts_with($tgFeld, 'tg_') && $tgFeld !== 'tg_bot_token') $settings[$tgFeld] = $tgWert;
    }
}

// WhatsApp: Gruppen-Zuordnung als JSON speichern, Einladungslink prüfen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($error) && isset($_POST['wa_signatur'])) {
    $waGruppen = [];
    $waEingabe = is_array($_POST['wa_gruppen'] ?? null) ? $_POST['wa_gruppen'] : [];
    foreach (WhatsApp::TYPEN as $waQuelle => $waTypen) {
        foreach ($waTypen as $waTyp) {
            $waWert = trim(mb_substr((string)($waEingabe[$waQuelle . ':' . $waTyp] ?? ''), 0, 60));
            if ($waWert !== '') $waGruppen[$waQuelle . ':' . $waTyp] = $waWert;
        }
    }
    $_POST['wa_gruppen'] = json_encode($waGruppen, JSON_UNESCAPED_UNICODE);
    // Gruppen der Community: Name + Gruppenlink (öffnet die Gruppe direkt)
    $waListe = [];
    $waLinkFehler = [];
    foreach (is_array($_POST['wa_gruppen_liste'] ?? null) ? $_POST['wa_gruppen_liste'] : [] as $waZeile) {
        if (!is_array($waZeile)) continue;
        $waName = trim(mb_substr((string)($waZeile['name'] ?? ''), 0, 60));
        $waLink = trim((string)($waZeile['link'] ?? ''));
        if ($waName === '' && $waLink === '') continue;
        if ($waName === '') { $waLinkFehler[] = 'Gruppenlink ohne Namen'; continue; }
        if (!WhatsApp::einladungGueltig($waLink)) $waLinkFehler[] = $waName;
        $waListe[] = ['name' => $waName, 'link' => $waLink, 'homepage' => !empty($waZeile['homepage']) && $waLink !== '', 'abstimmen' => !empty($waZeile['abstimmen']), 'infolink' => !empty($waZeile['infolink'])];
    }
    $_POST['wa_gruppen_liste'] = json_encode(array_slice($waListe, 0, 20), JSON_UNESCAPED_UNICODE);
    $_POST['wa_einladung'] = trim((string)($_POST['wa_einladung'] ?? ''));
    $_POST['wa_oeffnen'] = ($_POST['wa_oeffnen'] ?? 'web') === 'app' ? 'app' : 'web';
    $_POST['wa_erinnerung_tage'] = (string)max(0, min(14, (int)($_POST['wa_erinnerung_tage'] ?? 1)));
    foreach (['wa_hinweis' => 150, 'wa_standardgruppe' => 60, 'wa_signatur' => 300, 'wa_aushang_titel' => 80, 'wa_aushang_text' => 400] as $waFeld => $waMax) {
        $_POST[$waFeld] = trim(mb_substr((string)($_POST[$waFeld] ?? ''), 0, $waMax));
    }
    if (!WhatsApp::einladungGueltig($_POST['wa_einladung']) || $waLinkFehler) {
        $error = $waLinkFehler
            ? 'WhatsApp-Gruppen: ungültiger Gruppenlink bei ' . implode(', ', $waLinkFehler) . ' (Link aus WhatsApp, beginnt mit https://chat.whatsapp.com/).'
            : 'WhatsApp-Einladungslink: bitte den Link aus WhatsApp einfügen (beginnt mit https://chat.whatsapp.com/).';
        foreach ($_POST as $waFeld => $waWert) if (str_starts_with($waFeld, 'wa_')) $settings[$waFeld] = $waWert;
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
        $checkboxen = array_merge(['telemetry_enabled', 'bmv_aktiv', 'bmv_ausrueckungen_abgleich', 'registrierung_aktiv', 'passwort_vergessen_aktiv', 'wa_aktiv', 'wa_einladung_in_text', 'wa_einladung_homepage', 'tg_aktiv', 'tg_auto_erinnerung'], $bmvHolen, array_map([Spiele::class, 'schalter'], array_keys(Spiele::SPIELE)));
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
    <!-- WhatsApp -->
    <?php
    $waAn = fn(string $k) => ($settings[$k] ?? '1') === '1' ? 'checked' : '';
    $waGruppenWerte = WhatsApp::gruppen();
    if (isset($settings['wa_gruppen']) && is_string($settings['wa_gruppen']) && ($waJson = json_decode($settings['wa_gruppen'], true)) && is_array($waJson)) $waGruppenWerte = $waJson;
    ?>
    <div class="card mb-3" id="whatsapp">
        <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-whatsapp text-success"></i> WhatsApp</h5>
        </div>
        <div class="card-body">
            <p class="text-muted small">
                Bei Ausrückungen, Kalender-Terminen und unter <a href="whatsapp.php">WhatsApp</a> erstellt Syncopa eine fertige Nachricht; ein Klick öffnet WhatsApp damit,
                gesendet wird in der Community bzw. Gruppe von Hand. Alle Angaben hier sind für euren Verein – sie stehen nicht fix im Programm.
            </p>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="wa_aktiv" name="wa_aktiv" value="1" <?php echo $waAn('wa_aktiv'); ?>>
                <label class="form-check-label" for="wa_aktiv">WhatsApp-Knöpfe anzeigen</label>
                <div class="text-muted small">Sichtbar für alle, die Ausrückungen bearbeiten dürfen.</div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="wa_einladung" class="form-label">Einladungslink der Community</label>
                    <input type="url" class="form-control" id="wa_einladung" name="wa_einladung" placeholder="https://chat.whatsapp.com/…" value="<?php echo htmlspecialchars((string)($settings['wa_einladung'] ?? '')); ?>">
                    <small class="text-muted">In WhatsApp: Community → Community-Info → <em>Per Link einladen</em> → Link kopieren. Daraus entstehen QR-Code, Aushang und „Infos per WhatsApp“ auf der Homepage. Leer = keine Einladung.</small>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" id="wa_einladung_homepage" name="wa_einladung_homepage" value="1" <?php echo $waAn('wa_einladung_homepage', '1'); ?>>
                        <label class="form-check-label small" for="wa_einladung_homepage">Auf der Homepage und dem Aushang zeigen</label>
                    </div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="wa_hinweis" class="form-label">Hinweis beim Senden</label>
                    <input type="text" class="form-control" id="wa_hinweis" name="wa_hinweis" maxlength="150" placeholder="z. B. Community „Musikverein Musterdorf“" value="<?php echo htmlspecialchars((string)($settings['wa_hinweis'] ?? '')); ?>">
                    <small class="text-muted">Erscheint im Teilen-Fenster neben der vorgeschlagenen Gruppe.</small>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="wa_signatur" class="form-label">Gruß am Ende jeder Nachricht</label>
                    <input type="text" class="form-control" id="wa_signatur" name="wa_signatur" maxlength="300" value="<?php echo htmlspecialchars((string)($settings['wa_signatur'] ?? WhatsApp::signaturVorgabe())); ?>">
                    <small class="text-muted">Leer = ohne Gruß.</small>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="wa_erinnerung_tage" class="form-label">Erinnerung vorschlagen</label>
                    <select class="form-select" id="wa_erinnerung_tage" name="wa_erinnerung_tage">
                        <?php $waTage = (int)($settings['wa_erinnerung_tage'] ?? 1); foreach ([0 => 'am selben Tag', 1 => '1 Tag vorher', 2 => '2 Tage vorher', 3 => '3 Tage vorher', 7 => '1 Woche vorher'] as $waN => $waText): ?>
                        <option value="<?php echo $waN; ?>" <?php echo $waTage === $waN ? 'selected' : ''; ?>><?php echo $waText; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Im Dashboard (gilt auch für Telegram).</small>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="wa_oeffnen" class="form-label">Am PC öffnen mit</label>
                    <select class="form-select" id="wa_oeffnen" name="wa_oeffnen">
                        <?php $waOeff = ($settings['wa_oeffnen'] ?? 'web') === 'app' ? 'app' : 'web'; ?>
                        <option value="web" <?php echo $waOeff === 'web' ? 'selected' : ''; ?>>WhatsApp Web (Browser)</option>
                        <option value="app" <?php echo $waOeff === 'app' ? 'selected' : ''; ?>>WhatsApp-App</option>
                    </select>
                    <small class="text-muted">Am Handy immer die App.</small>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="wa_standardgruppe" class="form-label">Standard-Gruppe</label>
                    <input type="text" class="form-control" id="wa_standardgruppe" name="wa_standardgruppe" maxlength="60" placeholder="Ankündigungen" value="<?php echo htmlspecialchars((string)($settings['wa_standardgruppe'] ?? '')); ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="wa_einladung_in_text" name="wa_einladung_in_text" value="1" <?php echo $waAn('wa_einladung_in_text'); ?>>
                        <label class="form-check-label" for="wa_einladung_in_text">Einladungslink am Ende jeder Nachricht</label>
                        <div class="text-muted small">„Freunde auch informieren? Hier beitreten: …“ – so wird weitergeleitet.</div>
                    </div>
                </div>
            </div>

            <h6 class="mt-2">Gruppen der Community</h6>
            <p class="text-muted small mb-2">
                Diese Gruppen stehen im Teilen-Fenster unter „Senden an“ zur Auswahl. Mit dem <strong>Gruppenlink</strong> öffnet Syncopa die Gruppe direkt
                (der Text wird dabei kopiert und in WhatsApp eingefügt). Den Link findest du in WhatsApp: Gruppe öffnen → Gruppeninfo → <em>Per Link einladen</em>.
                Ohne Link fragt WhatsApp nach dem Chat. Hat die Standard-Gruppe keinen eigenen Link, wird die Community geöffnet.
                Mit <em>auf der Homepage</em> erscheint die Gruppe mit QR-Code auch auf der Homepage und dem Aushang – nur für Gruppen, denen jeder beitreten darf.
                Mit <em>ℹ️ Termin-Seite</em> kommt bei Terminen mit „Auf der Homepage zeigen“ der Link zur Seite des Termins auf der Homepage dazu (braucht das Homepage-Modul).
                Mit <em>🗳️ Abstimm-Link</em> (für Musikanten-Gruppen) kommt bei Ausrückungen automatisch der Link zum Zu- oder Absagen in Syncopa in die Nachricht.
                <?php if (!MailFreigabe::linksMoeglich()): ?><br><span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i> Dafür braucht Syncopa eine von außen erreichbare Adresse (<a href="mail_konten.php#download-links">Mail-Konten → Öffentliche Adresse von Syncopa</a>) – derzeit gibt es keinen Abstimm-Link.</span><?php endif; ?>
            </p>
            <?php
            $waListe = json_decode((string)($settings['wa_gruppen_liste'] ?? ''), true);
            if (!is_array($waListe)) $waListe = array_map(fn($g) => ['name' => $g['name'], 'link' => empty($g['community']) ? (string)$g['link'] : ''], WhatsApp::gruppenListe());
            foreach ($waListe as $waI => $waG) if (is_array($waG) && !array_key_exists('infolink', $waG)) $waListe[$waI]['infolink'] = WhatsApp::infolinkVorgabe();
            $waListe = array_pad(array_values($waListe), max(count($waListe) + 3, 6), ['name' => '', 'link' => '', 'infolink' => true]);
            ?>
            <div class="mb-3">
                <?php foreach ($waListe as $waI => $waG): ?>
                <div class="row g-2 mb-1">
                    <div class="col-5 col-md-4"><input type="text" class="form-control form-control-sm" name="wa_gruppen_liste[<?php echo (int)$waI; ?>][name]" maxlength="60" placeholder="z. B. Aktive Musiker" value="<?php echo htmlspecialchars((string)($waG['name'] ?? '')); ?>" aria-label="Name der Gruppe"></div>
                    <div class="col-7 col-md-4"><input type="url" class="form-control form-control-sm" name="wa_gruppen_liste[<?php echo (int)$waI; ?>][link]" placeholder="https://chat.whatsapp.com/… (Gruppenlink, optional)" value="<?php echo htmlspecialchars((string)($waG['link'] ?? '')); ?>" aria-label="Gruppenlink"></div>
                    <div class="col-12 col-md-4 d-flex flex-wrap align-items-center"><div class="form-check mb-0 small">
                        <input class="form-check-input" type="checkbox" id="wa_gruppe_<?php echo (int)$waI; ?>_homepage" name="wa_gruppen_liste[<?php echo (int)$waI; ?>][homepage]" value="1" <?php echo !empty($waG['homepage']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="wa_gruppe_<?php echo (int)$waI; ?>_homepage">auf der Homepage</label>
                    </div><div class="form-check mb-0 small ms-3">
                        <input class="form-check-input" type="checkbox" id="wa_gruppe_<?php echo (int)$waI; ?>_infolink" name="wa_gruppen_liste[<?php echo (int)$waI; ?>][infolink]" value="1" <?php echo !empty($waG['infolink']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="wa_gruppe_<?php echo (int)$waI; ?>_infolink" title="Bei Terminen mit „Auf der Homepage zeigen“ den Link zur Termin-Seite einfügen">ℹ️ Termin-Seite</label>
                    </div><div class="form-check mb-0 small ms-3">
                        <input class="form-check-input" type="checkbox" id="wa_gruppe_<?php echo (int)$waI; ?>_abstimmen" name="wa_gruppen_liste[<?php echo (int)$waI; ?>][abstimmen]" value="1" <?php echo !empty($waG['abstimmen']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="wa_gruppe_<?php echo (int)$waI; ?>_abstimmen" title="Bei Ausrückungen den Link zum Zu-/Absagen in Syncopa einfügen">🗳️ Abstimm-Link</label>
                    </div></div>
                </div>
                <?php endforeach; ?>
            </div>
            <datalist id="waGruppenNamen"><?php foreach (WhatsApp::gruppenListe() as $waG): ?><option value="<?php echo htmlspecialchars($waG['name']); ?>"><?php endforeach; ?></datalist>

            <h6 class="mt-2">Gruppe je Termin-Art</h6>
            <p class="text-muted small mb-2">Welche Gruppe der Community im Teilen-Fenster vorgeschlagen wird. Leer = Standard-Gruppe. Die Gruppen selbst legst du in WhatsApp an.</p>
            <div class="row">
                <?php foreach (WhatsApp::TYPEN as $waQuelle => $waTypen): ?>
                <div class="col-md-6 mb-2">
                    <div class="small fw-semibold mb-1"><?php echo $waQuelle === 'ausrueckung' ? 'Ausrückungen' : 'Kalender-Termine'; ?></div>
                    <?php foreach ($waTypen as $waTyp): $waKey = $waQuelle . ':' . $waTyp; ?>
                    <div class="input-group input-group-sm mb-1">
                        <span class="input-group-text" style="min-width:110px"><?php echo htmlspecialchars($waTyp); ?></span>
                        <input type="text" class="form-control" list="waGruppenNamen" name="wa_gruppen[<?php echo htmlspecialchars($waKey); ?>]" maxlength="60" placeholder="Standard-Gruppe"
                               value="<?php echo htmlspecialchars((string)($waGruppenWerte[$waKey] ?? '')); ?>" aria-label="Gruppe für <?php echo htmlspecialchars($waTyp); ?>">
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <h6 class="mt-3">Aushang zum Ausdrucken</h6>
            <div class="row">
                <div class="col-md-5 mb-3">
                    <label for="wa_aushang_titel" class="form-label">Überschrift</label>
                    <input type="text" class="form-control" id="wa_aushang_titel" name="wa_aushang_titel" maxlength="80" placeholder="<?php echo htmlspecialchars(WhatsApp::aushangTitel()); ?>" value="<?php echo htmlspecialchars((string)($settings['wa_aushang_titel'] ?? '')); ?>">
                </div>
                <div class="col-md-7 mb-3">
                    <label for="wa_aushang_text" class="form-label">Text</label>
                    <textarea class="form-control" id="wa_aushang_text" name="wa_aushang_text" rows="2" maxlength="400" placeholder="<?php echo htmlspecialchars(WhatsApp::aushangText()); ?>"><?php echo htmlspecialchars((string)($settings['wa_aushang_text'] ?? '')); ?></textarea>
                </div>
            </div>
            <small class="text-muted">Leer = Vorschlag (grau). Drucken unter <a href="whatsapp.php">WhatsApp → Aushang</a>, sobald ein Einladungslink eingetragen ist.</small>
        </div>
    </div>

    <?php
    $tgAn = fn(string $k, string $vorgabe = '0') => ($settings[$k] ?? $vorgabe) === '1' ? 'checked' : '';
    $tgListe = json_decode((string)($settings['tg_ziele'] ?? ''), true);
    $tgListe = array_values(is_array($tgListe) ? $tgListe : []);
    foreach ($tgListe as $tgI => $tgZ) {
        // ältere Einträge ohne eigene Auswahl: so anzeigen, wie sie bisher wirken
        $tgBisher = Telegram::ziel((string)($tgZ['name'] ?? ''));
        if (!isset($tgZ['erinnerung']) || !is_array($tgZ['erinnerung'])) $tgListe[$tgI]['erinnerung'] = $tgBisher['erinnerung'] ?? [];
        if (!isset($tgZ['einladung'])) $tgListe[$tgI]['einladung'] = ($settings['tg_einladung_in_text'] ?? '1') === '1';
        if (!array_key_exists('infolink', $tgZ)) $tgListe[$tgI]['infolink'] = WhatsApp::infolinkVorgabe();
        if (!array_key_exists('link', $tgZ)) { $tgListe[$tgI]['link'] = (string)($tgBisher['link'] ?? ''); $tgListe[$tgI]['homepage'] = !empty($tgBisher['homepage']); }
    }
    $tgListe = array_pad($tgListe, max(count($tgListe) + 2, 3), ['name' => '', 'chat' => '', 'link' => '', 'homepage' => false, 'infolink' => true, 'erinnerung' => [], 'einladung' => true]);
    $tgArtNamen = ['ausrueckung' => 'Ausrückungen', 'kalender' => 'Kalender'];
    $tgHatToken = ($settings['tg_bot_token'] ?? '') !== '';
    ?>
    <div class="card mb-3" id="telegram">
        <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-telegram text-primary"></i> Telegram</h5>
        </div>
        <div class="card-body">
            <p class="text-muted small">
                Über einen eigenen Telegram-Bot sendet Syncopa Nachrichten <strong>direkt</strong> in euren Kanal bzw. eure Gruppe – ohne Kopieren, Erinnerungen auf Wunsch automatisch.
                Einrichten: In Telegram <a href="https://t.me/BotFather" target="_blank" rel="noopener">@BotFather</a> öffnen → <code>/newbot</code> → Namen vergeben → den <strong>Token</strong> hier eintragen.
                Dann den Bot im Kanal bzw. in der Gruppe als <strong>Administrator</strong> (mit „Nachrichten senden“) hinzufügen.
            </p>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="tg_aktiv" name="tg_aktiv" value="1" <?php echo $tgAn('tg_aktiv'); ?>>
                <label class="form-check-label" for="tg_aktiv">Telegram verwenden</label>
                <div class="text-muted small">Im Teilen-Fenster gibt es dann „An Telegram senden“. WhatsApp kann gleichzeitig eingeschaltet sein.</div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="tg_bot_token" class="form-label">Bot-Token</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="tg_bot_token" name="tg_bot_token" autocomplete="new-password" placeholder="<?php echo $tgHatToken ? '•••••••• gespeichert – leer lassen = unverändert' : '123456789:ABC…'; ?>">
                        <button type="button" class="btn btn-outline-secondary" id="tgPruefen"><i class="bi bi-plug"></i> Prüfen</button>
                    </div>
                    <div class="small mt-1" id="tgPruefErgebnis"></div>
                    <?php if ($tgHatToken): ?>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" id="tg_token_loeschen" name="tg_token_loeschen" value="1">
                        <label class="form-check-label small" for="tg_token_loeschen">Gespeicherten Token löschen</label>
                    </div>
                    <?php endif; ?>
                    <small class="text-muted">Wird verschlüsselt gespeichert. Wer den Token hat, kann im Namen des Bots schreiben – nicht weitergeben.</small>
                </div>
            </div>

            <h6 class="mt-2">Kanäle und Gruppen</h6>
            <p class="text-muted small mb-2">
                Name (frei wählbar) und <strong>Chat-ID</strong>: bei öffentlichen Kanälen <code>@kanalname</code>, sonst eine Zahl wie <code>-1001234567890</code>.
                Die Zahl findest du mit <em>Chats suchen</em>: Bot als Admin hinzufügen, dort eine Nachricht schreiben, dann hier klicken.
                Je Eintrag optional ein <strong>Einladungslink</strong> (öffentlich: <code>https://t.me/kanalname</code>, sonst aus Telegram: Info → Einladungslinks) – daraus entsteht ein QR-Code;
                mit Häkchen erscheint er auf der Homepage und dem Aushang. Außerdem: ob der Einladungslink ans Ende der Nachricht kommt, und für welche Termin-Arten er <strong>Erinnerungen</strong> bekommt
                (automatisch bzw. im Dashboard). Für diese Termin-Arten wird er beim Teilen auch vorgeschlagen.
                Mit <em>ℹ️ Link zur Termin-Seite</em> kommt bei Terminen mit „Auf der Homepage zeigen“ der Link zur Homepage-Seite des Termins dazu.
                Mit <em>🗳️ Abstimm-Link</em> (für Musikanten) kommt bei Ausrückungen der Link zum Zu- oder Absagen in Syncopa dazu – auch in automatischen Erinnerungen.
                <?php if (!MailFreigabe::linksMoeglich()): ?><br><span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i> Dafür braucht Syncopa eine von außen erreichbare Adresse (<a href="mail_konten.php#download-links">Mail-Konten → Öffentliche Adresse von Syncopa</a>) – derzeit gibt es keinen Abstimm-Link.</span><?php endif; ?>
            </p>
            <div class="mb-2" id="tgZiele">
                <?php foreach ($tgListe as $tgI => $tgZ): ?>
                <div class="row g-2 mb-2 pb-2 border-bottom tg-zeile">
                    <div class="col-5 col-md-4"><input type="text" class="form-control form-control-sm" name="tg_ziele[<?php echo (int)$tgI; ?>][name]" maxlength="60" placeholder="z. B. Ankündigungen" value="<?php echo htmlspecialchars((string)($tgZ['name'] ?? '')); ?>" aria-label="Name"></div>
                    <div class="col-5 col-md-6"><input type="text" class="form-control form-control-sm tg-chat" name="tg_ziele[<?php echo (int)$tgI; ?>][chat]" maxlength="40" placeholder="@kanalname oder -100…" value="<?php echo htmlspecialchars((string)($tgZ['chat'] ?? '')); ?>" aria-label="Chat-ID"></div>
                    <div class="col-2"><button type="button" class="btn btn-sm btn-outline-secondary w-100 tg-test" title="Testnachricht senden"><i class="bi bi-send"></i><span class="d-none d-md-inline"> Test</span></button></div>
                    <div class="col-10 col-md-6 ps-md-3"><input type="url" class="form-control form-control-sm" name="tg_ziele[<?php echo (int)$tgI; ?>][link]" placeholder="Einladungslink https://t.me/… (optional)" value="<?php echo htmlspecialchars((string)($tgZ['link'] ?? '')); ?>" aria-label="Einladungslink"></div>
                    <div class="col-12 col-md-6 d-flex align-items-center"><div class="form-check mb-0 small">
                        <input class="form-check-input" type="checkbox" id="tg_ziel_<?php echo (int)$tgI; ?>_homepage" name="tg_ziele[<?php echo (int)$tgI; ?>][homepage]" value="1" <?php echo !empty($tgZ['homepage']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="tg_ziel_<?php echo (int)$tgI; ?>_homepage">Auf der Homepage und dem Aushang zeigen</label>
                    </div></div>
                    <div class="col-12 d-flex flex-wrap align-items-start gap-3 small ps-md-3">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="tg_ziel_<?php echo (int)$tgI; ?>_einladung" name="tg_ziele[<?php echo (int)$tgI; ?>][einladung]" value="1" <?php echo !empty($tgZ['einladung']) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="tg_ziel_<?php echo (int)$tgI; ?>_einladung">Einladungslink anhängen</label>
                        </div>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="tg_ziel_<?php echo (int)$tgI; ?>_infolink" name="tg_ziele[<?php echo (int)$tgI; ?>][infolink]" value="1" <?php echo !empty($tgZ['infolink']) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="tg_ziel_<?php echo (int)$tgI; ?>_infolink" title="Bei Terminen mit „Auf der Homepage zeigen“ den Link zur Termin-Seite einfügen">ℹ️ Link zur Termin-Seite</label>
                        </div>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="tg_ziel_<?php echo (int)$tgI; ?>_abstimmen" name="tg_ziele[<?php echo (int)$tgI; ?>][abstimmen]" value="1" <?php echo !empty($tgZ['abstimmen']) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="tg_ziel_<?php echo (int)$tgI; ?>_abstimmen" title="Bei Ausrückungen den Link zum Zu-/Absagen in Syncopa einfügen">🗳️ Abstimm-Link (Musikanten)</label>
                        </div>
                        <details class="tg-arten flex-grow-1">
                            <summary>Erinnerungen für: <span class="tg-arten-anzeige text-muted"></span></summary>
                            <div class="row g-1 mt-1">
                                <?php foreach (WhatsApp::TYPEN as $tgQuelle => $tgTypen): ?>
                                <div class="col-md-6">
                                    <div class="fw-semibold"><?php echo htmlspecialchars($tgArtNamen[$tgQuelle] ?? $tgQuelle); ?></div>
                                    <?php foreach ($tgTypen as $tgTyp): $tgArt = $tgQuelle . ':' . $tgTyp; ?>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input tg-art" type="checkbox" id="tg_ziel_<?php echo (int)$tgI; ?>_<?php echo htmlspecialchars(md5($tgArt)); ?>" name="tg_ziele[<?php echo (int)$tgI; ?>][erinnerung][]" value="<?php echo htmlspecialchars($tgArt); ?>" <?php echo in_array($tgArt, (array)($tgZ['erinnerung'] ?? []), true) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="tg_ziel_<?php echo (int)$tgI; ?>_<?php echo htmlspecialchars(md5($tgArt)); ?>"><?php echo htmlspecialchars($tgTyp); ?></label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary mb-2" id="tgChats"><i class="bi bi-search"></i> Chats suchen</button>
            <div class="small mb-3" id="tgChatListe"></div>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="tg_standardziel" class="form-label">Standard-Ziel</label>
                    <input type="text" class="form-control" id="tg_standardziel" name="tg_standardziel" maxlength="60" placeholder="erster Eintrag" value="<?php echo htmlspecialchars((string)($settings['tg_standardziel'] ?? '')); ?>">
                    <small class="text-muted">Vorschlag beim Teilen, wenn für die Termin-Art nichts angehakt ist, und für freie Nachrichten.</small>
                </div>
                <div class="col-md-8 mb-3">
                    <div class="form-check form-switch mt-md-4">
                        <input class="form-check-input" type="checkbox" id="tg_auto_erinnerung" name="tg_auto_erinnerung" value="1" <?php echo $tgAn('tg_auto_erinnerung'); ?>>
                        <label class="form-check-label" for="tg_auto_erinnerung">Erinnerungen automatisch senden</label>
                        <div class="text-muted small">Vorlauf wie bei WhatsApp („Erinnerung vorschlagen“). Gesendet wird ab
                            <select class="form-select form-select-sm d-inline-block w-auto py-0" name="tg_erinnerung_stunde" aria-label="Uhrzeit">
                                <?php $tgStunde = (int)($settings['tg_erinnerung_stunde'] ?? 18); for ($h = 0; $h < 24; $h++): ?>
                                <option value="<?php echo $h; ?>" <?php echo $tgStunde === $h ? 'selected' : ''; ?>><?php echo sprintf('%02d:00', $h); ?></option>
                                <?php endfor; ?>
                            </select> Uhr an alle Kanäle bzw. Gruppen, bei denen die Termin-Art angehakt ist.
                            Braucht einen Cron-Job auf dem Server: <code>*/15 * * * * php <?php echo htmlspecialchars(BASE_PATH); ?>/cron/messenger_erinnerungen.php</code></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        function frage(daten) {
            var f = new FormData();
            Object.keys(daten).forEach(function (k) { f.append(k, daten[k]); });
            f.append('token', document.getElementById('tg_bot_token').value.trim());
            return fetch('api/telegram_einrichten.php', {method: 'POST', body: f, headers: {'Accept': 'application/json'}}).then(function (r) {
                return r.text().then(function (t) {
                    var j; try { j = JSON.parse(t); } catch (e) { j = null; }
                    if (!j || typeof j !== 'object') j = {success: false};
                    if (!j.success && !j.error) j.error = 'Unerwartete Antwort vom Server (HTTP ' + r.status + ').';
                    return j;
                });
            });
        }
        // „Erinnerungen für: …“ – Auswahl kurz anzeigen
        function artenAnzeigen(d) {
            var an = [].filter.call(d.querySelectorAll('.tg-art'), function (c) { return c.checked; });
            d.querySelector('.tg-arten-anzeige').textContent = !an.length ? 'keine' : (an.length === d.querySelectorAll('.tg-art').length ? 'alle Termin-Arten' : an.map(function (c) { return c.labels[0].textContent; }).join(', '));
        }
        document.querySelectorAll('#tgZiele .tg-arten').forEach(function (d) {
            artenAnzeigen(d);
            d.addEventListener('change', function () { artenAnzeigen(d); });
        });
        function zeige(el, ok, text) { el.className = 'small mt-1 ' + (ok ? 'text-success' : 'text-danger'); el.textContent = text; }
        document.getElementById('tgPruefen').addEventListener('click', function () {
            var el = document.getElementById('tgPruefErgebnis'); zeige(el, true, 'Prüfe …');
            frage({aktion: 'pruefen'}).then(function (j) { zeige(el, j.success, j.success ? '✔ Verbunden mit Bot „' + j.name + '“ (@' + j.benutzername + ')' : j.error); })
                .catch(function () { zeige(el, false, 'Keine Antwort.'); });
        });
        document.getElementById('tgChats').addEventListener('click', function () {
            var el = document.getElementById('tgChatListe'); el.className = 'small mb-3 text-muted'; el.textContent = 'Suche …';
            frage({aktion: 'chats'}).then(function (j) {
                if (!j.success) { zeige(el, false, j.error); return; }
                el.className = 'small mb-3';
                el.textContent = '';
                if (!j.chats.length) { el.textContent = 'Nichts gefunden. Bot als Administrator hinzufügen, im Kanal bzw. in der Gruppe eine Nachricht schreiben und nochmals suchen.'; return; }
                j.chats.forEach(function (c) {
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'btn btn-sm btn-outline-primary me-1 mb-1';
                    b.textContent = c.art + ': ' + (c.name || c.chat) + ' (' + c.chat + ') übernehmen';
                    b.addEventListener('click', function () {
                        var zeile = [].find.call(document.querySelectorAll('#tgZiele .tg-zeile'), function (r) { return !r.querySelector('.tg-chat').value.trim(); });
                        if (!zeile) { showToast('Keine freie Zeile – bitte zuerst speichern.', 'warning'); return; }
                        var name = zeile.querySelector('input[name$="[name]"]');
                        if (!name.value.trim()) name.value = c.name || c.chat;
                        zeile.querySelector('.tg-chat').value = c.chat;
                        var link = zeile.querySelector('input[name$="[link]"]');
                        if (!link.value.trim() && c.chat.charAt(0) === '@') link.value = 'https://t.me/' + c.chat.slice(1);   // öffentlich: Link ergibt sich aus dem Namen
                        showToast('Übernommen – zum Speichern unten auf „Speichern“.', 'success');
                    });
                    el.appendChild(b);
                });
            }).catch(function () { zeige(el, false, 'Keine Antwort.'); });
        });
        document.getElementById('tgZiele').addEventListener('click', function (e) {
            var k = e.target.closest('.tg-test'); if (!k) return;
            var chat = k.closest('.tg-zeile').querySelector('.tg-chat').value.trim();
            if (!chat) { showToast('Zuerst die Chat-ID eintragen.', 'warning'); return; }
            k.disabled = true;
            frage({aktion: 'test', chat: chat}).then(function (j) { showToast(j.success ? 'Testnachricht gesendet – in Telegram nachsehen.' : j.error, j.success ? 'success' : 'danger'); })
                .catch(function () { showToast('Keine Antwort.', 'danger'); }).finally(function () { k.disabled = false; });
        });
    })();
    </script>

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
    
    <div class="einst-speichern d-flex justify-content-end">
        <button type="submit" name="submit" class="btn btn-primary btn-lg shadow">
            <i class="bi bi-save"></i> Einstellungen speichern
        </button>
    </div>
</form>
<style>
    /* Speichern immer sichtbar: klebt am unteren Rand, solange das Formular im Bild ist */
    .einst-speichern { position: sticky; bottom: 0; z-index: 1020; padding: .75rem 0; margin-top: 1rem;
        background: linear-gradient(to bottom, transparent, var(--bg-body, var(--bs-body-bg)) 35%); pointer-events: none; }
    .einst-speichern .btn { pointer-events: auto; }
    .tg-arten summary { cursor: pointer; }
</style>

<form method="POST" id="spiel-zuruecksetzen" class="d-none">
    <input type="hidden" name="aktion" value="spiel_zuruecksetzen">
</form>

<?php include 'includes/footer.php'; ?>
