/* ===================== État ===================== */
const S = {
  role: 'admin', page: 'dashboard',
  el: { q: '', pg: 1 }, tx: { q: '', cls: '', st: '', m: '', per: '', pg: 1 }, imp: { q: '', cls: '', st: '', per: '', pg: 1 },
  rf: 'all', nl: { q: '', ch: '', res: '', day: '', pg: 1 }, db: { year: '1', cls: '', per: '' }, set: 'years',
};
const PER = 20; // pagination du contrat d'API
// Droits par rôle (US-04), conformes aux x-roles de docs/openapi.yaml
const can = {
  dashboard: ['admin', 'accountant'], eleves: ['admin', 'accountant', 'secretary'], encaissement: ['admin', 'accountant', 'secretary'],
  transactions: ['admin', 'accountant', 'secretary'], impayes: ['admin', 'accountant'], remboursements: ['admin', 'accountant'],
  notifications: ['admin', 'accountant'], parametres: ['admin'],
};
const allowed = (page, r = S.role) => can[page].includes(r);
const isOffice = () => S.role === 'admin' || S.role === 'secretary';
const NAV = [
  { id: 'dashboard', l: 'Tableau de bord', i: 'dashboard' },
  { sec: 'Scolarité' }, { id: 'eleves', l: 'Élèves', i: 'users' },
  { sec: 'Finances' }, { id: 'encaissement', l: 'Encaissement', i: 'cash' }, { id: 'transactions', l: 'Paiements', i: 'swap' }, { id: 'impayes', l: 'Impayés', i: 'alert' },
  { id: 'remboursements', l: 'Remboursements', i: 'refund' }, { id: 'notifications', l: 'Notifications envoyées', i: 'send' },
  { sec: 'Configuration' }, { id: 'parametres', l: 'Paramètres', i: 'settings' },
];
const TITLES = Object.fromEntries(NAV.filter(n => n.id).map(n => [n.id, n.l]));
const curYear = () => YEARS.find(y => y.cur);

function sidebar() {
  const u = ROLES[S.role]; let sec = null;
  let html = `<div class="side-school"><span class="logo">LF</span><div><b>${SCHOOL.short}</b><small>${u.title}</small></div></div>`;
  for (const n of NAV) {
    if (n.sec) { sec = n.sec; continue; }
    if (!allowed(n.id)) continue;
    if (sec) { html += `<div class="side-sec">${sec}</div>`; sec = null; }
    html += `<a class="nav" href="#${n.id}" ${S.page === n.id ? 'aria-current="page"' : ''}>${ic(n.i)}<span>${n.l}</span></a>`;
  }
  return `<aside class="side" id="side">${html}<div class="side-user"><span class="av">${initials(u.name)}</span><div class="cell-2"><span>${u.name}</span><small>${u.title}</small></div><button class="btn btn-icon btn-sm" data-act="logout" aria-label="Se déconnecter">${ic('logout', 16)}</button></div></aside>`;
}
function topbar() {
  const n = unread(S.role);
  return `<header class="top"><button class="btn btn-icon menu-btn" data-act="menu" aria-label="Ouvrir le menu">${ic('menu')}</button><div class="crumb">${SCHOOL.short}${ic('chevR', 14)}<b>${TITLES[S.page]}</b></div>
    <button class="btn btn-icon bell" style="margin-left:auto" aria-label="Notifications, ${n} non lues" data-act="notifs">${ic('bell')}${n ? `<span class="bell-n">${n}</span>` : ''}</button></header>`;
}
const shell = body => `<div class="app">${sidebar()}<div class="main">${topbar()}<div class="content">${body}</div></div></div>`;
const pageHead = (t, sub, acts = '') => `<div class="ph"><div class="t"><h1 class="t-title1">${t}</h1><p class="muted">${sub}</p></div><div class="acts">${acts}</div></div>`;
const seg = (name, cur, items) => `<div class="seg" role="group">${items.map(([v, l, c]) => `<button type="button" data-seg="${name}" data-v="${v}" aria-pressed="${cur === v}">${l}${c != null ? `<span class="count">${c}</span>` : ''}</button>`).join('')}</div>`;
const opts = (list, cur) => list.map(([v, l]) => `<option value="${v}" ${String(cur) === String(v) ? 'selected' : ''}>${l}</option>`).join('');
// data-f="groupe.clé" : filtre lié à l'état
const filt = (id, label, list, cur) => `<select class="select" id="f-${id.replace('.', '-')}" data-f="${id}" aria-label="${label}">${opts(list, cur)}</select>`;
const search = (id, ph, val) => `<label class="search">${ic('search', 16)}<input class="input" id="f-${id.replace('.', '-')}" data-f="${id}" placeholder="${ph}" value="${esc(val)}" aria-label="${ph}"></label>`;
const clsList = () => [['', 'Toutes les classes'], ...CLASSES.filter(c => c.year === curYear().id).map(c => [c.name, c.name])];
const empty = (n, t) => `<tr><td colspan="${n}" style="padding:48px;text-align:center" class="muted">${t}</td></tr>`;
function table(heads, rows, none) { return `<div class="tbl-wrap"><table class="tbl"><thead><tr>${heads.map(h => `<th ${h[0] === '>' ? 'class="r"' : ''}>${h.replace(/^>/, '')}</th>`).join('')}</tr></thead><tbody>${rows.length ? rows.join('') : empty(heads.length, none)}</tbody></table></div>`; }
function paged(list, grp) {
  const last = Math.max(1, Math.ceil(list.length / PER)), pg = Math.min(S[grp].pg, last); S[grp].pg = pg;
  return { rows: list.slice((pg - 1) * PER, pg * PER), foot: `<div class="tbl-foot"><span>${list.length} résultat${list.length > 1 ? 's' : ''} · page ${pg} sur ${last}</span><div style="display:flex;gap:6px"><button class="btn btn-secondary btn-sm" data-act="page" data-grp="${grp}" data-d="-1" ${pg < 2 ? 'disabled' : ''}>Précédent</button><button class="btn btn-secondary btn-sm" data-act="page" data-grp="${grp}" data-d="1" ${pg >= last ? 'disabled' : ''}>Suivant</button></div></div>` };
}
const monthName = k => new Date(k + '-15').toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }).replace(/^./, c => c.toUpperCase());
const months = () => [...new Set(PAY.map(p => p.at.slice(0, 7)))].sort();
const xls = (what, n) => `<button class="btn btn-secondary" data-act="toast" data-msg="${what}-${TODAY}.xlsx : ${n} lignes, filtres actifs appliqués, montants en nombres">${ic('download', 16)}Exporter (.xlsx)</button>`;

