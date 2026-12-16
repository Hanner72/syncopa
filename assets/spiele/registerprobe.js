/* Registerprobe – Block-Puzzle mit Musikinstrumenten für Syncopa (registerprobe.php).
   Rahmen, Rangliste und Wertung: spiele.js (MS), Schnittstelle api/spiele.php */
{
const root = document.getElementById('registerprobe');
if (root) {
const UID = root.dataset.uid || 'gast';
const KEY = 'registerprobe-' + UID;
const $ = s => root.querySelector(s);
const N = 9;

/* Formen: 1 = Feld belegt */
const SH = ["1","11","1/1","111","1/1/1","1111","1/1/1/1","11111","1/1/1/1/1","11/11","111/111/111",
  "10/11","01/11","11/10","11/01","100/111","001/111","111/100","111/001","10/10/11","01/01/11","11/10/10","11/01/01",
  "111/010","010/111","10/11/10","01/11/01","110/011","011/110","10/11/01","01/11/10",
  "111/100/100","111/001/001","100/100/111","001/001/111","11/11/11","111/111"]
  .map(s => s.split('/').map(r => [...r].map(Number)));

/* Instrumente: Farbe, Symbol (24×24), Klang */
const INS = [
  {n:'Trompete',   k:'#d19a3e', f:523, w:'sawtooth', d:'M2 10h9V7h1.5v3H14V7h1.5v3H16l6-4v12l-6-4H2z'},
  {n:'Posaune',    k:'#d9773a', f:233, w:'sawtooth', d:'M2 7h12v2H4v6h12v2H2zM14 7l8-4v10l-8-4z'},
  {n:'Tuba',       k:'#8d6a4f', f:87,  w:'triangle', d:'M4 1h16l-4 5v2.5a7 7 0 1 1-8 0V6zM12 11.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7z', e:1},
  {n:'Klarinette', k:'#4471a3', f:392, w:'square',   d:'M11 1h2v15l3 6H8l3-6zM8.5 5h2v1.5h-2zM8.5 9h2v1.5h-2z'},
  {n:'Flöte',      k:'#5b8a72', f:880, w:'sine',     d:'M1 10h22v4H1zM6 11.2h1.6v1.6H6zM10 11.2h1.6v1.6H10zM14 11.2h1.6v1.6H14z', e:1},
  {n:'Saxophon',   k:'#8a6bb0', f:311, w:'sawtooth', d:'M13 2h5v2h-2v11a5 5 0 0 1-10 0l-2-5h6l-1 5a2 2 0 0 0 4 0V4z'},
  {n:'Schlagwerk', k:'#c4574d', f:0,   w:'noise',    d:'M3 9c0-2 4-3.5 9-3.5S21 7 21 9v7c0 2-4 3.5-9 3.5S3 18 3 16zM5 2.5l1-1 7 6.5-1 1zM19 2.5l-1-1-7 6.5 1 1z'},
  // Hindernis ab der Gesamtprobe, wird nie als Instrument ausgeteilt
  {n:'Notenständer', k:'#7d8a98', f:0, w:'noise', d:'M4 3h16v8H4zM11 11h2v7h-2zM5.5 21.5l6.5-3.5 6.5 3.5-.9 1.3-5.6-3-5.6 3z'},
];
const st = document.createElement('style');
st.textContent = INS.map((x, j) => {
  const svg = `<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><path ${x.e ? "fill-rule='evenodd' " : ''}d='${x.d}'/></svg>`;
  return `.rp-cell.i${j},.rp-ic.i${j}{--k:${x.k};--ic:url("data:image/svg+xml,${encodeURIComponent(svg)}")}`;
}).join('');
document.head.appendChild(st);

/* Zustand */
let S = null, best = 0, sound = true, drag = null;
try { best = +localStorage.getItem(KEY + '-best') || 0; } catch (e) {}

const bEl = $('.rp-board'), tEl = $('.rp-tray'), cells = [], base = [];
for (let i = 0; i < 81; i++) {
  const r = i / 9 | 0, c = i % 9, d = document.createElement('div');
  base[i] = 'rp-cell' + (((r / 3 | 0) + (c / 3 | 0)) % 2 ? ' alt' : '');
  d.className = base[i]; bEl.appendChild(d); cells.push(d);
}

/* Stufen: je mehr Punkte, desto schwieriger (größere Formen, Notenständer als Hindernis, höherer Registerbonus).
   Gleiche Grenzen wie Spiele::REGISTERPROBE_STUFEN in PHP. Ab dem Konzert alle 2000 Punkte eine Zugabe mit neuen Notenständern. */
const STAENDER = 8, SPIELBAR = 7;
const STUFEN = [
  {ab: 0,    n: 'Einspielen',    max: 3, gross: 1, staender: 0, bonus: 50,
   text: ['Kleine Formen bis 3 Felder.', 'Drehen so oft du willst: Instrument antippen oder ↻.', 'Registerbonus +50.']},
  {ab: 250,  n: 'Registerprobe', max: 4, gross: 1, staender: 0, bonus: 50,
   text: ['Formen bis 4 Felder.', 'Jedes Instrument darfst du nur noch einmal im Uhrzeigersinn drehen.', 'Registerbonus +50.']},
  {ab: 800,  n: 'Gesamtprobe',   max: 5, gross: 1, staender: 2, bonus: 75,
   text: ['Formen bis 5 Felder.', 'Kein Drehen mehr.', '2 Notenständer stehen im Weg. Sie verschwinden erst, wenn ihre Reihe abklingt.', 'Registerbonus +75.']},
  {ab: 2000, n: 'Generalprobe',  max: 9, gross: 2, staender: 3, bonus: 100,
   text: ['Alle Formen, große kommen öfter.', '3 weitere Notenständer.', 'Registerbonus +100.']},
  {ab: 4000, n: 'Konzert',       max: 9, gross: 3, staender: 4, bonus: 150,
   text: ['Große Formen noch öfter.', '4 weitere Notenständer.', 'Ab jetzt alle 2.000 Punkte eine Zugabe mit 4 neuen Notenständern.', 'Registerbonus +150.']},
];
const ZUGABE_TEXT = ['4 weitere Notenständer stehen im Weg.', 'Registerbonus +150.'];
const ZUGABE_ALLE = 2000, ZUGABE_STAENDER = 4;
const SZ = SH.map(m => m.flat().filter(Boolean).length);
const stufeVon = p => STUFEN.reduce((s, x, j) => p >= x.ab ? j : s, 0);
const zugabenVon = p => p >= STUFEN[4].ab ? Math.floor((p - STUFEN[4].ab) / ZUGABE_ALLE) : 0;
// Formen der Stufe; große (ab 5 Feldern) kommen mit dem Gewicht "gross" öfter
const POOL = STUFEN.map(x => SH.flatMap((m, j) => SZ[j] > x.max ? [] : Array(SZ[j] >= 5 ? x.gross : 1).fill(j)));
const rnd = () => { const pool = POOL[S && S.stufe || 0]; return {s: pool[Math.random() * pool.length | 0], i: Math.random() * SPIELBAR | 0}; };
const form = p => p.m || SH[p.s];
// im Uhrzeigersinn drehen: neue Zeile r = alte Spalte r von unten nach oben
const gedreht = m => m[0].map((_, c) => m.map(row => row[c]).reverse());
// Stufe 1: beliebig oft, Stufe 2: jedes Instrument einmal, danach nicht mehr
const drehErlaubt = p => { const j = S.stufe || 0; return j === 0 || (j === 1 && !p.d); };
function drehen(i) {
  const p = S.tray[i]; if (!p || !drehErlaubt(p)) return;
  p.m = gedreht(form(p)); p.d = (p.d || 0) + 1;
  ton(p.i, {kurz: true}); save(); draw();
}
const fits = (p, r0, c0) => form(p).every((row, r) => row.every((v, c) =>
  !v || (r0 + r >= 0 && c0 + c >= 0 && r0 + r < N && c0 + c < N && !S.board[(r0 + r) * 9 + c0 + c])));
const anywhere = p => { for (let r = 0; r < N; r++) for (let c = 0; c < N; c++) if (fits(p, r, c)) return true; return false; };
// passt das Teil irgendwo, wenn man es so dreht, wie es die Stufe erlaubt?
function kannPassen(p) {
  if (anywhere(p)) return true;
  if (!drehErlaubt(p)) return false;
  let m = form(p);
  for (let k = 0; k < ((S.stufe || 0) === 0 ? 3 : 1); k++) { m = gedreht(m); if (anywhere({...p, m})) return true; }
  return false;
}
const cls = i => base[i] + (S.board[i] ? ' f i' + (S.board[i] - 1) : '');
const cellSize = () => cells[0].getBoundingClientRect().width;
const gap = () => parseFloat(getComputedStyle(bEl).columnGap) || 3;

function save() { try { localStorage.setItem(KEY, JSON.stringify(S)); localStorage.setItem(KEY + '-best', best); } catch (e) {} }
function status(t) { $('.ms-status').textContent = t; }

/* Rangliste und Wertung (spiele.js); der Bestwert wird hier selbst geführt */
const R = MS.rangliste(root, {pruefe(v) { if (v > best) { best = v; save(); $('.ms-best').textContent = best.toLocaleString('de'); } }});

/* Spielablauf */
async function neuesSpiel() {
  if (S && !S.over && S.zuege > 0) await abgeben();
  S = {board: Array(81).fill(0), tray: [], score: 0, combo: 0, zuege: 0, over: false, token: null, gewertet: false, stufe: 0, zugabe: 0};
  S.tray = [rnd(), rnd(), rnd()];
  $('.ms-ende').classList.remove('on'); $('.rp-info').classList.remove('on');
  save(); draw();
  try { S.token = await R.start(); save(); status(''); }
  catch (e) { status('Übungsrunde – ' + e.message); }
}
async function abgeben() {
  if (!S.token || S.gewertet || S.zuege < 1) return null; // ohne Zug gibt es nichts zu werten
  S.gewertet = true; save();
  try { return await R.ende(S.token, S.score, S.zuege); }
  catch (e) { status('Nicht gewertet: ' + e.message); return null; }
}
function laden() {
  try {
    const s = JSON.parse(localStorage.getItem(KEY));
    if (s && Array.isArray(s.board) && s.board.length === 81 && !s.over) {
      S = s;
      if (S.stufe === undefined) { S.stufe = stufeVon(S.score); S.zugabe = zugabenVon(S.score); } // Spielstand von vor den Stufen
      draw(); pruefen(); return;
    }
    // Spiel war vorbei, wurde aber nicht mehr gewertet (z. B. Seite zu früh geschlossen)
    if (s && s.over && s.token && !s.gewertet) { S = s; abgeben().finally(neuesSpiel); return; }
  } catch (e) {}
  neuesSpiel();
}

function pieceHTML(p, size, g) {
  const m = form(p);
  return `<div class="rp-p" style="grid-template-columns:repeat(${m[0].length},${size}px);gap:${g}px">` +
    m.flat().map(v => `<i class="rp-ic i${p.i}${v ? '' : ' e'}" style="width:${size}px;height:${size}px"></i>`).join('') + '</div>';
}
function draw() {
  cells.forEach((d, i) => { d.className = cls(i); });
  const sz = Math.max(14, Math.round(cellSize() * .55));
  const ohnePlatz = [];
  tEl.innerHTML = S.tray.map((p, i) => {
    if (!p) return `<div class="rp-slot" data-i="${i}"></div>`;
    const passt = anywhere(p), mitDrehen = !passt && kannPassen(p);
    if (!passt && !mitDrehen) ohnePlatz.push(INS[p.i].n);
    const text = passt ? INS[p.i].n : mitDrehen ? 'drehen!' : 'kein Platz';
    const knopf = drehErlaubt(p) ? `<button type="button" class="rp-dreh" data-i="${i}" title="Im Uhrzeigersinn drehen" aria-label="${INS[p.i].n} drehen"><i class="bi bi-arrow-clockwise"></i></button>` : '';
    return `<div class="rp-slot${passt ? '' : mitDrehen ? ' dreh' : ' no'}" data-i="${i}">${pieceHTML(p, sz, 2)}<small>${text}</small>${knopf}</div>`;
  }).join('');
  if (!S.over) status(ohnePlatz.length && ohnePlatz.length < S.tray.filter(Boolean).length
    ? `${ohnePlatz.join(' und ')} ${ohnePlatz.length === 1 ? 'hat' : 'haben'} gerade keinen Platz` : '');
  $('.ms-score').textContent = S.score.toLocaleString('de');
  $('.ms-best').textContent = best.toLocaleString('de');
  stufeZeigen();
}
function stufeZeigen() {
  const name = $('.rp-stufe-name'); if (!name) return;
  const j = S.stufe || 0, x = STUFEN[j], z = S.zugabe || 0;
  name.textContent = `Stufe ${j + 1} · ${x.n}` + (z ? ` · Zugabe ${z}` : '');
  let von, bis, ziel;
  if (j < STUFEN.length - 1) { von = x.ab; bis = STUFEN[j + 1].ab; ziel = STUFEN[j + 1].n; }
  else { von = STUFEN[4].ab + z * ZUGABE_ALLE; bis = von + ZUGABE_ALLE; ziel = `Zugabe ${z + 1}`; }
  const anteil = Math.max(0, Math.min(1, (S.score - von) / (bis - von)));
  $('.rp-stufe-bar').style.width = (anteil * 100).toFixed(1) + '%';
  const naechste = $('.rp-stufe-naechste');
  naechste.textContent = `noch ${(bis - S.score).toLocaleString('de')} bis ${ziel}`;
  naechste.title = (j < STUFEN.length - 1 ? STUFEN[j + 1].text : ZUGABE_TEXT).join(' ');
}
/* Neue Stufe bzw. Zugabe: Notenständer auf freie Felder stellen, ohne dabei eine Reihe zu füllen */
function staenderAufstellen(anzahl) {
  const neu = [];
  for (let n = 0, versuche = 0; n < anzahl && versuche < 200; versuche++) {
    const frei = S.board.map((v, k) => v ? -1 : k).filter(k => k >= 0);
    if (!frei.length) break;
    const k = frei[Math.random() * frei.length | 0];
    S.board[k] = STAENDER;
    if (gruppen(S.board).length) { S.board[k] = 0; continue; }
    neu.push(k); n++;
  }
  return neu;
}

/* Klang: gemeinsame Klangfarben aus spiele.js (MS.klang). Jedes Instrument spielt in seiner Lage einen Ton aus
   einer kleinen Melodie (Dur-Akkord), Schlagwerk trommelt; abgeräumte Reihen bringen eine Fanfare. */
const KLANG = ['trompete', 'posaune', 'tuba', 'klarinette', 'floete', 'saxophon'];   // Index wie INS, 6 = Schlagwerk
// Alle in C-Dur, jedes in seiner Lage (MIDI): Trompete/Klarinette/Saxophon c', Posaune c, Tuba C, Flöte c''
const LAGE = [60, 48, 36, 60, 72, 60];
const FANFARE_LAGE = [60, 48, 36, 60, 60, 60];
const MELODIE = [0, 4, 7, 12, 7, 9, 7, 4];        // Tonfolge der Züge: c e g c' g a g e
function ton(i, {kurz = false} = {}) {
  if (!sound) return;
  if (i === 6) { MS.geraeusch('trommel', {laut: kurz ? .35 : 1}); return; }
  if (!KLANG[i]) return;
  const m = LAGE[i] + MELODIE[(S ? S.zuege : 0) % MELODIE.length];
  MS.klang(KLANG[i], MS.hz(m), kurz ? {dauer: .14, laut: .05} : {dauer: .5, laut: .13});
}
/** Fanfare beim Abräumen: je mehr Reihen, desto länger; beim Registerbonus in der Klangfarbe des Registers */
function fanfare(n, reg = -1) {
  if (!sound) return;
  const tone = [0, 4, 7, 12, 16, 19].slice(0, Math.min(6, n + 2));
  if (reg === 6) { tone.forEach((_, j) => MS.geraeusch('trommel', {start: j * .1})); MS.geraeusch('pauke', {start: tone.length * .1}); return; }
  const farbe = KLANG[reg] || 'trompete', basis = KLANG[reg] ? FANFARE_LAGE[reg] : 60;
  tone.forEach((t, j) => MS.klang(farbe, MS.hz(basis + t), {start: j * .09, dauer: j === tone.length - 1 ? .9 : .3, laut: .1}));
  // Bass und Pauke als Fundament unter dem Schlusston
  const ende = (tone.length - 1) * .09;
  if (reg !== 2) MS.klang('tuba', MS.hz(36), {start: ende, dauer: .9, laut: .12});
  MS.geraeusch('pauke', {start: ende, laut: .6});
}
/** Spielende: absteigende Posaune */
function schlussTon() {
  if (!sound) return;
  [55, 54, 53].forEach((m, j) => MS.klang('posaune', MS.hz(m), {start: j * .35, dauer: .33, laut: .12, vib: 0}));
  MS.klang('posaune', MS.hz(52), {start: 1.05, dauer: 1.1, laut: .12, vib: .012});
}

/* Ziehen mit Maus, Stift oder Finger */
tEl.addEventListener('pointerdown', e => {
  const sl = e.target.closest('.rp-slot'); if (!sl || S.over || $('.rp-info').classList.contains('on')) return;
  const i = +sl.dataset.i, p = S.tray[i]; if (!p) return;
  if (e.target.closest('.rp-dreh')) { e.preventDefault(); drehen(i); return; }
  // passt nicht wie es ist: Antippen dreht (wenn erlaubt)
  if (!anywhere(p)) { if (drehErlaubt(p)) { e.preventDefault(); drehen(i); } return; }
  e.preventDefault();
  const cs = cellSize(), g = gap(), m = form(p), gh = document.createElement('div');
  gh.className = 'rp-ghost';
  gh.style.cssText = `grid-template-columns:repeat(${m[0].length},${cs}px);gap:${g}px`;
  gh.innerHTML = m.flat().map(v => `<i class="rp-ic i${p.i}${v ? '' : ' e'}" style="width:${cs}px;height:${cs}px"></i>`).join('');
  document.body.appendChild(gh); sl.classList.add('drag');
  drag = {i, p, gh, sl, step: cs + g, w: m[0].length, h: m.length, lift: e.pointerType === 'touch' ? 70 : 24, pos: null,
          x0: e.clientX, y0: e.clientY, weit: false};
  bewegen(e); ton(p.i, {kurz: true});
});
function bewegen(e) {
  if (!drag) return;
  const {gh, step, w, h, lift, p} = drag;
  if (Math.abs(e.clientX - drag.x0) + Math.abs(e.clientY - drag.y0) > 8) drag.weit = true;
  const x = e.clientX - w * step / 2, y = e.clientY - h * step - lift;
  gh.style.transform = `translate(${x}px,${y}px)`;
  const b = bEl.getBoundingClientRect(), c = Math.round((x - b.left) / step), r = Math.round((y - b.top) / step);
  cells.forEach((d, k) => { d.className = cls(k); });
  drag.pos = fits(p, r, c) ? [r, c] : null;
  if (!drag.pos) return;
  const tmp = S.board.slice();
  form(p).forEach((row, rr) => row.forEach((v, cc) => {
    if (v) { const k = (r + rr) * 9 + c + cc; tmp[k] = p.i + 1; cells[k].classList.add('pv', 'i' + p.i); }
  }));
  gruppen(tmp).flat().forEach(k => cells[k].classList.add('hit'));
}
function loslassen() {
  if (!drag) return;
  const {gh, sl, pos, p, i, weit} = drag; gh.remove(); sl.classList.remove('drag'); drag = null;
  if (!weit) { if (drehErlaubt(p)) drehen(i); else draw(); return; } // nur angetippt: drehen statt ablegen
  if (pos) setzen(p, pos, i); else draw();
}
addEventListener('pointermove', bewegen);
addEventListener('pointerup', loslassen);
addEventListener('pointercancel', loslassen);

/* Volle Reihen, Spalten und 3×3-Felder */
function gruppen(b) {
  const g = [], voll = ks => ks.every(k => b[k]);
  for (let r = 0; r < 9; r++) { const ks = [...Array(9)].map((_, c) => r * 9 + c); if (voll(ks)) g.push(ks); }
  for (let c = 0; c < 9; c++) { const ks = [...Array(9)].map((_, r) => r * 9 + c); if (voll(ks)) g.push(ks); }
  for (let q = 0; q < 9; q++) {
    const R = (q / 3 | 0) * 3, C = q % 3 * 3, ks = [];
    for (let r = 0; r < 3; r++) for (let c = 0; c < 3; c++) ks.push((R + r) * 9 + C + c);
    if (voll(ks)) g.push(ks);
  }
  return g;
}

function setzen(p, [r, c], i) {
  let n = 0;
  form(p).forEach((row, rr) => row.forEach((v, cc) => { if (v) { S.board[(r + rr) * 9 + c + cc] = p.i + 1; n++; } }));
  S.zuege++;
  const g = gruppen(S.board);
  const reinGr = g.filter(ks => S.board[ks[0]] !== STAENDER && ks.every(k => S.board[k] === S.board[ks[0]]));
  const rein = reinGr.length, reinIns = rein ? S.board[reinGr[0][0]] - 1 : -1;
  const weg = new Set(g.flat());
  let gewinn = n;
  if (g.length) {
    S.combo++;
    gewinn += g.length ** 2 * 10 + (S.combo - 1) * 10 + rein * STUFEN[S.stufe || 0].bonus;
    weg.forEach(k => { S.board[k] = 0; });
    fanfare(g.length + rein, reinIns);
  } else { S.combo = 0; ton(p.i); }
  S.score += gewinn;
  if (S.score > best) best = S.score;
  // Aufstieg: neue Stufe oder Zugabe
  const stufeNeu = stufeVon(S.score), zugabeNeu = zugabenVon(S.score);
  let aufstieg = null, staender = [];
  if (stufeNeu > (S.stufe || 0)) {
    S.stufe = stufeNeu; S.zugabe = zugabeNeu;
    if (stufeNeu === 1) S.tray.forEach(t => { if (t) t.d = 0; }); // in Stufe 2 darf jedes Instrument einmal gedreht werden
    aufstieg = {titel: `Stufe ${stufeNeu + 1}: ${STUFEN[stufeNeu].n}`, text: STUFEN[stufeNeu].text};
    staender = staenderAufstellen(STUFEN[stufeNeu].staender);
  } else if (zugabeNeu > (S.zugabe || 0)) {
    S.zugabe = zugabeNeu;
    aufstieg = {titel: `Zugabe ${zugabeNeu}`, text: ZUGABE_TEXT};
    staender = staenderAufstellen(ZUGABE_STAENDER);
  }
  S.tray[i] = null;
  if (S.tray.every(x => !x)) S.tray = [rnd(), rnd(), rnd()];
  draw();
  weg.forEach(k => { const d = cells[k]; d.classList.remove('flash'); void d.offsetWidth; d.classList.add('flash'); });
  staender.forEach(k => cells[k].classList.add('neu'));
  if (g.length) pop(`+${gewinn}` + (S.combo > 1 ? ` · Kombo ×${S.combo}` : '') + (rein ? '\nRegisterbonus!' : ''));
  save(); pruefen();
  if (aufstieg && !S.over) setTimeout(() => infoZeigen(aufstieg), g.length ? 700 : 150);
}
/* Infokarte beim Aufstieg: was ab jetzt gilt. Das Spiel wartet, bis sie geschlossen ist. */
function infoZeigen({titel, text}) {
  if (S.over) return;
  $('.rp-info-titel').textContent = titel;
  const ul = $('.rp-info-liste'); ul.textContent = '';
  text.forEach(t => { const li = document.createElement('li'); li.textContent = t; ul.appendChild(li); });
  $('.rp-info').classList.add('on');
  fanfare(4);
  $('.rp-info-weiter').focus();
}
function pop(t, art) {
  const d = document.createElement('div');
  d.className = 'rp-pop' + (art ? ' rp-pop-' + art : ''); d.style.whiteSpace = 'pre'; d.textContent = t;
  $('.rp-brett').appendChild(d); setTimeout(() => d.remove(), art ? 2000 : 1000);
}
async function pruefen() {
  if (S.tray.some(p => p && kannPassen(p))) return;
  $('.rp-info').classList.remove('on');
  S.over = true; save();
  $('.ms-titel').textContent = 'Schlussakkord!';
  $('.ms-grund').textContent = 'Kein Instrument hat mehr Platz auf dem Pult.';
  $('.ms-res').textContent = `${S.score.toLocaleString('de')} Punkte in ${S.zuege} Zügen · Stufe ${(S.stufe || 0) + 1}: ${STUFEN[S.stufe || 0].n}` + (S.zugabe ? `, Zugabe ${S.zugabe}` : '');
  $('.ms-platz').textContent = !S.token ? 'Übungsrunde – nicht in der Rangliste' : S.zuege < 1 ? 'Kein Zug gespielt – nicht gewertet' : 'Wird gewertet …';
  setTimeout(() => { $('.ms-ende').classList.add('on'); schlussTon(); }, 500);
  const r = await abgeben();
  if (r) $('.ms-platz').textContent = MS.platzText(r);
}

/* Bedienelemente */
$('.rp-neu').addEventListener('click', neuesSpiel);
$('.ms-again').addEventListener('click', neuesSpiel);
$('.rp-info-weiter').addEventListener('click', () => $('.rp-info').classList.remove('on'));
$('.rp-ton').addEventListener('click', e => {
  sound = !sound;
  const b = e.currentTarget, i = b.querySelector('i');
  if (i) i.className = 'bi ' + (sound ? 'bi-volume-up' : 'bi-volume-mute'); else b.textContent = sound ? 'Ton an' : 'Ton aus';
  b.title = sound ? 'Ton aus' : 'Ton an'; b.setAttribute('aria-pressed', sound);
});
addEventListener('resize', () => { if (S) draw(); });

laden();
}
}
