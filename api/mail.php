<?php
// api/mail.php
// Schnittstelle des E-Mail-Programms (mail.php). Jede Anfrage prüft, ob der Benutzer auf das Postfach zugreifen darf
// (eigene Postfächer bzw. für seine Rollen freigegebene Funktions-Postfächer).
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes.php';

$aktion = $_REQUEST['aktion'] ?? '';

// Zu große Anfrage: PHP verwirft dann alle Felder (auch „aktion“). Verständlich melden statt „Unbekannte Aktion“.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Die Daten sind zu groß für den Server (höchstens ' . ini_get('post_max_size')
        . ' je Übertragung). Große Dateien bitte als Download-Link senden.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($aktion !== 'anhang') {
    header('Content-Type: application/json; charset=utf-8');
}
if (!Session::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Nicht angemeldet']);
    exit;
}

// Sitzung früh freigeben, damit langsame Mailserver andere Seitenaufrufe nicht blockieren
// (nur „ungelesen“ und „senden“ schreiben noch in die Sitzung; Lesen von $_SESSION bleibt möglich)
if (!in_array($aktion, ['ungelesen', 'senden'], true)) {
    session_write_close();
}

/** Deutsche Namen der Sonderordner (wie in Outlook) */
const ORDNER_NAMEN = [
    'posteingang' => 'Posteingang', 'entwuerfe' => 'Entwürfe', 'gesendet' => 'Gesendete Elemente',
    'papierkorb' => 'Gelöschte Elemente', 'spam' => 'Junk-E-Mail', 'archiv' => 'Archiv',
];

function antworten(array $daten): void {
    echo json_encode(['success' => true] + $daten, JSON_UNESCAPED_UNICODE);
    exit;
}

function verbinden(array $konto): ImapClient {
    $imap = new ImapClient($konto['imap_host'], (int)$konto['imap_port'], $konto['imap_sicherheit']);
    $imap->anmelden($konto['benutzername'], MailKonto::passwort($konto));
    return $imap;
}

function uidListe(): array {
    $uids = $_POST['uids'] ?? [];
    $uids = is_array($uids) ? $uids : explode(',', (string)$uids);
    return array_values(array_filter(array_map('intval', $uids), fn($u) => $u > 0));
}