/* ===================== Tableau de bord (US-34, US-40) ===================== */
function barChart(data) {
  const W = 640, H = 230, L = 46, R = 8, T = 22, B = 28, top = Math.max(1, ...data.map(d => d.v)), step = [1e5, 2e5, 5e5, 1e6, 2e6, 5e6, 1e7].find(s => top / s <= 5) || 2e7, max = Math.ceil(top / step) * step;
  const bw = (W - L - R) / data.length, y = v => T + (H - T - B) * (1 - v / max), lab = v => `${(v / 1e6).toLocaleString('fr-FR', { maximumFractionDigits: 2 })} M`;
  let g = ''; for (let v = 0; v <= max; v += step) g += `<line x1="${L}" x2="${W - R}" y1="${y(v)}" y2="${y(v)}" stroke="var(--chart-grid)"/><text x="${L - 8}" y="${y(v) + 4}" text-anchor="end">${lab(v)}</text>`;
  data.forEach((d, i) => { const w = Math.min(64, bw * .5), x = L + i * bw + (bw - w) / 2; g += `<rect x="${x}" y="${y(d.v)}" width="${w}" height="${y(0) - y(d.v)}" rx="4" fill="var(--chart-1)" opacity="${d.on ? 1 : .3}"/><text x="${x + w / 2}" y="${y(d.v) - 6}" text-anchor="middle" style="fill:var(--text);font-weight:500">${lab(d.v)}</text><text x="${x + w / 2}" y="${H - 8}" text-anchor="middle">${d.l}</text>`; });
  return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Recettes par mois">${g}</svg>`;
}
// StatsService (US-34)
function stats({ year, cls, per }) {
  const st = Number(year) === curYear().id ? STUDENTS.filter(s => !cls || s.c === cls) : [], ids = new Set(st.map(s => s.id));
  const t = st.reduce((a, s) => { const x = totals(s); a.due += x.due; a.paid += x.paid; a.late += x.late; a.n += x.late > 0 ? 1 : 0; return a; }, { due: 0, paid: 0, late: 0, n: 0 });
  const all = PAY.filter(p => ids.has(p.sid) && net(p) > 0), inP = all.filter(p => !per || p.at.startsWith(per)), sum = a => a.reduce((x, p) => x + net(p), 0);
  const mode = ['momo', 'cash'].map(m => ({ k: m, l: OP[m], v: sum(inP.filter(p => p.m === m)) }));
  const type = FEE_TYPES.map(ft => ({ l: ft.name, v: inP.reduce((a, p) => a + p.alloc.filter(o => o.x.type === ft.id).reduce((b, o) => b + o.a, 0), 0) }));
  return { ...t, n0: st.length, rec: sum(inP), mode, type, byMonth: months().map(k => ({ k, l: monthName(k).split(' ')[0], v: sum(all.filter(p => p.at.startsWith(k))), on: !per || per === k })) };
}
function vDashboard() {
  const d = stats(S.db), tot = d.rec || 1, col = { momo: 'var(--chart-1)', cash: 'var(--chart-2)' }, scope = S.db.cls || 'Toutes les classes', when = S.db.per ? monthName(S.db.per) : 'Année entière';
  const body = d.n0 ? `<div class="g-kpi">
      <div class="card kpi"><span class="t-sub muted">Taux de recouvrement</span><span class="v">${P(pct(d.paid, d.due))}</span><span class="t-foot muted">${F(d.paid)} sur ${F(d.due)} · ${scope}</span></div>
      <div class="card kpi"><span class="t-sub muted">Recettes</span><span class="v">${f(d.rec)}<small>FCFA</small></span><span class="t-foot muted">${when} · ${scope}</span></div>
      <div class="card kpi"><span class="t-sub muted">Impayés</span><span class="v" style="color:var(--danger)">${f(d.late)}<small>FCFA</small></span><span class="t-foot muted">${d.n} élève${d.n > 1 ? 's' : ''} en retard · ${scope}</span></div></div>
    <section class="card"><div class="card-h"><h2 class="t-headline">Recettes par période</h2><span class="t-sub muted">${scope}</span></div><div class="card-b chart tbl-wrap">${barChart(d.byMonth)}</div></section>
    <div class="g-2"><section class="card"><div class="card-h"><h2 class="t-headline">Répartition par mode</h2><span class="t-sub muted">${when}</span></div><div class="card-b" style="display:flex;flex-direction:column;gap:16px"><div class="bar" style="height:12px">${d.mode.map(c => `<i style="width:${c.v / tot * 100}%;background:${col[c.k]}"></i>`).join('')}</div><div class="rows">${d.mode.map(c => `<div><span class="legend"><span><i style="background:${col[c.k]}"></i>${c.l}</span></span><span class="v">${F(c.v)} <span class="muted" style="font-weight:400">· ${P(pct(c.v, tot))}</span></span></div>`).join('')}</div></div></section>
      <section class="card"><div class="card-h"><h2 class="t-headline">Répartition par type de frais</h2><span class="t-sub muted">${when}</span></div><div class="card-b">${d.type.map(t => `<div class="hbar" style="grid-template-columns:104px minmax(0,1fr) 104px"><span>${t.l}</span><span class="bar"><i style="width:${t.v / tot * 100}%"></i></span><b>${F(t.v)}</b></div>`).join('')}</div></section></div>`
    : `<section class="card"><p class="muted" style="padding:48px;text-align:center">Aucune inscription pour ${YEARS.find(y => y.id === Number(S.db.year)).name}.</p></section>`;
  return shell(`${pageHead('Tableau de bord', SCHOOL.today, xls('statistiques', d.byMonth.length + 2 + FEE_TYPES.length))}
    <div class="card"><div class="toolbar" style="border:0">${filt('db.year', 'Année', YEARS.map(y => [y.id, y.name]), S.db.year)}${filt('db.cls', 'Classe', clsList(), S.db.cls)}${filt('db.per', 'Période', [['', 'Année entière'], ...months().map(k => [k, monthName(k)])], S.db.per)}</div></div>${body}`);
}

/* ===================== Relevé des frais (US-15, US-21) ===================== */
function FeeStatementTable(s) {
  const t = totals(s);
  return `<div class="tbl-wrap" style="border:1px solid var(--line);border-radius:var(--r-md)"><table class="tbl fst"><thead><tr><th>Frais</th><th class="r">Dû</th><th class="r">Payé</th><th class="r">Reste</th><th>Statut</th></tr></thead><tbody>
    ${s.lines.map(x => `<tr><td><div class="cell-2"><span>${x.l}</span><small>${x.date ? 'avant le ' + D(x.date) : 'à l’inscription'}</small></div></td><td class="r amt">${F(x.due)}</td><td class="r amt">${F(x.paid)}</td><td class="r amt">${F(x.due - x.paid)}</td><td>${badge(LST[lineSt(x)])}</td></tr>`).join('')}
    <tr style="background:var(--canvas)"><td style="font-weight:600">Solde total</td><td class="r amt">${F(t.due)}</td><td class="r amt">${F(t.paid)}</td><td class="r amt" style="font-weight:600">${F(t.rest)}</td><td></td></tr></tbody></table></div>`;
}

