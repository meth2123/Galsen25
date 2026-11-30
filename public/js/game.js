(async () => {
  const ID = document.getElementById('app').dataset.id;
  const $ = G.$;
  const REASONS = {elimination: 'plus aucun pion', draw_one_each: 'un pion chacun', draw_agreement: 'nul par accord', draw_repetition: 'répétition de position', timeout: 'temps écoulé', resignation: 'abandon', abandonment: 'déconnexion prolongée'};

  let game = null, shown = null, legal = [], selected = null, last = [], moves = [];
  let busy = false, animating = false, override = '', clockAt = 0, expiring = false;

  const board = new G.Board($('#board'), onCell);
  const colorOf = id => (id[0] === 'B' ? 'black' : 'white');
  const oppColor = () => (game.your_color === 'black' ? 'white' : 'black');
  const myTurn = () => !!game && game.status !== 'finished' && game.current_player === game.your_color;
  const nameOf = c => (game.players[c] ? game.players[c].name : c);
  const isBot = c => !!(game.players[c] && game.players[c].is_bot);
  const clone = b => b.map(row => row.map(p => (p ? {...p} : null)));
  const findPos = (b, id) => {
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) if (b[r][c] && b[r][c].id === id) return {row: r, col: c};
    return null;
  };

  /* Liste des coups (notation : e2–e3 pour un déplacement, e2×e4 pour une prise) */
  function note(p) {
    if (p.type === 'move') {
      moves.push({color: colorOf(p.piece_id), text: G.sq(p.from.row, p.from.col) + '–' + G.sq(p.to.row, p.to.col), piece: null});
      last = [p.from, p.to];
    } else if (p.type === 'capture') {
      const prev = moves[moves.length - 1];
      if (prev && prev.piece === p.piece_id) prev.text += '×' + G.sq(p.to.row, p.to.col);
      else moves.push({color: colorOf(p.piece_id), text: G.sq(p.from.row, p.from.col) + '×' + G.sq(p.to.row, p.to.col), piece: p.piece_id});
      last = [p.from, p.to];
    } else if (p.type === 'promotion' && moves.length) {
      moves[moves.length - 1].text += '♛';
    } else if (p.type === 'surplace_claimed') {
      moves.push({color: p.claimed_by, text: 'surplace ' + G.sq(p.position.row, p.position.col), piece: null});
      last = [p.position];
    }
  }

  function applyEvent(b, p) {
    if (p.type === 'move' || p.type === 'capture') {
      const piece = b[p.from.row][p.from.col];
      if (piece && piece.id === p.piece_id) { b[p.from.row][p.from.col] = null; b[p.to.row][p.to.col] = piece; }
      if (p.type === 'capture') { const cp = findPos(b, p.captured_piece_id); if (cp) b[cp.row][cp.col] = null; }
    } else if (p.type === 'promotion') {
      const pos = findPos(b, p.piece_id);
      if (pos) b[pos.row][pos.col].type = 'king';
    } else if (p.type === 'surplace_claimed') {
      const pos = findPos(b, p.piece_id);
      if (pos) b[pos.row][pos.col] = null;
    }
  }

  /* Rejoue les coups reçus un par un : on voit qui joue quoi, pas seulement le résultat. */
  async function replay(events, t0) {
    const b = clone(shown);
    const opp = oppColor();
    let announced = false;
    for (const ev of events) {
      const p = ev.payload || {};
      if (!['move', 'capture', 'promotion', 'surplace_claimed'].includes(p.type)) continue;
      const mover = p.type === 'surplace_claimed' ? p.claimed_by : colorOf(p.piece_id);
      const mine = mover === game.your_color;
      if (!mine && isBot(opp) && !announced && p.type !== 'promotion') {
        announced = true;
        override = nameOf(opp) + ' réfléchit…';
        $('#status').textContent = override;
        await G.sleep(Math.max(500, 1100 - (performance.now() - t0)));
      }
      applyEvent(b, p);
      note(p);
      board.show(b, {last});
      renderMoves();
      await G.sleep(p.type === 'promotion' ? 250 : (mine ? 320 : 800));
    }
    override = '';
  }

  async function loadLegal() {
    legal = [];
    if (myTurn()) {
      const r = await G.api(`/games/${ID}/legal-actions`);
      if (r.ok) legal = r.data.actions;
    }
  }

  async function applyState(s, t0) {
    const prev = game;
    if (prev && s.game_id === prev.game_id && s.version > prev.version) {
      animating = true;
      render();
      const r = await G.api(`/games/${ID}/events?after_version=${prev.version}`);
      if (r.ok) await replay(r.data.events, t0);
      animating = false;
    }
    game = s;
    shown = clone(s.board);
    clockAt = performance.now();
    expiring = false;
    selected = null;
    await loadLegal();
    if (game.active_piece_id && myTurn()) selected = findPos(shown, game.active_piece_id);
    render();
  }

  async function reload() {
    const r = await G.api('/games/' + ID);
    if (r.ok) await applyState(r.data, performance.now());
  }

  async function act(path, extra) {
    busy = true;
    selected = null;
    render();
    const t0 = performance.now();
    const r = await G.api(`/games/${ID}${path}`, {method: 'POST', body: {action_id: G.uuid(), version: game.version, ...extra}});
    if (r.data && r.data.state) await applyState(r.data.state, t0); else await reload();
    busy = false;
    render();
    if (!r.ok) G.toast(r.status === 409 ? 'La partie a changé : plateau actualisé.' : G.errText(r));
  }

  async function onCell(r, c) {
    if (busy || animating || !game || !myTurn()) return;
    const p = shown[r][c];
    if (p && legal.some(a => a.type === 'claim' && a.piece_id === p.id)) return act('/surplace', {piece_id: p.id});
    if (selected) {
      const m = legal.find(a => a.type === 'move' && a.from.row === selected.row && a.from.col === selected.col && a.to.row === r && a.to.col === c);
      if (m) return act('/moves', {from: m.from, to: m.to});
    }
    if (p && p.color === game.your_color && legal.some(a => a.type === 'move' && a.from.row === r && a.from.col === c)) selected = {row: r, col: c};
    else selected = null;
    render();
  }

  function bar(id, color) {
    const n = shown.flat().filter(p => p && p.color === color).length;
    const el = $('#' + id);
    el.classList.toggle('turn', game.status !== 'finished' && game.current_player === color);
    const pl = game.players[color] || {}; el.innerHTML = `<div class="who">${G.avatar(pl, 42)}<div><strong style="display:inline-flex;align-items:center;gap:6px"><span class="dot ${color}" style="width:12px;height:12px"></span>${G.esc(nameOf(color))}</strong><small>${color === 'black' ? 'Noirs' : 'Blancs'} · ${n} pion${n > 1 ? 's' : ''}</small></div></div><span class="clk" id="clk-${color}"></span>`;
  }

  function renderMoves() {
    const ol = $('#moves');
    ol.innerHTML = moves.map(m => `<li class="${m.color}">${G.esc(m.text)}</li>`).join('');
    ol.scrollTop = ol.scrollHeight;
  }

  function statusText() {
    if (busy) return 'Envoi du coup…';
    if (myTurn() && legal.some(a => a.type === 'claim')) return 'Surplace : touchez un pion adverse qui clignote pour le retirer, ou jouez normalement.';
    if (myTurn() && game.active_piece_id) return 'Poursuivez la prise avec le même pion, ou arrêtez-vous (l’adversaire pourra réclamer le surplace).';
    if (myTurn()) return 'À vous de jouer.';
    return 'Tour de ' + nameOf(oppColor()) + '…';
  }

  function render() {
    if (!game) return;
    const me = game.your_color, fin = game.status === 'finished';
    const targets = !animating && selected
      ? legal.filter(a => a.type === 'move' && a.from.row === selected.row && a.from.col === selected.col).map(a => ({row: a.to.row, col: a.to.col, capture: a.capture}))
      : [];
    const claims = animating ? [] : legal.filter(a => a.type === 'claim').map(a => a.piece_id);
    board.show(shown, {selected: animating ? null : selected, targets, last, claims, active: game.active_piece_id});
    bar('topBar', oppColor());
    bar('botBar', me);
    renderMoves();

    $('#status').textContent = fin ? '' : (override || statusText());
    $('#endChain').hidden = fin || animating || !legal.some(a => a.type === 'end_chain');
    $('#resign').hidden = fin;
    $('#result').hidden = !fin;

    if (fin && game.result) {
      const w = game.result.winner;
      $('#result').innerHTML = `<h2>${w === null ? 'Match nul' : (w === me ? 'Victoire !' : 'Défaite')}</h2><p>${REASONS[game.result.reason] || game.result.reason}</p><div class="row">${game.ai_difficulty ? '<button class="btn" id="again" type="button">Rejouer</button>' : ''}${game.tournament ? '<a class="btn" href="/tournoi/' + game.tournament.id + '">Retour au tournoi</a>' : ''}<a class="btn alt" href="/replay/${ID}">Revoir la partie</a><a class="btn alt" href="/jouer">Nouvelle partie</a></div>`;
      const again = $('#again');
      if (again) again.onclick = rematch;
    }
    tick();
    document.dispatchEvent(new CustomEvent("galsen:state", {detail: game}));
    document.dispatchEvent(new CustomEvent("galsen:state", {detail: game}));
  }

  async function rematch() {
    const r = await G.api('/ai/games', {method: 'POST', body: {difficulty: game.ai_difficulty, time_control: game.time_control, color: 'random'}});
    if (r.ok) location.href = '/jeu/' + r.data.game_id; else G.toast(G.errText(r));
  }

  /* Chronomètres : valeur serveur + décompte local, resynchronisé à chaque réponse. */
  const fmt = ms => {
    if (ms == null) return '∞';
    const s = Math.ceil(ms / 1000);
    return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
  };
  function clockMs(color) {
    const k = game.clock[color + '_ms'];
    if (k == null) return null;
    return game.clock.active === color && game.status !== 'finished' ? Math.max(0, k - (performance.now() - clockAt)) : k;
  }
  function tick() {
    if (!game) return;
    for (const color of ['black', 'white']) {
      const el = $('#clk-' + color), ms = clockMs(color);
      if (el) el.textContent = fmt(ms);
      if (ms === 0 && game.clock.active === color && game.status !== 'finished' && !expiring) { expiring = true; reload(); }
    }
  }
  setInterval(tick, 250);

  /* Contre un humain : on regarde si l'adversaire a joué (le temps réel Reverb viendra ensuite). */
  setInterval(async () => {
    if (!game || game.status === 'finished' || busy || animating || myTurn() || isBot(oppColor()) || window.GALSEN_WS_OK) return;
    const r = await G.api('/games/' + ID);
    if (r.ok && r.data.version !== game.version && !busy && !animating) await applyState(r.data, performance.now());
  }, 3000);

  /* Temps réel : un événement du serveur déclenche une resynchronisation (différée si une animation est en cours). */
  let pending = false;
  document.addEventListener('galsen:sync', async e => {
    const v = e.detail && e.detail.version;
    if (v !== undefined && v !== null && game && v <= game.version) return;
    if (busy || animating) { pending = true; return; }
    await reload();
  });
  setInterval(async () => {
    if (pending && !busy && !animating) { pending = false; await reload(); }
  }, 300);

  $('#endChain').onclick = () => act('/end-chain', {});
  $('#resign').onclick = () => { if (confirm('Abandonner la partie ?')) act('/resign', {}); };

  /* Démarrage */
  if (!(await G.requireAuth())) return;
  const r = await G.api('/games/' + ID);
  if (!r.ok) { $('#status').textContent = r.status === 403 ? 'Cette partie ne vous appartient pas.' : G.errText(r); return; }
  game = r.data;
  board.setFlip(game.your_color === 'black');
  const h = await G.api(`/games/${ID}/history`);
  if (h.ok) h.data.events.forEach(ev => note(ev.payload || {}));
  shown = clone(game.board);
  clockAt = performance.now();
  await loadLegal();
  if (game.active_piece_id && myTurn()) selected = findPos(shown, game.active_piece_id);
  render();
})();
