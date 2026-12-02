/* ===================== Routage, rendu, événements ===================== */
const $view = document.getElementById('view'), $layer = document.getElementById('layer'), $toasts = document.getElementById('toasts');
const APP = { dashboard: vDashboard, eleves: vEleves, encaissement: vEncaissement, transactions: vTransactions, impayes: vImpayes, remboursements: vRefunds, notifications: vNotifLog, parametres: vParametres };
const DOCS = { login: vLogin, parent: vParent, audit: vAudit, 'design-system': vDS, overview: vOverview };
let lastRoute = null;
const route = () => { const r = (location.hash || '').slice(1); return APP[r] || DOCS[r] ? r : 'overview'; };

function keepFocus(fn) {
  const ae = document.activeElement, id = ae && ae.id; let a = null; try { a = ae.selectionStart; } catch (e) { }
  fn();
  const el = id && document.getElementById(id);
  if (el && el !== document.activeElement) { el.focus({ preventScroll: true }); try { if (a != null) el.setSelectionRange(a, a); } catch (e) { } return true; }
  return false;
}
function render(top = true) {
  const r = route();
  if (r !== lastRoute) { closeLayer(); if (lastRoute === 'parent') { clearInterval(PS.timer); PS.sheet = null; } lastRoute = r; top = true; }
  // RequireRole (US-08)
  if (APP[r]) { if (!allowed(r)) { location.replace('#' + ROLES[S.role].home); return; } S.page = r; }
  keepFocus(() => { $view.innerHTML = (APP[r] || DOCS[r])(); });
  const area = APP[r] || r === 'login' ? 'app' : r;
  document.querySelectorAll('.proto-nav a').forEach(a => a.dataset.r === area ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
  document.querySelector('.proto-nav a[data-r=app]').setAttribute('href', '#' + ROLES[S.role].home);
  document.getElementById('roleWrap').hidden = !APP[r];
  document.getElementById('role').value = S.role;
  if (top) window.scrollTo(0, 0);
}
function layer(html) {
  const was = !!$layer.firstElementChild, sc = $layer.querySelector('.ov-b'), y = sc ? sc.scrollTop : 0;
  const kept = keepFocus(() => { $layer.innerHTML = html; });
  if (was) { $layer.querySelectorAll('.scrim,.drawer,.modal').forEach(n => { n.style.animation = 'none'; }); const b = $layer.querySelector('.ov-b'); if (b) b.scrollTop = y; }
  document.documentElement.style.overflow = 'hidden';
  if (!kept) { const d = $layer.querySelector('[role=dialog]'); d.setAttribute('tabindex', '-1'); d.focus({ preventScroll: true }); }
}
function closeLayer() { $layer.innerHTML = ''; document.documentElement.style.overflow = ''; Object.assign(R, { rej: false, txt: '', err: '' }); }
function toast(msg, bad) { const t = document.createElement('div'); t.className = 'toast'; t.innerHTML = `${ic(bad ? 'alert' : 'checkCircle', 16)}<span>${esc(msg)}</span>`; $toasts.appendChild(t); setTimeout(() => t.remove(), 3200); }
function renderSheet(anim = true) { const h = document.getElementById('sheetHost'); if (!h) return; keepFocus(() => { h.innerHTML = mSheet(); }); if (!anim) h.querySelectorAll('.sheet-scrim,.sheet').forEach(n => { n.style.animation = 'none'; }); }
function renderParent() { if (route() === 'parent') { keepFocus(() => { $view.innerHTML = vParent(); }); document.querySelectorAll('#sheetHost .sheet-scrim,#sheetHost .sheet').forEach(n => { n.style.animation = 'none'; }); } }
const closeSheet = () => { clearInterval(PS.timer); PS.sheet = null; renderParent(); };
const vBell = () => `<div class="scrim" data-close><aside class="drawer" style="width:min(400px,100%)" role="dialog" aria-modal="true" aria-labelledby="nt-t"><div class="ov-h"><div class="cell-2"><h2 id="nt-t" class="t-title3">Notifications</h2><small>${unread(S.role)} non lue${unread(S.role) > 1 ? 's' : ''}</small></div><button class="btn btn-icon" data-close aria-label="Fermer">${ic('x')}</button></div><div class="ov-b">${notifList(S.role, 'data-act="read"')}</div></aside></div>`;

const ACT = {
  menu: () => document.getElementById('side').classList.toggle('open'),
  logout: () => { location.hash = 'login'; },
  notifs: () => layer(vBell()),
  read: d => { NOTIFS[S.role][d.i].read = true; render(false); layer(vBell()); },
  toast: d => toast(d.msg),
  page: d => { S[d.grp].pg += Number(d.d); render(false); },
  student: d => layer(vStudent(d.id)), edit: d => startEdit(d.id), enroll: startEnroll,
  goCash: d => { const t = totals(stu(d.id)); Object.assign(C, { sid: d.id, amt: String(t.late || t.rest), err: '', done: null }); closeLayer(); location.hash = 'encaissement'; },
  cashNew: () => { Object.assign(C, { sid: '', amt: '', err: '', done: null }); render(false); },
  wNext, wBack: () => { W.step--; W.err = {}; layer(vEnroll()); },
  payer: d => { W.par.forEach((g, i) => { g.payer = i === Number(d.i); }); layer(vEnroll()); },
  addPar: () => { W.par.push(newParent(false)); layer(vEnroll()); },
  delPar: d => { const g = W.par.splice(Number(d.i), 1)[0]; if (g.payer) W.par[0].payer = true; W.err = {}; layer(vEnroll()); },
  opt: d => { const id = Number(d.id); W.opts = W.opts.includes(id) ? W.opts.filter(x => x !== id) : [...W.opts, id]; layer(vEnroll()); },
  receipt: d => layer(vReceipt(d.id)),
  refund: d => layer(vRefund(d.id)), newRefund: () => { R.f = { pid: '', amt: '', why: '', err: {} }; layer(vNewRefund()); },
  rejOn: d => { R.rej = true; layer(vRefund(d.id)); }, rejOff: d => { Object.assign(R, { rej: false, txt: '', err: '' }); layer(vRefund(d.id)); },
  reject: d => { if (!R.txt.trim()) { R.err = 'Le motif est obligatoire.'; return layer(vRefund(d.id)); } decide(d.id, 'rejected'); },
  approve: d => decide(d.id, 'approved'), process: d => decide(d.id, 'processed'),
  pNew: () => { PF = { ...SETS[S.set].blank(), err: {} }; layer(vForm()); },
  pEdit: d => { const k = SETS[S.set], x = k.list.find(o => o.id === Number(d.id)); PF = { ...(k.open ? k.open(x) : { ...x }), err: {} }; layer(vForm()); },
  pDel: d => delParam(d.id),
  addInst: () => { PF.inst.push({ p: '', d: '' }); layer(vForm()); }, delInst: d => { PF.inst.splice(Number(d.i), 1); PF.err = {}; layer(vForm()); },
};
const PACT = {
  tab: d => { PS.tab = d.v; PS.child = null; renderParent(); }, child: d => { PS.child = d.id; renderParent(); }, back: () => { PS.child = null; renderParent(); },
  logout: () => { location.hash = 'login'; }, notifs: () => { PS.sheet = 'notifs'; renderSheet(); }, read: d => { NOTIFS.guardian[d.i].read = true; renderParent(); },
  toast: d => toast(d.msg), receipt: d => { PS.rec = d.id; PS.sheet = 'receipt'; renderSheet(); },
  pay: d => { openPay(d.id); renderSheet(); }, confirm: confirmPay, out: d => { payOutcome(d.v); renderParent(); }, retry: () => { openPay(PS.pay.sid); renderSheet(false); },
};
const SEG = { rf: v => { S.rf = v; render(false); }, set: v => { S.set = v; render(false); }, sexe: v => { W.sexe = v; layer(vEnroll()); } };
const WHO = { Administrateur: 'admin', Comptable: 'accountant', Secrétariat: 'secretary' };

document.addEventListener('click', e => {
  const t = e.target, c = t.closest('[data-close]');
  if (c && (c.tagName === 'BUTTON' || t === c)) { e.preventDefault(); return closeLayer(); }
  const pc = t.closest('[data-pclose]'); if (pc && (pc.tagName === 'BUTTON' || t === pc)) return closeSheet();
  const who = t.closest('[data-who]'); if (who && WHO[who.dataset.who]) S.role = WHO[who.dataset.who];
  const sg = t.closest('[data-seg]'); if (sg) { const fn = SEG[sg.dataset.seg]; if (fn) fn(sg.dataset.v); else sg.parentElement.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b === sg)); return; }
  const p = t.closest('[data-pact]'); if (p) { PACT[p.dataset.pact](p.dataset); return; }
  const a = t.closest('[data-act]'); if (a && ACT[a.dataset.act]) ACT[a.dataset.act](a.dataset);
});
function onField(e) {
  const t = e.target, d = t.dataset;
  if (d.f) { const [g, k] = d.f.split('.'); S[g][k] = t.value; if ('pg' in S[g]) S[g].pg = 1; render(false); }
  else if (d.c) { if (d.c === 'sid') { const s = t.value && stu(t.value); Object.assign(C, { sid: t.value, amt: s ? String(totals(s).late || totals(s).rest) : '', err: '' }); } else { C.amt = t.value; C.err = ''; } render(false); }
  else if (d.rf) { R.f[d.rf] = t.value; if (d.rf === 'pid') { const p = PAY.find(x => x.id === Number(t.value)); R.f.amt = p ? String(refundable(p)) : ''; R.f.err = {}; layer(vNewRefund()); } }
  else if (d.r) R.txt = t.value;
  else if (d.pinput) PS.pay[d.pinput] = t.value;
  else if (d.w) {
    const k = d.w.split('-');
    if (k[0] === 'w') { if (k[1] === 'par') W.par[k[2]][k[3]] = t.value; else W[k[1]] = t.value; if (d.w === 'w-c') { W.opts = W.opts.filter(id => bareme(levelOf(W.c), id)); layer(vEnroll()); } }
    else if (k[1] === 'inst') { PF.inst[k[2]][k[3]] = t.value; if (k[3] === 'p') layer(vForm()); }
    else PF[k[1]] = t.value;
  }
}
document.addEventListener('input', e => { if (e.target.tagName !== 'SELECT') onField(e); });
document.addEventListener('change', e => { if (e.target.tagName === 'SELECT') onField(e); });
document.addEventListener('submit', e => { const f0 = e.target.closest('form[data-submit]'); if (!f0) return; e.preventDefault(); ({ cash: submitCash, refund: submitRefund, param: submitParam, login: submitLogin })[f0.dataset.submit](); });
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { if (route() === 'parent' && PS.sheet && !(PS.sheet === 'pay' && PS.pay.step === 'wait')) return closeSheet(); if ($layer.firstElementChild) return closeLayer(); const s = document.getElementById('side'); if (s) s.classList.remove('open'); }
  if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('tr[data-act]')) { e.preventDefault(); e.target.click(); }
});
document.getElementById('role').addEventListener('change', e => { S.role = e.target.value; closeLayer(); const r = route(); if (APP[r] && !allowed(r)) location.hash = ROLES[S.role].home; else render(false); });
window.addEventListener('hashchange', () => render(true));
render(true);
