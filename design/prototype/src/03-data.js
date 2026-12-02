/* ===================== Icons (Lucide, ISC) ===================== */
const ICONS = {
  dashboard:'<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
  users:'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
  user:'<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
  cap:'<path d="M22 10 12 5 2 10l10 5 10-5Z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/><path d="M22 10v6"/>',
  school:'<path d="M14 22v-4a2 2 0 1 0-4 0v4"/><path d="m18 10 4 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-8l4-2"/><path d="M18 5v17"/><path d="m4 6 8-4 8 4"/><path d="M6 5v17"/><circle cx="12" cy="9" r="2"/>',
  userplus:'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6"/><path d="M22 11h-6"/>',
  swap:'<path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>',
  alert:'<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
  triangle:'<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
  refund:'<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
  chart:'<path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
  settings:'<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
  bell:'<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
  search:'<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
  chevR:'<path d="m9 18 6-6-6-6"/>', chevD:'<path d="m6 9 6 6 6-6"/>', chevL:'<path d="m15 18-6-6 6-6"/>',
  plus:'<path d="M5 12h14"/><path d="M12 5v14"/>',
  download:'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
  check:'<path d="M20 6 9 17l-5-5"/>',
  x:'<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
  clock:'<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
  phone:'<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
  more:'<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
  calendar:'<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
  logout:'<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
  cash:'<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
  file:'<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>',
  send:'<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
  message:'<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
  copy:'<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
  checkCircle:'<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
  xCircle:'<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
  shield:'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/>',
  lock:'<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
  home:'<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
  receipt:'<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
  retry:'<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
  info:'<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
  arrowUR:'<path d="M7 7h10v10"/><path d="M7 17 17 7"/>',
  arrowR:'<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
  filter:'<path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z"/>',
  menu:'<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
  wallet:'<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
  layers:'<path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>',
  minus:'<path d="M5 12h14"/>',
  history:'<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
};
const ic = (n, s = 18, w = 1.75) => `<svg width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[n] || ''}</svg>`;

/* ===================== Formatting ===================== */
const NF = new Intl.NumberFormat('fr-FR');
const f = n => NF.format(n);
const F = n => `${NF.format(n)} FCFA`;
const M = n => `${(n / 1e6).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} M`;
const pct = (a, b) => Math.round((a / b) * 1000) / 10;
const P = n => `${n.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} %`;
const initials = s => s.split(' ').map(w => w[0]).slice(0, 2).join('');
const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

/* ===================== Données de démo (US-11 : 2 années, 6 classes, 150 élèves, 1 compte par rôle) =====================
   Tous les montants affichés sont calculés à partir des lignes de frais et des paiements ci-dessous. */
const TODAY = '2026-11-24';
const SCHOOL = { name: 'Complexe scolaire Les Flamboyants', short: 'Les Flamboyants', city: 'Cotonou', today: 'Mardi 24 novembre 2026' };
const D = iso => iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—';
const DT = iso => `${D(iso)} · ${iso.slice(11, 16)}`;
const slug = x => x.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z]+/g, '.');

// 4 rôles (US-04)
const ROLES = {
  admin: { name: 'Denise Ahouansou', title: 'Administrateur', mail: 'admin@lesflamboyants.test', home: 'dashboard' },
  accountant: { name: 'Armand Gbaguidi', title: 'Comptable', mail: 'comptable@lesflamboyants.test', home: 'transactions' },
  secretary: { name: 'Sophie Adéoti', title: 'Secrétariat', mail: 'secretariat@lesflamboyants.test', home: 'eleves' },
};
const PARENT_MAIL = 'mawuli.houenou@exemple.test';

// Référentiels (US-12, US-19)
const YEARS = [
  { id: 1, name: '2026–2027', start: '2026-09-07', end: '2027-06-30', cur: true },
  { id: 2, name: '2025–2026', start: '2025-09-08', end: '2026-06-30', cur: false },
];
const LEVELS = ['6ème', '5ème', '4ème', '3ème', '2nde', 'Tle'];
const CLASSES = [['6ème A', '6ème', 30], ['5ème A', '5ème', 30], ['4ème A', '4ème', 30], ['3ème A', '3ème', 30], ['2nde C', '2nde', 30], ['Tle D', 'Tle', 25]]
  .map(([name, level, cap], i) => ({ id: i + 1, name, level, cap, year: 1 }));
