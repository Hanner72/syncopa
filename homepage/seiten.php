<?php
/**
 * Öffentliche Seiten der Homepage. Jede Funktion lädt Daten und rendert eine Vorlage aus views/.
 * Spaltennamen der hp_-Tabellen werden auf die Namen der Vorlagen abgebildet (title, body, image …).
 */
defined('APP') or exit;

/** Galerien inkl. Titelbild (gewähltes Bild, sonst das erste) */
function galleries_with_cover(string $where = '1=1', array $params = [], string $limit = ''): array
{
    return q("SELECT g.id, g.slug, g.titel AS title, g.jahr AS year, g.datum AS event_date, g.beschreibung AS description,
                     c.vorschau AS cover, c.datei AS cover_big, c.fokus_x AS cover_fx, c.fokus_y AS cover_fy,
                     (SELECT COUNT(*) FROM hp_galerie_bilder WHERE galerie_id = g.id) AS image_count
              FROM hp_galerien g
              LEFT JOIN hp_galerie_bilder c ON c.id = COALESCE(
                    (SELECT b.id FROM hp_galerie_bilder b WHERE b.id = g.titelbild_id AND b.galerie_id = g.id),
                    (SELECT b.id FROM hp_galerie_bilder b WHERE b.galerie_id = g.id ORDER BY b.sortierung, b.id LIMIT 1))
              WHERE g.veroeffentlicht = 1 AND $where
              ORDER BY g.jahr DESC, COALESCE(g.datum, '1000-01-01') DESC, g.sortierung DESC, g.id DESC $limit", $params);
}

/** Seite (Willkommen, Impressum …) im Format der Vorlagen */
function hp_page(string $slug): ?array
{
    return q1("SELECT id, slug, titel AS title, inhalt AS body, bild AS image FROM hp_seiten WHERE slug = ? AND veroeffentlicht = 1", [$slug]);
}

/** Anzahl der Musikerinnen und Musiker (Mitgliedsart zählt als aktiv) */
function hp_active_members(): int
{
    return (int)qv("SELECT COUNT(*) FROM mitglieder WHERE mitgliedsart_code IN (SELECT code FROM mitgliedsarten WHERE aktiv = 1 AND gast = 0)");
}

/**
 * Titelbild der Startseite: das in Syncopa festgelegte Bild (Galerien → 🏠), solange es existiert und seine
 * Galerie veröffentlicht ist – sonst das Titelbild der neuesten Galerie.
 */
function hp_startbild(array $galleries): ?array
{
    $id = (int)Homepage::wert('hp_startbild');
    if ($id > 0) {
        $b = q1("SELECT g.slug, g.titel AS title, g.jahr AS year, b.datei AS cover_big, b.fokus_x AS cover_fx, b.fokus_y AS cover_fy
                 FROM hp_galerie_bilder b JOIN hp_galerien g ON g.id = b.galerie_id
                 WHERE b.id = ? AND g.veroeffentlicht = 1", [$id]);
        if ($b) return $b;
    }
    return $galleries[0] ?? null;
}

function seite_start(): void
{
    $galleries = galleries_with_cover('1=1', [], 'LIMIT 7');
    view('home', [
        'title' => '',
        'events' => HomepageTermine::kommende(4),
        'welcome' => hp_page('willkommen'),
        'hero' => hp_startbild($galleries),
        'galleries' => array_slice($galleries, 0, 6),
        'video' => q1('SELECT titel AS title, youtube_id, beschreibung AS description FROM hp_videos ORDER BY sortierung DESC, id DESC LIMIT 1'),
        'stats' => [
            'members' => hp_active_members(),
            'founded' => Homepage::gruendung(),
            'galleries' => (int)qv('SELECT COUNT(*) FROM hp_galerien WHERE veroeffentlicht = 1'),
        ],
        'nav' => 'home',
    ]);
}

function seite_termine(): void
{
    $year = isset($_GET['jahr']) ? (int)$_GET['jahr'] : null;
    $years = HomepageTermine::jahre();
    $events = $year ? HomepageTermine::jahr($year) : HomepageTermine::kommende(200);
    $grouped = [];
    foreach ($events as $ev) {
        $grouped[de_date($ev['starts_at'], 'monthyear')][] = $ev;
    }
    view('events', ['title' => 'Termine', 'grouped' => $grouped, 'years' => $years, 'year' => $year, 'nav' => 'termine']);
}

function seite_termin(string $slug): void
{
    $ev = HomepageTermine::nachSlug($slug);
    if (!$ev) {
        not_found();
    }
    if ($ev['slug'] !== $slug) {
        redirect(url('termin/' . $ev['slug'])); // Titel geändert: auf die aktuelle Adresse
    }
    view('event', ['title' => $ev['title'], 'ev' => $ev, 'nav' => 'termine']);
}

/**
 * Kalender-Abo (iCal). Handys/PCs laden diese Adresse regelmäßig neu und übernehmen dabei
 * neue, geänderte und gelöschte Termine. Die UID je Termin bleibt immer gleich.
 */
function seite_termine_ics(): void
{
    $events = HomepageTermine::seit(date('Y-m-d', strtotime('-1 year')));
    $name = Homepage::vereinsname();
    $esc = fn($s) => str_replace(["\\", ";", ",", "\r", "\n"], ["\\\\", "\;", "\\,", '', "\\n"], (string)$s);
    $utc = fn($lokal) => gmdate('Ymd\THis\Z', strtotime($lokal));
    $domain = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'homepage')) ?: 'homepage';

    $lines = [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Syncopa//Homepage//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'X-WR-CALNAME:' . $esc($name),
        'X-WR-CALDESC:' . $esc('Termine – ' . absolute_url('termine')),
        'X-WR-TIMEZONE:Europe/Vienna',
        'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
        'X-PUBLISHED-TTL:PT1H',
        'BEGIN:VTIMEZONE', 'TZID:Europe/Vienna',
        'BEGIN:DAYLIGHT', 'TZOFFSETFROM:+0100', 'TZOFFSETTO:+0200', 'TZNAME:CEST', 'DTSTART:19700329T020000', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU', 'END:DAYLIGHT',
        'BEGIN:STANDARD', 'TZOFFSETFROM:+0200', 'TZOFFSETTO:+0100', 'TZNAME:CET', 'DTSTART:19701025T030000', 'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU', 'END:STANDARD',
        'END:VTIMEZONE',
    ];
    foreach ($events as $ev) {
        $start = strtotime($ev['starts_at']);
        $allDay = $ev['all_day'] || date('H:i', $start) === '00:00';
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:termin-' . $ev['id'] . '@' . $domain;
        $lines[] = 'DTSTAMP:' . $utc($ev['updated_at']);
        $lines[] = 'CREATED:' . $utc($ev['created_at']);
        $lines[] = 'LAST-MODIFIED:' . $utc($ev['updated_at']);
        $lines[] = 'SEQUENCE:' . max(0, (int)((strtotime($ev['updated_at']) - strtotime($ev['created_at'])) / 60));
        if ($allDay) {
            $end = $ev['ends_at'] && strtotime($ev['ends_at']) > $start ? strtotime($ev['ends_at']) : $start;
            $lines[] = 'DTSTART;VALUE=DATE:' . date('Ymd', $start);
            $lines[] = 'DTEND;VALUE=DATE:' . date('Ymd', strtotime('+1 day', $end));
        } else {
            $end = $ev['ends_at'] && strtotime($ev['ends_at']) > $start ? strtotime($ev['ends_at']) : $start + 7200;
            $lines[] = 'DTSTART;TZID=Europe/Vienna:' . date('Ymd\THis', $start);
            $lines[] = 'DTEND;TZID=Europe/Vienna:' . date('Ymd\THis', $end);
        }
        $lines[] = 'SUMMARY:' . $esc(($ev['abgesagt'] ? 'ABGESAGT: ' : '') . $ev['title']);
        if ($ev['abgesagt']) {
            $lines[] = 'STATUS:CANCELLED';
        }
        if ($ev['location']) {
            $lines[] = 'LOCATION:' . $esc($ev['location']);
        }
        $desc = trim(excerpt(str_replace(['</p>', '<br>', '<br />'], "\n", $ev['description']), 2000));
        $info = trim(($ev['meeting_point'] ? 'Treffpunkt: ' . $ev['meeting_point'] . "\n\n" : '') . ($desc ? $desc . "\n\n" : ''));
        $lines[] = 'DESCRIPTION:' . $esc(($info ? $info . "\n\n" : '') . absolute_url('termin/' . $ev['slug']));
        $lines[] = 'URL:' . absolute_url('termin/' . $ev['slug']);
        if ($ev['category']) {
            $lines[] = 'CATEGORIES:' . $esc($ev['category']);
        }
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';

    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: inline; filename="termine.ics"');
    header('Cache-Control: no-cache, must-revalidate');
    echo implode("\r\n", array_map('ics_fold', $lines)) . "\r\n";
}

/** iCal verlangt max. 75 Byte pro Zeile – längere Zeilen werden umgebrochen (ohne UTF-8-Zeichen zu zerteilen) */
function ics_fold(string $line): string
{
    $out = '';
    $limit = 75;
    while (strlen($line) > $limit) {
        $cut = $limit;
        while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
            $cut--;
        }
        $out .= substr($line, 0, $cut) . "\r\n ";
        $line = substr($line, $cut);
        $limit = 74;
    }
    return $out . $line;
}

