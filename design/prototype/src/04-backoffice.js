/* ===================== State ===================== */
const S = {
  role: 'direction', page: 'dashboard',
  el: { q: '' },
  tx: { q: '', st: 'all', op: '', cls: '', per: '30d' },
  imp: { q: '', cls: '' },
  nl: { q: '', ch: '', res: '' },
  rf: { st: 'pending' },
  rp: { cls: '', per: 'year' },
  set: 'baremes', parts: [40, 30, 30],
};
// Access per role (US-04). Only screens that a backlog story describes.
const can = {
  dashboard: r => r === 'direction', eleves: r => r !== 'compta', encaissement: r => r === 'secretariat',
  transactions: r => r !== 'secretariat', impayes: r => r !== 'secretariat', remboursements: r => r !== 'secretariat',
  notifications: r => r === 'compta', parametres: r => r === 'direction',
};
const NAV = [
  { id: 'dashboard', l: 'Tableau de bord', i: 'dashboard' },
  { sec: 'Scolarité' },
  { id: 'eleves', l: 'Élèves', i: 'users' },
  { id: 'encaissement', l: 'Encaissement', i: 'cash' },
  { sec: 'Finances' },
  { id: 'transactions', l: 'Paiements', i: 'swap' },
  { id: 'impayes', l: 'Impayés', i: 'alert' },
  { id: 'remboursements', l: 'Remboursements', i: 'refund', badge: () => S.role === 'direction' ? REFUNDS.filter(r => r.st === 'pending').length : 0 },
  { id: 'notifications', l: 'Notifications envoyées', i: 'send' },
  { sec: 'Configuration' },
  { id: 'parametres', l: 'Paramètres', i: 'settings' },
];
const TITLES = { dashboard: 'Tableau de bord', eleves: 'Élèves', transactions: 'Paiements', impayes: 'Impayés', remboursements: 'Remboursements', encaissement: 'Encaissement', notifications: 'Notifications envoyées', parametres: 'Paramètres' };
const HOME = { direction: 'dashboard', compta: 'transactions', secretariat: 'eleves' };

function sidebar() {
  const r = S.role, u = ROLES[r];
  let html = `<div class="side-school"><span class="logo">LF</span><div><b>${SCHOOL.short}</b><small>${SCHOOL.city} · ${u.title}</small></div></div>`;
  let pendingSec = null;
  for (const n of NAV) {
    if (n.sec) { pendingSec = n.sec; continue; }
    if (!can[n.id](r)) continue;
    if (pendingSec) { html += `<div class="side-sec">${pendingSec}</div>`; pendingSec = null; }
    const b = n.badge ? n.badge() : 0;
    html += `<a class="nav" href="#${n.id}" ${S.page === n.id ? 'aria-current="page"' : ''}>${ic(n.i)}<span>${n.l}</span>${b ? `<span class="count-pill" aria-label="${b} à valider">${b}</span>` : ''}</a>`;
  }
  html += `<div class="side-user"><span class="av">${initials(u.name)}</span><div class="cell-2"><span>${u.name}</span><small>${u.title}</small></div><a class="btn btn-icon btn-sm" href="#login" aria-label="Se déconnecter" title="Se déconnecter">${ic('logout', 16)}</a></div>`;
  return `<aside class="side" id="side">${html}</aside>`;
}
function topbar() {
  return `<header class="top">
    <button class="btn btn-icon menu-btn" data-act="menu" aria-label="Ouvrir le menu">${ic('menu')}</button>
    <div class="crumb">${SCHOOL.short}${ic('chevR', 14)}<b>${TITLES[S.page]}</b></div>
    <span class="year" style="margin-left:auto">${ic('calendar', 14)}${SCHOOL.year}</span>
    ${(() => { const n = NOTIFS.filter(x => x.roles.includes(S.role) && !x.read).length; return `<button class="btn btn-icon bell" aria-label="Notifications, ${n} non lue${n > 1 ? 's' : ''}" data-act="notifs">${ic('bell')}${n ? `<span class="bell-n">${n}</span>` : ''}</button>`; })()}
  </header>`;
}
const shell = body => `<div class="app">${sidebar()}<div class="main">${topbar()}<div class="content">${body}</div></div></div>`;
const pageHead = (t, sub, acts = '') => `<div class="ph"><div class="t"><h1 class="t-title1">${t}</h1><p class="muted">${sub}</p></div><div class="acts">${acts}</div></div>`;
const seg = (name, cur, items) => `<div class="seg" role="group">${items.map(([v, l, c]) => `<button data-seg="${name}" data-v="${v}" aria-pressed="${cur === v}">${l}${c != null ? `<span class="count">${c}</span>` : ''}</button>`).join('')}</div>`;

