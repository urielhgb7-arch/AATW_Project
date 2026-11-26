/* ===================== Router, rendering, events ===================== */
const $view = document.getElementById('view'), $layer = document.getElementById('layer'), $toasts = document.getElementById('toasts');
const APP = { dashboard: vDashboard, eleves: vEleves, transactions: vTransactions, impayes: vImpayes, remboursements: vRefunds, encaissement: vEncaissement, notifications: vNotifLog, parametres: vParametres };
const WHO = { 'Secrétariat': 'secretariat', 'Comptabilité': 'compta', 'Administrateur': 'direction' };
let lastRoute = null;
const route = () => (location.hash || '').slice(1) || 'overview';

function keepFocus(fn) {
  const ae = document.activeElement, id = ae && ae.id, a = ae && 'selectionStart' in ae ? ae.selectionStart : null;
  fn();
  if (id) { const el = document.getElementById(id); if (el && el !== document.activeElement) { el.focus({ preventScroll: true }); try { if (a != null) el.setSelectionRange(a, a); } catch (e) { } return true; } }
  return false;
}
function render(scrollTop = true) {
  const r = route();
  if (r !== lastRoute) { closeLayer(); lastRoute = r; scrollTop = true; }
  let html, area;
  if (APP[r]) {
    if (!can[r](S.role)) { location.replace('#' + HOME[S.role]); return; }
    S.page = r; html = APP[r](); area = 'app';
  } else if (r === 'login') { html = vLogin(); area = 'app'; }
  else if (r === 'parent') { html = vParent(); area = 'parent'; }
  else if (r === 'audit') { html = vAudit(); area = 'audit'; }
  else if (r === 'design-system') { html = vDS(); area = 'design-system'; }
  else { html = vOverview(); area = 'overview'; }
  keepFocus(() => { $view.innerHTML = html; });
  document.querySelectorAll('.proto-nav a').forEach(a => a.dataset.r === area ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
  document.getElementById('roleWrap').hidden = area !== 'app';
  document.getElementById('role').value = S.role;
  if (scrollTop) window.scrollTo(0, 0);
  if (S.pendingTx) { const id = S.pendingTx; S.pendingTx = null; layer(vTxDrawer(id)); }
}
function layer(html) {
  const wasOpen = !!$layer.firstElementChild;
  const refocused = keepFocus(() => { $layer.innerHTML = html; });
  if (wasOpen) { $layer.querySelectorAll('.scrim,.drawer,.modal').forEach(n => n.style.animation = 'none'); }
  document.documentElement.style.overflow = 'hidden';
  if (!refocused && !wasOpen) { const d = $layer.querySelector('[role=dialog]'); if (d) { d.setAttribute('tabindex', '-1'); d.focus({ preventScroll: true }); } }
}
function closeLayer() { $layer.innerHTML = ''; document.documentElement.style.overflow = ''; RFUI.refusing = false; RFUI.err = ''; }
function toast(msg) {
  const t = document.createElement('div'); t.className = 'toast'; t.innerHTML = `${ic('checkCircle', 16)}<span>${esc(msg)}</span>`;
  $toasts.appendChild(t); setTimeout(() => t.remove(), 2800);
}
function renderParent() { if (route() === 'parent') { const sc = document.getElementById('mscroll'); const top = sc ? sc.scrollTop : 0; keepFocus(() => { $view.innerHTML = vParent(); }); } }
function renderSheet(anim = true) {
  const h = document.getElementById('sheetHost'); if (!h) return;
  keepFocus(() => { h.innerHTML = mSheet(); });
  if (!anim) h.querySelectorAll('.sheet-scrim,.sheet').forEach(n => n.style.animation = 'none');
}
function closeSheet() { clearInterval(PS.timer); PS.sheet = null; renderParent(); }
function notifs() {
  const list = NOTIFS.filter(x => x.roles.includes(S.role)), unread = list.filter(x => !x.read).length;
  return `<div class="scrim" data-close><aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="nt-t" style="width:min(400px,100%)"><div class="ov-h"><div class="cell-2"><h2 id="nt-t" class="t-title3">Notifications</h2><small>${unread ? `${unread} non lue${unread > 1 ? 's' : ''}` : 'Tout est lu'}</small></div><div style="display:flex;gap:4px">${unread ? '<button class="btn btn-plain btn-sm" data-act="nReadAll">Tout marquer comme lu</button>' : ''}<button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div></div>
    <div class="list">${list.map(n => `<div class="li"><span class="ico-tile ${n.tone}">${ic(n.i, 16)}</span><div class="grow"><b style="${n.read ? 'font-weight:400;color:var(--text-2)' : ''}">${n.t}</b><small>${n.s}</small></div>${n.read ? '' : `<button class="btn btn-plain btn-sm" data-act="nRead" data-id="${n.id}" aria-label="Marquer comme lu : ${n.t}"><span class="dot-u"></span>Lu</button>`}</div>`).join('')}</div></aside></div>`;
}

/* ---------- Clicks ---------- */
document.addEventListener('click', e => {
  const t = e.target;
  // overlay close
  const c = t.closest('[data-close]');
  if (c && (c.tagName === 'BUTTON' || t === c)) { e.preventDefault(); closeLayer(); return; }
  const pc = t.closest('[data-pclose]');
  if (pc && (pc.tagName === 'BUTTON' || t === pc)) { closeSheet(); return; }
  // journeys set the right role
  const j = t.closest('[data-who]'); if (j && WHO[j.dataset.who]) S.role = WHO[j.dataset.who];
  const st = t.closest('[data-set]'); if (st) S.set = st.dataset.set;
  const tx = t.closest('[data-tx]'); if (tx) { e.preventDefault(); S.pendingTx = tx.dataset.tx; if (route() === 'transactions') render(false); else location.hash = 'transactions'; return; }

  const sg = t.closest('[data-seg]');
  if (sg) {
    const v = sg.dataset.v, n = sg.dataset.seg;
    if (n === 'elst') S.el.st = v; else if (n === 'txst') S.tx.st = v; else if (n === 'age') { S.imp.age = v; } else if (n === 'rfst') S.rf.st = v;
    else if (n === 'sexe') { EN.d.sexe = v; return layer(vEnroll()); }
    else { sg.parentElement.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b === sg)); return; }
    return render(false);
  }

  const p = t.closest('[data-pact]');
  if (p) {
    const a = p.dataset.pact, id = p.dataset.id, v = p.dataset.v;
    if (a === 'tab') { PS.tab = v; PS.child = null; renderParent(); document.getElementById('mscroll').scrollTop = 0; }
    else if (a === 'child') { PS.child = id; renderParent(); document.getElementById('mscroll').scrollTop = 0; }
    else if (a === 'back') { PS.child = null; renderParent(); }
    else if (a === 'pay') { const s = stu(id); PS.pay = { ...PS.pay, sid: id, choice: s.late ? 'late' : 'next', other: '', step: 'form', outcome: null, paid: 0 }; PS.sheet = 'pay'; renderSheet(); }
    else if (a === 'choice') { PS.pay.choice = v; renderSheet(false); if (v === 'other') { const i = document.getElementById('pay-other'); i && i.focus(); } }
    else if (a === 'confirm') { PS.pay.step = 'wait'; renderSheet(false); startTimer(); }
    else if (a === 'out') { payOutcome(v); if (v === 'ok') { renderParent(); } else renderSheet(false); }
    else if (a === 'retry') { PS.pay.step = 'form'; renderSheet(false); }
    else if (a === 'receipt') { if (!(PS.sheet === 'pay' && PS.pay.step === 'ok')) PS.pay.paid = 0; PS.sheet = 'receipt'; renderSheet(); }
    else if (a === 'logout') { location.hash = 'login'; }
    else if (a === 'toastm') toast(p.dataset.msg);
    else if (a === 'pnotifs') { PS.sheet = 'notifs'; renderSheet(); }
    else if (a === 'pnRead') { const n = PNOTIFS.find(x => x.id === p.dataset.id); if (n) n.read = true; renderParent(); document.querySelectorAll('#sheetHost .sheet-scrim,#sheetHost .sheet').forEach(x => x.style.animation = 'none'); }
    else if (a === 'pnReadAll') { PNOTIFS.forEach(x => x.read = true); renderParent(); document.querySelectorAll('#sheetHost .sheet-scrim,#sheetHost .sheet').forEach(x => x.style.animation = 'none'); }
    return;
  }

  const el = t.closest('[data-act]');
  if (!el) return;
  const a = el.dataset.act, id = el.dataset.id;
  switch (a) {
    case 'menu': document.getElementById('side').classList.toggle('open'); break;
    case 'notifs': layer(notifs()); break;
    case 'toast': toast(el.dataset.msg); break;
    case 'copy': { const v = el.dataset.v; const done = () => toast(`Copié : ${v}`); try { navigator.clipboard.writeText(v).then(done, done); } catch (err) { done(); } break; }
    case 'tg': el.setAttribute('aria-checked', el.getAttribute('aria-checked') !== 'true'); break;
    case 'openStudent': layer(vStudentDrawer(id)); break;
    case 'cash': openCash(id); break;
    case 'cashChange': CASH.sid = null; layer(vCash()); break;
    case 'cashLine': { CASH.line = +el.dataset.i; const open = schedule(stu(CASH.sid)).filter(x => x.rest > 0); CASH.amt = f(open[CASH.line].rest); CASH.err = ''; layer(vCash()); break; }
    case 'enroll': EN.step = 1; EN.err = {}; layer(vEnroll()); break;
    case 'enPay': EN.d.pay = el.dataset.v; layer(vEnroll()); break;
    case 'enNext': if (EN.step === 3) { EN.step = 4; layer(vEnroll()); toast('Dossier CEG-26-0151 créé'); } else enNext(); break;
    case 'enBack': EN.step--; EN.err = {}; layer(vEnroll()); break;
    case 'openTx': layer(vTxDrawer(id)); break;
    case 'openRefund': RFUI.refusing = false; RFUI.err = ''; RFUI.motif = ''; layer(vRefundDrawer(id)); break;
    case 'rfRefuse': RFUI.refusing = true; layer(vRefundDrawer(document.querySelector('#rf-t').textContent)); setTimeout(() => { const m = document.getElementById('rf-motif'); m && m.focus(); }, 0); break;
    case 'rfCancel': RFUI.refusing = false; RFUI.err = ''; layer(vRefundDrawer(document.querySelector('#rf-t').textContent)); break;
    case 'rfReject': { if (!RFUI.motif.trim()) { RFUI.err = 'Indiquez le motif du refus.'; layer(vRefundDrawer(id)); break; } const x = REFUNDS.find(z => z.ref === id); x.st = 'rejected'; x.decided = `Refusé : ${RFUI.motif.trim()}`; closeLayer(); render(false); toast('Demande refusée, la comptabilité est prévenue'); break; }
    case 'rfApprove': { const x = REFUNDS.find(z => z.ref === id); x.st = 'approved'; x.decided = 'Approuvé par Denise Ahouansou le 24/11/2026'; closeLayer(); render(false); toast('Remboursement approuvé, la comptabilité est prévenue'); break; }
    case 'rfPay': { const x = REFUNDS.find(z => z.ref === id); x.st = 'done'; x.decided = 'Traité le 24/11/2026'; closeLayer(); render(false); toast(`${x.ref} traité, le parent est prévenu par e-mail`); break; }
    case 'newRefund': layer(vNewRefund()); break;
    case 'setTab': S.set = el.dataset.v; render(false); break;
    case 'enOpt': EN.d.opts[el.dataset.v] = !EN.d.opts[el.dataset.v]; layer(vEnroll()); break;
    case 'enP2': EN.d.p2 = !EN.d.p2; layer(vEnroll()); break;
    case 'rpReset': S.rp = { cls: '', per: 'year' }; render(false); break;
    case 'nRead': { const n = NOTIFS.find(x => x.id === id); if (n) n.read = true; layer(notifs()); render(false); break; }
    case 'nReadAll': NOTIFS.forEach(x => { if (x.roles.includes(S.role)) x.read = true; }); layer(notifs()); render(false); break;
  }
});

