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

/* ===================== Reference data (one coherent dataset) ===================== */
const SCHOOL = { name: 'Complexe scolaire Les Flamboyants', short: 'Les Flamboyants', city: 'Cotonou', year: '2026–2027', today: 'Mardi 24 novembre 2026', students: 150, classes: 6, years: ['2026–2027', '2025–2026'] };
const ROLES = {
  direction: { name: 'Denise Ahouansou', title: 'Administratrice', home: 'dashboard' },
  compta: { name: 'Armand Gbaguidi', title: 'Comptable', home: 'dashboard' },
  secretariat: { name: 'Sophie Adéoti', title: 'Secrétariat', home: 'eleves' },
};
// Barème by level: inscription + scolarité (3 tranches 40/30/30) + frais généraux
const BAREME = {
  college1: { label: '6ème – 5ème', insc: 35000, scol: 215000, gen: 25000, t: [86000, 64500, 64500] },
  college2: { label: '4ème – 3ème', insc: 35000, scol: 235000, gen: 25000, t: [94000, 70500, 70500] },
  lycee: { label: '2nde – Terminale', insc: 35000, scol: 225000, gen: 25000, t: [90000, 67500, 67500] },
};
const DUE = { insc: '05/09/2026', t1: '30/09/2026', t2: '15/01/2027', t3: '30/04/2027' };
const CLASSES = [
  { c: '6ème A', lvl: 'college1', cap: 30, n: 28, rec: 54, late: 3 }, { c: '5ème A', lvl: 'college1', cap: 30, n: 26, rec: 51, late: 3 },
  { c: '4ème A', lvl: 'college2', cap: 30, n: 25, rec: 52, late: 2 }, { c: '3ème A', lvl: 'college2', cap: 30, n: 27, rec: 55, late: 3 },
  { c: '2nde C', lvl: 'lycee', cap: 30, n: 22, rec: 50, late: 2 }, { c: 'Tle D', lvl: 'lycee', cap: 25, n: 22, rec: 55.6, late: 2 },
];
const KPI = { expected: 42730000, collected: 22640000, overdue: 1286500, overdueCount: 15, monthCollected: 3220000, monthPayments: 64, exigible: 22492000, anticip: 1434500, nextDue: 10119000 };
KPI.remaining = KPI.expected - KPI.collected;
const MONTHS = [
  { k: 'aug', m: 'Août', v: 3.92, exp: 0 }, { k: 'sep', m: 'Sept.', v: 9.86, exp: 22.492 }, { k: 'oct', m: 'Oct.', v: 5.64, exp: 22.492 }, { k: 'nov', m: 'Nov.', v: 3.22, exp: 22.492 },
  { m: 'Déc.', v: null, exp: 22.492 }, { m: 'Janv.', v: null, exp: 32.611 }, { m: 'Févr.', v: null, exp: 32.611 }, { m: 'Mars', v: null, exp: 32.611 }, { m: 'Avr.', v: null, exp: 42.73 },
];
const CHANNELS = [{ k: 'mtn', l: 'MoMo', v: 16300800 }, { k: 'cash', l: 'Espèces', v: 6339200 }];
// Collected amounts by fee type (US-34)
const BY_TYPE = [{ l: 'Scolarité', v: 13905000 }, { l: 'Inscription', v: 5110000 }, { l: 'Frais généraux', v: 3625000 }];
const PERIODS = { year: [22640000, 'Depuis le 1er août'], aug: [3920000, 'Août 2026'], nov: [3220000, 'Novembre 2026'], oct: [5640000, 'Octobre 2026'], sep: [9860000, 'Septembre 2026'] };
// Optional fees offered at enrollment (US-16)
const OPT_FEES = [{ k: 'cantine', l: 'Cantine', a: 45000, h: 'Repas du midi, du lundi au vendredi' }, { k: 'transport', l: 'Transport scolaire', a: 60000, h: 'Ramassage matin et soir' }];
const FEE_TYPES = [
  { l: 'Inscription', kind: 'Obligatoire', how: 'Payée à l’inscription', },
  { l: 'Scolarité', kind: 'Obligatoire', how: 'En 3 tranches', },
  { l: 'Frais généraux', kind: 'Obligatoire', how: 'Payés à l’inscription', },
  { l: 'Cantine', kind: 'Facultatif', how: '45 000 FCFA par an', },
  { l: 'Transport scolaire', kind: 'Facultatif', how: '60 000 FCFA par an', },
];

