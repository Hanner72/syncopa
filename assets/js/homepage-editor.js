/*
 * Syncopa – einfacher Text-Editor für Homepage-Inhalte (Seiten, Chronik, Galerie-Beschreibung).
 * <div data-editor><textarea name="…" hidden></textarea></div> → Symbolleiste + bearbeitbare Fläche.
 * Beim Absenden landet das HTML im Textfeld; der Server filtert es (HomepageHtml::sauber).
 */
(function () {
    'use strict';
    var knoepfe = [
        ['bold', '<i class="bi bi-type-bold"></i>', 'Fett'],
        ['italic', '<i class="bi bi-type-italic"></i>', 'Kursiv'],
        ['formatBlock:h2', 'H2', 'Zwischenüberschrift'],
        ['formatBlock:h3', 'H3', 'Kleine Überschrift'],
        ['formatBlock:p', '¶', 'Normaler Absatz'],
        ['insertUnorderedList', '<i class="bi bi-list-ul"></i>', 'Aufzählung'],
        ['insertOrderedList', '<i class="bi bi-list-ol"></i>', 'Nummerierung'],
        ['createLink', '<i class="bi bi-link-45deg"></i>', 'Link'],
        ['unlink', '<i class="bi bi-link"></i>', 'Link entfernen'],
        ['removeFormat', '<i class="bi bi-eraser"></i>', 'Formatierung entfernen']
    ];
    document.querySelectorAll('[data-editor]').forEach(function (box) {
        var feld = box.querySelector('textarea');
        if (!feld) return;
        var leiste = document.createElement('div');
        leiste.className = 'btn-toolbar gap-1 mb-1';
        var flaeche = document.createElement('div');
        flaeche.className = 'form-control hp-editor-flaeche';
        flaeche.contentEditable = 'true';
        flaeche.innerHTML = feld.value;
        knoepfe.forEach(function (k) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-sm btn-outline-secondary';
            b.innerHTML = k[1];
            b.title = k[2];
            b.addEventListener('mousedown', function (e) { e.preventDefault(); });
            b.addEventListener('click', function () {
                var teil = k[0].split(':'), arg = teil[1] || null;
                if (teil[0] === 'createLink') {
                    arg = prompt('Adresse des Links (https://…):', 'https://');
                    if (!arg || !/^(https?:\/\/|mailto:|\/)/i.test(arg)) return;
                }
                if (teil[0] === 'formatBlock') arg = '<' + arg + '>';
                document.execCommand(teil[0], false, arg);
                flaeche.focus();
            });
            leiste.appendChild(b);
        });
        var quelle = document.createElement('button');
        quelle.type = 'button';
        quelle.className = 'btn btn-sm btn-outline-secondary ms-auto';
        quelle.innerHTML = '<i class="bi bi-code-slash"></i>';
        quelle.title = 'HTML anzeigen';
        quelle.addEventListener('click', function () {
            var html = !feld.hidden;
            if (html) { flaeche.innerHTML = feld.value; feld.hidden = true; flaeche.hidden = false; }
            else { feld.value = flaeche.innerHTML; feld.hidden = false; flaeche.hidden = true; feld.classList.add('form-control', 'font-monospace', 'small'); feld.rows = 12; }
        });
        leiste.appendChild(quelle);
        flaeche.addEventListener('focus', function () {
            try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* älterer Browser */ }
            if (!flaeche.innerHTML.trim()) flaeche.innerHTML = '<p><br></p>';
        });
        // Eingefügten Text ohne fremde Formatierung übernehmen (Word & Co.)
        flaeche.addEventListener('paste', function (e) {
            e.preventDefault();
            var text = (e.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, text);
        });
        box.insertBefore(leiste, feld);
        box.insertBefore(flaeche, feld);
        var form = box.closest('form');
        if (form) form.addEventListener('submit', function () { if (feld.hidden) feld.value = flaeche.innerHTML; });
    });
})();