/* ===================== Élèves (US-13, US-20) ===================== */
function vEleves() {
  const q = S.el.q.toLowerCase(), list = STUDENTS.filter(s => !q || `${s.nom} ${s.pre} ${s.nom} ${s.mat}`.toLowerCase().includes(q)), p = paged(list, 'el');
  return shell(`${pageHead('Élèves', `${STUDENTS.length} élèves inscrits en ${curYear().name}`, isOffice() ? `<button class="btn btn-primary" data-act="enroll">${ic('plus', 16)}Inscrire un élève</button>` : '')}
    <section class="card"><div class="toolbar">${search('el.q', 'Nom ou matricule', S.el.q)}</div>
    ${table(['Élève', 'Classe', 'Parent payeur', '>Dû', '>Payé', '>Reste', 'Statut'], p.rows.map(s => { const t = totals(s); return `<tr class="click" data-act="student" data-id="${s.id}" tabindex="0"><td><div class="who"><span class="av">${initials(s.n)}</span><div class="cell-2"><span style="font-weight:500">${s.n}</span><small class="mono">${s.mat}</small></div></div></td><td>${s.c}</td><td>${payer(s).n}</td><td class="r amt">${F(t.due)}</td><td class="r amt">${F(t.paid)}</td><td class="r amt">${F(t.rest)}</td><td>${stuBadge(s)}</td></tr>`; }), 'Aucun élève ne correspond à cette recherche.')}${p.foot}</section>`);
}
function vStudent(id) {
  const s = stu(id), t = totals(s);
  return `<div class="scrim" data-close><aside class="drawer" style="width:min(680px,100%)" role="dialog" aria-modal="true" aria-labelledby="dr-t">
    <div class="ov-h"><div class="who"><span class="av lg">${initials(s.n)}</span><div class="cell-2"><h2 id="dr-t" class="t-title3">${s.n}</h2><small>${s.c} · <span class="mono">${s.mat}</span></small></div></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b">${t.late ? `<div class="notice n-danger">${ic('alert', 16)}<div><b>${F(t.late)} en retard</b><div>${lateLines(s).map(x => x.l).join(', ')}</div></div></div>` : ''}
      <div class="group"><h3 class="h-sm">Identité</h3><div class="rows"><div><span class="k">Date de naissance</span><span class="v">${D(s.nais)}</span></div><div><span class="k">Sexe</span><span class="v">${s.sexe === 'F' ? 'Féminin' : 'Masculin'}</span></div></div></div>
      <div class="group"><h3 class="h-sm">Parents</h3><div class="rows">${s.par.map(g => `<div><div class="cell-2"><span>${esc(g.n)} <span class="muted">· ${g.lien}</span></span><small>+229 ${esc(g.tel)} · ${esc(g.mail)}</small></div>${g.payer ? badge(['Payeur', 'b-info']) : ''}</div>`).join('')}</div></div>
      <div class="group"><h3 class="h-sm">Relevé des frais ${curYear().name}</h3>${FeeStatementTable(s)}</div></div>
    <div class="ov-f">${isOffice() ? `<button class="btn btn-secondary" data-act="edit" data-id="${id}">Modifier</button>` : ''}${t.rest ? `<button class="btn btn-primary" data-act="goCash" data-id="${id}">${ic('cash', 16)}Encaisser des espèces</button>` : ''}</div></aside></div>`;
}
const VMAIL = /^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i, digits = x => String(x).replace(/\D/g, '');
const fld = (id, label, val, err, type = 'text', extra = '') => `<div class="field"><label for="${id}">${label}</label><input class="input ${err ? 'is-error' : ''}" id="${id}" type="${type}" data-w="${id}" value="${esc(val == null ? '' : val)}" ${extra} ${err ? 'aria-invalid="true"' : ''}>${err ? `<span class="err">${ic('alert', 14)}${err}</span>` : ''}</div>`;
const fsel = (id, label, list, val, err) => `<div class="field"><label for="${id}">${label}</label><select class="select" id="${id}" data-w="${id}">${opts(list, val)}</select>${err ? `<span class="err">${ic('alert', 14)}${err}</span>` : ''}</div>`;

/* ===================== Inscription en 3 étapes (US-14, US-16, US-20) et modification (US-13) ===================== */
let W = null; // brouillon en cours
const newParent = payerFlag => ({ n: '', lien: 'Père', tel: '', mail: '', payer: payerFlag });
function startEnroll() { W = { step: 1, err: {}, nom: '', pre: '', nais: '', sexe: 'F', c: CLASSES[0].name, par: [newParent(true)], opts: [] }; layer(vEnroll()); }
function startEdit(id) { const s = stu(id); W = { edit: id, step: 1, err: {}, nom: s.nom, pre: s.pre, nais: s.nais, sexe: s.sexe, par: s.par.map(g => ({ ...g })) }; layer(vEnroll()); }
const stepId = () => `<div class="grid2">${fld('w-nom', 'Nom', W.nom, W.err.nom)}${fld('w-pre', 'Prénoms', W.pre, W.err.pre)}</div><div class="grid2">${fld('w-nais', 'Date de naissance', W.nais, W.err.nais, 'date')}<div class="field"><span class="label">Sexe</span>${seg('sexe', W.sexe, [['F', 'Féminin'], ['M', 'Masculin']])}</div></div>`;
const stepPar = () => `${W.par.map((g, i) => `<div class="group"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><button type="button" class="choice" style="width:auto;padding:6px 12px" role="radio" aria-checked="${g.payer}" data-act="payer" data-i="${i}"><span class="rd"></span>Parent payeur</button>${W.par.length > 1 ? `<button type="button" class="btn btn-plain btn-sm" data-act="delPar" data-i="${i}">Retirer</button>` : ''}</div>
  <div class="grid2">${fld(`w-par-${i}-n`, 'Nom complet', g.n, W.err[`n${i}`])}${fsel(`w-par-${i}-lien`, 'Lien', ['Père', 'Mère', 'Tuteur', 'Autre'].map(x => [x, x]), g.lien)}</div><div class="grid2">${fld(`w-par-${i}-tel`, 'Téléphone MoMo (+229)', g.tel, W.err[`tel${i}`], 'tel')}${fld(`w-par-${i}-mail`, 'E-mail', g.mail, W.err[`mail${i}`], 'email')}</div></div>`).join('')}<button type="button" class="btn btn-plain" style="align-self:flex-start" data-act="addPar">${ic('plus', 16)}Ajouter un parent</button>`;