const KINDS = { registration: 'Inscription', tuition: 'Scolarité', general: 'Frais général' };
const FEE_TYPES = [
  { id: 1, name: 'Inscription', kind: 'registration', mand: true },
  { id: 2, name: 'Scolarité', kind: 'tuition', mand: true },
  { id: 3, name: 'Frais généraux', kind: 'general', mand: true },
  { id: 4, name: 'Cantine', kind: 'general', mand: false },
  { id: 5, name: 'Transport', kind: 'general', mand: false },
];
const SCOL = { '6ème': 215000, '5ème': 215000, '4ème': 235000, '3ème': 235000, '2nde': 225000, 'Tle': 225000 };
const BAREMES = [];
LEVELS.forEach(level => [[1, 35000], [2, SCOL[level]], [3, 25000], [4, 45000], [5, 60000]].forEach(([type, amount]) => BAREMES.push({ id: BAREMES.length + 1, level, type, amount, year: 1 })));
const PLANS = LEVELS.map((level, i) => ({ id: i + 1, level, year: 1, inst: [{ p: 40, d: '2026-09-30' }, { p: 30, d: '2027-01-15' }, { p: 30, d: '2027-04-30' }] }));
const GENERAL_DUE = '2026-09-30';
const typeOf = id => FEE_TYPES.find(t => t.id === id);
const bareme = (level, type) => (BAREMES.find(b => b.level === level && b.type === type && b.year === 1) || {}).amount || 0;
const levelOf = cls => CLASSES.find(c => c.name === cls && c.year === 1).level;
const inClass = name => STUDENTS.filter(s => s.c === name).length;

// FeeGenerator (US-14, US-16) : inscription, frais obligatoires, tranches, facultatifs cochés. La dernière tranche absorbe l'arrondi.
function feeLines(level, opts) {
  const L = [];
  FEE_TYPES.filter(t => t.kind === 'registration' && bareme(level, t.id)).forEach(t => L.push({ l: t.name, type: t.id, due: bareme(level, t.id), date: null }));
  FEE_TYPES.filter(t => t.kind === 'general' && t.mand && bareme(level, t.id)).forEach(t => L.push({ l: t.name, type: t.id, due: bareme(level, t.id), date: GENERAL_DUE }));
  FEE_TYPES.filter(t => t.kind === 'tuition' && bareme(level, t.id)).forEach(t => {
    const total = bareme(level, t.id), inst = (PLANS.find(p => p.level === level && p.year === 1) || { inst: [] }).inst; let sum = 0;
    inst.forEach((x, i) => { const a = i === inst.length - 1 ? total - sum : Math.round(total * x.p / 100); sum += a; L.push({ l: `Tranche ${i + 1}`, type: t.id, due: a, date: x.d }); });
  });
  (opts || []).forEach(id => L.push({ l: typeOf(id).name, type: id, due: bareme(level, id), date: GENERAL_DUE }));
  return L;
}
// Répartition (US-23) : inscription, puis échéance la plus ancienne.
function payOrder(lines) {
  return lines.map((x, i) => ({ x, i })).sort((a, b) => {
    const ra = typeOf(a.x.type).kind === 'registration' ? 0 : 1, rb = typeOf(b.x.type).kind === 'registration' ? 0 : 1;
    return ra - rb || (a.x.date || '9').localeCompare(b.x.date || '9') || a.i - b.i;
  }).map(o => o.x);
}
function spread(lines, amount) {
  const out = []; let left = amount;
  for (const x of payOrder(lines)) { const a = Math.min(left, x.due - x.paid); if (a > 0) { out.push({ x, a }); left -= a; } }
  return out;
}
const PAY = [];
const net = p => p.st === 'succeeded' || p.st === 'refunded' ? p.amt - (p.back || 0) : 0;
function settle(s) {
  s.lines.forEach(x => { x.paid = 0; });
  PAY.filter(p => p.sid === s.id).sort((a, b) => a.at.localeCompare(b.at)).forEach(p => { p.alloc = spread(s.lines, net(p)); p.alloc.forEach(o => { o.x.paid += o.a; }); });
}
// MarkOverdueFees (US-24) : une ligne non soldée après sa date limite est en retard.
const lineSt = x => x.paid >= x.due ? 'paid' : x.date && x.date < TODAY ? 'overdue' : x.paid > 0 ? 'partial' : 'pending';
const LST = { paid: ['Payé', 'b-ok'], partial: ['Partiel', 'b-warn'], overdue: ['En retard', 'b-danger'], pending: ['À payer', 'b-neutral'] };
const totals = s => s.lines.reduce((t, x) => { t.due += x.due; t.paid += x.paid; t.rest += x.due - x.paid; if (lineSt(x) === 'overdue') t.late += x.due - x.paid; return t; }, { due: 0, paid: 0, rest: 0, late: 0 });
const lateLines = s => s.lines.filter(x => lineSt(x) === 'overdue');
const days = iso => Math.round((new Date(TODAY) - new Date(iso)) / 864e5);

