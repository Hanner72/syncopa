// assets/js/akm.js
// AKM-Werk suchen und auswählen (Noten anlegen/bearbeiten, Seite „AKM-Zuweisung“)
window.AkmAuswahl = (function () {
    function text(tag, klasse, inhalt) {
        const e = document.createElement(tag);
        if (klasse) e.className = klasse;
        if (inhalt !== undefined) e.textContent = inhalt;
        return e;
    }
    function zusatz(w) {
        return [w.komponist || 'Komponist nicht angegeben', w.arrangeur ? 'Bearb. ' + w.arrangeur : '', 'Werk-Nr. ' + w.nummer].filter(Boolean).join(' · ');
    }
    // Werke als antippbare Liste anzeigen
    function zeigen(ziel, werke, beiWahl, leer) {
        ziel.replaceChildren();
        if (!werke.length) { if (leer) ziel.append(text('p', 'text-muted small mb-0', leer)); return; }
        const liste = text('div', 'list-group');
        werke.forEach(function (w) {
            const b = text('button', 'list-group-item list-group-item-action');
            b.type = 'button';
            const kopf = text('div', 'd-flex justify-content-between gap-2');
            kopf.append(text('strong', '', w.titel));
            if (w.sicher) kopf.append(text('span', 'badge bg-success align-self-start', 'passt'));
            else if (w.anderer_komponist) kopf.append(text('span', 'badge bg-warning text-dark align-self-start', 'anderer Komponist'));
            b.append(kopf, text('small', 'text-muted', zusatz(w)));
            b.addEventListener('click', function () { beiWahl(w); });
            liste.append(b);
        });
        ziel.append(liste);
    }
    function holen(parameter) {
        return fetch('api/akm_suche.php?' + new URLSearchParams(parameter)).then(function (r) { return r.json(); }).then(function (d) {
            if (!d.success) throw new Error(d.message || 'Fehler');
            return d.werke;
        });
    }
    // Suchfeld mit Ergebnisliste verbinden; ohne Suchtext erscheinen die Vorschläge zum Stück
    function verbinden(feld, ziel, stueck, beiWahl) {
        let timer, nr = 0;
        function laden() {
            const n = ++nr, q = feld.value.trim(), s = stueck();
            if (q.length < 2 && !s.titel) { ziel.replaceChildren(); return; }
            holen(q.length >= 2 ? { q: q } : s).then(function (werke) {
                if (n === nr) zeigen(ziel, werke, beiWahl, q.length >= 2 ? 'Kein Werk gefunden.' : 'Kein passender Vorschlag. Bitte oben suchen.');
            }).catch(function (e) {
                if (n === nr) ziel.replaceChildren(text('p', 'text-danger small mb-0', e instanceof TypeError ? 'Keine Verbindung.' : e.message));
            });
        }
        const bald = function () { clearTimeout(timer); timer = setTimeout(laden, 300); };
        feld.addEventListener('input', bald);
        feld.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); laden(); } });
        return { laden: laden, bald: bald };
    }
    return { verbinden: verbinden, zusatz: zusatz };
})();