function stepFees() {
  const level = levelOf(W.c), lines = feeLines(level, W.opts), optional = FEE_TYPES.filter(t => t.kind === 'general' && !t.mand && bareme(level, t.id)), P0 = W.par.find(g => g.payer);
  return `<div class="field"><label for="w-c">Classe</label><select class="select" id="w-c" data-w="w-c">${CLASSES.filter(c => c.year === curYear().id).map(c => { const left = c.cap - inClass(c.name); return `<option value="${c.name}" ${c.name === W.c ? 'selected' : ''} ${left < 1 ? 'disabled' : ''}>${c.name} · ${left} place${left > 1 ? 's' : ''}</option>`; }).join('')}</select></div>
    <div class="group"><h3 class="h-sm">Frais facultatifs · ${level}</h3>${optional.map(t => `<button type="button" class="choice" role="checkbox" aria-checked="${W.opts.includes(t.id)}" data-act="opt" data-id="${t.id}"><span class="chk" aria-checked="${W.opts.includes(t.id)}">${W.opts.includes(t.id) ? ic('check', 12, 3) : ''}</span><span class="grow">${t.name}</span><span class="amt num">${F(bareme(level, t.id))}</span></button>`).join('') || '<p class="hint">Aucun frais facultatif pour ce niveau.</p>'}</div>
    <div class="group"><h3 class="h-sm">Récapitulatif avant confirmation</h3><div class="rows"><div><span class="k">Élève</span><span class="v">${esc(W.pre)} ${esc(W.nom)} · ${D(W.nais)}</span></div><div><span class="k">Classe</span><span class="v">${W.c}</span></div><div><span class="k">Parent payeur</span><span class="v">${esc(P0.n)}</span></div>${lines.map(x => `<div><span class="k">${x.l}${x.date ? ` · avant le ${D(x.date)}` : ''}</span><span class="v">${F(x.due)}</span></div>`).join('')}<div style="background:var(--canvas)"><b>Total dû</b><span class="v">${F(lines.reduce((a, x) => a + x.due, 0))}</span></div></div></div>`;
}
function vEnroll() {
  if (W.done) { const s = stu(W.done); return `<div class="scrim mid" data-close><div class="modal" role="dialog" aria-modal="true" aria-labelledby="en-t"><div class="ov-h"><div><h2 id="en-t" class="t-title3">Inscription confirmée</h2><p class="t-sub muted">${s.n} · ${s.c} · <span class="mono">${s.mat}</span></p></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div><div class="ov-b">${FeeStatementTable(s)}</div><div class="ov-f"><button class="btn btn-primary" data-close>Terminé</button></div></div></div>`; }
  const names = ['Identité', 'Parents', 'Frais'], n = W.edit ? 2 : 3;
  return `<div class="scrim mid" data-close><div class="modal" role="dialog" aria-modal="true" aria-labelledby="en-t"><div class="ov-h"><div style="display:flex;flex-direction:column;gap:14px;flex:1;min-width:0"><h2 id="en-t" class="t-title3">${W.edit ? 'Modifier l’élève' : 'Inscrire un élève'}</h2><div class="steps">${names.slice(0, n).map((l, i) => `${i ? '<span class="step-line"></span>' : ''}<span class="step ${W.step === i + 1 ? 'on' : W.step > i + 1 ? 'done' : ''}"><i>${W.step > i + 1 ? ic('check', 12, 2.5) : i + 1}</i>${l}</span>`).join('')}</div></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b">${[stepId, stepPar, stepFees][W.step - 1]()}</div><div class="ov-f">${W.step > 1 ? `<button class="btn btn-secondary sp" data-act="wBack">Retour</button>` : ''}<button class="btn btn-primary" data-act="wNext">${W.step < n ? 'Continuer' : W.edit ? 'Enregistrer' : 'Confirmer l’inscription'}</button></div></div></div>`;
}
function wNext() {
  const e = W.err = {};
  if (W.step === 1) { if (!W.nom.trim()) e.nom = 'Le nom est obligatoire.'; if (!W.pre.trim()) e.pre = 'Le prénom est obligatoire.'; if (!W.nais || W.nais >= TODAY) e.nais = 'Date de naissance invalide.'; }
  if (W.step === 2) W.par.forEach((g, i) => { if (!g.n.trim()) e[`n${i}`] = 'Le nom est obligatoire.'; if (digits(g.tel).length !== 10) e[`tel${i}`] = '10 chiffres attendus.'; if (!VMAIL.test(g.mail.trim())) e[`mail${i}`] = 'E-mail invalide.'; });
  if (!Object.keys(e).length) {
    if (W.edit && W.step === 2) { const s = stu(W.edit); Object.assign(s, { nom: W.nom.trim(), pre: W.pre.trim(), n: `${W.pre.trim()} ${W.nom.trim()}`, nais: W.nais, sexe: W.sexe, par: W.par }); closeLayer(); render(false); return toast('Élève modifié'); }
    if (W.step === 3) { const s = addStudent({ nom: W.nom.trim(), pre: W.pre.trim(), nais: W.nais, sexe: W.sexe, c: W.c, opts: W.opts, par: W.par }); settle(s); W.done = s.id; render(false); } else W.step++;
  }
  layer(vEnroll());
}

/* ===================== Encaissement espèces (US-25, US-32) ===================== */
const C = { sid: '', amt: '', err: '', done: null };
function receipt(p) {
  const s = stu(p.sid);
  return `<div class="m-card" style="box-shadow:inset 0 0 0 1px var(--line)"><div class="m-row"><span class="mark">LF</span><div><b style="font-weight:600">${SCHOOL.name}</b><p class="t-foot muted">Reçu n° <span class="mono">${p.rec}</span></p></div></div><div class="center" style="gap:2px"><p class="t-foot muted">Montant reçu</p><p class="m-big">${F(p.amt)}</p></div><div class="rows"><div><span class="k">Élève</span><span class="v">${s.n} · ${s.c}</span></div><div><span class="k">Mode</span><span class="v">${OP[p.m]}</span></div><div><span class="k">Date</span><span class="v">${DT(p.at)}</span></div>${(p.alloc || []).map(o => `<div><span class="k">${o.x.l}</span><span class="v">${F(o.a)}</span></div>`).join('')}</div></div>`;
}
function vEncaissement() {
  const s = C.sid && stu(C.sid), t = s && totals(s), v = Number(digits(C.amt));
  const form = C.done ? `<section class="card" style="max-width:560px"><div class="card-b" style="display:flex;flex-direction:column;gap:16px;padding-top:20px"><div class="notice n-ok">${ic('checkCircle', 16)}<div class="tx">Paiement enregistré.</div></div>${receipt(C.done)}<div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap"><button class="btn btn-secondary" data-act="cashNew">Nouvel encaissement</button><button class="btn btn-primary" data-act="toast" data-msg="Reçu ${C.done.rec} (PDF) envoyé à l’impression">${ic('receipt', 16)}Imprimer le reçu</button></div></div></section>`
    : `<form class="card" data-submit="cash" novalidate style="max-width:560px"><div class="card-b" style="display:flex;flex-direction:column;gap:16px;padding-top:20px">
      <div class="field"><label for="c-sid">Élève</label><select class="select" id="c-sid" data-c="sid"><option value="">Choisir un élève</option>${opts([...STUDENTS].filter(x => totals(x).rest > 0).sort((a, b) => a.nom.localeCompare(b.nom)).map(x => [x.id, `${x.nom} ${x.pre} · ${x.mat} · ${x.c}`]), C.sid)}</select></div>
      ${s ? `<div class="field"><label for="c-amt">Montant reçu</label><div class="affix"><input id="c-amt" data-c="amt" inputmode="numeric" value="${esc(C.amt)}"><span>FCFA</span></div>${C.err ? `<span class="err">${ic('alert', 14)}${C.err}</span>` : `<span class="hint">Solde : ${F(t.rest)}</span>`}</div>
      ${v > 0 && v <= t.rest ? `<div class="group"><h3 class="h-sm">Répartition automatique</h3><div class="rows">${spread(s.lines, v).map(o => `<div><span class="k">${o.x.l}</span><span class="v">${F(o.a)}</span></div>`).join('')}</div></div>` : ''}` : ''}
      <button class="btn btn-primary" style="align-self:flex-end" ${s ? '' : 'disabled'}>Enregistrer le paiement</button></div></form>`;
  return shell(`${pageHead('Encaissement', 'Paiement en espèces au guichet')}${form}`);
}
function submitCash() {
  const s = stu(C.sid), v = Number(digits(C.amt)), rest = totals(s).rest;
  C.err = !v ? 'Saisissez le montant reçu.' : v > rest ? `Le montant dépasse le solde restant (${F(rest)}).` : '';
  if (!C.err) { const p = pay(s, v, TODAY + 'T11:20', 'cash', { rec: nextRec(), by: ROLES[S.role].name }); settle(s); C.done = p; tellPaid(p); }
  render(false);
}
// US-29 : e-mail et notification in-app au parent
function tellPaid(p) { const s = stu(p.sid); log(payer(s), `Paiement réussi · reçu ${p.rec}`, p.at); NLOG.sort((a, b) => b.at.localeCompare(a.at)); if (isMawuli(s)) notify('guardian', { t: 'Paiement réussi', s: `${s.pre} · ${F(p.amt)} · reçu ${p.rec}`, i: 'checkCircle', tone: 'it-ok' }); }