/** Anleitung: Kalender am Handy / PC abonnieren */
function seite_kalender_hilfe(): void
{
    $feed = absolute_url('termine.ics');
    $webcal = preg_replace('#^https?://#', 'webcal://', $feed);
    view('calendar-help', [
        'title' => 'Kalender abonnieren',
        'feed' => $feed,
        'webcal' => $webcal,
        'google' => 'https://calendar.google.com/calendar/render?cid=' . rawurlencode($webcal),
        'outlook' => 'https://outlook.live.com/calendar/0/addfromweb?url=' . rawurlencode($feed) . '&name=' . rawurlencode(Homepage::vereinsname()),
        'nav' => 'termine',
    ]);
}

/** Einladung zur WhatsApp-Community und/oder zu Telegram (Links und QR-Codes aus den Einstellungen; ohne Link: 404) */
function seite_whatsapp(): void
{
    $einladungen = WhatsApp::homepageEinladungen();
    if (!$einladungen) {
        not_found();
    }
    foreach ($einladungen as &$e) {
        $e['qr'] = QrCode::svg($e['link'], 'QR-Code: ' . WhatsApp::einladungTitel($e));
    }
    unset($e);
    view('whatsapp', [
        'title' => 'Infos per ' . WhatsApp::homepageEinladungName(),
        'einladungen' => $einladungen,
        'nav' => 'termine',
    ]);
}

