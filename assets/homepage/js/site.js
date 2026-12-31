/* Musikverein Palfau – kleine Helfer für die öffentliche Seite. Kein Framework nötig. */
(function () {
    'use strict';

    /* ---------- Mobiles Menü ---------- */
    var toggle = document.querySelector('.nav-toggle');
    var nav = document.getElementById('hauptmenue');
    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', open);
        });
    }
    document.querySelectorAll('.has-sub > button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var li = btn.parentNode;
            var open = li.classList.toggle('open');
            btn.setAttribute('aria-expanded', open);
        });
    });
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.has-sub.open').forEach(function (li) {
            if (!li.contains(e.target)) li.classList.remove('open');
        });
    });

    /* ---------- Lightbox für Galerien ---------- */
    function lightbox(items, start) {
        var i = start;
        var box = document.createElement('div');
        box.className = 'lb';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.innerHTML = '<img alt=""><button class="lb-close" aria-label="Schließen">✕</button>' +
            (items.length > 1 ? '<button class="lb-prev" aria-label="Vorheriges Bild">‹</button><button class="lb-next" aria-label="Nächstes Bild">›</button>' : '') +
            '<div class="lb-info"></div>';
        var img = box.querySelector('img');
        var info = box.querySelector('.lb-info');

        function show(n) {
            i = (n + items.length) % items.length;
            img.src = items[i].href;
            img.alt = items[i].alt || '';
            info.textContent = (items[i].caption ? items[i].caption + ' · ' : '') + (items.length > 1 ? (i + 1) + ' / ' + items.length : '');
            // nächstes Bild vorladen
            if (items.length > 1) { new Image().src = items[(i + 1) % items.length].href; }
        }
        function close() {
            document.removeEventListener('keydown', onKey);
            box.classList.remove('show');
            document.body.style.overflow = '';
            setTimeout(function () { box.remove(); }, 200);
        }
        function onKey(e) {
            if (e.key === 'Escape') close();
            if (e.key === 'ArrowRight') show(i + 1);
            if (e.key === 'ArrowLeft') show(i - 1);
        }
        box.addEventListener('click', function (e) {
            if (e.target.closest('.lb-next')) return show(i + 1);
            if (e.target.closest('.lb-prev')) return show(i - 1);
            if (e.target === box || e.target.closest('.lb-close')) close();
        });
        // Wischen am Handy
        var x0 = null;
        box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
        box.addEventListener('touchend', function (e) {
            if (x0 === null) return;
            var dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 40) show(i + (dx < 0 ? 1 : -1));
            x0 = null;
        });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(box);
        document.body.style.overflow = 'hidden';
        show(i);
        requestAnimationFrame(function () { box.classList.add('show'); });
        box.querySelector('.lb-close').focus();
    }

    document.querySelectorAll('[data-lightbox]').forEach(function (grid) {
        var links = Array.prototype.slice.call(grid.querySelectorAll('a'));
        var items = links.map(function (a) {
            var im = a.querySelector('img');
            return { href: a.href, caption: a.dataset.caption, alt: im ? im.alt : '' };
        });
        links.forEach(function (a, n) {
            a.addEventListener('click', function (e) { e.preventDefault(); lightbox(items, n); });
        });
    });
    document.querySelectorAll('[data-lightbox-single]').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); lightbox([{ href: a.href }], 0); });
    });

    /* ---------- YouTube erst nach Klick laden ---------- */
    document.querySelectorAll('.yt').forEach(function (el) {
        el.querySelector('.yt-play').addEventListener('click', function () {
            el.innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/' + encodeURIComponent(el.dataset.id) +
                '?autoplay=1&rel=0" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen title="YouTube-Video"></iframe>';
        });
    });

    /* ---------- Radio erst beim Öffnen laden ---------- */
    document.querySelectorAll('details.radio').forEach(function (d) {
        d.addEventListener('toggle', function () {
            var f = d.querySelector('iframe');
            if (d.open && !f.src) f.src = f.dataset.src;
        });
    });

    /* ---------- Kalender-Abo: Adresse kopieren, passende Anleitung aufklappen ---------- */
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.querySelector(btn.dataset.copy);
            input.select();
            var done = function () { btn.textContent = '✓ Kopiert'; setTimeout(function () { btn.textContent = 'Kopieren'; }, 2000); };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); });
            } else {
                document.execCommand('copy');
                done();
            }
        });
    });
    var guides = document.querySelectorAll('.cal-guide');
    if (guides.length) {
        var ua = navigator.userAgent;
        var device = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1) ? 'ios'
            : /Android/.test(ua) ? 'android' : /Macintosh/.test(ua) ? 'mac' : 'pc';
        var first = document.querySelector('.cal-guide[data-device="' + device + '"]');
        if (first) first.open = true;
    }

    /* ---------- Musiker im Register sortieren (nur für angemeldete Admins) ---------- */
    var csrfMeta = document.querySelector('meta[name=csrf]');
    var status = document.querySelector('.sort-status');
    function saveOrder(list) {
        var ids = Array.prototype.map.call(list.children, function (li) { return li.dataset.id; });
        var fd = new FormData();
        fd.append('order', ids.join(','));
        fd.append('_csrf', csrfMeta ? csrfMeta.content : '');
        if (status) status.textContent = 'Speichere …';
        fetch(list.dataset.sortUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); })
            .then(function () { if (status) status.textContent = '✓ Gespeichert'; })
            .catch(function () { if (status) status.textContent = 'Fehler beim Speichern – bitte Seite neu laden.'; });
    }
    function flashItem(li) {
        li.classList.add('moved');
        setTimeout(function () { li.classList.remove('moved'); }, 700);
    }
    document.querySelectorAll('ul.sortable').forEach(function (list) {
        var dragged = null;
        list.addEventListener('click', function (e) {
            var btn = e.target.closest('.sort-btn');
            if (!btn) return;
            var li = btn.closest('li');
            if (btn.dataset.dir === '-1' && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
            else if (btn.dataset.dir === '1' && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
            else return;
            flashItem(li);
            btn.focus();
            saveOrder(list);
        });
        list.addEventListener('dragstart', function (e) {
            dragged = e.target.closest('li');
            if (!dragged) return;
            dragged.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', dragged.dataset.id);
        });
        list.addEventListener('dragover', function (e) {
            if (!dragged) return; // nur innerhalb desselben Registers
            e.preventDefault();
            var over = e.target.closest('li');
            if (!over || over === dragged) return;
            var rect = over.getBoundingClientRect();
            list.insertBefore(dragged, (e.clientY - rect.top) > rect.height / 2 ? over.nextSibling : over);
        });
        list.addEventListener('dragend', function () {
            if (!dragged) return;
            dragged.classList.remove('dragging');
            flashItem(dragged);
            dragged = null;
            saveOrder(list);
        });
    });

    /* ---------- Audio-Player für Aufnahmen ---------- */
    var audio = document.querySelector('.audio-bar');
    if (audio) {
        var tracks = Array.prototype.slice.call(document.querySelectorAll('.track'));
        var current = -1;
        function play(n) {
            tracks.forEach(function (t) { t.classList.remove('playing'); });
            if (n < 0 || n >= tracks.length) return;
            current = n;
            tracks[n].classList.add('playing');
            audio.src = tracks[n].dataset.src;
            audio.classList.add('active');
            audio.play();
        }
        tracks.forEach(function (t, n) {
            t.addEventListener('click', function () {
                if (n === current && !audio.paused) { audio.pause(); t.classList.remove('playing'); }
                else if (n === current) { audio.play(); t.classList.add('playing'); }
                else play(n);
            });
        });
        audio.addEventListener('ended', function () { play(current + 1); });
    }

    /* ---------- Installierbare App ---------- */
    var swMeta = document.querySelector('meta[name=sw]');
    if (swMeta && 'serviceWorker' in navigator) {
        var swScope = document.querySelector('meta[name=sw-scope]');
        window.addEventListener('load', function () { navigator.serviceWorker.register(swMeta.content, swScope ? { scope: swScope.content } : undefined).catch(function () {}); });
    }
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (standalone) {
        document.documentElement.classList.add('in-app');
        document.querySelectorAll('[data-hide-in-app]').forEach(function (el) { el.hidden = true; });
        var inst = document.querySelector('[data-installed]');
        if (inst) { inst.hidden = false; document.querySelector('[data-install-box]').hidden = true; }
    }
    var installPrompt = null;
    var installBtn = document.querySelector('[data-install]');
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault(); // eigener Knopf statt Browser-Leiste
        installPrompt = e;
        if (installBtn) {
            installBtn.hidden = false;
            var hint = document.querySelector('[data-install-hint]');
            if (hint) hint.textContent = 'Ein Klick genügt – die App erscheint danach am Startbildschirm bzw. im Startmenü.';
        }
    });
    if (installBtn) {
        installBtn.addEventListener('click', function () {
            if (!installPrompt) return;
            installPrompt.prompt();
            installPrompt.userChoice.then(function () { installPrompt = null; installBtn.hidden = true; });
        });
    }
    window.addEventListener('appinstalled', function () {
        if (installBtn) installBtn.hidden = true;
        var inst = document.querySelector('[data-installed]');
        if (inst) { inst.hidden = false; inst.innerHTML = '<strong>✓ Installiert!</strong> Du findest die App jetzt am Startbildschirm bzw. im Startmenü.'; }
    });
})();
