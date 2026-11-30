(() => {
  const ID = document.getElementById('app').dataset.id;
  const $ = G.$;
  const BEAT_MS = 8000;

  let latest = null, started = false, me = null, oppId = null;
  let members = null, serverOnline = true, serverAway = 0, reconnect = 60, offlineAt = null, lastKick = 0;
  let chatAvailable = false, chatOn = false, enabledMe = true, enabledOpp = true, lastChatId = 0;
  const shown = new Set();

  const sync = v => document.dispatchEvent(new CustomEvent('galsen:sync', {detail: {version: v}}));
  const finished = () => !!latest && latest.status === 'finished';

  document.addEventListener('galsen:state', e => {
    latest = e.detail;
    if (started) return;
    const human = !latest.ai_difficulty && !Object.values(latest.players).some(p => p.is_bot);
    if (!human) return; // contre l'IA : ni présence, ni chat, ni abonnement
    started = true;
    init(latest);
  });

  async function init(g) {
    me = await G.loadMe();
    oppId = g.players[g.your_color === 'black' ? 'white' : 'black'].id;
    $('#presenceBox').hidden = false;

    new G.Realtime('game.' + ID, {
      onAlive: ok => { if (ok) { sync(); beat(); } else members = null; updatePresence(); },
      onMembers: set => { members = set; updatePresence(); },
      onEvent: (name, data) => {
        if (name === 'chat.message') return addChat(data);
        if (['move.played', 'surplace.claimed', 'game.finished'].includes(name)) sync(data && data.version);
      },
    }).start();

    beat();
    setInterval(() => { if (!finished()) beat(); }, BEAT_MS);
    setInterval(updatePresence, 1000);
    setInterval(() => { if (window.GALSEN_WS_OK && !finished()) sync(); }, 20000); // filet de sécurité

    await loadChat();
    let n = 0;
    setInterval(() => { if (!window.GALSEN_WS_OK || ++n % 6 === 0) loadChat(); }, 5000);
  }

  /* Présence : signe de vie vers le serveur + indicateur de l'adversaire */
  async function beat() {
    const r = await G.api(`/games/${ID}/heartbeat`, {method: 'POST'});
    if (!r.ok) return;
    const p = r.data.presence || {};
    reconnect = p.reconnect_seconds || reconnect;
    if (p.tracked) { serverOnline = p.online; serverAway = p.away_seconds || 0; }
    if (r.data.finished && !finished()) sync();
    updatePresence();
  }

  function updatePresence() {
    const box = $('#presenceBox');
    if (!latest || !box) return;
    if (finished()) { box.hidden = true; return; }

    const online = members ? members.has(String(oppId)) : serverOnline;

    if (online) {
      offlineAt = null;
      box.className = 'presence on';
      box.textContent = 'Adversaire connecté';
      return;
    }

    if (offlineAt === null) offlineAt = Date.now() - (members ? 0 : serverAway * 1000);
    const left = Math.max(0, Math.ceil(reconnect - (Date.now() - offlineAt) / 1000));
    box.className = 'presence off';
    box.textContent = left > 0
      ? `Adversaire déconnecté : abandon automatique dans environ ${left} s`
      : 'Délai de reconnexion dépassé : clôture de la partie…';

    if (left === 0 && Date.now() - lastKick > 5000) { lastKick = Date.now(); beat(); }
  }

  /* Chat */
  function addChat(m) {
    if (!chatOn || !m || shown.has(m.id)) return;
    shown.add(m.id);
    lastChatId = Math.max(lastChatId, m.id);
    const mine = !!me && m.user_id === me.id;
    const li = document.createElement('li');
    li.className = mine ? 'me' : '';
    li.innerHTML = `<b>${G.esc(m.name)}</b> ${G.esc(m.body)}` + (mine ? '' : ` <button class="rep" type="button" data-id="${m.id}">Signaler</button>`);
    const ul = $('#chatList');
    ul.appendChild(li);
    ul.scrollTop = ul.scrollHeight;
  }

  function applyChatState() {
    $('#chatCard').hidden = !chatAvailable;
    $('#chatToggle').checked = enabledMe;
    $('#chatBody').hidden = !chatOn;
    const input = $('#chatInput');
    input.disabled = !enabledOpp;
    input.placeholder = enabledOpp ? 'Votre message…' : 'Votre adversaire a désactivé le chat.';
    $('#chatSend').disabled = !enabledOpp;
  }

  async function loadChat() {
    const r = await G.api(`/games/${ID}/chat?after=${lastChatId}`);
    if (!r.ok) return;
    chatAvailable = r.data.available;
    enabledMe = r.data.enabled_me;
    enabledOpp = r.data.enabled_opponent;
    chatOn = chatAvailable && enabledMe;
    applyChatState();
    r.data.messages.forEach(addChat);
  }

  $('#chatForm').onsubmit = async e => {
    e.preventDefault();
    const input = $('#chatInput'), body = input.value.trim();
    if (!body) return;
    const r = await G.api(`/games/${ID}/chat`, {method: 'POST', body: {body}});
    if (!r.ok) { G.toast(G.errText(r)); if (r.status === 422) loadChat(); return; }
    input.value = '';
    addChat(r.data);
  };

  $('#chatToggle').onchange = async e => {
    const want = e.target.checked;
    const r = await G.api('/me/settings', {method: 'PUT', body: {chat_enabled: want}});
    if (!r.ok) { e.target.checked = !want; return G.toast(G.errText(r)); }
    shown.clear();
    lastChatId = 0;
    $('#chatList').innerHTML = '';
    await loadChat();
  };

  const blk = document.createElement('button');
  blk.className = 'btn alt sm'; blk.type = 'button'; blk.textContent = 'Bloquer cet adversaire';
  $('#chatForm').after(blk);
  blk.onclick = async () => {
    if (!oppId) return;
    if (!blk.dataset.sure) { blk.dataset.sure = '1'; blk.textContent = 'Confirmer le blocage'; return; }
    blk.disabled = true;
    const r = await G.api('/blocks', {method: 'POST', body: {user_id: oppId}});
    G.toast(r.ok ? 'Joueur bloqué : le chat est fermé.' : G.errText(r));
    if (r.ok) loadChat(); else { blk.disabled = false; }
  };

  $('#chatList').addEventListener('click', async e => {
    const b = e.target.closest('.rep');
    if (!b) return;
    b.disabled = true;
    const r = await G.api(`/games/${ID}/chat/${b.dataset.id}/report`, {method: 'POST'});
    G.toast(r.ok ? 'Merci, le message a été signalé.' : G.errText(r));
  });
})();