/** Adressfeld („a@b.at, Name <c@d.at>, gruppe:aktiv“) → [Adressen, Gruppen-Adressen] */
function empfaengerLesen(string $text): array {
    $adressen = [];
    $gruppen = [];
    foreach (preg_split('/[,;\n]+/', $text) as $teil) {
        $teil = trim($teil);
        if ($teil === '') continue;
        if (preg_match('/^gruppe:([a-z]+):?(\d*)$/', $teil, $m)) {
            $gruppen = array_merge($gruppen, gruppeAdressen($m[1], $m[2] === '' ? null : (int)$m[2]));
            continue;
        }
        foreach (MailNachricht::adressenZerlegen($teil) as $a) {
            if (!filter_var($a[0], FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException("Ungültige E-Mail-Adresse: {$a[0]}");
            }
            $adressen[] = $a;
        }
    }
    return [$adressen, $gruppen];
}

/** Für Entwürfe: nur gültige Adressen in die Kopfzeilen (Gruppen und Tippfehler bleiben in den Entwurfsdaten erhalten) */
function entwurfEmpfaenger(string $text): array {
    $adressen = [];
    foreach (preg_split('/[,;\n]+/', $text) as $teil) {
        $teil = trim($teil);
        if ($teil === '' || str_starts_with($teil, 'gruppe:')) continue;
        foreach (MailNachricht::adressenZerlegen($teil) as $a) {
            if (filter_var($a[0], FILTER_VALIDATE_EMAIL)) $adressen[] = $a;
        }
    }
    return $adressen;
}

/** Hochgeladene Anhänge der Anfrage: [[name, typ, daten], …] und Gesamtgröße. Nie still weglassen – lieber mit Begründung abbrechen. */
function hochgeladeneAnhaenge(): array {
    $anhaenge = [];
    $groesse = 0;
    foreach ((array)($_FILES['anhaenge']['tmp_name'] ?? []) as $i => $tmp) {
        $fehler = $_FILES['anhaenge']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        $dateiname = (string)($_FILES['anhaenge']['name'][$i] ?? 'Datei');
        if ($fehler === UPLOAD_ERR_NO_FILE) continue;
        if ($fehler === UPLOAD_ERR_INI_SIZE || $fehler === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException("„{$dateiname}“ ist zu groß für einen Anhang (höchstens " . ini_get('upload_max_filesize') . '). Bitte als Download-Link senden.');
        }
        if ($fehler !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) throw new RuntimeException("„{$dateiname}“ konnte nicht hochgeladen werden. Bitte erneut versuchen.");
        $daten = (string)file_get_contents($tmp);
        $groesse += strlen($daten);
        $anhaenge[] = [basename($dateiname), (string)($_FILES['anhaenge']['type'][$i] ?: 'application/octet-stream'), $daten];
    }
    return [$anhaenge, $groesse];
}

/**
 * Liest eine vorhandene Nachricht (Original einer Antwort/Weiterleitung oder gespeicherter Entwurf).
 * Liefert [zerlegte Nachricht oder null, ihre Anhänge ohne die abgewählten Teile $ohne, Größe dieser Anhänge].
 */
function nachrichtMitAnhaengen(array $konto, string $ordner, int $uid, array $ohne): array {
    $imap = verbinden($konto);
    $imap->waehlen($ordner, true);
    $roh = $imap->rohNachricht($uid);
    $imap->abmelden();
    if ($roh === null) return [null, [], 0];
    $n = MailNachricht::zerlegen($roh);
    $liste = [];
    $groesse = 0;
    foreach ($n['anhaenge'] as $a) {
        if ($a['inline'] || in_array($a['teil'], $ohne, true)) continue;
        $liste[] = [$a['name'], $a['typ'], $n['teile'][$a['teil']]['daten']];
        $groesse += $a['groesse'];
    }
    return [$n, $liste, $groesse];
}

/** Bezug aus einem gespeicherten Entwurf: [In-Reply-To, References ohne diese ID] */
function entwurfBezug(?array $n): array {
    $irt = trim($n['kopf']['in-reply-to'][0] ?? '');
    $ref = trim($n['kopf']['references'][0] ?? '');
    return $irt === '' ? [null, ''] : [$irt, trim(str_replace($irt, '', $ref))];
}

/** Gespeicherter Entwurf aus der Anfrage (entwurf_konto, entwurf_ordner, entwurf_uid) oder null */
function entwurfAusAnfrage(array $konto): ?array {
    if (empty($_POST['entwurf_uid'])) return null;
    $k = (int)($_POST['entwurf_konto'] ?? 0);
    return ['konto' => ($k && $k !== (int)$konto['id']) ? MailKonto::laden($k) : $konto,
            'ordner' => (string)($_POST['entwurf_ordner'] ?? ''), 'uid' => (int)$_POST['entwurf_uid']];
}

/** Entwurf endgültig entfernen (nach dem Senden bzw. wenn eine neuere Fassung gespeichert ist). Fehler sind hier egal. */
function entwurfEntfernen(?array $e): void {
    if (!$e || $e['ordner'] === '' || $e['uid'] <= 0) return;
    try {
        $imap = verbinden($e['konto']);
        $imap->waehlen($e['ordner']);
        $imap->endgueltigLoeschen([$e['uid']]);
        $imap->abmelden();
    } catch (\Throwable $ex) {
        error_log('Syncopa Mail: Entwurf konnte nicht entfernt werden: ' . $ex->getMessage());
    }
}

/** Empfängergruppen aus Syncopa (nur mit Leserecht auf Mitglieder) */
function gruppen(): array {
    if (!Session::checkPermission('mitglieder', 'lesen')) return [];
    $db = Database::getInstance();
    $g = [
        ['gruppe:aktiv', 'Alle aktiven Mitglieder', $db->fetchOne("SELECT COUNT(*) c FROM mitglieder m WHERE " . Mitgliedsart::sqlAktiv('m') . " AND m.email LIKE '%@%'")['c']],
        ['gruppe:mitglieder', 'Alle aktuellen Mitglieder', $db->fetchOne("SELECT COUNT(*) c FROM mitglieder m WHERE " . Mitgliedsart::sqlMitglied('m') . " AND m.email LIKE '%@%'")['c']],
    ];
    foreach ($db->fetchAll("SELECT f.id, f.name, COUNT(m.id) c FROM formationen f JOIN mitglied_formationen mf ON mf.formation_id = f.id
                            JOIN mitglieder m ON m.id = mf.mitglied_id AND m.mitgliedsart_code IS NOT NULL AND m.email LIKE '%@%' GROUP BY f.id ORDER BY f.name") as $f) {
        $g[] = ['gruppe:formation:' . $f['id'], 'Formation ' . $f['name'], $f['c']];
    }
    foreach ($db->fetchAll("SELECT r.id, r.name, COUNT(m.id) c FROM register r JOIN mitglieder m ON m.register_id = r.id
                            AND " . Mitgliedsart::sqlAktiv('m', true) . " AND m.email LIKE '%@%' GROUP BY r.id ORDER BY r.sortierung") as $r) {
        $g[] = ['gruppe:register:' . $r['id'], 'Register ' . $r['name'], $r['c']];
    }
    foreach (Mitgliedsart::alle() as $code => $a) {
        $c = $db->fetchOne("SELECT COUNT(*) c FROM mitglieder WHERE mitgliedsart_code = ? AND email LIKE '%@%'", [$code])['c'];
        if ($c) $g[] = ['gruppe:art:' . $code, $a['name'], $c];
    }
    return array_values(array_filter($g, fn($x) => $x[2] > 0));
}

function gruppeAdressen(string $typ, ?int $id): array {
    if (!Session::checkPermission('mitglieder', 'lesen')) {
        throw new RuntimeException('Keine Berechtigung für Empfängergruppen.');
    }
    $db = Database::getInstance();
    $sql = match ($typ) {
        'aktiv'      => "SELECT m.email, CONCAT(m.vorname, ' ', m.nachname) n FROM mitglieder m WHERE " . Mitgliedsart::sqlAktiv('m'),
        'mitglieder' => "SELECT m.email, CONCAT(m.vorname, ' ', m.nachname) n FROM mitglieder m WHERE " . Mitgliedsart::sqlMitglied('m'),
        'formation'  => "SELECT m.email, CONCAT(m.vorname, ' ', m.nachname) n FROM mitglieder m JOIN mitglied_formationen mf ON mf.mitglied_id = m.id
                         WHERE mf.formation_id = ? AND m.mitgliedsart_code IS NOT NULL",
        'register'   => "SELECT m.email, CONCAT(m.vorname, ' ', m.nachname) n FROM mitglieder m WHERE m.register_id = ? AND " . Mitgliedsart::sqlAktiv('m', true),
        'art'        => "SELECT m.email, CONCAT(m.vorname, ' ', m.nachname) n FROM mitglieder m WHERE m.mitgliedsart_code = ?",
        default      => throw new RuntimeException('Unbekannte Empfängergruppe.'),
    };
    $zeilen = $db->fetchAll($sql . " AND m.email LIKE '%@%'", $id !== null ? [$id] : []);
    return array_values(array_filter(array_map(fn($r) => [trim($r['email']), $r['n']], $zeilen), fn($a) => filter_var($a[0], FILTER_VALIDATE_EMAIL)));
}

try {
    switch ($aktion) {

        // Postfächer mit Ordnern und ungelesenen Nachrichten
        case 'ordner': {
            $konto = MailKonto::laden((int)($_GET['konto'] ?? 0));
            $imap = verbinden($konto);
            $liste = [];
            foreach ($imap->ordner() as $o) {
                if (!$o['auswaehlbar']) continue;
                $ungelesen = 0;
                $anzahl = null; // nur bei „Entwürfe“: Anzahl gespeicherter Entwürfe (wie Outlook: „Entwürfe [3]“)
                if ($o['rolle'] === 'entwuerfe') {
                    try { $anzahl = $imap->status($o['name'])['gesamt']; } catch (\Throwable $e) {}
                } elseif ($o['rolle'] !== 'gesendet' && count($liste) < 40) {
                    try { $ungelesen = $imap->status($o['name'])['ungelesen']; } catch (\Throwable $e) {}
                }
                $liste[] = [
                    'name' => $o['name'], 'anzeige' => ORDNER_NAMEN[$o['rolle']] ?? $o['anzeige'],
                    'rolle' => $o['rolle'], 'ebene' => $o['ebene'], 'ungelesen' => $ungelesen, 'anzahl' => $anzahl,
                ];
            }
            $imap->abmelden();
            antworten(['ordner' => $liste]);
        }

        // Nachrichtenliste eines Ordners (seitenweise, neueste zuerst)
        case 'liste': {
            $konto = MailKonto::laden((int)($_GET['konto'] ?? 0));
            $imap = verbinden($konto);
            $ordner = (string)($_GET['ordner'] ?? 'INBOX');
            $junkVerschoben = 0;
            if (!empty($konto['spamfilter']) && (int)($_GET['seite'] ?? 1) <= 1 && $ordner === ($imap->sonderordner('posteingang') ?? 'INBOX')) {
                try { $junkVerschoben = MailSpamfilter::pruefen($konto, $imap, true); } catch (\Throwable $e) {}
            }
            $imap->waehlen($ordner, true);
            $uids = array_reverse($imap->suchen(trim((string)($_GET['suche'] ?? '')) ?: null, !empty($_GET['ungelesen'])));
            $proSeite = 50;
            $seite = max(1, (int)($_GET['seite'] ?? 1));
            $auswahl = array_slice($uids, ($seite - 1) * $proSeite, $proSeite);
            $uebersicht = $imap->uebersicht($auswahl);
            $imap->abmelden();
            $nachrichten = [];
            foreach ($auswahl as $uid) {
                if (isset($uebersicht[$uid])) $nachrichten[] = $uebersicht[$uid];
            }
            antworten(['nachrichten' => $nachrichten, 'junk_verschoben' => $junkVerschoben, 'gesamt' => count($uids), 'seite' => $seite, 'seiten' => max(1, (int)ceil(count($uids) / $proSeite))]);
        }

        // Eine Nachricht lesen (wird dabei als gelesen markiert)
        case 'nachricht': {
            $konto = MailKonto::laden((int)($_GET['konto'] ?? 0));
            $ordner = (string)($_GET['ordner'] ?? 'INBOX');
            $uid = (int)($_GET['uid'] ?? 0);
            $imap = verbinden($konto);
            $imap->waehlen($ordner);
            $roh = $imap->rohNachricht($uid);
            if ($roh === null) throw new RuntimeException('Die Nachricht gibt es nicht mehr.');
            $imap->kennzeichnen([$uid], '\\Seen', true);
            $imap->abmelden();
            $n = MailNachricht::zerlegen($roh);
            [$html, $extern] = MailNachricht::anzeigeHtml($n, !empty($_GET['bilder']));
            // Entwurf zum Weiterschreiben: Entwurfsdaten aus dem Kopf und der Text ohne Dokument-Hülle
            $entwurf = null;
            if (!empty($_GET['entwurf'])) {
                $kodiert = preg_replace('/\s+/', '', $n['kopf']['x-syncopa-entwurf'][0] ?? '');
                $entwurf = ['daten' => $kodiert !== '' ? json_decode((string)base64_decode($kodiert), true) : null,
                            'html' => preg_match('#<body[^>]*>(.*)</body>#is', $html, $m) ? $m[1] : $html];
            }
            antworten(['nachricht' => [
                'uid' => $uid, 'betreff' => $n['betreff'], 'von' => $n['von'], 'an' => $n['an'], 'cc' => $n['cc'], 'bcc' => $n['bcc'], 'entwurf' => $entwurf,
                'antwort_an' => $n['antwort_an'], 'datum' => $n['datum'], 'message_id' => $n['message_id'], 'referenzen' => $n['referenzen'],
                'html' => $html, 'externe_bilder' => $extern,
                'zitat_html' => $n['html'] !== null ? MailNachricht::anzeigeHtml($n, false)[0] : nl2br(htmlspecialchars((string)$n['text'])),
                'anhaenge' => array_values(array_filter($n['anhaenge'], fn($a) => !$a['inline'])),
                'junk_grund' => !empty($_GET['junk']) ? MailSpamfilter::grund((int)$konto['id'], $n['message_id']) : null,
            ]]);
        }

        // Anhang herunterladen
        case 'anhang': {
            $konto = MailKonto::laden((int)($_GET['konto'] ?? 0));
            $imap = verbinden($konto);
            $imap->waehlen((string)($_GET['ordner'] ?? 'INBOX'), true);
            $roh = $imap->rohNachricht((int)($_GET['uid'] ?? 0));
            $imap->abmelden();
            $n = $roh !== null ? MailNachricht::zerlegen($roh) : null;
            $teil = $n['teile'][(string)($_GET['teil'] ?? '')] ?? null;
            if (!$teil || $teil['multipart']) {
                http_response_code(404);
                exit('Anhang nicht gefunden');
            }
            $name = '';
            foreach ($n['anhaenge'] as $a) if ($a['teil'] === $_GET['teil']) $name = $a['name'];
            $name = $name ?: 'anhang';
            $ansehen = !empty($_GET['ansehen']) && in_array($teil['typ'], ['application/pdf', 'image/png', 'image/jpeg', 'image/gif'], true);
            header('Content-Type: ' . ($ansehen ? $teil['typ'] : 'application/octet-stream'));
            header('X-Content-Type-Options: nosniff');
            header("Content-Disposition: " . ($ansehen ? 'inline' : 'attachment') . "; filename=\"" . preg_replace('/[^\x20-\x7e]|"/', '_', $name) . "\"; filename*=UTF-8''" . rawurlencode($name));
            header('Content-Length: ' . strlen($teil['daten']));
            echo $teil['daten'];
            exit;
        }

        // Kennzeichen: gelesen, ungelesen, markiert, unmarkiert
        case 'markieren': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            $art = (string)($_POST['art'] ?? '');
            $kz = ['gelesen' => ['\\Seen', true], 'ungelesen' => ['\\Seen', false], 'markiert' => ['\\Flagged', true], 'unmarkiert' => ['\\Flagged', false]][$art] ?? null;
            if (!$kz) throw new RuntimeException('Unbekannte Markierung.');
            $imap = verbinden($konto);
            $imap->waehlen((string)($_POST['ordner'] ?? 'INBOX'));
            $imap->kennzeichnen(uidListe(), $kz[0], $kz[1]);
            $imap->abmelden();
            antworten([]);
        }

        case 'verschieben':
        case 'loeschen': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            $ordner = (string)($_POST['ordner'] ?? 'INBOX');
            $imap = verbinden($konto);
            $imap->waehlen($ordner);
            if ($aktion === 'verschieben') {
                $imap->verschieben(uidListe(), (string)($_POST['ziel'] ?? ''));
            } else {
                $papierkorb = $imap->sonderordner('papierkorb');
                if ($papierkorb === null || $papierkorb === $ordner || !empty($_POST['endgueltig'])) {
                    $imap->endgueltigLoeschen(uidListe());
                } else {
                    $imap->verschieben(uidListe(), $papierkorb);
                }
            }
            $imap->abmelden();
            antworten([]);
        }

        // Neue Nachricht, Antwort oder Weiterleitung senden
        case 'senden': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            [$an, $gruppeAn] = empfaengerLesen((string)($_POST['an'] ?? ''));
            [$cc, $gruppeCc] = empfaengerLesen((string)($_POST['cc'] ?? ''));
            [$bcc, $gruppeBcc] = empfaengerLesen((string)($_POST['bcc'] ?? ''));
            // Gruppen gehen immer in Bcc, damit die Mitglieder ihre Adressen nicht gegenseitig sehen
            $bcc = array_merge($bcc, $gruppeAn, $gruppeCc, $gruppeBcc);
            if (!$an && !$cc && !$bcc) throw new RuntimeException('Bitte mindestens einen Empfänger angeben.');
            if (!$an) $an = [[$konto['email'], $konto['anzeigename'] ?: '']]; // nur Bcc: an sich selbst

            [$anhaenge, $groesse] = hochgeladeneAnhaenge();
            $ohne = array_map('strval', (array)($_POST['ohne_anhang'] ?? []));
            $entwurf = entwurfAusAnfrage($konto);
            // Aus einem gespeicherten Entwurf: dessen Anhänge (außer abgewählten) und Bezug übernehmen
            $entwurfN = null;
            if ($entwurf) {
                [$entwurfN, $liste, $g] = nachrichtMitAnhaengen($entwurf['konto'], $entwurf['ordner'], $entwurf['uid'], $ohne);
                $anhaenge = array_merge($liste, $anhaenge);
                $groesse += $g;
            }
            // Bezug zur Original-Nachricht (Antwort / Weiterleitung)
            $bezug = null;
            if (!empty($_POST['bezug_uid'])) {
                // Weiterleiten: Anhänge des Originals mitschicken (außer abgewählten) – beim Entwurf stecken sie schon dort drin
                [$bezug, $liste, $g] = nachrichtMitAnhaengen($konto, (string)$_POST['bezug_ordner'], (int)$_POST['bezug_uid'], $ohne);
                if (($_POST['modus'] ?? '') === 'weiterleiten' && !$entwurf) {
                    $anhaenge = array_merge($anhaenge, $liste);
                    $groesse += $g;
                }
            }
            if ($groesse > 20 * 1024 * 1024) throw new RuntimeException('Die Anhänge sind zusammen größer als 20 MB. Große Dateien bitte als Download-Link senden.');

            // Große Dateien: Download-Links in den Mailtext
            $html = (string)($_POST['html'] ?? '');
            $freigaben = array_filter(array_map('intval', (array)($_POST['freigaben'] ?? [])));
            if ($freigaben) {
                $kasten = MailFreigabe::htmlKasten(MailFreigabe::versenden($freigaben, (int)($_POST['gueltig'] ?? 30)));
                // vor der Signatur einfügen, sonst ans Ende
                $html = str_contains($html, '<div class="signatur">') ? preg_replace('/<div class="signatur">/', $kasten . '<div class="signatur">', $html, 1) : $html . $kasten;
            }

            $erg = MailSender::senden($konto, [
                'an' => $an, 'cc' => $cc, 'bcc' => $bcc,
                'betreff' => trim((string)($_POST['betreff'] ?? '')),
                'html' => $html,
                'anhaenge' => $anhaenge,
                'antwort_auf' => ($bezug && in_array($_POST['modus'] ?? '', ['antworten', 'allen'], true)) ? $bezug['message_id'] : entwurfBezug($entwurfN)[0],
                'referenzen' => ($bezug && in_array($_POST['modus'] ?? '', ['antworten', 'allen'], true)) ? $bezug['referenzen'] : entwurfBezug($entwurfN)[1],
                'ablage' => trim((string)($_POST['ablage'] ?? '')),
            ]);
            // Original als beantwortet kennzeichnen
            if ($bezug && in_array($_POST['modus'] ?? '', ['antworten', 'allen'], true)) {
                try {
                    $imap = verbinden($konto);
                    $imap->waehlen((string)$_POST['bezug_ordner']);
                    $imap->kennzeichnen([(int)$_POST['bezug_uid']], '\\Answered', true);
                    $imap->abmelden();
                } catch (\Throwable $e) {}
            }
            entwurfEntfernen($entwurf); // gesendet → Entwurf wird nicht mehr gebraucht
            MailSpamfilter::empfaengerAlsSicher((int)$konto['id'], array_column(array_merge($an, $cc), 0));
            unset($_SESSION['mail_ungelesen']);
            Protokoll::ereignis('mail_senden', 'E-Mail gesendet von ' . $konto['email'] . ' an ' . (count($an) + count($cc) + count($bcc)) . ' Empfänger'
                . (($gruppeAn || $gruppeCc || $gruppeBcc) ? ' (inkl. Gruppen)' : ''));
            antworten(['empfaenger' => count($an) + count($cc) + count($bcc), 'gesendet_ordner' => $erg['gesendet_ordner']]);
        }

        // Entwurf speichern (automatisch während des Schreibens oder per Knopf). Jede Fassung wird neu im Ordner
        // „Entwürfe“ abgelegt und die vorige entfernt – so sehen auch andere Mailprogramme immer den aktuellen Stand.
        case 'entwurf_speichern': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            [$anhaenge, $groesse] = hochgeladeneAnhaenge();
            $ohne = array_map('strval', (array)($_POST['ohne_anhang'] ?? []));
            $modus = in_array($_POST['modus'] ?? '', ['antworten', 'allen', 'weiterleiten'], true) ? $_POST['modus'] : 'neu';
            $bezugUid = $modus !== 'neu' ? (int)($_POST['bezug_uid'] ?? 0) : 0;
            $bezugOrdner = (string)($_POST['bezug_ordner'] ?? '');
            $alt = entwurfAusAnfrage($konto);
            $antwortAuf = null;
            $referenzen = '';
            $vorhandene = [];
            if ($alt) {
                [$altN, $vorhandene, $g] = nachrichtMitAnhaengen($alt['konto'], $alt['ordner'], $alt['uid'], $ohne);
                $groesse += $g;
                [$antwortAuf, $referenzen] = entwurfBezug($altN);
            } elseif ($bezugUid) {
                [$bezug, $liste, $g] = nachrichtMitAnhaengen($konto, $bezugOrdner, $bezugUid, $ohne);
                if ($bezug && $modus === 'weiterleiten') { $vorhandene = $liste; $groesse += $g; }
                if ($bezug && $modus !== 'weiterleiten') { $antwortAuf = $bezug['message_id'] ?: null; $referenzen = $bezug['referenzen']; }
            }
            if ($groesse > 20 * 1024 * 1024) throw new RuntimeException('Die Anhänge sind zusammen größer als 20 MB – so kann der Entwurf nicht gespeichert werden.');

            // Empfänger-Felder genau wie eingegeben (inkl. Gruppen) und Bezug als Entwurfsdaten im Kopf
            $eingabe = json_decode((string)($_POST['felder'] ?? ''), true);
            $felder = ['an' => [], 'cc' => [], 'bcc' => []];
            foreach ($felder as $f => $_) {
                foreach (array_slice((array)($eingabe[$f] ?? []), 0, 500) as $w) {
                    if (is_array($w) && isset($w[0]) && is_string($w[0])) $felder[$f][] = [mb_substr($w[0], 0, 300), mb_substr((string)($w[1] ?? $w[0]), 0, 300)];
                }
            }
            $daten = ['felder' => $felder, 'modus' => $modus, 'bezug_uid' => $bezugUid ?: null, 'bezug_ordner' => $bezugUid ? $bezugOrdner : null,
                      'ablage' => mb_substr((string)($_POST['ablage'] ?? ''), 0, 300)];
            $nachricht = MailNachricht::bauen([
                'von' => [$konto['email'], $konto['anzeigename'] ?: ''],
                'an' => entwurfEmpfaenger((string)($_POST['an'] ?? '')),
                'cc' => entwurfEmpfaenger((string)($_POST['cc'] ?? '')),
                'bcc' => entwurfEmpfaenger((string)($_POST['bcc'] ?? '')),
                'bcc_im_kopf' => true,
                'betreff' => trim((string)($_POST['betreff'] ?? '')),
                'html' => (string)($_POST['html'] ?? ''),
                'anhaenge' => array_merge($vorhandene, $anhaenge),
                'antwort_auf' => $antwortAuf, 'referenzen' => $referenzen,
                'kopf_extra' => ['X-Syncopa-Entwurf' => rtrim(chunk_split(base64_encode(json_encode($daten, JSON_UNESCAPED_UNICODE)), 76, "\r\n "))],
            ]);
            $imap = verbinden($konto);
            $ordner = $imap->sonderordner('entwuerfe') ?? $imap->ordnerAnlegen(null, 'Drafts');
            $uid = $imap->ablegen($ordner, $nachricht['roh'], ['\\Draft', '\\Seen']);
            if ($uid === null) {
                $imap->waehlen($ordner, true);
                $uid = $imap->uidZuMessageId($nachricht['message_id']);
            }
            $imap->abmelden();
            if ($alt && !((int)$alt['konto']['id'] === (int)$konto['id'] && $alt['ordner'] === $ordner && $alt['uid'] === $uid)) {
                entwurfEntfernen($alt);
            }
            $teile = MailNachricht::zerlegen($nachricht['roh']);
            antworten(['konto' => (int)$konto['id'], 'ordner' => $ordner, 'uid' => $uid, 'zeit' => date('H:i'),
                       'anhaenge' => array_values(array_filter($teile['anhaenge'], fn($a) => !$a['inline']))]);
        }

        case 'entwurf_loeschen': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            entwurfEntfernen(['konto' => $konto, 'ordner' => (string)($_POST['ordner'] ?? ''), 'uid' => (int)($_POST['uid'] ?? 0)]);
            antworten([]);
        }

        // Kontakt direkt aus dem Lesebereich speichern (ohne die Seite zu verlassen)
        case 'kontakt_speichern': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new RuntimeException('Ungültige Anfrage.');
            if (!MailKontakt::darfNutzen()) throw new RuntimeException('Keine Berechtigung für Kontakte.');
            $id = MailKontakt::speichern($_POST);
            antworten(['id' => $id]);
        }

        // Adressbuch: Mitglieder und Gruppen für die Empfänger-Felder
        case 'adressen': {
            $q = trim((string)($_GET['q'] ?? ''));
            $treffer = [];
            if (mb_strlen($q) >= 2) {
                $like = '%' . $q . '%';
                foreach (MailKontakt::sichtbare('', $q, 10) as $k) {
                    $name = MailKontakt::name($k);
                    $treffer[] = ['wert' => MailNachricht::adresse($k['email'], $name), 'name' => $name,
                        'info' => $k['email'] . ' · Kontakt' . ($k['oeffentlich'] ? '' : ' (privat)'), 'gruppe' => false];
                }
                foreach (gruppen() as [$token, $name, $anzahl]) {
                    if (mb_stripos($name, $q) !== false) $treffer[] = ['wert' => $token, 'name' => $name, 'info' => $anzahl . ' Empfänger (als Bcc)', 'gruppe' => true];
                }
                if (Session::checkPermission('mitglieder', 'lesen')) {
                    foreach (Database::getInstance()->fetchAll(
                        "SELECT vorname, nachname, email FROM mitglieder WHERE email LIKE '%@%' AND mitgliedsart_code IS NOT NULL
                           AND (CONCAT(vorname, ' ', nachname) LIKE ? OR CONCAT(nachname, ' ', vorname) LIKE ? OR email LIKE ?)
                         ORDER BY nachname, vorname LIMIT 15", [$like, $like, $like]) as $m) {
                        $treffer[] = ['wert' => MailNachricht::adresse($m['email'], $m['vorname'] . ' ' . $m['nachname']),
                            'name' => $m['vorname'] . ' ' . $m['nachname'], 'info' => $m['email'], 'gruppe' => false];
                    }
                }
            }
            antworten(['treffer' => array_slice($treffer, 0, 20)]);
        }

        // Ordner anlegen, umbenennen, löschen (auf dem Server – dadurch überall sichtbar)
        case 'ordner_anlegen':
        case 'ordner_umbenennen':
        case 'ordner_loeschen': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            $imap = verbinden($konto);
            $ordner = (string)($_POST['ordner'] ?? '');
            $vorhanden = array_column($imap->ordner(), null, 'name');
            if ($aktion !== 'ordner_anlegen' || $ordner !== '') {
                if (!isset($vorhanden[$ordner])) throw new RuntimeException('Den Ordner gibt es nicht mehr.');
            }
            if ($aktion !== 'ordner_anlegen' && $vorhanden[$ordner]['rolle'] !== null) {
                throw new RuntimeException('„' . (ORDNER_NAMEN[$vorhanden[$ordner]['rolle']] ?? $ordner) . '“ ist ein Standardordner und kann nicht umbenannt oder gelöscht werden.');
            }
            if ($aktion === 'ordner_anlegen') {
                $name = $imap->ordnerAnlegen($ordner !== '' ? $ordner : null, (string)($_POST['name'] ?? ''));
            } elseif ($aktion === 'ordner_umbenennen') {
                $name = $imap->ordnerUmbenennen($ordner, (string)($_POST['name'] ?? ''));
            } else {
                $imap->waehlen($ordner, true);
                $inhalt = count($imap->suchen());
                if ($inhalt > 0 && empty($_POST['mit_inhalt'])) {
                    throw new RuntimeException("Der Ordner enthält noch $inhalt Nachrichten. Bitte zuerst verschieben oder löschen.");
                }
                $imap->ordnerLoeschen($ordner);
                $name = null;
            }
            $imap->abmelden();
            antworten(['ordner' => $name]);
        }

        // Junk-E-Mail: als Junk markieren (verschieben, lernen, optional Absender/Domain blockieren)
        case 'junk':
        case 'kein_junk': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            $uids = uidListe();
            if (!$uids) throw new RuntimeException('Keine Nachricht ausgewählt.');
            $imap = verbinden($konto);
            if ($aktion === 'junk') {
                $blockieren = in_array($_POST['blockieren'] ?? '', ['absender', 'domain'], true) ? $_POST['blockieren'] : '';
                MailSpamfilter::alsJunk($konto, $imap, (string)($_POST['ordner'] ?? 'INBOX'), $uids, $blockieren);
            } else {
                MailSpamfilter::keinJunk($konto, $imap, (string)($_POST['ordner'] ?? 'INBOX'), $uids, ($_POST['sicher'] ?? '1') !== '0');
            }
            $imap->abmelden();
            antworten([]);
        }

        // Junk-E-Mail-Optionen eines Postfachs
        case 'spam_optionen': {
            $konto = MailKonto::laden((int)($_GET['konto'] ?? 0));
            $id = (int)$konto['id'];
            $stand = MailSpamfilter::stand($id);
            $db = Database::getInstance();
            antworten([
                'aktiv' => !empty($konto['spamfilter']),
                'stand' => ['spam' => (int)$stand['spam_mails'], 'ham' => (int)$stand['ham_mails'], 'angelernt' => (bool)$stand['angelernt'], 'letzter_lauf' => $stand['letzter_lauf']],
                'sicher' => array_keys(MailSpamfilter::liste($id, 'sicher')),
                'blockiert' => array_keys(MailSpamfilter::liste($id, 'blockiert')),
                'protokoll' => $db->fetchAll("SELECT absender, betreff, grund, zeit FROM mail_spam_protokoll WHERE konto_id = ? AND grund <> ? ORDER BY id DESC LIMIT 30", [$id, MailSpamfilter::KEIN_JUNK]),
            ]);
        }

        case 'spam_speichern': {
            $konto = MailKonto::laden((int)($_POST['konto'] ?? 0));
            $id = (int)$konto['id'];
            $db = Database::getInstance();
            switch ($_POST['was'] ?? '') {
                case 'aktiv':
                    $db->execute("UPDATE mail_konten SET spamfilter = ? WHERE id = ?", [!empty($_POST['wert']) ? 1 : 0, $id]);
                    break;
                case 'eintragen':
                    MailSpamfilter::listeEintragen($id, (string)($_POST['muster'] ?? ''), (string)($_POST['art'] ?? ''));
                    break;
                case 'entfernen':
                    MailSpamfilter::listeEntfernen($id, (string)($_POST['muster'] ?? ''));
                    break;
                case 'zuruecksetzen':
                    // Gelerntes vergessen; beim nächsten Lauf wird neu angelernt
                    $db->execute("DELETE FROM mail_spam_woerter WHERE konto_id = ?", [$id]);
                    $db->execute("UPDATE mail_spam_stand SET spam_mails = 0, ham_mails = 0, angelernt = 0 WHERE konto_id = ?", [$id]);
                    break;
                default:
                    throw new RuntimeException('Unbekannte Einstellung.');
            }
            antworten([]);
        }

        // Download-Links für große Dateien: anlegen, Stück für Stück hochladen, abschließen, löschen
        case 'freigabe_start': {
            if (!MailKonto::meine()) throw new RuntimeException('Kein Postfach vorhanden.');
            antworten(MailFreigabe::starten((string)($_POST['name'] ?? ''), (int)($_POST['groesse'] ?? 0), (string)($_POST['typ'] ?? '')));
        }
        case 'freigabe_teil': {
            $tmp = $_FILES['teil']['tmp_name'] ?? '';
            if (($_FILES['teil']['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) throw new RuntimeException('Ein Teil der Datei ist nicht angekommen. Bitte erneut versuchen.');
            antworten(['position' => MailFreigabe::teil((int)($_POST['id'] ?? 0), (int)($_POST['start'] ?? -1), $tmp)]);
        }
        case 'freigabe_fertig': {
            MailFreigabe::abschliessen((int)($_POST['id'] ?? 0));
            antworten([]);
        }
        case 'freigabe_loeschen': {
            MailFreigabe::loeschen((int)($_POST['id'] ?? 0));
            antworten([]);
        }

        // Verbindung testen (aus dem Formular, vor dem Speichern)
        case 'testen': {
            $p = $_POST;
            $passwort = (string)($p['passwort'] ?? '');
            if ($passwort === '' && !empty($p['id'])) {
                $passwort = MailKonto::passwort(MailKonto::zumBearbeiten((int)$p['id'])); // prüft die Berechtigung
            }
            if ($passwort === '') throw new RuntimeException('Bitte das Passwort eingeben.');
            $konto = [
                'imap_host' => trim((string)($p['imap_host'] ?? '')), 'imap_port' => (int)($p['imap_port'] ?? 993),
                'imap_sicherheit' => (string)($p['imap_sicherheit'] ?? 'ssl'),
                'smtp_host' => trim((string)($p['smtp_host'] ?? '')), 'smtp_port' => (int)($p['smtp_port'] ?? 465),
                'smtp_sicherheit' => (string)($p['smtp_sicherheit'] ?? 'ssl'),
                'benutzername' => trim((string)($p['benutzername'] ?? '')) ?: trim((string)($p['email'] ?? '')),
            ];
            MailKonto::serverPruefen('imap', $konto['imap_host'], $konto['imap_port']);
            MailKonto::serverPruefen('smtp', $konto['smtp_host'], $konto['smtp_port']);
            antworten(['ergebnis' => MailKonto::testen($konto, $passwort)]);
        }

        // Ungelesene Nachrichten im Posteingang aller eigenen Postfächer (für die Benachrichtigung, 60 s zwischengespeichert)
        case 'ungelesen': {
            $cache = $_SESSION['mail_ungelesen'] ?? null;
            if ($cache && $cache['zeit'] > time() - 60 && empty($_GET['neu'])) {
                antworten($cache['daten']);
            }
            $gesamt = 0;
            $je = [];
            foreach (MailKonto::meine() as $konto) {
                try {
                    $imap = verbinden($konto);
                    if (!empty($konto['spamfilter'])) {
                        try { MailSpamfilter::pruefen($konto, $imap, true); } catch (\Throwable $e) {}
                    }
                    $n = $imap->status($imap->sonderordner('posteingang') ?? 'INBOX')['ungelesen'];
                    $imap->abmelden();
                    $je[$konto['id']] = $n;
                    $gesamt += $n;
                } catch (\Throwable $e) {
                    $je[$konto['id']] = null;
                }
            }
            $daten = ['gesamt' => $gesamt, 'konten' => $je];
            $_SESSION['mail_ungelesen'] = ['zeit' => time(), 'daten' => $daten];
            antworten($daten);
        }

        default:
            throw new RuntimeException('Unbekannte Aktion.');
    }
} catch (RuntimeException $e) {
    if ($aktion === 'anhang') {
        http_response_code(404);
        exit($e->getMessage());
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
