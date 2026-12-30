(() => {
  const $ = G.$;
  const boardUi = new G.Board($('#board'), onCell);
  boardUi.setFlip(true); // Joueur 1 (noirs) en bas, comme sa barre
  const DIRS = [[-1, 0], [1, 0], [0, -1], [0, 1]];
  const LAYOUT = ['BBBBB', 'BBBBB', 'BB.WW', 'WWWWW', 'WWWWW'];

  let seen = new Map();
  let hist = [];
  let state = null, selected = null, last = [], moves = [], tcSec = 0, clock = {black: 0, white: 0}, lastTick = 0;

  function initBoard() {
    let bc = 0, wc = 0;
    return LAYOUT.map(row => row.split('').map(ch => {
      if (ch === '.') return null;
      if (ch === 'B') return {id: 'B' + (++bc), color: 'black', type: 'normal'};
      return {id: 'W' + (++wc), color: 'white', type: 'normal'};
    }));
  }

  function start(sec = tcSec) {
    tcSec = sec;
    state = {board: initBoard(), turn: 'black', activeId: null, claims: [], winner: null, reason: ''};
    selected = null; last = []; moves = []; seen = new Map(); hist = [];
    clock = {black: sec * 1000, white: sec * 1000};
    lastTick = performance.now();
    render();
  }

  const inB = (r, c) => r >= 0 && r < 5 && c >= 0 && c < 5;

  function capturesFor(b, r, c, rev) {
    const p = b[r][c], res = [];
    if (!p) return res;
    for (const [dr, dc] of DIRS) {
      if (rev && dr === rev[0] && dc === rev[1]) continue;
      if (p.type !== 'king' && dr === (p.color === 'black' ? -1 : 1) && dc === 0) continue;
      if (p.type === 'king') {
        let nr = r + dr, nc = c + dc, enemy = null;
        while (inB(nr, nc)) {
          const cur = b[nr][nc];
          if (cur) {
            if (cur.color === p.color || enemy) break;
            enemy = {row: nr, col: nc};
          } else if (enemy) {
            res.push({from: {row: r, col: c}, to: {row: nr, col: nc}, cap: enemy, capture: true});
          }
          nr += dr; nc += dc;
        }
      } else {
        const mr = r + dr, mc = c + dc, tr = r + 2 * dr, tc = c + 2 * dc;
        if (inB(tr, tc) && b[mr][mc] && b[mr][mc].color !== p.color && !b[tr][tc]) {
          res.push({from: {row: r, col: c}, to: {row: tr, col: tc}, cap: {row: mr, col: mc}, capture: true});
        }
      }
    }
    return res;
  }

  function movesFor(b, r, c) {
    const p = b[r][c], res = [];
    if (!p) return res;
    const dirs = p.type === 'king' ? DIRS : (p.color === 'black' ? [[1, 0], [0, -1], [0, 1]] : [[-1, 0], [0, -1], [0, 1]]);
    for (const [dr, dc] of dirs) {
      let nr = r + dr, nc = c + dc;
      while (inB(nr, nc) && !b[nr][nc]) {
        res.push({from: {row: r, col: c}, to: {row: nr, col: nc}, capture: false});
        if (p.type !== 'king') break;
        nr += dr; nc += dc;
      }
    }
    return res;
  }

  const revDir = () => (state && state.lastDir ? [-state.lastDir[0], -state.lastDir[1]] : null);

  function piecesWithCapture(color) {
    const ids = [];
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) {
      const p = state.board[r][c];
      if (p && p.color === color && capturesFor(state.board, r, c).length) ids.push(p.id);
    }
    return ids;
  }

  function legalMoves() {
    if (state.winner) return [];
    const caps = [], sims = [];
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) {
      const p = state.board[r][c];
      if (!p || p.color !== state.turn) continue;
      if (state.activeId && p.id !== state.activeId) continue;
      caps.push(...capturesFor(state.board, r, c, state.activeId ? revDir() : null));
      if (!state.activeId) sims.push(...movesFor(state.board, r, c));
    }
    return state.activeId ? caps : [...caps, ...sims];
  }

  function checkEnd() {
    const bN = state.board.flat().filter(p => p && p.color === 'black').length;
    const wN = state.board.flat().filter(p => p && p.color === 'white').length;
    if (bN === 0) { state.winner = 'white'; state.reason = 'plus aucun pion noir'; }
    else if (wN === 0) { state.winner = 'black'; state.reason = 'plus aucun pion blanc'; }
    else if (bN === 1 && wN === 1 && !piecesWithCapture(state.turn).length) { state.winner = 'draw'; state.reason = 'un pion chacun'; }
    else if (!legalMoves().length) { state.winner = state.turn === 'black' ? 'white' : 'black'; state.reason = 'aucun coup légal'; }
    if (!state.winner) {
      const key = state.turn + '|' + state.claims.join(',') + '|' + (state.activeId || '') + '|' + state.board.map(row => row.map(p => p ? p.color[0] + p.type[0] : '.').join('')).join('/');
      const n = (seen.get(key) || 0) + 1;
      seen.set(key, n);
      if (n >= 3) { state.winner = 'draw'; state.reason = 'répétition de position (3 fois)'; }
    }
  }

  function lastPieceKing() {
    for (const col of ['black', 'white']) {
      const mine = state.board.flat().filter(p => p && p.color === col);
      if (mine.length === 1) mine[0].type = 'king';
    }
  }

  function switchTurn(nextClaims = []) {
    state.activeId = null;
    lastPieceKing();
    state.claims = nextClaims;
    state.turn = state.turn === 'black' ? 'white' : 'black';
    selected = null;
    lastTick = performance.now();
    checkEnd();
    render();
  }

  const SK = 'galsen_local_save', NK = 'galsen_local_names';
  const pname = c => { const el = $(c === 'black' ? '#nameB' : '#nameW'); return (el && el.value.trim()) || (c === 'black' ? 'Joueur 1' : 'Joueur 2'); };
  const posOf = id => { for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) if (state.board[r][c] && state.board[r][c].id === id) return {row: r, col: c}; return null; };
  function snap() {
    const data = JSON.parse(JSON.stringify({state, moves, last, tcSec, clock, seen: [...seen]}));
    return {key: JSON.stringify(state) + moves.length, data};
  }
  function pushIf(b4) {
    if (snap().key !== b4.key) hist = [...hist, b4.data].slice(-40);
  }
  function restore(d) {
    state = d.state; moves = d.moves; last = d.last || []; tcSec = d.tcSec; clock = d.clock; seen = new Map(d.seen || []);
    selected = state.activeId ? posOf(state.activeId) : null;
    lastTick = performance.now();
    document.querySelectorAll('[data-ltc]').forEach(x => x.classList.toggle('is-active', +x.dataset.ltc === tcSec));
  }
  function persist() {
    const u = $('#undoBtn'); if (u) u.disabled = !hist.length;
    try {
      if (!state || state.winner) localStorage.removeItem(SK);
      else localStorage.setItem(SK, JSON.stringify({state, moves, last, tcSec, clock, seen: [...seen], hist}));
    } catch {}
  }
  function onCell(r, c) {
    const b4 = snap();
    onCellRaw(r, c);
    pushIf(b4);
  }

  function onCellRaw(r, c) {
    if (state.winner) return;
    const clicked = state.board[r][c];

    // 1. Réclamation de Surplace (clic sur un pion adverse qui clignote)
    if (clicked && state.claims.includes(clicked.id)) {
      state.board[r][c] = null;
      state.claims = [];
      lastPieceKing();
      last = [{row: r, col: c}];
      moves.push({color: state.turn, text: 'surplace ' + G.sq(r, c)});
      checkEnd();
      render();
      return;
    }

    const legal = legalMoves();
    if (selected) {
      const m = legal.find(a => a.from.row === selected.row && a.from.col === selected.col && a.to.row === r && a.to.col === c);
      if (m) {
        const hadCapsBefore = !state.activeId ? piecesWithCapture(state.turn) : [];
        const piece = state.board[m.from.row][m.from.col];
        state.board[m.from.row][m.from.col] = null;
        state.board[m.to.row][m.to.col] = piece;
        if (m.capture) state.board[m.cap.row][m.cap.col] = null;
        state.claims = []; // jouer normalement ferme la fenêtre de surplace
        last = [m.from, m.to];

        let note = G.sq(m.from.row, m.from.col) + (m.capture ? '×' : '–') + G.sq(m.to.row, m.to.col);
        if (piece.type === 'normal' && ((piece.color === 'black' && m.to.row === 4) || (piece.color === 'white' && m.to.row === 0))) {
          piece.type = 'king';
          note += '♛';
        }
        moves.push({color: piece.color, text: note});

        if (m.capture) state.lastDir = [Math.sign(m.to.row - m.from.row), Math.sign(m.to.col - m.from.col)];
        if (m.capture && capturesFor(state.board, m.to.row, m.to.col, revDir()).length) {
          state.activeId = piece.id;
          selected = {row: m.to.row, col: m.to.col};
          render();
          return;
        }

        // Si le joueur avait une prise possible mais a fait un coup simple -> Surplace ouvert pour l'adversaire
        const nextClaims = (!m.capture && hadCapsBefore.length) ? hadCapsBefore : [];
        switchTurn(nextClaims);
        return;
      }
    }

    if (!state.activeId && clicked && clicked.color === state.turn && legal.some(a => a.from.row === r && a.from.col === c)) {
      selected = {row: r, col: c};
    } else if (!state.activeId) {
      selected = null;
    }
    render();
  }

  const fmtClk = ms => {
    if (!tcSec) return '∞';
    const s = Math.ceil(Math.max(0, ms) / 1000);
    return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
  };

  function bar(id, color, label) {
    const n = state.board.flat().filter(p => p && p.color === color).length;
    const el = $('#' + id);
    el.classList.toggle('turn', !state.winner && state.turn === color);
    el.innerHTML = `<div class="who"><span class="dot ${color}"></span><div><strong>${label}</strong><small>${color === 'black' ? 'Noirs' : 'Blancs'} · ${n} pion${n > 1 ? 's' : ''}</small></div></div><span class="clk" id="lclk-${color}">${fmtClk(clock[color])}</span>`;
  }

  function render() {
    persist();
    const legal = legalMoves();
    const targets = selected
      ? legal.filter(a => a.from.row === selected.row && a.from.col === selected.col).map(a => ({row: a.to.row, col: a.to.col, capture: a.capture}))
      : [];
    boardUi.show(state.board, {selected, targets, last, claims: state.claims, active: state.activeId});
    bar('topBar', 'white', G.esc(pname('white')));
    bar('botBar', 'black', G.esc(pname('black')));
    $('#endChain').hidden = !state.activeId || !!state.winner;
    $('#drawBtn').hidden = !!state.winner;

    let msg;
    if (state.winner) {
      msg = state.winner === 'draw' ? 'Match nul (' + state.reason + ')' : `Victoire des ${state.winner === 'black' ? 'Noirs' : 'Blancs'} (${state.reason}) !`;
    } else if (state.claims.length) {
      msg = 'Surplace ! Touchez un pion qui clignote pour le retirer, ou jouez normalement.';
    } else if (state.activeId) {
      msg = 'Prise en chaîne : continuez avec ce pion ou arrêtez-vous (surplace possible).';
    } else {
      msg = `Tour des ${state.turn === 'black' ? pname('black') : pname('white')}.`;
    }
    $('#status').textContent = msg;

    const ol = $('#moves');
    ol.innerHTML = moves.map(m => `<li class="${m.color}">${G.esc(m.text)}</li>`).join('');
    ol.scrollTop = ol.scrollHeight;
  }

  setInterval(() => {
    if (!state || state.winner || !tcSec) return;
    const now = performance.now(), dt = now - lastTick;
    lastTick = now;
    clock[state.turn] = Math.max(0, clock[state.turn] - dt);
    const el = $('#lclk-' + state.turn);
    if (el) el.textContent = fmtClk(clock[state.turn]);
    if (clock[state.turn] === 0) {
      state.winner = state.turn === 'black' ? 'white' : 'black';
      state.reason = 'temps écoulé';
      render();
    }
  }, 250);

  // S'arrêter en pleine chaîne ouvre le Surplace sur ce pion pour l'adversaire
  $('#endChain').onclick = () => { const b4 = snap(); const pos = (() => { for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) if (state.board[r][c] && state.board[r][c].id === state.activeId) return {r, c}; })(); const more = pos && capturesFor(state.board, pos.r, pos.c, revDir()).length; switchTurn(more ? [state.activeId] : []); pushIf(b4); };
  $('#restartBtn').onclick = () => start(tcSec);
  $('#drawBtn').onclick = () => {
    if (!state || state.winner) return;
    const other = pname(state.turn === 'black' ? 'white' : 'black');
    if (!confirm(pname(state.turn) + ' propose le nul. ' + other + ', acceptez-vous ?')) return;
    const b4 = snap();
    state.winner = 'draw'; state.reason = 'nul par accord';
    pushIf(b4);
    render();
  };
  document.querySelectorAll('[data-ltc]').forEach(b => {
    b.onclick = () => {
      document.querySelectorAll('[data-ltc]').forEach(x => x.classList.toggle('is-active', x === b));
      start(+b.dataset.ltc);
    };
  });

  try {
    const nm = JSON.parse(localStorage.getItem(NK) || '{}');
    if ($('#nameB') && nm.b) $('#nameB').value = nm.b;
    if ($('#nameW') && nm.w) $('#nameW').value = nm.w;
  } catch {}
  ['#nameB', '#nameW'].forEach(id => { const el = $(id); if (el) el.oninput = () => {
    try { localStorage.setItem(NK, JSON.stringify({b: $('#nameB').value.trim(), w: $('#nameW').value.trim()})); } catch {}
    if (state) render();
  }; });
  if ($('#undoBtn')) $('#undoBtn').onclick = () => {
    if (!hist.length) return G.toast('Rien à annuler.');
    restore(hist[hist.length - 1]);
    hist = hist.slice(0, -1);
    render();
  };
  let saved = null;
  try { saved = JSON.parse(localStorage.getItem(SK) || 'null'); } catch {}
  if (saved && saved.state && !saved.state.winner) {
    restore(saved);
    hist = saved.hist || [];
    render();
    G.toast('Partie reprise. « Nouvelle partie » pour recommencer.');
  } else start(0);
})();