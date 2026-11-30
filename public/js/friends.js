(async () => {
  const $ = G.$;
  const me = await G.requireAuth();
  if (!me) return;
  if (me.is_guest) { $('#locked').hidden = false; return; }
  $('#content').hidden = false;

  const TC = {'5m': '5 min', '10m': '10 min', unlimited: 'illimité'};
  const li = (label, buttons) => `<li><span>${label}</span><span class="row inline">${buttons || ''}</span></li>`;
  const btn = (cls, act, id, text) => `<button class="btn ${cls} sm" data-act="${act}" data-id="${G.esc(String(id))}" type="button">${text}</button>`;
  let lastQuery = '';

  function renderFriends(d) {
    $('#friendList').innerHTML = d.friends.length
      ? d.friends.map(u => li(G.esc(u.name), btn('', 'challenge', u.id, 'Défier') + btn('alt', 'remove', u.id, 'Retirer') + btn('alt', 'block', u.id, 'Bloquer'))).join('')
      : '<li>Aucun ami pour le moment. Cherchez un joueur ci-dessous.</li>';

    const reqs = d.incoming.map(u => li(G.esc(u.name) + ' veut devenir votre ami', btn('', 'accept', u.id, 'Accepter') + btn('alt', 'decline', u.id, 'Refuser')))
      .concat(d.outgoing.map(u => li('Demande envoyée à ' + G.esc(u.name), btn('alt', 'decline', u.id, 'Annuler'))));
    $('#reqBox').hidden = !reqs.length;
    $('#reqList').innerHTML = reqs.join('');
  }

  function renderChallenges(d) {
    const done = d.sent.find(s => s.status === 'accepted' && s.game_id && s.accepted_seconds_ago <= 30);
    if (done) { location.href = '/jeu/' + done.game_id; return; }

    $('#recvBox').hidden = !d.received.length;
    $('#recvList').innerHTML = d.received.map(c =>
      li(`${G.esc(c.from)} ${c.rematch ? 'propose une revanche' : 'vous défie'} · ${TC[c.time_control]}`, btn('', 'cacc', c.code, 'Accepter') + btn('alt', 'cdec', c.code, 'Refuser'))
    ).join('');

    const open = d.sent.filter(s => s.status === 'open');
    $('#sentBox').hidden = !open.length;
    $('#sentList').innerHTML = open.map(s =>
      li(`En attente de ${G.esc(s.to)} · ${TC[s.time_control]}`, btn('alt', 'ccancel', s.code, 'Annuler'))
    ).join('');
  }

  async function load() {
    const [f, c] = await Promise.all([G.api('/friends'), G.api('/challenges')]);
    if (f.ok) renderFriends(f.data);
    if (c.ok) renderChallenges(c.data);
    if (!$('#blkBox')) $('#content').insertAdjacentHTML('beforeend', '<div class="card" id="blkBox" hidden><h2>Joueurs bloqués</h2><ul class="list" id="blkList"></ul></div>');
    const bk = await G.api('/blocks');
    if (bk.ok) { $('#blkBox').hidden = !bk.data.blocked.length; $('#blkList').innerHTML = bk.data.blocked.map(u => li(G.esc(u.name), btn('alt', 'unblock', u.id, 'Débloquer'))).join(''); }
  }

  async function search() {
    lastQuery = $('#q').value.trim();
    if (lastQuery.length < 2) { $('#results').innerHTML = '<li>Tapez au moins 2 lettres.</li>'; return; }
    const r = await G.api('/players/search?q=' + encodeURIComponent(lastQuery));
    if (!r.ok) return G.toast(G.errText(r));
    const REL = {friend: 'Déjà ami', pending_out: 'Demande envoyée'};
    $('#results').innerHTML = r.data.players.length
      ? r.data.players.map(p => li(G.esc(p.name),
          p.relation === 'none' ? btn('', 'add', p.id, 'Ajouter') + btn('alt', 'block', p.id, 'Bloquer')
          : p.relation === 'pending_in' ? btn('', 'accept', p.id, 'Accepter')
          : `<small>${REL[p.relation]}</small>`)).join('')
      : '<li>Aucun joueur trouvé.</li>';
  }

  $('#searchBtn').onclick = search;
  $('#q').addEventListener('keydown', e => { if (e.key === 'Enter') search(); });

  $('#content').addEventListener('click', async e => {
    const b = e.target.closest('button[data-act]');
    if (!b) return;
    const {act, id} = b.dataset;
    if (act === 'block' && b.dataset.sure !== '1') { b.dataset.sure = '1'; b.textContent = 'Confirmer'; return; }
    b.disabled = true;
    let r;

    if (act === 'challenge') {
      r = await G.api(`/friends/${id}/challenge`, {method: 'POST', body: {time_control: $('#challengeTc').value, color: 'random'}});
      if (r.ok) G.toast('Défi envoyé : en attente de la réponse.');
    } else if (act === 'block') {
      r = await G.api('/blocks', {method: 'POST', body: {user_id: Number(id)}});
      if (r.ok) G.toast('Joueur bloqué.');
    } else if (act === 'unblock') {
      r = await G.api('/blocks/' + id, {method: 'DELETE'});
    } else if (act === 'remove' || act === 'decline') {
      r = await G.api(`/friends/${id}`, {method: 'DELETE'});
    } else if (act === 'accept') {
      r = await G.api(`/friends/${id}/accept`, {method: 'POST'});
    } else if (act === 'add') {
      r = await G.api('/friends', {method: 'POST', body: {user_id: Number(id)}});
    } else if (act === 'cacc') {
      r = await G.api('/private-games/join', {method: 'POST', body: {code: id}});
      if (r.ok) { location.href = '/jeu/' + r.data.game_id; return; }
    } else if (act === 'cdec') {
      r = await G.api(`/challenges/${id}/decline`, {method: 'POST'});
    } else if (act === 'ccancel') {
      r = await G.api(`/private-games/${id}`, {method: 'DELETE'});
    }

    if (r && !r.ok) G.toast(G.errText(r));
    await load();
    if (lastQuery.length >= 2) search();
  });

  await load();
  setInterval(load, 4000);
})();
