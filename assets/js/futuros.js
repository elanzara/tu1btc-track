/* Trading futuros — bitácora de operaciones (datos guardados en el servidor vía futuros_api.php) */
(function () {
'use strict';

var BOOT = window.FX_BOOT;
if (!BOOT) return;

var CFG = {
  tolerancia: 0.02,   // 2 % de margen antes de marcar una infracción automática
  activos: ['BTCUSDT', 'ETHUSDT', 'SOLUSDT', 'XRPUSDT', 'BNBUSDT', 'DOGEUSDT'],
  uiKey: 'fx_ui_v1'
};
var FLAGS = { risk: 'Riesgo por encima del máximo', maxops: 'Superó el límite diario de operaciones', dayloss: 'Límite de pérdida diaria superado', riskup: 'Aumentó el riesgo después de perder' };
var RES = { WIN: 'Win', LOSS: 'Loss', BE: 'Break even' };
// Setups: los define el admin (S.setups). En cada operación se elige uno o se combinan varios.
var OLD_SETUPS = { MECHA: 'Mecha', ABC: 'ABC', MECHA_ABC: 'Mecha + ABC', OTROS: 'Otros' };   // operaciones de antes de los setups del admin
function setupById(id) { for (var i = 0; i < S.setups.length; i++) if (S.setups[i].id === id) return S.setups[i]; return null; }
function setupNames(t) {
  var n = (t.setups || []).map(function (id) { var s = setupById(id); return s ? s.name : ''; }).filter(Boolean).sort();
  return n.length ? n : t.setup && OLD_SETUPS[t.setup] ? [OLD_SETUPS[t.setup]] : [];
}
var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
var DIAS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
var TABS = [['panel', 'Panel', 'fa-solid fa-table-cells-large'], ['log', 'Bitácora', 'fa-solid fa-list'], ['bal', 'Balance', 'fa-solid fa-calendar-days'], ['plan', 'Mi plan', 'fa-solid fa-sliders']];
var FB = BOOT.feedback;   // mensajes del super admin (null si no corresponde mostrarlos)
if (FB) TABS.push(['fb', 'Feedback', 'fa-regular fa-comments']);
function tabName(x) { return x[1] + (x[0] === 'fb' && FB.n ? ' (' + FB.n + ')' : ''); }

function $(id) { return document.getElementById(id); }

/* ════════ estado ════════ */
var S = BOOT.state;
var UI = { tab: 'panel', filter: 'all' };
try { var u = JSON.parse(localStorage.getItem(CFG.uiKey) || '{}'); if (u.tab) UI.tab = u.tab; if (u.filter) UI.filter = u.filter; if (u.setupBy) UI.setupBy = u.setupBy; } catch (e) {}
// Desde el aviso del super admin: directo a las operaciones fuera del plan
if (BOOT.open === 'out') { UI.tab = 'log'; UI.filter = 'out'; try { history.replaceState(null, '', location.pathname); } catch (e) {} }
function saveUI() { try { localStorage.setItem(CFG.uiKey, JSON.stringify(UI)); } catch (e) {} }

function api(action, data) {
  return fetch(BOOT.api, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': BOOT.csrf, 'Accept': 'application/json' },
    body: JSON.stringify({ action: action, account: S.account, data: data || {} })
  }).then(function (r) {
    return r.json().catch(function () { return { ok: false, errors: ['Respuesta inválida del servidor.'] }; });
  }, function () {
    return { ok: false, errors: ['No se pudo conectar con el servidor. Revisá tu conexión.'] };
  }).then(function (res) {
    if (res.login) { window.location.reload(); }
    if (res.ok && res.state) S = res.state;
    return res;
  });
}

/* ════════ utilidades ════════ */
function r2(n) { return Math.round(n * 100) / 100; }
function pad(n) { return n < 10 ? '0' + n : String(n); }
function pl(n, a, b) { return n === 1 ? a : b; }
function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
function noDot(t) { return String(t || '').trim().replace(/\.$/, ''); }
function nf(n, d) { return Math.abs(n).toLocaleString('es-AR', { minimumFractionDigits: d, maximumFractionDigits: d }); }
function usd(n, d) { return (n < -0.004 ? '−' : '') + nf(n, d == null ? 2 : d); }
function usdS(n, d) { return (n > 0.004 ? '+' : n < -0.004 ? '−' : '') + nf(n, d == null ? 2 : d); }
function pc(n, d) { return (n < 0 ? '−' : '') + nf(n, d == null ? 1 : d) + '%'; }
function pcS(n, d) { return (n > 0.004 ? '+' : n < -0.004 ? '−' : '') + nf(n, d == null ? 1 : d) + '%'; }
function cls(n) { return n > 0.004 ? 'up' : n < -0.004 ? 'dn' : ''; }
function U(html) { return html + ' <small>USDT</small>'; }
// Acepta "1.234,56", "1,234.56", "15,5", "15.5", "1.500" (= 1500)
function num(v) {
  if (v === '' || v == null) return NaN;
  if (typeof v === 'number') return v;
  var t = String(v).trim().replace(/usdt|usd|[\s$%x]/gi, '');
  if (!t) return NaN;
  var neg = /^[-−]/.test(t); t = t.replace(/^[-−]/, '');
  var lc = t.lastIndexOf(','), ld = t.lastIndexOf('.');
  if (lc > -1 && ld > -1) t = lc > ld ? t.split('.').join('').replace(',', '.') : t.split(',').join('');
  else if (lc > -1 || ld > -1) {
    var parts = t.split(lc > -1 ? ',' : '.'), last = parts[parts.length - 1], head = parts[0];
    t = (parts.length > 2 || (last.length === 3 && head.length >= 1 && head.length <= 3 && head !== '0')) ? parts.join('') : parts.join('.');
  }
  if (!/^\d+(\.\d+)?$/.test(t)) return NaN;
  var n = Number(t);
  return isFinite(n) ? (neg ? -n : n) : NaN;
}
// Precio de un activo: un solo punto o coma siempre es el decimal ("2.345" = 2,345). El resto, como num().
function priceTxt(v) { return String(v == null ? '' : v).replace(/usdt|usd|[\s$%x]/gi, ''); }
function numP(v) { var t = priceTxt(v); return /^\d+[.,]\d+$/.test(t) ? Number(t.replace(',', '.')) : num(v); }
// "60.000" puede haber querido decir sesenta mil: se avisa cómo se lee
function priceHint(v) {
  var t = priceTxt(v); if (!/^[1-9]\d{0,2}[.,]\d{3}$/.test(t)) return '';
  return 'Se lee como <b>' + esc(t.replace('.', ',')) + '</b>. Si son miles, escribí <b>' + t.replace(/[.,]/, '') + '</b>, sin separador.';
}
function dkey(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
function todayKey() { return dkey(new Date()); }
function dtLocal(ts) { var d = new Date(ts); return dkey(d) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
function fdate(k) { var p = String(k).split('-'); return +p[2] + ' ' + MES[+p[1] - 1]; }
function wday(k) { var p = k.split('-'); return DIAS[new Date(+p[0], +p[1] - 1, +p[2]).getDay()]; }
function fdt(ts) { var d = new Date(ts); return d.getDate() + ' ' + MES[d.getMonth()] + ' · ' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
function fts(ts) { var d = new Date(ts); return d.getDate() + ' ' + MES[d.getMonth()] + ' ' + d.getFullYear() + ', ' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }

/* ════════ plan (con versiones) ════════ */
function hasPlan() { return S.plans && S.plans.length > 0; }
var NEWACC = false;   // creando una bitácora nueva (se muestra la configuración inicial)
function account() { for (var i = 0; i < S.accounts.length; i++) if (S.accounts[i].id === S.account) return S.accounts[i]; return null; }
function accName() { var a = account(); return a ? a.name : 'Trading futuros'; }
function plan() { return S.plans[S.plans.length - 1]; }
function planAt(ts) { var v = S.plans, p = v[0]; for (var i = 0; i < v.length; i++) if (v[i].from <= ts) p = v[i]; return p; }
function autoRule(pv, k) { for (var i = 0; i < pv.rules.length; i++) if (pv.rules[i].auto === k) return pv.rules[i]; return null; }
function ruleById(pv, id) { for (var i = 0; i < pv.rules.length; i++) if (pv.rules[i].id === id) return pv.rules[i]; return null; }

/* ════════ cálculo ════════ */
// Volumen nocional = margen × apalancamiento.
function tradeVol(t) { return t.margin > 0 && t.lev > 0 ? r2(t.margin * t.lev) : 0; }

function evaluate(extra) {
  var P0 = S.plans[0], cap = P0.capital, peak = cap, dd = 0, ddPct = 0, days = {}, prev = null, list = [], byId = {}, tol = 1 + CFG.tolerancia;
  var arr = S.trades.filter(function (t) { return !extra || t.id !== extra.id; });
  if (extra) arr.push(extra);
  arr.sort(function (a, b) { return a.ts - b.ts || a.created - b.created || a.id - b.id; });
  arr.forEach(function (t, i) {
    var date = t.dt.slice(0, 10), pv = planAt(t.ts), ds = days[date] || (days[date] = { n: 0, pnl: 0, cap0: cap, vol: 0, w: 0, l: 0 }), vol = tradeVol(t);
    var ref = t.capRef > 0 ? t.capRef : cap, maxRisk = ref * pv.riskPct / 100, lim = ds.cap0 * pv.maxLossPct / 100, f = [];
    var has = function (k) { return !!autoRule(pv, k); };
    if (has('risk') && t.riskUsd > maxRisk * tol + 0.005) f.push('risk');
    if (has('maxops') && ds.n + 1 > pv.maxOps) f.push('maxops');
    if (has('dayloss') && lim > 0 && (-ds.pnl >= lim - 0.005 || -(ds.pnl + t.pnl) > lim * tol + 0.005)) f.push('dayloss');
    // Tras una pérdida se puede volver a arriesgar hasta el máximo del plan: solo es infracción si subió el riesgo y además pasó ese máximo
    if (has('riskup') && prev && prev.result === 'LOSS' && t.riskUsd > prev.riskUsd * tol + 0.005 && t.riskUsd > maxRisk * tol + 0.005) f.push('riskup');
    if (t.plan === false) f.push('self');
    var e = { t: t, date: date, num: i + 1, pv: pv, capBefore: cap, ref: ref, maxRisk: maxRisk, riskPct: ref > 0 ? t.riskUsd / ref * 100 : 0, vol: vol, flags: f, inPlan: !f.length, dayN: ds.n + 1, dayLim: lim };
    cap = r2(cap + t.pnl); e.capAfter = cap;
    if (cap > peak) peak = cap;
    if (peak - cap > dd + 0.001) { dd = r2(peak - cap); ddPct = peak > 0 ? dd / peak * 100 : 0; }
    ds.n++; ds.pnl = r2(ds.pnl + t.pnl); ds.vol += vol; if (t.result === 'WIN') ds.w++; if (t.result === 'LOSS') ds.l++;
    list.push(e); byId[t.id] = e; prev = t;
  });
  return { list: list, byId: byId, initial: P0.capital, capital: cap, dd: dd, ddPct: ddPct, days: days };
}
function errorsOf(e) {
  var set = {};
  e.flags.forEach(function (k) { if (k === 'self') return; var r = autoRule(e.pv, k); set[r ? noDot(r.text) : FLAGS[k]] = 1; });
  if (e.t.plan === false) (e.t.broken || []).forEach(function (id) { var r = ruleById(e.pv, id); if (r) set[noDot(r.text)] = 1; });
  var k = Object.keys(set);
  if (!k.length && e.t.plan === false) k = ['No cumplió el plan (sin especificar)'];
  return k;
}
function stats(L) {
  var s = { n: L.length, w: 0, l: 0, be: 0, pnl: 0, gw: 0, gl: 0, vol: 0, inPlan: 0, rsum: 0, errs: {} };
  L.forEach(function (e) {
    var t = e.t;
    if (t.result === 'WIN') s.w++; else if (t.result === 'LOSS') s.l++; else s.be++;
    s.pnl += t.pnl; if (t.pnl > 0) s.gw += t.pnl; else s.gl -= t.pnl;
    s.vol += e.vol;
    if (e.inPlan) s.inPlan++;
    s.rsum += e.riskPct;
    errorsOf(e).forEach(function (x) { s.errs[x] = (s.errs[x] || 0) + 1; });
  });
  s.pnl = r2(s.pnl); s.vol = r2(s.vol);
  s.wr = s.w + s.l ? s.w / (s.w + s.l) * 100 : null;
  s.cmp = s.n ? s.inPlan / s.n * 100 : null;
  s.avgRisk = s.n ? s.rsum / s.n : null;
  // R de cada operación = P&L ÷ riesgo que permitía el plan en ese momento (+3R = ganó 3 veces ese riesgo)
  var rw = [], rl = [], rAll = [];
  L.forEach(function (e) {
    var t = e.t; if (!(e.maxRisk > 0)) return;
    var r = t.pnl / e.maxRisk; rAll.push(r);
    if (t.result === 'WIN' && r > 0) rw.push(r); else if (t.result === 'LOSS' && r < 0) rl.push(-r);
  });
  function avg(a) { return a.length ? a.reduce(function (x, y) { return x + y; }, 0) / a.length : null; }
  s.avgWinR = avg(rw); s.avgLossR = avg(rl);
  // R:R real = promedio R ganadoras ÷ promedio R perdedoras
  s.rr = s.avgWinR != null && s.avgLossR > 0 ? s.avgWinR / s.avgLossR : null;
  // Expectativa = promedio de R de todas las operaciones
  s.exp = avg(rAll);
  s.avgPnl = s.n ? s.pnl / s.n : null;
  s.errList = Object.keys(s.errs).map(function (k) { return { label: k, n: s.errs[k] }; }).sort(function (a, b) { return b.n - a.n; });
  return s;
}

/* ════════ navegación ════════ */
function render() {
  var on = hasPlan() && !NEWACC;
  $('fx-top').hidden = !on; $('fx-bnav').hidden = !on;
  $('fx-acc-n').textContent = accName();
  ['ob', 'panel', 'log', 'bal', 'plan', 'fb'].forEach(function (k) { $('fx-v-' + k).hidden = true; });
  if (!on) { $('fx-v-ob').hidden = false; renderOb(); return; }
  if (!TABS.some(function (x) { return x[0] === UI.tab; })) UI.tab = 'panel';
  var tab = UI.tab, E = evaluate(), s = stats(E.list);
  $('fx-cap').innerHTML = usd(E.capital) + '<small>USDT</small>';
  $('fx-day').textContent = 'Hoy · ' + wday(todayKey()) + ' ' + fdate(todayKey());
  $('fx-tabs').innerHTML = TABS.map(function (x) { return '<button type="button" class="' + (tab === x[0] ? 'on' : '') + (x[0] === 'fb' && FB.n ? ' new' : '') + '" data-act="tab" data-v="' + x[0] + '"' + (tab === x[0] ? ' aria-current="page"' : '') + '>' + tabName(x) + '</button>'; }).join('');
  var bn = [TABS[0], TABS[1], ['__fab']].concat(TABS.slice(2));
  $('fx-bnav').innerHTML = bn.map(function (x) { return x[0] === '__fab' ? '<button type="button" class="fab" data-act="new" aria-label="Registrar operación"><span><i class="fa-solid fa-plus"></i></span></button>' : '<button type="button" class="' + (tab === x[0] ? 'on' : '') + (x[0] === 'fb' && FB.n ? ' new' : '') + '" data-act="tab" data-v="' + x[0] + '"><i class="' + x[2] + '"></i>' + tabName(x) + '</button>'; }).join('');
  var v = $('fx-v-' + tab); v.hidden = false;
  if (tab === 'panel') renderPanel(v, E, s);
  else if (tab === 'log') renderLog(v, E);
  else if (tab === 'bal') renderBal(v, E);
  else if (tab === 'fb') renderFb(v);
  else renderPlan(v);
}
function go(tab) { UI.tab = tab; saveUI(); PD = null; render(); window.scrollTo(0, 0); }
function head(k, h1, p, actions) { return '<div class="fx-head"><div><span class="fx-pill"><i></i>' + k + '</span><h1>' + h1 + '</h1>' + (p ? '<p>' + p + '</p>' : '') + '</div>' + (actions ? '<div class="fx-head-a">' + actions + '</div>' : '') + '</div>'; }
function kpi(k, v, sm, c) { return '<div class="fx-kpi' + (c ? ' ' + c : '') + '"><span>' + k + '</span><b>' + v + '</b><small>' + sm + '</small></div>'; }
function bgWrap(html) { return html; }
var BTN_NEW = '<button type="button" class="fx-btn" data-act="new"><i class="fa-solid fa-plus"></i>Registrar operación</button>';

/* ── bienvenida (configuración inicial del plan) ── */
var PD = null;   // borrador del plan
function newPD(base) {
  var b = base || null;
  return { name: b ? '' : (S.accounts.length ? '' : 'Mi cuenta'), capital: b ? String(b.capital).replace('.', ',') : '', riskPct: b ? String(b.riskPct).replace('.', ',') : '1', maxOps: b ? String(b.maxOps) : '5',
    maxLossPct: b ? String(b.maxLossPct).replace('.', ',') : '3', note: '', rules: JSON.parse(JSON.stringify(b ? b.rules : BOOT.rules)) };
}
function renderOb() {
  if (!PD) PD = newPD(null);
  var back = NEWACC && hasPlan()
    ? '<button type="button" class="fx-link" data-act="acc-cancel"><i class="fa-solid fa-arrow-left"></i> Volver a ' + esc(accName()) + '</button>'
    : '<a class="fx-link" href="' + esc(BOOT.back) + '" style="text-decoration:none"><i class="fa-solid fa-arrow-left"></i> Mercado Crypto</a>';
  $('fx-v-ob').innerHTML = bgWrap('<div class="fx-ob">' +
    '<div>' + back +
    '<div style="margin-top:22px"><span class="fx-pill"><i></i>Mercado Crypto · Futuros</span></div>' +
    (NEWACC ? '<h1 class="fx-h1">Nueva <span class="gt">bitácora</span></h1>' +
      '<p class="fx-lead">Cada bitácora tiene su propio capital, plan de riesgo y operaciones. Ideal para separar, por ejemplo, un reto de una cuenta real.</p>'
    : '<h1 class="fx-h1">Trading <span class="gt">futuros</span></h1>' +
      '<p class="fx-lead">Tu bitácora de trading: registrá cada operación de futuros, medí tu disciplina contra tu plan de riesgo y seguí la evolución de tu capital.</p>') +
    '<ol class="fx-steps"><li><b>1</b><div><h4>Definí tu plan</h4><p>Riesgo por operación, límite diario de operaciones y pérdida máxima del día.</p></div></li>' +
    '<li><b>2</b><div><h4>Registrá cada operación</h4><p>El volumen nocional, el P&amp;L y el cumplimiento se calculan solos.</p></div></li>' +
    '<li><b>3</b><div><h4>Medí tu disciplina</h4><p>Cada operación se revisa contra tu plan y queda marcada si lo rompe.</p></div></li></ol></div>' +
    '<div class="fx-card g"><span class="fx-k gd">Antes de empezar</span><h2 style="font-size:26px;margin:6px 0 4px">Configurá tu plan</h2><p class="fx-note" style="margin-bottom:16px">Tu plan es la referencia contra la que se revisa cada operación. Podés ajustarlo después: los cambios quedan en el historial.</p>' +
    planFormHTML(false) +
    '<div class="fx-err" id="fx-pf-err" style="margin-top:14px" hidden></div>' +
    '<div style="margin-top:16px"><button type="button" class="fx-btn full" data-act="plan-review">Revisar y activar mi plan</button></div></div>' +
  '</div>');
  $('fx-pf-prev').innerHTML = planPreviewHTML();
}
function planFormHTML(isEdit) {
  function inp(k, lab, unit, extra, help) { return '<div class="fx-fld"><label for="pf-' + k + '">' + lab + '</label><div class="fx-in"><input id="pf-' + k + '" data-pf="' + k + '" value="' + esc(PD[k]) + '" autocomplete="off" ' + (extra || '') + '/>' + (unit ? '<span>' + unit + '</span>' : '') + '</div>' + (help ? '<small>' + help + '</small>' : '') + '</div>'; }
  return '<div class="fx-form">' +
    (isEdit ? '' : '<div class="fx-fsec">Bitácora</div>' + inp('name', 'Nombre', '', 'maxlength="60" placeholder="Ej: Cuenta real, Reto 20 → 500"', 'Para distinguirla si llevás más de una gestión de riesgo.')) +
    '<div class="fx-fsec">Capital</div>' +
    inp('capital', 'Capital inicial', 'USDT', 'inputmode="decimal" placeholder="Ej: 1.000"' + (isEdit ? ' disabled' : ''), isEdit ? 'Fijo: es la base de todas tus métricas.' : 'El saldo de tu cuenta de futuros al empezar.') +
    '<div class="fx-fsec">Gestión del riesgo</div>' +
    '<div class="fx-f3">' + inp('riskPct', 'Riesgo máx. por operación', '%', 'inputmode="decimal"') + inp('maxOps', 'Máx. operaciones diarias', 'ops', 'inputmode="numeric"') + inp('maxLossPct', 'Pérdida máxima diaria', '%', 'inputmode="decimal"') + '</div>' +
    (isEdit ? inp('note', 'Motivo del cambio', '', 'maxlength="160" placeholder="Opcional"') : '') +
    '<div class="fx-fsec">Reglas personales del plan</div>' +
    '<p class="fx-note">Las marcadas como <span class="fx-auto">Auto</span> se verifican solas con tus registros. Podés editarlas, quitarlas o agregar las tuyas.</p>' +
    '<ul class="fx-rules" id="fx-pf-rules">' + rulesEdHTML() + '</ul>' +
    '<button type="button" class="fx-link" data-act="pf-add" style="align-self:flex-start">+ Agregar regla</button>' +
    '<div class="fx-prev" id="fx-pf-prev"></div>' +
  '</div>';
}
function rulesEdHTML() {
  return PD.rules.map(function (r, i) {
    return '<li><div class="fx-in"><input data-pr="' + i + '" value="' + esc(r.text) + '" maxlength="120" placeholder="Escribí la regla" aria-label="Regla ' + (i + 1) + '"/>' + (r.auto ? '<span class="fx-auto">Auto</span>' : '') + '</div><button type="button" class="fx-x del" data-act="pf-del" data-i="' + i + '" aria-label="Quitar regla ' + (i + 1) + '">✕</button></li>';
  }).join('');
}
function readPD() {
  return { name: String(PD.name || '').trim(), capital: num(PD.capital), riskPct: num(PD.riskPct), maxOps: parseInt(PD.maxOps, 10), maxLossPct: num(PD.maxLossPct), note: PD.note,
    rules: PD.rules.map(function (r) { return { id: r.id, text: String(r.text || '').trim(), auto: r.auto || null }; }).filter(function (r) { return r.text; }) };
}
function planErrors(c, isEdit) {
  var e = [];
  if (!isEdit) {
    if (!c.name) e.push('Poné un nombre a la bitácora (ej. "Cuenta real" o "Reto 20 → 500").');
    else if (S.accounts.some(function (a) { return a.name.toLowerCase() === c.name.toLowerCase(); })) e.push('Ya tenés una bitácora con ese nombre.');
  }
  if (!(c.capital > 0)) e.push('Ingresá tu capital inicial en USDT (mayor que 0).');
  if (!(c.riskPct > 0 && c.riskPct <= 100)) e.push('El riesgo máximo por operación debe estar entre 0 y 100%.');
  if (!(c.maxOps >= 1 && c.maxOps <= 100)) e.push('El máximo de operaciones diarias debe estar entre 1 y 100.');
  if (!(c.maxLossPct > 0 && c.maxLossPct <= 100)) e.push('La pérdida máxima diaria debe estar entre 0 y 100%.');
  if (c.maxLossPct > 0 && c.riskPct > 0 && c.maxLossPct < c.riskPct) e.push('La pérdida máxima diaria no puede ser menor que el riesgo de una sola operación.');
  if (!c.rules.length) e.push('Dejá al menos una regla en tu plan.');
  return e;
}
function planPreviewHTML() {
  var c = readPD(), cap = c.capital > 0 ? c.capital : 0;
  function cell(k, v, sm) { return '<div><small>' + k + '</small><b>' + v + '</b>' + (sm ? '<small>' + sm + '</small>' : '') + '</div>'; }
  return '<span class="fx-k gd">Vista previa del plan</span>' +
    '<div class="fx-prev-g">' + cell('Capital', cap ? usd(cap, 0) + ' USDT' : '—', 'inicial') +
    cell('Riesgo máx.', c.riskPct > 0 ? pc(c.riskPct, 2) : '—', cap && c.riskPct > 0 ? '= ' + usd(cap * c.riskPct / 100) + ' USDT' : '') +
    cell('Ops por día', c.maxOps >= 1 ? c.maxOps : '—', 'máximo') +
    cell('Pérdida diaria', c.maxLossPct > 0 ? pc(c.maxLossPct, 2) : '—', cap && c.maxLossPct > 0 ? '= ' + usd(cap * c.maxLossPct / 100) + ' USDT' : '') +
    cell('Reglas', c.rules.length, c.rules.filter(function (r) { return r.auto; }).length + ' automáticas') +
    cell('Estrategia', 'Futuros', 'Crypto') + '</div>';
}
function planReview(isEdit) {
  var c = readPD(), e = planErrors(c, isEdit), er = $('fx-pf-err');
  if (e.length) { er.innerHTML = e.map(esc).join('<br>'); er.hidden = false; er.scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
  er.hidden = true;
  openModal('<span class="fx-k gd">' + (isEdit ? 'Nueva versión del plan' : 'Revisá tu plan') + '</span><h3>' + (isEdit ? esc(accName()) + ' · Plan v' + (S.plans.length + 1) : esc(c.name)) + '</h3>' +
    '<p>' + (isEdit ? 'Los cambios aplican a las operaciones que registres desde ahora. Las anteriores se siguen revisando con el plan que estaba activo.' : 'Esto es lo que se revisará en cada operación. Mantené estos límites visibles: ninguna meta justifica arriesgar más.') + '</p>' +
    '<div class="fx-prev" style="margin-top:16px">' + planPreviewHTML() + '</div>' +
    '<ul style="margin-top:14px">' + c.rules.map(function (r, i) { return '<li class="fx-kv"><span>' + (i + 1) + '. ' + esc(r.text) + '</span>' + (r.auto ? '<b><span class="fx-auto">Auto</span></b>' : '') + '</li>'; }).join('') + '</ul>' +
    '<div class="fx-err" id="fx-m-err" style="margin-top:14px" hidden></div>' +
    '<div class="fx-mbtns"><button type="button" class="fx-btn ghost sm" data-act="mclose">Volver a editar</button><button type="button" class="fx-btn sm" data-act="plan-activate" data-edit="' + (isEdit ? 1 : 0) + '">' + (isEdit ? 'Guardar cambios' : 'Activar plan') + '</button></div>');
}
function planActivate(btn, isEdit) {
  var c = readPD();
  btn.disabled = true;
  api('plan_save', { create: !isEdit, name: c.name, capital: PD.capital, riskPct: PD.riskPct, maxOps: PD.maxOps, maxLossPct: PD.maxLossPct, note: c.note, rules: c.rules }).then(function (res) {
    btn.disabled = false;
    if (!res.ok) { var x = $('fx-m-err'); x.innerHTML = (res.errors || []).map(esc).join('<br>'); x.hidden = false; return; }
    PD = null; C = null; NEWACC = false; if (!isEdit) BAL = null; closeModal(); UI.tab = isEdit ? 'plan' : 'panel'; UI.filter = 'all'; saveUI(); render(); window.scrollTo(0, 0);
    toast(isEdit ? 'Plan actualizado' : 'Bitácora «' + accName() + '» creada', isEdit ? 'Versión ' + S.plans.length + ' guardada.' : 'Registrá cada operación apenas la cierres.');
  });
}

/* ── bitácoras: elegir, crear, renombrar, eliminar ── */
function openAccounts() {
  openModal('<span class="fx-k gd">Trading futuros</span><h3>Tus bitácoras</h3>' +
    '<p>Cada bitácora tiene su propio capital, plan de riesgo y operaciones.</p>' +
    '<div class="fx-accl">' + S.accounts.map(function (a) {
      var on = a.id === S.account, pnl = a.capital - a.initial;
      return '<div class="fx-acci' + (on ? ' on' : '') + '">' +
        '<button type="button" class="fx-acci-m" data-act="acc-go" data-id="' + a.id + '"' + (on ? ' aria-current="true"' : '') + '><b>' + esc(a.name) + (on ? '<em>Abierta</em>' : '') + '</b>' +
        '<small>' + usd(a.capital) + ' USDT · <span class="' + cls(pnl) + '">' + usdS(pnl) + '</span> · ' + a.n + ' ' + pl(a.n, 'operación', 'operaciones') + '</small></button>' +
        '<button type="button" class="fx-x" data-act="acc-ren" data-id="' + a.id + '" title="Renombrar" aria-label="Renombrar ' + esc(a.name) + '"><i class="fa-solid fa-pen"></i></button>' +
        '<button type="button" class="fx-x del" data-act="acc-del" data-id="' + a.id + '" title="Eliminar" aria-label="Eliminar ' + esc(a.name) + '"><i class="fa-solid fa-trash"></i></button></div>';
    }).join('') + '</div>' +
    '<div class="fx-mbtns"><button type="button" class="fx-btn ghost sm" data-act="mclose">Cerrar</button><button type="button" class="fx-btn sm" data-act="acc-new"><i class="fa-solid fa-plus"></i>Nueva bitácora</button></div>');
}
function accById(id) { for (var i = 0; i < S.accounts.length; i++) if (S.accounts[i].id === id) return S.accounts[i]; return null; }
function afterSwitch() { PD = null; C = null; NEWACC = false; BAL = null; UI.filter = 'all'; if (UI.tab !== 'plan' && UI.tab !== 'log' && UI.tab !== 'bal') UI.tab = 'panel'; saveUI(); render(); window.scrollTo(0, 0); }
function switchAccount(id) {
  if (id === S.account) { closeModal(); return; }
  api('account_select', { id: id }).then(function (res) {
    if (!res.ok) { toast('No se pudo abrir la bitácora', (res.errors || []).join(' '), 'd'); return; }
    closeModal(); afterSwitch(); toast('Bitácora «' + accName() + '»', 'Capital actual: ' + usd(account().capital) + ' USDT.');
  });
}
function newAccount() { closeModal(); NEWACC = true; PD = null; render(); window.scrollTo(0, 0); }
function renameAccount(id) {
  var a = accById(id); if (!a) return;
  openModal('<span class="fx-k gd">Renombrar bitácora</span><h3>' + esc(a.name) + '</h3>' +
    '<div class="fx-fld" style="margin-top:14px"><label for="fx-acc-in">Nuevo nombre</label><div class="fx-in"><input id="fx-acc-in" maxlength="60" value="' + esc(a.name) + '" autocomplete="off"/></div></div>' +
    '<div class="fx-err" id="fx-m-err" style="margin-top:14px" hidden></div>' +
    '<div class="fx-mbtns"><button type="button" class="fx-btn ghost sm" data-act="acc">Volver</button><button type="button" class="fx-btn sm" data-act="acc-ren-ok" data-id="' + id + '">Guardar</button></div>');
  var i = $('fx-acc-in'); i.focus(); i.select();
}
function renameAccountOk(btn, id) {
  btn.disabled = true;
  api('account_rename', { id: id, name: $('fx-acc-in').value }).then(function (res) {
    btn.disabled = false;
    if (!res.ok) { var x = $('fx-m-err'); x.innerHTML = (res.errors || []).map(esc).join('<br>'); x.hidden = false; return; }
    render(); openAccounts(); toast('Bitácora renombrada', '');
  });
}
function deleteAccount(id) {
  var a = accById(id); if (!a) return;
  confirmBox({ k: 'Eliminar bitácora', title: '¿Eliminar «' + a.name + '»?', yes: 'Eliminar bitácora', danger: true,
    text: 'Se borran su plan y ' + (a.n ? 'sus ' + a.n + ' ' + pl(a.n, 'operación', 'operaciones') : 'su historial') + '. Tus otras bitácoras no se tocan. No se puede deshacer.',
    onYes: function () {
      return api('account_delete', { id: id }).then(function (res) {
        if (!res.ok) { toast('No se pudo eliminar', (res.errors || []).join(' '), 'd'); return; }
        afterSwitch(); toast('Bitácora eliminada', S.accounts.length ? 'Abierta: «' + accName() + '».' : 'Creá una nueva para seguir registrando.');
      });
    } });
}

/* ── panel principal ── */
function riskState(E) {
  var p = plan(), tk = todayKey(), d = E.days[tk] || { n: 0, pnl: 0, cap0: E.capital }, lim = d.cap0 * p.maxLossPct / 100, lossUsed = Math.max(0, -d.pnl);
  var st = d.n >= p.maxOps || (lim > 0 && lossUsed >= lim - 0.005) ? 'd' : d.n === p.maxOps - 1 || (lim > 0 && lossUsed >= lim * 0.7) ? 'w' : 'ok';
  return { p: p, d: d, lim: lim, lossUsed: lossUsed, st: st, txt: st === 'd' ? 'Límite diario alcanzado: no operes más hoy' : st === 'w' ? 'Cerca de tu límite diario' : 'Dentro de tus límites' };
}
/* Riesgo para el próximo trade: % del plan sobre el capital actual, sin pasar lo que queda de la pérdida máxima
   del día (límites de Mi plan, valen siempre).
   La pérdida usada es el resultado neto del día: si después de perder ganás, recuperás margen. */
function nextRisk(E) {
  E = E || evaluate();
  var p = plan(), rs = riskState(E), base = r2(E.capital * p.riskPct / 100), amt = base, why = '', stop = '';
  var left = r2(Math.max(0, rs.lim - rs.lossUsed)), opsLeft = Math.max(0, p.maxOps - rs.d.n);
  if (left < amt) { amt = left; why = 'Es lo que te queda de tu pérdida máxima de hoy.'; }
  if (!(base > 0)) stop = 'Tu capital actual es 0 o negativo.';
  else if (left <= 0.004) stop = 'Llegaste a tu pérdida máxima del día (' + nf(rs.lim, 2) + ' USDT).';
  else if (!opsLeft) stop = 'Ya hiciste ' + rs.d.n + ' de ' + p.maxOps + ' ' + pl(p.maxOps, 'operación permitida', 'operaciones permitidas') + ' por día.';
  return { amt: r2(Math.max(0, amt)), base: base, pct: p.riskPct, cap: E.capital, why: why, stop: stop, tomorrow: base, left: left, lim: rs.lim, lossPct: p.maxLossPct, used: rs.lossUsed, ops: rs.d.n, maxOps: p.maxOps, opsLeft: opsLeft };
}
function nextRiskHTML(E) {
  var n = nextRisk(E), cut = !n.stop && n.amt < n.base - 0.004;
  function day(lab, val, sub, frac) { return '<div><span>' + lab + '</span><b>' + val + '</b><div class="fx-bar ' + (frac >= 1 ? 'd' : frac >= 0.7 ? 'w' : '') + '"><i style="width:' + Math.round(Math.max(0, Math.min(1, frac)) * 100) + '%"></i></div><small>' + sub + '</small></div>'; }
  return '<div class="fx-nr' + (n.stop ? ' stop' : cut ? ' cut' : '') + '">' +
    '<div class="fx-nr-m"><span class="fx-k gd">Riesgo para tu próximo trade</span>' +
      (n.stop ? (n.base > 0 ? '<b class="fx-nr-v">Hoy no podés operar más, alcanzaste el límite diario</b><p>' + esc(n.stop) + ' Mañana podés volver a operar con ' + nf(n.tomorrow, 2) + ' USDT de riesgo.</p>'
          : '<b class="fx-nr-v">No podés operar</b><p>' + esc(n.stop) + '</p>')
        : '<b class="fx-nr-v">' + nf(n.amt, 2) + ' <small>USDT</small></b>' +
          '<p>' + (cut ? esc(n.why) + ' Tu riesgo normal es ' + nf(n.base, 2) + ' USDT (' + pc(n.pct, 2) + ' de tu capital).' : 'Riesgo máximo por operación: ' + pc(n.pct, 2) + ' de tu capital actual (' + usd(n.cap) + ' USDT), según tu plan.') + '</p>') +
    '</div><div class="fx-nr-a"><button type="button" class="fx-btn ghost sm" data-act="calc"><i class="fa-solid fa-calculator"></i>Calcular palanca</button>' + BTN_NEW.replace('fx-btn"', 'fx-btn sm"') + '</div>' +
    (n.base > 0 ? '<div class="fx-nr-d">' +
      day('Hoy todavía podés arriesgar', nf(n.left, 2) + ' <em>de ' + nf(n.lim, 2) + ' USDT</em>', 'Pérdida máxima por día: ' + pc(n.lossPct, 2) + ' de tu capital. ' + (n.used > 0.004 ? 'Ya usaste ' + nf(n.used, 2) + ' USDT' : 'Todavía no usaste nada'), n.lim > 0 ? n.used / n.lim : 0) +
      day('Operaciones que podés tomar máximo por día', n.maxOps, n.ops ? 'Hoy ya hiciste ' + n.ops + (n.opsLeft ? ', te ' + pl(n.opsLeft, 'queda ', 'quedan ') + n.opsLeft : ', no te quedan más') : 'Todavía no operaste hoy', n.ops / n.maxOps) +
      '<button type="button" class="fx-link" data-act="tab" data-v="plan">Cambiar límites en Mi plan</button></div>' : '') + '</div>';
}
function renderPanel(v, E, s) {
  var p = plan(), rs = riskState(E), first = String(BOOT.nombre || '').split(' ')[0];
  var h = head('Panel · ' + esc(accName()), 'Hola, <span class="gt">' + esc(first) + '</span>', 'Plan v' + S.plans.length + ' · riesgo máx. ' + pc(p.riskPct, 2) + ' por operación · ' + p.maxOps + ' operaciones por día · pérdida diaria máx. ' + pc(p.maxLossPct, 2),
    s.n ? '<button type="button" class="fx-btn ghost sm" data-act="share"><i class="fa-solid fa-share-nodes"></i>Compartir track record</button>' : '');
  var fb = FB && FB.n ? FB.items.filter(function (f) { return f.unread; })[0] : null;
  if (fb) h += '<button type="button" class="fx-fb" data-act="tab" data-v="fb"><span class="fx-fb-i"><i class="fa-regular fa-comments"></i></span><span class="fx-fb-b"><span class="fx-k gd">Nuevo feedback' + (FB.n > 1 ? ' · ' + FB.n + ' sin leer' : '') + ' · ' + esc(fb.author) + ' · ' + fdt(fb.at) + '</span><span class="fx-fb-m">' + esc(fb.msg.length > 280 ? fb.msg.slice(0, 280) + '…' : fb.msg) + '</span></span><span class="fx-link">Ver</span></button>';
  h += nextRiskHTML(E);
  var ret = E.initial ? s.pnl / E.initial * 100 : 0, cmpC = s.cmp == null ? '' : s.cmp >= 80 ? 'gd' : s.cmp >= 60 ? 'wr' : 'dn';
  h += '<div class="fx-kpis">' +
    kpi('Capital inicial', U(usd(E.initial)), 'Base del plan') +
    kpi('Capital actual', U(usd(E.capital)), s.n ? '<span class="' + cls(s.pnl) + '">' + usdS(s.pnl) + '</span> desde el inicio' : 'Sin operaciones', 'g') +
    kpi('P&amp;L acumulado', U('<span class="' + cls(s.pnl) + '">' + usdS(s.pnl) + '</span>'), '<span class="' + cls(ret) + '">' + pcS(ret, 2) + '</span> de rendimiento sobre el capital inicial') +
    kpi('Operaciones', s.n, s.w + ' ganadas · ' + s.l + ' perdidas' + (s.be ? ' · ' + s.be + ' BE' : '')) +
    kpi('Win rate', s.wr == null ? '—' : pc(s.wr, 0), 'Sin contar break even') +
    kpi('R:R real', s.rr == null ? '—' : '<span class="' + (s.rr >= 1 ? 'up' : 'dn') + '">1:' + nf(s.rr, 2) + '</span>',
      s.rr != null ? 'Ganadora +' + nf(s.avgWinR, 2) + 'R · perdedora −' + nf(s.avgLossR, 2) + 'R' : s.avgWinR != null ? 'Todavía sin pérdidas' : 'Promedio ganadoras ÷ perdedoras') +
    kpi('Expectativa', s.exp == null ? '—' : '<span class="' + cls(s.exp) + '">' + (s.exp > 0.004 ? '+' : s.exp < -0.004 ? '−' : '') + nf(s.exp, 2) + 'R</span>',
      s.exp == null ? 'Promedio de R por operación' : 'Por operación · ≈ ' + usdS(s.avgPnl) + ' USDT') +
    kpi('Volumen nocional', U(nf(s.vol, 0)), 'Margen × apalancamiento', 'g') +
    kpi('Drawdown máx.', E.dd > 0 ? '<span class="dn">−' + nf(E.dd, 2) + '</span>' : '0', E.dd > 0 ? '−' + pc(E.ddPct, 2) + ' desde el pico' : 'Sin caídas') +
    kpi('Cumplimiento', s.cmp == null ? '—' : '<span class="' + cmpC + '">' + pc(s.cmp, 0) + '</span>', s.n ? s.inPlan + ' de ' + s.n + ' dentro del plan' : 'Sin operaciones') + '</div>';
  // gráfica + riesgo
  h += '<div class="fx-g2"><div class="fx-card"><div class="fx-ch"><h3>Evolución del capital</h3><span class="fx-tag">' + s.n + ' ' + pl(s.n, 'operación', 'operaciones') + '</span></div><div class="fx-chart" id="fx-ch-cap"></div></div>' +
    '<div class="fx-card"><div class="fx-ch"><h3>Riesgo de hoy</h3><span class="fx-st ' + rs.st + '">' + rs.txt + '</span></div>' +
    meter('Operaciones hoy', rs.d.n + ' / ' + rs.p.maxOps, rs.d.n / rs.p.maxOps, rs.d.n >= rs.p.maxOps ? 'd' : rs.d.n === rs.p.maxOps - 1 ? 'w' : '') +
    meter('Pérdida del día', usd(rs.lossUsed) + ' / ' + usd(rs.lim) + ' USDT', rs.lim ? rs.lossUsed / rs.lim : 0, rs.lossUsed >= rs.lim - 0.005 && rs.lim > 0 ? 'd' : rs.lossUsed >= rs.lim * 0.7 ? 'w' : '') +
    '<div style="margin-top:14px">' + kv('Riesgo máximo por operación', pc(p.riskPct, 2) + ' · ' + usd(E.capital * p.riskPct / 100) + ' USDT') +
    kv('Riesgo promedio usado', s.avgRisk == null ? '—' : '<span class="' + (s.avgRisk > p.riskPct * (1 + CFG.tolerancia) ? 'dn' : '') + '">' + pc(s.avgRisk, 2) + '</span>') +
    kv('P&amp;L de hoy', '<span class="' + cls(rs.d.pnl) + '">' + usdS(rs.d.pnl) + ' USDT</span>') + '</div>' +
    '<p class="fx-sm">Tus límites siempre a la vista: ninguna meta justifica arriesgar más.</p></div></div>';
  // cumplimiento + volumen
  h += '<div class="fx-g2e"><div class="fx-card"><div class="fx-ch"><h3>Cumplimiento del plan</h3><button type="button" class="fx-link" data-act="filter-go" data-v="out">Ver fuera del plan</button></div>' +
    '<div class="fx-big ' + cmpC + '">' + (s.cmp == null ? '—' : pc(s.cmp, 0)) + '</div><div class="fx-bar ' + (cmpC === 'dn' ? 'd' : cmpC === 'wr' ? 'w' : '') + '" style="margin:12px 0 4px"><i style="width:' + (s.cmp || 0) + '%"></i></div>' +
    '<p class="fx-sm">' + (s.n ? s.inPlan + ' de ' + s.n + ' operaciones dentro del plan. Cumplimiento alto: 80% o más.' : 'Se calcula con tu primera operación.') + '</p>' +
    (s.errList.length ? '<ul class="fx-errl">' + s.errList.slice(0, 3).map(function (x) { return '<li><div><span>' + esc(x.label) + '</span><b>×' + x.n + '</b></div><i style="width:' + Math.max(10, x.n / s.errList[0].n * 100) + '%"></i></li>'; }).join('') + '</ul>' : (s.n ? '<p class="fx-sm" style="color:var(--up)">Sin infracciones. Plan intacto.</p>' : '')) + '</div>' +
    assetsCardHTML(E.list) + '</div>' + setupsCardHTML(E.list) + sidesCardHTML(E.list);
  v.innerHTML = bgWrap(h);
  drawCap($('fx-ch-cap'), E);
}
// Agrupa operaciones por una clave y calcula cantidad, win rate y P&L de cada grupo
function groupStats(L, keyFn) {
  var g = {};
  L.forEach(function (e) {
    var k = keyFn(e.t), x = g[k] || (g[k] = { k: k, n: 0, w: 0, l: 0, pnl: 0 });
    x.n++; x.pnl += e.t.pnl; if (e.t.result === 'WIN') x.w++; else if (e.t.result === 'LOSS') x.l++;
  });
  return Object.keys(g).map(function (k) { var x = g[k]; x.pnl = r2(x.pnl); x.wr = x.w + x.l ? x.w / (x.w + x.l) * 100 : null; return x; });
}
function wrTxt(x) { return x.wr == null ? '—' : pc(x.wr, 0); }
/* Activos: cuáles operó, cuántas operaciones, win rate y P&L de cada uno */
function assetsCardHTML(L) {
  var A = groupStats(L, function (t) { return t.asset; }).sort(function (a, b) { return b.n - a.n || b.pnl - a.pnl; }), max = A.length ? A[0].n : 1, top = A.slice(0, 8);
  var h = '<div class="fx-card g"><div class="fx-ch"><h3>Activos operados</h3><span class="fx-tag g">' + A.length + ' ' + pl(A.length, 'activo', 'activos') + '</span></div>';
  if (!A.length) return h + '<div class="fx-chart-empty">Aparecen con tu primera operación.</div></div>';
  h += '<div class="fx-at"><div class="fx-at-r fx-at-h"><span>Activo</span><span>Ops</span><span>Win rate</span><span>P&amp;L</span></div>' +
    top.map(function (x) {
      return '<div class="fx-at-r"><span><b>' + esc(x.k) + '</b><i style="width:' + Math.max(6, x.n / max * 100) + '%"></i></span><span>' + x.n + ' <small>' + pc(x.n / L.length * 100, 0) + '</small></span><span>' + wrTxt(x) + '</span><span class="' + cls(x.pnl) + '">' + usdS(x.pnl) + '</span></div>';
    }).join('') + '</div>';
  if (A.length > top.length) { var rest = A.slice(top.length), rn = 0, rp = 0; rest.forEach(function (x) { rn += x.n; rp += x.pnl; }); h += '<p class="fx-sm">Y ' + rest.length + ' ' + pl(rest.length, 'activo', 'activos') + ' más: ' + rn + ' ' + pl(rn, 'operación', 'operaciones') + ', <span class="' + cls(rp) + '">' + usdS(r2(rp)) + ' USDT</span>.</p>'; }
  return h + '</div>';
}
/* Rendimiento por setup: por combinación elegida o por cada setup suelto (una operación combinada suma en cada uno) */
function setupStats(L, single) {
  var g = {};
  L.forEach(function (e) {
    var t = e.t, n = setupNames(t); if (!n.length) return;
    (single ? n : [n.join(' + ')]).forEach(function (k) {
      var x = g['k' + k] || (g['k' + k] = { k: k, n: 0, w: 0, l: 0, pnl: 0, r: 0, rn: 0 });
      x.n++; x.pnl += t.pnl; if (t.result === 'WIN') x.w++; else if (t.result === 'LOSS') x.l++;
      if (e.maxRisk > 0) { x.r += t.pnl / e.maxRisk; x.rn++; }
    });
  });
  return Object.keys(g).map(function (k) { var x = g[k]; x.pnl = r2(x.pnl); x.wr = x.w + x.l ? x.w / (x.w + x.l) * 100 : null; x.exp = x.rn ? x.r / x.rn : null; return x; })
    .sort(function (a, b) { return b.pnl - a.pnl || b.n - a.n; });
}
function setupsCardHTML(L) {
  var one = UI.setupBy === 'one', A = setupStats(L, one), none = L.filter(function (e) { return !setupNames(e.t).length; }).length;
  var h = '<div class="fx-card" style="margin-top:1.25rem"><div class="fx-ch"><h3>Rendimiento por setup</h3>' +
    (A.length ? '<div class="fx-seg sm" role="group">' + [['combo', 'Combinaciones'], ['one', 'Cada setup']].map(function (o) { var on = one === (o[0] === 'one'); return '<button type="button" class="' + (on ? 'on' : '') + '" aria-pressed="' + on + '" data-act="setup-by" data-v="' + o[0] + '">' + o[1] + '</button>'; }).join('') + '</div>' : '') + '</div>';
  if (!A.length) return h + '<div class="fx-chart-empty">Aparece cuando registres operaciones con setup.</div></div>';
  h += '<div class="fx-at fx-su"><div class="fx-at-r fx-at-h"><span>Setup</span><span>Ops</span><span>Win rate</span><span>R prom.</span><span>P&amp;L</span></div>' +
    A.map(function (x) {
      return '<div class="fx-at-r"><span><b title="' + esc(x.k) + '">' + esc(x.k) + '</b></span><span>' + x.n + '</span><span>' + wrTxt(x) + '</span><span class="' + cls(x.exp || 0) + '">' + (x.exp == null ? '—' : (x.exp > 0.004 ? '+' : x.exp < -0.004 ? '−' : '') + nf(x.exp, 2) + 'R') + '</span><span class="' + cls(x.pnl) + '">' + usdS(x.pnl) + '</span></div>';
    }).join('') + '</div>';
  return h + '<p class="fx-sm">Ordenados por P&amp;L, en USDT.' + (one ? ' Una operación que combina varios setups suma en cada uno.' : '') + ' Con pocas operaciones el resultado todavía dice poco.' + (none ? ' ' + none + ' ' + pl(none, 'operación no tiene', 'operaciones no tienen') + ' setup.' : '') + '</p></div>';
}
/* Long vs Short: cantidad, win rate y P&L de cada dirección */
function sidesCardHTML(L) {
  var S2 = groupStats(L, function (t) { return t.side; }), by = {};
  S2.forEach(function (x) { by[x.k] = x; });
  function side(k, lab) {
    var x = by[k] || { n: 0, w: 0, l: 0, pnl: 0, wr: null }, share = L.length ? x.n / L.length * 100 : 0;
    return '<div class="fx-sd ' + (k === 'LONG' ? 'L' : 'S') + '"><div class="fx-sd-h"><em class="fx-side ' + (k === 'LONG' ? 'L' : 'S') + '">' + lab + '</em><span>' + x.n + ' ' + pl(x.n, 'operación', 'operaciones') + (L.length ? ' · ' + pc(share, 0) + ' del total' : '') + '</span></div>' +
      '<div class="fx-sd-g"><div><small>Win rate</small><b>' + wrTxt(x) + '</b><small>' + x.w + ' G · ' + x.l + ' P</small></div><div><small>P&amp;L</small><b class="' + cls(x.pnl) + '">' + usdS(x.pnl) + '</b><small>USDT</small></div></div></div>';
  }
  return '<div class="fx-card" style="margin-top:1.25rem"><div class="fx-ch"><h3>Long vs Short</h3></div>' +
    (L.length ? '<div class="fx-sds">' + side('LONG', 'LONG') + side('SHORT', 'SHORT') + '</div>' : '<div class="fx-chart-empty">Aparece con tu primera operación.</div>') + '</div>';
}
function meter(lab, val, frac, c) { return '<div class="fx-meter"><div class="fx-meter-h"><span>' + lab + '</span><b>' + val + '</b></div><div class="fx-bar ' + (c || '') + '"><i style="width:' + Math.round(Math.max(0, Math.min(1, frac)) * 100) + '%"></i></div></div>'; }
function kv(k, v) { return '<div class="fx-kv"><span>' + k + '</span><b>' + v + '</b></div>'; }
function emptyOps() { return '<div class="fx-empty"><h3>Todavía no hay operaciones</h3><p>Registrá tu primera operación de futuros. Las métricas, el volumen y el cumplimiento se actualizan solos.</p>' + BTN_NEW + '</div>'; }
// Ratio riesgo/beneficio de cada operación: resultado ÷ riesgo que permitía el plan en ese momento
// (permitía 50: ganó 150 → 1:3, perdió 50 → −1, perdió 100 → −2)
function rrHTML(e) {
  var t = e.t, win = t.result === 'WIN' && t.pnl > 0, base = e.maxRisk;
  if (!(base > 0) || !(win || (t.result === 'LOSS' && t.pnl < 0))) return '';
  var x = nf(Math.abs(t.pnl) / base, 2).replace(/,00$|(,\d)0$/, '$1');
  return ' · <em class="fx-rr' + (win ? '' : ' d') + '" title="' + (win ? 'Ganancia' : 'Pérdida') + ' ÷ riesgo que permitía tu plan en ese momento (' + nf(base, 2) + ' USDT)">R:R ' + (win ? '1:' : x === '0' ? '' : '−') + x + '</em>';
}
// Bitácora: por fecha de la operación, la más nueva arriba (evaluate() ya las deja de la más vieja a la más nueva)
function byDate(L) { return L.slice().reverse(); }
function rowHTML(e) {
  var t = e.t, er = errorsOf(e);
  return '<div class="fx-rw"><button type="button" class="fx-row' + (e.inPlan ? '' : ' out') + '" data-act="edit" data-id="' + t.id + '" aria-label="Operación ' + e.num + '. Tocar para ver o editar.">' +
    '<span class="fx-c-n"><b>#' + pad(e.num) + '</b><small>' + fdt(t.ts) + '</small></span>' +
    '<span class="fx-c-a"><b><em class="fx-side ' + (t.side === 'LONG' ? 'L' : 'S') + '">' + t.side + '</em>' + esc(t.asset) + '</b><small>' + nf(t.margin, 2) + ' × ' + nf(t.lev, t.lev % 1 ? 1 : 0) + 'x' + (setupNames(t).length ? ' · <em class="fx-setup">' + esc(setupNames(t).join(' + ')) + '</em>' : '') + (t.charts && t.charts.length ? ' <span class="fx-has-img" title="' + t.charts.length + ' ' + pl(t.charts.length, 'imagen', 'imágenes') + ' del gráfico"><i class="fa-solid fa-image"></i>' + (t.charts.length > 1 ? ' ' + t.charts.length : '') + '</span>' : '') + '</small></span>' +
    '<span class="fx-c-v"><b>' + nf(e.vol, 0) + ' USDT</b><small>volumen nocional</small></span>' +
    '<span class="fx-c-r"><b class="' + cls(t.pnl) + '">' + usdS(t.pnl) + '</b><small>' + RES[t.result] + rrHTML(e) + '</small></span>' +
    '<span class="fx-c-k">' + pc(e.riskPct, 2) + '<small>riesgo</small></span>' +
    '<span class="fx-c-p">' + (e.inPlan ? '<em class="fx-tag u">Dentro del plan</em>' : '<em class="fx-tag d" title="' + esc(er.join(' · ')) + '">' + esc(er[0] || 'Fuera del plan') + (er.length > 1 ? ' +' + (er.length - 1) : '') + '</em>') + '</span>' +
    '<span class="fx-c-c"><i class="fa-solid fa-chevron-right"></i></span></button>' +
    '<button type="button" class="fx-x fx-rw-s" data-act="share" data-id="' + t.id + '" title="Compartir" aria-label="Compartir operación ' + e.num + '"><i class="fa-solid fa-share-nodes"></i></button></div>';
}

/* ── bitácora ── */
var FILTERS = [['all', 'Todas'], ['win', 'Ganadas'], ['loss', 'Perdidas'], ['be', 'Break even'], ['long', 'Long'], ['short', 'Short'], ['out', 'Fuera del plan']];
function fpass(f, e) { var t = e.t; return f === 'win' ? t.result === 'WIN' : f === 'loss' ? t.result === 'LOSS' : f === 'be' ? t.result === 'BE' : f === 'long' ? t.side === 'LONG' : f === 'short' ? t.side === 'SHORT' : f === 'out' ? !e.inPlan : true; }
function renderLog(v, E) {
  var f = UI.filter || 'all', L = byDate(E.list.filter(function (e) { return fpass(f, e); }));
  var h = head('Bitácora · ' + esc(accName()), 'Tus <span class="gt">operaciones</span>', 'Cada operación se revisa contra el plan que estaba activo en ese momento. Tocá una operación para editarla o eliminarla: todas las métricas se recalculan.', BTN_NEW);
  if (E.list.length) {
    h += '<div class="fx-filt">' + FILTERS.map(function (x) { var n = E.list.filter(function (e) { return fpass(x[0], e); }).length; return '<button type="button" class="fx-chip ' + (f === x[0] ? 'on' : '') + '" data-act="filter" data-v="' + x[0] + '">' + x[1] + ' <em>' + n + '</em></button>'; }).join('') + '</div>';
    h += L.length ? '<div class="fx-list">' + L.map(rowHTML).join('') + '</div>' : '<div class="fx-empty"><h3>Sin resultados</h3><p>No hay operaciones con este filtro.</p></div>';
    h += '<p class="fx-disc"><b>Volumen nocional</b> = margen × apalancamiento, calculado automáticamente. <b>Riesgo</b> = riesgo asumido sobre el capital de referencia. <b>R:R</b> = resultado ÷ riesgo que permitía tu plan en ese momento.</p>';
  } else h += emptyOps();
  v.innerHTML = bgWrap(h);
}

/* ── balance: resultados por día, mes y año ── */
var MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
var BVIEWS = [['d', 'Días'], ['m', 'Meses'], ['y', 'Años']];
var BAL = null;   // vista abierta: v = d | m | y, y = año, m = mes (0-11), day = día elegido (AAAA-MM-DD)
function newBAL() { var d = new Date(); return { v: 'd', y: d.getFullYear(), m: d.getMonth(), day: null }; }
function ymKey(y, m) { return y + '-' + pad(m + 1); }
// Primer y último mes navegables: de la primera operación hasta hoy
function balRange(E) {
  var ks = Object.keys(E.days).sort(), now = todayKey().slice(0, 7), a = ks[0].slice(0, 7), b = ks[ks.length - 1].slice(0, 7);
  return { from: a < now ? a : now, to: b > now ? b : now };
}
// Resumen de un período ('2026', '2026-12', '2026-12-28' o '' = todo). Rendimiento sobre el capital al empezar el período.
function periodStats(E, prefix) {
  var r = { n: 0, pnl: 0, cap0: 0, ret: null, days: 0, g: 0, l: 0, best: null, worst: null };
  E.list.forEach(function (e) { if (e.date.indexOf(prefix) !== 0) return; if (!r.n) r.cap0 = e.capBefore; r.n++; r.pnl += e.t.pnl; });
  r.pnl = r2(r.pnl);
  if (r.n && r.cap0 > 0) r.ret = r.pnl / r.cap0 * 100;
  Object.keys(E.days).sort().forEach(function (k) {
    if (k.indexOf(prefix) !== 0) return;
    var p = E.days[k].pnl; r.days++;
    if (p > 0.004) r.g++; else if (p < -0.004) r.l++;
    if (!r.best || p > r.best.pnl) r.best = { k: k, pnl: p };
    if (!r.worst || p < r.worst.pnl) r.worst = { k: k, pnl: p };
  });
  return r;
}
// Cifra corta para las celdas del calendario en el celular: +1,2k · +85 · −3,5
function usdShort(n) {
  var a = Math.abs(n), s = n > 0.004 ? '+' : n < -0.004 ? '−' : '';
  if (a >= 999.5) return s + nf(a / 1000, a < 99950 ? 1 : 0) + 'k';
  return s + nf(a, a > 0.004 && a < 9.95 ? 1 : 0);
}
function balBg(p) { return p > 0.004 ? ' u' : p < -0.004 ? ' d' : ' z'; }
function balMove(k) {
  if (BAL.v === 'm') BAL.y += k;
  else { var d = new Date(BAL.y, BAL.m + k, 1); BAL.y = d.getFullYear(); BAL.m = d.getMonth(); }
  BAL.day = null; render();
}
function balOpen(v, y, m) {
  var from = balRange(evaluate());
  BAL.v = v; if (y != null) BAL.y = y; if (m != null) BAL.m = m; BAL.day = null;
  // Al pasar de Meses a Días el mes puede quedar fuera del rango navegable
  if (v === 'd') { var k = ymKey(BAL.y, BAL.m), lim = k < from.from ? from.from : k > from.to ? from.to : k; BAL.y = +lim.slice(0, 4); BAL.m = +lim.slice(5, 7) - 1; }
  render();
}
function balBox(E, prefix, lab, attrs, off) {
  var r = periodStats(E, prefix);
  return '<button type="button" class="fx-bb' + (r.n ? balBg(r.pnl) : '') + '" ' + attrs + (off ? ' disabled' : '') + '><span>' + lab + '</span><b class="' + cls(r.pnl) + '">' + (r.n ? usdS(r.pnl) : '—') + '</b>' +
    '<small>' + (r.n ? (r.ret == null ? '' : pcS(r.ret, 2) + ' · ') + r.n + ' ' + pl(r.n, 'operación', 'operaciones') : 'Sin operaciones') + '</small></button>';
}
function balDaysHTML(E) {
  var ym = ymKey(BAL.y, BAL.m), tk = todayKey(), blanks = (new Date(BAL.y, BAL.m, 1).getDay() + 6) % 7, total = new Date(BAL.y, BAL.m + 1, 0).getDate();
  var h = '<div class="fx-cal">' + ['lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'].map(function (d) { return '<span class="fx-cal-h">' + d + '</span>'; }).join('');
  for (var i = 0; i < blanks; i++) h += '<span></span>';
  for (i = 1; i <= total; i++) {
    var k = ym + '-' + pad(i), d = E.days[k], c = 'fx-cd' + (k === tk ? ' today' : '') + (k === BAL.day ? ' on' : '');
    h += d ? '<button type="button" class="' + c + balBg(d.pnl) + '" data-act="bal-day" data-v="' + k + '" aria-pressed="' + (k === BAL.day) + '" aria-label="' + fdate(k) + ': ' + usdS(d.pnl) + ' USDT en ' + d.n + ' ' + pl(d.n, 'operación', 'operaciones') + '"><span>' + i + '</span><b class="' + cls(d.pnl) + '"><i class="full">' + usdS(d.pnl) + '</i><i class="short">' + usdShort(d.pnl) + '</i></b><small>' + d.n + ' ' + pl(d.n, 'op.', 'ops') + '</small></button>'
      : '<span class="' + c + '"><span>' + i + '</span></span>';
  }
  h += '</div>';
  if (BAL.day && E.days[BAL.day]) {
    var L = E.list.filter(function (e) { return e.date === BAL.day; });
    return h + '<div class="fx-sech" id="fx-bal-day"><h2>' + wday(BAL.day) + ' ' + fdate(BAL.day) + ' · <span class="' + cls(E.days[BAL.day].pnl) + '">' + usdS(E.days[BAL.day].pnl) + ' USDT</span></h2></div><div class="fx-list">' + L.map(rowHTML).join('') + '</div>';
  }
  return h + '<p class="fx-disc">Tocá un día con operaciones para verlas.</p>';
}
function renderBal(v, E) {
  if (!BAL) BAL = newBAL();
  var h = head('Balance · ' + esc(accName()), 'Tu <span class="gt">balance</span>', 'Cómo te fue cada día, cada mes y cada año en esta bitácora.', BTN_NEW);
  if (!E.list.length) { v.innerHTML = bgWrap(h + emptyOps()); return; }
  var rg = balRange(E), ym = ymKey(BAL.y, BAL.m), y0 = +rg.from.slice(0, 4), y1 = +rg.to.slice(0, 4);
  var prefix = BAL.v === 'd' ? ym : BAL.v === 'm' ? String(BAL.y) : '', r = periodStats(E, prefix);
  var title = BAL.v === 'd' ? MESES[BAL.m] + ' ' + BAL.y : BAL.v === 'm' ? BAL.y : 'Todo el historial';
  var prev = BAL.v === 'd' ? ym > rg.from : BAL.y > y0, next = BAL.v === 'd' ? ym < rg.to : BAL.y < y1;
  function arrow(k, on, ico, lab) { return '<button type="button" class="fx-x" data-act="bal-move" data-v="' + k + '" aria-label="' + lab + '"' + (on ? '' : ' disabled') + '><i class="fa-solid ' + ico + '"></i></button>'; }
  function when(x) { return wday(x.k) + ' ' + fdate(x.k) + (BAL.v === 'y' ? ' ' + x.k.slice(0, 4) : ''); }
  h += '<div class="fx-bal-t"><div class="fx-chips">' + BVIEWS.map(function (x) { return '<button type="button" class="fx-chip' + (BAL.v === x[0] ? ' on' : '') + '" data-act="bal-view" data-v="' + x[0] + '" aria-pressed="' + (BAL.v === x[0]) + '">' + x[1] + '</button>'; }).join('') + '</div>' +
    '<div class="fx-bal-n">' + (BAL.v === 'y' ? '' : arrow(-1, prev, 'fa-chevron-left', 'Período anterior')) + '<b aria-live="polite">' + title + '</b>' + (BAL.v === 'y' ? '' : arrow(1, next, 'fa-chevron-right', 'Período siguiente')) + '</div></div>';
  h += '<div class="fx-kpis">' +
    kpi('P&amp;L del período', U('<span class="' + cls(r.pnl) + '">' + usdS(r.pnl) + '</span>'), r.n + ' ' + pl(r.n, 'operación', 'operaciones'), 'g') +
    kpi('Rendimiento', r.ret == null ? '—' : '<span class="' + cls(r.ret) + '">' + pcS(r.ret, 2) + '</span>', r.n ? 'Sobre ' + usd(r.cap0) + ' USDT al empezar' : 'Sin operaciones') +
    kpi('Días ganados', r.days ? r.g + ' <small>de ' + r.days + '</small>' : '—', r.days ? r.l + ' ' + pl(r.l, 'perdido', 'perdidos') : 'Sin operaciones') +
    kpi('Mejor día', r.best ? '<span class="' + cls(r.best.pnl) + '">' + usdS(r.best.pnl) + '</span>' : '—', r.best ? when(r.best) : 'Sin operaciones') +
    kpi('Peor día', r.worst ? '<span class="' + cls(r.worst.pnl) + '">' + usdS(r.worst.pnl) + '</span>' : '—', r.worst ? when(r.worst) : 'Sin operaciones') + '</div>';
  h += '<div class="fx-card fx-balc" style="margin-top:1.25rem">';
  if (BAL.v === 'd') h += balDaysHTML(E);
  else if (BAL.v === 'm') {
    h += '<div class="fx-bbs">' + MESES.map(function (n, i) { var k = ymKey(BAL.y, i); return balBox(E, k, n, 'data-act="bal-month" data-v="' + i + '"', k < rg.from || k > rg.to); }).join('') + '</div><p class="fx-disc">Tocá un mes para ver sus días.</p>';
  } else {
    h += '<div class="fx-bbs">';
    for (var y = y1; y >= y0; y--) h += balBox(E, String(y), y, 'data-act="bal-year" data-v="' + y + '"');
    h += '</div><p class="fx-disc">Tocá un año para ver sus meses.</p>';
  }
  v.innerHTML = bgWrap(h + '</div>');
}

/* ── mi plan ── */
function renderPlan(v) {
  var p = plan();
  if (!PD) PD = newPD(p);
  var h = head(esc(accName()) + ' · Plan v' + S.plans.length, 'Tu plan de <span class="gt">riesgo</span>', 'Si cambiás el plan se guarda una versión nueva: las operaciones anteriores se siguen revisando con el plan que estaba vigente.');
  h += '<div class="fx-g2"><div class="fx-card g"><span class="fx-k gd">Editar plan</span><h2 style="font-size:22px;margin:6px 0 16px">Límites y reglas</h2>' + planFormHTML(true) +
    '<div class="fx-err" id="fx-pf-err" style="margin-top:14px" hidden></div>' +
    '<div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap"><button type="button" class="fx-btn" data-act="plan-review-edit">Guardar nueva versión</button><button type="button" class="fx-btn ghost" data-act="plan-reset">Descartar cambios</button></div></div>' +
    '<div class="fx-card"><div class="fx-ch"><h3>Historial del plan</h3><span class="fx-tag">' + S.plans.length + ' ' + pl(S.plans.length, 'versión', 'versiones') + '</span></div><ul class="fx-hist">' +
    S.plans.slice().reverse().map(function (x, i) {
      return '<li><b>v' + (S.plans.length - i) + ' · ' + esc(x.note) + '</b><span>' + fts(x.at) + '</span><span>Riesgo ' + pc(x.riskPct, 2) + ' · ' + x.maxOps + ' ops/día · pérdida diaria ' + pc(x.maxLossPct, 2) + ' · ' + x.rules.length + ' ' + pl(x.rules.length, 'regla', 'reglas') + '</span></li>';
    }).join('') + '</ul></div></div>';
  v.innerHTML = bgWrap(h);
  $('fx-pf-prev').innerHTML = planPreviewHTML();
}

/* ════════ gráficas ════════ */
function drawCap(el, E) {
  if (!el) return;
  if (!E.list.length) { el.innerHTML = '<div class="fx-chart-empty">La curva de tu capital aparece con tu primera operación.</div>'; return; }
  var pts = [{ v: E.initial, bad: false }].concat(E.list.map(function (e) { return { v: e.capAfter, bad: !e.inPlan }; }));
  var W = Math.max(280, Math.round(el.clientWidth || 600)), H = 240, l = 56, r = 64, t = 14, b = 26;
  var mn = Math.min.apply(null, pts.map(function (p) { return p.v; })), mx = Math.max.apply(null, pts.map(function (p) { return p.v; }));
  if (mx - mn < 1) { mx += 1; mn -= 1; }
  var pd = (mx - mn) * 0.12; mn -= pd; mx += pd;
  function X(i) { return l + (pts.length === 1 ? 0 : i * (W - l - r) / (pts.length - 1)); }
  function Y(v) { return t + (mx - v) * (H - t - b) / (mx - mn); }
  var o = '<svg viewBox="0 0 ' + W + ' ' + H + '" width="' + W + '" height="' + H + '" role="img" aria-label="Evolución del capital"><defs><linearGradient id="fxArea" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff9000" stop-opacity=".28"/><stop offset="1" stop-color="#ff9000" stop-opacity="0"/></linearGradient></defs>';
  for (var g = 0; g <= 4; g++) { var gv = mn + (mx - mn) * g / 4, gy = Y(gv); o += '<line class="c-grid" x1="' + l + '" x2="' + (W - r) + '" y1="' + gy.toFixed(1) + '" y2="' + gy.toFixed(1) + '"/><text class="c-lbl" x="' + (l - 8) + '" y="' + (gy + 3.5).toFixed(1) + '" text-anchor="end">' + nf(gv, 0) + '</text>'; }
  o += '<line class="c-base" x1="' + l + '" x2="' + (W - r) + '" y1="' + Y(E.initial).toFixed(1) + '" y2="' + Y(E.initial).toFixed(1) + '"/>';
  var d = pts.map(function (p, i) { return (i ? 'L' : 'M') + X(i).toFixed(1) + ' ' + Y(p.v).toFixed(1); }).join(' ');
  o += '<path d="' + d + ' L' + X(pts.length - 1).toFixed(1) + ' ' + (H - b) + ' L' + l + ' ' + (H - b) + ' Z" fill="url(#fxArea)"/>';
  o += '<path class="c-line" d="' + d + '"/>';
  if (pts.length <= 60) pts.forEach(function (p, i) { if (i) o += p.bad ? '<circle class="c-bad" cx="' + X(i).toFixed(1) + '" cy="' + Y(p.v).toFixed(1) + '" r="3.6"/>' : '<circle class="c-pt" cx="' + X(i).toFixed(1) + '" cy="' + Y(p.v).toFixed(1) + '" r="2.8"/>'; });
  var lp = pts[pts.length - 1];
  o += '<text class="c-last" x="' + (X(pts.length - 1) + 8).toFixed(1) + '" y="' + (Y(lp.v) + 4).toFixed(1) + '">' + nf(lp.v, 0) + '</text>';
  o += '<text class="c-lbl" x="' + l + '" y="' + (H - 6) + '">Inicio</text><text class="c-lbl" x="' + (W - r) + '" y="' + (H - 6) + '" text-anchor="end">Op. #' + (pts.length - 1) + '</text>';
  el.innerHTML = o + '</svg>';
}

/* ════════ registro de operaciones ════════ */
var D = null;
function openTrade(id) {
  var E = evaluate();
  if (id) {
    var e = E.byId[id]; if (!e) return; var t = e.t;
    D = { id: t.id, num: e.num, dt: t.dt, asset: t.asset, side: t.side, capRef: String(t.capRef).replace('.', ','), margin: String(t.margin).replace('.', ','), lev: String(t.lev).replace('.', ','),
      entry: decP(t.entry), sl: decP(t.sl),
      result: t.result, pnl: String(t.result === 'BE' ? t.pnl : Math.abs(t.pnl)).replace('.', ','), risk: String(t.riskUsd).replace('.', ','), plan: t.plan, broken: (t.broken || []).slice(), setups: (t.setups || []).slice(), notes: t.notes || '', created: t.created,
      side0: t.side, noPx: t.entry == null || t.sl == null, noSetup: !(t.setups || []).length, oldSetup: setupNames(t).join(' + '), charts: (t.charts || []).map(function (k) { return { key: k, src: BOOT.chart + '?id=' + t.id + '&v=' + k }; }), chartsMod: false };
  } else {
    var last = S.trades.length ? S.trades.reduce(function (a, b) { return b.created > a.created ? b : a; }) : null;
    D = { id: null, num: null, dt: dtLocal(Date.now()), asset: last ? last.asset : CFG.activos[0], side: '', capRef: String(E.capital).replace('.', ','), margin: '', lev: last ? String(last.lev).replace('.', ',') : '',
      entry: '', sl: '', result: '', pnl: '', risk: '', plan: null, broken: [], setups: [], notes: '', created: null, charts: [], chartsMod: false };
  }
  D.risk0 = D.risk; D.riskKey0 = D.id ? riskKey() : '';
  var dr = $('fx-dr'); dr.hidden = false; $('fx-db').scrollTop = 0; drawForm(); syncLock();
  requestAnimationFrame(function () { requestAnimationFrame(function () { dr.classList.add('on'); }); });
}
function closeTrade() { var dr = $('fx-dr'); dr.classList.remove('on'); setTimeout(function () { dr.hidden = true; D = null; syncLock(); }, 300); }
function syncLock() { document.documentElement.style.overflow = (!$('fx-dr').hidden || !$('fx-cdr').hidden || !$('fx-modal').hidden) ? 'hidden' : ''; }
var OPC = '<span style="font-weight:500;color:var(--tx3)">(opcional)</span>';
function fld(lab, inner, id, help) { return '<div class="fx-fld">' + (id ? '<label for="' + id + '">' + lab + '</label>' : '<span class="fx-fl">' + lab + '</span>') + inner + (help ? '<small>' + help + '</small>' : '') + '</div>'; }
function tin(k, attrs, unit) { return '<div class="fx-in"><input id="tf-' + k + '" data-tf="' + k + '" value="' + esc(D[k]) + '" autocomplete="off" ' + (attrs || '') + '/>' + (unit ? '<span>' + unit + '</span>' : '') + '</div>'; }
function segT(k, opts) { return '<div class="fx-seg" role="group">' + opts.map(function (o) { var on = k === 'plan' ? (D.plan === true && o[0] === '1') || (D.plan === false && o[0] === '0') : D[k] === o[0]; return '<button type="button" class="' + (on ? 'on ' + o[2] : '') + '" aria-pressed="' + on + '" data-act="tset" data-k="' + k + '" data-v="' + o[0] + '">' + o[1] + '</button>'; }).join('') + '</div>'; }
// La dirección sale sola de los precios: stop por debajo de la entrada = Long, por encima = Short.
// En operaciones viejas sin precios se mantiene la que ya tenía.
function syncSide() {
  var en = numP(D.entry), sl = numP(D.sl);
  D.side = en > 0 && sl > 0 ? (sl < en ? 'LONG' : sl > en ? 'SHORT' : '') : D.noPx ? D.side0 : '';
}
function blank(v) { return String(v == null ? '' : v).trim() === ''; }
function setupsHTML() {
  var L = S.setups.filter(function (s) { return s.active || D.setups.indexOf(s.id) > -1; });
  if (!L.length) return '';
  return fld('Setup', '<div class="fx-chips">' + L.map(function (s) { var on = D.setups.indexOf(s.id) > -1; return '<button type="button" class="fx-chip' + (on ? ' on' : '') + '" aria-pressed="' + on + '" data-act="tsetup" data-v="' + s.id + '">' + esc(s.name) + '</button>'; }).join('') + '</div>', null,
    D.oldSetup && D.noSetup ? 'Setup anterior: ' + esc(D.oldSetup) + '. Si elegís uno nuevo, lo reemplaza.' : 'Elegí uno o combiná varios.');
}
function drawForm() {
  var b = $('fx-db'), y = b.scrollTop, pv = planAt(new Date(D.dt).getTime() || Date.now());
  $('fx-dk').textContent = D.id ? 'Editar operación' : 'Nueva operación';
  $('fx-dt').innerHTML = D.id ? 'Operación <span class="gt">#' + pad(D.num) + '</span>' : 'Registrar <span class="gt">operación</span>';
  var sg = D.result === 'WIN' ? '+' : D.result === 'LOSS' ? '−' : '±';
  var h = '<div class="fx-dsec"><h4><i>1</i>Operación</h4>' +
    '<div class="fx-f2">' + fld('Fecha y hora', tin('dt', 'type="datetime-local"'), 'tf-dt') + fld('Activo operado', tin('asset', 'list="fx-assets" maxlength="20"'), 'tf-asset') + '</div>' +
    '<datalist id="fx-assets">' + CFG.activos.map(function (a) { return '<option value="' + a + '">'; }).join('') + '</datalist>' +
    '<div class="fx-f2">' + fld('Precio de entrada', tin('entry', 'inputmode="decimal" placeholder="Ej: 95000"', 'USDT'), 'tf-entry', '<span id="fx-enh"></span>') +
    fld('Stop loss', tin('sl', 'inputmode="decimal" placeholder="Ej: 94000"', 'USDT'), 'tf-sl', '<span id="fx-slh"></span>') + '</div>' +
    '<div class="fx-calc" id="fx-dir" aria-live="polite"></div></div>';
  h += '<div class="fx-dsec"><h4><i>2</i>Tamaño y riesgo</h4>' +
    '<div class="fx-f3">' + fld('Capital de referencia', tin('capRef', 'disabled', 'USDT'), 'tf-capRef', D.id ? 'Tu capital al registrarla.' : 'Tu capital actual.') + fld('Margen utilizado', tin('margin', 'inputmode="decimal"', 'USDT'), 'tf-margin', '<span id="fx-mgh"></span>') + fld('Apalancamiento', tin('lev', 'inputmode="decimal"', 'x'), 'tf-lev') + '</div>' +
    '<div class="fx-calc" id="fx-calc" aria-live="polite"></div></div>';
  h += '<div class="fx-dsec"><h4><i>3</i>Resultado</h4>' + segT('result', [['WIN', 'Win', 'u'], ['LOSS', 'Loss', 'd'], ['BE', 'Break even', '']]) +
    fld('P&amp;L en USDT', '<div class="fx-in"><span class="' + (D.result === 'WIN' ? 'up' : D.result === 'LOSS' ? 'dn' : '') + '">' + sg + '</span><input id="tf-pnl" data-tf="pnl" inputmode="decimal" autocomplete="off" value="' + esc(D.pnl) + '"/><span>USDT</span></div>', 'tf-pnl', D.result === 'BE' ? 'En break even escribí el resultado neto (comisiones), puede ser negativo.' : 'Escribí solo la cifra: el signo lo pone el resultado.') +
    '<div id="fx-alerts" aria-live="polite"></div></div>';
  var why = setupsHTML() + chartHTML();   // vacío mientras no haya setups ni imágenes disponibles
  if (why) h += '<div class="fx-dsec"><h4><i>4</i>Por qué la tomaste</h4>' + why + '</div>';
  h += '<div class="fx-dsec"><h4><i>' + (why ? 5 : 4) + '</i>Cumplimiento del plan</h4>' + fld('¿Cumpliste tu plan en esta operación?', segT('plan', [['1', 'Sí', 'u'], ['0', 'No', 'd']])) +
    (D.plan === false ? fld('¿Qué regla incumpliste? ' + OPC, '<div class="fx-chips">' + pv.rules.map(function (r) { return '<button type="button" class="fx-chip r ' + (D.broken.indexOf(r.id) > -1 ? 'on' : '') + '" data-act="tbroke" data-v="' + esc(r.id) + '">' + esc(noDot(r.text)) + '</button>'; }).join('') + '</div>', null, 'Si no fue por una regla (ansiedad, miedo, entrada fuera de setup…), contalo en las notas.') : '') +
    fld('Notas ' + OPC, '<textarea class="fx-ta" id="tf-notes" data-tf="notes" maxlength="500" placeholder="Etiquetas de error (moví el stop, entré tarde, FOMO, cerré antes) o contá algo relevante de este trade">' + esc(D.notes) + '</textarea>', 'tf-notes') + '</div>';
  b.innerHTML = h; b.scrollTop = y;
  $('fx-df').innerHTML = '<div class="fx-err" id="fx-terr" role="alert" hidden></div><button type="button" class="fx-btn full" data-act="tsave">' + (D.id ? 'Guardar cambios' : 'Registrar operación') + '</button>' + (D.id ? '<button type="button" class="fx-link d" data-act="tdel" style="align-self:center">Eliminar esta operación</button>' : '');
  liveForm();
}
function dec(n) { return String(n).replace('.', ','); }
// Precio con coma decimal, sin notación científica (precios chicos tipo 0,00001234).
function decP(n) {
  if (n == null || n === '' || !isFinite(n)) return '';
  return Number(n).toFixed(8).replace(/\.?0+$/, '').replace('.', ',');
}
/* ── capturas del gráfico (TradingView): se guardan con la operación para ver por qué se tomó ──
   D.charts = [{ key, src }] las que ya estaban, [{ data, src }] las nuevas */
function chartHTML() {
  if (!BOOT.chartMax) return '';
  var n = D.charts.length, left = BOOT.chartMax - n, h = '<input type="file" id="fx-file" accept="image/png,image/jpeg,image/webp" multiple hidden/>';
  if (n) h += '<div class="fx-shots">' + D.charts.map(function (c, i) {
    return '<div class="fx-shot"><button type="button" data-act="shot" data-v="' + i + '" title="Ver en grande" aria-label="Ver imagen ' + (i + 1) + ' en grande"><img src="' + esc(c.src) + '" alt="Gráfico ' + (i + 1) + '"/></button>' +
      '<button type="button" class="fx-x" data-act="img-del" data-v="' + i + '" title="Quitar" aria-label="Quitar imagen ' + (i + 1) + '">✕</button></div>';
  }).join('') + '</div>';
  if (D.imgBusy) h += '<div class="fx-drop busy"><span><b><i class="fx-spin"></i>Preparando ' + pl(D.imgBusy, 'la imagen', 'las imágenes') + '…</b></span></div>';
  else if (left > 0) h += '<button type="button" class="fx-drop" data-act="img-pick"><i class="fa-solid fa-image"></i><span><b>' + (n ? 'Agregar otra imagen' : 'Subir gráficos de TradingView') + '</b><small>Subí o arrastrá las capturas del trade, o pegalas con Ctrl+V. ' + (n ? 'Podés sumar ' + left + ' más.' : 'Hasta ' + BOOT.chartMax + ' imágenes.') + '</small></span></button>';
  return fld('Imágenes del trade ' + OPC, h + (D.imgErr ? '<div class="fx-err" role="alert">' + esc(D.imgErr) + '</div>' : ''));
}
// Reduce la imagen (lado mayor 1920 px) y la pasa a JPEG de menos de 900 KB: liviana y con el gráfico legible.
function shrinkImage(file) {
  return new Promise(function (ok, fail) {
    if (!/^image\/(png|jpeg|webp)$/.test(file.type)) return fail('«' + file.name + '» no es una imagen JPG, PNG o WebP.');
    if (file.size > 25 * 1024 * 1024) return fail('«' + file.name + '» es demasiado grande.');
    var url = URL.createObjectURL(file), im = new Image();
    im.onerror = function () { URL.revokeObjectURL(url); fail('No se pudo abrir «' + file.name + '».'); };
    im.onload = function () {
      URL.revokeObjectURL(url);
      var side = 1920, out = '';
      for (var i = 0; i < 6; i++) {
        var k = Math.min(1, side / Math.max(im.naturalWidth, im.naturalHeight)), c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(im.naturalWidth * k)); c.height = Math.max(1, Math.round(im.naturalHeight * k));
        var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(im, 0, 0, c.width, c.height);
        out = c.toDataURL('image/jpeg', i ? 0.78 : 0.88);
        if (out.length < 1200000) break;
        if (i) side = Math.round(side * 0.8);
      }
      ok(out);
    };
    im.src = url;
  });
}
function readImages(files) {
  if (!D || D.imgBusy || !files.length || !BOOT.chartMax) return;
  var tok = D, left = BOOT.chartMax - D.charts.length, errs = files.length > left ? ['Podés subir hasta ' + BOOT.chartMax + ' imágenes por operación.'] : [];
  files = files.slice(0, Math.max(0, left));
  D.imgBusy = files.length; D.imgErr = ''; drawForm();
  files.reduce(function (p, f) {
    return p.then(function () { return shrinkImage(f); }).then(function (data) { tok.charts.push({ data: data, src: data }); tok.chartsMod = true; }, function (e) { errs.push(e); });
  }, Promise.resolve()).then(function () {
    tok.imgBusy = 0; tok.imgErr = errs.join(' ');
    if (D === tok) drawForm();   // si no, se cerró o cambió el formulario
  });
}
/* Visor en grande, con flechas si hay más de una */
var LB = 0;
function openShot(i) {
  if (!D || !D.charts.length) return;
  var n = D.charts.length, el = $('fx-lb'); LB = (i + n) % n;
  if (!el) { el = document.createElement('div'); el.id = 'fx-lb'; el.className = 'fx-lb'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); el.setAttribute('aria-label', 'Imagen del trade'); root.appendChild(el); }
  el.innerHTML = '<img src="' + esc(D.charts[LB].src) + '" alt="Gráfico ' + (LB + 1) + '"/><button type="button" class="fx-x" data-act="shot-x" aria-label="Cerrar">✕</button>' +
    (n > 1 ? '<button type="button" class="nav p" data-act="shot" data-v="' + (LB - 1) + '" aria-label="Anterior"><i class="fa-solid fa-chevron-left"></i></button><button type="button" class="nav n" data-act="shot" data-v="' + (LB + 1) + '" aria-label="Siguiente"><i class="fa-solid fa-chevron-right"></i></button><span>' + (LB + 1) + ' / ' + n + '</span>' : '');
}
function closeShot() { var el = $('fx-lb'); if (el) el.remove(); }

// Riesgo asumido: lo que se pierde en total si toca el stop (precio + comisiones de entrada y salida), igual que en la calculadora.
// No se escribe: sale de entrada, stop, margen y palanca. Al editar, si esos datos no cambiaron queda el que ya tenía guardado.
function riskKey() { return [numP(D.entry), numP(D.sl), num(D.margin), num(D.lev)].join('|'); }
function syncRisk() {
  if (D.id && D.riskKey0 === riskKey()) { D.risk = D.risk0; return; }
  var en = numP(D.entry), sl = numP(D.sl), vol = tradeVol({ margin: num(D.margin), lev: num(D.lev) });
  if (en > 0 && sl > 0 && en !== sl && vol > 0) D.risk = dec(r2(vol * (Math.abs(en - sl) / en + feeRate(en, sl, numP(feeSaved())))));
  else D.risk = D.noPx && (blank(D.entry) || blank(D.sl)) ? D.risk0 : '';   // operaciones viejas sin precios
}
function draftTrade() {
  syncRisk();

  var ts = new Date(D.dt).getTime(), sg = D.result === 'WIN' ? 1 : D.result === 'LOSS' ? -1 : 0, a = num(D.pnl);
  return { id: D.id || -1, ts: isFinite(ts) ? ts : Date.now(), dt: String(D.dt || dtLocal(Date.now())), asset: String(D.asset || '').trim().toUpperCase(), side: D.side, capRef: num(D.capRef) || 0,
    margin: num(D.margin) || 0, lev: num(D.lev) || 0, result: D.result,
    pnl: D.result === 'BE' ? r2(isFinite(a) ? a : 0) : r2(sg * Math.abs(isFinite(a) ? a : 0)), riskUsd: num(D.risk) || 0, plan: D.plan, broken: D.plan === false ? D.broken.slice() : [],
    created: D.created || Date.now() + 1 };
}
function liveForm() {
  if (!D) return;
  syncSide();
  var t = draftTrade(), c = $('fx-calc'), mgh = $('fx-mgh'), pv = planAt(t.ts), ref = t.capRef > 0 ? t.capRef : 0, max = ref * pv.riskPct / 100;
  if (mgh) mgh.innerHTML = ref && t.margin > 0 ? '<b>' + pc(t.margin / ref * 100, 1) + '</b> del capital' : '';
  if (c) {
    var kept = D.id && D.riskKey0 === riskKey(), noPx = D.noPx && (blank(D.entry) || blank(D.sl));
    c.innerHTML = '<span>Riesgo asumido: <b' + (ref && t.riskUsd > max * (1 + CFG.tolerancia) + 0.005 ? ' class="dn"' : '') + '>' + (t.riskUsd > 0 ? nf(t.riskUsd, 2) + ' USDT' : '—') + '</b>' + (ref && t.riskUsd > 0 ? ' (' + pc(t.riskUsd / ref * 100, 2) + ' del capital)' : '') + '</span>' +
      (ref ? '<span>Máximo del plan: <b>' + nf(max, 2) + ' USDT</b> (' + pc(pv.riskPct, 2) + ')</span>' : '') +
      '<small>' + (noPx ? 'Es el que quedó guardado. Para recalcularlo, completá la entrada y el stop.' : kept ? 'Es el que quedó guardado. Se recalcula si cambiás la entrada, el stop, el margen o la palanca.' : 'Se calcula solo: es lo que perdés en total si toca el stop, con comisiones incluidas (' + esc(feeSaved()) + '% por lado, la de la calculadora).') + '</small>';
  }
  // Distancia del stop a la entrada
  var en = numP(D.entry), sl = numP(D.sl), slh = $('fx-slh'), slTxt = '';
  if (en > 0 && sl > 0) slTxt = D.side ? 'A <b>' + pc(Math.abs(en - sl) / en * 100, 2) + '</b> de la entrada' : '<span class="dn">No puede ser igual a la entrada.</span>';
  var dir = $('fx-dir');
  if (dir) dir.innerHTML = D.side ? '<span>Dirección: <em class="fx-side ' + (D.side === 'LONG' ? 'L' : 'S') + '">' + D.side + '</em></span><small>' + (en > 0 && sl > 0 ? 'Se calcula sola: el stop está por ' + (D.side === 'LONG' ? 'debajo' : 'encima') + ' de la entrada.' : 'La que ya tenía esta operación, que se cargó sin estos precios. Completalos si los tenés.') + '</small>'
    : '<span>Dirección: <b>—</b></span><small>Se calcula sola con la entrada y el stop: por debajo es Long, por encima es Short.</small>';
  var enh = $('fx-enh'), slN = priceHint(D.sl);
  if (enh) enh.innerHTML = priceHint(D.entry);
  if (slh) slh.innerHTML = slTxt + (slN ? (slTxt ? '<br>' : '') + slN : '');
  var al = [];
  if (D.side && D.result) {
    var E = evaluate(t), e = E.byId[t.id];
    if (e) e.flags.forEach(function (k) {
      if (k === 'risk') al.push('Riesgo por encima de tu máximo (' + nf(e.maxRisk, 2) + ' USDT). Quedará fuera del plan.');
      if (k === 'maxops') al.push('Esta sería tu operación ' + e.dayN + ' del día y tu límite es ' + e.pv.maxOps + '. Quedará fuera del plan.');
      if (k === 'dayloss') al.push('Tu pérdida del día supera tu límite (' + nf(e.dayLim, 2) + ' USDT). Quedará fuera del plan.');
      if (k === 'riskup') al.push('Después de una pérdida subiste el riesgo por encima de tu máximo (' + nf(e.maxRisk, 2) + ' USDT). Quedará fuera del plan.');
    });
  }
  var bx = $('fx-alerts'); if (bx) bx.innerHTML = al.map(function (x) { return '<div class="fx-alert"><b>!</b><span>' + esc(x) + '</span></div>'; }).join('');
}
function tradeErrors(t) {
  syncSide();
  var e = [], mg = num(D.margin), lv = num(D.lev), a = num(D.pnl), rk = num(D.risk), cr = num(D.capRef);
  if (!D.dt || !isFinite(new Date(D.dt).getTime())) e.push('Indicá la fecha y hora.');
  else if (new Date(D.dt).getTime() > Date.now() + 6 * 36e5) e.push('La fecha no puede estar en el futuro.');
  if (!t.asset) e.push('Escribí el activo operado.');
  if (!(cr > 0)) e.push('Tu capital actual es 0 o negativo: no se pueden registrar operaciones.');
  if (!(mg > 0)) e.push('El margen utilizado debe ser mayor que 0.');
  else if (cr > 0 && mg > cr) e.push('El margen no puede superar tu capital de referencia.');
  if (!(lv >= 1 && lv <= 200)) e.push('El apalancamiento debe estar entre 1x y 200x.');
  var en = numP(D.entry), sl = numP(D.sl), old = D.noPx && (blank(D.entry) || blank(D.sl));   // las viejas se pueden guardar sin completar los precios
  if (!(en > 0) && !(old && blank(D.entry))) e.push('Escribí el precio de entrada (mayor que 0).');
  if (!(sl > 0) && !(old && blank(D.sl))) e.push('Escribí el stop loss (mayor que 0).');
  if (en > 0 && en === sl) e.push('El stop loss no puede ser igual al precio de entrada.');
  if (!D.result) e.push('Elegí el resultado: Win, Loss o Break even.');
  else if (D.result !== 'BE' && !(Math.abs(a) > 0)) e.push('Escribí el P&L en USDT (mayor que 0).');
  else if (D.result === 'BE' && D.pnl !== '' && !isFinite(a)) e.push('El P&L del break even debe ser un número.');
  // Si falta un dato para calcular el riesgo, ya se avisó arriba
  if (!(rk > 0) && !e.length) e.push('El riesgo da menos de 0,01 USDT. Revisá el margen, la palanca y el stop.');
  if (cr > 0 && rk > cr) e.push('Con ese margen, palanca y stop el riesgo supera tu capital de referencia. Revisá los datos.');
  if (D.result === 'LOSS' && cr > 0 && Math.abs(a) > cr) e.push('La pérdida no puede ser mayor que tu capital de referencia.');
  if (!D.setups.length && !D.noSetup && S.setups.some(function (s) { return s.active; })) e.push('Elegí el setup de la operación.');
  if (D.imgBusy) e.push('Esperá a que terminen de cargar las imágenes.');
  if (D.plan === null) e.push('Respondé si cumpliste tu plan.');
  return e;
}
function showErr(list) { var x = $('fx-terr'); x.innerHTML = list.map(esc).join('<br>'); x.hidden = false; }
function saveTrade(btn) {
  var t = draftTrade(), err = tradeErrors(t);
  if (err.length) { showErr(err); return; }
  var isNew = !D.id;
  btn.disabled = true;
  api('trade_save', { id: D.id, dt: D.dt, asset: t.asset, capRef: D.capRef, margin: D.margin, lev: D.lev, entry: D.entry, sl: D.sl, result: D.result, pnl: D.pnl, risk: D.risk, plan: D.plan, broken: t.broken, setups: D.setups, notes: D.notes, charts: D.chartsMod ? D.charts.map(function (c) { return c.key || c.data; }) : undefined })
    .then(function (res) {
      btn.disabled = false;
      if (!res.ok) { showErr(res.errors || ['No se pudo guardar.']); return; }
      closeTrade(); render();
      var e = evaluate().byId[res.id];
      if (e) toast('Operación #' + pad(e.num) + (isNew ? ' registrada' : ' actualizada'), usdS(e.t.pnl) + ' USDT · ' + (e.inPlan ? 'dentro del plan' : 'fuera del plan'), e.inPlan ? '' : 'd');
    });
}
function delTrade() {
  var id = D.id, n = D.num;
  confirmBox({ k: 'Eliminar operación', title: '¿Eliminar la operación #' + pad(n) + '?', text: 'Se borra de la bitácora y todas las métricas se recalculan. No se puede deshacer.', yes: 'Eliminar', danger: true,
    onYes: function () {
      return api('trade_delete', { id: id }).then(function (res) {
        if (!res.ok) { toast('No se pudo eliminar', (res.errors || []).join(' '), 'd'); return; }
        closeTrade(); render(); toast('Operación eliminada', 'Métricas recalculadas.');
      });
    } });
}

/* ════════ calculadora de palanca ════════
   Con entrada, stop y riesgo: distancia al stop → posición = riesgo ÷ (distancia + comisiones).
   Con un margen de alrededor de riesgo × 10 sale la palanca, redondeada a un número entero; después el margen se ajusta para que
   margen × palanca dé esa posición exacta. Así, si toca el stop, la pérdida total (precio + comisiones) es el riesgo elegido, ni más ni menos.
   La palanca queda entre 5x y 20x para stops de 2% a 0,5%. */
var C = null;
function fp(n) { return Number(n).toLocaleString('es-AR', { maximumFractionDigits: n < 1 ? 8 : n < 100 ? 4 : 2 }); }
// Usa el riesgo para el próximo trade (el del plan, ajustado por las reglas del día)
function calcBase() { var n = nextRisk(); return { cap: n.cap, pct: n.pct, maxRisk: n.stop ? n.base : n.amt, adj: !n.stop && n.amt < n.base - 0.004, stop: n.stop }; }
var MARGIN_X = 10;
// Comisión del exchange en % por lado: se paga al entrar y al salir. Se recuerda la última usada en este navegador.
var FEE_DEF = '0,05';
function feeSaved() { try { return localStorage.getItem('fx-fee') || FEE_DEF; } catch (e) { return FEE_DEF; } }
function feeKeep(v) { try { localStorage.setItem('fx-fee', v); } catch (e) {} }
// Comisiones de entrada y de salida en el stop, como fracción de la posición
function feeRate(en, sl, fee) { return fee / 100 * (1 + sl / en); }
function openCalc() {
  var b = calcBase();
  if (!C) C = { entry: '', sl: '', risk: '', auto: '', fee: feeSaved() };
  if (String(C.fee).trim() === '') C.fee = feeSaved();
  // Si no lo cambió a mano, se actualiza con el riesgo de este momento
  if (String(C.risk).trim() === '' || C.risk === C.auto) C.risk = C.auto = b.maxRisk > 0 ? dec(r2(b.maxRisk)) : '';
  var dr = $('fx-cdr'); dr.hidden = false; drawCalc(); syncLock();
  requestAnimationFrame(function () { requestAnimationFrame(function () { dr.classList.add('on'); var i = $('cf-entry'); if (i && window.innerWidth > 768) i.focus(); }); });
}
function closeCalc() { var dr = $('fx-cdr'); dr.classList.remove('on'); setTimeout(function () { dr.hidden = true; syncLock(); }, 300); }
function cin(k, lab, help, unit) { return fld(lab, '<div class="fx-in"><input id="cf-' + k + '" data-cf="' + k + '" value="' + esc(C[k]) + '" inputmode="decimal" autocomplete="off"/><span>' + (unit || 'USDT') + '</span></div>', 'cf-' + k, help); }
function drawCalc() {
  var b = calcBase();
  $('fx-cb').innerHTML = '<div class="fx-dsec"><div class="fx-calc"><span>Capital actual: <b>' + usd(b.cap) + ' USDT</b></span><span>Riesgo para este trade: <b>' + nf(b.maxRisk, 2) + ' USDT</b>' + (b.adj ? ' (ajustado por las reglas de hoy)' : ' (' + pc(b.pct, 2) + ')') + '</span><small>Tomado de tu plan v' + S.plans.length + '.</small></div>' +
    (b.stop ? '<div class="fx-alert" style="margin-top:10px"><b>!</b><span>' + esc(b.stop) + ' Según tu plan, hoy no deberías operar más.</span></div>' : '') + '</div>' +
    '<div class="fx-dsec"><h4><i>1</i>Tu entrada</h4><div class="fx-f2">' + cin('entry', 'Precio de entrada', '<span id="cf-entry-h"></span>') + cin('sl', 'Stop loss', '<span id="cf-sl-h"></span>') + '</div>' +
    '<div class="fx-f2">' + cin('risk', 'Riesgo por operación', '<span id="cf-risk-h"></span>') + cin('fee', 'Comisión', 'Por lado: se cobra al entrar y al salir. Mirá la de tu exchange.', '%') + '</div></div>' +
    '<div class="fx-dsec"><h4><i>2</i>Resultado</h4><div id="fx-cres" class="fx-cres" aria-live="polite"></div></div>';
  calcLive();
}
function calcRead() {
  var b = calcBase(), en = numP(C.entry), sl = numP(C.sl), rk = num(C.risk), fee = numP(C.fee), r = { b: b, errs: [], warns: [] };
  if (!(b.maxRisk > 0)) { r.errs.push('Tu capital actual es 0 o negativo: no hay riesgo disponible.'); return r; }
  if (!(en > 0) || !(sl > 0)) return r;   // todavía sin datos
  if (en === sl) { r.errs.push('El stop loss no puede ser igual al precio de entrada.'); return r; }
  if (!(rk > 0)) { r.errs.push('Escribí el riesgo por operación (mayor que 0).'); return r; }
  if (rk > b.cap) { r.errs.push('El riesgo no puede superar tu capital actual (' + usd(b.cap) + ' USDT).'); return r; }
  if (!(fee >= 0 && fee <= 1)) { r.errs.push('Escribí la comisión en % (entre 0 y 1). Si no pagás, poné 0.'); return r; }
  r.side = sl < en ? 'LONG' : 'SHORT';
  r.dist = Math.abs(en - sl) / en;
  r.feeRate = feeRate(en, sl, fee);
  r.pos = rk / (r.dist + r.feeRate);         // posición (nocional) para perder exactamente el riesgo, comisiones incluidas
  r.lev = Math.max(1, Math.min(200, Math.round(r.pos / Math.min(rk * MARGIN_X, b.cap))));   // stops de más de 10%: 1x
  if (r.pos / r.lev > b.cap) r.lev = Math.min(200, Math.ceil(r.pos / b.cap));   // el margen no puede pasar el capital
  var mg = r2(Math.min(r.pos / r.lev, b.cap));
  r.short = r.pos / r.lev > b.cap + 0.005;   // ni con 200x y todo el capital se llega a esa posición
  r.posUse = r2(mg * r.lev);
  r.fees = r2(r.posUse * r.feeRate);
  r.loss = r2(r.posUse * (r.dist + r.feeRate));
  r.liq = r.side === 'LONG' ? en * (1 - 1 / r.lev) : en * (1 + 1 / r.lev);   // aproximado: margen aislado, sin mantenimiento ni comisiones
  r.en = en; r.sl = sl; r.mg = mg; r.rk = rk;
  if (rk > b.maxRisk + 0.01) r.warns.push(['wr', 'Ese riesgo supera el que te permite tu plan para este trade (' + nf(b.maxRisk, 2) + ' USDT).']);
  if (r.short) r.warns.push(['d', 'Tu stop está demasiado cerca de la entrada: con 200x y todo tu capital como margen arriesgás ' + nf(r.loss, 2) + ' USDT, menos que lo elegido.']);
  // Si la distancia al stop es mayor o casi igual a la de liquidación (≈ 1 ÷ palanca), te liquidan antes del stop.
  if (r.dist >= 0.9 / r.lev) {
    r.warns.push([r.dist >= 1 / r.lev ? 'd' : 'wr', 'Con ' + r.lev + 'x la liquidación (≈ ' + fp(r.liq) + ') queda ' + (r.dist >= 1 / r.lev ? 'antes que' : 'muy cerca de') + ' tu stop: bajá el riesgo.']);
  }
  return r;
}
function calcLive() {
  var box = $('fx-cres'); if (!box || !C) return;
  var r = calcRead(), h = '', f = $('fx-cf');
  $('cf-entry-h').innerHTML = priceHint(C.entry); $('cf-sl-h').innerHTML = priceHint(C.sl);
  var rk = num(C.risk);
  $('cf-risk-h').innerHTML = 'Lo que perdés en total si toca el stop, con comisiones incluidas' + (rk > 0 && r.b.cap > 0 ? ': <b>' + pc(rk / r.b.cap * 100, 2) + '</b> de tu capital' : '') + '. Por defecto, el riesgo de tu plan. Podés cambiarlo.';
  if (r.errs.length) h = r.errs.map(function (x) { return '<div class="fx-alert"><b>!</b><span>' + esc(x) + '</span></div>'; }).join('');
  else if (!r.side) h = '<div class="fx-cempty">Escribí el precio de entrada y el stop loss para calcular la palanca.</div>';
  else {
    h = '<div class="fx-chero">' +
      '<div class="main"><small>Palanca a usar</small><b>' + r.lev + 'x</b><span>' + 'Con ' + nf(r.mg, 2) + ' USDT de margen.' + '</span></div>' +
      '<div><small>Margen a usar</small><b>' + nf(r.mg, 2) + '</b><span>USDT · ' + pc(r.mg / r.b.cap * 100, 1) + ' del capital</span></div>' +
      '<div><small>Dirección</small><b><em class="fx-side ' + (r.side === 'LONG' ? 'L' : 'S') + '">' + r.side + '</em></b><span>Stop ' + (r.side === 'LONG' ? 'debajo' : 'encima') + ' de la entrada</span></div>' +
      '<div><small>Distancia al stop</small><b>' + pc(r.dist * 100, 2) + '</b><span>' + fp(r.en) + ' → ' + fp(r.sl) + '</span></div>' +
      '<div><small>Pérdida total si toca el stop</small><b class="dn">−' + nf(r.loss, 2) + '</b><span>USDT · ' + pc(r.loss / r.b.cap * 100, 2) + ' del capital' + (r.fees > 0 ? ' · incluye ' + nf(r.fees, 2) + ' de comisiones' : '') + '</span></div></div>' +
      kv('Pérdida por precio', nf(r2(r.loss - r.fees), 2) + ' USDT') +
      kv('Comisiones (entrada + salida)', nf(r.fees, 2) + ' USDT') +
      kv('Pérdida total', '<b class="dn">' + nf(r.loss, 2) + ' USDT</b>') +
      kv('Liquidación aproximada', fp(r.liq)) +
      r.warns.map(function (w) { return '<div class="fx-alert ' + w[0] + '"><b>!</b><span>' + esc(w[1]) + '</span></div>'; }).join('') +
      '<p class="fx-sm">La liquidación es aproximada (margen aislado, sin contar comisiones ni margen de mantenimiento). Verificala en el exchange antes de abrir.</p>';
  }
  box.innerHTML = h;
  if (f) f.innerHTML = '<button type="button" class="fx-btn full" data-act="calc-use"' + (r.side && !r.errs.length ? '' : ' disabled') + '><i class="fa-solid fa-plus"></i>Registrar operación con estos datos</button>';
}
// Abre el registro de operación con entrada, stop, margen, palanca y riesgo ya completados
function calcUse() {
  var r = calcRead(); if (!r.side || r.errs.length) return;
  closeCalc(); openTrade(null);
  D.entry = decP(r.en); D.sl = decP(r.sl); D.margin = dec(r2(r.mg)); D.lev = String(r.lev);
  drawForm();
}

/* ════════ ventanas · avisos ════════ */
var CONF = null;
/* ════════ compartir resultados (las tarjetas las dibuja futuros-compartir.js) ════════ */
var SH = null;   // { id: operación o null = track record, blob, seq }
var SHO = { theme: 'toro', story: false, prices: true, rr: true, plan: false, amount: false, period: 'all', name: null };
(function () {
  try { var o = JSON.parse(localStorage.getItem('fx-share') || '{}'); if (o.v !== 2) delete o.plan;   // antes venía tildado: arranca destildado para todos
    ['theme', 'story', 'prices', 'rr', 'plan', 'amount'].forEach(function (k) { if (typeof o[k] === typeof SHO[k]) SHO[k] = o[k]; }); if (o.who === BOOT.nombre && typeof o.name === 'string') SHO.name = o.name; } catch (e) {}
  if (SHO.name == null) SHO.name = String(BOOT.nombre || '').split(' ')[0];
  if (!window.FXShare || !FXShare.THEMES.some(function (t) { return t[0] === SHO.theme; })) SHO.theme = 'toro';
})();
function shareKeep() { try { localStorage.setItem('fx-share', JSON.stringify({ v: 2, theme: SHO.theme, story: SHO.story, prices: SHO.prices, rr: SHO.rr, plan: SHO.plan, amount: SHO.amount, name: SHO.name, who: BOOT.nombre })); } catch (e) {} }
function shareR(x) { return nf(x, 2).replace(/,00$|(,\d)0$/, '$1'); }
function sharePrice(n) { return Number(n).toLocaleString('es-AR', { maximumFractionDigits: 8 }); }
function sharePeriods() { var t = todayKey(); return [['all', 'Todo', ''], ['year', 'Este año', t.slice(0, 4)], ['month', 'Este mes', t.slice(0, 7)]]; }
function shareOp(e) {
  var t = e.t, d = new Date(t.ts), roe = t.margin > 0 ? t.pnl / t.margin * 100 : e.capBefore > 0 ? t.pnl / e.capBefore * 100 : 0, r = e.maxRisk > 0 ? t.pnl / e.maxRisk : 0, c = [];
  if (SHO.prices && t.entry > 0) c.push(['Entrada', sharePrice(t.entry)]);
  if (SHO.prices && t.sl > 0) c.push(['Stop', sharePrice(t.sl)]);
  if (SHO.plan) c.push(['Plan', e.inPlan ? 'Cumplido' : 'No cumplido']);
  var o = { type: 'op', kind: t.pnl < -0.004 ? 'loss' : 'win', flat: Math.abs(t.pnl) <= 0.004, title: t.asset, side: t.side, meta: (t.lev > 0 ? nf(t.lev, t.lev % 1 ? 1 : 0) + 'x  ' : '') + 'Perpetuo',
    big: pcS(roe, 1), cap: t.margin > 0 ? (t.pnl < -0.004 ? '' : 'sobre el margen') : 'sobre la cuenta', amount: SHO.amount && t.pnl >= -0.004 ? usdS(t.pnl) + ' USDT' : '', cols: c, name: SHO.name.trim(),
    date: d.getDate() + ' ' + MES[d.getMonth()] + ' ' + d.getFullYear() + ' · ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) };
  if (!SHO.rr) return o;
  if (r > 0.004) { o.sub = '1:' + shareR(r); o.subCap = 'riesgo / beneficio'; }
  else if (r < -0.004) { o.sub = '−' + shareR(r) + 'R'; o.subCap = r < -1.02 ? 'más que el riesgo planeado' : r > -0.98 ? 'menos que el riesgo planeado' : 'el riesgo planeado'; }
  return o;
}
function shareTrack(E) {
  var px = sharePeriods().filter(function (p) { return p[0] === SHO.period; })[0][2], L = E.list.filter(function (e) { return e.date.indexOf(px) === 0; }), s = stats(L), P = periodStats(E, px), n = new Date();
  var a = L[0].date.split('-'), z = L[L.length - 1].date.split('-'), ma = MES[+a[1] - 1], mz = MES[+z[1] - 1];
  var span = a[0] !== z[0] ? ma + ' ' + a[0] + ' a ' + mz + ' ' + z[0] : ma === mz ? mz + ' ' + z[0] : ma + ' a ' + mz + ' ' + z[0], ret = P.ret || 0;
  var c = [['Operaciones', String(s.n)], ['Win rate', s.wr == null ? '—' : pc(s.wr, 0)]];
  if (SHO.rr) c.push(['R:R real', s.rr == null ? '—' : '1:' + shareR(s.rr)]);
  if (SHO.plan) c.push(['Plan cumplido', pc(s.cmp, 0)]);
  return { type: 'track', kind: s.pnl < -0.004 ? 'loss' : 'win', flat: Math.abs(s.pnl) <= 0.004, title: 'Mi track record', meta: 'Futuros · ' + span, big: pcS(ret, Math.abs(ret) < 100 ? 2 : 1), cap: 'de rendimiento',
    amount: SHO.amount ? usdS(s.pnl) + ' USDT' : '', cols: c, curve: [L[0].capBefore].concat(L.map(function (e) { return e.capAfter; })), name: SHO.name.trim(), date: n.getDate() + ' ' + MES[n.getMonth()] + ' ' + n.getFullYear() };
}
function shareData() {
  var E = evaluate();
  if (SH.id == null) return E.list.length ? shareTrack(E) : null;
  return E.byId[SH.id] ? shareOp(E.byId[SH.id]) : null;
}
function openShare(id) {
  var E = evaluate(); if (!window.FXShare || (id == null ? !E.list.length : !E.byId[id])) return;
  SH = { id: id, blob: null, seq: 0 }; if (id == null) SHO.period = 'all';
  function chk(k, lab) { return '<label class="fx-sh-ck"><input type="checkbox" data-sh="' + k + '"' + (SHO[k] ? ' checked' : '') + '/><span>' + lab + '</span></label>'; }
  function seg(act, L, on) { return '<div class="fx-seg sm" role="group">' + L.map(function (o) { return '<button type="button" class="' + (o[0] === on ? 'on' : '') + '" aria-pressed="' + (o[0] === on) + '" data-act="' + act + '" data-v="' + o[0] + '"' + (o[3] ? ' disabled' : '') + '>' + o[1] + '</button>'; }).join('') + '</div>'; }
  var per = sharePeriods().map(function (p) { return [p[0], p[1], p[2], !E.list.some(function (e) { return e.date.indexOf(p[2]) === 0; })]; });
  var op = id == null ? null : E.byId[id], hasR = !op || (op.maxRisk > 0 && Math.abs(op.t.pnl / op.maxRisk) > 0.004);   // en break even no hay R:R para mostrar
  $('fx-mbox').classList.add('wide');
  openModal('<div class="fx-sh"><div class="fx-sh-l"><canvas id="fx-sh-cv" width="1080" height="1350" role="img" aria-label="Vista previa de la tarjeta"></canvas></div><div class="fx-sh-r">' +
    '<button type="button" class="fx-x fx-sh-x" data-act="mclose" aria-label="Cerrar">✕</button><span class="fx-k gd">' + (id == null ? 'Track record' : 'Operación #' + pad(E.byId[id].num)) + '</span><h3>Compartí tus <span class="gt">resultados</span></h3>' +
    '<div class="fx-sh-f"><span>Diseño</span><div class="fx-sh-t">' + FXShare.THEMES.map(function (t) { var on = t[0] === SHO.theme; return '<button type="button" class="' + (on ? 'on' : '') + '" aria-pressed="' + on + '" data-act="sh-theme" data-v="' + t[0] + '"><canvas width="216" height="270" data-th="' + t[0] + '" aria-hidden="true"></canvas>' + t[1] + '</button>'; }).join('') + '</div></div>' +
    (id == null ? '<div class="fx-sh-f"><span>Período</span>' + seg('sh-period', per, SHO.period) + '</div>' : '') +
    '<div class="fx-sh-f"><span>Tamaño</span>' + seg('sh-size', [['0', 'Publicación'], ['1', 'Historia']], SHO.story ? '1' : '0') + '</div>' +
    '<div class="fx-sh-f"><span>Qué mostrar</span><div class="fx-sh-cks">' + (id == null ? '' : chk('prices', 'Precios')) + (hasR ? chk('rr', 'R:R') : '') + chk('plan', 'Cumplimiento del plan') + (id != null && E.byId[id].t.pnl < -0.004 ? '' : chk('amount', 'Monto en USDT')) + '</div></div>' +
    '<div class="fx-fld"><label for="fx-sh-name">Nombre en la tarjeta</label><div class="fx-in"><input id="fx-sh-name" data-sh="name" maxlength="30" autocomplete="off" value="' + esc(SHO.name) + '"/></div></div>' +
    '<div class="fx-err" id="fx-sh-err" hidden></div>' +
    '<div class="fx-mbtns"><button type="button" class="fx-btn ghost sm" data-act="sh-copy" disabled><i class="fa-regular fa-copy"></i>Copiar</button><button type="button" class="fx-btn ghost sm" data-act="sh-down" disabled><i class="fa-solid fa-download"></i>Descargar</button>' +
    '<button type="button" class="fx-btn sm fx-sh-send" data-act="sh-send" disabled><i class="fa-solid fa-share-nodes"></i>Compartir</button></div></div></div>');
  drawShare(true);
}
// Abre el menú de compartir del celular (WhatsApp, Discord, Instagram…) o de la compu con la imagen ya cargada.
// Si el navegador no lo permite, la deja copiada para pegarla en el chat.
function shareSend() {
  if (!SH || !SH.blob) return;
  var f = null;
  try { f = new File([SH.blob], shareName(), { type: 'image/png' }); if (!navigator.share || !navigator.canShare || !navigator.canShare({ files: [f] })) f = null; } catch (e) { f = null; }
  if (!f) { shareCopy('Pegala en WhatsApp, Discord o donde quieras.'); return; }
  navigator.share({ files: [f] }).catch(function (e) { if (e && e.name !== 'AbortError') toast('No se pudo compartir', 'Usá Copiar o Descargar.', 'd'); });
}
function shareBtns(on) { ['sh-copy', 'sh-down', 'sh-send'].forEach(function (a) { var b = $('fx-mbox').querySelector('[data-act="' + a + '"]'); if (b) b.disabled = !on; }); }
function drawShare(thumbs) {
  var me = SH, d = shareData(), cv = $('fx-sh-cv'), er = $('fx-sh-err'); if (!me || !d || !cv) return;
  var seq = ++me.seq, stale = function () { return SH !== me || me.seq !== seq; };
  me.blob = null; shareBtns(false);
  FXShare.draw(cv, d, { theme: SHO.theme, story: SHO.story, stale: stale }).then(function (ok) {
    if (!ok) return; er.hidden = true;
    cv.toBlob(function (b) { if (stale() || !b) return; me.blob = b; shareBtns(true); }, 'image/png');
  }).catch(function () { if (stale()) return; er.textContent = 'No se pudo armar la imagen. Revisá tu conexión y elegí el diseño de nuevo.'; er.hidden = false; });
  if (thumbs) [].forEach.call($('fx-mbox').querySelectorAll('[data-th]'), function (k) { FXShare.draw(k, d, { theme: k.getAttribute('data-th'), w: 216, stale: stale }).catch(function () {}); });
}
function shareName() {
  var e = SH.id == null ? null : evaluate().byId[SH.id];
  return 'tu1btc-' + (e ? e.t.asset.toLowerCase().replace(/[^a-z0-9]+/g, '') + '-' + e.date : 'track-record-' + todayKey()) + '.png';
}
function shareDown() {
  if (!SH || !SH.blob) return;
  var a = document.createElement('a'), u = URL.createObjectURL(SH.blob);
  a.href = u; a.download = shareName(); document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 10000);
  toast('Imagen descargada', 'Ya podés subirla a tus redes.');
}
function shareCopy(msg) {
  if (!SH || !SH.blob) return;
  var no = function () { toast('No se pudo copiar', 'Tu navegador no lo permite. Usá Descargar.', 'd'); };
  if (!navigator.clipboard || !window.ClipboardItem) { no(); return; }
  navigator.clipboard.write([new ClipboardItem({ 'image/png': SH.blob })]).then(function () { toast('Imagen copiada', msg || 'Pegala donde quieras compartirla.'); }, no);
}
function shareSet(btn, k, v) {
  SHO[k] = v; shareKeep();
  [].forEach.call(btn.parentNode.children, function (x) { var on = x === btn; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on); });
  drawShare(k === 'period');
}

function openModal(html) { $('fx-mbox').innerHTML = html; $('fx-modal').hidden = false; syncLock(); }
function closeModal() { $('fx-modal').hidden = true; $('fx-mbox').innerHTML = ''; $('fx-mbox').classList.remove('wide'); CONF = null; SH = null; syncLock(); }
function confirmBox(o) {
  CONF = o;
  openModal('<span class="fx-k ' + (o.danger ? 'dn' : 'gd') + '">' + esc(o.k) + '</span><h3>' + esc(o.title) + '</h3><p>' + esc(o.text) + '</p>' +
    '<div class="fx-mbtns"><button type="button" class="fx-btn ghost sm" data-act="mclose">Cancelar</button><button type="button" class="fx-btn sm ' + (o.danger ? 'danger' : '') + '" data-act="myes">' + esc(o.yes) + '</button></div>');
}
function toast(title, text, type) {
  var el = document.createElement('div');
  el.className = 'fx-toast' + (type ? ' ' + type : '');
  el.innerHTML = '<b>' + esc(title) + '</b>' + (text ? '<p>' + esc(text) + '</p>' : '');
  $('fx-toasts').appendChild(el);
  requestAnimationFrame(function () { el.classList.add('on'); });
  setTimeout(function () { el.classList.remove('on'); setTimeout(function () { el.remove(); }, 350); }, 4200);
}

/* ── feedback: mensajes que el super admin le deja al usuario ── */
function renderFb(v) {
  var h = head('Feedback · ' + esc(BOOT.nombre), FB.admin ? 'Escribile a <span class="gt">' + esc(BOOT.nombre) + '</span>' : 'Tu <span class="gt">feedback</span>',
    FB.admin ? 'Lo que envíes sale firmado por vos y le llega también por email.' : 'Comentarios y correcciones sobre tu trading.');
  if (FB.admin) h += '<div class="fx-card"><div class="fx-fld"><label for="fx-fb-in">Nuevo mensaje</label><textarea id="fx-fb-in" class="fb-textarea" rows="4" maxlength="' + FB.max + '" placeholder="Ej: superaste tu riesgo máximo en dos operaciones. Volvé al 1% de tu plan."></textarea></div>' +
    '<div class="fx-err" id="fx-fb-err" role="alert" style="margin-top:12px" hidden></div>' +
    '<div style="margin-top:14px"><button type="button" class="fx-btn sm" data-act="fb-send"><i class="fa-solid fa-paper-plane"></i>Enviar feedback</button></div></div>';
  h += FB.items.length ? '<ul class="fb-list fx-fbl">' + FB.items.map(function (f) {
      return '<li class="fb-item' + (f.unread ? ' unread' : '') + '"><div class="fb-item-h"><span class="fb-author"><i class="fa-solid fa-user-tie"></i> ' + esc(f.author) + '</span><span class="fb-date">' + fts(f.at) + '</span>' +
        (f.unread ? '<span class="badge badge-orange">' + (FB.admin ? 'Sin leer' : 'Nuevo') + '</span>' : FB.admin ? '<span class="badge badge-green"><i class="fa-solid fa-check-double"></i> Leído</span>' : '') +
        (FB.admin ? '<button type="button" class="fx-x del fb-del" data-act="fb-del" data-id="' + f.id + '" title="Eliminar mensaje" aria-label="Eliminar mensaje"><i class="fa-solid fa-trash"></i></button>' : '') +
        '</div><div class="fb-msg">' + esc(f.msg).replace(/\n/g, '<br>') + '</div></li>';
    }).join('') + '</ul>'
    : '<div class="fx-empty fx-fbl"><h3>' + (FB.admin ? 'Todavía no le escribiste' : 'Todavía no tenés mensajes') + '</h3><p>' + (FB.admin ? 'Tus mensajes van a quedar guardados acá.' : 'Cuando te dejemos un feedback, lo vas a ver acá y te avisamos por email.') + '</p></div>';
  v.innerHTML = bgWrap(h);
  if (FB.n && !FB.admin) fbRead();
}
// El usuario abrió la pestaña: se marcan como leídos y se borra el contador (los nuevos siguen resaltados en esta visita)
function fbRead() {
  api('feedback_read').then(function (res) {
    if (!res.ok || !res.feedback) return;
    FB = res.feedback; FB.n = 0;
    [].forEach.call(document.querySelectorAll('.nav-count:not(.red), .avatar-dot'), function (x) { x.remove(); });
    render();
  });
}
function fbSend(btn) {
  var er = $('fx-fb-err'); btn.disabled = true; er.hidden = true;
  api('feedback_send', { message: $('fx-fb-in').value }).then(function (res) {
    btn.disabled = false;
    if (!res.ok) { er.innerHTML = (res.errors || []).map(esc).join('<br>'); er.hidden = false; return; }
    FB = res.feedback; render();
    if (res.emailOk) toast('Feedback enviado', 'Le avisamos por email a ' + BOOT.nombre + '.');
    else toast('Feedback guardado', 'Lo va a ver en su pestaña Feedback, pero no se pudo enviar el aviso por email.', 'd');
  });
}
function fbDelete(id) {
  confirmBox({ k: 'Eliminar mensaje', title: '¿Eliminar este mensaje?', yes: 'Eliminar', danger: true, text: BOOT.nombre + ' deja de verlo. No se puede deshacer.',
    onYes: function () {
      return api('feedback_delete', { id: id }).then(function (res) {
        if (!res.ok) { toast('No se pudo eliminar', (res.errors || []).join(' '), 'd'); return; }
        FB = res.feedback; closeModal(); render(); toast('Mensaje eliminado', '');
      });
    } });
}

/* ════════ eventos ════════ */
var root = $('fx');
root.addEventListener('click', function (ev) {
  var b = ev.target.closest('[data-act]'); if (!b || !root.contains(b)) return;
  var a = b.getAttribute('data-act'), v = b.getAttribute('data-v');
  switch (a) {
    case 'tab': go(v); break;
    case 'fb-send': fbSend(b); break;
    case 'fb-del': fbDelete(+b.getAttribute('data-id')); break;
    case 'filter': UI.filter = v; saveUI(); render(); break;
    case 'filter-go': UI.filter = v; go('log'); break;
    case 'bal-view': balOpen(v); break;
    case 'bal-move': balMove(+v); break;
    case 'bal-year': balOpen('m', +v); break;
    case 'bal-month': balOpen('d', null, +v); break;
    case 'bal-day':
      BAL.day = BAL.day === v ? null : v; render();
      var bd = $('fx-bal-day'); if (bd) bd.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); break;
    case 'new': openTrade(null); break;
    case 'edit': openTrade(+b.getAttribute('data-id')); break;
    case 'close': closeTrade(); break;
    case 'tset':
      var k = b.getAttribute('data-k');
      if (k === 'plan') { D.plan = v === '1'; if (D.plan) D.broken = []; }
      else D[k] = v;
      drawForm(); break;
    case 'acc': openAccounts(); break;
    case 'acc-go': switchAccount(+b.getAttribute('data-id')); break;
    case 'acc-new': newAccount(); break;
    case 'acc-cancel': NEWACC = false; PD = null; render(); window.scrollTo(0, 0); break;
    case 'acc-ren': renameAccount(+b.getAttribute('data-id')); break;
    case 'acc-ren-ok': renameAccountOk(b, +b.getAttribute('data-id')); break;
    case 'acc-del': deleteAccount(+b.getAttribute('data-id')); break;
    case 'calc': openCalc(); break;
    case 'cclose': closeCalc(); break;
    case 'calc-use': calcUse(); break;
    case 'img-pick': var fi = $('fx-file'); if (fi) { fi.value = ''; fi.click(); } break;
    case 'img-del': D.charts.splice(+v, 1); D.chartsMod = true; D.imgErr = ''; drawForm(); break;
    case 'shot': openShot(+v); break;
    case 'shot-x': closeShot(); break;
    case 'setup-by': UI.setupBy = v; saveUI(); render(); break;
    case 'tsetup':
      var si = D.setups.indexOf(+v); if (si > -1) D.setups.splice(si, 1); else D.setups.push(+v);
      drawForm(); break;
    case 'tbroke':
      var i = D.broken.indexOf(v); if (i > -1) D.broken.splice(i, 1); else D.broken.push(v);
      drawForm(); break;
    case 'tsave': saveTrade(b); break;
    case 'tdel': delTrade(); break;
    case 'pf-add':
      PD.rules.push({ id: 'u' + Date.now().toString(36), text: '', auto: null });
      $('fx-pf-rules').innerHTML = rulesEdHTML(); $('fx-pf-prev').innerHTML = planPreviewHTML();
      var ins = $('fx-pf-rules').querySelectorAll('input'); if (ins.length) ins[ins.length - 1].focus(); break;
    case 'pf-del':
      PD.rules.splice(+b.getAttribute('data-i'), 1);
      $('fx-pf-rules').innerHTML = rulesEdHTML(); $('fx-pf-prev').innerHTML = planPreviewHTML(); break;
    case 'plan-review': planReview(false); break;
    case 'plan-review-edit': planReview(true); break;
    case 'plan-reset': PD = null; render(); break;
    case 'plan-activate': planActivate(b, b.getAttribute('data-edit') === '1'); break;
    case 'mclose': closeModal(); break;
    case 'share': openShare(b.hasAttribute('data-id') ? +b.getAttribute('data-id') : null); break;
    case 'sh-theme': shareSet(b, 'theme', v); break;
    case 'sh-size': shareSet(b, 'story', v === '1'); break;
    case 'sh-period': shareSet(b, 'period', v); break;
    case 'sh-down': shareDown(); break;
    case 'sh-copy': shareCopy(); break;
    case 'sh-send': shareSend(); break;
    case 'myes':
      if (CONF && CONF.onYes) { b.disabled = true; var fn = CONF.onYes; Promise.resolve(fn()).then(closeModal); } else closeModal();
      break;
  }
});
root.addEventListener('input', function (ev) {
  var el = ev.target;
  if (el.hasAttribute('data-cf') && C) { C[el.getAttribute('data-cf')] = el.value; if (el.id === 'cf-fee' && numP(el.value) >= 0 && numP(el.value) <= 1) feeKeep(el.value); calcLive(); }
  else if (el.hasAttribute('data-tf') && D) { var tk = el.getAttribute('data-tf'); D[tk] = el.value; liveForm(); }
  else if (el.getAttribute('data-sh') === 'name' && SH) { SHO.name = el.value; shareKeep(); shareBtns(false); clearTimeout(SH.t); SH.t = setTimeout(function () { drawShare(true); }, 250); }
  else if (el.hasAttribute('data-pf') && PD) { PD[el.getAttribute('data-pf')] = el.value; var p = $('fx-pf-prev'); if (p) p.innerHTML = planPreviewHTML(); }
  else if (el.hasAttribute('data-pr') && PD) { PD.rules[+el.getAttribute('data-pr')].text = el.value; var q = $('fx-pf-prev'); if (q) q.innerHTML = planPreviewHTML(); }
});
// Al cambiar la fecha de la operación puede cambiar el plan vigente (reglas): redibujar
root.addEventListener('change', function (ev) {
  if (ev.target.type === 'checkbox' && ev.target.hasAttribute('data-sh') && SH) { SHO[ev.target.getAttribute('data-sh')] = ev.target.checked; shareKeep(); drawShare(true); }
  else if (ev.target.id === 'tf-dt' && D) drawForm();
  else if (ev.target.id === 'fx-file') readImages([].slice.call(ev.target.files || []));
});
// Captura del gráfico: pegar (Ctrl+V) con el formulario abierto, o arrastrar sobre el panel
function imgsFrom(list) { return [].slice.call(list || []).filter(function (f) { return /^image\//.test(f.type); }); }
function imgReady() { return D && !$('fx-dr').hidden; }
document.addEventListener('paste', function (ev) {
  if (!imgReady()) return;
  var f = imgsFrom(ev.clipboardData && ev.clipboardData.files); if (!f.length) return;
  ev.preventDefault(); readImages(f);
});
$('fx-db').addEventListener('dragover', function (ev) { if (!imgReady()) return; ev.preventDefault(); var d = $('fx-db').querySelector('.fx-drop'); if (d) d.classList.add('over'); });
$('fx-db').addEventListener('dragleave', function (ev) { if (ev.target.classList && ev.target.classList.contains('fx-drop')) ev.target.classList.remove('over'); });
$('fx-db').addEventListener('drop', function (ev) {
  if (!imgReady()) return;
  ev.preventDefault(); var d = $('fx-db').querySelector('.fx-drop'); if (d) d.classList.remove('over');
  readImages([].slice.call((ev.dataTransfer && ev.dataTransfer.files) || []));
});
root.addEventListener('click', function (ev) { if (ev.target.id === 'fx-lb') closeShot(); });
$('fx-modal').addEventListener('click', function (ev) { if (ev.target === $('fx-modal')) closeModal(); });
document.addEventListener('keydown', function (ev) {
  if (ev.key === 'Enter' && ev.target.id === 'fx-acc-in') { var ok = document.querySelector('[data-act="acc-ren-ok"]'); if (ok) ok.click(); return; }
  if ($('fx-lb') && (ev.key === 'ArrowLeft' || ev.key === 'ArrowRight')) { openShot(LB + (ev.key === 'ArrowLeft' ? -1 : 1)); return; }
  if (ev.key !== 'Escape') return;
  if ($('fx-lb')) { closeShot(); return; }
  if (!$('fx-modal').hidden) closeModal(); else if (!$('fx-cdr').hidden) closeCalc(); else if (!$('fx-dr').hidden) closeTrade();
});
// Si la página quedó abierta de un día para otro, al volver se recalculan los límites de hoy
var dayShown = todayKey();
document.addEventListener('visibilitychange', function () {
  if (document.hidden || dayShown === todayKey()) return;
  dayShown = todayKey();
  if (hasPlan() && !NEWACC && UI.tab !== 'plan' && UI.tab !== 'fb') render();
});
var rt = null;
window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { if (hasPlan() && UI.tab === 'panel') { var E = evaluate(); drawCap($('fx-ch-cap'), E); } }, 150); });

render();
})();