/* ===================== Dashboard ===================== */
function barChart(scale, hi) {
  const data = MONTHS.filter(m => m.v != null);
  const W = 560, H = 220, L = 40, R = 8, T = 22, B = 28, max = 12;
  const bw = (W - L - R) / data.length, y = v => T + (H - T - B) * (1 - v / max);
  const grid = [0, 4, 8, 12].map(v => `<line x1="${L}" x2="${W - R}" y1="${y(v)}" y2="${y(v)}" stroke="var(--chart-grid)" stroke-width="1"/><text x="${L - 8}" y="${y(v) + 4}" text-anchor="end">${v} M</text>`).join('');
  const bars = data.map((m, i) => { const v = m.v * scale, w = bw * 0.46, x = L + i * bw + (bw - w) / 2, on = !hi || hi === m.k;
    return `<rect x="${x}" y="${y(v)}" width="${w}" height="${y(0) - y(v)}" rx="4" fill="var(--chart-1)" opacity="${on ? 1 : 0.3}"/><text x="${x + w / 2}" y="${y(v) - 6}" text-anchor="middle" style="fill:var(--text);font-weight:500">${v.toLocaleString('fr-FR', { maximumFractionDigits: 2 })} M</text><text x="${x + w / 2}" y="${H - 8}" text-anchor="middle">${m.m}</text>`; }).join('');
  return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Recettes par mois, en millions de FCFA">${grid}${bars}</svg>`;
}
function vDashboard() {
  const { cls, per } = S.rp;
  const cl = cls ? CLASSES.find(c => c.c === cls) : null;
  const r500 = v => Math.round(v / 500) * 500;
  const expC = c => c.n * (BAREME[c.lvl].insc + BAREME[c.lvl].scol + BAREME[c.lvl].gen);
  const expected = cl ? expC(cl) : KPI.expected;
  const collected = cl ? r500(expC(cl) * cl.rec / 100) : KPI.collected;
  const share = collected / KPI.collected;
  const overdue = cl ? r500(KPI.overdue * cl.late / KPI.overdueCount) : KPI.overdue;
  const lateN = cl ? cl.late : KPI.overdueCount;
  const recettes = cl ? r500(PERIODS[per][0] * share) : PERIODS[per][0];
  const scope = cl ? cl.c : 'Toutes les classes';
  const modes = CHANNELS.map(c => ({ ...c, v: r500(c.v * share) })), types = BY_TYPE.map(t => ({ ...t, v: r500(t.v * share) }));
  const tot = modes.reduce((a, c) => a + c.v, 0), totT = types.reduce((a, c) => a + c.v, 0);
  const col = { mtn: 'var(--chart-1)', cash: 'var(--chart-2)' };
  return shell(`${pageHead('Tableau de bord', `${SCHOOL.today} · Année scolaire ${SCHOOL.year}`, `<button class="btn btn-secondary" data-act="toast" data-msg="Indicateurs exportés avec les filtres actifs (Excel)">${ic('download', 16)}Exporter (Excel)</button>`)}
    <div class="card"><div class="toolbar" style="border:0"><span class="t-sub muted">Filtres</span>
      <select class="select" id="rpyear" aria-label="Année scolaire">${SCHOOL.years.map(y => `<option>${y}</option>`).join('')}</select>
      <select class="select" id="rpcls" data-change="rpcls" aria-label="Classe"><option value="">Toutes les classes</option>${CLASSES.map(c => `<option ${cls === c.c ? 'selected' : ''}>${c.c}</option>`).join('')}</select>
      <select class="select" id="rpper" data-change="rpper" aria-label="Période">${Object.entries(PERIODS).map(([k, v]) => `<option value="${k}" ${per === k ? 'selected' : ''}>${k === 'year' ? 'Année entière' : v[1]}</option>`).join('')}</select>
      ${cl || per !== 'year' ? `<button class="btn btn-plain btn-sm" data-act="rpReset">Réinitialiser</button>` : ''}</div></div>
    <div class="g-kpi">
      <div class="card kpi"><span class="t-sub muted">Taux de recouvrement · ${scope}</span><span class="v">${P(pct(collected, expected))}</span><span class="t-foot muted">${F(collected)} sur ${F(expected)}</span></div>
      <div class="card kpi"><span class="t-sub muted">Recettes · ${PERIODS[per][1].toLowerCase()}</span><span class="v">${f(recettes)}<small>FCFA</small></span><span class="t-foot muted">${scope}</span></div>
      <a class="card kpi" href="#impayes" style="text-decoration:none;color:inherit"><span class="t-sub muted">Impayés</span><span class="v" style="color:var(--danger)">${f(overdue)}<small>FCFA</small></span><span class="t-foot muted">${lateN} élève${lateN > 1 ? 's' : ''} en retard</span></a></div>
    <section class="card"><div class="card-h"><h2 class="t-headline">Recettes par mois</h2><span class="t-sub muted">${scope}</span></div><div class="card-b chart tbl-wrap">${barChart(share, per === 'year' ? null : per)}</div></section>
    <div class="g-2">
      <section class="card"><div class="card-h"><h2 class="t-headline">Répartition par mode de paiement</h2><span class="t-sub muted">${M(tot)}</span></div><div class="card-b" style="display:flex;flex-direction:column;gap:16px"><div class="bar" style="height:12px">${modes.map(c => `<i style="width:${c.v / tot * 100}%;background:${col[c.k]}"></i>`).join('')}</div>
        <div class="rows">${modes.map(c => `<div><span class="legend"><span><i style="background:${col[c.k]}"></i>${c.l}</span></span><span class="v">${F(c.v)} <span class="muted" style="font-weight:400">· ${P(pct(c.v, tot))}</span></span></div>`).join('')}</div></div></section>
      <section class="card"><div class="card-h"><h2 class="t-headline">Répartition par type de frais</h2><span class="t-sub muted">${M(totT)}</span></div><div class="card-b">${types.map(t => `<div class="hbar" style="grid-template-columns:120px minmax(0,1fr) 56px"><span>${t.l}</span><span class="bar"><i style="width:${t.v / totT * 100}%"></i></span><b>${P(pct(t.v, totT))}</b></div>`).join('')}</div></section>
    </div>`);
}
/* ===================== Élèves ===================== */
function vEleves() {
  const { q } = S.el;
  const rows = STUDENTS.filter(s => !q || (s.n + s.mat).toLowerCase().includes(q.toLowerCase()));
  const tr = rows.map(s => `<tr class="click" data-act="openStudent" data-id="${s.id}" tabindex="0">
      <td><div class="who"><span class="av">${initials(s.n)}</span><div class="cell-2"><span style="font-weight:500">${s.n}</span><small class="mono">${s.mat}</small></div></div></td>
      <td>${s.c}</td>
      <td><div class="cell-2"><span>${s.p}</span><small class="num">${s.tel}</small></div></td>
      <td class="r amt">${F(s.total)}</td><td class="r amt" style="color:var(--ok)">${F(s.paid)}</td><td class="r amt">${s.rest ? F(s.rest) : '—'}</td>
      <td>${stuBadge(s)}</td>
      <td class="r chev">${ic('chevR', 16)}</td></tr>`).join('') || `<tr><td colspan="8" style="padding:48px;text-align:center" class="muted">Aucun élève ne correspond à « ${esc(q)} ».</td></tr>`;
  return shell(`
    ${pageHead('Élèves', `${SCHOOL.students} élèves inscrits · année ${SCHOOL.year}`, `<button class="btn btn-primary" data-act="enroll">${ic('plus', 16)}Inscrire un élève</button>`)}
    <section class="card">
      <div class="toolbar"><label class="search">${ic('search', 16)}<input class="input" id="elq" placeholder="Nom ou matricule" value="${esc(q)}" data-input="elq" aria-label="Rechercher un élève par nom ou matricule"></label></div>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Élève</th><th>Classe</th><th>Parent payeur</th><th class="r">Dû</th><th class="r">Payé</th><th class="r">Reste</th><th>Statut</th><th></th></tr></thead><tbody>${tr}</tbody></table></div>
      <div class="tbl-foot"><span>${rows.length} élèves affichés sur ${SCHOOL.students}</span><div style="display:flex;gap:6px"><button class="btn btn-secondary btn-sm" disabled>Précédent</button><button class="btn btn-secondary btn-sm" data-act="toast" data-msg="Page 2 sur 10">Suivant</button></div></div>
    </section>`);
}
const TODAY = new Date(2026, 10, 24);
const dParse = s => { const [d, m, y] = s.split('/').map(Number); return new Date(y, m - 1, d); };
function schedule(s) {
  const b = BAREME[lvlOf(s.c)];
  const lines = [{ l: 'Inscription', a: b.insc, due: DUE.insc }, { l: 'Frais généraux', a: b.gen, due: DUE.insc }, { l: 'Tranche 1', a: b.t[0], due: DUE.t1 }, { l: 'Tranche 2', a: b.t[1], due: DUE.t2 }, { l: 'Tranche 3', a: b.t[2], due: DUE.t3 }];
  let left = s.paid;
  return lines.map(x => { const p = Math.min(left, x.a); left -= p; const past = dParse(x.due) < TODAY;
    const st = p >= x.a ? ['Payé', 'b-ok'] : past ? ['En retard', 'b-danger'] : p > 0 ? ['Partiel', 'b-warn'] : ['À venir', 'b-neutral'];
    return { ...x, p, rest: x.a - p, st }; });
}
function vStudentDrawer(id) {
  const s = stu(id), sch = schedule(s), r = S.role;
  const txs = TX.filter(t => t.s === id);
  const lateN = s.late ? `<div class="notice n-danger">${ic('alert', 16)}<div><b>${F(s.late)} en retard depuis ${s.days} jours</b><div>${s.lateLine} · échéance dépassée</div></div></div>` : '';
  return `<div class="scrim" data-close><aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="dr-t">
    <div class="ov-h"><div class="who"><span class="av lg">${initials(s.n)}</span><div class="cell-2"><h2 id="dr-t" class="t-title3">${s.n}</h2><small>${s.c} · <span class="mono">${s.mat}</span></small></div></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b">
      ${lateN}
      <div class="sum3"><div><small>Dû</small><b>${f(s.total)}</b></div><div><small>Payé</small><b style="color:var(--ok)">${f(s.paid)}</b></div><div><small>Reste</small><b>${f(s.rest)}</b></div></div>
      <div class="group"><h3 style="font-size:13px;font-weight:500;color:var(--text-2)">Relevé des frais 2026–2027</h3><div class="rows">${sch.map(x => `<div><div class="cell-2"><span>${x.l}</span><small>${F(x.a)} · avant le ${x.due}</small></div><div style="display:flex;align-items:center;gap:10px">${x.rest && x.p ? `<span class="t-foot muted num">reste ${f(x.rest)}</span>` : ''}<span class="badge ${x.st[1]}">${x.st[0]}</span></div></div>`).join('')}</div></div>
      <div class="group"><h3 style="font-size:13px;font-weight:500;color:var(--text-2)">Derniers paiements</h3><div class="rows">${txs.length ? txs.map(t => `<div><div class="cell-2"><span class="mono">${t.ref}</span><small>${t.d} · ${OP[t.op]}</small></div><div style="display:flex;align-items:center;gap:10px"><span class="num" style="font-weight:500">${F(t.amt)}</span>${txBadge(t)}</div></div>`).join('') : ''}<div><div class="cell-2"><span>Paiements antérieurs</span><small>Inscription et frais généraux · 05/09/2026</small></div><span class="num muted">${s.paid ? F(Math.min(s.paid, 60000)) : '—'}</span></div></div></div>
      <div class="group"><h3 style="font-size:13px;font-weight:500;color:var(--text-2)">Parent payeur</h3><div class="rows"><div><span class="k">Nom</span><span class="v">${s.p}</span></div><div><span class="k">Téléphone MoMo</span><span class="v" style="display:flex;align-items:center;gap:6px">${s.tel}<button class="btn btn-icon btn-sm" style="width:28px;height:28px" data-act="copy" data-v="${s.tel}" aria-label="Copier le numéro">${ic('copy', 14)}</button></span></div><div><span class="k">E-mail</span><span class="v">${s.mail}</span></div></div></div>
    </div>
    <div class="ov-f"><button class="btn btn-plain sp" data-act="toast" data-msg="Modification du dossier (non prototypée)">Modifier le dossier</button>${r !== 'compta' && s.rest ? `<button class="btn btn-primary" data-act="cash" data-id="${s.id}">${ic('cash', 16)}Encaisser des espèces</button>` : ''}</div>
  </aside></div>`;
}

