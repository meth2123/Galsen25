(async () => {
  const $ = G.$;
  const me = await G.requireAuth();
  if (!me) return;
  if (me.is_guest) { $('#bdLocked').hidden = false; return; }
  $('#bdBox').hidden = false;

  if (!document.querySelector('script[data-iconify]')) {
    const s = document.createElement('script');
    s.src = 'https://code.iconify.design/iconify-icon/2.1.0/iconify-icon.min.js';
    s.dataset.iconify = '1';
    document.head.appendChild(s);
  }

  if (!document.getElementById('bdGameIconsCss')) {
    const st = document.createElement('style');
    st.id = 'bdGameIconsCss';
    st.textContent = `
      #bdGrid{display:flex!important;flex-direction:column;gap:22px}
      .bd-sec-hd{display:flex;align-items:center;gap:8px;margin-bottom:10px}
      .bd-sec-hd h3{margin:0;font-size:15px;font-weight:700;color:#f4f7f5}
      .bd-sec-cnt{background:#1b382c;color:#9eb3a8;font-size:12px;font-weight:700;padding:2px 9px;border-radius:999px}
      .bd-sec-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
      .bd-card{background:#132c22;border:1px solid #234637;border-radius:16px;padding:16px 12px;text-align:center;display:flex;flex-direction:column;align-items:center}
      .bd-card.on{border-color:#a48938;background:linear-gradient(180deg,#26361e 0%,#132c22 100%)}
      .bd-tile{width:68px;height:68px;border-radius:15px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;margin-bottom:10px;box-shadow:0 4px 12px rgba(0,0,0,.32)}
      .bd-card.off .bd-tile{background:#1c352b!important;color:#627d71!important;box-shadow:none;opacity:.72}
      .bd-pill{padding:1px 8px;border-radius:999px;font-size:11px;font-weight:800;line-height:1.25;letter-spacing:.2px}
      .bd-card.off .bd-pill{background:rgba(255,255,255,.08)!important;color:#7f968b!important}
      .bd-card strong{display:block;font-size:15px;font-weight:700;color:#f4f7f5;margin-bottom:4px}
      .bd-card small{display:block;font-size:12.5px;color:#9eb3a8;line-height:1.35}
      .bd-card .bd-dt{margin-top:8px;font-size:12px;color:#c7b682;font-weight:600}
      .bd-card .pg{width:100%;height:6px;background:#0b1c15;border-radius:999px;overflow:hidden;margin:10px 0 4px}
      .bd-card .pg i{display:block;height:100%;background:#e5b80b;border-radius:999px}
    `;
    document.head.appendChild(st);
  }

  const OUT = {promoted: 'Promu 🎉', relegated: 'Relégué', stayed: 'Maintenu', champion: 'Champion 👑'};
  const stat = (v, l) => `<div class="stat"><b>${v}</b><span>${l}</span></div>`;

  const [b, r] = await Promise.all([G.api('/me/badges'), G.api('/me/league-recap')]);
  if (r.ok) {
    const n = r.data.now, w = r.data.last_week;
    $('#recap').innerHTML = `<h2>Ma ligue</h2>
      <p>Cette semaine : ligue <strong>${G.esc(n.tier)}</strong> · ${n.points} point(s) · ${n.rank}ᵉ place.</p>`
      + (w ? `<h2 style="margin-top:14px">Semaine terminée (${G.esc(w.week_key)})</h2>
      <p>${G.esc(w.from)} → <strong>${G.esc(w.to)}</strong> · ${OUT[w.outcome] || G.esc(w.outcome)}</p>
      <div class="rc-grid">${stat(w.points, 'points')}${stat(w.rank + 'ᵉ', 'classement')}${stat(w.games, 'parties')}${stat(w.wins + ' / ' + w.draws + ' / ' + w.losses, 'V / N / D')}</div>`
        : '<p class="hint">Le récapitulatif de semaine apparaîtra après le prochain changement de semaine (lundi).</p>');
  }

  if (!b.ok) { $('#bdGrid').textContent = G.errText(b); return; }
  const d = b.data;
  $('#bdCount').textContent = d.earned_count + ' / ' + d.total + ' succès';

  const card = x => {
    const iconSize = x.pill ? 32 : 40;
    const tileStyle = `background:${G.esc(x.bg || '#D4AF37')};color:${G.esc(x.fg || '#1F1A00')}`;
    const pillStyle = `background:${G.esc(x.fg || '#1F1A00')};color:${G.esc(x.bg || '#D4AF37')}`;
    return `<div class="bd-card ${x.earned ? 'on' : 'off'}">
      <div class="bd-tile" style="${tileStyle}">
        <iconify-icon icon="game-icons:${G.esc(x.icon)}" width="${iconSize}" height="${iconSize}"></iconify-icon>
        ${x.pill ? `<span class="bd-pill" style="${pillStyle}">${G.esc(x.pill)}</span>` : ''}
      </div>
      <strong>${G.esc(x.name)}</strong>
      <small>${G.esc(x.desc)}</small>
      ${!x.earned && x.progress ? `<div class="pg"><i style="width:${Math.round(100 * x.progress[0] / x.progress[1])}%"></i></div><small>${x.progress[0]} / ${x.progress[1]}</small>` : ''}
      ${x.earned && x.earned_at ? `<small class="bd-dt">${new Date(x.earned_at.replace(' ', 'T') + 'Z').toLocaleDateString('fr-FR')}</small>` : ''}
    </div>`;
  };

  const cats = d.categories || {all: 'Tous les succès'};
  $('#bdGrid').innerHTML = Object.entries(cats).map(([key, label]) => {
    const items = key === 'all' ? d.badges : d.badges.filter(x => x.category === key);
    if (!items.length) return '';
    const okCount = items.filter(x => x.earned).length;
    return `<section class="bd-sec">
      <div class="bd-sec-hd"><h3>${G.esc(label)}</h3><span class="bd-sec-cnt">${okCount} / ${items.length}</span></div>
      <div class="bd-sec-grid">${items.map(card).join('')}</div>
    </section>`;
  }).join('');

  if (d.new.length) G.toast('Nouveau succès : ' + d.new.map(c => (d.badges.find(x => x.code === c) || {}).name).join(', '));
})();
