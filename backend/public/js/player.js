(async () => {
  const ID = document.getElementById('app').dataset.id;
  const $ = G.$;

  const r = await G.api(`/players/${ID}/profile`);
  if (!r.ok) { $('#pTitle').textContent = 'Joueur introuvable'; return; }
  const d = r.data;

  document.title = d.user.name + ' — GALSEN 25';
  $('#pTitle').textContent = d.user.name;
  if (d.user.member_since) $('#since').textContent = 'Membre depuis ' + new Date(d.user.member_since).toLocaleDateString('fr-FR', {month: 'long', year: 'numeric'});

  for (const tc of ['5m', '10m']) {
    const x = d.ratings[tc];
    $('#r' + tc).innerHTML = x.rating === null
      ? '<p>Pas encore classé.</p>'
      : `<p style="font-size:2rem;margin:0"><strong>${Math.round(x.rating)}</strong></p><p>Meilleure note : ${Math.round(x.best)}<br>${x.games_played} parties · ${x.wins} V / ${x.draws} N / ${x.losses} D</p>`;
  }

  const t = d.totals, s = d.detail;
  const dur = s.avg_duration_seconds == null ? '—' : Math.floor(s.avg_duration_seconds / 60) + ' min ' + String(s.avg_duration_seconds % 60).padStart(2, '0') + ' s';
  const box = (v, label) => `<div class="stat"><b>${v}</b><span>${label}</span></div>`;
  $('#stats').innerHTML = [
    box(t.played, 'parties terminées'),
    box(t.win_rate === null ? '—' : t.win_rate + ' %', 'victoires'),
    box(`${t.wins} / ${t.draws} / ${t.losses}`, 'V / N / D'),
    box(t.current_streak, 'série de victoires en cours'),
    box(t.best_streak, 'meilleure série (récente)'),
    box(t.ranked, 'parties classées'),
    box(t.vs_ai, 'contre l’IA'),
    box(dur, 'durée moyenne'),
    box(s.captures, 'prises'),
    box(s.promotions, 'promotions'),
    box(s.surplace_claimed, 'surplaces réclamés'),
    box(s.surplace_suffered, 'surplaces subis'),
  ].join('');
  $('#statsNote').textContent = `Séries, prises, promotions et surplaces portent sur les ${s.window} dernières parties terminées.`;

  const LABEL = {win: 'Victoire', loss: 'Défaite', draw: 'Nul'};
  $('#gBody').innerHTML = d.games.length
    ? d.games.map(g => `<tr><td>${g.date ? new Date(g.date).toLocaleDateString('fr-FR') : ''}</td><td>${G.esc(g.opponent || '—')}</td><td>${g.mode === 'ranked' ? 'Classée' : 'Amicale'} · ${g.time_control === 'unlimited' ? 'illimité' : g.time_control}</td><td><span class="res ${g.result}">${LABEL[g.result]}</span>${g.rating_change !== null ? ' ' + (g.rating_change > 0 ? '+' : '') + g.rating_change : ''}</td><td><a href="/replay/${g.id}">Revoir</a></td></tr>`).join('')
    : '<tr><td colspan="5">Aucune partie terminée.</td></tr>';

  const me = await G.loadMe();
  if (me && !me.is_guest && me.id !== d.user.id) {
    $('#actions').innerHTML = '<button class="btn" id="addFriend" type="button">Ajouter en ami</button> <button class="btn alt" id="blockBtn" type="button">Bloquer</button>';
    $('#actions').insertAdjacentHTML('beforeend', ' <button class="btn alt" id="repBtn" type="button">Signaler</button><div id="repBox" hidden style="width:100%;margin-top:10px"><select id="repReason" aria-label="Motif"><option value="behavior">Comportement</option><option value="cheat">Triche</option><option value="pseudo">Pseudo inapproprié</option><option value="other">Autre</option></select><input id="repText" type="text" maxlength="300" placeholder="Détails (facultatif)" style="margin-top:8px"><div class="row"><button class="btn sm" id="repSend" type="button">Envoyer le signalement</button></div></div>');
    $('#repBtn').onclick = () => { $('#repBox').hidden = !$('#repBox').hidden; };
    $('#repSend').onclick = async e => {
      e.target.disabled = true;
      const res = await G.api('/players/' + d.user.id + '/report', {method: 'POST', body: {reason: $('#repReason').value, details: $('#repText').value.trim()}});
      G.toast(res.ok ? 'Merci, le signalement a été transmis à la modération.' : G.errText(res));
      if (res.ok) $('#repBox').hidden = true; else e.target.disabled = false;
    };
    $('#blockBtn').onclick = async e => {
      const b = e.target;
      if (!b.dataset.sure) { b.dataset.sure = '1'; b.textContent = 'Confirmer le blocage'; return; }
      b.disabled = true;
      const res = await G.api('/blocks', {method: 'POST', body: {user_id: d.user.id}});
      G.toast(res.ok ? 'Joueur bloqué.' : G.errText(res));
    };
    $('#addFriend').onclick = async e => {
      e.target.disabled = true;
      const res = await G.api('/friends', {method: 'POST', body: {user_id: d.user.id}});
      G.toast(res.ok ? (res.data.status === 'accepted' ? 'Vous êtes maintenant amis.' : 'Demande envoyée.') : G.errText(res));
    };
  }
})();
