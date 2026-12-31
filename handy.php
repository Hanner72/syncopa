<?php
// handy.php – öffentliche Seite fürs Handy (ohne Anmeldung, nur mit gültigem Link aus mail_handy.php):
// iPhone/iPad/Mac: Einrichtungsprofil laden; Android: Anleitung mit allen Werten zum Kopieren.
require_once 'config.php';
require_once 'includes.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$token = (string)($_GET['t'] ?? '');
$l = MailHandy::nachToken($token);
$verein = Database::getInstance()->fetchOne("SELECT wert FROM einstellungen WHERE schluessel = 'verein_name'")['wert'] ?? 'Syncopa';

if ($l && !empty($_GET['profil'])) {
    $dateiname = preg_replace('/[^a-z0-9._-]+/i', '_', $l['email']) . '.mobileconfig';
    header('Content-Type: application/x-apple-aspen-config');
    header('Content-Disposition: attachment; filename="' . $dateiname . '"');
    echo MailHandy::mobileconfig($l, $verein);
    exit;
}
if (!$l) http_response_code(404);

$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$apple = (bool)preg_match('/iPhone|iPad|iPod|Macintosh/i', $ua);
$e = $l ? MailHandy::einstellungen($l) : null;
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

/** Eine Zeile mit Wert und Kopierknopf */
$zeile = function (string $name, string $wert, bool $kopieren = true) use ($h) {
    return '<div class="wert"><span class="name">' . $h($name) . '</span><span class="inhalt">' . $h($wert) . '</span>'
        . ($kopieren ? '<button type="button" class="kopieren" data-wert="' . $h($wert) . '">Kopieren</button>' : '') . '</div>';
};
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo $l ? 'E-Mail einrichten' : 'Link abgelaufen'; ?> – <?php echo $h($verein); ?></title>
<style>
    :root { --blau: #4471A3; --text: #1d2733; --grau: #5b6878; --linie: #e3e8ef; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #eef2f7; font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: var(--text); padding: 16px; font-size: 16px; line-height: 1.45; }
    .karte { background: #fff; border-radius: 14px; box-shadow: 0 6px 24px rgba(0,0,0,.07); padding: 20px; max-width: 560px; margin: 0 auto 16px; }
    .verein { font-size: 12px; color: var(--grau); letter-spacing: .05em; text-transform: uppercase; }
    h1 { font-size: 21px; margin: 8px 0 2px; }
    h2 { font-size: 18px; margin: 0 0 12px; }
    .adresse { color: var(--grau); word-break: break-all; }
    .knopf { display: block; text-align: center; background: var(--blau); color: #fff; text-decoration: none; padding: 15px; border-radius: 10px; font-weight: 600; font-size: 17px; margin: 14px 0; border: 0; width: 100%; }
    .wahl { display: flex; gap: 8px; margin-top: 14px; }
    .wahl a { flex: 1; text-align: center; padding: 10px; border-radius: 10px; border: 1px solid var(--linie); color: var(--text); text-decoration: none; font-weight: 600; }
    .wahl a.aktiv { border-color: var(--blau); background: #eaf1f9; color: var(--blau); }
    ol { padding-left: 22px; margin: 0; }
    ol > li { margin-bottom: 14px; }
    .wert { display: flex; align-items: center; gap: 8px; border: 1px solid var(--linie); border-radius: 8px; padding: 8px 10px; margin-top: 6px; }
    .wert .name { color: var(--grau); font-size: 13px; min-width: 96px; }
    .wert .inhalt { flex: 1; font-weight: 600; word-break: break-all; }
    .kopieren { border: 1px solid var(--blau); color: var(--blau); background: #fff; border-radius: 6px; padding: 5px 9px; font-size: 13px; }
    .kopieren.ok { background: #2e7d32; border-color: #2e7d32; color: #fff; }
    .hinweis { background: #fff8e1; border-radius: 8px; padding: 10px 12px; font-size: 14px; margin-top: 12px; }
    .klein { font-size: 14px; color: var(--grau); }
    .versteckt { display: none; }
    em { font-style: normal; font-weight: 600; }
</style>
</head>
<body>
<?php if (!$l): ?>
<div class="karte" style="text-align:center">
    <div class="verein"><?php echo $h($verein); ?></div>
    <div style="font-size:42px">⌛</div>
    <h1>Link abgelaufen</h1>
    <p class="klein">Der Link ist nicht mehr gültig. Bitte in Syncopa beim Postfach unter „Aufs Handy“ einen neuen QR-Code erstellen.</p>
</div>
<?php else: ?>
<div class="karte">
    <div class="verein"><?php echo $h($verein); ?></div>
    <h1>📱 E-Mail am Handy einrichten</h1>
    <div class="adresse"><?php echo $h($l['email']); ?></div>
    <div class="wahl">
        <a href="#apple" data-geraet="apple" class="<?php echo $apple ? 'aktiv' : ''; ?>"> iPhone / iPad</a>
        <a href="#android" data-geraet="android" class="<?php echo $apple ? '' : 'aktiv'; ?>">Android</a>
    </div>
</div>

<!-- iPhone / iPad -->
<div class="karte <?php echo $apple ? '' : 'versteckt'; ?>" id="apple">
    <h2>iPhone / iPad</h2>
    <ol>
        <li>Auf <em>Profil laden</em> tippen und bei der Frage <em>Zulassen</em> wählen.
            <a class="knopf" href="handy.php?t=<?php echo $h($token); ?>&amp;profil=1">Profil laden</a>
        </li>
        <li>Die App <em>Einstellungen</em> öffnen. Ganz oben steht <em>Profil geladen</em> – antippen.</li>
        <li>Oben rechts <em>Installieren</em> tippen, den Code des iPhones eingeben und noch einmal <em>Installieren</em>.
            <div class="klein">Der Hinweis „Nicht überprüft“ ist normal.</div>
        </li>
        <?php if ($l['passwort'] === null): ?>
        <li>Das iPhone fragt nach dem <em>Passwort</em> des Postfachs – eintippen.</li>
        <?php endif; ?>
        <li><em>Fertig</em> tippen. Die Mails sind jetzt in der App <em>Mail</em>.</li>
    </ol>
    <div class="hinweis">Entfernen geht jederzeit unter Einstellungen → Allgemein → VPN und Geräteverwaltung.</div>
</div>

<!-- Android -->
<div class="karte <?php echo $apple ? 'versteckt' : ''; ?>" id="android">
    <h2>Android (Gmail-App)</h2>
    <ol>
        <li>Die App <em>Gmail</em> öffnen. Oben rechts auf das <em>Profilbild</em> (oder ☰ → Einstellungen) tippen →
            <em>Weiteres Konto hinzufügen</em> → <em>Sonstige</em>.</li>
        <li>Die E-Mail-Adresse eintragen und <em>Manuell einrichten</em> tippen:
            <?php echo $zeile('E-Mail', $l['email']); ?>
        </li>
        <li>Kontotyp <em>Privat (IMAP)</em> wählen.</li>
        <li>Das Passwort eintragen:
            <?php if ($l['passwort'] !== null): ?>
            <div class="wert"><span class="name">Passwort</span><span class="inhalt" id="pw" data-pw="<?php echo $h($l['passwort']); ?>">••••••••</span>
                <button type="button" class="kopieren" id="pwZeigen">Zeigen</button>
                <button type="button" class="kopieren" data-wert="<?php echo $h($l['passwort']); ?>">Kopieren</button></div>
            <?php else: ?>
            <div class="klein">(das Passwort des Postfachs – es wurde nicht mitgeliefert)</div>
            <?php endif; ?>
        </li>
        <li><em>Eingangsserver</em> – so eintragen:
            <?php echo $zeile('Benutzername', $e['eingang']['Benutzername']); ?>
            <?php echo $zeile('Server', $e['eingang']['Server']); ?>
            <div class="klein" style="margin-top:6px">Falls gefragt (bei „Erweitert“):</div>
            <?php echo $zeile('Port', $e['eingang']['Port'], false); ?>
            <?php echo $zeile('Sicherheit', $e['eingang']['Sicherheit'], false); ?>
        </li>
        <li><em>Ausgangsserver</em> – <em>Anmeldung erforderlich</em> eingeschaltet lassen:
            <?php echo $zeile('Benutzername', $e['eingang']['Benutzername']); ?>
            <?php echo $zeile('SMTP-Server', $e['ausgang']['Server']); ?>
            <?php echo $zeile('Port', $e['ausgang']['Port'], false); ?>
            <?php echo $zeile('Sicherheit', $e['ausgang']['Sicherheit'], false); ?>
        </li>
        <li>Bei den Kontooptionen <em>Weiter</em> tippen, einen Namen vergeben – fertig.</li>
    </ol>
    <div class="hinweis"><strong>Samsung E-Mail</strong> und andere Mail-Apps fragen dieselben Werte ab: „Manuelle Einrichtung“ → „IMAP-Konto“.</div>
</div>
<p class="klein" style="text-align:center">Dieser Link ist nur kurz gültig. Bitte nicht weitergeben.</p>

<script>
document.querySelectorAll('[data-geraet]').forEach(a => a.addEventListener('click', ev => {
    ev.preventDefault();
    document.querySelectorAll('[data-geraet]').forEach(b => b.classList.toggle('aktiv', b === a));
    document.getElementById('apple').classList.toggle('versteckt', a.dataset.geraet !== 'apple');
    document.getElementById('android').classList.toggle('versteckt', a.dataset.geraet !== 'android');
}));
document.querySelectorAll('button.kopieren[data-wert]').forEach(k => k.addEventListener('click', () => {
    const fertig = () => { k.classList.add('ok'); k.textContent = '✓ Kopiert'; setTimeout(() => { k.classList.remove('ok'); k.textContent = 'Kopieren'; }, 1800); };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(k.dataset.wert).then(fertig).catch(() => alert(k.dataset.wert));
    } else {
        const t = document.createElement('textarea'); t.value = k.dataset.wert; document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); fertig(); } catch (e) { alert(k.dataset.wert); } t.remove();
    }
}));
const pwZeigen = document.getElementById('pwZeigen');
if (pwZeigen) pwZeigen.addEventListener('click', () => {
    const pw = document.getElementById('pw');
    const offen = pw.textContent !== '••••••••';
    pw.textContent = offen ? '••••••••' : pw.dataset.pw;
    pwZeigen.textContent = offen ? 'Zeigen' : 'Verbergen';
});
</script>
<?php endif; ?>
</body>
</html>