const STUDENTS = [
  { id: 's1', n: 'Sènami Houénou', mat: 'CEG-26-0118', c: '3ème A', p: 'Mawuli Houénou', tel: '+229 01 96 10 45 22', paid: 154000, late: 0 },
  { id: 's2', n: 'Kossi Houénou', mat: 'CEG-26-0072', c: '6ème A', p: 'Mawuli Houénou', tel: '+229 01 96 10 45 22', paid: 60000, late: 86000, days: 55, lateLine: 'Tranche 1' },
  { id: 's3', n: 'Adjovi Agbodjan', mat: 'CEG-26-0051', c: 'Tle D', p: 'Codjo Agbodjan', tel: '+229 01 97 42 18 06', paid: 285000, late: 0 },
  { id: 's4', n: 'Codjo Hountondji', mat: 'CEG-26-0127', c: 'Tle D', p: 'Émilie Hountondji', tel: '+229 01 91 08 33 14', paid: 109000, late: 41000, days: 55, lateLine: 'Tranche 1' },
  { id: 's5', n: 'Koffi Dossou', mat: 'CEG-26-0133', c: '3ème A', p: 'Séraphine Dossou', tel: '+229 01 97 63 29 41', paid: 35000, late: 119000, days: 80, lateLine: 'Frais généraux, Tranche 1' },
  { id: 's6', n: 'Grâce Aïssi', mat: 'CEG-26-0109', c: '5ème A', p: 'Marcellin Aïssi', tel: '+229 01 66 21 47 90', paid: 146000, late: 0 },
  { id: 's7', n: 'Fifamè Zinsou', mat: 'CEG-26-0061', c: '4ème A', p: 'Rodrigue Zinsou', tel: '+229 01 95 72 10 38', paid: 154000, late: 0 },
  { id: 's8', n: 'Mahougnon Ahouandjinou', mat: 'CEG-26-0094', c: '2nde C', p: 'Bernadette Ahouandjinou', tel: '+229 01 94 55 02 17', paid: 60000, late: 90000, days: 55, lateLine: 'Tranche 1' },
  { id: 's9', n: 'Ifèdé Kpadonou', mat: 'CEG-26-0102', c: '6ème A', p: 'Gilles Kpadonou', tel: '+229 01 67 30 88 12', paid: 275000, late: 0 },
  { id: 's10', n: 'Rachidi Bello', mat: 'CEG-26-0058', c: 'Tle D', p: 'Aminatou Bello', tel: '+229 01 96 48 71 05', paid: 217500, late: 0 },
  { id: 's11', n: 'Ornella Tossou', mat: 'CEG-26-0087', c: '4ème A', p: 'Fernand Tossou', tel: '+229 01 61 09 54 23', paid: 154000, late: 0 },
  { id: 's12', n: 'Eméric Gnonlonfoun', mat: 'CEG-26-0036', c: '5ème A', p: 'Prisca Gnonlonfoun', tel: '+229 01 90 26 13 77', paid: 146000, late: 0 },
  { id: 's13', n: 'Yao Dossa', mat: 'CEG-26-0070', c: '4ème A', p: 'Hortense Dossa', tel: '+229 01 62 84 31 59', paid: 60000, late: 94000, days: 55, lateLine: 'Tranche 1' },
  { id: 's14', n: 'Chimène Agossou', mat: 'CEG-26-0044', c: '5ème A', p: 'Luc Agossou', tel: '+229 01 69 17 40 66', paid: 60000, late: 86000, days: 55, lateLine: 'Tranche 1' },
  { id: 's15', n: 'Bienvenu Akpovi', mat: 'CEG-26-0141', c: 'Tle D', p: 'Clarisse Akpovi', tel: '+229 01 98 03 56 72', paid: 0, late: 150000, days: 80, lateLine: 'Inscription, frais généraux, Tranche 1' },
];
const lvlOf = c => CLASSES.find(x => x.c === c).lvl;
const totalOf = s => { const b = BAREME[lvlOf(s.c)]; return b.insc + b.scol + b.gen; };
const slug = x => x.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/ /g, '.');
STUDENTS.forEach(s => { s.mail = slug(s.p) + '@gmail.com'; s.total = totalOf(s); s.rest = s.total - s.paid; s.status = s.paid >= s.total ? 'solde' : s.late > 0 ? 'retard' : 'ajour'; });
const stuBadge = s => s.status === 'solde' ? '<span class="badge b-ok">Soldé</span>' : s.status === 'retard' ? '<span class="badge b-danger">En retard</span>' : '<span class="badge b-info">À jour</span>';

