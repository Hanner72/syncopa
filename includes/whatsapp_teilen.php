<?php
// includes/whatsapp_teilen.php – Teilen-Fenster für WhatsApp und Telegram (einmal je Seite einbinden, nach dem Footer)
// Öffnen per JS: whatsappTeilen({quelle, id}[, anlass[, dienst]]) lädt die Texte über die API, oder whatsappTeilen(daten) mit fertigen Daten
// (Format wie WhatsApp::fensterDaten), oder whatsappTeilen({quelle: 'frei', texte: {frei: '…'}, texte_tg: {frei: '…'}}).
// Knöpfe mit data-whatsapp-quelle / data-whatsapp-id / optional data-whatsapp-anlass / data-whatsapp-dienst öffnen das Fenster automatisch.
// WhatsApp: Text öffnen bzw. kopieren und Gruppe öffnen (von Hand senden). Telegram: der Bot sendet direkt.
if (!WhatsApp::darfTeilen()) return;
$waDienste = WhatsApp::dienste();
$waMitWa = in_array('whatsapp', $waDienste, true);
$waMitTg = in_array('telegram', $waDienste, true);
?>
<div class="modal fade" id="waFenster" tabindex="-1" aria-labelledby="waTitel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="waTitel">Teilen</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
            </div>
            <div class="modal-body">
                <?php if (count($waDienste) === 2): ?>
                <div class="btn-group mb-3" role="group" aria-label="Dienst" id="waDienste">
                    <input type="radio" class="btn-check" name="wa_dienst" id="wa-dienst-whatsapp" value="whatsapp">
                    <label class="btn btn-outline-success" for="wa-dienst-whatsapp"><i class="bi bi-whatsapp"></i> WhatsApp</label>
                    <input type="radio" class="btn-check" name="wa_dienst" id="wa-dienst-telegram" value="telegram">
                    <label class="btn btn-outline-primary" for="wa-dienst-telegram"><i class="bi bi-telegram"></i> Telegram</label>
                </div>
                <?php endif; ?>
                <div class="d-flex flex-wrap gap-2 align-items-center mb-3" id="waAnlaesse" role="group" aria-label="Anlass">
                    <?php foreach (WhatsApp::ANLAESSE as $schluessel => $name): ?>
                    <input type="radio" class="btn-check" name="wa_anlass" id="wa-anlass-<?php echo $schluessel; ?>" value="<?php echo $schluessel; ?>">
                    <label class="btn btn-sm btn-outline-secondary" for="wa-anlass-<?php echo $schluessel; ?>"><?php echo htmlspecialchars($name); ?></label>
                    <?php endforeach; ?>
                </div>
                <?php if ($waMitWa): ?>
                <div id="waBereich">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <label for="waGruppe" class="form-label mb-0"><i class="bi bi-send"></i> Senden an</label>
                    <select class="form-select form-select-sm w-auto" id="waGruppe">
                        <?php foreach (WhatsApp::gruppenListe() as $waG): ?>
                        <option value="<?php echo htmlspecialchars($waG['name']); ?>" data-link="<?php echo htmlspecialchars((string)$waG['link']); ?>" data-community="<?php echo !empty($waG['community']) ? '1' : ''; ?>"><?php echo htmlspecialchars($waG['name']); ?></option>
                        <?php endforeach; ?>
                        <option value="" data-link="">Anderer Chat (in WhatsApp wählen)</option>
                    </select>
                    <?php if (WhatsApp::hinweis() !== ''): ?><span class="text-muted small"><?php echo htmlspecialchars(WhatsApp::hinweis()); ?></span><?php endif; ?>
                </div>
                <div class="small mb-3" id="waGruppeInfo"></div>
                </div>
                <?php endif; ?>
                <?php if ($waMitTg): ?>
                <div id="tgBereich" class="d-none">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <label for="tgZiel" class="form-label mb-0"><i class="bi bi-send"></i> Senden an</label>
                        <select class="form-select form-select-sm w-auto" id="tgZiel">
                            <?php foreach (Telegram::ziele() as $tgZ): ?>
                            <option value="<?php echo htmlspecialchars($tgZ['name']); ?>" data-einladung="<?php echo $tgZ['einladung'] ? '1' : ''; ?>"><?php echo htmlspecialchars($tgZ['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="text-muted small">Der Telegram-Bot sendet die Nachricht sofort – kein Kopieren nötig.</span>
                    </div>
                    <div class="small text-muted mb-3 d-none" id="tgZielInfo"></div>
                </div>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="waText" class="form-label">Nachricht <span class="text-muted small">(änderbar)</span></label>
                        <textarea class="form-control" id="waText" rows="14" style="font-size:13px"></textarea>
                        <div class="form-text"><code>*fett*</code> · <code>_kursiv_</code> · <span id="waZeichen">0</span> Zeichen</div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-label">Vorschau</div>
                        <div class="wa-vorschau"><div class="wa-blase" id="waVorschau"></div></div>
                    </div>
                </div>
                <div class="small text-muted mt-2" id="waGeteilt"></div>
            </div>
            <div class="modal-footer flex-wrap gap-2">
                <button type="button" class="btn btn-outline-secondary" id="waKopieren"><i class="bi bi-clipboard"></i> Text kopieren</button>
                <button type="button" class="btn btn-outline-primary d-none" id="waTeilen"><i class="bi bi-share"></i> Teilen …</button>
                <?php if ($waMitWa): ?>
                <a href="#" class="btn btn-outline-success wa-nur" id="waOeffnen" target="_blank" rel="noopener" title="WhatsApp mit dem Text öffnen – den Chat wählst du dort"><i class="bi bi-whatsapp"></i> Mit Text öffnen</a>
                <a href="#" class="btn btn-success d-none" id="waGruppeOeffnen" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> Text kopieren &amp; Gruppe öffnen</a>
                <?php endif; ?>
                <?php if ($waMitTg): ?>
                <button type="button" class="btn btn-primary d-none" id="tgSenden"><i class="bi bi-telegram"></i> An Telegram senden</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<style>
.wa-vorschau { background: #efeae2; border-radius: 8px; padding: 12px; min-height: 100%; max-height: 360px; overflow: auto; }
[data-theme="dark"] .wa-vorschau { background: #0b141a; }
.wa-blase { background: #d9fdd3; color: #111b21; border-radius: 8px; padding: 8px 10px; font-size: 14px; line-height: 1.4; white-space: pre-wrap; word-break: break-word; box-shadow: 0 1px .5px rgba(0,0,0,.13); }
[data-theme="dark"] .wa-blase { background: #005c4b; color: #e9edef; }
</style>
<script>
(function () {
    var fenster = document.getElementById('waFenster');
    if (!fenster) return;
    var feld = document.getElementById('waText'), vorschau = document.getElementById('waVorschau'), oeffnen = document.getElementById('waOeffnen'),
        teilen = document.getElementById('waTeilen'), zaehler = document.getElementById('waZeichen'), anlaesse = document.getElementById('waAnlaesse');
    var daten = null, bearbeitet = {}, aktuell = 'ankuendigung';
    var DIENSTE = <?php echo json_encode($waDienste); ?>, dienst = DIENSTE[0];
    var tgBereich = document.getElementById('tgBereich'), waBereich = document.getElementById('waBereich'), tgZiel = document.getElementById('tgZiel'), tgSenden = document.getElementById('tgSenden');
    // Am PC WhatsApp Web verwenden (Einstellung), am Handy immer die App
    var WEB = <?php echo json_encode(WhatsApp::oeffnenMit() === 'web'); ?> && !/Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
    var ZIEL = WEB ? 'whatsappweb' : '_blank';   // ein fester Tab: WhatsApp Web wird wiederverwendet statt jedes Mal neu
    function gruppenUrl(link) {
        var m = /^https:\/\/chat\.whatsapp\.com\/([A-Za-z0-9_-]+)\/?$/.exec(link || '');
        return WEB && m ? 'https://web.whatsapp.com/accept?code=' + m[1] : link;
    }
    var EINST_URL = <?php echo json_encode(Session::isAdmin() ? 'einstellungen.php#whatsapp' : ''); ?>;
    var gruppeWahl = document.getElementById('waGruppe'), gruppeInfo = document.getElementById('waGruppeInfo'), gruppeOeffnen = document.getElementById('waGruppeOeffnen');
    function gruppeAnzeigen() {
        if (!gruppeWahl) return;
        var o = gruppeWahl.selectedOptions[0], link = o ? o.dataset.link : '';
        gruppeOeffnen.classList.toggle('d-none', !link);
        oeffnen.classList.toggle('btn-success', !link);
        oeffnen.classList.toggle('btn-outline-success', !!link);
        if (link) gruppeOeffnen.href = gruppenUrl(link);
        oeffnen.target = gruppeOeffnen.target = ZIEL;
        gruppeInfo.className = 'small mb-3 ' + (link ? 'text-success' : (o && o.value ? 'text-warning-emphasis' : 'text-muted'));
        gruppeInfo.innerHTML = link
            ? '<i class="bi bi-info-circle"></i> Der Text wird kopiert und ' + (o.dataset.community ? 'die Community' : 'die Gruppe') + ' geöffnet' + (o.dataset.community ? ' (dort „' + esc(o.value) + '“ antippen)' : '') + '. ' + (WEB ? 'Dann <strong>Strg+V</strong> → Enter.' : 'Ins Eingabefeld lange tippen → <strong>Einfügen</strong> → Senden.')
            : '<i class="bi bi-info-circle"></i> ' + (o && o.value ? 'Für „' + esc(o.value) + '“ ist kein Gruppenlink eingetragen, darum fragt WhatsApp nach dem Chat. Mit Gruppenlink öffnet sich die Gruppe direkt' + (EINST_URL ? ' – <a href="' + EINST_URL + '">jetzt eintragen</a>' : ' (Einstellungen → WhatsApp)') + '. ' : '') + 'WhatsApp fragt nach dem Chat – ' + (o && o.value ? 'dort „' + esc(o.value) + '“ wählen.' : 'dort den gewünschten Chat wählen.');
    }
    if (gruppeWahl) gruppeWahl.addEventListener('change', gruppeAnzeigen);

    function esc(s) { return s.replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    // WhatsApp-Format nachbilden: *fett*, _kursiv_, ~durch~, Links
    function format(text) {
        var h = esc(text);
        h = h.replace(/(^|[\s(])\*([^*\n]+)\*(?=$|[\s.,!?:;)])/g, '$1<strong>$2</strong>');
        h = h.replace(/(^|[\s(])_([^_\n]+)_(?=$|[\s.,!?:;)])/g, '$1<em>$2</em>');
        h = h.replace(/(^|[\s(])~([^~\n]+)~(?=$|[\s.,!?:;)])/g, '$1<s>$2</s>');
        h = h.replace(/(https?:\/\/[^\s<]+)/g, '<span class="text-decoration-underline text-primary">$1</span>');
        return h;
    }
    function aktualisieren() {
        vorschau.innerHTML = format(feld.value);
        zaehler.textContent = feld.value.length + (dienst === 'telegram' && feld.value.length > 4000 ? ' (Telegram: höchstens 4096)' : '');
        if (oeffnen) oeffnen.href = (WEB ? 'https://web.whatsapp.com/send?text=' : 'https://wa.me/?text=') + encodeURIComponent(feld.value);
    }
    function texte() { return dienst === 'telegram' && daten.texte_tg ? daten.texte_tg : daten.texte; }
    // Telegram: Einladungslink je Ziel (Einstellungen → Telegram) – Zeile anhängen bzw. entfernen
    var TG_EINLADUNG = <?php echo json_encode($waMitTg ? Telegram::einladungZeile() : '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
    var tgZielInfo = document.getElementById('tgZielInfo');
    function tgEinladungAnpassen() {
        if (dienst !== 'telegram' || !tgZiel) return;
        var o = tgZiel.selectedOptions[0], mit = !!(o && o.dataset.einladung && TG_EINLADUNG);
        if (TG_EINLADUNG) {
            var t = feld.value.replace(/\s+$/, '');
            var hat = t.slice(-TG_EINLADUNG.length) === TG_EINLADUNG;
            if (mit && !hat && t.indexOf(TG_EINLADUNG.trim()) < 0) feld.value = t + TG_EINLADUNG;
            if (!mit && hat) feld.value = t.slice(0, -TG_EINLADUNG.length);
        }
        var bekommt = (daten && daten.erinnerung_tg) || [];
        tgZielInfo.classList.toggle('d-none', !(daten && daten.quelle !== 'frei'));
        tgZielInfo.textContent = bekommt.length
            ? 'Erinnerungen für diese Termin-Art gehen an: ' + bekommt.join(', ') + '.'
            : 'Für diese Termin-Art ist bei keinem Ziel „Erinnerungen“ angehakt.';
        aktualisieren();
    }
    function anlassWaehlen(a) {
        var t = texte();
        if (!t[a]) a = Object.keys(t)[0];
        aktuell = a;
        var k = dienst + ':' + a;
        feld.value = bearbeitet[k] !== undefined ? bearbeitet[k] : t[a];
        var r = document.getElementById('wa-anlass-' + a);
        if (r) r.checked = true;
        aktualisieren();
        tgEinladungAnpassen();
    }
    // WhatsApp oder Telegram: Bereiche und Knöpfe umschalten
    function dienstWaehlen(neu) {
        if (DIENSTE.indexOf(neu) < 0) neu = DIENSTE[0];
        dienst = neu;
        var tg = dienst === 'telegram';
        if (waBereich) waBereich.classList.toggle('d-none', tg);
        if (tgBereich) tgBereich.classList.toggle('d-none', !tg);
        if (oeffnen) oeffnen.classList.toggle('d-none', tg);
        if (gruppeOeffnen) { if (tg) gruppeOeffnen.classList.add('d-none'); else gruppeAnzeigen(); }
        if (tgSenden) tgSenden.classList.toggle('d-none', !tg);
        var r = document.getElementById('wa-dienst-' + dienst);
        if (r) r.checked = true;
        var frei = daten && daten.quelle === 'frei';
        document.getElementById('waTitel').innerHTML = '<i class="bi ' + (tg ? 'bi-telegram text-primary' : 'bi-whatsapp text-success') + '"></i> '
            + esc(frei ? 'Freie Nachricht' : ((daten && daten.titel) || 'Teilen')) + ' <span class="text-muted small">– ' + (tg ? 'Telegram' : 'WhatsApp') + '</span>';
    }
    var dienstWahl = document.getElementById('waDienste');
    if (dienstWahl) dienstWahl.addEventListener('change', function (e) {
        if (e.target.name !== 'wa_dienst') return;
        bearbeitet[dienst + ':' + aktuell] = feld.value;
        dienstWaehlen(e.target.value);
        anlassWaehlen(aktuell);
    });

    function anzeigen(d, anlass, gewuenscht) {
        daten = d; bearbeitet = {};
        var frei = d.quelle === 'frei';
        anlaesse.classList.toggle('d-none', frei);
        if (gruppeWahl) {
            var vorschlag = d.gruppe || <?php echo json_encode(WhatsApp::standardgruppe(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
            var passend = [].find.call(gruppeWahl.options, function (o) { return o.value.toLowerCase() === vorschlag.toLowerCase(); });
            gruppeWahl.value = passend ? passend.value : gruppeWahl.options[0].value;
        }
        if (tgZiel && d.ziel_tg) {
            var tgPassend = [].find.call(tgZiel.options, function (o) { return o.value.toLowerCase() === d.ziel_tg.toLowerCase(); });
            if (tgPassend) tgZiel.value = tgPassend.value;
        }
        dienstWaehlen(gewuenscht || dienst);
        var g = document.getElementById('waGeteilt');
        g.textContent = d.geteilt && d.geteilt.length ? 'Schon geteilt: ' + d.geteilt.slice(0, 3).map(function (x) { return x.anlass + (DIENSTE.length > 1 ? ' (' + (x.dienst === 'telegram' ? 'Telegram' : 'WhatsApp') + ')' : '') + (x.gruppe ? ' an „' + x.gruppe + '“' : '') + ' am ' + x.am + (x.von ? ' (' + x.von + ')' : ''); }).join(' · ') : '';
        anlassWaehlen(frei ? 'frei' : (anlass || d.anlass || 'ankuendigung'));
        bootstrap.Modal.getOrCreateInstance(fenster).show();
    }

    window.whatsappTeilen = function (d, anlass, gewuenscht) {
        if (d.texte) return anzeigen(d, anlass, gewuenscht);
        fetch('api/whatsapp_teilen.php?quelle=' + encodeURIComponent(d.quelle) + '&id=' + encodeURIComponent(d.id), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (j) { if (j.success) anzeigen(j, anlass, gewuenscht); else showToast(j.error || 'Konnte nicht geladen werden.', 'danger'); })
            .catch(function () { showToast('Konnte nicht geladen werden.', 'danger'); });
    };

    anlaesse.addEventListener('change', function (e) {
        if (e.target.name !== 'wa_anlass') return;
        bearbeitet[dienst + ':' + aktuell] = feld.value;
        anlassWaehlen(e.target.value);
    });
    if (tgZiel) tgZiel.addEventListener('change', function () { tgEinladungAnpassen(); bearbeitet[dienst + ':' + aktuell] = feld.value; });
    feld.addEventListener('input', function () { bearbeitet[dienst + ':' + aktuell] = feld.value; aktualisieren(); });

    function fertig(ziel) {
        document.dispatchEvent(new CustomEvent('whatsapp:geteilt', {detail: {quelle: daten.quelle, id: daten.id, anlass: aktuell, dienst: dienst, ziel: ziel}}));
    }

    function vermerken() {
        if (!daten) return;
        var f = new FormData();
        f.append('quelle', daten.quelle); f.append('id', daten.id || 0); f.append('anlass', aktuell); f.append('text', feld.value); f.append('dienst', dienst);
        f.append('gruppe', dienst === 'telegram' ? (tgZiel ? tgZiel.value : '') : (gruppeWahl ? gruppeWahl.value : ''));
        // keepalive: der Vermerk geht auch durch, wenn WhatsApp die Seite gleich verlässt
        return fetch('api/whatsapp_teilen.php', {method: 'POST', body: f, keepalive: true, headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.success) { showToast(j.error || 'Nicht vermerkt.', 'danger'); return; }
                fertig();
            }).catch(function () {});
    }
    if (oeffnen) oeffnen.addEventListener('click', function () {
        if (!feld.value.trim()) return;
        aktualisieren();
        vermerken();
        setTimeout(function () { bootstrap.Modal.getOrCreateInstance(fenster).hide(); }, 300);
    });
    // Gruppe direkt öffnen: WhatsApp nimmt fertigen Text nur ohne festen Chat an – deshalb Text in die Zwischenablage
    // (synchron im Klick, damit der Browser es erlaubt) und dann den Gruppenlink öffnen
    function kopieren(text) {
        var ok = false;
        try {
            var hilfe = document.createElement('textarea');
            hilfe.value = text; hilfe.setAttribute('readonly', ''); hilfe.style.position = 'fixed'; hilfe.style.opacity = '0';
            fenster.appendChild(hilfe); hilfe.select(); hilfe.setSelectionRange(0, text.length);
            ok = document.execCommand('copy');
            hilfe.remove();
        } catch (e) {}
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).catch(function () {}); ok = true; }
        return ok;
    }
    if (gruppeOeffnen) gruppeOeffnen.addEventListener('click', function (e) {
        if (!feld.value.trim()) { e.preventDefault(); return; }
        if (!kopieren(feld.value)) { e.preventDefault(); showToast('Text konnte nicht kopiert werden – bitte „Text kopieren“ verwenden.', 'warning'); return; }
        showToast(WEB ? 'Text kopiert – in WhatsApp Web Strg+V drücken, dann Enter.' : 'Text kopiert – in WhatsApp ins Eingabefeld lange tippen → Einfügen → Senden.', 'success', 8000);
        vermerken();
        setTimeout(function () { bootstrap.Modal.getOrCreateInstance(fenster).hide(); }, 300);
    });
    // Telegram: der Bot sendet direkt
    if (tgSenden) tgSenden.addEventListener('click', function () {
        if (!feld.value.trim()) { showToast('Die Nachricht ist leer.', 'warning'); return; }
        var f = new FormData();
        f.append('quelle', daten.quelle); f.append('id', daten.id || 0); f.append('anlass', aktuell); f.append('text', feld.value); f.append('ziel', tgZiel.value);
        tgSenden.disabled = true;
        fetch('api/telegram_senden.php', {method: 'POST', body: f, headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.success) { showToast(j.error || 'Nicht gesendet.', 'danger'); return; }
                showToast('In Telegram an „' + j.ziel + '“ gesendet.', 'success');
                fertig(j.ziel);
                bootstrap.Modal.getOrCreateInstance(fenster).hide();
            })
            .catch(function () { showToast('Keine Antwort vom Server – bitte in Telegram nachsehen, ob die Nachricht angekommen ist.', 'danger'); })
            .finally(function () { tgSenden.disabled = false; });
    });
    if (navigator.share) {
        teilen.classList.remove('d-none');
        teilen.addEventListener('click', function () {
            navigator.share({text: feld.value}).then(function () { vermerken(); bootstrap.Modal.getOrCreateInstance(fenster).hide(); }).catch(function () {});
        });
    }
    document.getElementById('waKopieren').addEventListener('click', function () {
        if (kopieren(feld.value)) { showToast('Text kopiert – jetzt in ' + (dienst === 'telegram' ? 'Telegram' : 'WhatsApp') + ' einfügen.', 'success'); vermerken(); }
        else showToast('Text konnte nicht kopiert werden – bitte im Textfeld markieren und kopieren.', 'warning');
    });

    // Knöpfe mit data-whatsapp-quelle öffnen das Fenster
    document.addEventListener('click', function (e) {
        var k = e.target.closest('[data-whatsapp-quelle]');
        if (!k) return;
        e.preventDefault();
        whatsappTeilen({quelle: k.dataset.whatsappQuelle, id: k.dataset.whatsappId}, k.dataset.whatsappAnlass, k.dataset.whatsappDienst);
    });
})();
</script>
