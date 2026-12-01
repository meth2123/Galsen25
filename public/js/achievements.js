(async () => {
  const $ = G.$;
  const me = await G.requireAuth();
  if (!me) return;
  if (me.is_guest) { $('#bdLocked').hidden = false; return; }
  $('#bdBox').hidden = false;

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
  $('#bdGrid').innerHTML = d.badges.map(x => `<div class="bd ${x.earned ? 'on' : 'off'}">
    <div class="ic">${x.icon}</div><strong>${G.esc(x.name)}</strong><small>${G.esc(x.desc)}</small>
    ${!x.earned && x.progress ? `<div class="pg"><i style="width:${Math.round(100 * x.progress[0] / x.progress[1])}%"></i></div><small>${x.progress[0]} / ${x.progress[1]}</small>` : ''}
    ${x.earned && x.earned_at ? `<small>${new Date(x.earned_at.replace(' ', 'T') + 'Z').toLocaleDateString('fr-FR')}</small>` : ''}
  </div>`).join('');
  if (d.new.length) G.toast('Nouveau succès : ' + d.new.map(c => (d.badges.find(x => x.code === c) || {}).name).join(', '));
})();
