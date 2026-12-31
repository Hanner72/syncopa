/* Ventil-Held – Noten lesen und richtig greifen (ventilheld.php). Rahmen, Rangliste und Wertung: spiele.js (MS).
   Farben kommen aus dem Syncopa-Theme (hell/dunkel), Notenzeichen aus der lokalen Schrift Noto Music (spiele.css). */
{
const root = document.getElementById('ventilheld');
if (root) {
const $ = s => root.querySelector(s);
const best = MS.bestwert(root), R = MS.rangliste(root, best);

/* Griffe für Instrumente in B mit drei Ventilen, notiert im Violinschlüssel (MIDI 60 = c') */
const GRIFF = {54:'123',55:'13',56:'23',57:'12',58:'1',59:'2',60:'',61:'123',62:'13',63:'23',64:'12',65:'1',66:'2',
  67:'',68:'23',69:'12',70:'1',71:'2',72:'',73:'12',74:'1',75:'2',76:'',77:'1',78:'2',79:'',80:'23',81:'12',82:'1',83:'2',84:''};
/* Welche Töne ab welcher Stufe dazukommen */
const STUFEN = [[60,62,64,65,67],[69,71,72],[70,66,59,57,55],[74,76,77,79],[61,63,68,73,75,78,80,58,56,54],[81,82,83,84]];
/* anzeige: Abstand Notenbild zu Griff-Tabelle, klang: Abstand klingender Ton zu Griff-Tabelle */
const INSTR = {
  trompete: {schl: 'violin', anzeige: 0,   klang: -2,  farbe: 'trompete',  max: 84},
  bariton:  {schl: 'bass',   anzeige: -14, klang: -14, farbe: 'tenorhorn', max: 79},
  tuba:     {schl: 'bass',   anzeige: -26, klang: -26, farbe: 'tuba',      max: 77},
};
/* Notennamen: [Stammton 0=C … 6=H, Vorzeichen] je Halbton; Violinschlüssel B-Instrumente, Bassschlüssel mit ♭ */
const SPELL = {
  violin: [[0,''],[0,'♯'],[1,''],[2,'♭'],[2,''],[3,''],[3,'♯'],[4,''],[4,'♯'],[5,''],[6,'♭'],[6,'']],
  bass:   [[0,''],[1,'♭'],[1,''],[2,'♭'],[2,''],[3,''],[4,'♭'],[4,''],[5,'♭'],[5,''],[6,'♭'],[6,'']],
};
const UNTEN = {violin: 30, bass: 18};   // unterste Notenlinie: e' bzw. G
const GRUEN = '#5b8a72', ROT = '#e0503f';
const LUFT = 5;

const cv = $('.vh-noten'), g = cv.getContext('2d');
let W = 0, H = 240, LG = 13, HX = 130;
let G = null, wahl = MS.speicher.get('ventilheld-instrument', 'trompete'), hilfe = false;
let seite = MS.speicher.get('ventilheld-blasen', 'rechts') === 'links' ? 'links' : 'rechts';   // Blasen-Knopf links oder rechts
if (!INSTR[wahl]) wahl = 'trompete';
const gedrueckt = {1: false, 2: false, 3: false};

function groesse() {
  const dpr = devicePixelRatio || 1;
  W = cv.clientWidth; H = cv.clientHeight || 240;
  LG = Math.max(10, Math.min(14, H / 18));
  HX = Math.min(150, Math.max(110, W * .22));
  cv.width = W * dpr; cv.height = H * dpr; g.setTransform(dpr, 0, 0, dpr, 0, 0);
  zeichnen();
}

/* Notenbild */
const spell = (midi, schl) => { const [l, a] = SPELL[schl][((midi % 12) + 12) % 12]; return {step: (Math.floor(midi / 12) - 1) * 7 + l, acc: a}; };
const yVon = (step, schl) => H / 2 + 6 + (UNTEN[schl] + 4 - step) * LG / 2;
const griffText = gr => gr ? gr.split('').join('·') : '0';

function zeichnen(jetzt = performance.now()) {
  const I = INSTR[G ? G.instr : wahl], schl = I.schl, u = UNTEN[schl];
  g.clearRect(0, 0, W, H);
  const tinte = MS.farbe('--text-primary', '#2c3e50'), gold = MS.farbe('--c-warning', '#D19A3E');
  // Notenlinien
  g.strokeStyle = tinte; g.lineWidth = 1.3;
  for (let s = 0; s < 5; s++) { const y = yVon(u + s * 2, schl); g.beginPath(); g.moveTo(12, y); g.lineTo(W - 12, y); g.stroke(); }
  // Schlüssel
  g.fillStyle = tinte; g.textAlign = 'left'; g.textBaseline = 'alphabetic';
  if (schl === 'violin') { g.font = `${LG * 4.1}px "Noto Music"`; g.fillText('𝄞', 16, yVon(u + 2, schl) + LG * .05); }
  else { g.font = `${LG * 4.1}px "Noto Music"`; g.fillText('𝄢', 18, yVon(u + 6, schl) + LG * 2.7); }
  // Spiel-Linie
  g.globalAlpha = .22; g.fillStyle = gold; g.fillRect(HX - 16, 8, 32, H - 16);
  g.globalAlpha = 1; g.fillRect(HX - 2, 8, 4, H - 16);
  if (!G) return;
  for (const n of G.noten) note(n, I, jetzt, tinte);
  if (G.text && jetzt - G.text.t < 900) {
    const a = 1 - (jetzt - G.text.t) / 900;
    g.globalAlpha = a; g.fillStyle = G.text.farbe; g.font = `700 ${LG * 1.7}px Inter, system-ui, sans-serif`; g.textAlign = 'center';
    g.fillText(G.text.s, HX, 30 - (1 - a) * 12); g.globalAlpha = 1;
  }
}

function note(n, I, jetzt, tinte) {
  const schl = I.schl, u = UNTEN[schl], {step, acc} = spell(n.w + I.anzeige, schl), y = yVon(step, schl);
  let x = n.x, alpha = 1, farbe = tinte;
  if (n.status === 'treffer') { farbe = GRUEN; alpha = Math.max(0, 1 - (jetzt - n.t) / 400); }
  if (n.status === 'verpasst') { farbe = ROT; alpha = Math.max(0, 1 - (jetzt - n.t) / 900); }
  if (n.wackeln && jetzt - n.wackeln < 250) x += Math.sin((jetzt - n.wackeln) / 18) * 4;
  g.globalAlpha = alpha; g.fillStyle = g.strokeStyle = farbe; g.lineWidth = 1.3;
  // Hilfslinien
  for (let s = u - 2; s >= step; s -= 2) { const ly = yVon(s, schl); g.beginPath(); g.moveTo(x - LG * 1.05, ly); g.lineTo(x + LG * 1.05, ly); g.stroke(); }
  for (let s = u + 10; s <= step; s += 2) { const ly = yVon(s, schl); g.beginPath(); g.moveTo(x - LG * 1.05, ly); g.lineTo(x + LG * 1.05, ly); g.stroke(); }
  // Notenkopf und Hals
  g.save(); g.translate(x, y); g.rotate(-.35); g.beginPath(); g.ellipse(0, 0, LG * .68, LG * .48, 0, 0, Math.PI * 2); g.fill(); g.restore();
  g.lineWidth = 1.6; g.beginPath();
  if (step < u + 4) { g.moveTo(x + LG * .62, y - 2); g.lineTo(x + LG * .62, y - LG * 3.4); }
  else { g.moveTo(x - LG * .62, y + 2); g.lineTo(x - LG * .62, y + LG * 3.4); }
  g.stroke();
  if (acc) { g.font = `${LG * 2.4}px "Noto Music"`; g.textAlign = 'center'; g.fillText(acc, x - LG * 1.9, y + LG * .55); }
  // Griff anzeigen: bei Griffhilfe immer, sonst nach einem Fehler
  if (hilfe || n.zeigen) {
    g.font = `700 ${LG * 1.2}px Inter, system-ui, sans-serif`; g.textAlign = 'center';
    g.fillStyle = n.zeigen && !hilfe ? ROT : tinte;
    g.fillText(griffText(GRIFF[n.w]), x, H - 10);
  }
  g.globalAlpha = 1;
}

/* Spielablauf */
function info() {
  $('.vh-stufe').textContent = G.stufe;
  $('.vh-serie').textContent = G.serie;
  $('.vh-mult').textContent = '×' + mult();
  const l = $('.vh-luft'); l.textContent = '';
  for (let j = 0; j < LUFT; j++) { const i = document.createElement('i'); if (j >= G.luft) i.className = 'weg'; l.appendChild(i); }
  l.setAttribute('aria-label', `${G.luft} von ${LUFT}`);
  $('.ms-score').textContent = G.punkte.toLocaleString('de');
}
const mult = () => 1 + Math.min(3, Math.floor(G.serie / 8));
const tempo = () => Math.min(240, 55 + G.treffer * 1.6);
const abstand = () => Math.max(90, 170 - G.treffer);

function neueNote() {
  const I = INSTR[G.instr];
  const pool = STUFEN.slice(0, G.stufe).flat().filter(w => w <= I.max);
  let w;
  do { w = pool[Math.random() * pool.length | 0]; } while (pool.length > 2 && w === G.letzteNote);
  G.letzteNote = w;
  return {w, x: W + LG * 2, status: 'offen'};
}

async function starten() {
  $('.vh-setup').hidden = true;
  $('.ms-ende').classList.remove('on');
  if (document.activeElement) document.activeElement.blur();
  // am Handy: Notenzeile und Ventile ganz ins Bild holen
  if (innerWidth < 992 || innerHeight < 600) $('.vh-info').scrollIntoView?.({block: 'start', behavior: 'smooth'});
  G = {instr: wahl, punkte: 0, treffer: 0, zuege: 0, serie: 0, stufe: 1, luft: LUFT, noten: [], laeuft: true, letzt: 0, token: null, text: null};
  info();
  requestAnimationFrame(schritt);
  try { G.token = await R.start(hilfe ? 'hilfe' : ''); $('.ms-status').textContent = ''; }
  catch (e) { $('.ms-status').textContent = 'Übungsrunde – ' + e.message; }
}

function schritt(t) {
  if (!G || !G.laeuft) return;
  const dt = G.letzt ? Math.min(.05, (t - G.letzt) / 1000) : 0; G.letzt = t;
  const v = tempo();
  for (const n of G.noten) if (n.status === 'offen') n.x -= v * dt; else n.x -= v * dt * .3;
  const letzte = G.noten[G.noten.length - 1];
  if (!letzte || letzte.x < W - abstand()) G.noten.push(neueNote());
  const vorne = G.noten.find(n => n.status === 'offen');
  if (vorne && vorne.x <= HX) {
    vorne.status = 'verpasst'; vorne.t = t; vorne.zeigen = true;
    G.zuege++; verlust('Zu spät!', t);
  }
  G.noten = G.noten.filter(n => n.x > -40 && !(n.status !== 'offen' && t - n.t > 900));
  zeichnen(t);
  if (G.laeuft) requestAnimationFrame(schritt);
}

function verlust(text, t) {
  G.serie = 0; G.luft--;
  G.text = {s: text, farbe: ROT, t};
  MS.geraeusch('kiekser');
  info();
  if (G.luft <= 0) ende();
}

function blasen() {
  if (!G || !G.laeuft) return;
  const vorne = G.noten.find(n => n.status === 'offen');
  if (!vorne) return;
  const t = performance.now(), griff = ['1', '2', '3'].filter(k => gedrueckt[k]).join('');
  if (griff === GRIFF[vorne.w]) {
    const I = INSTR[G.instr];
    vorne.status = 'treffer'; vorne.t = t;
    const alteStufe = G.stufe;
    G.serie++; G.treffer++; G.zuege++;
    let p = 10 * mult(); if (hilfe) p = Math.round(p / 3);   // Griffhilfe: ein Drittel der Punkte
    G.punkte += p;
    G.stufe = Math.min(STUFEN.length, 1 + Math.floor(G.treffer / 10));
    G.text = {s: `+${p}`, farbe: GRUEN, t};
    MS.klang(I.farbe, MS.hz(vorne.w + I.klang), {dauer: .4, laut: .22});
    best.pruefe(G.punkte);
    info();
    if (G.stufe > alteStufe) stufeBlitz();
  } else {
    vorne.wackeln = t; vorne.zeigen = true;
    G.zuege++;
    verlust('Kiekser!', t);
  }
}

/** Neue Stufe: kurz über der Notenzeile aufblitzen lassen, mit kleinem Signal */
function stufeBlitz() {
  const b = $('.vh-blitz');
  b.textContent = '';
  const t = document.createElement('b'); t.textContent = `Stufe ${G.stufe}`;
  const u = document.createElement('small'); u.textContent = G.stufe >= STUFEN.length ? 'Alle Töne dabei – jetzt wird es schneller!' : 'Neue Töne kommen dazu';
  b.append(t, u);
  b.classList.remove('on'); void b.offsetWidth; b.classList.add('on');
  [0, 4, 7].forEach((s, j) => MS.klang('trompete', MS.hz(72 + s), {start: .12 + j * .08, dauer: j === 2 ? .45 : .18, laut: .06}));
}

function ende() {
  G.laeuft = false;
  zeichnen();
  const token = G.token; G.token = null;
  MS.abschluss(root, R, token, {
    titel: 'Luft ist aus!',
    grund: `${LUFT} Fehler – die Luft reicht nicht mehr.`,
    text: `${G.punkte.toLocaleString('de')} Punkte · ${G.treffer} Noten richtig · Stufe ${G.stufe}${hilfe ? ' · mit Griffhilfe (⅓ Punkte)' : ''}`,
    punkte: G.punkte, zuege: G.zuege,
  });
}

/* Bedienung: Tastatur */
const TASTEN = {j: '1', k: '2', l: '3', 1: '1', 2: '2', 3: '3'};
function ventil(v, an) {
  gedrueckt[v] = an;
  root.querySelector(`.vh-v[data-v="${v}"]`).classList.toggle('an', an);
}
document.addEventListener('keydown', e => {
  if (!G || !G.laeuft || e.ctrlKey || e.metaKey || e.altKey) return;
  const v = TASTEN[e.key.toLowerCase()];
  if (v) { e.preventDefault(); if (!e.repeat) ventil(v, true); return; }
  if (e.key === ' ') {
    e.preventDefault();
    if (!e.repeat) { const b = $('.vh-blasen'); b.classList.add('an'); blasen(); }
  }
});
document.addEventListener('keyup', e => {
  const v = TASTEN[e.key.toLowerCase()];
  if (v) ventil(v, false);
  if (e.key === ' ') $('.vh-blasen').classList.remove('an');
});
addEventListener('blur', () => { ['1', '2', '3'].forEach(v => ventil(v, false)); });

/* Bedienung: Maus und Finger (mehrere Finger gleichzeitig möglich); langes Drücken öffnet kein Menü */
$('.vh-ventile').addEventListener('contextmenu', e => e.preventDefault());
root.querySelectorAll('.vh-v').forEach(b => {
  const v = b.dataset.v;
  b.addEventListener('pointerdown', e => { e.preventDefault(); b.setPointerCapture(e.pointerId); ventil(v, true); });
  ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(ev => b.addEventListener(ev, () => ventil(v, false)));
});
const bl = $('.vh-blasen');
bl.addEventListener('pointerdown', e => { e.preventDefault(); bl.classList.add('an'); blasen(); });
['pointerup', 'pointercancel', 'pointerleave'].forEach(ev => bl.addEventListener(ev, () => bl.classList.remove('an')));

/* Startfenster */
function wahlZeigen() {
  root.querySelectorAll('.vh-wahl .wahl').forEach(b => b.setAttribute('aria-pressed', b.dataset.i === wahl));
  $('.vh-hilfe').setAttribute('aria-pressed', hilfe);
  root.querySelectorAll('.vh-seiten .wahl').forEach(b => b.setAttribute('aria-pressed', b.dataset.s === seite));
  $('.vh-ventile').classList.toggle('links', seite === 'links');
  zeichnen();
}
root.querySelectorAll('.vh-wahl .wahl').forEach(b => b.addEventListener('click', () => {
  wahl = b.dataset.i; MS.speicher.set('ventilheld-instrument', wahl); wahlZeigen();
}));
$('.vh-hilfe').addEventListener('click', () => { hilfe = !hilfe; wahlZeigen(); });
root.querySelectorAll('.vh-seiten .wahl').forEach(b => b.addEventListener('click', () => {
  seite = b.dataset.s; MS.speicher.set('ventilheld-blasen', seite); wahlZeigen();
}));
$('.vh-los').addEventListener('click', starten);
$('.ms-again').addEventListener('click', () => { $('.ms-ende').classList.remove('on'); $('.vh-setup').hidden = false; G = null; zeichnen(); });

const ro = new ResizeObserver(groesse); ro.observe(cv);
wahlZeigen();
if (document.fonts) document.fonts.load(`20px "Noto Music"`, '𝄞𝄢♯♭').then(() => zeichnen()).catch(() => {});
}
}
