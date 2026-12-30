(() => {
  const $ = G.$;
  const P = {};

  P.home = async () => {
    const r = await G.api('/initial-board');
    if (!r.ok) return;
    new G.Board($('#heroBoard')).show(r.data.board, {});
  };

  P.leaderboards = () => {
    let tc = '5m', activeTier = null;
    const tabsEl = document.querySelector('.tabs');
    if (tabsEl && !tabsEl.querySelector('[data-tc="leagues"]')) {
      tabsEl.insertAdjacentHTML('beforeend', '<button type="button" data-tc="leagues" aria-pressed="false">Ligues</button>');
    }
    const wrap = $('#lbBody') ? $('#lbBody').closest('.tablewrap') : document.querySelector('.tablewrap');

    const loadLeague = async (tier) => {
      const me = await G.loadMe();
      const t = tier || activeTier || (me && me.league_tier) || 1;
      activeTier = t;
      const r = await G.api('/leagues/' + t);
      if (!r.ok) { wrap.innerHTML = '<p class="hint">Ligue indisponible.</p>'; return; }
      const d = r.data;
      const days = Math.floor(d.seconds_left / 86400);
      const hrs = Math.floor((d.seconds_left % 86400) / 3600);
      const tiersBar = `<div class="av-cats" style="margin-bottom:12px">${d.tiers.map(x => `<button type="button" class="av-cat${x.tier === d.league.tier ? ' is-active' : ''}" data-lg="${x.tier}">${G.esc(x.name)}</button>`).join('')}</div>`;
      const head = `<div class="lg-head"><div><strong>Ligue ${G.esc(d.league.name)}</strong><small>${d.league.tier < 7 ? 'Top ' + d.league.promote + ' montent en ligue supérieure' : 'Top 1 = Champion de la semaine'}${d.league.relegate ? ' · ' + d.league.relegate + ' derniers descendent' : ''}</small></div><span class="lg-time">${days}j ${hrs}h</span></div>`;
      const rows = d.players || [];
      const list = rows.length
        ? `<div class="lb-list">${rows.map(p => `
            <a class="lb-row lg-${p.zone}" href="/joueur/${p.user_id}">
              <span class="lb-rk">${p.rank}</span>
              ${G.avatar(p, 38)}
              <div class="lb-info">
                <strong>${G.esc(p.name)}</strong>
                <small>${p.zone === 'promote' ? '▲ Zone de promotion' : (p.zone === 'champion' ? 'Champion' : (p.zone === 'relegate' ? '▼ Zone de relégation' : 'Maintien'))}</small>
              </div>
              <span class="lb-elo">${p.points} pts</span>
            </a>`).join('')}</div>`
        : '<p class="hint">Aucun joueur dans cette ligue pour le moment.</p>';

      wrap.innerHTML = tiersBar + head + list;
      wrap.querySelectorAll('[data-lg]').forEach(b => { b.onclick = () => loadLeague(+b.dataset.lg); });
    };

    const load = async () => {
      document.querySelectorAll('.tabs button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.tc === tc)));
      if (!wrap) return;
      if (tc === 'leagues') return loadLeague();

      const r = await G.api('/leaderboards/' + tc);
      if (!r.ok) { wrap.innerHTML = '<p class="hint">Classement indisponible.</p>'; return; }
      const rows = r.data.players || [];
      if (!rows.length) { wrap.innerHTML = '<p class="hint">Aucun joueur classé pour le moment.</p>'; return; }

      const top3 = rows.slice(0, 3);
      const order = top3.length >= 3 ? [top3[1], top3[0], top3[2]] : top3;
      const medals = {1: '#1', 2: '#2', 3: '#3'};

      const podium = `<div class="lb-podium">${order.map(p => `
        <a class="lb-pod r${p.rank}" href="/joueur/${p.user_id}">
          <span class="lb-medal">${medals[p.rank] || '#' + p.rank}</span>
          ${G.avatar(p, p.rank === 1 ? 54 : 44)}
          <strong class="lb-name">${G.esc(p.name)}</strong>
          <span class="lb-elo">${Math.round(p.rating)}</span>
        </a>`).join('')}</div>`;

      const list = `<div class="lb-list">${rows.map(p => `
        <a class="lb-row" href="/joueur/${p.user_id}">
          <span class="lb-rk">${medals[p.rank] || p.rank}</span>
          ${G.avatar(p, 38)}
          <div class="lb-info">
            <strong>${G.esc(p.name)}</strong>
            <small>${p.games_played} partie${p.games_played > 1 ? 's' : ''} · ${p.wins}V ${p.draws}N ${p.losses}D</small>
          </div>
          <span class="lb-elo">${Math.round(p.rating)}</span>
        </a>`).join('')}</div>`;

      wrap.innerHTML = podium + list;
    };

    document.querySelectorAll('.tabs button').forEach(b => { b.onclick = () => { tc = b.dataset.tc; load(); }; });
    load();
  };
  P.profile = async () => {
    const me = await G.requireAuth();
    if (!me) return;
    const r = await G.api('/me/overview');
    if (!r.ok) return G.toast(G.errText(r));
    const d = r.data;
    $('#pName').textContent = d.user.name;
    if ($('#pAvatar')) $('#pAvatar').innerHTML = G.avatar(d.user, 64);
    if (!me.is_guest) {
      const a = $('#publicLink');
      a.href = '/joueur/' + d.user.id;
      a.hidden = false;
    }
    for (const tc of ['5m', '10m']) {
      const x = d.ratings[tc];
      $('#r' + tc).innerHTML = x.rating === null
        ? '<p>Pas encore classé.</p>'
        : `<p style="font-size:2rem;margin:0"><strong>${Math.round(x.rating)}</strong></p><p>${x.games_played} parties · ${x.wins} V / ${x.draws} N / ${x.losses} D</p>`;
    }
    const LABEL = {win: 'Victoire', loss: 'Défaite', draw: 'Nul', playing: 'En cours'};
    const gList = $('#gList');
    if (gList) {
      gList.innerHTML = d.games.length
        ? d.games.map(g => {
            const live = g.result === 'playing';
            const dt = g.date ? new Date(g.date).toLocaleDateString('fr-FR') : '';
            const delta = g.rating_change !== null ? ` (${g.rating_change > 0 ? '+' : ''}${g.rating_change})` : '';
            return `<a class="lb-row" href="/${live ? 'jeu' : 'replay'}/${g.id}">
              <div class="lb-info">
                <strong>${G.esc(g.opponent || '—')}</strong>
                <small>${dt} · ${g.mode === 'ranked' ? 'Classée' : 'Amicale'} ${g.time_control === 'unlimited' ? '∞' : g.time_control}</small>
              </div>
              <span class="res ${g.result}">${LABEL[g.result]}${delta}</span>
            </a>`;
          }).join('')
        : '<p class="hint">Aucune partie pour le moment.</p>';
    }
  };

  P.auth = () => {
    const raw = new URLSearchParams(location.search).get('next') || '/jouer';
    const next = raw.startsWith('/') && !raw.startsWith('//') ? raw : '/jouer';
    let mode = 'login';
    const setMode = m => {
      mode = m;
      $('#nameRow').hidden = m !== 'register';
      $('#authSubmit').textContent = m === 'login' ? 'Se connecter' : 'Créer mon compte';
      document.querySelectorAll('.tabs button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.mode === m)));
    };
    document.querySelectorAll('.tabs button').forEach(b => { b.onclick = () => setMode(b.dataset.mode); });
    $('#authForm').onsubmit = async e => {
      e.preventDefault();
      const body = {email: $('#email').value, password: $('#password').value};
      if (mode === 'register') { body.name = $('#name').value; body.country_code = G.detectCountry(); }
      const r = await G.api('/auth/' + mode, {method: 'POST', body});
      if (!r.ok) return G.toast(G.errText(r));
      G.setToken(r.data.token);
      location.href = next;
    };
    $('#guestBtn').onclick = async () => {
      const r = await G.api('/auth/guest', {method: 'POST', body: {country_code: G.detectCountry()}});
      if (!r.ok) return G.toast(G.errText(r));
      G.setToken(r.data.token);
      location.href = '/jouer';
    };
  };

  G.renderAccount();
  const run = P[document.body.dataset.page];
  if (run) run();
})();