const TX = [
  { ref: 'MP-261124-8194', d: '24/11/2026', h: '10:42', s: 's6', op: 'mtn', amt: 64500, st: 'pending', line: 'Tranche 2 (anticipée)', payer: '+229 01 66 •• •• 90', opId: 'MV2611241042A8F3' },
  { ref: 'MP-261124-7716', d: '24/11/2026', h: '10:15', s: 's2', op: 'mtn', amt: 40000, st: 'failed', line: 'Tranche 1', payer: '+229 01 96 •• •• 22', opId: 'MP261124.1015.C47812', reason: 'Solde insuffisant sur le compte MoMo du payeur.' },
  { ref: 'MP-261124-5530', d: '24/11/2026', h: '09:58', s: 's10', op: 'mtn', amt: 67500, st: 'ok', line: 'Tranche 2 (anticipée)', payer: '+229 01 96 •• •• 05', opId: 'MP261124.0958.B90217' },
  { ref: 'REC-2026-1187', d: '24/11/2026', h: '09:12', s: 's11', op: 'cash', amt: 25000, st: 'ok', line: 'Tranche 1 (solde)', payer: 'Guichet · Sophie Adéoti', opId: '—' },
  { ref: 'MP-261123-4471', d: '23/11/2026', h: '18:47', s: 's4', op: 'mtn', amt: 49000, st: 'ok', line: 'Tranche 1 (partiel)', payer: '+229 01 91 •• •• 14', opId: 'MV2611231847F112' },
  { ref: 'MP-261123-3902', d: '23/11/2026', h: '16:20', s: 's8', op: 'mtn', amt: 30000, st: 'refused', line: 'Tranche 1', payer: '+229 01 94 •• •• 17', opId: 'MP261123.1620.A11906', reason: 'Le payeur a refusé la demande sur son téléphone.' },
  { ref: 'MP-261122-2285', d: '22/11/2026', h: '11:03', s: 's7', op: 'mtn', amt: 94000, st: 'ok', line: 'Tranche 1', payer: '+229 01 95 •• •• 38', opId: 'MP261122.1103.D33870' },
  { ref: 'REC-2026-1179', d: '21/11/2026', h: '08:35', s: 's12', op: 'cash', amt: 86000, st: 'ok', line: 'Tranche 1', payer: 'Guichet · Sophie Adéoti', opId: '—' },
  { ref: 'MP-261120-1904', d: '20/11/2026', h: '19:12', s: 's3', op: 'mtn', amt: 67500, st: 'ok', line: 'Tranche 3 (anticipée)', payer: '+229 01 97 •• •• 06', opId: 'MV2611201912C640' },
  { ref: 'MP-261118-1022', d: '18/11/2026', h: '07:51', s: 's1', op: 'mtn', amt: 20000, st: 'ok', line: 'Doublon — voir RMB-0042', payer: '+229 01 96 •• •• 22', opId: 'MP261118.0751.E05531' },
];
const OP = { mtn: 'MoMo', cash: 'Espèces' };
const opChip = k => `<span class="op op-${k}"><i></i>${OP[k]}</span>`;
const TXST = { ok: ['Confirmé', 'b-ok'], pending: ['En attente', 'b-warn'], failed: ['Échoué', 'b-danger'], refused: ['Échoué', 'b-danger'] };
const txBadge = t => `<span class="badge ${TXST[t.st][1]}">${t.op === 'cash' && t.st === 'ok' ? 'Encaissé' : TXST[t.st][0]}</span>`;
const stu = id => STUDENTS.find(s => s.id === id);