/* ===================== Encaissement (cash) ===================== */
const CASH = { sid: null, line: 0, amt: '', by: '', done: false, err: '' };
function openCash(sid) {
  Object.assign(CASH, { sid: sid || null, done: false, err: '' });
  if (sid) { const s = stu(sid), open = schedule(s).filter(x => x.rest > 0); CASH.line = 0; CASH.amt = open[0] ? f(open[0].rest) : ''; CASH.by = s.p; }
  else { CASH.amt = ''; CASH.by = ''; }
  layer(vCash());
}
function vCash() {
  const s = CASH.sid ? stu(CASH.sid) : null;
  if (CASH.done) {
    const sch = schedule(s), x = CASH.lastLine;
    return `<div class="scrim mid" data-close><div class="modal sm" role="dialog" aria-modal="true" aria-labelledby="cs-t">
      <div class="ov-b" style="align-items:center;text-align:center;gap:12px;padding-top:32px"><span class="ring ok">${ic('check', 32, 2.2)}</span><h2 id="cs-t" class="t-title2 num">${F(CASH.paidAmt)} encaissés</h2><p class="muted">Reçu <span class="mono">REC-2026-1188</span> émis pour ${s.n}.</p>
      <div class="rows" style="width:100%;text-align:left"><div><span class="k">Élève</span><span class="v">${s.n} · ${s.c}</span></div><div><span class="k">Imputé sur</span><span class="v">${x}</span></div><div><span class="k">Versé par</span><span class="v">${esc(CASH.by)}</span></div><div><span class="k">Agent</span><span class="v">Sophie Adéoti · ${'24/11/2026 · 11:20'}</span></div><div><span class="k">Nouveau reste à payer</span><span class="v">${F(s.rest)}</span></div></div></div>
      <div class="ov-f"><button class="btn btn-secondary" data-act="toast" data-msg="Reçu REC-2026-1188 ouvert (PDF) pour impression">${ic('receipt', 16)}Imprimer le reçu (PDF)</button><button class="btn btn-primary" data-close>Terminé</button></div></div></div>`;
  }
  const open = s ? schedule(s).filter(x => x.rest > 0) : [];
  const sel = open[CASH.line];
  return `<div class="scrim mid" data-close><form class="modal" role="dialog" aria-modal="true" aria-labelledby="cash-t" data-submit="cash" novalidate>
    <div class="ov-h"><div><h2 id="cash-t" class="t-title3">Encaisser des espèces</h2><p class="t-sub muted">Guichet du secrétariat · le reçu est numéroté automatiquement</p></div><button type="button" class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b">
      <div class="field"><label for="cashStu">Élève</label>${s ? `<div class="choice" aria-checked="false" style="cursor:default"><span class="av">${initials(s.n)}</span><span class="grow"><span style="font-weight:500">${s.n}</span><small>${s.c} · reste à payer ${F(s.rest)}</small></span><button type="button" class="btn btn-plain btn-sm" data-act="cashChange">Changer</button></div>` : `<select class="select" id="cashStu" data-change="cashStu"><option value="">Rechercher ou choisir un élève</option>${STUDENTS.filter(x => x.rest > 0).map(x => `<option value="${x.id}">${x.n} — ${x.c}</option>`).join('')}</select>`}</div>
      ${s ? `<div class="field"><span class="label">Échéance à régler</span><div style="display:flex;flex-direction:column;gap:8px" role="radiogroup">${open.slice(0, 3).map((x, i) => `<button type="button" class="choice" role="radio" aria-checked="${i === CASH.line}" data-act="cashLine" data-i="${i}"><span class="rd"></span><span class="grow"><span>${x.l}</span><small>${x.p ? `Partiellement payée · ` : ''}avant le ${x.due}</small></span><span class="amt num">${F(x.rest)}</span>${x.st[0] === 'En retard' ? '<span class="badge b-danger">En retard</span>' : ''}</button>`).join('')}</div></div>
      <div class="grid2"><div class="field"><label for="cashAmt">Montant reçu</label><div class="affix"><input id="cashAmt" inputmode="numeric" value="${esc(CASH.amt)}" data-input="cashAmt" aria-describedby="cashHint" ${CASH.err ? 'aria-invalid="true"' : ''}><span>FCFA</span></div>${CASH.err ? `<span class="err" id="cashHint">${ic('alert', 14)}${CASH.err}</span>` : `<span class="hint" id="cashHint">Reste dû sur cette échéance : ${F(sel.rest)}</span>`}</div>
      <div class="field"><label for="cashBy">Versé par</label><input class="input" id="cashBy" value="${esc(CASH.by)}" data-input="cashBy"></div></div>` : `<p class="hint">Choisissez un élève pour afficher ses échéances ouvertes.</p>`}
    </div>
    <div class="ov-f"><button type="button" class="btn btn-secondary" data-close>Annuler</button><button class="btn btn-primary" ${s ? '' : 'disabled'}>Enregistrer et émettre le reçu</button></div>
  </form></div>`;
}
function submitCash() {
  const s = stu(CASH.sid), open = schedule(s).filter(x => x.rest > 0), x = open[CASH.line];
  const v = parseInt(String(CASH.amt).replace(/\D/g, ''), 10);
  if (!v) { CASH.err = 'Saisissez le montant reçu.'; return layer(vCash()); }
  if (v > s.rest) { CASH.err = `Le montant dépasse le reste à payer (${F(s.rest)}).`; return layer(vCash()); }
  s.paid += v; s.rest = s.total - s.paid; if (s.late) { s.late = Math.max(0, s.late - v); } s.status = s.paid >= s.total ? 'solde' : s.late ? 'retard' : 'ajour';
  TX.unshift({ ref: 'REC-2026-1188', d: '24/11/2026', h: '11:20', s: s.id, op: 'cash', amt: v, st: 'ok', line: x.l, payer: 'Guichet · Sophie Adéoti', opId: '—' });
  Object.assign(CASH, { done: true, paidAmt: v, lastLine: v >= x.rest ? x.l : `${x.l} (partiel)` });
  layer(vCash()); render(false);
}
function vEncaissement() {
  return shell(`${pageHead('Encaissement', 'Paiement en espèces au guichet. Le reçu PDF est numéroté automatiquement pour l’année.')}
    <section class="card" style="max-width:560px"><div class="card-b" style="padding-top:20px;display:flex;flex-direction:column;gap:8px"><div class="field"><label for="encStu">Élève</label><select class="select" id="encStu" data-change="cashStu"><option value="">Choisir un élève (nom ou matricule)</option>${STUDENTS.filter(x => x.rest > 0).map(x => `<option value="${x.id}">${x.n} — ${x.mat} — ${x.c}</option>`).join('')}</select><span class="hint">Le paiement est réparti comme un paiement MoMo : inscription d’abord, puis l’échéance la plus ancienne.</span></div></div></section>`);
}
/* ===================== Inscription (wizard) ===================== */
const EN = { step: 1, d: { nom: 'Lokossou', pre: 'Nadège Aflavi', nais: '2014-03-14', sexe: 'F', cls: '6ème A', prev: 'EPP Fidjrossè Centre', resp: 'Arsène Lokossou', lien: 'Père', tel: '01 97 55 12 40', mail: 'arsene.lokossou@gmail.com', p2: false, p2n: '', p2t: '', opts: { cantine: true, transport: false }, pay: 'parent' }, err: {} };
function vEnroll() {
  const d = EN.d, st = EN.step;
  const stp = (n, l) => `<span class="step ${st === n ? 'on' : st > n ? 'done' : ''}"><i>${st > n ? ic('check', 12, 2.5) : n}</i>${l}</span>`;
  const e = k => EN.err[k] ? `<span class="err">${ic('alert', 14)}${EN.err[k]}</span>` : '';
  const c = CLASSES.find(x => x.c === d.cls), b = c ? BAREME[c.lvl] : null;
  const optSum = OPT_FEES.filter(o => d.opts[o.k]).reduce((a, o) => a + o.a, 0);
  const h3 = t => `<h3 style="font-size:13px;font-weight:500;color:var(--text-2)">${t}</h3>`;
  let body = '';
  if (st === 1) body = `<div class="grid2"><div class="field"><label for="en-nom">Nom</label><input class="input ${EN.err.nom ? 'is-error' : ''}" id="en-nom" data-en="nom" value="${esc(d.nom)}">${e('nom')}</div><div class="field"><label for="en-pre">Prénoms</label><input class="input ${EN.err.pre ? 'is-error' : ''}" id="en-pre" data-en="pre" value="${esc(d.pre)}">${e('pre')}</div></div>
    <div class="grid2"><div class="field"><label for="en-nais">Date de naissance</label><input class="input" type="date" id="en-nais" data-en="nais" value="${d.nais}"></div><div class="field"><span class="label">Sexe</span>${seg('sexe', d.sexe, [['F', 'Fille'], ['M', 'Garçon']])}</div></div>
    <div class="field"><label for="en-cls">Classe</label><select class="select" id="en-cls" data-en="cls">${CLASSES.map(x => `<option value="${x.c}" ${x.c === d.cls ? 'selected' : ''} ${x.n >= x.cap ? 'disabled' : ''}>${x.c} — ${x.cap - x.n} place${x.cap - x.n > 1 ? 's' : ''} disponible${x.cap - x.n > 1 ? 's' : ''}</option>`).join('')}</select><span class="hint">Les classes complètes ne sont pas proposées.</span></div>
    <div class="field"><label for="en-prev">Établissement précédent <span class="muted" style="font-weight:400">(facultatif)</span></label><input class="input" id="en-prev" data-en="prev" value="${esc(d.prev)}"></div>`;
  if (st === 2) body = `<div class="group">${h3('Parent payeur · reçoit les reçus et les accès à l’espace parent')}
    <div class="grid2"><div class="field"><label for="en-resp">Nom complet</label><input class="input ${EN.err.resp ? 'is-error' : ''}" id="en-resp" data-en="resp" value="${esc(d.resp)}">${e('resp')}</div><div class="field"><label for="en-lien">Lien avec l’élève</label><select class="select" id="en-lien" data-en="lien">${['Père', 'Mère', 'Tuteur', 'Tutrice'].map(x => `<option ${x === d.lien ? 'selected' : ''}>${x}</option>`).join('')}</select></div></div>
    <div class="grid2"><div class="field"><label for="en-tel">Téléphone Mobile Money</label><div class="affix"><span>+229</span><input id="en-tel" inputmode="tel" data-en="tel" value="${esc(d.tel)}"></div>${e('tel') || '<span class="hint">Proposé par défaut pour les paiements.</span>'}</div>
    <div class="field"><label for="en-mail">E-mail</label><input class="input ${EN.err.mail ? 'is-error' : ''}" type="email" id="en-mail" data-en="mail" value="${esc(d.mail)}">${e('mail') || '<span class="hint">Identifiant de connexion à l’espace parent.</span>'}</div></div></div>
    ${d.p2 ? `<div class="group">${h3('Second parent · facultatif, non payeur')}<div class="grid2"><div class="field"><label for="en-p2n">Nom complet</label><input class="input" id="en-p2n" data-en="p2n" value="${esc(d.p2n)}"></div><div class="field"><label for="en-p2t">Téléphone</label><div class="affix"><span>+229</span><input id="en-p2t" inputmode="tel" data-en="p2t" value="${esc(d.p2t)}"></div></div></div><button type="button" class="btn btn-plain btn-sm" style="align-self:flex-start" data-act="enP2">Retirer le second parent</button></div>` : `<button type="button" class="btn btn-plain" style="align-self:flex-start" data-act="enP2">${ic('plus', 16)}Ajouter un second parent</button>`}`;
  if (st === 3) body = `<div class="group">${h3('Récapitulatif')}<div class="rows"><div><span class="k">Élève</span><span class="v">${esc(d.pre)} ${esc(d.nom)} · ${d.cls}</span></div><div><span class="k">Parent payeur</span><span class="v">${esc(d.resp)} · ${esc(d.mail)}</span></div></div></div>
    <div class="group">${h3('Frais obligatoires · ajoutés automatiquement')}<div class="rows"><div><span class="k">Inscription</span><span class="v">${F(b.insc)}</span></div><div><span class="k">Frais généraux</span><span class="v">${F(b.gen)}</span></div><div><span class="k">Tranche 1 · avant le ${DUE.t1}</span><span class="v">${F(b.t[0])}</span></div><div><span class="k">Tranche 2 · avant le ${DUE.t2}</span><span class="v">${F(b.t[1])}</span></div><div><span class="k">Tranche 3 · avant le ${DUE.t3}</span><span class="v">${F(b.t[2])}</span></div></div></div>
    <div class="group">${h3(`Frais facultatifs · ${b.label}`)}<div style="display:flex;flex-direction:column;gap:8px">${OPT_FEES.map(o => `<button type="button" class="choice" role="checkbox" aria-checked="${!!d.opts[o.k]}" data-act="enOpt" data-v="${o.k}"><span class="chk" aria-checked="${!!d.opts[o.k]}">${d.opts[o.k] ? ic('check', 12, 3) : ''}</span><span class="grow"><span>${o.l}</span><small>${o.h}</small></span><span class="amt num">${F(o.a)}</span></button>`).join('')}</div><span class="hint">Chaque frais coché devient une ligne du relevé.</span></div>
    <div class="rows"><div style="background:var(--canvas)"><span style="font-weight:600">Total ${SCHOOL.year}</span><span class="v" style="font-weight:600">${F(b.insc + b.gen + b.scol + optSum)}</span></div></div>
    <div class="field"><span class="label">Premier versement · inscription et frais généraux (${F(b.insc + b.gen)})</span><div style="display:flex;flex-direction:column;gap:8px" role="radiogroup">
      ${[['parent', 'Le parent paie par Mobile Money', 'Depuis son espace, avec les accès envoyés à ' + esc(d.mail)], ['cash', 'Espèces au guichet', 'Le reçu est émis immédiatement']].map(([v, l, h]) => `<button type="button" class="choice" role="radio" aria-checked="${d.pay === v}" data-act="enPay" data-v="${v}"><span class="rd"></span><span class="grow"><span>${l}</span><small>${h}</small></span></button>`).join('')}</div></div>`;
  if (st === 4) return `<div class="scrim mid" data-close><div class="modal sm" role="dialog" aria-modal="true"><div class="ov-b" style="align-items:center;text-align:center;gap:12px;padding-top:32px"><span class="ring ok">${ic('check', 32, 2.2)}</span><h2 class="t-title2">${esc(d.pre.split(' ')[0])} ${esc(d.nom)} est inscrite</h2><p class="muted">Matricule <span class="mono">CEG-26-0151</span> · ${d.cls} · ${F(b.insc + b.gen + b.scol + optSum)} pour l’année. Les accès à l’espace parent ont été envoyés à ${esc(d.mail)}. ${d.pay === 'cash' ? 'Le reçu d’inscription est prêt à imprimer.' : 'L’inscription sera confirmée au premier paiement Mobile Money.'}</p></div><div class="ov-f"><button class="btn btn-secondary" data-act="enroll">Inscrire un autre élève</button><button class="btn btn-primary" data-close>Terminé</button></div></div></div>`;
  return `<div class="scrim mid" data-close><div class="modal" role="dialog" aria-modal="true" aria-labelledby="en-t">
    <div class="ov-h"><div style="display:flex;flex-direction:column;gap:14px;flex:1"><h2 id="en-t" class="t-title3">Inscrire un élève</h2><div class="steps">${stp(1, 'Identité')}<span class="step-line"></span>${stp(2, 'Parents')}<span class="step-line"></span>${stp(3, 'Frais')}</div></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b">${body}</div>
    <div class="ov-f">${st > 1 ? `<button class="btn btn-secondary sp" data-act="enBack">${ic('chevL', 16)}Retour</button>` : `<button class="btn btn-secondary sp" data-close>Annuler</button>`}<button class="btn btn-primary" data-act="enNext">${st === 3 ? 'Confirmer l’inscription' : 'Continuer'}${st < 3 ? ic('chevR', 16) : ''}</button></div>
  </div></div>`;
}
function enNext() {
  const d = EN.d; EN.err = {};
  if (EN.step === 1) { if (!d.nom.trim()) EN.err.nom = 'Indiquez le nom de l’élève.'; if (!d.pre.trim()) EN.err.pre = 'Indiquez au moins un prénom.'; }
  if (EN.step === 2) { if (!d.resp.trim()) EN.err.resp = 'Indiquez le responsable.'; if (d.tel.replace(/\D/g, '').length !== 10) EN.err.tel = 'Le numéro doit compter 10 chiffres (ex. 01 97 55 12 40).'; if (!/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(d.mail.trim())) EN.err.mail = 'Saisissez une adresse e-mail valide.'; }
  if (!Object.keys(EN.err).length) EN.step++;
  layer(vEnroll());
}