/* ===================== Paiements (US-35, US-36) ===================== */
function vTransactions() {
  const f0 = S.tx, q = f0.q.toLowerCase(), list = PAY.filter(p => { const s = stu(p.sid); return (!q || `${s.n} ${s.nom} ${s.pre}`.toLowerCase().includes(q)) && (!f0.cls || s.c === f0.cls) && (!f0.st || p.st === f0.st) && (!f0.m || p.m === f0.m) && (!f0.per || p.at.startsWith(f0.per)); }).sort((a, b) => b.at.localeCompare(a.at)), p = paged(list, 'tx');
  return shell(`${pageHead('Paiements', 'Paiements MoMo et espèces', allowed('impayes') ? xls('paiements', list.length) : '')}
    <section class="card"><div class="toolbar">${search('tx.q', 'Nom de l’élève', f0.q)}${filt('tx.cls', 'Classe', clsList(), f0.cls)}${filt('tx.st', 'Statut', [['', 'Tous les statuts'], ...Object.entries(PST).map(([k, v]) => [k, v[0]])], f0.st)}${filt('tx.m', 'Mode', [['', 'Tous les modes'], ...Object.entries(OP)], f0.m)}${filt('tx.per', 'Période', [['', 'Toute la période'], ...months().map(k => [k, monthName(k)])], f0.per)}</div>
    ${table(['Date', 'Élève', 'Mode', '>Montant', 'Statut', 'Reçu'], p.rows.map(x => { const s = stu(x.sid); return `<tr><td class="num">${DT(x.at)}</td><td><div class="cell-2"><span>${s.n}</span><small>${s.c}</small></div></td><td>${opChip(x.m)}</td><td class="r amt">${F(x.amt)}</td><td><div class="cell-2"><span>${badge(PST[x.st])}</span>${x.why ? `<small>${x.why}</small>` : ''}</div></td><td>${x.rec ? `<button class="btn btn-plain btn-sm" data-act="receipt" data-id="${x.id}">${x.rec}</button>` : '—'}</td></tr>`; }), 'Aucun paiement pour ces filtres.')}${p.foot}</section>`);
}
const vReceipt = id => { const p = PAY.find(x => x.id === Number(id)); return `<div class="scrim mid" data-close><div class="modal sm" role="dialog" aria-modal="true" aria-labelledby="rc-t"><div class="ov-h"><h2 id="rc-t" class="t-title3">Reçu ${p.rec}</h2><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div><div class="ov-b">${receipt(p)}</div><div class="ov-f"><button class="btn btn-primary" data-act="toast" data-msg="Reçu ${p.rec} (PDF) téléchargé">${ic('download', 16)}Télécharger le PDF</button></div></div></div>`; };

/* ===================== Impayés (US-24, US-35, US-36) ===================== */
function vImpayes() {
  const f0 = S.imp, q = f0.q.toLowerCase(), rows = STUDENTS.map(s => ({ s, l: lateLines(s).filter(x => (!f0.per || x.date.startsWith(f0.per)) && (!f0.st || (f0.st === 'partial') === (x.paid > 0))) })).filter(r => r.l.length && (!f0.cls || r.s.c === f0.cls) && (!q || `${r.s.n} ${r.s.nom} ${r.s.pre}`.toLowerCase().includes(q)));
  const sum = rows.reduce((a, r) => a + r.l.reduce((b, x) => b + x.due - x.paid, 0), 0), p = paged(rows, 'imp');
  return shell(`${pageHead('Impayés', `${rows.length} élève${rows.length > 1 ? 's' : ''} · ${F(sum)} en retard`, xls('impayes', rows.length))}
    <section class="card"><div class="toolbar">${search('imp.q', 'Nom de l’élève', f0.q)}${filt('imp.cls', 'Classe', clsList(), f0.cls)}${filt('imp.st', 'Statut', [['', 'Tous les retards'], ['none', 'Rien payé sur la ligne'], ['partial', 'Ligne payée en partie']], f0.st)}${filt('imp.per', 'Période', [['', 'Toutes les échéances'], ...[...new Set(STUDENTS.flatMap(s => s.lines.map(x => x.date)).filter(d => d && d < TODAY).map(d => d.slice(0, 7)))].map(k => [k, monthName(k)])], f0.per)}</div>
    ${table(['Élève', 'Parent payeur', 'Lignes en retard', '>Montant', 'Retard'], p.rows.map(({ s, l }) => `<tr class="click" data-act="student" data-id="${s.id}" tabindex="0"><td><div class="cell-2"><span style="font-weight:500">${s.n}</span><small>${s.c}</small></div></td><td><div class="cell-2"><span>${payer(s).n}</span><small>+229 ${payer(s).tel}</small></div></td><td style="white-space:normal">${l.map(x => x.l).join(', ')}</td><td class="r amt">${F(l.reduce((a, x) => a + x.due - x.paid, 0))}</td><td>${badge([`${days(l[0].date)} jours`, 'b-danger'])}</td></tr>`), 'Aucun impayé pour ces filtres.')}${p.foot}</section>`);
}

