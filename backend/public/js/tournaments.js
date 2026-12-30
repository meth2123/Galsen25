(async () => {
  const $ = G.$;
  const FORMAT = {elimination: 'Élimination directe', swiss: 'Système suisse'};
  const STATUS = {registration: 'Inscriptions ouvertes', running: 'En cours', finished: 'Terminé', cancelled: 'Annulé'};
  const me = await G.loadMe();
  const registered = !!me && !me.is_guest;
  const val = n => document.querySelector(`input[name=${n}]:checked`).value;
  const tc = t => (t === '5m' ? '5 min' : '10 min');
  const link = t => `<a href="/tournoi/${t.id}">${G.esc(t.name)}</a>${t.access === 'private' ? ' <span class="tag">privé</span>' : ''}`;

  $('#createCard').hidden = !registered;
  $('#codeCard').hidden = !registered;
  $('#guestNote').hidden = registered;

  const fromLink = new URLSearchParams(location.search).get('code');
  if (fromLink) $('#tCode').value = fromLink.toUpperCase();

  async function loadOpen() {
    const r = await G.api('/tournaments');
    const rows = r.ok ? r.data.tournaments : [];
    $('#openBody').innerHTML = rows.length
      ? rows.map(t => `<tr><td>${link(t)}</td><td>${FORMAT[t.format]} · ${tc(t.time_control)}</td><td>${t.players_count}/${t.max_players}</td><td>${STATUS[t.status]}</td><td>${G.esc(t.creator || '—')}</td></tr>`).join('')
      : '<tr><td colspan="5">Aucun tournoi ouvert pour le moment.</td></tr>';
  }

  async function loadMine() {
    if (!registered) return;
    const [m, i] = await Promise.all([G.api('/tournaments/mine'), G.api('/tournaments/invitations')]);

    if (m.ok) {
      $('#mineCard').hidden = !m.data.tournaments.length;
      $('#mineList').innerHTML = m.data.tournaments.map(t =>
        `<li><span>${link(t)}<br><small class="hint">${FORMAT[t.format]} · ${tc(t.time_control)} · ${t.players_count}/${t.max_players} joueurs</small></span><span class="tag">${STATUS[t.status]}${t.is_creator ? ' · créateur' : ''}</span></li>`
      ).join('');
    }

    if (i.ok) {
      $('#invBox').hidden = !i.data.invitations.length;
      $('#invList').innerHTML = i.data.invitations.map(t =>
        `<li><span>${link(t)}<br><small class="hint">invité par ${G.esc(t.invited_by || '—')} · ${FORMAT[t.format]} · ${tc(t.time_control)}</small></span><span class="row inline"><button class="btn sm" data-join="${t.id}">Accepter</button><button class="btn alt sm" data-decline="${t.id}">Refuser</button></span></li>`
      ).join('');
    }
  }

  $('#invList').addEventListener('click', async e => {
    const j = e.target.closest('[data-join]'), d = e.target.closest('[data-decline]');
    if (j) {
      const r = await G.api(`/tournaments/${j.dataset.join}/join`, {method: 'POST', body: {}});
      if (r.ok) location.href = '/tournoi/' + j.dataset.join; else G.toast(G.errText(r));
    } else if (d) {
      const r = await G.api(`/tournaments/${d.dataset.decline}/invitation/decline`, {method: 'POST'});
      if (!r.ok) G.toast(G.errText(r));
      loadMine();
    }
  });

  $('#createBtn').onclick = async e => {
    e.target.disabled = true;
    const r = await G.api('/tournaments', {method: 'POST', body: {
      name: $('#tName').value.trim(),
      description: $('#tDesc').value.trim(),
      format: val('tf'),
      time_control: val('tt'),
      access: val('ta'),
      max_players: parseInt($('#tMax').value, 10),
      play: $('#tPlay').checked,
    }});
    if (!r.ok) { e.target.disabled = false; return G.toast(G.errText(r)); }
    location.href = '/tournoi/' + r.data.id;
  };

  $('#codeBtn').onclick = async () => {
    const code = $('#tCode').value.trim();
    if (!code) return;
    const r = await G.api('/tournaments/join', {method: 'POST', body: {code}});
    if (!r.ok) return G.toast(G.errText(r));
    location.href = '/tournoi/' + r.data.tournament_id;
  };

  async function loadLive() {
    const r = await G.api('/live');
    const rows = r.ok ? r.data.games : [];
    $('#liveCard').hidden = !rows.length;
    $('#liveList').innerHTML = rows.map(g =>
      `<li><span><strong>${G.esc(g.black || '—')}</strong> <span class="hint">contre</span> <strong>${G.esc(g.white || '—')}</strong><br><small class="hint">${G.esc(g.tournament || '')} · ${g.time_control === '5m' ? '5 min' : '10 min'}</small></span><a class="btn sm" href="/regarder/${g.id}">Regarder</a></li>`
    ).join('');
  }

  loadOpen();
  loadMine();
  loadLive();
  setInterval(() => { if (!document.hidden) { loadOpen(); loadLive(); } }, 15000);
})();
