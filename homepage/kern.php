<?php
/**
 * Kern der Homepage: Router, Adressen, Vorlagen und kleine Helfer.
 * Daten kommen aus der Syncopa-Datenbank (Database), Einstellungen aus Homepage::wert().
 */
defined('APP') or exit;

/* ------------------------------------------------------------------ */
/*  Datenbank                                                          */
/* ------------------------------------------------------------------ */

/** Mehrere Zeilen holen */
function q(string $sql, array $params = []): array
{
    return Database::getInstance()->fetchAll($sql, $params);
}

/** Eine Zeile holen (oder null) */
function q1(string $sql, array $params = []): ?array
{
    $row = Database::getInstance()->fetchOne($sql, $params);
    return $row ?: null;
}

/** Einzelnen Wert holen */
function qv(string $sql, array $params = [])
{
    $row = Database::getInstance()->fetchOne($sql, $params);
    return $row ? reset($row) : null;
}

/* ------------------------------------------------------------------ */
/*  Router                                                             */
/* ------------------------------------------------------------------ */

$GLOBALS['routes'] = [];

/** Route registrieren, z.B. route('GET', '/galerie/{slug}', 'seite_galerie') */
function route(string $method, string $pattern, callable $handler): void
{
    $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($pattern, '/')) . '/?$#u';
    $GLOBALS['routes'][] = [$method, $regex, $handler];
}

function current_path(): string
{
    $uri = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $path = substr($uri, strlen(base_path()));
    if (str_starts_with($path, '/index.php')) {
        $path = substr($path, 10);
    }
    return '/' . trim((string)$path, '/');
}

function dispatch(): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'HEAD') {
        $method = 'GET'; // Kopfabfragen (z.B. von Kalender-Diensten) wie GET behandeln
    }
    $path = current_path();
    if ($path === '/') {
        $path = '';
    }
    foreach ($GLOBALS['routes'] as [$m, $regex, $handler]) {
        if (($m === $method || $m === 'ANY') && preg_match($regex, $path, $match)) {
            $params = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);
            $handler(...$params);
            return;
        }
    }
    not_found();
}

function not_found(): void
{
    http_response_code(404);
    view('404', ['title' => 'Seite nicht gefunden']);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Adressen                                                           */
/* ------------------------------------------------------------------ */

/** Basis-Pfad der Homepage (Ordner des Starters), z.B. "" oder "/verein" */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    }
    return $base;
}

/** Adresse des Syncopa-Ordners, z.B. "/app" */
function syncopa_path(): string
{
    // Syncopa auf eigener Domain bzw. in einem anderen Ordner: feste Adresse aus dem Starter
    if (defined('HP_SYNCOPA_URL')) return rtrim(HP_SYNCOPA_URL, '/');
    return base_path() . '/' . trim(HP_APP_ORDNER, '/');
}

/**
 * Schöne Adressen (/termine) gibt es nur, wenn der Server die .htaccess des Starters beachtet –
 * sie setzt dafür HP_SCHOEN. Sonst lauten die Adressen /index.php/termine (funktioniert überall).
 */
function pretty_urls(): bool
{
    return !empty($_SERVER['HP_SCHOEN']) || !empty($_SERVER['REDIRECT_HP_SCHOEN']) || getenv('HP_SCHOEN');
}

/** Link zu einer Seite der Homepage */
function url(string $path = '', array $query = []): string
{
    $path = ltrim($path, '/');
    $prefix = base_path() . '/' . ($path !== '' && !pretty_urls() ? 'index.php/' : '');
    $u = $prefix . ($path === '' ? '' : implode('/', array_map('rawurlencode', explode('/', $path))));
    return $query ? $u . '?' . http_build_query($query) : $u;
}

/** Vollständige Adresse inkl. https://domain (für Kalender-Abos u. ä.) */
function absolute_url(string $path = '', array $query = []): string
{
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return ($https ? 'https' : 'http') . '://' . $host . url($path, $query);
}

/** Datei aus Syncopa (assets/homepage/…) mit Versionskennung */
function asset(string $file): string
{
    $file = ltrim($file, '/');
    $full = HP_SYNCOPA . '/' . $file;
    $v = is_file($full) ? '?v=' . filemtime($full) : '';
    return syncopa_path() . '/' . implode('/', array_map('rawurlencode', explode('/', $file))) . $v;
}

/** Schriften der Homepage: Dateiname => [Familie, Stärke] */
const HP_SCHRIFTEN = [
    'barlow-condensed-600.woff2' => ['Barlow Condensed', '600'],
    'barlow-condensed-700.woff2' => ['Barlow Condensed', '700'],
    'inter.woff2'                => ['Inter', '100 900'],
];

/**
 * @font-face für die Schriften. Liegt Syncopa auf einer anderen Domain, kommen sie über /schrift/… von der
 * Homepage selbst – Browser laden Schriften von fremden Domains nur mit CORS-Freigabe, die nicht jeder Server sendet.
 */
