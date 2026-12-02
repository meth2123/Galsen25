(async () => {
  const $ = G.$;
  const me = await G.requireAuth();
  if (!me) return;
  if (me.is_guest) { $('#locked').hidden = false; return; }
  $('#content').hidden = false;

  const tabs = document.querySelectorAll('[data-ftab]');
  const panels = document.querySelectorAll('[data-fpanel]');
  tabs.forEach(b => {
    b.onclick = () => {
      tabs.forEach(x => x.setAttribute('aria-selected', String(x === b)));
      panels.forEach(p => { p.hidden = p.dataset.fpanel !== b.dataset.ftab; });
    };
  });

  const sel = document.getElementById('challengeTc');
  document.querySelectorAll('[data-ftc]').forEach(b => {
    b.onclick = () => {
      sel.value = b.dataset.ftc;
      document.querySelectorAll('[data-ftc]').forEach(x => x.classList.toggle('is-active', x === b));
    };
  });

  const toggleCreateBtn = $('#toggleCreateClubBtn');
  const createForm = $('#clubCreateForm');
  const setCreateOpen = open => {
    createForm.hidden = !open;
    toggleCreateBtn.setAttribute('aria-expanded', String(open));
    toggleCreateBtn.textContent = open ? 'Fermer le formulaire' : '+ Créer un club (ville ou quartier)';
  };
  toggleCreateBtn.onclick = () => setCreateOpen(createForm.hidden);
  $('#cancelCreateClubBtn').onclick = () => setCreateOpen(false);

  const TC = {'5m': '5 min', '10m': '10 min', unlimited: 'illimité'};
  const NAME_COLORS = ['#f2c14e', '#58d68d', '#5dade2', '#eb984e', '#af7ac5', '#ec7063'];
  const nameColor = id => NAME_COLORS[Number(id || 0) % NAME_COLORS.length];

  // Styles & graines existants de GALSEN 25
  const AVATAR_STYLES = [
    {id: 'avataaars', label: 'Classique'},
    {id: 'adventurer', label: 'Aventure'},
    {id: 'micah', label: 'Illustré'},
    {id: 'lorelei', label: 'Portrait'},
    {id: 'pixel-art', label: 'Pixel'}
  ];
  const AVATAR_SEEDS = ['Dakar', 'Touba', 'Thies', 'SaintLouis', 'Kaolack', 'Ziguinchor', 'Mbour', 'Tivaouane', 'Pikine', 'Rufisque'];
  let activeAvStyle = 'avataaars';

  const clubAvatarImg = av => `<img src="${G.avatarUrl(av || 'adventurer:Dakar', false)}" alt="" style="width:100%;height:100%;object-fit:cover;display:block">`;

  const li = (label, buttons) => `<li class="friend-item"><span style="display:inline-flex;align-items:center;gap:9px;min-width:0">${label}</span><span class="row inline" style="flex-wrap:wrap;justify-content:flex-end;gap:6px">${buttons || ''}</span></li>`;
  const btn = (cls, act, id, text) => `<button class="btn ${cls} sm" data-act="${act}" data-id="${G.esc(String(id))}" type="button">${text}</button>`;

  let lastQuery = '';
  let activeChatFriend = null;
  let activeClub = null;

  function renderFriends(d) {
    $('#friendList').innerHTML = d.friends.length
      ? d.friends.map(u => {
          const liveBtn = u.live_game_id ? `<a class="btn sm live-pulse" href="/regarder/${u.live_game_id}">● Regarder</a>` : '';
          const badge = u.unread > 0 ? `<span class="unread-dot">${u.unread}</span>` : '';
          const left = `${G.avatar(u, 36)}<a href="/joueur/${u.id}" style="color:inherit;text-decoration:none;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${G.esc(u.name)}</a>`;
          const moreMenu = `<span class="friend-more">
            <button type="button" class="btn alt sm" data-more="${u.id}" aria-label="Options">⋯</button>
            <div class="friend-menu" id="fmenu-${u.id}" hidden>
              <button type="button" data-act="remove" data-id="${u.id}">Retirer l’ami</button>
              <button type="button" class="danger" data-act="block" data-id="${u.id}">Bloquer</button>
            </div>
          </span>`;
          return li(left, liveBtn + `<button class="btn alt sm" data-act="chat" data-id="${u.id}" type="button">Message${badge}</button>` + btn('', 'challenge', u.id, 'Défier') + moreMenu);
        }).join('')
      : '<li class="hint" style="padding:8px 4px">Aucun ami pour le moment. Ouvrez l’onglet Trouver pour ajouter un joueur.</li>';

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

  /* --- Messagerie privée entre amis --- */
  function renderPmMessages(msgs) {
    const box = $('#pmList');
    if (!msgs.length) {
      box.innerHTML = '<p class="hint" style="text-align:center;margin:auto">Aucun message. Lancez la discussion !</p>';
      return;
    }
    const wasBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
    box.innerHTML = msgs.map(m => {
      const tm = m.at ? new Date(m.at).toLocaleTimeString('fr-FR', {hour: '2-digit', minute: '2-digit'}) : '';
      return `<div style="align-self:${m.mine ? 'flex-end' : 'flex-start'};max-width:82%;background:${m.mine ? '#144d3b' : '#112820'};border:1px solid ${m.mine ? '#246e56' : '#1f4234'};color:#f4f7f5;padding:8px 11px;border-radius:14px;font-size:13.5px;line-height:1.35">
        <div>${G.esc(m.body)}</div>
        <div style="font-size:10.5px;color:#9eb5aa;text-align:right;margin-top:2px">${tm}</div>
      </div>`;
    }).join('');
    if (wasBottom) box.scrollTop = box.scrollHeight;
  }

  async function openChat(friendId) {
    const r = await G.api(`/friends/${friendId}/messages`);
    if (!r.ok) {
      G.toast(G.errText(r));
      $('#pmModal').hidden = true;
      activeChatFriend = null;
      return;
    }
    activeChatFriend = r.data.friend;
    $('#pmTitle').textContent = activeChatFriend.name;
    $('#pmAvatar').innerHTML = G.avatar(activeChatFriend, 32);
    $('#pmModal').hidden = false;
    renderPmMessages(r.data.messages || []);
    $('#pmList').scrollTop = $('#pmList').scrollHeight;
  }

  $('#pmClose').onclick = () => { $('#pmModal').hidden = true; activeChatFriend = null; load(); };
  $('#pmModal').onclick = e => { if (e.target === $('#pmModal')) { $('#pmModal').hidden = true; activeChatFriend = null; } };

  $('#pmForm').onsubmit = async e => {
    e.preventDefault();
    if (!activeChatFriend) return;
    const inp = $('#pmInput');
    const body = inp.value.trim();
    if (!body) return;
    inp.value = '';
    const r = await G.api(`/friends/${activeChatFriend.id}/messages`, {method: 'POST', body: {body}});
    if (!r.ok) {
      G.toast(G.errText(r));
      $('#pmModal').hidden = true;
      activeChatFriend = null;
      await load();
      return;
    }
    await openChat(activeChatFriend.id);
  };

  /* --- Sélecteur d'avatar du club --- */
  function renderClubAvatarPicker() {
    if (!activeClub || !activeClub.is_owner) return;
    const cur = activeClub.avatar || '';
    $('#clubAvatarCats').innerHTML = AVATAR_STYLES.map(st =>
      `<button type="button" class="av-cat${st.id === activeAvStyle ? ' is-active' : ''}" data-cavstyle="${st.id}">${st.label}</button>`
    ).join('');

    $('#clubAvatarGrid').innerHTML = AVATAR_SEEDS.map(seed => {
      const val = `${activeAvStyle}:${seed}`;
      return `<button type="button" class="club-av-opt${cur === val ? ' is-selected' : ''}" data-cavval="${val}" aria-label="${seed}">${clubAvatarImg(val)}</button>`;
    }).join('');
  }

  async function saveClubAvatar(newAvatar) {
    if (!activeClub || !activeClub.is_owner) return;
    const r = await G.api(`/clubs/${activeClub.id}`, {method: 'PUT', body: {
      city: activeClub.city,
      description: activeClub.description,
      avatar: newAvatar,
    }});
    if (!r.ok) return G.toast(G.errText(r));
    activeClub.avatar = r.data.avatar || newAvatar;
    $('#clubHeaderCrest').innerHTML = clubAvatarImg(activeClub.avatar);
    $('#clubSheetAvatar').innerHTML = clubAvatarImg(activeClub.avatar);
    renderClubAvatarPicker();
    G.toast('Avatar du club mis à jour.');
    loadClubs();
  }

  $('#clubAvatarCats').onclick = e => {
    const b = e.target.closest('button[data-cavstyle]');
    if (!b) return;
    activeAvStyle = b.dataset.cavstyle;
    renderClubAvatarPicker();
  };

  $('#clubAvatarGrid').onclick = e => {
    const b = e.target.closest('button[data-cavval]');
    if (!b) return;
    saveClubAvatar(b.dataset.cavval);
  };

  $('#clubRandAvatarBtn').onclick = () => {
    const st = AVATAR_STYLES[Math.floor(Math.random() * AVATAR_STYLES.length)].id;
    const sd = AVATAR_SEEDS[Math.floor(Math.random() * AVATAR_SEEDS.length)] + Math.floor(1 + Math.random() * 99);
    activeAvStyle = st;
    saveClubAvatar(`${st}:${sd}`);
  };

  /* --- Clubs & Équipes --- */
  function clubCardHtml(c, isMineCard) {
    const cityPill = c.city ? `<span class="soc-pill">📍 ${G.esc(c.city)}</span>` : '';
    const countPill = `<span class="soc-pill">${c.members_count} membre${c.members_count > 1 ? 's' : ''}</span>`;
    const ownerPill = c.is_owner ? `<span class="soc-pill gold">Fondateur</span>` : '';
    const codePill = isMineCard ? `<span class="soc-pill code">${G.esc(c.code)}</span>` : '';
    const actions = isMineCard
      ? btn('', 'club_view', c.id, 'Ouvrir')
      : btn('alt', 'club_view', c.id, 'Voir') + (c.is_member ? '' : btn('', 'club_join', c.id, 'Rejoindre'));

    return `<li class="club-item${isMineCard ? ' is-mine' : ''}">
      <div style="display:flex;align-items:center;gap:11px;min-width:0;flex:1">
        <div class="club-crest">${clubAvatarImg(c.avatar)}</div>
        <div style="min-width:0;flex:1">
          <div style="font-size:15px;font-weight:800;color:#f4f7f5;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${G.esc(c.name)}</div>
          <div class="club-meta">${cityPill}${countPill}${ownerPill}${codePill}</div>
        </div>
      </div>
      <span class="row inline" style="gap:6px;flex:0 0 auto">${actions}</span>
    </li>`;
  }

  async function loadClubs() {
    const q = ($('#clubSearchQ') ? $('#clubSearchQ').value.trim() : '');
    const r = await G.api('/clubs' + (q ? '?q=' + encodeURIComponent(q) : ''));
    if (!r.ok) return;

    const mine = r.data.mine || [];
    const badge = $('#myClubBadge');
    badge.hidden = !mine.length;
    badge.textContent = String(mine.length);
    $('#myClubList').innerHTML = mine.length
      ? mine.map(c => clubCardHtml(c, true)).join('')
      : '<li class="hint" style="padding:6px 2px">Vous n’êtes dans aucun club pour le moment.</li>';

    const all = r.data.clubs || [];
    $('#allClubList').innerHTML = all.length
      ? all.map(c => clubCardHtml(c, false)).join('')
      : '<li class="hint" style="padding:6px 2px">Aucun club trouvé.</li>';
  }

  function renderClubMessages(msgs) {
    const box = $('#clubChatList');
    const vp = $('#clubChatViewport');
    if (!msgs || !msgs.length) {
      box.innerHTML = '';
      return;
    }
    const wasBottom = vp.scrollHeight - vp.scrollTop - vp.clientHeight < 80;
    let lastDay = '';
    const html = [];

    for (const m of msgs) {
      const dt = m.at ? new Date(m.at) : null;
      const dayLabel = dt ? dt.toLocaleDateString('fr-FR', {day: 'numeric', month: 'long', year: 'numeric'}) : '';
      if (dayLabel && dayLabel !== lastDay) {
        lastDay = dayLabel;
        html.push(`<div style="align-self:center;background:#0e2820;border:1px solid #1d4234;color:#9eb8ac;font-size:11.5px;font-weight:700;padding:4px 12px;border-radius:10px;margin:6px 0">${G.esc(dayLabel)}</div>`);
      }

      const tm = dt ? dt.toLocaleTimeString('fr-FR', {hour: '2-digit', minute: '2-digit'}) : '';
      const bg = m.mine ? '#144d3b' : '#112820';
      const bd = m.mine ? '#246e56' : '#1f4234';
      const align = m.mine ? 'flex-end' : 'flex-start';
      const corner = m.mine ? 'border-top-right-radius:3px' : 'border-top-left-radius:3px';
      const senderLine = m.mine ? '' : `<div style="font-size:12px;font-weight:800;color:${nameColor(m.user_id)};margin-bottom:2px">${G.esc(m.name)}</div>`;

      html.push(`<div style="align-self:${align};max-width:82%;background:${bg};border:1px solid ${bd};border-radius:14px;${corner};padding:7px 11px 6px;box-shadow:0 2px 6px rgba(0,0,0,.22);word-break:break-word">
        ${senderLine}
        <div style="font-size:14px;color:#f4f7f5;line-height:1.38">
          <span>${G.esc(m.body)}</span>
          <span style="float:right;margin-left:10px;margin-top:4px;font-size:10.5px;color:#9ab5a8">${tm}</span>
        </div>
      </div>`);
    }

    box.innerHTML = html.join('');
    if (wasBottom) vp.scrollTop = vp.scrollHeight;
  }

  async function viewClub(clubId, silent = false) {
    const r = await G.api('/clubs/' + clubId);
    if (!r.ok) {
      if (!silent) G.toast(G.errText(r));
      return;
    }
    activeClub = r.data;
    const members = activeClub.members || [];
    const namesPreview = members.map(m => m.is_me ? 'Vous' : m.name).join(', ');

    if (!silent && activeClub.avatar && activeClub.avatar.includes(':')) {
      const st = activeClub.avatar.split(':')[0];
      if (AVATAR_STYLES.some(x => x.id === st)) activeAvStyle = st;
    }

    $('#clubModal').hidden = false;
    $('#clubHeaderCrest').innerHTML = clubAvatarImg(activeClub.avatar);
    $('#clubDetailTitle').textContent = activeClub.city ? `${activeClub.name} · ${activeClub.city}` : activeClub.name;
    $('#clubHeaderSubtitle').textContent = namesPreview || `${members.length} membre(s)`;

    $('#clubPinnedNotice').innerHTML = `🔒 Discussion du club <strong>${G.esc(activeClub.name)}</strong> · Code : <strong>${G.esc(activeClub.code)}</strong>.<br>Appuyez sur le nom du club en haut pour défier un membre, changer l’avatar ou inviter sur WhatsApp.`;

    $('#clubJoinBanner').hidden = activeClub.is_member;
    $('#clubChatForm').hidden = !activeClub.is_member;
    $('#clubChatList').hidden = !activeClub.is_member;

    if (activeClub.is_member) {
      renderClubMessages(activeClub.messages || []);
      if (!silent) $('#clubChatViewport').scrollTop = $('#clubChatViewport').scrollHeight;
    }

    $('#clubSheetAvatar').innerHTML = clubAvatarImg(activeClub.avatar);
    $('#clubSheetTitle').textContent = activeClub.name;
    $('#clubDetailMeta').textContent = `${activeClub.city ? activeClub.city + ' · ' : ''}Code : ${activeClub.code}`;
    $('#clubDetailDesc').textContent = activeClub.description || 'Aucune annonce pour le moment.';
    $('#clubAvatarBox').hidden = !activeClub.is_owner;
    if (activeClub.is_owner) renderClubAvatarPicker();

    $('#clubOwnerEdit').hidden = !activeClub.is_owner;
    if (!silent) $('#clubEditDescInput').value = activeClub.description || '';
    $('#clubLeaveBtn').hidden = !activeClub.is_member;

    $('#clubMemberCount').textContent = String(members.length);
    $('#clubMemberList').innerHTML = members.map(m => {
      const tag = m.role === 'owner' ? ' · Fondateur' : '';
      const left = `${G.avatar(m, 32)}<a href="/joueur/${m.id}" style="color:inherit;text-decoration:none"><strong>${G.esc(m.name)}</strong><small class="hint">${tag}</small></a>`;
      if (m.is_me) return li(left, '');
      const liveBtn = m.live_game_id ? `<a class="btn sm live-pulse" href="/regarder/${m.live_game_id}">● Regarder</a>` : '';
      const chalBtn = activeClub.is_member ? btn('', 'club_challenge', m.id, 'Défier') : '';
      const addBtn = m.relation === 'none' ? btn('alt', 'add', m.id, '+ Ami') : '';
      const kickBtn = activeClub.is_owner ? btn('alt', 'club_kick', m.id, 'Retirer') : '';
      return li(left, liveBtn + chalBtn + addBtn + kickBtn);
    }).join('');
  }

  $('#clubDetailClose').onclick = () => { $('#clubInfoSheet').hidden = true; $('#clubModal').hidden = true; activeClub = null; };
  $('#clubHeaderInfo').onclick = () => { if (activeClub) $('#clubInfoSheet').hidden = false; };
  $('#clubOpenInfoBtn').onclick = () => { if (activeClub) $('#clubInfoSheet').hidden = false; };
  $('#clubInfoClose').onclick = () => { $('#clubInfoSheet').hidden = true; };
  $('#clubInfoSheet').onclick = e => { if (e.target === $('#clubInfoSheet')) $('#clubInfoSheet').hidden = true; };

  $('#clubCopyCode').onclick = async () => {
    if (!activeClub) return;
    try { await navigator.clipboard.writeText(activeClub.code); G.toast('Code du club copié : ' + activeClub.code); } catch { G.toast(activeClub.code); }
  };

  $('#clubWaShareBtn').onclick = () => {
    if (!activeClub) return;
    const msg = `Rejoins mon club "${activeClub.name}"${activeClub.city ? ' (' + activeClub.city + ')' : ''} sur GALSEN 25 !\nCode du club : ${activeClub.code}\n${location.origin}/amis`;
    window.open('https://wa.me/?text=' + encodeURIComponent(msg), '_blank', 'noopener');
  };

  $('#clubSaveDescBtn').onclick = async () => {
    if (!activeClub) return;
    const r = await G.api(`/clubs/${activeClub.id}`, {method: 'PUT', body: {
      city: activeClub.city,
      description: $('#clubEditDescInput').value.trim(),
      avatar: activeClub.avatar,
    }});
    if (!r.ok) return G.toast(G.errText(r));
    G.toast('Annonce mise à jour.');
    viewClub(activeClub.id, true);
  };

  $('#clubChatForm').onsubmit = async e => {
    e.preventDefault();
    if (!activeClub) return;
    const inp = $('#clubChatInput');
    const body = inp.value.trim();
    if (!body) return;
    inp.value = '';
    const r = await G.api(`/clubs/${activeClub.id}/messages`, {method: 'POST', body: {body}});
    if (!r.ok) return G.toast(G.errText(r));
    await viewClub(activeClub.id, true);
    $('#clubChatViewport').scrollTop = $('#clubChatViewport').scrollHeight;
  };

  $('#clubJoinFromModal').onclick = async () => {
    if (!activeClub) return;
    const r = await G.api('/clubs/join', {method: 'POST', body: {club_id: activeClub.id}});
    if (!r.ok) return G.toast(G.errText(r));
    G.toast('Vous avez rejoint le club !');
    await loadClubs();
    viewClub(activeClub.id);
  };

  $('#clubLeaveBtn').onclick = async () => {
    if (!activeClub || !confirm('Quitter ce club ?')) return;
    const r = await G.api(`/clubs/${activeClub.id}/leave`, {method: 'POST'});
    if (!r.ok) return G.toast(G.errText(r));
    $('#clubInfoSheet').hidden = true;
    $('#clubModal').hidden = true;
    activeClub = null;
    G.toast('Vous avez quitté le club.');
    loadClubs();
  };

  $('#clubJoinCodeBtn').onclick = async () => {
    const code = $('#clubJoinCode').value.trim().toUpperCase();
    if (!code) return;
    const r = await G.api('/clubs/join', {method: 'POST', body: {code}});
    if (!r.ok) return G.toast(G.errText(r));
    $('#clubJoinCode').value = '';
    G.toast('Club rejoint !');
    await loadClubs();
    viewClub(r.data.id);
  };

  createForm.onsubmit = async e => {
    e.preventDefault();
    const r = await G.api('/clubs', {method: 'POST', body: {
      name: $('#clubName').value.trim(),
      city: $('#clubCity').value.trim(),
      description: $('#clubDesc').value.trim(),
    }});
    if (!r.ok) return G.toast(G.errText(r));
    $('#clubName').value = '';
    $('#clubCity').value = '';
    $('#clubDesc').value = '';
    setCreateOpen(false);
    G.toast('Club créé ! Code : ' + r.data.code);
    await loadClubs();
    viewClub(r.data.id);
  };

  $('#clubSearchBtn').onclick = loadClubs;
  $('#clubSearchQ').addEventListener('keydown', e => { if (e.key === 'Enter') loadClubs(); });

  document.addEventListener('click', e => {
    const moreBtn = e.target.closest('button[data-more]');
    if (moreBtn) {
      const targetId = 'fmenu-' + moreBtn.dataset.more;
      document.querySelectorAll('.friend-menu').forEach(m => {
        if (m.id === targetId) m.hidden = !m.hidden;
        else m.hidden = true;
      });
      return;
    }
    if (!e.target.closest('.friend-more')) {
      document.querySelectorAll('.friend-menu').forEach(m => { m.hidden = true; });
    }
  });

  async function handleActionClick(e) {
    const b = e.target.closest('button[data-act]');
    if (!b) return;
    const {act, id} = b.dataset;
    if (act === 'chat') { openChat(id); return; }
    if (act === 'club_view') { viewClub(id); return; }
    if (act === 'block' && b.dataset.sure !== '1') { b.dataset.sure = '1'; b.textContent = 'Confirmer blocage'; return; }
    b.disabled = true;
    let r;

    if (act === 'challenge') {
      r = await G.api(`/friends/${id}/challenge`, {method: 'POST', body: {time_control: $('#challengeTc').value, color: 'random'}});
      if (r.ok) G.toast('Défi envoyé : en attente de la réponse.');
    } else if (act === 'club_challenge' && activeClub) {
      r = await G.api(`/clubs/${activeClub.id}/challenge/${id}`, {method: 'POST', body: {time_control: $('#clubChallengeTc').value, color: 'random'}});
      if (r.ok) G.toast('Défi envoyé au membre du club !');
    } else if (act === 'club_kick' && activeClub) {
      r = await G.api(`/clubs/${activeClub.id}/members/${id}`, {method: 'DELETE'});
      if (r.ok) G.toast('Membre retiré du club.');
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
      if (r.ok) G.toast('Demande d’ami envoyée.');
    } else if (act === 'cacc') {
      r = await G.api('/private-games/join', {method: 'POST', body: {code: id}});
      if (r.ok) { location.href = '/jeu/' + r.data.game_id; return; }
    } else if (act === 'cdec') {
      r = await G.api(`/challenges/${id}/decline`, {method: 'POST'});
    } else if (act === 'ccancel') {
      r = await G.api(`/private-games/${id}`, {method: 'DELETE'});
    } else if (act === 'club_join') {
      r = await G.api('/clubs/join', {method: 'POST', body: {club_id: Number(id)}});
      if (r.ok) { G.toast('Club rejoint !'); await loadClubs(); viewClub(id); return; }
    }

    b.disabled = false;
    if (r && !r.ok) G.toast(G.errText(r));
    await load();
    if (activeClub && !$('#clubModal').hidden) viewClub(activeClub.id, true);
    if (lastQuery.length >= 2) search();
  }

  $('#content').addEventListener('click', handleActionClick);
  $('#clubInfoSheet').addEventListener('click', handleActionClick);

  async function load() {
    const [f, c] = await Promise.all([G.api('/friends'), G.api('/challenges')]);
    if (f.ok) renderFriends(f.data);
    if (c.ok) renderChallenges(c.data);
    if (!$('#blkBox')) $('#content').insertAdjacentHTML('beforeend', '<div class="soc-card" id="blkBox" hidden><div class="soc-head"><h2>Joueurs bloqués</h2></div><ul class="soc-stack" id="blkList"></ul></div>');
    const bk = await G.api('/blocks');
    if (bk.ok) { $('#blkBox').hidden = !bk.data.blocked.length; $('#blkList').innerHTML = bk.data.blocked.map(u => li(G.esc(u.name), btn('alt', 'unblock', u.id, 'Débloquer'))).join(''); }
    if (activeChatFriend && !$('#pmModal').hidden) {
      await openChat(activeChatFriend.id);
    }
    if (activeClub && !$('#clubModal').hidden) {
      await viewClub(activeClub.id, true);
    }
  }

  async function search() {
    lastQuery = $('#q').value.trim();
    if (lastQuery.length < 2) { $('#results').innerHTML = '<li class="hint">Tapez au moins 2 lettres.</li>'; return; }
    const r = await G.api('/players/search?q=' + encodeURIComponent(lastQuery));
    if (!r.ok) return G.toast(G.errText(r));
    const REL = {friend: 'Déjà ami', pending_out: 'Demande envoyée'};
    $('#results').innerHTML = r.data.players.length
      ? r.data.players.map(p => li(G.esc(p.name),
          p.relation === 'none' ? btn('', 'add', p.id, 'Ajouter') + btn('alt', 'block', p.id, 'Bloquer')
          : p.relation === 'pending_in' ? btn('', 'accept', p.id, 'Accepter')
          : `<small>${REL[p.relation]}</small>`)).join('')
      : '<li class="hint">Aucun joueur trouvé.</li>';
  }

  $('#searchBtn').onclick = search;
  $('#q').addEventListener('keydown', e => { if (e.key === 'Enter') search(); });

  await Promise.all([load(), loadClubs()]);
  setInterval(load, 4000);
})();
