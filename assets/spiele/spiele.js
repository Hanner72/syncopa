/* Syncopa-Spiele – gemeinsame Teile: Instrumente, Klangerzeugung, Bestwert, Rangliste (Woche/Jahr/ewig), Wertung.
   Rahmen und Markup: includes/spiel_rahmen.php, Schnittstelle: api/spiele.php */
window.MS = (() => {

/* Instrumente mit Farbe (gedämpfte Vereinsfarben), Symbol (24×24-Pfad) und Klangfarbe */
const INS = [
  {n:'Trompete',   k:'#d19a3e', f:523, w:'sawtooth', t:'trompete',   d:'M2 10h9V7h1.5v3H14V7h1.5v3H16l6-4v12l-6-4H2z'},
  {n:'Posaune',    k:'#d9773a', f:233, w:'sawtooth', t:'posaune',    d:'M2 7h12v2H4v6h12v2H2zM14 7l8-4v10l-8-4z'},
  {n:'Tuba',       k:'#8d6a4f', f:87,  w:'triangle', t:'tuba',       d:'M4 1h16l-4 5v2.5a7 7 0 1 1-8 0V6zM12 11.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7z', e:1},
  {n:'Klarinette', k:'#4471a3', f:392, w:'square',   t:'klarinette', d:'M11 1h2v15l3 6H8l3-6zM8.5 5h2v1.5h-2zM8.5 9h2v1.5h-2z'},
  {n:'Flöte',      k:'#5b8a72', f:880, w:'sine',     t:'floete',     d:'M1 10h22v4H1zM6 11.2h1.6v1.6H6zM10 11.2h1.6v1.6H10zM14 11.2h1.6v1.6H14z', e:1},
  {n:'Saxophon',   k:'#8a6bb0', f:311, w:'sawtooth', t:'saxophon',   d:'M13 2h5v2h-2v11a5 5 0 0 1-10 0l-2-5h6l-1 5a2 2 0 0 0 4 0V4z'},
  {n:'Schlagwerk', k:'#c4574d', f:0,   w:'noise',    t:'',           d:'M3 9c0-2 4-3.5 9-3.5S21 7 21 9v7c0 2-4 3.5-9 3.5S3 18 3 16zM5 2.5l1-1 7 6.5-1 1zM19 2.5l-1-1-7 6.5 1 1z'},
  {n:'Horn',       k:'#3f8f9a', f:349, w:'triangle', t:'horn',       d:'M9 3a7.5 7.5 0 1 0 0 15 7.5 7.5 0 0 0 0-15zm0 2.2a5.3 5.3 0 1 1 0 10.6 5.3 5.3 0 0 1 0-10.6zM9 8a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM16.3 12.5l6.7-6.5v14l-7.6-3.2z', e:1},
];
const st = document.createElement('style');
st.textContent = INS.map((x, j) => {
  const svg = `<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><path ${x.e ? "fill-rule='evenodd' " : ''}d='${x.d}'/></svg>`;
  return `.ms-sym.i${j}{--k:${x.k};--ic:url("data:image/svg+xml,${encodeURIComponent(svg)}")}`;
}).join('');
document.head.appendChild(st);

/* Klangfarben als Obertonreihen (Stärke des 1., 2., 3. … Teiltons) */
const OBERTOENE = {
  trompete:   [1,.95,.85,.7,.55,.45,.35,.25,.18,.12,.08],
  fluegelhorn:[1,.6,.35,.2,.12,.06],
  tenorhorn:  [1,.65,.4,.25,.14,.08],
  posaune:    [1,.85,.65,.5,.38,.26,.16,.1],
  tuba:       [1,.7,.4,.22,.12,.06],
  horn:       [1,.5,.25,.12,.06],
  klarinette: [1,.02,.75,.02,.5,.02,.3,.02,.15],
  floete:     [1,.3,.1,.04],
  saxophon:   [1,.75,.6,.5,.4,.32,.24,.16,.1],
};
/* Spielweise je Klangfarbe: a = Einschwingzeit, hell = Filter beim Anblasen → gehalten (× Grundton),
   vib = Vibrato-Tiefe (Anteil der Frequenz), vibAb = Vibrato setzt ein nach … s, chor = Abstand der zwei Stimmen in Cent,
   atem = Atemgeräusch, aus = Ausklingzeit */
const PROFIL = {
  trompete:   {a: .035, hell: [2.5, 10], vib: .0035, vibAb: .3,  chor: 5, atem: 0,   aus: .12},
  fluegelhorn:{a: .06,  hell: [2, 6],    vib: .003,  vibAb: .3,  chor: 5, atem: .01, aus: .16},
  tenorhorn:  {a: .06,  hell: [2, 6],    vib: .0025, vibAb: .35, chor: 5, atem: .01, aus: .16},
  posaune:    {a: .06,  hell: [1.8, 8],  vib: .002,  vibAb: .4,  chor: 6, atem: 0,   aus: .18},
  tuba:       {a: .08,  hell: [3, 6],    vib: 0,     vibAb: 0,   chor: 4, atem: .01, aus: .2},
  horn:       {a: .09,  hell: [2, 4.5],  vib: .002,  vibAb: .4,  chor: 6, atem: 0,   aus: .25},
  klarinette: {a: .04,  hell: [6, 7],    vib: 0,     vibAb: 0,   chor: 3, atem: .015,aus: .12},
  floete:     {a: .07,  hell: [5, 6],    vib: .006,  vibAb: .2,  chor: 2, atem: .07, aus: .15},
  saxophon:   {a: .04,  hell: [3, 8],    vib: .006,  vibAb: .25, chor: 7, atem: .025,aus: .14},
};
let ac = null, master = null, hall = null, rauschen = null;
const wellen = {};
function ctx() {
  if (!ac) {
    ac = new (window.AudioContext || window.webkitAudioContext)();
    master = ac.createGain(); master.gain.value = .8; master.connect(ac.destination);
    // leichter Raumhall: künstliche Impulsantwort (abklingendes Rauschen, stereo)
    try {
      const len = ac.sampleRate * 1.6 | 0, ir = ac.createBuffer(2, len, ac.sampleRate);
      for (let k = 0; k < 2; k++) { const d = ir.getChannelData(k); for (let j = 0; j < len; j++) d[j] = (Math.random() * 2 - 1) * (1 - j / len) ** 2.8; }
      const conv = ac.createConvolver(); conv.buffer = ir;
      hall = ac.createGain(); hall.gain.value = .22; hall.connect(conv); conv.connect(master);
    } catch (e) { hall = null; }
  }
  if (ac.state === 'suspended') ac.resume();
  return ac;
}
function welle(name) {
  if (!wellen[name]) {
    const a = OBERTOENE[name] || [1], re = new Float32Array(a.length + 1), im = new Float32Array(a.length + 1);
    a.forEach((v, j) => { im[j + 1] = v; });
    wellen[name] = ac.createPeriodicWave(re, im);
  }
  return wellen[name];
}
function rauschBuffer() {
  if (!rauschen) {
    const len = ac.sampleRate * 2 | 0; rauschen = ac.createBuffer(1, len, ac.sampleRate);
    const d = rauschen.getChannelData(0); for (let j = 0; j < len; j++) d[j] = Math.random() * 2 - 1;
  }
  return rauschen;
}
const hz = midi => 440 * 2 ** ((midi - 69) / 12);
// iOS/Safari geben Ton nur frei, wenn er bei einer echten Berührung (touchend/click) gestartet wird –
// beim ersten Antippen irgendwo auf der Seite den Audio-Kontext anlegen bzw. fortsetzen
const freischalten = () => { try { ctx(); } catch (e) {} };
['touchend', 'click', 'keydown'].forEach(ev => document.addEventListener(ev, freischalten, {passive: true, capture: true}));

/** Einen Ton in einer Klangfarbe spielen. start/dauer in Sekunden, pan -1 (links) … 1 (rechts).
 *  rein: ohne Vibrato und ohne zweite Stimme (exakte Tonhöhe, z. B. fürs Gehörtraining) */
function klang(name, freq, {start = 0, dauer = 1, laut = .15, vib = null, pan = 0, rein = false} = {}) {
  try {
    const c = ctx(), t = c.currentTime + start, P = PROFIL[name] || {a: .05, hell: [4, 8], vib: 0, vibAb: 0, chor: 4, atem: 0, aus: .15};
    const a = Math.min(P.a, dauer * .3), aus = Math.min(P.aus, dauer * .4);
    const g = c.createGain(), lp = c.createBiquadFilter();
    lp.type = 'lowpass'; lp.Q.value = .7;
    lp.frequency.setValueAtTime(Math.min(12000, freq * P.hell[0]), t);
    lp.frequency.linearRampToValueAtTime(Math.min(12000, freq * P.hell[1]), t + a * 2.5);
    // Lautstärke: anblasen, leicht zurücknehmen, halten, ausklingen
    g.gain.setValueAtTime(0, t);
    g.gain.linearRampToValueAtTime(laut, t + a);
    g.gain.linearRampToValueAtTime(laut * .85, t + a * 3);
    g.gain.setValueAtTime(laut * .85, t + Math.max(a * 3, dauer - aus));
    g.gain.linearRampToValueAtTime(0, t + dauer);
    // zwei Stimmen, leicht gegeneinander verstimmt (wärmer); rein: nur eine
    const stimmen = rein ? [0] : [-P.chor / 2, P.chor / 2];
    const tiefe = rein ? 0 : (vib ?? P.vib);
    let lfo = null, lg = null;
    if (tiefe && dauer > (P.vibAb || .25) + .15) {
      lfo = c.createOscillator(); lg = c.createGain();
      lfo.frequency.value = 5.2; lg.gain.setValueAtTime(0, t); lg.gain.linearRampToValueAtTime(freq * tiefe, t + (P.vibAb || .25) + .3);
      lfo.connect(lg); lfo.start(t); lfo.stop(t + dauer + .1);
    }
    stimmen.forEach(cent => {
      const o = c.createOscillator(), og = c.createGain();
      o.setPeriodicWave(welle(name)); o.frequency.value = freq; o.detune.value = cent;
      if (lg) lg.connect(o.frequency);
      og.gain.value = 1 / stimmen.length;
      o.connect(og); og.connect(lp); o.start(t); o.stop(t + dauer + .05);
    });
    // Atemgeräusch (Flöte, Holz)
    if (P.atem) {
      const n = c.createBufferSource(), bp = c.createBiquadFilter(), ng = c.createGain();
      n.buffer = rauschBuffer(); bp.type = 'bandpass'; bp.frequency.value = Math.min(9000, freq * 2.5); bp.Q.value = 1.2;
      ng.gain.setValueAtTime(0, t); ng.gain.linearRampToValueAtTime(laut * P.atem * 4, t + a);
      ng.gain.linearRampToValueAtTime(laut * P.atem, t + a * 3); ng.gain.linearRampToValueAtTime(0, t + dauer);
      n.connect(bp); bp.connect(ng); ng.connect(g); n.start(t); n.stop(t + dauer + .05);
    }
    lp.connect(g);
    let ziel = master;
    if (pan && c.createStereoPanner) { const p = c.createStereoPanner(); p.pan.value = Math.max(-1, Math.min(1, pan)); p.connect(master); ziel = p; }
    g.connect(ziel);
    if (hall) g.connect(hall);
  } catch (e) {}
}
/** Kurzes Geräusch: Trommel, Pauke (tief) oder Kiekser; start in Sekunden */
function geraeusch(art = 'trommel', {start = 0, laut = 1} = {}) {
  try {
    const c = ctx(), t = c.currentTime + start, g = c.createGain();
    g.connect(master);
    if (art === 'kiekser') {
      const o = c.createOscillator(); o.type = 'sawtooth';
      o.frequency.setValueAtTime(900, t); o.frequency.exponentialRampToValueAtTime(1900, t + .12);
      g.gain.setValueAtTime(.06, t); g.gain.exponentialRampToValueAtTime(.0001, t + .18);
      o.connect(g); o.start(t); o.stop(t + .2); return;
    }
    if (hall) g.connect(hall);
    // Fell: Ton mit schnell fallender Tonhöhe (Pauke tiefer und länger)
    const pauke = art === 'pauke', o = c.createOscillator(), og = c.createGain();
    o.type = 'sine';
    o.frequency.setValueAtTime(pauke ? 110 : 190, t); o.frequency.exponentialRampToValueAtTime(pauke ? 65 : 90, t + (pauke ? .4 : .15));
    og.gain.setValueAtTime(.45 * laut, t); og.gain.exponentialRampToValueAtTime(.0001, t + (pauke ? .9 : .25));
    o.connect(og); og.connect(g); o.start(t); o.stop(t + 1);
    // Schnarrsaite bzw. Anschlag: gefiltertes Rauschen
    const len = c.sampleRate * .2 | 0, buf = c.createBuffer(1, len, c.sampleRate), d = buf.getChannelData(0);
    for (let j = 0; j < len; j++) d[j] = (Math.random() * 2 - 1) * (1 - j / len) ** 3;
    const s = c.createBufferSource(), hp = c.createBiquadFilter(), sg = c.createGain();
    s.buffer = buf; hp.type = 'highpass'; hp.frequency.value = pauke ? 400 : 1200; sg.gain.value = (pauke ? .06 : .22) * laut;
    s.connect(hp); hp.connect(sg); sg.connect(g); s.start(t);
  } catch (e) {}
}

/* Kleiner Speicher, der ohne localStorage nicht abstürzt */
const speicher = {
  get(k, d = null) { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
  set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} },
};

/** Bestwert-Anzeige oben rechts, je Spiel und Benutzer */
function bestwert(root) {
  const key = `${root.dataset.spiel}-${root.dataset.uid}-best`, el = root.querySelector('.ms-best');
  let wert = +speicher.get(key, 0) || 0;
  el.textContent = wert.toLocaleString('de');
  return {
    get wert() { return wert; },
    pruefe(v) { if (v > wert) { wert = v; speicher.set(key, v); el.textContent = v.toLocaleString('de'); } },
  };
}

/** Rangliste (Reiter Woche/Jahr/Ewig, ggf. Varianten wie „mit Griffhilfe“) und Wertung über api/spiele.php */
function rangliste(root, best) {
  const API = root.dataset.api || '', SPIEL = root.dataset.spiel;
  const ol = root.querySelector('.ms-liste'), ich = root.querySelector('.ms-ich');
  let zeitraum = 'woche', variante = '';

  async function call(aktion, body, extra = '') {
    if (!API) throw new Error('Keine Verbindung zu Syncopa');
    const url = `${API}?spiel=${encodeURIComponent(SPIEL)}&aktion=${aktion}${extra}`;
    const r = await fetch(url, body
      ? {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body), credentials: 'same-origin'}
      : {credentials: 'same-origin'});
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(d.fehler || 'Fehler ' + r.status);
    return d;
  }
  function leer(text) { ol.textContent = ''; const li = document.createElement('li'); li.className = 'ms-leer'; li.textContent = text; ol.appendChild(li); }

  async function laden() {
    try {
      const d = await call('rangliste', null, '&zeitraum=' + encodeURIComponent(zeitraum) + '&variante=' + encodeURIComponent(variante));
      if (!d.liste.length) leer('Noch keine Ergebnisse – sei die oder der Erste!');
      else {
        ol.textContent = '';
        d.liste.forEach((e, j) => {
          const li = document.createElement('li');
          if (e.ich) li.className = 'ich';
          li.title = `${e.runden} ${e.runden === 1 ? 'Runde' : 'Runden'} gespielt`;
          [['pl', j + 1], ['nm', e.name], ['pt', e.punkte.toLocaleString('de')]].forEach(([c, t]) => {
            const s = document.createElement('span'); s.className = c; s.textContent = t; li.appendChild(s);
            if (c === 'nm' && e.stufe) { const u = document.createElement('small'); u.className = 'st'; u.textContent = e.stufe; s.appendChild(u); }
          });
          ol.appendChild(li);
        });
      }
      ich.textContent = d.ich
        ? `Du bist auf Platz ${d.ich.platz} mit ${d.ich.best.toLocaleString('de')} Punkten.`
        : 'Du hast in diesem Zeitraum noch kein gewertetes Spiel.';
      if (d.ich && best && !variante) best.pruefe(d.ich.best);
    } catch (e) { leer(e.message); ich.textContent = ''; }
  }

  const markieren = (sel, b) => root.querySelectorAll(sel).forEach(x => { x.setAttribute('aria-selected', x === b); x.classList.toggle('active', x === b); });
  root.querySelectorAll('.ms-tabs button').forEach(b => b.addEventListener('click', () => {
    zeitraum = b.dataset.z; markieren('.ms-tabs button', b); laden();
  }));
  /** Variante der Rangliste wählen (Reiter), z. B. beim Start einer Runde mit Griffhilfe */
  function varianteWaehlen(v) {
    const b = root.querySelector(`.ms-varianten button[data-v="${v}"]`);
    if (!b || v === variante) return;
    variante = v; markieren('.ms-varianten button', b); laden();
  }
  root.querySelectorAll('.ms-varianten button').forEach(b => b.addEventListener('click', () => varianteWaehlen(b.dataset.v)));
  laden();

  return {
    laden, varianteWaehlen,
    /** Neue Runde anmelden, liefert ein Token oder wirft einen Fehler */
    start: async (v = '') => { varianteWaehlen(v); return (await call('start', {variante: v})).token; },
    ende: async (token, punkte, zuege) => { const r = await call('ende', {token, punkte, zuege}); laden(); return r; },
  };
}

