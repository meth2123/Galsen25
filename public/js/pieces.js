(() => {
  const THEMES = [
    ['', 'Classique', 'Pions à anneaux'],
    ['sahara', 'Sahara or et bronze', 'Grès gravé et bronze'],
    ['emeraude', 'Émeraude royale', 'Ivoire doré et marbre noir'],
    ['ebene', 'Ébène et terre rouge', 'Ivoire gravé et ébène'],
    ['cauris', 'Cauris et éclipse', 'Nacre et noir mat'],
    ['baobab', 'Baobab et savane', 'Olive, rayons du baobab'],
    ['bogolan', 'Bogolan', 'Croix de terre, tissu du Mali'],
    ['goree', 'Océan de Gorée', 'Turquoise, corail et vagues'],
    ['kente', 'Kente', 'Or, rouge, vert et noir'],
    ['lacrose', 'Lac Rose', 'Rose nacré et perles'],
  ];
  const KING = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 19h20l-1.5-11-5 4.5L12 5 8.5 12.5 3.5 8z" fill="#f2c14e" stroke="#7a5a10" stroke-width="1"/></svg>';
  const box = document.getElementById('piecesBox');
  if (!box) return;
  let cur = '';
  try { cur = localStorage.getItem('galsen_pieces') || ''; } catch {}
  const pc = (c, k) => `<div class="pc ${c}" ${k ? 'data-type="king"' : ''} style="position:relative;width:46px;height:46px"><span class="disc">${k ? KING : ''}</span></div>`;

  function apply(v) {
    if (v) document.documentElement.dataset.pieces = v; else delete document.documentElement.dataset.pieces;
    try { localStorage.setItem('galsen_pieces', v); } catch {}
    if (v !== 'custom') ['--pb', '--pw', '--cl', '--cd'].forEach(k => document.documentElement.style.removeProperty(k));
    cur = v;
    draw();
    document.dispatchEvent(new CustomEvent('galsen:pieces', {detail: v}));
  }
  function draw() {
    box.innerHTML = THEMES.map(([v, n, d]) => `<button type="button" data-v="${v}" class="card" style="margin:0 0 10px;width:100%;text-align:left;cursor:pointer;display:flex;align-items:center;gap:12px;${v === cur ? 'border-color:var(--gold);box-shadow:0 0 0 1px var(--gold)' : ''}">
      <span ${v ? 'data-pieces="' + v + '"' : ''} style="display:flex;gap:4px;flex:none">${pc('black')}${pc('white')}${pc('black', true)}</span>
      <span style="min-width:0"><strong style="display:block">${n}${v === cur ? ' ✓' : ''}</strong><small style="color:var(--mute)">${d}</small></span></button>`).join('');
  }
  box.addEventListener('click', e => { const b = e.target.closest('button[data-v]'); if (b) apply(b.dataset.v); });
  document.addEventListener('galsen:pieces', e => { cur = e.detail; draw(); });
  draw();
})();