let seed = 20261124; const rnd = () => { seed |= 0; seed = seed + 0x6D2B79F5 | 0; let t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };
const pick = a => a[Math.floor(rnd() * a.length)];
const STUDENTS = [];
const pad = (n, w) => String(n).padStart(w, '0');
let nextId = 1;
function addStudent(d) {
  const s = { id: 's' + nextId, mat: 'CEG-26-' + pad(nextId, 4), opts: [], ...d, n: `${d.pre} ${d.nom}` }; nextId++;
  s.lines = feeLines(levelOf(s.c), s.opts); STUDENTS.push(s); return s;
}
const payer = s => s.par.find(g => g.payer);
function pay(s, amt, at, m, o = {}) { const p = { id: PAY.length + 1, uuid: 'p' + (PAY.length + 1), sid: s.id, amt, at, m, st: 'succeeded', phone: m === 'momo' ? payer(s).tel : null, ...o }; PAY.push(p); return p; }

[['Houénou', 'Sènami', 'F', '2012-05-11', '3ème A', 'Mawuli Houénou', 'Père', '01 96 10 45 22', [[60000, '2026-09-05T09:10', 'momo'], [94000, '2026-09-28T11:21', 'momo'], [20000, '2026-11-18T07:51', 'momo']]],
 ['Houénou', 'Kossi', 'M', '2015-02-03', '6ème A', 'Mawuli Houénou', 'Père', '01 96 10 45 22', [[60000, '2026-09-05T09:32', 'cash']]],
 ['Agbodjan', 'Adjovi', 'F', '2009-07-19', 'Tle D', 'Codjo Agbodjan', 'Père', '01 97 42 18 06', [[60000, '2026-09-03T10:05', 'momo'], [157500, '2026-09-29T18:12', 'momo'], [67500, '2026-11-20T19:12', 'momo']]],
 ['Hountondji', 'Codjo', 'M', '2009-01-27', 'Tle D', 'Émilie Hountondji', 'Mère', '01 91 08 33 14', [[60000, '2026-09-04T08:40', 'cash'], [49000, '2026-11-23T18:47', 'momo']]],
 ['Dossou', 'Koffi', 'M', '2012-10-08', '3ème A', 'Séraphine Dossou', 'Mère', '01 97 63 29 41', [[35000, '2026-09-04T09:20', 'cash']]],
 ['Aïssi', 'Grâce', 'F', '2013-12-01', '5ème A', 'Marcellin Aïssi', 'Père', '01 66 21 47 90', [[60000, '2026-09-02T12:02', 'momo'], [86000, '2026-09-27T16:30', 'momo']]],
 ['Zinsou', 'Fifamè', 'F', '2013-03-15', '4ème A', 'Rodrigue Zinsou', 'Tuteur', '01 95 72 10 38', [[60000, '2026-09-06T10:00', 'momo'], [94000, '2026-11-22T11:03', 'momo']]],
 ['Ahouandjinou', 'Mahougnon', 'M', '2011-06-22', '2nde C', 'Bernadette Ahouandjinou', 'Mère', '01 94 55 02 17', [[60000, '2026-09-08T09:15', 'momo']]],
 ['Kpadonou', 'Ifèdé', 'F', '2015-08-30', '6ème A', 'Gilles Kpadonou', 'Père', '01 67 30 88 12', [[60000, '2026-08-28T10:20', 'cash'], [215000, '2026-10-09T15:45', 'momo']]],
 ['Bello', 'Rachidi', 'M', '2009-11-12', 'Tle D', 'Aminatou Bello', 'Mère', '01 96 48 71 05', [[150000, '2026-09-26T13:05', 'momo'], [67500, '2026-11-24T09:58', 'momo']]],
 ['Tossou', 'Ornella', 'F', '2013-04-05', '4ème A', 'Fernand Tossou', 'Père', '01 61 09 54 23', [[129000, '2026-09-30T11:40', 'momo'], [25000, '2026-11-24T09:12', 'cash']]],
 ['Gnonlonfoun', 'Eméric', 'M', '2014-09-17', '5ème A', 'Prisca Gnonlonfoun', 'Mère', '01 90 26 13 77', [[60000, '2026-09-05T11:11', 'momo'], [15000, '2026-10-10T17:20', 'momo'], [86000, '2026-11-21T08:35', 'cash']]],
 ['Dossa', 'Yao', 'M', '2013-01-09', '4ème A', 'Hortense Dossa', 'Mère', '01 62 84 31 59', [[60000, '2026-09-07T10:10', 'cash']]],
 ['Agossou', 'Chimène', 'F', '2014-02-26', '5ème A', 'Luc Agossou', 'Père', '01 69 17 40 66', [[60000, '2026-09-09T14:30', 'momo']]],
 ['Akpovi', 'Bienvenu', 'M', '2009-03-31', 'Tle D', 'Clarisse Akpovi', 'Mère', '01 98 03 56 72', []],
].forEach(([nom, pre, sexe, nais, c, pn, lien, tel, ps]) => {
  const s = addStudent({ nom, pre, sexe, nais, c, par: [{ n: pn, lien, tel, mail: slug(pn) + '@exemple.test', payer: true }] });
  ps.forEach(([a, at, m]) => pay(s, a, at, m));
});
const NOMS = ['Adjakou', 'Hounkpatin', 'Sossou', 'Dagba', 'Gbénou', 'Lawani', 'Zannou', 'Kouassi', 'Tchibozo', 'Amoussou', 'Codjia', 'Fagnon', 'Bocovo', 'Hessou', 'Kiki', 'Djossa', 'Vodounou', 'Yèhouénou', 'Assogba', 'Gandaho'];
const PRE_F = ['Afi', 'Reine', 'Nadège', 'Mariam', 'Estelle', 'Sabine', 'Colombe', 'Inès', 'Rolande', 'Yasmine'], PRE_M = ['Sèwanou', 'Fabrice', 'Ismaël', 'Romaric', 'Giovanni', 'Wilfrid', 'Nourou', 'Hervé', 'Donald', 'Cyrille'];
const PRE_P = ['Pascal', 'Odile', 'Salami', 'Justine', 'Firmin', 'Rosalie', 'Edgard', 'Viviane', 'Théophile', 'Awa'];
const TARGET = { '6ème A': 28, '5ème A': 26, '4ème A': 25, '3ème A': 27, '2nde C': 22, 'Tle D': 22 }, BIRTH = { '6ème A': 2015, '5ème A': 2014, '4ème A': 2013, '3ème A': 2012, '2nde C': 2011, 'Tle D': 2009 };
Object.keys(TARGET).forEach(c => {
  while (inClass(c) < TARGET[c]) {
    const sexe = rnd() < .5 ? 'F' : 'M', nom = pick(NOMS), pn = `${pick(PRE_P)} ${nom}`, opts = []; if (rnd() < .25) opts.push(4); if (rnd() < .12) opts.push(5);
    const s = addStudent({ nom, pre: pick(sexe === 'F' ? PRE_F : PRE_M), sexe, nais: `${BIRTH[c]}-${pad(1 + Math.floor(rnd() * 12), 2)}-${pad(1 + Math.floor(rnd() * 28), 2)}`, c, opts, par: [{ n: pn, lien: pick(['Père', 'Mère']), tel: `01 ${pick([61, 66, 67, 90, 95, 96, 97])} ${pad(Math.floor(rnd() * 100), 2)} ${pad(Math.floor(rnd() * 100), 2)} ${pad(Math.floor(rnd() * 100), 2)}`, mail: `${slug(pn)}${nextId}@exemple.test`, payer: true }] });
    const k = STUDENTS.length, m = () => rnd() < .28 ? 'cash' : 'momo', at = (mo, a, b) => `2026-${pad(mo, 2)}-${pad(a + Math.floor(rnd() * (b - a + 1)), 2)}T${pad(8 + Math.floor(rnd() * 10), 2)}:${pad(Math.floor(rnd() * 60), 2)}`;
    const insc = s.lines[0].due, first = s.lines.filter(x => x.date === GENERAL_DUE).reduce((a, x) => a + x.due, 0), rest = s.lines.reduce((a, x) => a + x.due, 0) - insc - first;
    pay(s, insc, k % 3 ? at(8, 17, 31) : at(9, 1, 7), m());
    if (k % 17 === 0) pay(s, Math.round(first * .4 / 5000) * 5000, at(9, 20, 30), m());
    else { if (k % 4 === 0) pay(s, first, at(10, 1, 25), m()); else pay(s, first, at(9, 10, 30), m()); if (k % 11 === 0) pay(s, rest, at(11, 2, 20), m()); else if (k % 13 === 0) pay(s, 30000, at(11, 3, 23), 'momo'); }
  }
});
const stu = id => STUDENTS.find(s => s.id === id);
const named = n => STUDENTS.find(s => s.n === n);
pay(named('Kossi Houénou'), 40000, '2026-11-24T10:15', 'momo', { st: 'failed', why: 'Solde MoMo insuffisant' });
pay(named('Mahougnon Ahouandjinou'), 30000, '2026-11-23T16:20', 'momo', { st: 'failed', why: 'Refusé par le payeur' });
pay(named('Grâce Aïssi'), 64500, '2026-11-24T10:42', 'momo', { st: 'pending' });
// Reçus : numéro séquentiel par année (US-25)
let recSeq = 0;
const nextRec = () => `2026-${pad(++recSeq, 5)}`;
PAY.filter(p => p.st === 'succeeded').sort((a, b) => a.at.localeCompare(b.at)).forEach(p => { p.rec = nextRec(); });

