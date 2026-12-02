(async () => {
  const ID = document.getElementById('app').dataset.id;
  const $ = G.$;
  const REASONS = {elimination: 'plus aucun pion', draw_one_each: 'un pion chacun', draw_agreement: 'nul par accord', draw_repetition: 'répétition de position', timeout: 'temps écoulé', resignation: 'abandon', abandonment: 'déconnexion prolongée'};

  const board = new G.Board($('#board'));
  let flip = false, state = null, shown = null, version = 0, moves = [], last = [], busy = false, pending = false, clockAt = 0;

  const clone = b => b.map(r => r.map(p => (p ? {...p} : null)));
  const colorOf = id => (id[0] === 'B' ? 'black' : 'white');
  const nameOf = c => (state && state.players[c] ? state.players[c].name : c);
  const findPos = (b, id) => { for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) if (b[r][c] && b[r][c].id === id) return {row: r, col: c}; return null; };

  function note(p) {
    if (p.type === 'move') { moves.push({color: colorOf(p.piece_id), text: G.sq(p.from.row, p.from.col) + '–' + G.sq(p.to.row, p.to.col), piece: null}); last = [p.from, p.to]; }
    else if (p.type === 'capture') {
      const prev = moves[moves.length - 1];
      if (prev && prev.piece === p.piece_id) prev.text += '×' + G.sq(p.to.row, p.to.col);
      else moves.push({color: colorOf(p.piece_id), text: G.sq(p.from.row, p.from.col) + '×' + G.sq(p.to.row, p.to.col), piece: p.piece_id});
      last = [p.from, p.to];
    } else if (p.type === 'promotion' && moves.length) moves[moves.length - 1].text += '♛';
    else if (p.type === 'surplace_claimed') { moves.push({color: p.claimed_by, text: 'surplace ' + G.sq(p.position.row, p.position.col), piece: null}); last = [p.position]; }
  }

  function applyEvent(b, p) {
    if (p.type === 'move' || p.type === 'capture') {
      const piece = b[p.from.row][p.from.col];
      if (piece && piece.id === p.piece_id) { b[p.from.row][p.from.col] = null; b[p.to.row][p.to.col] = piece; }
      if (p.type === 'capture') { const cp = findPos(b, p.captured_piece_id); if (cp) b[cp.row][cp.col] = null; }
    } else if (p.type === 'promotion') { const pos = findPos(b, p.piece_id); if (pos) b[pos.row][pos.col].type = 'king'; }
    else if (p.type === 'surplace_claimed') { const pos = findPos(b, p.piece_id); if (pos) b[pos.row][pos.col] = null; }
  }

  async function replay(events) {
    const b = clone(shown);
    for (const ev of events) {
      const p = ev.payload || {};
      if (!['move', 'capture', 'promotion', 'surplace_claimed'].includes(p.type)) continue;
      applyEvent(b, p);
      note(p);
      board.show(b, {last});
      renderMoves();
      await G.sleep(p.type === 'promotion' ? 250 : 650);
    }
  }

  async function refresh(initial = false) {
    if (busy) { pending = true; return; }
    busy = true;
    const r = await G.api(`/spectate/${ID}?after=${version}`);
    if (!r.ok) {
      if (initial) $('#status').textContent = r.status === 404 ? 'Cette partie ne peut pas être suivie (partie privée ou introuvable).' : G.errText(r);
      busy = false;
      return;
    }
    const s = r.data.state;
    if (initial) { r.data.events.forEach(e => note(e.payload || {})); }
    else if (r.data.events.length) await replay(r.data.events);
    state = s; shown = clone(s.board); version = s.version; clockAt = performance.now();
    busy = false;
    render();
    if (pending) { pending = false; refresh(); }
  }

  const fmt = ms => { if (ms == null) return '∞'; const s = Math.ceil(ms / 1000); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
  function clockMs(c) {
    const k = state.clock[c + '_ms'];
    if (k == null) return null;
    return state.clock.active === c && state.status !== 'finished' ? Math.max(0, k - (performance.now() - clockAt)) : k;
  }
  function bar(id, color) {
    const n = shown.flat().filter(p => p && p.color === color).length;
    const el = $('#' + id);
    el.classList.toggle('turn', state.status !== 'finished' && state.current_player === color);
    el.innerHTML = `<div class="who"><span class="dot ${color}"></span><div><strong>${G.esc(nameOf(color))}</strong><small>${color === 'black' ? 'Noirs' : 'Blancs'} · ${n} pion${n > 1 ? 's' : ''}</small></div></div><span class="clk" id="clk-${color}"></span>`;
  }
  function renderMoves() {
    const ol = $('#moves');
    ol.innerHTML = moves.map(m => `<li class="${m.color}">${G.esc(m.text)}</li>`).join('');
    ol.scrollTop = ol.scrollHeight;
  }
  function render() {
    board.show(shown, {last});
    bar('topBar', flip ? 'white' : 'black');
    bar('botBar', flip ? 'black' : 'white');
    renderMoves();
    const fin = state.status === 'finished';
    const w = state.result && state.result.winner;
    $('#status').textContent = fin
      ? (w === null || w === undefined ? 'Match nul' : `Victoire des ${w === 'black' ? 'noirs' : 'blancs'} (${nameOf(w)})`) + ' — ' + (REASONS[state.result.reason] || state.result.reason)
      : 'Tour de ' + nameOf(state.current_player);
    $('#links').innerHTML = (state.tournament ? `<a class="btn alt sm" href="/tournoi/${state.tournament.id}">Retour au tournoi</a>` : '') + (fin ? `<a class="btn alt sm" href="/replay/${ID}">Revoir la partie</a>` : '');
    tick();
  }
  function tick() {
    if (!state) return;
    for (const c of ['black', 'white']) { const el = $('#clk-' + c); if (el) el.textContent = fmt(clockMs(c)); }
  }
  setInterval(tick, 250);

  $('#flip').onclick = () => { flip = !flip; board.setFlip(flip); shown && render(); };

  const me = await G.loadMe();
  if (me && !me.is_guest) {
    new G.Realtime('private-watch.' + ID, {
      onAlive: ok => { if (ok) refresh(); },
      onEvent: name => { if (['move.played', 'surplace.claimed', 'game.finished'].includes(name)) refresh(); },
    }).start();
  }

  await refresh(true);
  let n = 0;
  setInterval(() => { if (state && state.status !== 'finished' && (!window.GALSEN_WS_OK || ++n % 6 === 0)) refresh(); }, 3000);
})();