const REFUNDS = [
  { ref: 'RMB-0042', d: '21/11/2026', s: 's1', amt: 20000, why: 'Paiement en double', detail: 'Le parent a payé deux fois la même échéance le 18/11 (MP-261118-1022).', by: 'Armand Gbaguidi', st: 'pending' },
  { ref: 'RMB-0041', d: '18/11/2026', s: 's3', amt: 67500, why: 'Trop-perçu', detail: 'Scolarité soldée ; la Tranche 3 a été réglée deux fois.', by: 'Armand Gbaguidi', st: 'approved', decided: 'Approuvé par Denise Ahouansou le 19/11/2026' },
  { ref: 'RMB-0039', d: '12/11/2026', s: 's6', amt: 35000, why: 'Erreur d’imputation', detail: 'Montant versé pour un autre enfant non inscrit.', by: 'Armand Gbaguidi', st: 'done', decided: 'Traité le 14/11/2026' },
  { ref: 'RMB-0037', d: '05/11/2026', s: 's5', amt: 25000, why: 'Désistement partiel', detail: 'Désistement annoncé après la rentrée.', by: 'Armand Gbaguidi', st: 'rejected', decided: 'Refusé : l’élève a suivi les cours de septembre.' },
];
const RST = { pending: ['À valider', 'b-warn'], approved: ['Approuvé', 'b-info'], done: ['Traité', 'b-ok'], rejected: ['Refusé', 'b-neutral'] };

const USERS = [
  { n: 'Denise Ahouansou', e: 'direction@lesflamboyants.bj', r: 'Direction', last: 'Aujourd’hui, 08:02' },
  { n: 'Armand Gbaguidi', e: 'compta@lesflamboyants.bj', r: 'Comptabilité', last: 'Aujourd’hui, 07:46' },
  { n: 'Sophie Adéoti', e: 'secretariat@lesflamboyants.bj', r: 'Secrétariat', last: 'Aujourd’hui, 07:31' },
  { n: 'Gérard Hounkpè', e: 'censeur@lesflamboyants.bj', r: 'Direction', last: 'Hier, 16:10' },
];

// In-app notifications (US-42)
const NOTIFS = [
  { id: 'n1', roles: ['direction'], i: 'refund', tone: 'it-warn', t: 'Remboursement RMB-0042 à valider', s: 'Demandé par Armand Gbaguidi · 20 000 FCFA', read: false },
  { id: 'n3', roles: ['compta'], i: 'clock', tone: 'it-neutral', t: 'RMB-0042 en attente de validation', s: '21/11 · transmis à l’administratrice', read: false },
];
const PNOTIFS = [
  { id: 'p1', i: 'xCircle', tone: 'it-danger', t: 'Paiement échoué pour Kossi', s: 'Aujourd’hui, 10:15 · aucun montant débité', read: false },
  { id: 'p2', i: 'checkCircle', tone: 'it-ok', t: 'Paiement réussi pour Sènami · 94 000 FCFA', s: '28/09 · reçu REC-2026-0612', read: true },
];
// Notification log (US-39)
const NLOG = [
  { to: 'mawuli.houenou@gmail.com', ch: 'E-mail', d: '24/11/2026 10:16', what: 'Paiement échoué · Kossi', ok: true },
  { to: 'Mawuli Houénou', ch: 'In-app', d: '24/11/2026 10:16', what: 'Paiement échoué · Kossi', ok: true },
  { to: 'aminatou.bello@gmail.com', ch: 'E-mail', d: '24/11/2026 09:59', what: 'Paiement réussi · reçu MP-261124-5530', ok: true },
  { to: 'marcellin.aissi@gmail.com', ch: 'E-mail', d: '14/11/2026 16:02', what: 'Remboursement traité · RMB-0039', ok: true },
  { to: 'seraphine.dossou@gmail.com', ch: 'E-mail', d: '28/09/2026 09:00', what: 'Rappel J‑2 · Tranche 1', ok: false, err: 'Adresse refusée par le serveur' },
  { to: 'clarisse.akpovi@gmail.com', ch: 'E-mail', d: '28/09/2026 09:00', what: 'Rappel J‑2 · Tranche 1', ok: true },
  { to: 'clarisse.akpovi@gmail.com', ch: 'E-mail', d: '23/09/2026 09:00', what: 'Rappel J‑7 · Tranche 1', ok: true },
];