/* ===================== Remboursements (US-26, US-32) ===================== */
const R = { rej: false, txt: '', err: '', f: null };
const refundable = p => net(p) - REFUNDS.filter(x => x.p === p && (x.st === 'requested' || x.st === 'approved')).reduce((a, x) => a + x.amt, 0);
function vRefunds() {
  const rows = REFUNDS.filter(x => S.rf === 'all' || x.st === S.rf);
  return shell(`${pageHead('Remboursements', 'Demandé → approuvé ou refusé → traité', `<button class="btn btn-primary" data-act="newRefund">${ic('plus', 16)}Demander un remboursement</button>`)}
    <section class="card"><div class="toolbar">${seg('rf', S.rf, [['all', 'Tous'], ...Object.entries(RST).map(([k, v]) => [k, v[0], REFUNDS.filter(x => x.st === k).length])])}</div>
    ${table(['Date', 'Élève', 'Motif', 'Demandé par', '>Montant', 'Statut'], rows.map(x => { const s = stu(x.p.sid); return `<tr class="click" data-act="refund" data-id="${x.id}" tabindex="0"><td class="num">${D(x.at)}</td><td><div class="cell-2"><span>${s.n}</span><small>${payer(s).n}</small></div></td><td style="white-space:normal">${esc(x.why)}</td><td>${x.by}</td><td class="r amt">${F(x.amt)}</td><td>${badge(RST[x.st])}</td></tr>`; }), 'Aucun remboursement dans cette catégorie.')}</section>`);
}
function vRefund(id) {
  const x = REFUNDS.find(z => z.id === Number(id)), s = stu(x.p.sid), own = x.by === ROLES[S.role].name; let foot = '', info = '';
  if (x.st === 'requested' && S.role === 'admin' && own) info = `<div class="notice n-info">${ic('info', 16)}<div class="tx">Vous avez fait cette demande : une autre personne doit l’approuver ou la refuser.</div></div>`;
  else if (x.st === 'requested' && S.role === 'admin') foot = R.rej ? `<div style="width:100%;display:flex;flex-direction:column;gap:10px"><div class="field"><label for="r-txt">Motif du refus</label><textarea class="input ${R.err ? 'is-error' : ''}" id="r-txt" data-r="txt" rows="3" style="height:auto;padding:10px 12px">${esc(R.txt)}</textarea>${R.err ? `<span class="err">${ic('alert', 14)}${R.err}</span>` : ''}</div><div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn btn-secondary" data-act="rejOff" data-id="${id}">Annuler</button><button class="btn btn-danger" data-act="reject" data-id="${id}">Confirmer le refus</button></div></div>` : `<button class="btn btn-danger" data-act="rejOn" data-id="${id}">Refuser</button><button class="btn btn-primary" data-act="approve" data-id="${id}">Approuver</button>`;
  else if (x.st === 'requested') info = `<div class="notice n-info">${ic('clock', 16)}<div class="tx">En attente de la décision d’un administrateur.</div></div>`;
  else if (x.st === 'approved') foot = `<button class="btn btn-primary" data-act="process" data-id="${id}">Marquer comme traité</button>`;
  return `<div class="scrim" data-close><aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="rf-t"><div class="ov-h"><h2 id="rf-t" class="t-title3">Remboursement</h2><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b"><div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap"><span class="t-title1 num">${F(x.amt)}</span>${badge(RST[x.st])}</div>${info}<div class="rows"><div><span class="k">Élève</span><span class="v">${s.n} · ${s.c}</span></div><div><span class="k">Paiement</span><span class="v">${F(x.p.amt)} · ${OP[x.p.m]} · ${D(x.p.at)}</span></div><div><span class="k">Motif</span><span class="v">${esc(x.why)}</span></div><div><span class="k">Demandé par</span><span class="v">${x.by}</span></div>${x.dec ? `<div><span class="k">${x.st === 'rejected' ? 'Refusé' : 'Approuvé'} par</span><span class="v">${x.dec}</span></div>` : ''}${x.rej ? `<div><span class="k">Motif du refus</span><span class="v">${esc(x.rej)}</span></div>` : ''}</div></div>${foot ? `<div class="ov-f">${foot}</div>` : ''}</aside></div>`;
}
function vNewRefund() {
  const F0 = R.f, list = PAY.filter(p => refundable(p) > 0).sort((a, b) => b.at.localeCompare(a.at)), p = PAY.find(x => x.id === Number(F0.pid));
  return `<div class="scrim mid" data-close><form class="modal" role="dialog" aria-modal="true" aria-labelledby="nr-t" data-submit="refund" novalidate><div class="ov-h"><h2 id="nr-t" class="t-title3">Demander un remboursement</h2><button type="button" class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b"><div class="field"><label for="r-pid">Paiement</label><select class="select" id="r-pid" data-rf="pid"><option value="">Choisir un paiement</option>${opts(list.map(x => [x.id, `${stu(x.sid).n} · ${F(x.amt)} · ${D(x.at)}`]), F0.pid)}</select>${F0.err.pid ? `<span class="err">${ic('alert', 14)}${F0.err.pid}</span>` : ''}</div>
    <div class="field"><label for="r-amt">Montant</label><div class="affix"><input id="r-amt" data-rf="amt" inputmode="numeric" value="${esc(F0.amt)}"><span>FCFA</span></div>${F0.err.amt ? `<span class="err">${ic('alert', 14)}${F0.err.amt}</span>` : p ? `<span class="hint">Plafond : ${F(refundable(p))}</span>` : ''}</div>
    <div class="field"><label for="r-why">Motif</label><textarea class="input" id="r-why" data-rf="why" rows="3" style="height:auto;padding:10px 12px">${esc(F0.why)}</textarea>${F0.err.why ? `<span class="err">${ic('alert', 14)}${F0.err.why}</span>` : ''}</div></div><div class="ov-f"><button type="button" class="btn btn-secondary" data-close>Annuler</button><button class="btn btn-primary">Envoyer la demande</button></div></form></div>`;
}
function submitRefund() {
  const F0 = R.f, p = PAY.find(x => x.id === Number(F0.pid)), v = Number(digits(F0.amt)), e = F0.err = {};
  if (!p) e.pid = 'Choisissez un paiement.'; if (!v) e.amt = 'Saisissez un montant.'; else if (p && v > refundable(p)) e.amt = `Le montant dépasse le plafond (${F(refundable(p))}).`; if (!F0.why.trim()) e.why = 'Le motif est obligatoire.';
  if (Object.keys(e).length) return layer(vNewRefund());
  REFUNDS.unshift({ id: Math.max(...REFUNDS.map(x => x.id)) + 1, p, amt: v, why: F0.why.trim(), by: ROLES[S.role].name, at: TODAY, st: 'requested' });
  if (S.role !== 'admin') notify('admin', { t: 'Remboursement à valider', s: `${stu(p.sid).n} · ${F(v)}`, i: 'refund', tone: 'it-warn' });
  S.rf = 'all'; closeLayer(); render(false); toast('Demande envoyée');
}
function decide(id, st) {
  const x = REFUNDS.find(z => z.id === Number(id)), s = stu(x.p.sid);
  if (st === 'processed') { x.p.back = (x.p.back || 0) + x.amt; if (x.p.back >= x.p.amt) x.p.st = 'refunded'; settle(s); log(payer(s), `Remboursement traité · ${F(x.amt)}`, TODAY + 'T11:40'); NLOG.sort((a, b) => b.at.localeCompare(a.at)); if (isMawuli(s)) notify('guardian', { t: 'Remboursement traité', s: `${s.pre} · ${F(x.amt)}`, i: 'refund', tone: 'it-ok' }); }
  else { x.dec = ROLES[S.role].name; if (st === 'rejected') x.rej = R.txt.trim(); notify('accountant', { t: st === 'approved' ? 'Remboursement approuvé' : 'Remboursement refusé', s: `${s.n} · ${F(x.amt)}`, i: 'refund', tone: 'it-accent' }); }
  x.st = st; Object.assign(R, { rej: false, txt: '', err: '' }); closeLayer(); render(false); toast(`Remboursement ${RST[st][0].toLowerCase()}`);
}

/* ===================== Notifications envoyées (US-39) ===================== */
function vNotifLog() {
  const n = S.nl, q = n.q.toLowerCase(), list = NLOG.filter(x => (!q || (x.to + ' ' + x.mail).toLowerCase().includes(q)) && (!n.ch || x.ch === n.ch) && (!n.res || (n.res === 'ok') === x.ok) && (!n.day || x.at.startsWith(n.day))), p = paged(list, 'nl');
  return shell(`${pageHead('Notifications envoyées', 'Historique des envois aux familles')}<section class="card"><div class="toolbar">${search('nl.q', 'Destinataire', n.q)}${filt('nl.ch', 'Canal', [['', 'Tous les canaux'], ['E-mail', 'E-mail'], ['In-app', 'In-app']], n.ch)}${filt('nl.res', 'Résultat', [['', 'Tous les résultats'], ['ok', 'Envoyé'], ['ko', 'Échec']], n.res)}<input class="input" type="date" style="width:auto;height:36px" id="f-nl-day" data-f="nl.day" value="${n.day}" aria-label="Date"></div>
    ${table(['Date', 'Destinataire', 'Canal', 'Message', 'Résultat'], p.rows.map(x => `<tr><td class="num">${DT(x.at)}</td><td><div class="cell-2"><span>${esc(x.to)}</span>${x.ch === 'E-mail' ? `<small>${esc(x.mail)}</small>` : ''}</div></td><td>${x.ch}</td><td>${x.what}</td><td><div class="cell-2"><span>${badge(x.ok ? ['Envoyé', 'b-ok'] : ['Échec', 'b-danger'])}</span>${x.ok ? '' : `<small>${x.err}</small>`}</div></td></tr>`), 'Aucun envoi pour ces filtres.')}${p.foot}</section>`);
}