// Remboursements (US-26) : demandé → approuvé ou refusé → traité
const findPay = (n, amt) => PAY.find(p => p.sid === named(n).id && p.amt === amt && p.st === 'succeeded');
const REFUNDS = [
  { id: 4, p: findPay('Sènami Houénou', 20000), amt: 20000, why: 'Paiement en double', by: 'Armand Gbaguidi', at: '2026-11-21', st: 'requested' },
  { id: 3, p: findPay('Adjovi Agbodjan', 67500), amt: 67500, why: 'Versement anticipé à rendre au parent', by: 'Armand Gbaguidi', at: '2026-11-21', st: 'approved', dec: 'Denise Ahouansou' },
  { id: 2, p: findPay('Eméric Gnonlonfoun', 15000), amt: 15000, why: 'Versé pour un autre élève', by: 'Armand Gbaguidi', at: '2026-11-12', st: 'processed', dec: 'Denise Ahouansou' },
  { id: 1, p: findPay('Fifamè Zinsou', 94000), amt: 25000, why: 'Demande du parent', by: 'Armand Gbaguidi', at: '2026-11-23', st: 'rejected', dec: 'Denise Ahouansou', rej: 'La tranche est due.' },
];
REFUNDS[2].p.back = 15000; REFUNDS[2].p.st = 'refunded';
const RST = { requested: ['Demandé', 'b-warn'], approved: ['Approuvé', 'b-info'], rejected: ['Refusé', 'b-neutral'], processed: ['Traité', 'b-ok'] };
const PST = { initiated: ['Initié', 'b-neutral'], pending: ['En attente', 'b-warn'], succeeded: ['Réussi', 'b-ok'], failed: ['Échoué', 'b-danger'], refunded: ['Remboursé', 'b-info'] };
const OP = { momo: 'MoMo', cash: 'Espèces' };
const opChip = k => `<span class="op op-${k === 'momo' ? 'mtn' : 'cash'}"><i></i>${OP[k]}</span>`;
const badge = ([l, c]) => `<span class="badge ${c}">${l}</span>`;
STUDENTS.forEach(settle);
const stuBadge = s => { const t = totals(s); return badge(t.rest === 0 ? ['Soldé', 'b-ok'] : t.late ? ['En retard', 'b-danger'] : ['À jour', 'b-info']); };

