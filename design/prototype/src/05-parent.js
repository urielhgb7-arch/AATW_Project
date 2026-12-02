/* ===================== Espace Parent, mobile (US-30, US-31, US-41, US-42) ===================== */
const PS = { tab: 'home', child: null, sheet: null, rec: null, timer: null, left: 120, pay: null };
const kids = () => STUDENTS.filter(isMawuli);
const myPays = () => PAY.filter(p => isMawuli(stu(p.sid))).sort((a, b) => b.at.localeCompare(a.at));

function mHome() {
  const n = unread('guardian');
  return `<div class="m-head"><h1 class="t-title1">Mes enfants</h1><div style="display:flex;gap:4px"><button class="btn btn-icon bell" style="width:44px;height:44px" data-pact="notifs" aria-label="Notifications, ${n} non lues">${ic('bell', 22)}${n ? `<span class="bell-n">${n}</span>` : ''}</button><button class="btn btn-icon" style="width:44px;height:44px" data-pact="logout" aria-label="Se déconnecter">${ic('logout', 20)}</button></div></div>
    ${kids().map(s => { const t = totals(s); return `<button class="m-card" style="border:0;text-align:left;width:100%" data-pact="child" data-id="${s.id}"><div class="m-row"><span class="av" style="width:44px;height:44px;font-size:14px">${initials(s.n)}</span><div style="flex:1;min-width:0"><b style="font-weight:600;font-size:17px">${s.n}</b><p class="t-sub muted">${s.c} · <span class="mono">${s.mat}</span></p></div>${stuBadge(s)}</div><div style="display:flex;justify-content:space-between;align-items:flex-end"><div><p class="t-foot muted">Reste à payer</p><p class="t-title3 num">${F(t.rest)}</p></div><span class="chev">${ic('chevR', 18)}</span></div></button>`; }).join('')}`;
}
/* Relevé par enfant : une ligne par frais, badge de statut, solde total (US-21) */
function mChild(id) {
  const s = stu(id), t = totals(s);
  return `<div class="m-head" style="padding-top:0"><button class="btn btn-plain" style="padding:0;height:44px" data-pact="back">${ic('chevL', 20)}Mes enfants</button></div><div style="padding:0 4px"><h1 class="t-title1">${s.n}</h1><p class="muted">${s.c} · <span class="mono">${s.mat}</span></p></div>
    <div class="m-card"><p class="t-sub muted">Solde total</p><p class="m-big">${F(t.rest)}</p>${t.rest ? `<button class="btn btn-primary btn-lg btn-block" data-pact="pay" data-id="${id}">Payer par MoMo</button>` : badge(LST.paid)}</div>
    <p class="m-sec">Relevé des frais ${curYear().name}</p><div class="m-list">${s.lines.map(x => `<div style="align-items:flex-start"><div class="grow"><span style="font-weight:500">${x.l}</span><small>${x.date ? 'Avant le ' + D(x.date) : 'À l’inscription'}</small><small class="num">Dû ${F(x.due)}</small><small class="num">Payé ${F(x.paid)} · Reste ${F(x.due - x.paid)}</small></div>${badge(LST[lineSt(x)])}</div>`).join('')}</div>`;
}
function mHistory() {
  const groups = {}; myPays().forEach(p => { (groups[p.at.slice(0, 7)] = groups[p.at.slice(0, 7)] || []).push(p); });
  return `<div style="padding:8px 4px 0"><h1 class="t-title1">Paiements</h1><p class="muted">Historique et reçus</p></div>${Object.entries(groups).map(([k, list]) => `<p class="m-sec">${monthName(k)}</p><div class="m-list">${list.map(p => `<${p.rec ? `button data-pact="receipt" data-id="${p.id}"` : 'div'}><span class="ico-tile ${p.rec ? 'it-neutral' : 'it-danger'}">${ic(p.rec ? 'receipt' : 'xCircle', 16)}</span><div class="grow"><span>${stu(p.sid).pre} · ${OP[p.m]}</span><small>${DT(p.at)}${p.rec ? ` · reçu ${p.rec}` : ''}</small></div><div style="text-align:right;display:flex;flex-direction:column;gap:4px;align-items:flex-end"><span class="num" style="font-weight:500">${F(p.amt)}</span>${badge(PST[p.st])}</div></${p.rec ? 'button' : 'div'}>`).join('')}</div>`).join('')}`;
}