/* ---------- Inputs ---------- */
document.addEventListener('input', e => {
  const t = e.target, d = t.dataset;
  if (d.input === 'elq') { S.el.q = t.value; render(false); }
  else if (d.input === 'txq') { S.tx.q = t.value; render(false); }
  else if (d.input === 'impq') { S.imp.q = t.value; render(false); }
  else if (d.input === 'nlq') { S.nl.q = t.value; render(false); }
  else if (d.input === 'cashAmt') { CASH.amt = t.value; if (CASH.err) { CASH.err = ''; layer(vCash()); } }
  else if (d.input === 'cashBy') CASH.by = t.value;
  else if (d.input === 'rfMotif') { RFUI.motif = t.value; }
  else if (d.part != null) { S.parts[+d.part] = t.value.replace(/\D/g, ''); render(false); }
  else if (d.en) { EN.d[d.en] = t.value; if (EN.err[d.en]) { delete EN.err[d.en]; } }
  else if (d.pinput) { PS.pay[d.pinput] = t.value; renderSheet(false); }
});
document.addEventListener('change', e => {
  const t = e.target, d = t.dataset;
  if (d.change === 'txop') { S.tx.op = t.value; render(false); }
  else if (d.change === 'txcls') { S.tx.cls = t.value; render(false); }
  else if (d.change === 'txper') { S.tx.per = t.value; render(false); }
  else if (d.change === 'impcls') { S.imp.cls = t.value; render(false); }
  else if (d.change === 'nlch') { S.nl.ch = t.value; render(false); }
  else if (d.change === 'nlres') { S.nl.res = t.value; render(false); }
  else if (d.change === 'rpcls') { S.rp.cls = t.value; render(false); }
  else if (d.change === 'rpper') { S.rp.per = t.value; render(false); }
  else if (d.change === 'cashStu') { if (t.value) openCash(t.value); }
  else if (d.en) EN.d[d.en] = t.value;
});
document.addEventListener('submit', e => {
  const f = e.target.closest('form[data-submit]'); if (!f) return; e.preventDefault();
  const k = f.dataset.submit;
  if (k === 'cash') submitCash();
  else if (k === 'newRefund') { REFUNDS.unshift({ ref: 'RMB-0043', d: '24/11/2026', s: 's3', amt: 67500, why: 'Paiement en double', detail: 'Le parent a réglé la Tranche 2 par anticipation alors qu’un virement bancaire était déjà en cours.', by: 'Armand Gbaguidi', st: 'pending' }); closeLayer(); S.rf.st = 'pending'; render(false); toast('Demande RMB-0043 transmise à Denise Ahouansou'); }
  else if (k === 'login') {
    const mail = document.getElementById('lg-mail').value.trim().toLowerCase(), pw = document.getElementById('lg-pw').value;
    if (pw !== 'flamboyants-demo') { LG.tries++; const left = 5 - LG.tries; LG.err = left > 0 ? `Adresse e-mail ou mot de passe incorrect. Encore ${left} essai${left > 1 ? 's' : ''} avant un blocage d’une minute.` : 'Trop d’essais incorrects. Réessayez dans une minute.'; render(false); if (left <= 0) setTimeout(() => { LG.tries = 0; LG.err = ''; if (route() === 'login') render(false); }, 60000); return; }
    LG.tries = 0; LG.err = '';
    const roleByMail = { 'direction@lesflamboyants.bj': 'direction', 'compta@lesflamboyants.bj': 'compta', 'secretariat@lesflamboyants.bj': 'secretariat' };
    if (mail === 'mawuli.houenou@gmail.com') { location.hash = 'parent'; return; }
    if (roleByMail[mail]) S.role = roleByMail[mail];
    location.hash = HOME[S.role]; toast(`Bienvenue, ${ROLES[S.role].name.split(' ')[0]}`); }
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { if (PS.sheet && route() === 'parent') return closeSheet(); if ($layer.firstElementChild) return closeLayer(); document.getElementById('side')?.classList.remove('open'); }
  if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('tr[data-act]')) { e.preventDefault(); e.target.click(); }
});
document.getElementById('role').addEventListener('change', e => {
  S.role = e.target.value; closeLayer();
  const r = route();
  if (APP[r] && !can[r](S.role)) location.hash = HOME[S.role]; else render(false);
  toast(`Vue ${ROLES[S.role].title} · ${ROLES[S.role].name}`);
});
window.addEventListener('hashchange', () => render(true));
render(true);