// Historique des envois (US-29, US-38, US-39) : rappels J-7 et J-2 de la tranche 1, une fois par parent
const NLOG = [];
const log = (g, what, at, ok = true, err = '') => ['E-mail', 'In-app'].forEach(ch => NLOG.push({ to: g.n, mail: g.mail, ch, at, what, ok: ch === 'In-app' || ok, err }));
[['2026-09-23T09:00', 'Rappel J‑7'], ['2026-09-28T09:00', 'Rappel J‑2']].forEach(([at, l]) => {
  const seen = new Set();
  STUDENTS.forEach(s => { const open = s.lines.some(x => x.date === GENERAL_DUE && x.due > PAY.filter(p => p.sid === s.id && p.at < at).reduce((t, p) => t + (p.alloc || []).filter(o => o.x === x).reduce((a, o) => a + o.a, 0), 0)), g = payer(s);
    if (open && !seen.has(g.mail)) { seen.add(g.mail); log(g, `${l} · échéance du 30/09/2026`, at, g.n !== 'Séraphine Dossou', 'Adresse refusée par le serveur'); } });
});
PAY.filter(p => p.at >= '2026-11-18' && p.st === 'succeeded').forEach(p => log(payer(stu(p.sid)), `Paiement réussi · reçu ${p.rec}`, p.at));
PAY.filter(p => p.st === 'failed').forEach(p => log(payer(stu(p.sid)), `Paiement échoué · ${F(p.amt)}`, p.at));
log(payer(named('Eméric Gnonlonfoun')), 'Remboursement traité · 15 000 FCFA', '2026-11-14T16:02');
NLOG.sort((a, b) => b.at.localeCompare(a.at));

