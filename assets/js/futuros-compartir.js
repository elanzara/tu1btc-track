/* Trading futuros — tarjetas para compartir. Dibuja la imagen en un <canvas>, en el navegador: nada se sube al servidor.
   Uso: FXShare.draw(canvas, datos, { theme, story }) → Promise. Los datos ya vienen formateados desde futuros.js:
   { kind: 'win'|'loss', type: 'op'|'track', title, side, meta, big, cap, sub, subCap, amount, cols: [[etiqueta, valor]], curve: [n], name, date } */
(function () {
'use strict';

var W = 1080, SITE = 'www.tu1btc.com';
var UP = '#34d86f', DN = '#ff6b6b', ORANGE = '#ff9000', TXT = '#ffffff', TXT2 = '#cfc8bd';
var THEMES = [['toro', 'Toro'], ['luna', 'A la luna'], ['oso', 'Oso'], ['leona', 'Leona'], ['trader', 'Trader'], ['moneda', 'Moneda']];
// Dónde van el logo de la gorra y la moneda sobre cada imagen: [centro x, centro y, ancho, giro en grados].
// up: cuánto sube la figura en el track record, para que la curva no tape la moneda.
var ART = {
  'toro-win': { cap: [738, 232, 205, -3], coin: [781, 819, 94], up: 120 },
  'toro-loss': { cap: [774, 285, 212, 0], coin: [787, 783, 84], up: 80 },
  'luna-win': { cap: [792, 382, 200, 0], coin: [830, 884, 84], up: 168 },
  'luna-loss': { cap: [772, 296, 212, 0], coin: [790, 824, 84], up: 120 },
  'oso-win': { cap: [767, 229, 212, 0], coin: [745, 832, 92], up: 133 },
  'oso-loss': { cap: [765, 258, 212, 0], coin: [745, 835, 92], up: 135 },
  'leona-win': { cap: [785, 208, 205, 0], coin: [783, 792, 86], up: 82 },
  'leona-loss': { cap: [763, 265, 205, 0], coin: [785, 797, 84], up: 125 },
  'trader-win': { cap: [776, 205, 200, 0], coin: [776, 809, 92], up: 80 },
  'trader-loss': { cap: [763, 262, 205, 0], coin: [788, 812, 90], up: 125 }
};

/* ── recursos ── */
var cache = {};
function img(src) {
  if (!cache[src]) cache[src] = new Promise(function (ok, no) {
    var i = new Image(); i.onload = function () { ok(i); }; i.onerror = function () { delete cache[src]; no(new Error('No se pudo cargar ' + src)); }; i.src = src;
  });
  return cache[src];
}
var fontsP = null;
function fonts() {
  if (!fontsP) fontsP = document.fonts && document.fonts.load
    ? Promise.all([500, 600, 700, 800].map(function (w) { return document.fonts.load(w + ' 40px Rubik', 'Añ1%−'); })).catch(function () {})
    : Promise.resolve();
  return fontsP;
}

/* ── dibujo ── */
function font(c, w, s) { c.font = w + ' ' + s + 'px Rubik, sans-serif'; }
function space(c, v) { if ('letterSpacing' in c) c.letterSpacing = v + 'px'; }
// Texto en una línea: achica la letra hasta que entre en max; si llega al mínimo, corta con "…"
function text(c, s, x, y, o) {
  s = String(s); var size = o.size, min = o.min || Math.round(size * 0.45), tr = o.track || 0;
  c.fillStyle = o.color || TXT; c.textAlign = o.align || 'left'; c.textBaseline = 'alphabetic';
  for (;;) {
    font(c, o.w || 500, size); space(c, size * tr);
    if (!o.max || c.measureText(s).width <= o.max || size <= min) break;
    size -= 2;
  }
  if (o.max && c.measureText(s).width > o.max) { while (s.length > 1 && c.measureText(s + '…').width > o.max) s = s.slice(0, -1); s += '…'; }
  c.fillText(s, x, y); var w = c.measureText(s).width; space(c, 0);
  return w;
}
function pillPath(c, x, y, w, h, r) { c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath(); }
function fit(c, i, x, y, w) { var h = w * i.height / i.width; c.drawImage(i, x, y, w, h); return h; }
function centered(c, i, cx, cy, w, deg) { var h = w * i.height / i.width; c.save(); c.translate(cx, cy); c.rotate((deg || 0) * Math.PI / 180); c.drawImage(i, -w / 2, -h / 2, w, h); c.restore(); }
function grad(c, x0, y0, x1, y1, stops) { var g = c.createLinearGradient(x0, y0, x1, y1); stops.forEach(function (s) { g.addColorStop(s[0], s[1]); }); return g; }
function sideMeta(c, d, x, y, o) {
  if (d.side) {
    font(c, 700, 28); var w = c.measureText(d.side).width + 40;
    pillPath(c, x, y - 35, w, 48, 24); c.fillStyle = d.side === 'LONG' ? '#22c55e' : '#f87171'; c.fill();
    text(c, d.side, x + 20, y, { size: 28, w: 700, color: d.side === 'LONG' ? '#04240f' : '#330707' });
    x += w + 18;
  }
  text(c, d.meta, x, y, { size: 32, color: o.color || TXT2, max: o.right - x, min: 22 });
}
function columns(c, cols, y, o) {
  if (!cols.length) return;
  c.fillStyle = o.line; c.fillRect(64, y, W - 128, 2);
  var cw = (W - 128) / cols.length;
  cols.forEach(function (k, i) {
    var x = 64 + cw * i;
    text(c, k[0], x, y + 50, { size: 24, color: o.lab, max: cw - 16 });
    text(c, k[1], x, y + 97, { size: 38, w: 700, color: o.val, max: cw - 16 });
  });
}
function curve(c, pts, x, y, w, h, color, fill) {
  if (!pts || pts.length < 2) return;
  var mn = Math.min.apply(null, pts), mx = Math.max.apply(null, pts); if (mx - mn < 1e-6) { mx += 1; mn -= 1; }
  function X(i) { return x + w * i / (pts.length - 1); }
  function Y(v) { return y + h * (mx - v) / (mx - mn); }
  function path() { c.beginPath(); pts.forEach(function (v, i) { if (i) c.lineTo(X(i), Y(v)); else c.moveTo(X(i), Y(v)); }); }
  if (fill) { path(); c.lineTo(x + w, y + h + 12); c.lineTo(x, y + h + 12); c.closePath(); c.fillStyle = grad(c, 0, y, 0, y + h + 12, [[0, fill], [1, 'rgba(0,0,0,0)']]); c.fill(); }
  path(); c.strokeStyle = color; c.lineWidth = 7; c.lineJoin = 'round'; c.lineCap = 'round'; c.stroke();
  c.beginPath(); c.arc(X(pts.length - 1), Y(pts[pts.length - 1]), 12, 0, 7); c.fillStyle = '#fff'; c.fill(); c.stroke();
}
function footer(c, d, y, H, o) {
  c.fillStyle = o.bg;
  if (H > 1350) { pillPath(c, 40, y, W - 80, 150, 32); c.fill(); } else c.fillRect(0, y, W, 150);
  var l = H > 1350 ? 84 : 64;
  text(c, d.name || 'Trader', l, d.date ? y + 70 : y + 88, { size: 36, w: 700, color: o.tx, max: 470, min: 26 });
  if (d.date) text(c, d.date, l, y + 108, { size: 25, color: o.tx });
  text(c, 'TU1BTC Track', W - l, y + 70, { size: 36, w: 700, color: o.tx, align: 'right' });
  text(c, SITE, W - l, y + 108, { size: 25, color: o.tx, align: 'right' });
}

/* ── fondos ── */
function bullArt(c, name, I, oy, up) {
  var a = ART[name]; c.save(); c.translate(0, oy + up);
  c.drawImage(I.art, 0, 0, W, 1350);
  centered(c, I.logo, a.cap[0], a.cap[1], a.cap[2], a.cap[3]);
  centered(c, I.coin, a.coin[0], a.coin[1], a.coin[2]);
  c.restore();
  if (oy + up > 0) { c.fillStyle = grad(c, 0, oy + up, 0, oy + up + 170, [[0, '#000'], [1, 'rgba(0,0,0,0)']]); c.fillRect(0, oy + up - 1, W, 171); }
}
function coinArt(c, d, I, oy, H) {
  var loss = d.kind === 'loss', cx = d.type === 'track' ? 850 : 845, cy = oy + (d.type === 'track' ? 330 : 520), r = d.type === 'track' ? 250 : 300, rgb = loss ? '190,40,30' : '255,144,0';
  var g = c.createRadialGradient(cx, cy, r * 0.4, cx, cy, r * 2.6); g.addColorStop(0, 'rgba(' + rgb + ',.75)'); g.addColorStop(0.45, 'rgba(' + rgb + ',.2)'); g.addColorStop(1, 'rgba(' + rgb + ',0)');
  c.fillStyle = g; c.fillRect(0, 0, W, H);
  // circuitos que salen de la moneda, como los del logo
  c.strokeStyle = loss ? 'rgba(255,120,100,.4)' : 'rgba(240,193,75,.5)'; c.fillStyle = loss ? '#c4574a' : '#f0c14b'; c.lineWidth = 4;
  [-1.35, -1.0, -0.55, -2.0, -2.45, 0.5, 0.95, 1.5, 2.05, 2.5].forEach(function (a, i) {
    var x0 = cx + Math.cos(a) * r, y0 = cy + Math.sin(a) * r, x1 = cx + Math.cos(a) * (r + 50 + i % 3 * 22), y1 = cy + Math.sin(a) * (r + 50 + i % 3 * 22), y2 = y1 + (Math.sin(a) < 0 ? -1 : 1) * (40 + i % 2 * 40);
    c.beginPath(); c.moveTo(x0, y0); c.lineTo(x1, y1); c.lineTo(x1, y2); c.stroke(); c.beginPath(); c.arc(x1, y2, 7, 0, 7); c.fill();
  });
  var t = document.createElement('canvas'); t.width = t.height = r * 2; var k = t.getContext('2d'); k.drawImage(I.coin, 0, 0, r * 2, r * 2);
  if (loss) { k.globalCompositeOperation = 'source-atop'; k.fillStyle = 'rgba(70,8,4,.5)'; k.fillRect(0, 0, r * 2, r * 2); }
  c.save(); c.translate(cx, cy); c.rotate(loss ? -0.2 : 0.1); c.drawImage(t, -r, -r); c.restore();
}

/* ── tarjeta oscura: texto a la izquierda, figura a la derecha (todos los diseños) ── */
function cardDark(c, d, I, theme, H) {
  var track = d.type === 'track', oy = H > 1350 ? 210 : 0, gap = H > 1350 ? 90 : 0, col = d.kind === 'loss' ? DN : d.flat ? TXT : UP;
  c.fillStyle = '#000'; c.fillRect(0, 0, W, H);
  if (theme === 'moneda') coinArt(c, d, I, oy, H);
  else bullArt(c, theme + '-' + d.kind, I, oy, track ? -ART[theme + '-' + d.kind].up : 0);
  // sombra a la izquierda para que el texto siempre se lea, y abajo para los datos
  c.fillStyle = grad(c, 0, 0, 640, 0, [[0, 'rgba(0,0,0,.85)'], [0.55, 'rgba(0,0,0,.55)'], [1, 'rgba(0,0,0,0)']]); c.fillRect(0, 0, 640, H);
  var fy = oy + (track ? 660 : 860) + (theme === 'moneda' && track ? -60 : 0);
  c.fillStyle = grad(c, 0, fy, 0, fy + 165, [[0, 'rgba(0,0,0,0)'], [1, '#000']]); c.fillRect(0, fy, W, 165); c.fillStyle = '#000'; c.fillRect(0, fy + 164, W, H - fy - 164);
  fit(c, I.logo, 64, oy + 62, 340);
  if (track) {
    text(c, d.title, 64, oy + 300, { size: 54, w: 700, max: 500 });
    text(c, d.meta, 64, oy + 352, { size: 32, color: TXT2, max: 480, min: 22 });
    text(c, d.big, 64, oy + 502, { size: 128, w: 700, color: col, track: -0.03, max: 500 });
    text(c, d.cap, 64, oy + 552, { size: 28, color: TXT2, max: 440 });
    if (d.amount) text(c, d.amount, 64, oy + 604, { size: 36, w: 600, max: 440 });
    curve(c, d.curve, 64, oy + 735 + gap / 2, W - 150, 215 + gap / 2, ORANGE, 'rgba(255,144,0,.45)');
  } else {
    text(c, d.title, 64, oy + 355, { size: 62, w: 700, max: 480 });
    sideMeta(c, d, 64, oy + 420, { right: 560 });
    text(c, d.big, 64, oy + 580, { size: 128, w: 700, color: col, track: -0.03, max: 500 });
    text(c, d.cap, 64, oy + 634, { size: 28, color: TXT2, max: 440 });
    var y = oy + (d.cap ? 634 : 590);   // sin leyenda, lo de abajo sube
    if (d.amount) { y += 58; text(c, d.amount, 64, y, { size: 42, w: 600, max: 420 }); }
    if (d.sub) { text(c, d.sub, 64, y + 116, { size: 76, w: 700, color: col, max: 400 }); text(c, d.subCap, 64, y + 162, { size: 28, color: TXT2, max: 400 }); }
  }
  columns(c, d.cols, oy + gap + 1015, { line: 'rgba(243,210,138,.35)', lab: '#b9b0a2', val: TXT });
  footer(c, d, oy + gap + 1200, H, { bg: ORANGE, tx: '#1c0f00' });
}

function draw(cv, d, o) {
  var base = window.FX_BOOT.shareImg, bull = o.theme !== 'moneda', v = base.v ? '?v=' + base.v : '';
  return Promise.all([img(base.logo), img(base.dir + '/moneda.png' + v), bull ? img(base.dir + '/' + o.theme + '-' + d.kind + '.jpg' + v) : null, fonts()]).then(function (r) {
    var H = o.story ? 1920 : 1350, I = { logo: r[0], coin: r[1], art: r[2] }, b = document.createElement('canvas'), c;
    b.width = W; b.height = H; c = b.getContext('2d');
    cardDark(c, d, I, o.theme, H);
    if (o.stale && o.stale()) return false;   // mientras cargaba se pidió otra tarjeta
    cv.width = o.w || W; cv.height = Math.round(cv.width * H / W);
    var k = cv.getContext('2d'); k.imageSmoothingQuality = 'high'; k.drawImage(b, 0, 0, cv.width, cv.height);
    return true;
  });
}
window.FXShare = { THEMES: THEMES, draw: draw };
})();
