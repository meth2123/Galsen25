(() => {
  const anchor = document.getElementById('piecesBox');
  if (!anchor) return;
  const KEY = 'galsen_custom', root = document.documentElement;
  const NAMES = {pb: '--pb', pw: '--pw', cl: '--cl', cd: '--cd'};
  const clamp = (x, a, b) => Math.max(a, Math.min(b, x));
  const hsl = (h, s, l) => 'hsl(' + Math.round(h) + ',' + Math.round(clamp(s, 0, 1) * 100) + '%,' + Math.round(clamp(l, 0, 1) * 100) + '%)';
  const KING = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 19h20l-1.5-11-5 4.5L12 5 8.5 12.5 3.5 8z" fill="#f2c14e" stroke="#7a5a10" stroke-width="1"/></svg>';
  let img = null, saved = null;
  try { saved = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch {}

  function rgb2hsl(p) {
    const r = p[0] / 255, g = p[1] / 255, b = p[2] / 255, mx = Math.max(r, g, b), mn = Math.min(r, g, b), l = (mx + mn) / 2, d = mx - mn;
    let h = 0, s = 0;
    if (d) {
      s = l > .5 ? d / (2 - mx - mn) : d / (mx + mn);
      h = mx === r ? (g - b) / d + (g < b ? 6 : 0) : mx === g ? (b - r) / d + 2 : (r - g) / d + 4;
      h *= 60;
    }
    return {h, s, l};
  }
  const rnd = seed => () => { seed |= 0; seed = seed + 0x6D2B79F5 | 0; let t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };
  const mk = n => { const c = document.createElement('canvas'); c.width = c.height = n; return c; };

  /* 5 couleurs dominantes (k-means sur une miniature) */
  function palette(im) {
    const n = 48, c = mk(n), x = c.getContext('2d', {willReadFrequently: true});
    const s = Math.min(im.width, im.height);
    x.drawImage(im, (im.width - s) / 2, (im.height - s) / 2, s, s, 0, 0, n, n);
    const d = x.getImageData(0, 0, n, n).data, pts = [];
    for (let i = 0; i < d.length; i += 4) if (d[i + 3] > 128) pts.push([d[i], d[i + 1], d[i + 2]]);
    if (pts.length < 10) return null;
    const lum = p => .3 * p[0] + .59 * p[1] + .11 * p[2];
    const sorted = pts.slice().sort((a, b) => lum(a) - lum(b)), K = 5;
    let cen = Array.from({length: K}, (_, i) => sorted[Math.floor(i * (sorted.length - 1) / (K - 1))].slice()), cnt = [];
    for (let it = 0; it < 10; it++) {
      const sum = cen.map(() => [0, 0, 0, 0]);
      for (const p of pts) {
        let b = 0, bd = 1e9;
        for (let k = 0; k < K; k++) { const q = cen[k], dd = (p[0] - q[0]) ** 2 + (p[1] - q[1]) ** 2 + (p[2] - q[2]) ** 2; if (dd < bd) { bd = dd; b = k; } }
        const m = sum[b]; m[0] += p[0]; m[1] += p[1]; m[2] += p[2]; m[3]++;
      }
      cen = cen.map((q, k) => sum[k][3] ? [sum[k][0] / sum[k][3], sum[k][1] / sum[k][3], sum[k][2] / sum[k][3]] : q);
      cnt = sum.map(m => m[3]);
    }
    return cen.map((q, k) => Object.assign(rgb2hsl(q), {n: cnt[k] / pts.length}));
  }

  /* Choix des couleurs avec contrastes forcés */
  function pick(cl) {
    const main = cl.slice().sort((a, b) => b.n * (.3 + b.s) - a.n * (.3 + a.s))[0];
    const hd = (a, b) => { const d = Math.abs(a - b) % 360; return Math.min(d, 360 - d); };
    const acc = cl.filter(c => c !== main && c.s > .25 && hd(c.h, main.h) > 25).sort((a, b) => b.s - a.s)[0];
    const light = cl.slice().sort((a, b) => b.l - a.l)[0], dark = cl.slice().sort((a, b) => a.l - b.l)[0];
    const ah = acc ? acc.h : (main.s > .15 ? main.h : 42), as = acc ? clamp(acc.s, .45, .9) : (main.s > .15 ? .6 : .65);
    return {
      tl: hsl(main.h, clamp(main.s, .15, .65), .5), td: hsl(main.h, clamp(main.s * .9, .12, .55), .2),
      pw: hsl(light.h, Math.min(light.s, .3), .9), pb: hsl(dark.h, Math.min(dark.s, .45), .12),
      aw: hsl(ah, as, .38), ab: hsl(ah, as, .68), ax: hsl(ah, as, .55),
    };
  }

  function tile(base, acc, dark, tex, seed) {
    const c = mk(256), x = c.getContext('2d');
    x.fillStyle = base; x.fillRect(0, 0, 256, 256);
    if (tex && img) {
      const s = Math.min(img.width, img.height) * .35, r = rnd(seed);
      x.globalAlpha = .3; x.globalCompositeOperation = 'overlay';
      x.drawImage(img, r() * (img.width - s), r() * (img.height - s), s, s, 0, 0, 256, 256);
      x.globalAlpha = 1; x.globalCompositeOperation = 'source-over';
    }
    const g = x.createLinearGradient(0, 0, 256, 256);
    g.addColorStop(0, 'rgba(255,255,255,.12)'); g.addColorStop(1, 'rgba(0,0,0,.14)');
    x.fillStyle = g; x.fillRect(0, 0, 256, 256);
    const id = x.getImageData(0, 0, 256, 256), d = id.data, r = rnd(seed + 9);
    for (let i = 0; i < d.length; i += 4) { const k = .94 + r() * .12; d[i] *= k; d[i + 1] *= k; d[i + 2] *= k; }
    x.putImageData(id, 0, 0);
    x.strokeStyle = acc; x.fillStyle = acc; x.globalAlpha = .65;
    x.lineWidth = 5; x.strokeRect(14, 14, 228, 228); x.lineWidth = 2; x.strokeRect(26, 26, 204, 204);
    if (dark) {
      [[42, 42], [214, 42], [42, 214], [214, 214]].forEach(p => { x.beginPath(); x.arc(p[0], p[1], 7, 0, 7); x.fill(); });
    } else {
      x.lineWidth = 5; x.beginPath(); x.moveTo(128, 62); x.lineTo(194, 128); x.lineTo(128, 194); x.lineTo(62, 128); x.closePath(); x.stroke();
    }
    x.globalAlpha = 1; x.strokeStyle = '#000'; x.lineWidth = 3; x.strokeRect(0, 0, 256, 256);
    return c.toDataURL('image/jpeg', .88);
  }

  function piece(base, ring, light) {
    const c = mk(256), x = c.getContext('2d'), C = 128, R = 118;
    x.save(); x.beginPath(); x.arc(C, C, R, 0, 7); x.clip();
    x.fillStyle = base; x.fillRect(0, 0, 256, 256);
    x.strokeStyle = ring; x.fillStyle = ring;
    x.lineWidth = 9; x.beginPath(); x.arc(C, C, R * .68, 0, 7); x.stroke();
    x.lineWidth = 5; x.beginPath(); x.arc(C, C, R * .5, 0, 7); x.stroke();
    x.beginPath(); x.arc(C, C, 8, 0, 7); x.fill();
    for (let i = 0; i < 12; i++) { const a = i * Math.PI / 6; x.beginPath(); x.arc(C + R * .84 * Math.cos(a), C + R * .84 * Math.sin(a), 4, 0, 7); x.fill(); }
    let g = x.createRadialGradient(88, 80, 6, C, C, R);
    g.addColorStop(0, 'rgba(255,255,255,' + (light ? .55 : .3) + ')'); g.addColorStop(.45, 'rgba(255,255,255,0)');
    g.addColorStop(.82, 'rgba(0,0,0,0)'); g.addColorStop(1, 'rgba(0,0,0,.55)');
    x.fillStyle = g; x.fillRect(0, 0, 256, 256);
    g = x.createRadialGradient(84, 72, 0, 84, 72, 34);
    g.addColorStop(0, 'rgba(255,255,255,.7)'); g.addColorStop(1, 'rgba(255,255,255,0)');
    x.fillStyle = g; x.fillRect(0, 0, 256, 256);
    x.restore();
    x.beginPath(); x.arc(C, C, R - 1, 0, 7); x.lineWidth = 3; x.strokeStyle = light ? 'rgba(0,0,0,.35)' : 'rgba(255,255,255,.22)'; x.stroke();
    return c.toDataURL('image/png');
  }

  function generate(tex) {
    const cl = palette(img);
    if (!cl) return null;
    const p = pick(cl);
    return {
      pw: piece(p.pw, p.aw, true), pb: piece(p.pb, p.ab, false),
      cl: tile(p.tl, p.ax, false, tex, 5), cd: tile(p.td, p.ax, true, tex, 6),
      sw: [p.tl, p.td, p.pw, p.pb, p.ax], tex: !!tex,
    };
  }

  function setVars(el, d) { Object.keys(NAMES).forEach(k => el.style.setProperty(NAMES[k], 'url(' + d[k] + ')')); }
  function clearVars() { Object.keys(NAMES).forEach(k => root.style.removeProperty(NAMES[k])); }

  function use(d) {
    setVars(root, d);
    root.dataset.pieces = 'custom';
    try { localStorage.setItem('galsen_pieces', 'custom'); } catch {}
    document.dispatchEvent(new CustomEvent('galsen:pieces', {detail: 'custom'}));
  }

  function remove() {
    try { localStorage.removeItem(KEY); } catch {}
    saved = null; img = null;
    if (root.dataset.pieces === 'custom') {
      clearVars(); delete root.dataset.pieces;
      try { localStorage.setItem('galsen_pieces', ''); } catch {}
      document.dispatchEvent(new CustomEvent('galsen:pieces', {detail: ''}));
    }
    draw();
  }

  function pc(c, k) { return '<div class="pc ' + c + '" ' + (k ? 'data-type="king"' : '') + ' style="position:relative;width:46px;height:46px"><span class="disc">' + (k ? KING : '') + '</span></div>'; }

  const card = document.createElement('section');
  card.className = 'card';
  card.style.marginBottom = '14px';
  anchor.parentNode.insertBefore(card, anchor);

  function draw() {
    const active = root.dataset.pieces === 'custom';
    card.innerHTML = '<h3 style="margin:0 0 6px">Ma photo' + (active ? ' ✓' : '') + '</h3>'
      + '<p class="hint" style="margin-top:0">Choisissez une photo : le plateau et les pions prennent ses couleurs. La photo reste sur ce téléphone.</p>'
      + '<div id="cuPrev" style="display:flex;gap:4px;margin:8px 0"></div><div id="cuSw" style="display:flex;gap:6px;margin-bottom:8px"></div>'
      + '<label class="chk"><input type="checkbox" id="cuTex"' + (saved && saved.tex ? ' checked' : '') + '> <span>Photo en texture discrète sur les cases</span></label>'
      + '<input type="file" id="cuFile" accept="image/*" hidden>'
      + '<div class="row"><button class="btn sm" id="cuPick" type="button">' + (saved ? 'Changer de photo' : 'Choisir une photo') + '</button>'
      + (saved && !active ? '<button class="btn alt sm" id="cuUse" type="button">Utiliser</button>' : '')
      + (saved ? '<button class="btn alt sm" id="cuDel" type="button">Supprimer</button>' : '') + '</div>';
    if (saved) {
      const prev = card.querySelector('#cuPrev');
      prev.innerHTML = '<span data-pieces="custom" style="display:flex;gap:4px">' + pc('black') + pc('white') + pc('black', true) + '</span>';
      setVars(prev.firstChild, saved);
      card.querySelector('#cuSw').innerHTML = saved.sw.map(c => '<i style="width:26px;height:26px;border-radius:50%;background:' + c + ';border:2px solid #ffffff55;display:block"></i>').join('');
    }
    card.querySelector('#cuPick').onclick = () => card.querySelector('#cuFile').click();
    card.querySelector('#cuFile').onchange = onFile;
    card.querySelector('#cuTex').onchange = e => {
      if (!img) { G.toast('Rechoisissez la photo pour changer la texture.'); e.target.checked = !e.target.checked; return; }
      build(e.target.checked);
    };
    const u = card.querySelector('#cuUse'), d = card.querySelector('#cuDel');
    if (u) u.onclick = () => { use(saved); draw(); };
    if (d) d.onclick = remove;
  }

  function build(tex) {
    const d = generate(tex);
    if (!d) return G.toast('Photo inutilisable.');
    try { localStorage.setItem(KEY, JSON.stringify(d)); } catch { return G.toast('Mémoire du téléphone pleine : impossible d’enregistrer.'); }
    saved = d; use(d); draw();
  }

  function onFile(e) {
    const f = e.target.files && e.target.files[0];
    if (!f) return;
    const url = URL.createObjectURL(f), im = new Image();
    im.onload = () => { URL.revokeObjectURL(url); img = im; build(card.querySelector('#cuTex').checked); };
    im.onerror = () => { URL.revokeObjectURL(url); G.toast('Impossible de lire cette image (essayez un JPEG ou un PNG).'); };
    im.src = url;
  }

  document.addEventListener('galsen:pieces', draw);
  draw();
})();
