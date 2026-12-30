(async () => {
  const ID = document.getElementById('app').dataset.id;
  const $ = G.$;
  const CODE = new URLSearchParams(location.search).get('code') || '';
  const FORMAT = {elimination: 'Élimination directe', swiss: 'Système suisse'};
  const STATUS = {registration: 'Inscriptions ouvertes', running: 'En cours', finished: 'Terminé', cancelled: 'Annulé'};
  const me = await G.loadMe();
  const registered = !!me && !me.is_guest;
  let data = null, seenGame = null;

  const url = p => p + (CODE ? (p.includes('?') ? '&' : '?') + 'code=' + encodeURIComponent(CODE) : '');

  async function load() {
    const r = await G.api(url('/tournaments/' + ID));
    if (!r.ok) {
      $('#tHead').innerHTML = `<div class="card">${G.esc(r.status === 404 ? 'Tournoi introuvable ou privé. Demandez le lien ou le code à son créateur.' : G.errText(r))}</div>`;
      return false;
    }
    data = r.data;
    render();
    const g = data.my.game_id;
    if (g && g !== seenGame) { seenGame = g; G.toast('Votre partie commence : touchez « Jouer ma partie ».'); }
    if (!g) seenGame = null;
    return true;
  }

  const pl = (s, m) => (s
    ? `<a class="pl ${m.winner_id === s.id ? 'win' : ''}" href="/joueur/${s.id}">${G.esc(s.name)}</a> <small>#${s.seed ?? '?'}</small>`
    : '<span class="pl wait">à déterminer</span>');

  function matchLi(m) {
    let st;
    if (m.result === 'bye') st = 'qualifié d’office';
    else if (m.status === 'playing') {
      st = m.mine && m.game_id
        ? `<a class="btn sm" href="/jeu/${m.game_id}">Jouer</a>`
        : (m.game_id ? `<a class="btn alt sm" href="/regarder/${m.game_id}">Regarder</a> ` : '') + 'en cours' + (m.games_played > 1 ? ` (partie ${m.games_played}, revanche après un nul)` : '');
    } else if (m.status === 'finished') st = (m.result === 'draw' ? 'nul ' : '') + (m.note === 'seed' ? '(départagé par le classement) ' : '') + (m.game_id ? `<a href="/replay/${m.game_id}">Revoir</a>` : '');
    else st = 'à venir';
    return `<li class="match${m.mine ? ' mine' : ''}"><span>${pl(m.p1, m)}<span class="vs">contre</span>${m.p2 ? pl(m.p2, m) : '<span class="pl wait">—</span>'}</span><span>${st}</span></li>`;
  }

  function roundTitle(d, r) {
    if (d.format === 'swiss') return `Ronde ${r} sur ${d.rounds_total}`;
    const left = d.rounds_total - r;
    return left === 0 ? 'Finale' : left === 1 ? 'Demi-finales' : left === 2 ? 'Quarts de finale' : 'Tour ' + r;
  }

  function render() {
    const d = data, my = d.my;
    document.title = d.name + ' — GALSEN 25';

    const actions = [];
    if (my.game_id) actions.push(`<a class="btn" href="/jeu/${my.game_id}">Jouer ma partie</a>`);
    if (d.status === 'registration') {
      if (my.can_join) actions.push('<button class="btn" data-act="join" type="button">Rejoindre le tournoi</button>');
      if (my.invited) actions.push('<button class="btn alt" data-act="decline" type="button">Refuser l’invitation</button>');
      if (my.registered) actions.push('<button class="btn alt" data-act="leave" type="button">Se retirer</button>');
      if (my.is_creator) actions.push(`<button class="btn" data-act="start" type="button" ${d.players.length < 2 ? 'disabled' : ''}>Démarrer le tournoi</button>`);
    }
    if (my.is_creator && ['registration', 'running'].includes(d.status)) actions.push('<button class="btn alt" data-act="cancel" type="button">Annuler le tournoi</button>');
    if (!me) actions.push(`<a class="btn" href="/connexion?next=${encodeURIComponent(location.pathname + location.search)}">Se connecter pour participer</a>`);
    else if (!registered) actions.push('<a class="btn" href="/connexion">Créer un compte pour participer</a>');

    const progress = d.status === 'running'
      ? `<p>${d.format === 'swiss' ? 'Ronde ' + d.current_round + ' sur ' + d.rounds_total : roundTitle(d, d.current_round)}</p>` : '';

    $('#tHead').innerHTML = `<h1>${G.esc(d.name)}</h1>
      <p><span class="tag">${FORMAT[d.format]}</span><span class="tag">${d.time_control === '5m' ? '5 min' : '10 min'} par joueur</span><span class="tag">${d.access === 'open' ? 'Ouvert à tous' : 'Sur invitation'}</span><span class="tag ${d.status === 'running' ? 'ok' : ''}">${STATUS[d.status]}</span></p>
      ${d.description ? `<p class="lead">${G.esc(d.description)}</p>` : ''}
      <p class="hint">Créé par ${G.esc(d.creator || '—')} · ${d.players.length}/${d.max_players} joueurs · parties amicales (jamais classées)</p>
      ${progress}
      ${d.winner ? `<div class="card champ"><h2>Vainqueur : <a href="/joueur/${d.winner.id}" style="color:inherit">${G.esc(d.winner.name)}</a></h2></div>` : ''}
      ${d.status === 'cancelled' ? '<div class="card">Ce tournoi a été annulé.</div>' : ''}
      <div class="row">${actions.join('')}</div>`;

    const panel = my.is_creator && d.status === 'registration';
    $('#invPanel').hidden = !panel;
    if (panel) {
      $('#shareLink').value = `${location.origin}/tournoi/${ID}?code=${d.code}`;
      $('#iList').innerHTML = d.invitations.length
        ? d.invitations.map(i => `<li><span>${G.esc(i.name)} ${i.status === 'declined' ? '<span class="tag bad">a refusé</span>' : '<span class="tag">en attente</span>'}</span>${i.status === 'pending' ? `<button class="btn alt sm" data-uninvite="${i.user_id}" type="button">Retirer</button>` : ''}</li>`).join('')
        : '<li>Aucune invitation envoyée.</li>';
    }

    let b = '';
    if (d.status === 'registration' || d.status === 'cancelled' || !d.rounds.length) {
      b += `<div class="card"><h2>Joueurs (${d.players.length}/${d.max_players})</h2>${d.players.length
        ? `<ul class="list">${d.players.map(p => `<li><a href="/joueur/${p.id}">${G.esc(p.name)}</a></li>`).join('')}</ul>`
        : '<p>Aucun inscrit pour le moment.</p>'}</div>`;
    }
    if (d.format === 'swiss' && d.standings.length) {
      b += `<h2>Classement</h2><div class="card tablewrap"><table class="table"><thead><tr><th>#</th><th>Joueur</th><th>Points</th><th>Départage</th></tr></thead><tbody>${d.standings.map((s, i) => `<tr><td>${i + 1}</td><td><a href="/joueur/${s.user_id}">${G.esc(s.name)}</a></td><td><strong>${s.score}</strong></td><td>${s.buchholz}</td></tr>`).join('')}</tbody></table></div>`;
    }
    d.rounds.forEach(r => { b += `<h2>${roundTitle(d, r.round)}</h2><ul class="matches">${r.matches.map(matchLi).join('')}</ul>`; });
    $('#tBody').innerHTML = b;
  }

  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    const act = b.dataset.act;
    if (act === 'start' && !confirm('Démarrer le tournoi maintenant ? Les inscriptions seront closes et les premières parties commenceront tout de suite.')) return;
    if (act === 'cancel' && !confirm('Annuler ce tournoi ?')) return;

    b.disabled = true;
    const path = {join: 'join', leave: 'leave', start: 'start', cancel: 'cancel', decline: 'invitation/decline'}[act];
    const r = await G.api(`/tournaments/${ID}/${path}`, {method: 'POST', body: act === 'join' ? {code: CODE} : {}});
    if (!r.ok) G.toast(G.errText(r));
    await load();
  });

  async function search() {
    const v = $('#iq').value.trim();
    const r = await G.api(`/tournaments/${ID}/invitable?q=` + encodeURIComponent(v));
    if (!r.ok) return G.toast(G.errText(r));
    const inside = new Set(data.players.map(p => p.id));
    const invited = new Set(data.invitations.filter(i => i.status === 'pending').map(i => i.user_id));
    $('#iResults').innerHTML = r.data.players.length
      ? r.data.players.map(p => `<li><span>${G.esc(p.name)}</span>${inside.has(p.id) ? '<small>inscrit</small>' : invited.has(p.id) ? '<small>invité</small>' : `<button class="btn sm" data-invite="${p.id}" type="button">Inviter</button>`}</li>`).join('')
      : '<li>Aucun ami trouvé. Partagez le lien du tournoi.</li>';
  }

  $('#iSearch').onclick = search;
  $('#iq').addEventListener('keydown', e => { if (e.key === 'Enter') search(); });

  $('#invPanel').addEventListener('click', async e => {
    const inv = e.target.closest('[data-invite]'), un = e.target.closest('[data-uninvite]');
    if (inv) {
      inv.disabled = true;
      const r = await G.api(`/tournaments/${ID}/invite`, {method: 'POST', body: {user_id: Number(inv.dataset.invite)}});
      G.toast(r.ok ? 'Invitation envoyée.' : G.errText(r));
      await load();
      search();
    } else if (un) {
      await G.api(`/tournaments/${ID}/invitations/${un.dataset.uninvite}`, {method: 'DELETE'});
      await load();
      search();
    }
  });

  $('#copyShare').onclick = async () => {
    try { await navigator.clipboard.writeText($('#shareLink').value); G.toast('Lien copié.'); }
    catch { $('#shareLink').select(); }
  };

  if (await load()) {
    /* Temps réel : le serveur signale chaque changement ; l'interrogation ne sert que de filet de sécurité. */
    let debounce = null;
    const soon = () => { clearTimeout(debounce); debounce = setTimeout(load, 250); };

    if (registered) {
      new G.Realtime('private-tournament.' + ID, {
        onAlive: ok => { if (ok) soon(); },
        onEvent: name => { if (name === 'tournament.updated') soon(); },
      }).start();
    }

    let n = 0;
    const timer = setInterval(() => {
      if (!data || ['finished', 'cancelled'].includes(data.status)) return clearInterval(timer);
      if (document.hidden) return;
      if (!window.GALSEN_WS_OK || ++n % 6 === 0) load(); // 5 s sans WebSocket, 30 s avec
    }, 5000);
  }
})();