/* ---------- MomoPaymentDialog (US-17, US-30) ---------- */
const payTotals = () => totals(stu(PS.pay.sid));
function mSheet() {
  const wrap = (label, inner, close = true) => `<div class="sheet-scrim" ${close ? 'data-pclose' : ''}><div class="sheet" role="dialog" aria-modal="true" aria-label="${label}"><div class="grab"></div>${inner}</div></div>`;
  if (PS.sheet === 'receipt') { const p = PAY.find(x => x.id === Number(PS.rec)); return wrap('Reçu', `<div class="sheet-h"><b class="t-headline">Reçu</b><button class="btn btn-plain" data-pclose>Fermer</button></div><div class="sheet-b">${receipt(p)}</div><div class="sheet-f"><button class="btn btn-primary btn-lg btn-block" data-pact="toast" data-msg="Reçu ${p.rec} (PDF) téléchargé">${ic('download', 18)}Télécharger le reçu</button></div>`); }
  if (PS.sheet === 'notifs') return wrap('Notifications', `<div class="sheet-h"><b class="t-headline">Notifications</b><button class="btn btn-plain" data-pclose>Fermer</button></div><div class="sheet-b">${notifList('guardian', 'data-pact="read"')}</div>`);
  if (PS.sheet !== 'pay') return '';
  const p = PS.pay, s = stu(p.sid), t = payTotals();
  if (p.step === 'form') return wrap('Payer par MoMo', `<div class="sheet-h"><button class="btn btn-plain" data-pclose>Annuler</button><b class="t-headline">Payer par MoMo</b><span style="width:60px"></span></div><div class="sheet-b"><div class="rows" style="background:var(--surface)"><div><span class="k">Élève</span><span class="v">${s.n}</span></div><div><span class="k">Solde</span><span class="v">${F(t.rest)}</span></div>${t.late ? `<div><span class="k">Dont en retard</span><span class="v" style="color:var(--danger)">${F(t.late)}</span></div>` : ''}</div>
    <div class="field"><label for="pay-tel">Numéro MoMo</label><div class="affix"><span>+229</span><input id="pay-tel" data-pinput="tel" inputmode="tel" style="height:44px" value="${esc(p.tel)}"></div>${p.err.tel ? `<span class="err">${ic('alert', 14)}${p.err.tel}</span>` : ''}</div>
    <div class="field"><label for="pay-amt">Montant</label><div class="affix"><input id="pay-amt" data-pinput="amt" inputmode="numeric" style="height:44px" value="${esc(p.amt)}"><span>FCFA</span></div>${p.err.amt ? `<span class="err">${ic('alert', 14)}${p.err.amt}</span>` : `<span class="hint">Maximum : ${F(t.rest)}</span>`}</div></div><div class="sheet-f"><button class="btn btn-primary btn-lg btn-block" data-pact="confirm">Payer</button></div>`);
  if (p.step === 'wait') return wrap('Paiement en attente', `<div class="sheet-b" style="padding-top:20px"><div class="center"><span class="ring wait">${ic('phone', 30)}</span><h2 class="t-title2" style="margin-top:8px">Validez sur votre téléphone</h2><p class="muted">Demande de <b style="color:var(--text)">${F(p.rec.amt)}</b> envoyée au +229 ${esc(p.tel)}.</p><span class="badge b-neutral num" id="pay-left"></span><p class="t-foot muted">Statut vérifié toutes les 3 secondes, 2 minutes au plus.</p></div><div class="sim"><p>Prototype · réponse de l’opérateur</p><div><button class="btn btn-secondary btn-sm" data-pact="out" data-v="succeeded">Succès</button><button class="btn btn-secondary btn-sm" data-pact="out" data-v="failed">Échec</button></div></div></div>`, false);
  if (p.step === 'ok') return wrap('Paiement réussi', `<div class="sheet-b" style="padding-top:20px"><div class="center"><span class="ring ok">${ic('check', 34, 2.4)}</span><h2 class="t-title2" style="margin-top:8px">Paiement réussi</h2><p class="muted">${F(p.rec.amt)} pour ${s.n}. Le reçu est envoyé par e-mail.</p></div><div class="rows" style="background:var(--surface)">${p.rec.alloc.map(o => `<div><span class="k">${o.x.l}</span><span class="v">${F(o.a)}</span></div>`).join('')}<div><span class="k">Nouveau solde</span><span class="v">${F(t.rest)}</span></div></div></div><div class="sheet-f"><button class="btn btn-secondary btn-lg btn-block" data-pact="receipt" data-id="${p.rec.id}">Voir le reçu ${p.rec.rec}</button><button class="btn btn-primary btn-lg btn-block" data-pclose>Terminé</button></div>`);
  if (p.step === 'late') return wrap('Paiement en attente', `<div class="sheet-b" style="padding-top:20px"><div class="center"><span class="ring wait" style="animation:none">${ic('clock', 30)}</span><h2 class="t-title2" style="margin-top:8px">Paiement toujours en attente</h2><p class="muted">Pas de réponse de l’opérateur après 2 minutes. Le statut sera mis à jour dans l’historique et vous serez prévenu du résultat.</p></div></div><div class="sheet-f"><button class="btn btn-primary btn-lg btn-block" data-pclose>Fermer</button></div>`);
  return wrap('Paiement échoué', `<div class="sheet-b" style="padding-top:20px"><div class="center"><span class="ring bad">${ic('x', 32, 2.4)}</span><h2 class="t-title2" style="margin-top:8px">Paiement échoué</h2><p class="muted">Aucun montant n’a été débité.</p></div></div><div class="sheet-f"><button class="btn btn-primary btn-lg btn-block" data-pact="retry">Réessayer</button><button class="btn btn-secondary btn-lg btn-block" data-pclose>Fermer</button></div>`);
}
function openPay(id) { const s = stu(id), t = totals(s); PS.sheet = 'pay'; PS.pay = { sid: id, tel: payer(s).tel, amt: String(t.late || t.rest), step: 'form', err: {} }; }
function confirmPay() {
  const p = PS.pay, v = Number(digits(p.amt)), t = payTotals(), e = p.err = {};
  if (digits(p.tel).length !== 10) e.tel = '10 chiffres attendus.'; if (!v) e.amt = 'Saisissez un montant.'; else if (v > t.rest) e.amt = `Le montant dépasse le solde restant (${F(t.rest)}).`;
  if (Object.keys(e).length) return renderSheet(false);
  // initiated puis pending (US-17)
  p.rec = pay(stu(p.sid), v, TODAY + 'T11:06', 'momo', { st: 'initiated', phone: p.tel }); p.rec.st = 'pending'; p.step = 'wait'; renderSheet(false);
  clearInterval(PS.timer); PS.left = 120; tick(); PS.timer = setInterval(() => { PS.left--; if (PS.left <= 0) { clearInterval(PS.timer); p.step = 'late'; renderSheet(false); } else tick(); }, 1000);
}
function tick() { const el = document.getElementById('pay-left'); if (el) el.textContent = `${Math.floor(PS.left / 60)}:${pad(PS.left % 60, 2)} · vérification ${Math.floor((120 - PS.left) / 3) + 1}`; }
function payOutcome(v) {
  clearInterval(PS.timer); const p = PS.pay, s = stu(p.sid); p.rec.st = v;
  if (v === 'succeeded') { p.rec.rec = nextRec(); settle(s); tellPaid(p.rec); p.step = 'ok'; }
  else { p.rec.why = 'Échec signalé par l’opérateur'; log(payer(s), `Paiement échoué · ${F(p.rec.amt)}`, p.rec.at); NLOG.sort((a, b) => b.at.localeCompare(a.at)); notify('guardian', { t: 'Paiement échoué', s: `${s.pre} · ${F(p.rec.amt)} · aucun montant débité`, i: 'xCircle', tone: 'it-danger' }); p.step = 'ko'; }
}
function vParent() {
  const body = PS.child ? mChild(PS.child) : PS.tab === 'home' ? mHome() : mHistory();
  return `<div class="parent-stage"><div class="parent-aside"><span class="t-cap">Espace Parent · mobile</span><h1 class="t-title1">Suivre et payer depuis son téléphone</h1><p>Le parent ne voit que ses enfants. Ouvrez le relevé de Kossi, payez par MoMo, puis simulez la réponse de l’opérateur.</p></div>
    <div class="phone"><div class="screen"><div class="island"></div><div class="status" aria-hidden="true"><span>11:04</span><span></span></div><div class="m-scroll" id="mscroll">${body}</div>
      <nav class="m-tabs" style="grid-template-columns:repeat(2,1fr)" aria-label="Navigation de l’espace parent">${[['home', 'Enfants', 'users'], ['history', 'Paiements', 'receipt']].map(([k, l, i]) => `<button data-pact="tab" data-v="${k}" aria-current="${PS.tab === k}">${ic(i, 24, 1.6)}${l}</button>`).join('')}</nav><div id="sheetHost">${mSheet()}</div></div></div></div>`;
}
/* Cloche (US-42) */
function notifList(who, attr) { const n = NOTIFS[who]; return n.length ? `<div class="m-list">${n.map((x, i) => `<div><span class="ico-tile ${x.tone}">${ic(x.i, 16)}</span><div class="grow"><span style="${x.read ? 'color:var(--text-2)' : 'font-weight:500'}">${x.t}</span><small>${x.s}</small><small>${DT(x.at)}</small></div>${x.read ? '' : `<button class="btn btn-plain btn-sm" style="white-space:normal;height:auto;padding:6px 8px" ${attr} data-i="${i}">Marquer comme lu</button>`}</div>`).join('')}</div>` : '<p class="muted" style="padding:32px;text-align:center">Aucune notification.</p>'; }