// Cloche (US-42), pour tout utilisateur connecté
const NOTIFS = { admin: [], accountant: [], secretary: [], guardian: [
  { t: 'Paiement échoué', s: 'Kossi · 40 000 FCFA · aucun montant débité', at: '2026-11-24T10:15', i: 'xCircle', tone: 'it-danger', read: false },
  { t: 'Paiement réussi', s: `Sènami · 20 000 FCFA · reçu ${findPay('Sènami Houénou', 20000).rec}`, at: '2026-11-18T07:51', i: 'checkCircle', tone: 'it-ok', read: true },
] };
NOTIFS.admin.push({ t: 'Remboursement à valider', s: 'Sènami Houénou · 20 000 FCFA', at: '2026-11-21T14:20', i: 'refund', tone: 'it-warn', read: false });
NOTIFS.accountant.push({ t: 'Remboursement approuvé', s: 'Adjovi Agbodjan · 67 500 FCFA', at: '2026-11-22T09:10', i: 'refund', tone: 'it-accent', read: false });
const unread = who => NOTIFS[who].filter(x => !x.read).length;
const notify = (who, n) => NOTIFS[who].unshift({ at: TODAY + 'T11:30', read: false, ...n });
const isMawuli = s => payer(s).mail === PARENT_MAIL;