function schriften_css(): string
{
    $css = '';
    foreach (HP_SCHRIFTEN as $datei => [$familie, $staerke]) {
        $pfad = HP_SYNCOPA . '/assets/homepage/fonts/' . $datei;
        $adresse = defined('HP_SYNCOPA_URL')
            ? url('schrift/' . $datei) . (is_file($pfad) ? '?v=' . filemtime($pfad) : '')
            : asset('assets/homepage/fonts/' . $datei);
        $css .= '@font-face{font-family:"' . $familie . '";src:url("' . $adresse . '") format("woff2");font-weight:' . $staerke . ';font-display:swap}';
    }
    return $css;
}

/** Adresse einer hochgeladenen Datei (Pfad unter uploads/, z.B. "homepage/galerien/3/x.jpg") */
function upload_url(?string $file): string
{
    if (!$file || str_contains($file, '..')) return '';
    return syncopa_path() . '/uploads/' . implode('/', array_map('rawurlencode', explode('/', ltrim($file, '/'))));
}

/** Link zur Verwaltung (Syncopa) */
function app_url(): string
{
    $ziel = trim(Homepage::wert('hp_app_url'));
    if (preg_match('#^https?://#i', $ziel)) return $ziel;
    if (defined('HP_SYNCOPA_URL')) return syncopa_path() . '/';
    return base_path() . '/' . ltrim($ziel !== '' ? $ziel : HP_APP_ORDNER . '/', '/');
}

function redirect(string $to): void
{
    header('Location: ' . (str_starts_with($to, 'http') || str_starts_with($to, '/') ? $to : url($to)));
    exit;
}

/** Vereinslogo (Einstellung, sonst das Syncopa-Logo) */
function site_logo(): string
{
    $logo = Homepage::wert('hp_logo');
    if ($logo && ($pfad = Homepage::datei($logo))) {
        return upload_url($logo) . '?v=' . filemtime($pfad);
    }
    return asset('assets/logo.png');
}

/* ------------------------------------------------------------------ */
/*  Ausgabe / Vorlagen                                                 */
/* ------------------------------------------------------------------ */

/** HTML-sicher ausgeben */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Vorlage aus homepage/views rendern. Layout wird automatisch drumherum gelegt. */
function view(string $name, array $data = [], ?string $layout = 'layout'): void
{
    $content = render($name, $data);
    echo $layout ? render($layout, $data + ['content' => $content]) : $content;
}

function render(string $name, array $data = []): string
{
    extract($data);
    ob_start();
    include __DIR__ . '/views/' . $name . '.php';
    return ob_get_clean();
}

/** Inhalte aus dem Editor ausgeben (Bildpfade „uploads/…“ → Syncopa-Uploads) */
function html_out(?string $html): string
{
    return HomepageHtml::ausgeben($html, syncopa_path() . '/uploads/');
}

/* ------------------------------------------------------------------ */
/*  Text & Datum                                                       */
/* ------------------------------------------------------------------ */

const WOCHENTAGE = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
const MONATE = [1 => 'Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

/** Datum auf Deutsch formatieren. Formate: long, short, day, month, monthyear, weekday, time */
function de_date(?string $date, string $format = 'long'): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime($date);
    return match ($format) {
        'long' => WOCHENTAGE[date('w', $ts)] . ', ' . date('j', $ts) . '. ' . MONATE[(int)date('n', $ts)] . ' ' . date('Y', $ts),
        'short' => date('d.m.Y', $ts),
        'day' => date('j', $ts),
        'month' => mb_substr(MONATE[(int)date('n', $ts)], 0, 3),
        'monthyear' => MONATE[(int)date('n', $ts)] . ' ' . date('Y', $ts),
        'weekday' => WOCHENTAGE[date('w', $ts)],
        'time' => date('H:i', $ts),
        default => date($format, $ts),
    };
}

/** Uhrzeit nur anzeigen, wenn sie gesetzt ist (00:00 = ganztägig) */
function event_time(array $ev): string
{
    $t = de_date($ev['starts_at'], 'time');
    if ($ev['all_day'] || $t === '00:00') {
        return '';
    }
    $end = $ev['ends_at'] ? de_date($ev['ends_at'], 'time') : '';
    return $t . ($end && $end !== $t && $end !== '00:00' ? ' – ' . $end : '') . ' Uhr';
}

/** Kurztext aus HTML */
function excerpt(?string $html, int $len = 160): string
{
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$html), ENT_QUOTES, 'UTF-8')));
    return mb_strlen($text) > $len ? mb_substr($text, 0, $len - 1) . '…' : $text;
}

/** style-Attribut für den Bildausschnitt (Mittelpunkt bleibt beim Beschneiden sichtbar) */
function focus_style($x, $y): string
{
    if ($x === null || $y === null || $x === '' || $y === '') {
        return '';
    }
    return ' style="object-position: ' . max(0, min(100, (int)$x)) . '% ' . max(0, min(100, (int)$y)) . '%"';
}