/* ===================== Transactions ===================== */
function vTransactions() {
  const { q, st, op } = S.tx;
  const { cls, per } = S.tx;
  const m = t => (per !== 'today' || t.d === '24/11/2026') && (!cls || stu(t.s).c === cls) && (st === 'all' || (st === 'ok' && t.st === 'ok') || (st === 'pending' && t.st === 'pending') || (st === 'ko' && (t.st === 'failed' || t.st === 'refused'))) && (!op || t.op === op) && (!q || (t.ref + stu(t.s).n).toLowerCase().includes(q.toLowerCase()));
  const rows = TX.filter(m);
  return shell(`${pageHead('Paiements', 'Paiements MoMo et espèces de l’année.', `<button class="btn btn-secondary" data-act="toast" data-msg="Transactions exportées avec les filtres actifs (Excel)">${ic('download', 16)}Exporter</button>`)}
    <section class="card"><div class="toolbar"><label class="search">${ic('search', 16)}<input class="input" id="txq" placeholder="Référence ou élève" value="${esc(q)}" data-input="txq" aria-label="Rechercher une transaction"></label>
      ${seg('txst', st, [['all', 'Tous'], ['ok', 'Réussis'], ['pending', 'En attente'], ['ko', 'Échoués']])}
      <select class="select" id="txcls" data-change="txcls" aria-label="Filtrer par classe" style="margin-left:auto"><option value="">Toutes les classes</option>${CLASSES.map(c => `<option ${cls === c.c ? 'selected' : ''}>${c.c}</option>`).join('')}</select><select class="select" id="txper" data-change="txper" aria-label="Période"><option value="30d" ${per === '30d' ? 'selected' : ''}>30 derniers jours</option><option value="today" ${per === 'today' ? 'selected' : ''}>Aujourd’hui</option></select>
      <select class="select" id="txop" data-change="txop" aria-label="Filtrer par mode de paiement"><option value="">Tous les modes</option>${Object.entries(OP).map(([k, l]) => `<option value="${k}" ${op === k ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Date</th><th>Référence</th><th>Élève</th><th>Mode</th><th class="r">Montant</th><th>Statut</th><th></th></tr></thead><tbody>
      ${rows.map(t => { const s = stu(t.s); return `<tr class="click" data-act="openTx" data-id="${t.ref}" tabindex="0"><td><div class="cell-2"><span class="num">${t.d === '24/11/2026' ? 'Aujourd’hui' : t.d}</span><small class="num">${t.h}</small></div></td><td class="mono">${t.ref}</td><td><div class="cell-2"><span>${s.n}</span><small>${s.c} · ${t.line}</small></div></td><td>${opChip(t.op)}</td><td class="r amt">${F(t.amt)}</td><td>${txBadge(t)}</td><td class="r chev">${ic('chevR', 16)}</td></tr>`; }).join('') || `<tr><td colspan="7" style="padding:48px;text-align:center" class="muted">Aucune transaction pour ces filtres.</td></tr>`}
      </tbody></table></div><div class="tbl-foot"><span>${rows.length} paiements · ${per === 'today' ? 'aujourd’hui' : '30 derniers jours'}</span><div style="display:flex;gap:6px"><button class="btn btn-secondary btn-sm" disabled>Précédent</button><button class="btn btn-secondary btn-sm" disabled>Suivant</button></div></div></section>`);
}
function vTxDrawer(ref) {
  const t = TX.find(x => x.ref === ref), s = stu(t.s);
  const n = { failed: `<div class="notice n-danger">${ic('xCircle', 16)}<div><b>Paiement non abouti</b><div class="tx">${t.reason} Aucun montant n’a été débité. Le parent a été prévenu par e-mail et dans son espace.</div></div></div>`,
    refused: `<div class="notice n-danger">${ic('xCircle', 16)}<div><b>Paiement échoué</b><div class="tx">${t.reason} Aucun montant n’a été débité.</div></div></div>`,
    pending: `<div class="notice n-warn">${ic('clock', 16)}<div><b>En attente de validation</b><div class="tx">Le payeur doit saisir son code secret MoMo. Le statut est revérifié automatiquement à 1, 5 et 15 minutes.</div></div></div>`,
    ok: '' }[t.st];
  const tl = t.op === 'cash' ? `<div class="tl ok"><i></i><div><b>Espèces reçues au guichet</b><small>${t.d} · ${t.h} · Sophie Adéoti</small></div></div><div class="tl ok"><i></i><div><b>Reçu émis et envoyé par e-mail</b><small>${t.d} · ${t.h}</small></div></div>`
    : `<div class="tl ok"><i></i><div><b>Demande envoyée à ${OP[t.op]}</b><small>${t.d} · ${t.h}:02</small></div></div><div class="tl ok"><i></i><div><b>Demande affichée sur le téléphone du payeur</b><small>${t.h}:05</small></div></div>
      ${t.st === 'ok' ? `<div class="tl ok"><i></i><div><b>Paiement confirmé par l’opérateur</b><small>${t.h}:37 · imputé sur ${t.line}</small></div></div><div class="tl ok"><i></i><div><b>Reçu envoyé par e-mail</b><small>${t.h}:38</small></div></div>` : t.st === 'pending' ? `<div class="tl now"><i></i><div><b>En attente du code secret</b><small>Depuis ${t.h}:05</small></div></div>` : `<div class="tl bad"><i></i><div><b>Échec confirmé par l’opérateur</b><small>${t.h}:41 · ${t.st === 'failed' ? 'solde insuffisant' : 'refusé par le payeur'}</small></div></div>`}`;
  const acts = t.st === 'ok' ? `<button class="btn btn-secondary" data-act="toast" data-msg="Reçu téléchargé (PDF)">${ic('download', 16)}Télécharger le reçu (PDF)</button>` : '';
  return `<div class="scrim" data-close><aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="tx-t">
    <div class="ov-h"><div class="cell-2"><small>Paiement</small><h2 id="tx-t" class="mono" style="font-size:15px;font-weight:500">${t.ref}</h2></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b"><div style="display:flex;flex-direction:column;gap:6px"><div style="display:flex;align-items:center;gap:12px"><span class="t-title1 num">${F(t.amt)}</span>${txBadge(t)}</div><span class="muted">${s.n} · ${s.c} · ${t.line}</span></div>${n}
      <div class="rows"><div><span class="k">Date</span><span class="v">${t.d} · ${t.h}</span></div><div><span class="k">Mode</span><span class="v">${opChip(t.op)}</span></div><div><span class="k">${t.op === 'cash' ? 'Encaissé par' : 'Numéro du payeur'}</span><span class="v">${t.payer}</span></div><div><span class="k">Responsable</span><span class="v">${s.p}</span></div><div><span class="k">Référence opérateur</span><span class="v mono">${t.opId}</span></div></div>
      <div class="group"><h3 style="font-size:13px;font-weight:500;color:var(--text-2)">Déroulé</h3><div class="timeline">${tl}</div></div></div>
    ${acts ? `<div class="ov-f">${acts}</div>` : ''}</aside></div>`;
}

/* ===================== Impayés ===================== */
function vImpayes() {
  const { q, cls } = S.imp;
  const late = STUDENTS.filter(s => s.late > 0 && (!cls || s.c === cls) && (!q || s.n.toLowerCase().includes(q.toLowerCase())));
  return shell(`${pageHead('Impayés', `${KPI.overdueCount} élèves · ${F(KPI.overdue)} échus et non réglés`, `<button class="btn btn-secondary" data-act="toast" data-msg="Impayés exportés avec les filtres actifs (Excel)">${ic('download', 16)}Exporter (Excel)</button>`)}
    <section class="card"><div class="toolbar"><label class="search">${ic('search', 16)}<input class="input" id="impq" placeholder="Nom de l’élève" value="${esc(q)}" data-input="impq" aria-label="Rechercher un élève en retard"></label><select class="select" id="impcls" data-change="impcls" aria-label="Filtrer par classe"><option value="">Toutes les classes</option>${CLASSES.map(c => `<option ${cls === c.c ? 'selected' : ''}>${c.c}</option>`).join('')}</select><span class="t-sub muted" style="margin-left:auto">Prochain rappel automatique : 08/01/2027 (Tranche 2, J‑7)</span></div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Élève</th><th>Parent payeur</th><th>Lignes en retard</th><th class="r">Montant en retard</th><th>Retard</th></tr></thead><tbody>
    ${late.map(s => `<tr class="click" data-act="openStudent" data-id="${s.id}" tabindex="0"><td><div class="who"><span class="av">${initials(s.n)}</span><span class="cell-2"><span style="font-weight:500">${s.n}</span><small>${s.c}</small></span></div></td><td><div class="cell-2"><span>${s.p}</span><small class="num">${s.tel}</small></div></td><td style="white-space:normal;min-width:150px">${s.lateLine}</td><td class="r amt">${F(s.late)}</td><td><span class="badge b-danger">${s.days} jours</span></td></tr>`).join('') || `<tr><td colspan="5" style="padding:48px;text-align:center" class="muted">Aucun impayé pour ces filtres.</td></tr>`}
    </tbody></table></div><div class="tbl-foot"><span>${late.length} élèves affichés sur ${KPI.overdueCount}</span><div style="display:flex;gap:6px"><button class="btn btn-secondary btn-sm" disabled>Précédent</button><button class="btn btn-secondary btn-sm" data-act="toast" data-msg="Page 2 sur 3">Suivant</button></div></div></section>`);
}
/* ===================== Notifications envoyées (US-39) ===================== */
function vNotifLog() {
  const { q, ch, res } = S.nl;
  const rows = NLOG.filter(n => (!ch || n.ch === ch) && (!res || (res === 'ok') === n.ok) && (!q || n.to.toLowerCase().includes(q.toLowerCase())));
  return shell(`${pageHead('Notifications envoyées', 'Historique des e-mails et notifications envoyés aux familles.')}
    <section class="card"><div class="toolbar"><label class="search">${ic('search', 16)}<input class="input" id="nlq" placeholder="Destinataire" value="${esc(q)}" data-input="nlq" aria-label="Rechercher un destinataire"></label>
      <select class="select" id="nlch" data-change="nlch" aria-label="Canal"><option value="">Tous les canaux</option>${['E-mail', 'In-app'].map(c => `<option ${ch === c ? 'selected' : ''}>${c}</option>`).join('')}</select>
      <select class="select" id="nlres" data-change="nlres" aria-label="Résultat"><option value="">Tous les résultats</option><option value="ok" ${res === 'ok' ? 'selected' : ''}>Envoyé</option><option value="ko" ${res === 'ko' ? 'selected' : ''}>Échec</option></select></div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Date</th><th>Destinataire</th><th>Canal</th><th>Objet</th><th>Résultat</th></tr></thead><tbody>${rows.map(n => `<tr><td class="num t-sub">${n.d}</td><td>${n.to}</td><td>${n.ch}</td><td class="muted">${n.what}</td><td>${n.ok ? '<span class="badge b-ok">Envoyé</span>' : `<div class="cell-2"><span class="badge b-danger" style="align-self:flex-start">Échec</span><small>${n.err}</small></div>`}</td></tr>`).join('') || `<tr><td colspan="5" style="padding:48px;text-align:center" class="muted">Aucune notification pour ces filtres.</td></tr>`}</tbody></table></div>
    <div class="tbl-foot"><span>${rows.length} envois</span></div></section>`);
}
/* ===================== Remboursements ===================== */
function vRefunds() {
  const r = S.role, rows = REFUNDS.filter(x => S.rf.st === 'all' || x.st === S.rf.st);
  return shell(`${pageHead('Remboursements', r === 'direction' ? 'Chaque demande de la comptabilité attend votre décision sous 48 h.' : 'Créez une demande ; l’administratrice la valide sous 48 h avant tout remboursement.', r === 'compta' ? `<button class="btn btn-primary" data-act="newRefund">${ic('plus', 16)}Nouvelle demande</button>` : '')}
    <section class="card"><div class="toolbar">${seg('rfst', S.rf.st, [['pending', 'À valider', REFUNDS.filter(x => x.st === 'pending').length], ['approved', 'Approuvés'], ['done', 'Traités'], ['rejected', 'Refusés'], ['all', 'Tous']])}</div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Référence</th><th>Demandé le</th><th>Élève</th><th>Motif</th><th class="r">Montant</th><th>Statut</th><th></th></tr></thead><tbody>
    ${rows.map(x => { const s = stu(x.s); return `<tr class="click" data-act="openRefund" data-id="${x.ref}" tabindex="0"><td class="mono">${x.ref}</td><td class="num">${x.d}</td><td><div class="cell-2"><span>${s.n}</span><small>${s.p}</small></div></td><td>${x.why}</td><td class="r amt">${F(x.amt)}</td><td><span class="badge ${RST[x.st][1]}">${RST[x.st][0]}</span></td><td class="r chev">${ic('chevR', 16)}</td></tr>`; }).join('') || `<tr><td colspan="7" style="padding:48px;text-align:center" class="muted">Aucune demande dans cette catégorie.</td></tr>`}
    </tbody></table></div></section>`);
}
const RFUI = { refusing: false, motif: '', err: '' };
function vRefundDrawer(ref) {
  const x = REFUNDS.find(z => z.ref === ref), s = stu(x.s), r = S.role;
  const pend = x.st === 'pending';
  let foot = '';
  if (pend && r === 'direction') foot = RFUI.refusing
    ? `<div style="width:100%;display:flex;flex-direction:column;gap:10px"><div class="field"><label for="rf-motif">Motif du refus</label><textarea class="input ${RFUI.err ? 'is-error' : ''}" id="rf-motif" rows="3" style="height:auto;padding:10px 12px" data-input="rfMotif" placeholder="Expliquez la décision à la comptabilité">${esc(RFUI.motif)}</textarea>${RFUI.err ? `<span class="err">${ic('alert', 14)}${RFUI.err}</span>` : '<span class="hint">Le motif est transmis à Armand Gbaguidi et conservé dans l’historique.</span>'}</div><div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn btn-secondary" data-act="rfCancel">Annuler</button><button class="btn btn-danger" data-act="rfReject" data-id="${ref}">Confirmer le refus</button></div></div>`
    : `<button class="btn btn-danger" data-act="rfRefuse">Refuser</button><button class="btn btn-primary" data-act="rfApprove" data-id="${ref}">${ic('check', 16)}Approuver le remboursement</button>`;
  if (x.st === 'approved' && r === 'compta') foot = `<button class="btn btn-primary" data-act="rfPay" data-id="${ref}">${ic('check', 16)}Marquer comme traité</button>`;
  const info = pend && r === 'compta' ? `<div class="notice n-info">${ic('clock', 16)}<div class="tx">En attente de la décision de <b>Denise Ahouansou</b> (administratrice), au plus tard le 23/11/2026 à 14:20. Vous ne pouvez pas valider votre propre demande.</div></div>` : '';
  return `<div class="scrim" data-close><aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="rf-t">
    <div class="ov-h"><div class="cell-2"><small>Demande de remboursement</small><h2 id="rf-t" class="mono" style="font-size:15px;font-weight:500">${x.ref}</h2></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b"><div style="display:flex;align-items:center;gap:12px"><span class="t-title1 num">${F(x.amt)}</span><span class="badge ${RST[x.st][1]}">${RST[x.st][0]}</span></div>${info}
      <div class="rows"><div><span class="k">Élève</span><span class="v">${s.n} · ${s.c}</span></div><div><span class="k">Bénéficiaire</span><span class="v">${s.p}</span></div><div><span class="k">Numéro MoMo</span><span class="v">${s.tel}</span></div><div><span class="k">Motif</span><span class="v">${x.why}</span></div></div>
      <div class="notice" style="background:var(--canvas)"><div><b style="font-weight:500">Précisions</b><div class="muted">${x.detail}</div></div></div>
      <div class="group"><h3 style="font-size:13px;font-weight:500;color:var(--text-2)">Historique</h3><div class="timeline"><div class="tl ok"><i></i><div><b>Demande créée par ${x.by}</b><small>${x.d} · 14:20 · Comptabilité</small></div></div>${pend ? `<div class="tl now"><i></i><div><b>Décision de l’administratrice</b><small>En attente · délai 48 h</small></div></div>` : `<div class="tl ${x.st === 'rejected' ? 'bad' : 'ok'}"><i></i><div><b>${x.decided}</b><small>Administration</small></div></div>`}</div></div></div>
    ${foot ? `<div class="ov-f">${foot}</div>` : ''}</aside></div>`;
}
function vNewRefund() {
  const okTx = TX.filter(t => t.st === 'ok' && t.op !== 'cash');
  return `<div class="scrim mid" data-close><form class="modal" role="dialog" aria-modal="true" aria-labelledby="nr-t" data-submit="newRefund">
    <div class="ov-h"><div><h2 id="nr-t" class="t-title3">Nouvelle demande de remboursement</h2><p class="t-sub muted">Transmise à Denise Ahouansou (administratrice) pour décision sous 48 h</p></div><button type="button" class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div>
    <div class="ov-b"><div class="field"><label for="nr-tx">Paiement concerné</label><select class="select" id="nr-tx">${okTx.map(t => `<option>${t.ref} · ${stu(t.s).n} · ${F(t.amt)}</option>`).join('')}</select></div>
    <div class="grid2"><div class="field"><label for="nr-amt">Montant à rembourser</label><div class="affix"><input id="nr-amt" inputmode="numeric" value="67 500"><span>FCFA</span></div><span class="hint">Plafonné au montant du paiement : 67 500 FCFA</span></div><div class="field"><label for="nr-why">Motif</label><select class="select" id="nr-why"><option>Paiement en double</option><option>Trop-perçu</option><option>Erreur d’imputation</option><option>Autre</option></select></div></div>
    <div class="field"><label for="nr-det">Précisions</label><textarea class="input" id="nr-det" rows="3" style="height:auto;padding:10px 12px">Le parent a réglé la Tranche 2 par anticipation alors qu’un virement bancaire était déjà en cours.</textarea></div>
    </div>
    <div class="ov-f"><button type="button" class="btn btn-secondary" data-close>Annuler</button><button class="btn btn-primary">Transmettre pour validation</button></div></form></div>`;
}

/* ===================== Paramètres ===================== */
function vParametres() {
  const tabs = [['annees', 'Années et classes'], ['types', 'Types de frais'], ['baremes', 'Barèmes et tranches']];
  const save = (ok = true, msg = '') => `<div style="display:flex;justify-content:flex-end;align-items:center;gap:12px">${msg}<button class="btn btn-primary" data-act="toast" data-msg="Modifications enregistrées" ${ok ? '' : 'disabled'}>Enregistrer</button></div>`;
  let panel = '';
  if (S.set === 'annees') panel = `<div class="group"><div style="display:flex;justify-content:space-between;align-items:center"><h3>Années scolaires</h3><button class="btn btn-secondary btn-sm" data-act="toast" data-msg="Création d’année (non prototypée)">${ic('plus', 14)}Nouvelle année</button></div><div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Année</th><th>Période</th><th>Élèves</th><th>État</th></tr></thead><tbody><tr><td style="font-weight:500">2026–2027</td><td class="muted">07/09/2026 – 30/06/2027</td><td class="num">150</td><td><span class="badge b-ok">Active</span></td></tr><tr><td style="font-weight:500">2025–2026</td><td class="muted">08/09/2025 – 30/06/2026</td><td class="num">142</td><td><span class="badge b-neutral">Clôturée</span></td></tr></tbody></table></div></div></div>
      <div class="group"><div style="display:flex;justify-content:space-between;align-items:center"><h3>Classes · 2026–2027</h3><button class="btn btn-secondary btn-sm" data-act="toast" data-msg="Création de classe (non prototypée)">${ic('plus', 14)}Ajouter une classe</button></div><div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Classe</th><th>Niveau tarifaire</th><th>Inscrits</th><th>Capacité</th></tr></thead><tbody>${CLASSES.map(c => `<tr><td style="font-weight:500">${c.c}</td><td class="muted">${BAREME[c.lvl].label}</td><td class="num">${c.n}</td><td><input class="input num" style="width:80px;height:32px" value="${c.cap}" aria-label="Capacité ${c.c}"></td></tr>`).join('')}</tbody></table></div></div></div>${save()}`;
  if (S.set === 'types') panel = `<div class="group"><div style="display:flex;justify-content:space-between;align-items:center"><h3>Types de frais</h3><button class="btn btn-secondary btn-sm" data-act="toast" data-msg="Création d’un type de frais (non prototypée)">${ic('plus', 14)}Ajouter un type</button></div><div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Type</th><th>Caractère</th><th>Facturation</th><th></th></tr></thead><tbody>${FEE_TYPES.map(t => `<tr><td style="font-weight:500">${t.l}</td><td><span class="badge ${t.kind === 'Obligatoire' ? 'b-info' : 'b-neutral'}">${t.kind}</span></td><td class="muted">${t.how}</td><td class="r"><button class="btn btn-plain btn-sm" data-act="toast" data-msg="Modification de « ${t.l} » (non prototypée)">Modifier</button></td></tr>`).join('')}</tbody></table></div></div><p class="hint" style="padding:0 4px">Les frais obligatoires sont ajoutés à chaque inscription. Les frais facultatifs sont proposés au secrétariat, qui les coche à l’inscription.</p></div>`;
  if (S.set === 'baremes') { const sum = S.parts.reduce((a, b) => a + (Number(b) || 0), 0), ok = sum === 100;
    panel = `<div class="notice n-warn">${ic('info', 16)}<div class="tx">Les modifications s’appliquent aux nouvelles inscriptions. Les relevés déjà générés ne changent pas.</div></div>
      <div class="group"><h3>Barème par niveau</h3><div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Niveau</th><th>Inscription</th><th>Scolarité</th><th>Frais généraux</th><th class="r">Total annuel</th></tr></thead><tbody>${Object.values(BAREME).map(b => `<tr><td style="font-weight:500">${b.label}</td>${['insc', 'scol', 'gen'].map(k => `<td><div class="affix" style="width:150px"><input class="num" value="${f(b[k])}" aria-label="${k} ${b.label}" style="height:34px"><span>FCFA</span></div></td>`).join('')}<td class="r amt">${F(b.insc + b.scol + b.gen)}</td></tr>`).join('')}</tbody></table></div></div></div>
      <div class="group"><h3>Plan de tranches de la scolarité</h3><div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tranche</th><th>Part</th><th>Date limite</th><th class="r">6ème – 5ème</th><th class="r">4ème – 3ème</th><th class="r">2nde – Tle</th></tr></thead><tbody>${[['Tranche 1', DUE.t1], ['Tranche 2', DUE.t2], ['Tranche 3', DUE.t3]].map(([l, d], i) => `<tr><td style="font-weight:500">${l}</td><td><div class="affix" style="width:88px;${ok ? '' : 'border-color:var(--danger)'}"><input class="num" id="part${i}" data-part="${i}" inputmode="numeric" value="${S.parts[i]}" style="height:34px" aria-label="Part ${l} en pourcentage"><span>%</span></div></td><td><input class="input" style="width:140px;height:34px" value="${d}" aria-label="Date limite ${l}"></td>${Object.values(BAREME).map(b => `<td class="r amt">${F(Math.round(b.scol * (Number(S.parts[i]) || 0) / 100))}</td>`).join('')}</tr>`).join('')}
      <tr><td colspan="6" class="t-sub">${ok ? `<span style="color:var(--ok);display:inline-flex;gap:6px;align-items:center">${ic('checkCircle', 14)}Total des parts : 100 %</span>` : `<span class="err">${ic('alert', 14)}La somme des parts doit faire 100 % (actuellement ${sum} %).</span>`}</td></tr></tbody></table></div></div></div>
${save(ok, ok ? '' : '<span class="t-sub" style="color:var(--danger)">Corrigez le plan de tranches pour enregistrer.</span>')}`; }
  return shell(`${pageHead('Paramètres', 'Configuration de l’établissement pour l’année en cours')}
    <div class="settings"><nav class="snav" aria-label="Sections des paramètres">${tabs.map(([k, l]) => `<button data-act="setTab" data-v="${k}" aria-current="${S.set === k}">${l}</button>`).join('')}</nav><div style="display:flex;flex-direction:column;gap:24px;min-width:0">${panel}</div></div>`);
}
/* ===================== Connexion ===================== */
const LG = { tries: 0, err: '' };
function vLogin() {
  const blocked = LG.tries >= 5;
  return `<div class="login"><form class="card" data-submit="login" novalidate><div style="display:flex;flex-direction:column;gap:14px;align-items:flex-start"><span class="mark" style="width:44px;height:44px;border-radius:12px;font-size:15px">LF</span><div><h1 class="t-title2">Connexion</h1><p class="muted">${SCHOOL.name}</p></div></div>
    ${LG.err ? `<div class="notice n-danger" role="alert">${ic('alert', 16)}<div class="tx">${LG.err}</div></div>` : ''}
    <div class="field"><label for="lg-mail">Adresse e-mail</label><input class="input" id="lg-mail" type="email" autocomplete="username" value="${S.role === 'compta' ? 'compta' : S.role === 'secretariat' ? 'secretariat' : 'direction'}@lesflamboyants.bj"></div>
    <div class="field"><div style="display:flex;justify-content:space-between"><label for="lg-pw">Mot de passe</label><button type="button" class="btn btn-plain btn-sm" style="height:18px;padding:0" data-act="toast" data-msg="Lien de réinitialisation envoyé par e-mail">Mot de passe oublié ?</button></div><input class="input ${LG.err && !blocked ? 'is-error' : ''}" id="lg-pw" type="password" autocomplete="current-password" value="${LG.err ? '' : 'flamboyants-demo'}"></div>
    <button class="btn btn-primary btn-lg btn-block" ${blocked ? 'disabled' : ''}>Se connecter</button>
    <p class="t-foot muted" style="text-align:center">Un seul accès pour toute l’école : administration, comptabilité, secrétariat et parents. Chacun arrive dans son espace.</p>
    <p class="t-foot muted" style="text-align:center">Démo : mot de passe <span class="mono">flamboyants-demo</span> · parent : <span class="mono">mawuli.houenou@gmail.com</span></p></form></div>`;
}
