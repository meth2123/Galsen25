(async () => {
  const $ = G.$;
  const main = $('#admMain');

  const me = await G.requireAuth();
  if (!me) return;
  if (!me.is_admin && !me.is_moderator) { main.textContent = 'Accès réservé aux administrateurs.'; return; }

  const SECTIONS = {'': 'Tableau de bord', utilisateurs: 'Utilisateurs', signalements: 'Signalements', parties: 'Parties', tournois: 'Tournois', journal: 'Journal', reglages: 'Réglages'};
  const parts = location.pathname.replace(/^\/admin\/?/, '').split('/').filter(Boolean);
  const section = parts[0] || '', id = parts[1] || null;
  const get = k => new URLSearchParams(location.search).get(k) || '';
  const api = (p, o) => G.api('/admin' + p, o);
  const fmt = s => (s ? new Date(s).toLocaleString('fr-FR') : '—');
  const loadFail = r => { main.textContent = G.errText(r); };
  const nav = params => {
    const u = new URLSearchParams(location.search);
    Object.entries(params).forEach(([k, v]) => (v === '' || v == null ? u.delete(k) : u.set(k, v)));
    const s = u.toString(); history.pushState(null, "", location.pathname + (s ? "?" + s : "")); renderPage();
  };

  $('#admNav').innerHTML = Object.entries(SECTIONS).filter(([k]) => me.is_admin || !['journal', 'reglages'].includes(k))
    .map(([k, v]) => `<a class="av-cat${k === section ? ' is-active' : ''}" style="text-decoration:none" href="/admin${k ? '/' + k : ''}">${v}</a>`).join('');

  const tag = (t, c = '') => `<span class="tag ${c}">${t}</span>`;
  const box = (v, label, href) => (href
    ? `<a class="stat" href="${href}"><b>${v}</b><span>${label}</span></a>`
    : `<div class="stat"><b>${v}</b><span>${label}</span></div>`);
  const table = (head, rows, empty) => `<div class="card tablewrap"><table class="table"><thead><tr>${head.map(h => `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows.length ? rows.join('') : `<tr><td colspan="${head.length}">${empty}</td></tr>`}</tbody></table></div>`;
  const pager = m => (m.last_page > 1
    ? `<div class="row"><button type="button" class="btn alt sm" data-page="${m.page - 1}" ${m.page <= 1 ? 'disabled' : ''}>Précédent</button><span class="hint" style="margin:8px 6px">Page ${m.page} / ${m.last_page} · ${m.total} résultats</span><button type="button" class="btn alt sm" data-page="${m.page + 1}" ${m.page >= m.last_page ? 'disabled' : ''}>Suivant</button></div>`
    : `<p class="hint">${m.total} résultat${m.total > 1 ? 's' : ''}</p>`);
  const userTags = u => [u.is_admin ? tag('admin', 'ok') : (u.is_moderator ? tag('modérateur', 'ok') : ''), u.is_guest ? tag('invité') : '', u.suspended ? tag('suspendu', 'bad') : ''].join('');
  const flagTags = f => f.map(x => tag(x === 'stuck' ? 'bloquée' : 'non comptée', 'bad')).join('');
  const opts = (list, cur) => list.map(([v, l]) => `<option value="${v}"${v === cur ? ' selected' : ''}>${l}</option>`).join('');

  const REASONS = {elimination: 'plus aucun pion', draw_one_each: 'un pion chacun', draw_agreement: 'nul par accord', draw_repetition: 'répétition de position', timeout: 'temps écoulé', resignation: 'abandon', abandonment: 'déconnexion'};
  const SANCTION = {suspend: 'Suspension', reactivate: 'Réactivation', warn: 'Avertissement'};
  const RES = {win: 'Victoire', loss: 'Défaite', draw: 'Nul'};
  const sq = p => (p ? 'abcde'[p.col] + (5 - p.row) : '');

  async function dashboard() {
    const r = await api('/overview');
    if (!r.ok) return loadFail(r);
    const c = r.data.counts, st = r.data.stats || {per_day: []};
    main.innerHTML = `<div class="stats">
      ${box(c.users, 'joueurs inscrits', '/admin/utilisateurs')}${box(c.new_week, 'nouveaux (7 jours)')}${box(c.guests, 'invités')}
      ${box(c.active_games, 'parties en cours', '/admin/parties?status=active')}${box(c.games_today, 'parties aujourd’hui')}
      ${box(c.open_reports, 'signalements ouverts', '/admin/signalements')}${box(c.suspended, 'comptes suspendus', '/admin/utilisateurs?filter=suspended')}
      ${box(c.unrated, 'classées non comptées', '/admin/parties?anomaly=unrated')}${box(c.stuck, 'parties bloquées', '/admin/parties?anomaly=stuck')}
    </div><h2 style="margin-top:20px">Activité</h2><div class="stats">${box(st.active_players_7d ?? '—', 'joueurs actifs (7 jours)')}${box(st.avg_duration_s == null ? '—' : Math.floor(st.avg_duration_s / 60) + ' min ' + String(st.avg_duration_s % 60).padStart(2, '0') + ' s', 'durée moyenne (30 jours)')}${box(st.quit_rate == null ? '—' : st.quit_rate + ' %', 'abandons (30 jours)')}</div>`
      + table(['Jour', 'Parties'], st.per_day.map(d => `<tr><td>${d.day}</td><td>${d.games}</td></tr>`), 'Aucune donnée.')
      + `<h2 style="margin-top:20px">Abandons répétés (30 jours, 3 ou plus)</h2>`
      + table(['Joueur', 'Abandons'], r.data.abandoners.map(a => `<tr><td><a href="/admin/utilisateurs/${a.user_id}">${G.esc(a.name)}</a></td><td>${a.count}</td></tr>`), 'Aucun joueur concerné.');
  }

  async function users() {
    const q = get('q'), filter = get('filter') || 'all';
    const r = await api(`/users?q=${encodeURIComponent(q)}&filter=${filter}&page=${get('page') || 1}`);
    if (!r.ok) return loadFail(r);
    main.innerHTML = `<form class="adm-filter" id="uForm"><input id="uq" type="text" placeholder="Pseudo ou e-mail" value="${G.esc(q)}" aria-label="Recherche"><select id="uf" aria-label="Filtre">${opts([['all', 'Tous les comptes'], ['suspended', 'Suspendus'], ['admin', 'Admins'], ['guests', 'Invités']], filter)}</select><button class="btn btn-full sm" style="grid-column:1/-1" type="submit">Chercher</button></form>`
      + table(['Joueur', 'Statut'], r.data.users.map(u => `<tr><td><a href="/admin/utilisateurs/${u.id}"><b>${G.esc(u.name)}</b></a><br><small style="color:var(--mute)">${G.esc(u.email)}</small></td><td>${userTags(u) || '<small style="color:var(--mute)">Actif</small>'}</td></tr>`), 'Aucun compte.')
      + pager(r.data.meta);
    const goU = () => nav({q: $('#uq').value.trim(), filter: $('#uf').value === 'all' ? '' : $('#uf').value, page: ''});
    $('#uForm').onsubmit = e => { e.preventDefault(); goU(); };
    $('#uf').onchange = goU;
  }

  async function userDetail() {
    const r = await api('/users/' + id);
    if (!r.ok) return loadFail(r);
    const d = r.data, u = d.user;
    const rt = tc => { const x = d.ratings[tc]; return x.rating === null ? 'non classé' : `${Math.round(x.rating)} (meilleure ${Math.round(x.best)}) · ${x.games_played} parties`; };
    const t = d.totals;
    main.innerHTML = `<h2>${G.esc(u.name)} ${userTags(u)}</h2>
      <div class="card"><p>${G.esc(u.email)} · inscrit le ${fmt(u.created_at)}</p>
      ${u.suspended ? `<p class="bad">Suspendu ${u.suspended_until ? 'jusqu’au ' + fmt(u.suspended_until) : 'sans limite de durée'} : ${G.esc(u.suspension_reason || '')}</p>` : ''}
      <div class="row">
        ${u.suspended ? `<button type="button" class="btn" data-act="reactivate" data-id="${u.id}">Réactiver</button>` : (u.is_admin ? '' : `<button type="button" class="btn" data-act="suspend" data-id="${u.id}">Suspendre</button>`)}
        ${u.is_admin ? '' : `<button type="button" class="btn alt" data-act="warn" data-id="${u.id}">Avertir</button>`}
        ${u.is_guest ? '' : `<a class="btn alt" href="/joueur/${u.id}">Profil public</a>`}
        ${me.is_admin && !u.is_admin && !u.is_guest ? `<button type="button" class="btn alt" data-act="${u.is_moderator ? 'unmod' : 'mod'}" data-id="${u.id}">${u.is_moderator ? 'Retirer modérateur' : 'Nommer modérateur'}</button>` : ''}
        <a class="btn alt" href="/admin/parties?user=${u.id}">Ses parties</a>
      </div></div>
      <div class="stats">
        ${box(rt('5m'), 'classement 5 min')}${box(rt('10m'), 'classement 10 min')}
        ${box(t.played, 'parties terminées')}${box(d.reports_against, 'signalements reçus')}${box(d.abandons_30d, 'abandons (30 jours)')}
      </div>
      <h2 style="margin-top:20px">Sanctions</h2>`
      + table(['Date', 'Type', 'Motif', 'Par', 'Fin'], d.sanctions.map(s => `<tr><td>${fmt(s.at)}</td><td>${SANCTION[s.type] || s.type}</td><td>${G.esc(s.reason || '')}</td><td>${G.esc(s.admin || '—')}</td><td>${s.expires_at ? fmt(s.expires_at) : (s.type === 'suspend' ? 'indéfinie' : '')}</td></tr>`), 'Aucune sanction.')
      + '<h2 style="margin-top:20px">Dernières parties</h2>'
      + table(['Date', 'Adversaire', 'Mode', 'Résultat', ''], d.games.map(g => `<tr><td>${fmt(g.date)}</td><td>${G.esc(g.opponent || '—')}</td><td>${g.mode === 'ranked' ? 'Classée' : 'Amicale'} · ${g.time_control}</td><td>${RES[g.result]}${g.rating_change !== null ? ' ' + (g.rating_change > 0 ? '+' : '') + g.rating_change : ''}</td><td><a href="/admin/parties/${g.id}">Détail</a></td></tr>`), 'Aucune partie terminée.');
  }

  async function playerReportsHtml(status) {
    const r = await api('/player-reports?status=' + status);
    if (!r.ok || !r.data.reports.length) return '';
    return '<h2 style="margin-top:20px">Joueurs signalés</h2>' + r.data.reports.map(x => `<div class="card">
      <p><strong>${G.esc(x.reported.name)}</strong> ${x.reported.suspended ? tag('suspendu', 'bad') : ''} · ${G.esc(x.reason_label)} · ${fmt(x.at)}<br><span class="hint">signalé par ${G.esc(x.reporter || '—')}${x.game_id ? ` · partie <a href="/admin/parties/${x.game_id}">#${x.game_id}</a>` : ''}</span></p>
      ${x.details ? `<p>${G.esc(x.details)}</p>` : ''}
      ${status === 'open' ? `<div class="row"><button type="button" class="btn alt sm" data-act="pdismiss" data-id="${x.id}">Sans suite</button>${x.reported.is_admin ? '' : `<button type="button" class="btn alt sm" data-act="pwarn" data-id="${x.id}">Avertir</button><button type="button" class="btn sm" data-act="psuspend" data-id="${x.id}">Suspendre</button>`}<a class="btn alt sm" href="/admin/utilisateurs/${x.reported.id}">Voir le compte</a></div>` : '<p class="hint">Traité.</p>'}
    </div>`).join('');
  }

  async function tournaments() {
    const r = await api('/tournaments');
    if (!r.ok) return loadFail(r);
    const ST = {registration: 'Inscriptions', running: 'En cours', finished: 'Terminé', cancelled: 'Annulé'};
    main.innerHTML = table(['Tournoi', 'État'], r.data.tournaments.map(t => `<tr><td><a href="/admin/tournois/${t.id}"><b>${G.esc(t.name)}</b></a><br><small style="color:var(--mute)">${G.esc(t.creator || '—')} · ${t.players_count}/${t.max_players} · ${t.format === 'swiss' ? 'Suisse' : 'Élimination'}</small></td><td>${ST[t.status] || t.status}</td></tr>`), 'Aucun tournoi.');
  }

  async function tournamentDetail() {
    const r = await api('/tournaments/' + id);
    if (!r.ok) return loadFail(r);
    const d = r.data, open = ['registration', 'running'].includes(d.status);
    const canEx = d.status === 'registration' || (d.status === 'running' && d.format === 'elimination');
    const nm = p => (p ? G.esc(p.name) : '—');
    const win = (m, w, p) => `<button type="button" class="btn alt sm" data-act="tresult" data-id="${m.id}" data-w="${w}">${nm(p)} gagne</button>`;
    main.innerHTML = `<h2>${G.esc(d.name)}</h2><div class="card"><p>${d.format === 'swiss' ? 'Suisse' : 'Élimination directe'} · ${d.status} · ${d.players.length}/${d.max_players} joueurs · créé par ${G.esc(d.creator || '—')}</p>${open ? `<div class="row"><button type="button" class="btn" data-act="tcancel" data-id="${d.id}">Annuler le tournoi</button></div>` : ''}</div>`
      + '<h2 style="margin-top:20px">Joueurs</h2>'
      + table(['Joueur', ''], d.players.map(p => `<tr><td>${G.esc(p.name)}</td><td>${canEx ? `<button type="button" class="btn alt sm" data-act="texclude" data-id="${p.id}">Exclure</button>` : ''}</td></tr>`), 'Aucun joueur.')
      + d.rounds.map(rd => `<h2 style="margin-top:20px">Tour ${rd.round}</h2>` + table(['Match', 'Action'], rd.matches.map(m => `<tr><td>${nm(m.p1)} <span class="hint">contre</span> ${nm(m.p2)}<br><small style="color:var(--mute)">${m.status}${m.game_id ? ` · <a href="/admin/parties/${m.game_id}">partie</a>` : ''}</small></td><td>${d.status === 'running' && m.status !== 'finished' && m.p1 && m.p2 ? win(m, 'p1', m.p1) + win(m, 'p2', m.p2) + (d.format === 'swiss' ? `<button type="button" class="btn alt sm" data-act="tresult" data-id="${m.id}" data-w="draw">Nul</button>` : '') : (m.result || '')}</td></tr>`), '')).join('');
  }

  async function reports() {
    const status = get('status') === 'handled' ? 'handled' : 'open';
    const r = await api(`/reports?status=${status}&page=${get('page') || 1}`);
    if (!r.ok) return loadFail(r);
    main.innerHTML = `<div class="row" style="margin-top:0"><a class="btn ${status === 'open' ? '' : 'alt'} sm" href="/admin/signalements">Ouverts</a><a class="btn ${status === 'handled' ? '' : 'alt'} sm" href="/admin/signalements?status=handled">Traités</a></div>`
      + (r.data.reports.length ? r.data.reports.map(m => `<div class="card">
        <p><strong>${G.esc(m.author.name)}</strong> ${m.author.suspended ? tag('suspendu', 'bad') : ''} · partie <a href="/admin/parties/${m.game_id}">#${m.game_id}</a> · ${fmt(m.at)}<br><span class="hint">${m.count} signalement(s) par ${m.reporters.map(n => G.esc(n)).join(', ')}</span></p>
        <ul class="chat">${m.context.map(c => `<li class="${c.target ? 'me' : ''}"><b>${G.esc(c.name || '—')}</b> ${G.esc(c.body)}</li>`).join('')}</ul>
        ${status === 'open' ? `<div class="row"><button type="button" class="btn alt sm" data-act="rdismiss" data-id="${m.message_id}">Sans suite</button><button type="button" class="btn alt sm" data-act="rwarn" data-id="${m.message_id}">Avertir</button><button type="button" class="btn sm" data-act="rsuspend" data-id="${m.message_id}">Suspendre</button><a class="btn alt sm" href="/admin/utilisateurs/${m.author.id}">Voir le compte</a></div>` : '<p class="hint">Traité.</p>'}
      </div>`).join('') : '<div class="card">Aucun signalement de message.</div>') + await playerReportsHtml(status)
      + pager(r.data.meta);
  }

  async function games() {
    const status = get('status'), mode = get('mode'), anomaly = get('anomaly'), user = get('user');
    const r = await api(`/games?status=${status}&mode=${mode}&anomaly=${anomaly}&user=${encodeURIComponent(user)}&page=${get('page') || 1}`);
    if (!r.ok) return loadFail(r);
    const who = g => `${G.esc(g.black.name || '—')} <span class="hint">contre</span> ${G.esc(g.white.name || '—')}`;
    main.innerHTML = `<form class="adm-filter" id="gForm">
      <select id="gs" aria-label="Statut">${opts([['', 'Toutes'], ['active', 'En cours'], ['finished', 'Terminées']], status)}</select>
      <select id="gm" aria-label="Mode">${opts([['', 'Tous modes'], ['ranked', 'Classées'], ['casual', 'Amicales']], mode)}</select>
      <select id="ga" aria-label="Anomalie">${opts([['', 'Sans filtre'], ['stuck', 'Bloquées'], ['unrated', 'Non comptées']], anomaly)}</select>
      <input id="gu" type="text" inputmode="numeric" placeholder="N° joueur" value="${G.esc(user)}" aria-label="Numéro de joueur">
      <button class="btn btn-full sm" style="grid-column:1/-1" type="submit">Filtrer</button></form>`
      + table(['#', 'Match', 'État'], r.data.games.map(g => `<tr><td><a href="/admin/parties/${g.id}"><b>#${g.id}</b></a></td><td>${who(g)}${g.ai ? tag('IA') : ''}<br><small style="color:var(--mute)">${g.mode === 'ranked' ? 'Classée' : 'Amicale'} · ${g.time_control} · ${fmt(g.started_at)}</small></td><td>${g.status === 'finished' ? tag('Terminée', 'ok') : tag('En cours')} ${flagTags(g.flags)}</td></tr>`), 'Aucune partie.')
      + pager(r.data.meta);
    const goG = () => nav({status: $('#gs').value, mode: $('#gm').value, anomaly: $('#ga').value, user: $('#gu').value.trim(), page: ''});
    $('#gForm').onsubmit = e => { e.preventDefault(); goG(); };
    ['#gs', '#gm', '#ga'].forEach(s => { $(s).onchange = goG; });
  }

  async function gameDetail() {
    const r = await api('/games/' + id);
    if (!r.ok) return loadFail(r);
    const d = r.data, g = d.game;
    const result = g.status !== 'finished' ? 'En cours' : (g.winner === null ? 'Match nul' : `Victoire des ${g.winner === 'black' ? 'noirs' : 'blancs'}`) + ` (${REASONS[g.reason] || g.reason})`;
    main.innerHTML = `<h2>Partie #${g.id} ${flagTags(g.flags)}</h2>
      <div class="card"><p>${G.esc(g.black.name || '—')} (noirs) contre ${G.esc(g.white.name || '—')} (blancs)<br>${g.mode === 'ranked' ? 'Classée' : 'Amicale'} · ${g.time_control}${g.ai ? ' · IA ' + g.ai : ''} · version ${g.version}<br>Début : ${fmt(g.started_at)} · Fin : ${fmt(g.finished_at)}<br><strong>${result}</strong></p>
      <div class="row">${g.status === 'finished' ? `<a class="btn alt sm" href="/replay/${g.id}">Revoir la partie</a>` : ''}${g.flags.includes('unrated') ? `<button type="button" class="btn sm" data-act="recount" data-id="${g.id}">Recompter le classement</button>` : ''}${g.black.id ? `<a class="btn alt sm" href="/admin/utilisateurs/${g.black.id}">Noirs</a>` : ''}${g.white.id ? `<a class="btn alt sm" href="/admin/utilisateurs/${g.white.id}">Blancs</a>` : ''}</div></div>`
      + (d.rating_changes.length ? '<h2>Classement</h2>' + table(['Joueur', 'Résultat', 'Avant', 'Après'], d.rating_changes.map(c => `<tr><td>${G.esc(c.user)}</td><td>${RES[c.result] || c.result}</td><td>${c.before}</td><td>${c.after}</td></tr>`), '') : '')
      + '<h2 style="margin-top:20px">Journal des coups</h2>'
      + table(['#', 'Joueur', 'Action', 'Coup', 'Version', 'Heure'], d.moves.map(m => `<tr><td>${m.number}</td><td>${G.esc(m.player)}</td><td>${m.action}</td><td>${sq(m.from)}${m.to ? (m.action === 'capture' ? '×' : '–') + sq(m.to) : ''}${m.captured ? ' (' + G.esc(m.captured) + ')' : ''}</td><td>${m.version}</td><td>${fmt(m.at)}</td></tr>`), 'Aucun coup enregistré.')
      + '<h2 style="margin-top:20px">Événements</h2>'
      + table(['Version', 'Type', 'Détail'], d.events.map(e => `<tr><td>${e.version}</td><td>${G.esc(e.type)}</td><td><pre class="json">${G.esc(JSON.stringify(e.payload))}</pre></td></tr>`), 'Aucun événement.');
  }

  async function audit() {
    const r = await api('/audit?page=' + (get('page') || 1));
    if (!r.ok) return loadFail(r);
    main.innerHTML = '<p class="hint">Chaque action d’administration est enregistrée ici et ne peut pas être modifiée depuis le site.</p>'
      + table(['Date', 'Administrateur', 'Action', 'Cible', 'Détails'], r.data.logs.map(l => `<tr><td>${fmt(l.at)}</td><td>${G.esc(l.admin)}</td><td>${G.esc(l.action)}</td><td>${G.esc(l.target || '')}</td><td><pre class="json">${G.esc(JSON.stringify(l.details || {}))}</pre></td></tr>`), 'Journal vide.')
      + pager(r.data.meta);
  }

  async function settings() {
    const r = await api('/settings');
    if (!r.ok) return loadFail(r);
    const s = r.data;
    main.innerHTML = `<form class="card" id="sForm">
      <label for="sRec">Délai de reconnexion avant abandon (secondes, 10 à 600)</label>
      <input id="sRec" type="number" min="10" max="600" value="${s.reconnect_seconds}">
      <p class="hint">Valeur par défaut du serveur : ${s.reconnect_default} s.</p>
      <label for="sWords">Mots interdits du chat ajoutés à la liste de base (${s.builtin_banned_count} mots), un par ligne</label>
      <textarea id="sWords" rows="5">${G.esc(s.banned_words.join('\n'))}</textarea>
      <h2 style="margin-top:16px">Ligues</h2>
      <label for="lWin">Points : victoire</label><input id="lWin" type="number" min="0" max="200" value="${s.league.points.win}">
      <label for="lDraw">Points : nul</label><input id="lDraw" type="number" min="0" max="200" value="${s.league.points.draw}">
      <label for="lLoss">Points : défaite</label><input id="lLoss" type="number" min="0" max="200" value="${s.league.points.loss}">
      <label for="lMin">Joueurs minimum dans une ligue avant toute relégation</label><input id="lMin" type="number" min="0" max="50" value="${s.league.min_players}">
      <label for="lTiers">Promus,relégués : une ligne par ligue (${Object.values(s.league.tiers).map(t => t.name).join(', ')})</label><textarea id="lTiers" rows="7">${Object.values(s.league.tiers).map(t => t.promote + ',' + t.relegate).join('\n')}</textarea>
      <label for="sNote">Message d’information affiché en haut du site (vide = aucun)</label>
      <input id="sNote" type="text" maxlength="200" value="${G.esc(s.announcement || '')}">
      <div class="row"><button class="btn" type="submit">Enregistrer</button></div></form>`;
    $('#sForm').onsubmit = async e => {
      e.preventDefault();
      const res = await api('/settings', {method: 'PUT', body: {
        reconnect_seconds: parseInt($('#sRec').value, 10),
        banned_words: $('#sWords').value.split('\n').map(x => x.trim()).filter(Boolean),
        announcement: $('#sNote').value.trim(),
        league_win: parseInt($('#lWin').value, 10), league_draw: parseInt($('#lDraw').value, 10), league_loss: parseInt($('#lLoss').value, 10),
        league_min_players: parseInt($('#lMin').value, 10),
        league_tiers: $('#lTiers').value.split('\n').map(x => x.trim()).filter(Boolean).map(x => { const [p, r] = x.split(','); return {promote: parseInt(p, 10), relegate: parseInt(r, 10)}; }),
      }});
      G.toast(res.ok ? 'Réglages enregistrés.' : G.errText(res));
    };
  }

  /* Fenêtres dans la page (prompt/confirm sont bloqués dans l'application) */
  function modal(msg, input, def) {
    return new Promise(res => {
      const o = document.createElement('div');
      o.style.cssText = 'position:fixed;inset:0;z-index:2000;background:#000b;display:grid;place-items:center;padding:16px';
      o.innerHTML = '<div class="card" style="max-width:420px;width:100%;margin:0"><p>' + G.esc(msg) + '</p>'
        + (input ? '<input type="text" id="mIn" maxlength="200" value="' + G.esc(def || '') + '">' : '')
        + '<div class="row"><button class="btn" id="mOk" type="button">OK</button><button class="btn alt" id="mNo" type="button">Annuler</button></div></div>';
      document.body.appendChild(o);
      const done = v => { o.remove(); res(v); };
      o.querySelector('#mOk').onclick = () => done(input ? o.querySelector('#mIn').value : true);
      o.querySelector('#mNo').onclick = () => done(input ? null : false);
      const f = o.querySelector('#mIn'); if (f) f.focus();
    });
  }
  const ask = (m, d) => modal(m, true, d);
  const yes = m => modal(m, false);

  /* Actions (suspendre, avertir, réactiver, traiter un signalement, recompter) */
  main.addEventListener('click', async e => {
    const p = e.target.closest('button[data-page]');
    if (p && !p.disabled) return nav({page: p.dataset.page});

    const b = e.target.closest('[data-act]');
    if (!b) return;
    const act = b.dataset.act, tid = b.dataset.id;
    let res;

    if (act === 'suspend' || act === 'rsuspend') {
      const reason = prompt('Motif de la suspension (obligatoire) :');
      if (!reason || !reason.trim()) return;
      const h = prompt('Durée en heures (laisser vide = sans limite) :', '');
      if (h === null) return;
      const hours = h.trim() ? parseInt(h, 10) : null;
      if (h.trim() && !(hours > 0)) return G.toast('Durée invalide.');
      res = act === 'suspend'
        ? await api(`/users/${tid}/suspend`, {method: 'POST', body: {reason: reason.trim(), hours}})
        : await api(`/reports/${tid}/resolve`, {method: 'POST', body: {action: 'suspend', reason: reason.trim(), hours}});
    } else if (act === 'warn' || act === 'rwarn') {
      const reason = prompt('Motif de l’avertissement (obligatoire) :');
      if (!reason || !reason.trim()) return;
      res = act === 'warn'
        ? await api(`/users/${tid}/warn`, {method: 'POST', body: {reason: reason.trim()}})
        : await api(`/reports/${tid}/resolve`, {method: 'POST', body: {action: 'warn', reason: reason.trim()}});
    } else if (act === 'reactivate') {
      if (!confirm('Réactiver ce compte ?')) return;
      res = await api(`/users/${tid}/reactivate`, {method: 'POST', body: {}});
    } else if (act === 'pdismiss' || act === 'pwarn' || act === 'psuspend') {
      const action = act === 'pdismiss' ? 'dismiss' : (act === 'pwarn' ? 'warn' : 'suspend');
      let reason = null, hours = null;
      if (action !== 'dismiss') { reason = await ask('Motif (obligatoire)'); if (!reason || !reason.trim()) return; }
      if (action === 'suspend') {
        const h = await ask('Durée en heures (vide = sans limite)', '');
        if (h === null) return;
        hours = h.trim() ? parseInt(h, 10) : null;
        if (h.trim() && !(hours > 0)) return G.toast('Durée invalide.');
      }
      res = await api(`/player-reports/${tid}/resolve`, {method: 'POST', body: {action, reason: reason ? reason.trim() : null, hours}});
    } else if (act === 'mod' || act === 'unmod') {
      if (!(await yes(act === 'mod' ? 'Nommer ce joueur modérateur ?' : 'Retirer le rôle de modérateur ?'))) return;
      res = await api(`/users/${tid}/moderator`, {method: 'POST', body: {grant: act === 'mod'}});
    } else if (act === 'tcancel' || act === 'texclude' || act === 'tresult') {
      const reason = await ask('Motif (obligatoire)');
      if (!reason || !reason.trim()) return;
      const body = {reason: reason.trim()};
      if (act === 'tcancel') res = await api(`/tournaments/${tid}/cancel`, {method: 'POST', body});
      else if (act === 'texclude') res = await api(`/tournaments/${id}/exclude`, {method: 'POST', body: {...body, user_id: Number(tid)}});
      else res = await api(`/tournaments/${id}/matches/${tid}/result`, {method: 'POST', body: {...body, winner: b.dataset.w}});
    } else if (act === 'rdismiss') {
      res = await api(`/reports/${tid}/resolve`, {method: 'POST', body: {action: 'dismiss'}});
    } else if (act === 'recount') {
      if (!confirm('Recompter le classement de cette partie ? (Sans effet si elle est déjà comptée.)')) return;
      res = await api(`/games/${tid}/recount`, {method: 'POST'});
    }

    if (!res) return;
    if (!res.ok) return G.toast(G.errText(res));
    G.toast(res.data && res.data.message ? res.data.message : 'Fait.');
    setTimeout(() => renderPage(), 400);
  });

  async function renderPage() {
    const page = {'': dashboard, utilisateurs: id ? userDetail : users, signalements: reports, parties: id ? gameDetail : games, tournois: id ? tournamentDetail : tournaments, journal: audit, reglages: settings}[section];
    if (!page) { main.textContent = 'Page introuvable.'; return; }
    await page();
  }
  window.addEventListener('popstate', renderPage);
  await renderPage();
})();
