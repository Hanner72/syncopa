/* Wer ist verstimmt? – Gehörtraining mit Rangliste (verstimmt.php). Rahmen, Rangliste und Wertung: spiele.js (MS) */
{
const root = document.getElementById('verstimmt');
if (root) {
const $ = s => root.querySelector(s);
const best = MS.bestwert(root), R = MS.rangliste(root, best);

/* Instrumente (Index in MS.INS) mit Tonumfang für die Akkordstimme (MIDI) */
const POOL = [
  {i: 2, lo: 34, hi: 50},  // Tuba
  {i: 1, lo: 45, hi: 65},  // Posaune
  {i: 5, lo: 50, hi: 72},  // Saxophon
  {i: 7, lo: 50, hi: 70},  // Horn
  {i: 3, lo: 55, hi: 79},  // Klarinette
  {i: 0, lo: 60, hi: 79},  // Trompete
  {i: 4, lo: 72, hi: 91},  // Flöte
];
const AKKORDE = [[0, 4, 7], [0, 3, 7], [0, 4, 7, 10], [0, 4, 7, 12]];
const DAUER = 2.2;      // Sekunden, die alle Instrumente zusammen klingen
const EINSATZ = .7;     // Abstand der Einsätze: die Instrumente setzen von links nach rechts nacheinander ein
const BREITE = .8;      // Stereo: äußerste Instrumente bei -0,8 bzw. 0,8 (wie auf der Bühne)

// Stufen: Start mit ±90 Cent (fast ein Halbton), je Stufe 8 % feiner – nach rund 40 Stufen 3 Cent
const centFuer = s => Math.max(3, Math.round(90 * .92 ** (s - 1)));
const anzahl = s => s < 10 ? 3 : s < 20 ? 4 : 5;

let G = null, runde = null, puls = [];

/* Anzeige */
function info() {
  $('.vs-stufe').textContent = G.stufe;
  $('.vs-cent').textContent = `±${centFuer(G.stufe)} Cent`;
  const l = $('.vs-leben');
  l.textContent = '●'.repeat(G.leben) + '○'.repeat(Math.max(0, 3 - G.leben));
  l.setAttribute('aria-label', `${G.leben} Leben`);
  $('.ms-score').textContent = G.punkte.toLocaleString('de');
}
function panel(text, knoepfe = []) {
  $('.vs-msg').textContent = text;
  const k = $('.vs-knoepfe'); k.textContent = '';
  knoepfe.forEach(([t, fn, haupt]) => {
    const b = document.createElement('button'); b.type = 'button'; b.textContent = t;
    b.className = haupt ? 'btn btn-primary ms-haupt' : 'btn btn-outline-secondary';
    b.addEventListener('click', fn); k.appendChild(b);
  });
  const h = k.querySelector('.ms-haupt'); if (h) h.focus({preventScroll: true});
}
function buehne() {
  const b = $('.vs-buehne'), n = runde.stimmen.length, mitte = (n - 1) / 2;
  b.textContent = '';
  runde.stimmen.forEach((s, j) => {
    const k = document.createElement('button');
    k.type = 'button'; k.className = 'vs-karte'; k.disabled = true;
    k.style.setProperty('--y', `${-Math.round((mitte - Math.abs(j - mitte)) * 14)}px`);
    k.innerHTML = `<i class="ms-sym i${s.i}"></i><span></span><kbd>${j + 1}</kbd>`;
    k.querySelector('span').textContent = MS.INS[s.i].n;
    k.addEventListener('click', () => waehle(j));
    b.appendChild(k);
  });
}
const karten = () => [...root.querySelectorAll('.vs-karte')];

/* Spielablauf */
async function start() {
  G = {punkte: 0, stufe: 1, leben: 3, zuege: 0, feinstes: 0, token: null};
  $('.ms-ende').classList.remove('on');
  info(); neueRunde();
  try { G.token = await R.start(); $('.ms-status').textContent = ''; }
  catch (e) { $('.ms-status').textContent = 'Übungsrunde – ' + e.message; }
}

function neueRunde() {
  const n = anzahl(G.stufe);
  const wahl = [...POOL].sort(() => Math.random() - .5).slice(0, n).sort((a, b) => (a.lo + a.hi) - (b.lo + b.hi));
  const ak = AKKORDE[Math.random() * AKKORDE.length | 0], grund = 53 + (Math.random() * 8 | 0);
  const stimmen = wahl.map((p, j) => {
    const mitte = (p.lo + p.hi) / 2;
    let m = grund + ak[j % ak.length];
    while (m < mitte - 6) m += 12;
    while (m > mitte + 6) m -= 12;
    return {i: p.i, midi: m};
  });
  runde = {stimmen, falsch: Math.random() * n | 0, cent: centFuer(G.stufe) * (Math.random() < .5 ? -1 : 1),
    phase: 'hoeren', t0: 0, bereit: false};
  buehne(); info();
  panel('Hör genau hin: Welches Instrument ist verstimmt?');
  $('.vs-nochmal').disabled = false;
  abspielen();
  // antworten erst, wenn alle Instrumente eingesetzt haben
  setTimeout(() => { if (runde.phase === 'hoeren') { runde.bereit = true; karten().forEach(k => { k.disabled = false; }); } }, ((n - 1) * EINSATZ + .6) * 1000);
}

function abspielen(sauber = false) {
  const n = runde.stimmen.length, laut = .3 / Math.sqrt(n), k = karten();
  puls.forEach(clearTimeout); puls = [];
  k.forEach(x => x.classList.remove('klingt'));
  runde.stimmen.forEach((s, j) => {
    const f = MS.hz(s.midi) * (!sauber && j === runde.falsch ? 2 ** (runde.cent / 1200) : 1);
    const start = j * EINSATZ, dauer = (n - 1 - j) * EINSATZ + DAUER;
    const pan = n > 1 ? (j / (n - 1) * 2 - 1) * BREITE : 0;
    MS.klang(MS.INS[s.i].t, f, {start, dauer, laut, pan, rein: true});
    // Karte leuchtet, solange ihr Instrument klingt
    puls.push(setTimeout(() => k[j] && k[j].classList.add('klingt'), start * 1000));
    puls.push(setTimeout(() => k[j] && k[j].classList.remove('klingt'), (start + dauer) * 1000));
  });
  // Zeit für den Schnell-Bonus zählt ab dem Moment, in dem alle klingen
  if (!runde.t0) runde.t0 = performance.now() + (n - 1) * EINSATZ * 1000;
}

function waehle(j) {
  if (runde.phase !== 'hoeren' || !runde.bereit) return;
  G.zuege++;
  const k = karten(), name = MS.INS[runde.stimmen[runde.falsch].i].n;
  k.forEach(x => { x.disabled = true; });
  if (j === runde.falsch) {
    const zeit = (performance.now() - runde.t0) / 1000;
    runde.basis = 10 + Math.min(G.stufe, 40) * 5;
    runde.punkte = runde.basis + Math.max(0, Math.round(10 * (1 - zeit / 8)));
    runde.phase = 'richtung';
    k[j].classList.add('richtig');
    panel(`Richtig: ${name}! War es zu hoch oder zu tief?`, [['↑ Zu hoch', () => richtung(true)], ['↓ Zu tief', () => richtung(false)]]);
  } else {
    G.leben--;
    runde.phase = 'aufloesung';
    k[j].classList.add('falsch'); k[runde.falsch].classList.add('richtig');
    MS.geraeusch('kiekser');
    aufloesung(`Leider nein. Verstimmt war: ${name}, ${Math.abs(runde.cent)} Cent zu ${runde.cent > 0 ? 'hoch' : 'tief'}.`);
  }
  info();
}

function richtung(hoch) {
  if (runde.phase !== 'richtung') return;
  const ok = (runde.cent > 0) === hoch, p = runde.punkte + (ok ? Math.round(runde.basis / 2) : 0);
  const c = Math.abs(runde.cent);
  G.punkte += p;
  G.feinstes = G.feinstes ? Math.min(G.feinstes, c) : c;
  G.stufe++;
  best.pruefe(G.punkte);
  runde.phase = 'aufloesung';
  const mehr = anzahl(G.stufe) > anzahl(G.stufe - 1) ? `. Ab Stufe ${G.stufe} spielen ${anzahl(G.stufe)} Instrumente!` : '';
  aufloesung((ok ? `Genau, ${c} Cent zu ${hoch ? 'hoch' : 'tief'}.` : `Fast: Es war ${c} Cent zu ${hoch ? 'tief' : 'hoch'}.`) + ` +${p} Punkte` + mehr);
  info();
}

function aufloesung(text) {
  $('.vs-nochmal').disabled = true;
  const letzte = G.leben <= 0;
  panel(text, [
    ['Verstimmt anhören', () => abspielen(false)],
    ['Sauber anhören', () => abspielen(true)],
    [letzte ? 'Ergebnis' : 'Weiter', letzte ? ende : neueRunde, true],
  ]);
}

function ende() {
  runde.phase = 'ende';
  const token = G.token; G.token = null;
  MS.abschluss(root, R, token, {
    titel: 'Probe beendet',
    grund: 'Alle drei Leben sind verbraucht.',
    text: `${G.punkte.toLocaleString('de')} Punkte · Stufe ${G.stufe}` + (G.feinstes ? ` · feinste erkannte Verstimmung: ${G.feinstes} Cent` : ''),
    punkte: G.punkte, zuege: G.zuege,
  });
}

/* Bedienung */
$('.vs-start').addEventListener('click', start);
$('.ms-again').addEventListener('click', start);
$('.vs-nochmal').addEventListener('click', () => { if (runde && runde.phase === 'hoeren') abspielen(); });
document.addEventListener('keydown', e => {
  if (!runde || e.ctrlKey || e.metaKey || e.altKey) return;
  if (e.target.closest && e.target.closest('input,textarea,select')) return;
  const aufKnopf = e.target.tagName === 'BUTTON' && (e.key === ' ' || e.key === 'Enter');
  if (aufKnopf) return;   // der Knopf selbst reagiert
  if (runde.phase === 'hoeren') {
    const n = +e.key;
    if (n >= 1 && n <= runde.stimmen.length) { e.preventDefault(); waehle(n - 1); }
    else if (e.key === ' ') { e.preventDefault(); abspielen(); }
  } else if (runde.phase === 'richtung') {
    if (e.key === 'ArrowUp') { e.preventDefault(); richtung(true); }
    if (e.key === 'ArrowDown') { e.preventDefault(); richtung(false); }
  } else if (runde.phase === 'aufloesung' && e.key === 'Enter') {
    e.preventDefault(); (G.leben <= 0 ? ende : neueRunde)();
  }
});
}
}
