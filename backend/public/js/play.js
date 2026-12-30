(async () => {
  const $ = G.$;
  const val = n => document.querySelector(`input[name=${n}]:checked`).value;
  let me = await G.loadMe();

  async function ensureUser() {
    if (me) return me;
    const r = await G.api('/auth/guest', {method: 'POST'});
    if (!r.ok) { G.toast(G.errText(r)); return null; }
    G.setToken(r.data.token);
    me = r.data.user;
    G._me = Promise.resolve(me);
    G.renderAccount();
    return me;
  }

  /* --- Contre l'IA (les invités peuvent jouer) --- */
  $('#startAi').onclick = async e => {
    e.target.disabled = true;
    if (!(await ensureUser())) { e.target.disabled = false; return; }
    const r = await G.api('/ai/games', {method: 'POST', body: {difficulty: val('diff'), color: val('color'), time_control: val('tc')}});
    if (r.ok && $('#trainMode') && $('#trainMode').checked) await G.api('/games/' + r.data.game_id + '/training', {method: 'POST', body: {}});
    if (!r.ok) { e.target.disabled = false; return G.toast(G.errText(r)); }
    location.href = '/jeu/' + r.data.game_id;
  };

  /* --- En ligne : réservé aux comptes enregistrés --- */
  const online = !!me && !me.is_guest;
  $('#onlineLocked').hidden = online;
  $('#onlineBox').hidden = !online;
  $('#loginLink').href = '/connexion?next=' + encodeURIComponent(location.pathname + location.search);
  if (!online) return;

  /* Partie rapide */
  let timer = null;
  const stopPoll = () => { clearTimeout(timer); timer = null; };
  const showSearching = on => { $('#searching').hidden = !on; $('#search').hidden = on; };

  function handleSearch(d) {
    stopPoll();
    if (d.status === 'matched') { location.href = '/jeu/' + d.game_id; return; }
    if (d.status === 'waiting') {
      showSearching(true);
      $('#searchMsg').textContent = 'Recherche d’un adversaire… ' + d.waited_seconds + ' s';
      timer = setTimeout(pollSearch, 2000);
    } else {
      showSearching(false);
    }
  }
  async function pollSearch() {
    const r = await G.api('/matchmaking/status');
    if (r.ok) handleSearch(r.data);
    else { G.toast(G.errText(r)); timer = setTimeout(pollSearch, 4000); }
  }

  async function measureRtt() {
    const t = [];
    for (let i = 0; i < 5; i++) {
      const a = performance.now();
      try { await fetch('/api/ping?_=' + Date.now(), {cache: 'no-store'}); t.push(performance.now() - a); } catch { /* ignoré */ }
    }
    if (t.length < 3) return null;
    t.sort((x, y) => x - y);
    return Math.round(t[Math.floor(t.length / 2)]);
  }

  $('#search').onclick = async () => {
    const [mode, tc] = val('onl').split(':');
    const r = await G.api('/matchmaking/search', {method: 'POST', body: {game_mode: mode, time_control: tc, rtt_ms: await measureRtt()}});
    if (!r.ok) return G.toast(G.errText(r));
    handleSearch(r.data);
  };
  $('#cancelSearch').onclick = async () => {
    stopPoll();
    const r = await G.api('/matchmaking/search', {method: 'DELETE'});
    handleSearch(r.ok ? r.data : {status: 'idle'});
  };
  pollSearch(); // reprend une recherche en cours après un rechargement de la page

  /* Partie privée */
  let pTimer = null, pCode = null;
  const stopPrivate = () => { clearTimeout(pTimer); pTimer = null; };

  async function pollPrivate() {
    const r = await G.api('/private-games/' + pCode);
    if (!r.ok) return;
    if (r.data.status === 'accepted' && r.data.game_id) { location.href = '/jeu/' + r.data.game_id; return; }
    if (r.data.status !== 'open') { $('#privateOut').hidden = true; G.toast('Le code a expiré ou a été annulé.'); return; }
    pTimer = setTimeout(pollPrivate, 2000);
  }

  $('#createPrivate').onclick = async () => {
    const r = await G.api('/private-games', {method: 'POST', body: {time_control: val('ptc'), color: val('pcolor')}});
    if (!r.ok) return G.toast(G.errText(r));
    pCode = r.data.code;
    $('#pCode').textContent = pCode;
    $('#pLink').value = location.origin + '/jouer?code=' + pCode;
    $('#privateOut').hidden = false;
    stopPrivate();
    pollPrivate();
  };
  $('#copyLink').onclick = async () => {
    try { await navigator.clipboard.writeText($('#pLink').value); G.toast('Lien copié.'); }
    catch { $('#pLink').select(); }
  };
  $('#cancelPrivate').onclick = async () => {
    stopPrivate();
    if (pCode) await G.api('/private-games/' + pCode, {method: 'DELETE'});
    $('#privateOut').hidden = true;
  };
  $('#joinPrivate').onclick = async () => {
    const code = $('#joinCode').value.trim();
    if (!code) return;
    const r = await G.api('/private-games/join', {method: 'POST', body: {code}});
    if (!r.ok) return G.toast(G.errText(r));
    location.href = '/jeu/' + r.data.game_id;
  };

  const fromLink = new URLSearchParams(location.search).get('code');
  if (fromLink) {
    $('#joinCode').value = fromLink.toUpperCase();
    G.toast('Code prérempli : appuyez sur « Rejoindre ».');
  }
})();