/* ===================== Paramètres (US-12, US-19) ===================== */
const yName = id => (YEARS.find(y => y.id === Number(id)) || {}).name || '—';
const SETS = {
  years: { tab: 'Années', add: 'Ajouter une année', list: YEARS, heads: ['Année', 'Début', 'Fin', 'État'], row: y => [y.name, D(y.start), D(y.end), y.cur ? badge(['En cours', 'b-ok']) : ''], blank: () => ({ name: '', start: '', end: '', cur: 'non' }), form: v => `${fld('p-name', 'Nom', v.name, v.err.name, 'text', 'placeholder="2027–2028"')}<div class="grid2">${fld('p-start', 'Début', v.start, v.err.start, 'date')}${fld('p-end', 'Fin', v.end, v.err.end, 'date')}</div>${fsel('p-cur', 'Année en cours', [['non', 'Non'], ['oui', 'Oui']], v.cur)}`,
    open: y => ({ ...y, cur: y.cur ? 'oui' : 'non' }), check: (v, e) => { if (!v.name.trim()) e.name = 'Le nom est obligatoire.'; else if (YEARS.some(y => y.id !== v.id && y.name === v.name.trim())) e.name = 'Cette année existe déjà.'; if (!v.start) e.start = 'Date obligatoire.'; if (!v.end) e.end = 'Date obligatoire.'; else if (v.start && v.end <= v.start) e.end = 'La fin doit suivre le début.'; },
    val: v => ({ name: v.name.trim(), start: v.start, end: v.end, cur: v.cur === 'oui' }), after: x => { if (x.cur) YEARS.forEach(y => { y.cur = y === x; }); else if (!YEARS.some(y => y.cur)) YEARS[0].cur = true; }, block: y => y.id === 1 ? 'des inscriptions existent pour cette année' : y.cur ? 'c’est l’année en cours' : '' },
  classes: { tab: 'Classes', add: 'Ajouter une classe', list: CLASSES, heads: ['Classe', 'Niveau', 'Année', '>Inscrits', '>Capacité'], row: c => [c.name, c.level, yName(c.year), inClass(c.name), c.cap], blank: () => ({ name: '', level: LEVELS[0], cap: '', year: 1 }), form: v => `<div class="grid2">${fld('p-name', 'Nom', v.name, v.err.name)}${fsel('p-level', 'Niveau', LEVELS.map(x => [x, x]), v.level)}</div><div class="grid2">${fld('p-cap', 'Capacité', v.cap, v.err.cap, 'text', 'inputmode="numeric"')}${fsel('p-year', 'Année', YEARS.map(y => [y.id, y.name]), v.year)}</div>`,
    check: (v, e) => { if (!v.name.trim()) e.name = 'Le nom est obligatoire.'; else if (CLASSES.some(c => c.id !== v.id && c.name === v.name.trim() && c.year === Number(v.year))) e.name = 'Cette classe existe déjà.'; const n = Number(digits(v.cap)); if (n < 1) e.cap = 'La capacité doit être d’au moins 1.'; else if (v.id && n < inClass(CLASSES.find(c => c.id === v.id).name)) e.cap = 'Inférieure au nombre d’inscrits.'; },
    val: v => ({ name: v.name.trim(), level: v.level, cap: Number(digits(v.cap)), year: Number(v.year) }), before: (o, n) => STUDENTS.filter(s => s.c === o.name).forEach(s => { s.c = n.name; }), block: c => inClass(c.name) ? 'des élèves y sont inscrits' : '' },
  types: { tab: 'Frais', add: 'Ajouter un type de frais', list: FEE_TYPES, heads: ['Type de frais', 'Nature', 'Caractère'], row: t => [t.name, KINDS[t.kind], badge(t.mand ? ['Obligatoire', 'b-info'] : ['Facultatif', 'b-neutral'])], blank: () => ({ name: '', kind: 'general', mand: 'oui' }), form: v => `${fld('p-name', 'Nom', v.name, v.err.name)}<div class="grid2">${fsel('p-kind', 'Nature', Object.entries(KINDS), v.kind)}${fsel('p-mand', 'Caractère', [['oui', 'Obligatoire'], ['non', 'Facultatif']], v.mand, v.err.mand)}</div>`,
    open: t => ({ ...t, mand: t.mand ? 'oui' : 'non' }), check: (v, e) => { if (!v.name.trim()) e.name = 'Le nom est obligatoire.'; else if (FEE_TYPES.some(t => t.id !== v.id && t.name.toLowerCase() === v.name.trim().toLowerCase())) e.name = 'Ce type existe déjà.'; if (v.kind !== 'general' && v.mand === 'non') e.mand = 'Seul un frais général peut être facultatif.'; },
    val: v => ({ name: v.name.trim(), kind: v.kind, mand: v.mand === 'oui' }), block: t => STUDENTS.some(s => s.lines.some(x => x.type === t.id)) ? 'ce frais a déjà été facturé' : '' },
  baremes: { tab: 'Barèmes', add: 'Ajouter un barème', list: BAREMES, heads: ['Niveau', 'Type de frais', 'Année', '>Montant'], row: b => [b.level, (typeOf(b.type) || { name: '—' }).name, yName(b.year), F(b.amount)], blank: () => ({ level: LEVELS[0], type: FEE_TYPES[0].id, year: 1, amount: '' }), form: v => `<div class="grid2">${fsel('p-level', 'Niveau', LEVELS.map(x => [x, x]), v.level, v.err.level)}${fsel('p-type', 'Type de frais', FEE_TYPES.map(t => [t.id, t.name]), v.type)}</div><div class="grid2">${fsel('p-year', 'Année', YEARS.map(y => [y.id, y.name]), v.year)}${fld('p-amount', 'Montant (FCFA)', v.amount, v.err.amount, 'text', 'inputmode="numeric"')}</div>`,
    check: (v, e) => { if (BAREMES.some(b => b.id !== v.id && b.level === v.level && b.type === Number(v.type) && b.year === Number(v.year))) e.level = 'Un barème existe déjà pour ce niveau, ce type et cette année.'; if (!Number(digits(v.amount))) e.amount = 'Saisissez un montant entier.'; },
    val: v => ({ level: v.level, type: Number(v.type), year: Number(v.year), amount: Number(digits(v.amount)) }), block: () => '', note: 'Une modification n’a pas d’effet sur les inscriptions déjà confirmées.' },
  plans: { tab: 'Tranches', add: 'Ajouter un plan', list: PLANS, heads: ['Niveau', 'Année', 'Plan de tranches', '>Total'], row: p => [p.level, yName(p.year), p.inst.map(i => `${i.p} % avant le ${D(i.d)}`).join('<br>'), `${p.inst.reduce((a, i) => a + i.p, 0)} %`], blank: () => ({ level: LEVELS[0], year: 1, inst: [{ p: 100, d: '' }] }), open: p => ({ ...p, inst: p.inst.map(i => ({ ...i })) }),
    form: v => { const sum = v.inst.reduce((a, i) => a + (Number(i.p) || 0), 0); return `<div class="grid2">${fsel('p-level', 'Niveau', LEVELS.map(x => [x, x]), v.level, v.err.level)}${fsel('p-year', 'Année', YEARS.map(y => [y.id, y.name]), v.year)}</div>${v.inst.map((i, k) => `<div class="inst">${fld(`p-inst-${k}-p`, `Tranche ${k + 1} (%)`, i.p, v.err['p' + k], 'text', 'inputmode="numeric"')}${fld(`p-inst-${k}-d`, 'Date limite', i.d, v.err['d' + k], 'date')}${v.inst.length > 1 ? `<button type="button" class="btn btn-icon" data-act="delInst" data-i="${k}" aria-label="Retirer la tranche ${k + 1}">${ic('x', 16)}</button>` : ''}</div>`).join('')}<button type="button" class="btn btn-plain" style="align-self:flex-start" data-act="addInst">${ic('plus', 16)}Ajouter une tranche</button><div class="notice ${sum === 100 ? 'n-ok' : 'n-danger'}">${ic(sum === 100 ? 'checkCircle' : 'alert', 16)}<div>Somme des pourcentages : ${sum} %${sum === 100 ? '' : '. Elle doit valoir 100 %.'}</div></div>`; },
    check: (v, e) => { if (PLANS.some(p => p.id !== v.id && p.level === v.level && p.year === Number(v.year))) e.level = 'Un plan existe déjà pour ce niveau et cette année.'; v.inst.forEach((i, k) => { if (!(Number(i.p) > 0)) e['p' + k] = 'Pourcentage obligatoire.'; if (!i.d) e['d' + k] = 'Date obligatoire.'; else if (k && v.inst[k - 1].d && i.d <= v.inst[k - 1].d) e['d' + k] = 'Doit suivre la tranche précédente.'; }); if (v.inst.reduce((a, i) => a + (Number(i.p) || 0), 0) !== 100) e.sum = 1; },
    val: v => ({ level: v.level, year: Number(v.year), inst: v.inst.map(i => ({ p: Number(i.p), d: i.d })) }), block: () => '', note: 'Une modification n’a pas d’effet sur les inscriptions déjà confirmées.' },
};
let PF = null; // formulaire de paramétrage ouvert
function vParametres() {
  const k = SETS[S.set];
  return shell(`${pageHead('Paramètres', 'Années, classes, frais, barèmes et tranches', `<button class="btn btn-primary" data-act="pNew">${ic('plus', 16)}${k.add}</button>`)}${seg('set', S.set, Object.entries(SETS).map(([id, x]) => [id, x.tab, x.list.length]))}${k.note ? `<div class="notice n-info">${ic('info', 16)}<div class="tx">${k.note}</div></div>` : ''}
    <section class="card">${table([...k.heads, '>'], k.list.map(x => `<tr>${k.row(x).map((c, i) => `<td ${k.heads[i][0] === '>' ? 'class="r amt"' : i ? '' : 'style="font-weight:500"'}>${c}</td>`).join('')}<td class="r"><button class="btn btn-plain btn-sm" data-act="pEdit" data-id="${x.id}">Modifier</button><button class="btn btn-plain btn-sm" style="color:var(--danger)" data-act="pDel" data-id="${x.id}">Supprimer</button></td></tr>`), 'Aucun élément.')}</section>`);
}
const vForm = () => `<div class="scrim mid" data-close><form class="modal" role="dialog" aria-modal="true" aria-labelledby="pf-t" data-submit="param" novalidate><div class="ov-h"><h2 id="pf-t" class="t-title3">${PF.id ? 'Modifier' : SETS[S.set].add}</h2><button type="button" class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div><div class="ov-b">${SETS[S.set].form(PF)}</div><div class="ov-f"><button type="button" class="btn btn-secondary" data-close>Annuler</button><button class="btn btn-primary">Enregistrer</button></div></form></div>`;
function submitParam() {
  const k = SETS[S.set], e = {}; k.check(PF, e); PF.err = e; if (Object.keys(e).length) return layer(vForm());
  const v = k.val(PF); let x = k.list.find(o => o.id === PF.id);
  if (x) { if (k.before) k.before(x, v); Object.assign(x, v); } else { x = { id: Math.max(0, ...k.list.map(o => o.id)) + 1, ...v }; k.list.push(x); }
  if (k.after) k.after(x); closeLayer(); render(false); toast('Enregistré');
}
function delParam(id) { const k = SETS[S.set], i = k.list.findIndex(o => o.id === Number(id)), why = k.block(k.list[i]); if (why) return toast(`Suppression impossible : ${why}`, true); k.list.splice(i, 1); render(false); toast('Supprimé'); }

