/* ===================== Espace Parent (mobile) — US-30, US-31, US-41, US-42 ===================== */
const PS = { tab: 'home', child: null, sheet: null, pay: { sid: null, choice: 'late', other: '', tel: '01 96 10 45 22', step: 'form', outcome: null }, timer: null, left: 120 };
const KIDS = ['s1', 's2'];
const PH = [
  { m: 'Novembre 2026', items: [{ d: '24/11', s: 's2', l: 'Tranche 1', a: 40000, op: 'mtn', st: 'failed' }, { d: '18/11', s: 's1', l: 'Doublon · remboursement demandé', a: 20000, op: 'mtn', st: 'ok' }] },
  { m: 'Septembre 2026', items: [{ d: '28/09', s: 's1', l: 'Tranche 1', a: 94000, op: 'mtn', st: 'ok' }, { d: '05/09', s: 's1', l: 'Inscription et frais généraux', a: 60000, op: 'mtn', st: 'ok' }, { d: '05/09', s: 's2', l: 'Inscription et frais généraux', a: 60000, op: 'cash', st: 'ok' }] },
];
const first = s => s.n.split(' ')[0];
function nextDue(s) { return schedule(s).find(l => l.rest > 0); }

/* Liste des enfants (US-31) */
function mHome() {
  const n = PNOTIFS.filter(x => !x.read).length;
  return `<div class="m-head"><div><p class="t-sub muted">Mardi 24 novembre</p><h1 class="t-title1">Mes enfants</h1></div><div style="display:flex;gap:4px">
      <button class="btn btn-icon bell" style="width:44px;height:44px" data-pact="pnotifs" aria-label="Notifications, ${n} non lue${n > 1 ? 's' : ''}">${ic('bell', 22)}${n ? `<span class="bell-n">${n}</span>` : ''}</button>
      <button class="btn btn-icon" style="width:44px;height:44px" data-pact="logout" aria-label="Se déconnecter">${ic('logout', 20)}</button></div></div>
    ${KIDS.map(stu).map(s => { const nd = nextDue(s); return `<button class="m-card" style="border:0;text-align:left;width:100%" data-pact="child" data-id="${s.id}"><div class="m-row"><span class="av" style="width:44px;height:44px;font-size:14px">${initials(s.n)}</span><div style="flex:1;min-width:0"><b style="font-weight:600;font-size:17px">${first(s)}</b><p class="t-sub muted">${s.c} · ${s.mat}</p></div>${stuBadge(s)}</div>
      <div style="display:flex;justify-content:space-between;align-items:flex-end"><div><p class="t-foot muted">Reste à payer</p><p class="t-title3 num">${F(s.rest)}</p></div><span class="chev">${ic('chevR', 18)}</span></div>
      <div class="bar" style="height:6px"><i style="width:${s.paid / s.total * 100}%;background:var(--accent)"></i></div>
      ${nd ? `<p class="t-sub muted">${nd.st[0] === 'En retard' ? `<span style="color:var(--danger)">${nd.l} en retard · ${F(s.late)}</span>` : `Prochaine échéance : ${nd.l}, ${F(nd.rest)} avant le ${nd.due}`}</p>` : '<p class="t-sub" style="color:var(--ok)">Année entièrement réglée</p>'}</button>`; }).join('')}`;
}
/* Relevé par enfant (US-21, US-31) — point de départ du paiement (US-30) */
function mChild(id) {
  const s = stu(id), sch = schedule(s);
  return `<div class="m-head" style="padding-top:0"><button class="btn btn-plain" style="padding:0;height:44px" data-pact="back">${ic('chevL', 20)}Mes enfants</button></div>
    <div style="padding:0 4px"><h1 class="t-title1">${first(s)}</h1><p class="muted">${s.c} · <span class="mono">${s.mat}</span></p></div>
    <div class="m-card"><div class="sum3" style="background:var(--canvas)"><div><small>Dû</small><b>${f(s.total)}</b></div><div><small>Payé</small><b style="color:var(--ok)">${f(s.paid)}</b></div><div><small>Reste</small><b>${f(s.rest)}</b></div></div>${s.rest ? `<button class="btn btn-primary btn-lg btn-block" data-pact="pay" data-id="${s.id}">Payer par MoMo</button>` : ''}</div>
    <p class="m-sec">Relevé des frais · ${SCHOOL.year}</p>
    <div class="m-list">${sch.map(x => `<div><div class="grow"><span>${x.l}</span><small>${F(x.a)} · avant le ${x.due}${x.p && x.rest ? ` · reste ${F(x.rest)}` : ''}</small></div><span class="badge ${x.st[1]}">${x.st[0]}</span></div>`).join('')}</div>`;
}
/* Historique des paiements et reçus (US-31) */
function mHistory() {
  return `<div style="padding:8px 4px 0"><h1 class="t-title1">Paiements</h1><p class="muted">Historique et reçus · ${SCHOOL.year}</p></div>
    ${PH.map(g => `<p class="m-sec">${g.m}</p><div class="m-list">${g.items.map(i => `<button data-pact="${i.st === 'ok' ? 'receipt' : 'none'}" ${i.st === 'ok' ? '' : 'disabled'}><span class="ico-tile ${i.st === 'ok' ? 'it-neutral' : 'it-danger'}">${i.st === 'ok' ? ic('receipt', 16) : ic('xCircle', 16)}</span><div class="grow"><span>${first(stu(i.s))} · ${i.l}</span><small>${i.d} · ${OP[i.op]}${i.st !== 'ok' ? ' · échoué, rien n’a été débité' : ' · reçu PDF'}</small></div><span class="num" style="font-weight:500;${i.st !== 'ok' ? 'color:var(--text-3);text-decoration:line-through' : ''}">${f(i.a)}</span></button>`).join('')}</div>`).join('')}`;
}