/** Platz-Text nach der Wertung */
const platzText = r => (r.neuerBestwert ? 'Neuer persönlicher Bestwert! ' : '')
  + (r.woche ? `Platz ${r.woche.platz} diese Woche · ` : '') + `Platz ${r.platz} in der ewigen Rangliste`
  + (r.varianteText ? ` (${r.varianteText})` : '');

/** Ergebnisfenster zeigen und Runde werten */
async function abschluss(root, R, token, {titel, grund = '', text, punkte, zuege}) {
  const o = root.querySelector('.ms-ende'), pl = o.querySelector('.ms-platz');
  o.querySelector('.ms-titel').textContent = titel;
  o.querySelector('.ms-grund').textContent = grund;
  o.querySelector('.ms-res').textContent = text;
  pl.textContent = token ? 'Wird gewertet …' : 'Übungsrunde – nicht in der Rangliste';
  o.classList.add('on');
  o.querySelector('.ms-again').focus({preventScroll: true});
  if (!token || zuege < 1) return null;
  try {
    const r = await R.ende(token, punkte, zuege);
    pl.textContent = platzText(r);
    return r;
  } catch (e) { pl.textContent = 'Nicht gewertet: ' + e.message; return null; }
}

/** Farbe aus den Theme-Variablen (hell/dunkel), z. B. für das Zeichnen im Canvas */
const farbe = (name, ersatz) => (getComputedStyle(document.documentElement).getPropertyValue(name) || '').trim() || ersatz;

return {INS, hz, klang, geraeusch, ctx, speicher, bestwert, rangliste, abschluss, platzText, farbe};
})();