/* ===================== Connexion (US-03, US-08) ===================== */
const LG = { mail: '', tries: 0, until: 0, err: {} };
function vLogin() {
  const e = LG.err, blocked = Date.now() < LG.until;
  return `<div class="login"><form class="card" data-submit="login" novalidate><div style="display:flex;flex-direction:column;gap:14px;align-items:flex-start"><span class="mark" style="width:44px;height:44px;border-radius:12px;font-size:15px">LF</span><div><h1 class="t-title2">Connexion</h1><p class="muted">${SCHOOL.name}</p></div></div>
    ${e.form ? `<div class="notice n-danger" role="alert">${ic('alert', 16)}<div class="tx">${e.form}</div></div>` : ''}
    <div class="field"><label for="lg-mail">Adresse e-mail</label><input class="input ${e.mail ? 'is-error' : ''}" id="lg-mail" type="email" autocomplete="username" value="${esc(LG.mail)}">${e.mail ? `<span class="err">${ic('alert', 14)}${e.mail}</span>` : ''}</div>
    <div class="field"><label for="lg-pw">Mot de passe</label><input class="input ${e.pw ? 'is-error' : ''}" id="lg-pw" type="password" autocomplete="current-password">${e.pw ? `<span class="err">${ic('alert', 14)}${e.pw}</span>` : ''}</div>
    <button class="btn btn-primary btn-lg btn-block" ${blocked ? 'disabled' : ''}>Se connecter</button>
    <div class="sim"><p>Prototype · comptes de démo</p><span class="t-foot muted" style="text-align:center;overflow-wrap:anywhere">${[...Object.values(ROLES).map(r => r.mail), PARENT_MAIL].join('<br>')}<br>Mot de passe : flamboyants-demo</span></div></form></div>`;
}
function submitLogin() {
  const mail = document.getElementById('lg-mail').value.trim().toLowerCase(), pw = document.getElementById('lg-pw').value, e = LG.err = {}; LG.mail = mail;
  if (Date.now() < LG.until) return render(false);
  if (!VMAIL.test(mail)) e.mail = 'Saisissez une adresse e-mail valide.'; if (!pw) e.pw = 'Saisissez votre mot de passe.';
  if (Object.keys(e).length) return render(false);
  const role = Object.keys(ROLES).find(r => ROLES[r].mail === mail), ok = pw === 'flamboyants-demo' && (role || mail === PARENT_MAIL);
  if (!ok) { LG.tries++; if (LG.tries >= 5) { LG.until = Date.now() + 60000; LG.tries = 0; e.form = 'Trop d’essais. Réessayez dans 1 minute.'; setTimeout(() => { LG.err = {}; if (route() === 'login') render(false); }, 60000); } else e.form = 'E-mail ou mot de passe incorrect.'; return render(false); }
  Object.assign(LG, { tries: 0, err: {} });
  if (role) { S.role = role; location.hash = ROLES[role].home; } else location.hash = 'parent';
}