/* ---------- MomoPaymentDialog (US-30) ---------- */
function payAmount() { const s = stu(PS.pay.sid); const c = PS.pay.choice; return c === 'late' ? s.late : c === 'all' ? s.rest : c === 'next' ? nextDue(s).rest : parseInt(String(PS.pay.other).replace(/\D/g, ''), 10) || 0; }
function mSheet() {
  if (!PS.sheet) return '';
  if (PS.sheet === 'receipt') return `<div class="sheet-scrim" data-pclose><div class="sheet" role="dialog" aria-modal="true" aria-label="Reçu"><div class="grab"></div><div class="sheet-h"><b class="t-headline">Reçu de paiement</b><button class="btn btn-plain" data-pclose>OK</button></div><div class="sheet-b">
    <div class="m-card" style="gap:14px"><div class="m-row"><span class="mark">LF</span><div><b style="font-weight:600">${SCHOOL.name}</b><p class="t-foot muted">Fidjrossè, Cotonou</p></div></div>
    <div style="border-top:1px dashed var(--line-strong)"></div><div class="center" style="gap:2px"><p class="t-foot muted">Montant reçu</p><p class="m-big">${F(PS.pay.paid || 94000)}</p></div>
    <div class="rows"><div><span class="k">Reçu n°</span><span class="v mono">${PS.pay.paid ? 'REC-2026-1189' : 'REC-2026-0612'}</span></div><div><span class="k">Élève</span><span class="v">${PS.pay.paid ? stu(PS.pay.sid).n : 'Sènami Houénou'}</span></div><div><span class="k">Imputation</span><span class="v">Tranche 1</span></div><div><span class="k">Moyen</span><span class="v">MoMo</span></div><div><span class="k">Date</span><span class="v">${PS.pay.paid ? '24/11/2026 · 11:06' : '28/09/2026 · 11:21'}</span></div></div></div>
    <button class="btn btn-secondary btn-block" style="height:44px" data-pact="toastm" data-msg="Reçu téléchargé (PDF)">${ic('download', 16)}Télécharger le reçu (PDF)</button></div></div></div>`;
  if (PS.sheet === 'notifs') { const u = PNOTIFS.filter(x => !x.read).length; return `<div class="sheet-scrim" data-pclose><div class="sheet" role="dialog" aria-modal="true" aria-label="Notifications"><div class="grab"></div><div class="sheet-h"><b class="t-headline">Notifications</b><div style="display:flex;gap:4px">${u ? '<button class="btn btn-plain btn-sm" data-pact="pnReadAll">Tout marquer comme lu</button>' : ''}<button class="btn btn-plain" data-pclose>OK</button></div></div><div class="sheet-b"><div class="m-list">${PNOTIFS.map(n => `<button data-pact="pnRead" data-id="${n.id}"><span class="ico-tile ${n.tone}">${ic(n.i, 16)}</span><div class="grow"><span style="${n.read ? 'color:var(--text-2)' : 'font-weight:500'}">${n.t}</span><small>${n.s}</small></div>${n.read ? '' : '<span class="dot-u" aria-label="Non lue"></span>'}</button>`).join('')}</div></div></div></div>`; }
  const p = PS.pay, s = stu(p.sid), amt = payAmount();
  if (p.step === 'form') {
    const nd = nextDue(s);
    const opts = [s.late ? ['late', 'Régler le retard', s.lateLine, s.late] : (nd ? ['next', `Régler la ${nd.l}`, `Avant le ${nd.due}`, nd.rest] : null), ['all', 'Solder le relevé', 'Toutes les lignes restantes', s.rest], ['other', 'Autre montant', `Au plus ${F(s.rest)}`, null]].filter(Boolean);
    const err = p.choice === 'other' && amt > s.rest ? `Le montant ne peut pas dépasser le solde (${F(s.rest)}).` : '';
    const ok = amt > 0 && !err && p.tel.replace(/\D/g, '').length === 10;
    return `<div class="sheet-scrim" data-pclose><div class="sheet" role="dialog" aria-modal="true" aria-labelledby="pay-t"><div class="grab"></div>
      <div class="sheet-h"><button class="btn btn-plain" data-pclose>Annuler</button><b id="pay-t" class="t-headline">Payer par MoMo</b><span style="width:60px"></span></div>
      <div class="sheet-b">
        <p class="t-sub muted" style="padding:0 2px">${s.n} · ${s.c}</p>
        <div class="field"><span class="label">Montant</span><div style="display:flex;flex-direction:column;gap:8px" role="radiogroup">${opts.map(([v, l, h, a]) => `<button class="choice" role="radio" aria-checked="${p.choice === v}" data-pact="choice" data-v="${v}" style="min-height:56px"><span class="rd"></span><span class="grow"><span>${l}</span><small>${h}</small></span>${a != null ? `<span class="amt num">${F(a)}</span>` : ''}</button>`).join('')}</div>
        ${p.choice === 'other' ? `<div class="affix" style="margin-top:4px"><input id="pay-other" inputmode="numeric" placeholder="Ex. 30 000" value="${esc(p.other)}" data-pinput="other" aria-label="Autre montant" style="height:44px"><span>FCFA</span></div>${err ? `<span class="err">${ic('alert', 14)}${err}</span>` : ''}` : ''}</div>
        <div class="field"><label for="pay-tel">Numéro MoMo</label><div class="affix"><span>+229</span><input id="pay-tel" inputmode="tel" value="${esc(p.tel)}" data-pinput="tel" style="height:44px"></div></div>
      </div>
      <div class="sheet-f"><button class="btn btn-primary btn-lg btn-block" data-pact="confirm" ${ok ? '' : 'disabled'}>Payer ${amt ? F(amt) : ''}</button></div></div></div>`;
  }
  if (p.step === 'wait') {
    const mm = String(Math.floor(PS.left / 60)).padStart(2, '0'), ss = String(PS.left % 60).padStart(2, '0');
    return `<div class="sheet-scrim"><div class="sheet" role="dialog" aria-modal="true" aria-labelledby="wait-t"><div class="grab"></div><div class="sheet-b" style="padding-top:20px">
      <div class="center"><span class="ring wait">${ic('phone', 30)}</span><h2 id="wait-t" class="t-title2" style="margin-top:8px">Validez sur votre téléphone</h2><p class="muted" style="max-width:300px">Une demande de <b style="color:var(--text)">${F(amt)}</b> a été envoyée au +229 ${p.tel.slice(0, 5)} •• •• ${p.tel.slice(-2)}. Saisissez votre code secret MoMo pour confirmer.</p>
      <span class="badge b-neutral num" style="height:28px;font-size:13px" aria-live="off">${mm}:${ss}</span><p class="t-foot muted">Statut vérifié toutes les 3 secondes, pendant 2 minutes au plus.</p></div>
      <div class="sim"><p>Prototype · simuler la réponse de l’opérateur</p><div><button class="btn btn-secondary btn-sm" data-pact="out" data-v="ok">Succès</button><button class="btn btn-secondary btn-sm" data-pact="out" data-v="failed">Échec</button></div></div>
    </div></div></div>`;
  }
  if (p.step === 'ok') return `<div class="sheet-scrim"><div class="sheet" role="dialog" aria-modal="true" aria-labelledby="ok-t"><div class="grab"></div><div class="sheet-b" style="padding-top:20px">
    <div class="center"><span class="ring ok">${ic('check', 34, 2.4)}</span><h2 id="ok-t" class="t-title2" style="margin-top:8px">${F(p.paid)} payés</h2><p class="muted">Le reçu vous a été envoyé par e-mail.</p></div>
    <div class="rows" style="background:var(--surface)"><div><span class="k">Référence</span><span class="v mono">MP-261124-9032</span></div><div><span class="k">Date</span><span class="v">24/11/2026 · 11:06</span></div><div><span class="k">Nouveau solde</span><span class="v">${F(s.rest)}</span></div></div></div>
    <div class="sheet-f"><button class="btn btn-secondary btn-lg btn-block" data-pact="receipt">Voir le reçu</button><button class="btn btn-primary btn-lg btn-block" data-pclose>Terminé</button></div></div></div>`;
  if (p.step === 'ko') return `<div class="sheet-scrim"><div class="sheet" role="dialog" aria-modal="true" aria-labelledby="ko-t"><div class="grab"></div><div class="sheet-b" style="padding-top:20px">
    <div class="center"><span class="ring bad">${ic('x', 32, 2.4)}</span><h2 id="ko-t" class="t-title2" style="margin-top:8px">Paiement échoué</h2><p class="muted" style="max-width:300px">${PS.left <= 0 ? 'Aucune validation reçue dans les 2 minutes.' : 'L’opérateur a refusé le paiement.'} <b style="color:var(--text)">Aucun montant n’a été débité.</b></p></div></div>
    <div class="sheet-f"><button class="btn btn-primary btn-lg btn-block" data-pact="retry">${ic('retry', 18)}Réessayer</button><button class="btn btn-secondary btn-lg btn-block" data-pclose>Fermer</button></div></div></div>`;
  return '';
}
function vParent() {
  const body = PS.child ? mChild(PS.child) : PS.tab === 'home' ? mHome() : mHistory();
  const tabs = [['home', 'Enfants', 'users'], ['history', 'Paiements', 'receipt']];
  return `<div class="parent-stage"><div class="parent-aside"><span class="t-cap">Espace Parent · mobile</span><h1 class="t-title1">Suivre et payer depuis son téléphone</h1>
      <p>Le parent se connecte avec son e-mail et son mot de passe. Deux onglets : ses enfants avec leur relevé, et l’historique de ses paiements avec les reçus.</p>
      <p><b style="color:var(--text);font-weight:500">Parcours à essayer :</b> ouvrez le relevé de Kossi, payez par MoMo, puis simulez la réponse de l’opérateur (succès ou échec).</p>
      <p>Le montant est plafonné au solde. L’attente dure 2 minutes au plus, puis un message de succès ou d’échec s’affiche.</p></div>
    <div class="phone"><div class="screen"><div class="island"></div><div class="status" aria-hidden="true"><span>11:04</span><span style="display:flex;gap:6px;align-items:center;font-size:12px">MTN BJ<svg width="24" height="12" viewBox="0 0 24 12" aria-hidden="true"><rect x=".5" y=".5" width="20" height="11" rx="3" fill="none" stroke="currentColor" opacity=".4"/><rect x="2" y="2" width="14" height="8" rx="1.5" fill="currentColor"/></svg></span></div>
      <div class="m-scroll" id="mscroll">${body}</div>
      <nav class="m-tabs" style="grid-template-columns:repeat(2,1fr)" aria-label="Navigation de l’espace parent">${tabs.map(([k, l, i]) => `<button data-pact="tab" data-v="${k}" aria-current="${!PS.child && PS.tab === k}">${ic(i, 24, 1.6)}${l}</button>`).join('')}</nav>
      <div id="sheetHost">${mSheet()}</div></div></div></div>`;
}
function startTimer() { clearInterval(PS.timer); PS.left = 120; PS.timer = setInterval(() => { PS.left--; if (PS.left <= 0) { clearInterval(PS.timer); PS.pay.outcome = 'failed'; PS.pay.step = 'ko'; } if (!document.getElementById('sheetHost')) return clearInterval(PS.timer); renderSheet(false); }, 1000); }
function payOutcome(v) {
  clearInterval(PS.timer);
  const p = PS.pay, s = stu(p.sid);
  if (v === 'ok') { const a = payAmount(); p.paid = a; s.paid += a; s.rest = s.total - s.paid; s.late = Math.max(0, s.late - a); s.status = s.paid >= s.total ? 'solde' : s.late ? 'retard' : 'ajour';
    PH[0].items.unshift({ d: '24/11', s: s.id, l: s.lateLine || 'Paiement', a, op: 'mtn', st: 'ok' });
    TX.unshift({ ref: 'MP-261124-9032', d: '24/11/2026', h: '11:06', s: s.id, op: 'mtn', amt: a, st: 'ok', line: s.lateLine || 'Tranche', payer: `+229 ${p.tel.slice(0, 5)} •• •• ${p.tel.slice(-2)}`, opId: 'MP261124.1106.F88213' });
    PNOTIFS.unshift({ id: 'p9', i: 'checkCircle', tone: 'it-ok', t: `Paiement réussi pour ${first(s)} · ${F(a)}`, s: 'Aujourd’hui, 11:06 · reçu REC-2026-1189', read: false });
    p.step = 'ok'; }
  else { p.outcome = v; p.step = 'ko'; }
}