function seite_galerien(): void
{
    $year = isset($_GET['jahr']) ? (int)$_GET['jahr'] : null;
    $years = array_map('intval', array_column(q('SELECT DISTINCT jahr FROM hp_galerien WHERE veroeffentlicht = 1 AND jahr IS NOT NULL ORDER BY jahr DESC'), 'jahr'));
    $list = $year ? galleries_with_cover('g.jahr = ?', [$year]) : galleries_with_cover();
    $grouped = [];
    foreach ($list as $g) {
        $grouped[$g['year']][] = $g;
    }
    view('galleries', ['title' => 'Bildergalerien', 'grouped' => $grouped, 'years' => $years, 'year' => $year,
                       'firstYear' => $years ? min($years) : null, 'nav' => 'galerien']);
}

function seite_galerie(string $slug): void
{
    $g = q1('SELECT id, slug, titel AS title, jahr AS year, datum AS event_date, beschreibung AS description FROM hp_galerien WHERE slug = ? AND veroeffentlicht = 1', [$slug]);
    if (!$g) {
        not_found();
    }
    $images = q('SELECT id, datei AS file, vorschau AS thumb, breite AS width, hoehe AS height, beschriftung AS caption
                 FROM hp_galerie_bilder WHERE galerie_id = ? ORDER BY sortierung, id', [$g['id']]);
    $all = array_column(galleries_with_cover(), 'title', 'slug');
    $slugs = array_keys($all);
    $pos = array_search($slug, $slugs, true);
    $prev = $pos !== false && $pos > 0 ? ['slug' => $slugs[$pos - 1], 'title' => $all[$slugs[$pos - 1]]] : null;
    $next = $pos !== false && $pos < count($slugs) - 1 ? ['slug' => $slugs[$pos + 1], 'title' => $all[$slugs[$pos + 1]]] : null;
    view('gallery', ['title' => $g['title'], 'g' => $g, 'images' => $images, 'prev' => $prev, 'next' => $next, 'nav' => 'galerien']);
}

function seite_chronik(): void
{
    view('chronicle', [
        'title' => 'Chronik',
        'entries' => q('SELECT id, jahr AS year, inhalt AS body, bild AS image FROM hp_chronik ORDER BY sortierung, jahr, id'),
        'nav' => 'verein',
    ]);
}

function seite_videos(): void
{
    view('videos', ['title' => 'Videos', 'videos' => q('SELECT titel AS title, youtube_id, beschreibung AS description FROM hp_videos ORDER BY sortierung DESC, id DESC'), 'nav' => 'medien']);
}

function seite_aufnahmen(): void
{
    $grouped = [];
    foreach (q('SELECT titel AS title, album, datei AS file FROM hp_aufnahmen ORDER BY album DESC, sortierung, id') as $r) {
        $grouped[$r['album'] ?: 'Aufnahmen'][] = $r;
    }
    view('recordings', ['title' => 'Aufnahmen', 'grouped' => $grouped, 'nav' => 'medien']);
}

function seite_inhalt(string $slug): void
{
    $page = hp_page($slug);
    if (!$page) {
        not_found();
    }
    view('page', ['title' => $page['title'], 'page' => $page, 'nav' => '']);
}

function seite_mitglieder(): void
{
    $d = HomepageMusiker::daten();
    if (!$d['vorstand'] && !array_filter($d['register'], fn($r) => $r['mitglieder'])) {
        not_found();
    }
    view('members', [
        'title' => 'Mitglieder',
        'board' => $d['vorstand'],
        'registers' => $d['register'],
        'ansicht' => Homepage::wert('hp_musiker_ansicht') === 'einzeln' ? 'einzeln' : 'register',
        'nav' => 'verein',
    ]);
}

/** Name „Vorname Nachname“ (Großbuchstaben aus dem BMV werden normal geschrieben) */
function member_name(array $m): string
{
    return HomepageMusiker::vollerName($m);
}

/** Initialen für Platzhalter-Bild */
function initials(array $m): string
{
    return mb_strtoupper(mb_substr(HomepageMusiker::name($m['vorname']), 0, 1) . mb_substr(HomepageMusiker::name($m['nachname']), 0, 1));
}

/** Homepage-Foto eines Mitglieds (nur das eigens hinterlegte, nie das BMV-Foto) */
function member_photo(array $m): string
{
    return !empty($m['homepage_foto']) && Homepage::datei($m['homepage_foto']) ? upload_url($m['homepage_foto']) : '';
}
