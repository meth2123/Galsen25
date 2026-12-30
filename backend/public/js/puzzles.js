(async () => {
  const O = window.Offline, $ = G.$;
  if (!O || !$('#pz')) return;
  const me = await G.requireAuth();
  if (!me) return;
  if (me.is_guest) { $('#pzLocked').hidden = false; return; }
  const home = $('#pzHome');
  home.hidden = false;

  let cur = null, st = null, sel = null, last = [], moves = [], locked = false, list = [], playerTurns = 0, runId = 0;
  const board = new G.Board($('#pzBoard'), onCell);
  const clone = o => JSON.parse(JSON.stringify(o));
  const sleep = ms => new Promise(r => setTimeout(r, ms));

  // Tous les coups légaux (prises et déplacements) sont ouverts sans aucun indice
  const legalMoves = () => O.legal(st).filter(a => a.type === 'move');

  const find = id => {
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) if (st.board[r][c] && st.board[r][c].id === id) return {row: r, col: c};
    return null;
  };

  function evalBoard(s, color) {
    let mine = 0, opp = 0;
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) {
      const p = s.board[r][c];
      if (!p) continue;
      let v = p.type === 'king'
        ? 260 + (r >= 1 && r <= 3 && c >= 1 && c <= 3 ? 15 : 0)
        : 100 + (p.color === 'black' ? r : (4 - r)) * 12 + (c >= 1 && c <= 3 ? 6 : 0);
      if (p.color === color) mine += v; else opp += v;
    }
    if (opp === 0) return 5000;
    if (mine === 0) return -5000;
    return mine - opp;
  }

  function enumerateTurns(s) {
    const all = O.legal(s).filter(a => a.type === 'move');
    const caps = all.filter(a => a.capture);
    const out = [];

    function expandCap(st0, steps) {
      const res = O.play(st0, steps[steps.length - 1].from, steps[steps.length - 1].to);
      if (res.error) return;
      const st1 = res.state;
      if (st1.active_piece_id && st1.status !== 'finished') {
        const nextCaps = O.legal(st1).filter(a => a.type === 'move' && a.capture);
        for (const nc of nextCaps) expandCap(st1, [...steps, {from: nc.from, to: nc.to}]);
      } else {
        out.push({state: st1, steps, caps: steps.length});
      }
    }

    if (caps.length) {
      for (const c of caps) expandCap(s, [{from: c.from, to: c.to}]);
      out.sort((a, b) => b.caps - a.caps);
      return out;
    }

    for (const m of all) {
      const res = O.play(s, m.from, m.to);
      if (!res.error) out.push({state: res.state, steps: [{from: m.from, to: m.to}], caps: 0});
    }
    return out;
  }

  function alphaBeta(s, depth, alpha, beta, maxing, myColor) {
    if (s.status === 'finished') {
      if (!s.result || s.result.winner === null) return 0;
      return s.result.winner === myColor ? 5000 + depth * 100 : -5000 - depth * 100;
    }
    if (depth <= 0) return evalBoard(s, myColor);
    const turns = enumerateTurns(s);
    if (!turns.length) return maxing ? -4000 : 4000;

    if (maxing) {
      let v = -100000;
      for (const t of turns) {
        v = Math.max(v, alphaBeta(t.state, depth - 1, alpha, beta, false, myColor));
        alpha = Math.max(alpha, v);
        if (beta <= alpha) break;
      }
      return v;
    }
    let v = 100000;
    for (const t of turns) {
      v = Math.min(v, alphaBeta(t.state, depth - 1, alpha, beta, true, myColor));
      beta = Math.min(beta, v);
      if (beta <= alpha) break;
    }
    return v;
  }

  function bestOpponentReply(sAfterPlayer, myColor) {
    const oppTurns = enumerateTurns(sAfterPlayer);
    if (!oppTurns.length) return {reply: null, score: 4000};
    let bestReply = oppTurns[0], worstForMe = 100000;
    for (const ot of oppTurns) {
      const sc = alphaBeta(ot.state, 2, -100000, 100000, true, myColor);
      if (sc < worstForMe) { worstForMe = sc; bestReply = ot; }
    }
    return {reply: bestReply, score: worstForMe};
  }

  function render() {
    if (!st) return;
    const L = legalMoves();
    const targets = sel ? L.filter(a => a.from.row === sel.row && a.from.col === sel.col).map(a => ({row: a.to.row, col: a.to.col, capture: a.capture})) : [];
    board.show(st.board, {selected: sel, targets, last, active: st.active_piece_id});
  }

  async function animateComputerReply(steps, myRun) {
    $('#pzStatus').textContent = 'L’ordi réfléchit…';
    await sleep(650);
    if (myRun !== runId) return false;

    for (let i = 0; i < steps.length; i++) {
      const step = steps[i];
      const r2 = O.play(st, step.from, step.to);
      if (!r2.error) {
        st = r2.state;
        moves.push({from: step.from, to: step.to});
        last = [step.from, step.to];
        render();
      }

      if (i < steps.length - 1) {
        await sleep(550);
        if (myRun !== runId) return false;
      }
    }

    await sleep(300);
    return myRun === runId;
  }

  function open(p) {
    runId++;
    home.hidden = true; $('#pz').hidden = false;
    cur = p; moves = []; sel = null; last = []; locked = false; playerTurns = 0;
    st = O.create();
    st.board = clone(p.board);
    st.current_player = p.color;
    board.setFlip(p.color === 'black');
    $('#pzTitle').textContent = p.title;
    $('#pzText').textContent = 'Vous jouez les ' + (p.color === 'black' ? 'noirs' : 'blancs') + '. Trouvez le meilleur coup.';
    $('#pzStatus').textContent = '';
    $('#pzEnd').hidden = true;
    render();
  }

  function onCell(r, c) {
    if (locked || !st || st.current_player !== cur.color) return;
    const p = st.board[r][c], L = legalMoves();
    if (sel) {
      const m = L.find(a => a.from.row === sel.row && a.from.col === sel.col && a.to.row === r && a.to.col === c);
      if (m) return play(m);
    }
    if (!st.active_piece_id && p && p.color === cur.color && L.some(a => a.from.row === r && a.from.col === c)) sel = {row: r, col: c};
    else if (!st.active_piece_id) sel = null;
    render();
  }

  async function play(m) {
    const res = O.play(st, m.from, m.to);
    if (res.error) { G.toast(res.error); return; }
    st = res.state;
    moves.push({from: m.from, to: m.to});
    last = [m.from, m.to];

    if (st.active_piece_id && st.status !== 'finished') {
      sel = find(st.active_piece_id);
      $('#pzEnd').hidden = false;
      $('#pzStatus').textContent = 'Continuez votre séquence…';
      render();
      return;
    }

    sel = null;
    $('#pzEnd').hidden = true;
    playerTurns++;
    render();

    if (st.status === 'surplace') {
      locked = true;
      $('#pzStatus').textContent = 'Prise obligatoire manquée (surplace). Touchez « Recommencer ».';
      return;
    }

    if (st.status === 'finished') {
      submit();
      return;
    }

    // Rafale directe en 1 tour
    if (cur.kind !== 'tactic') {
      submit();
      return;
    }

    // Scénario tactique : vérifie si l'avantage est déjà atteint ou fait riposter l'ordi
    const nowScore = evalBoard(st, cur.color);
    if (playerTurns >= 2 && cur.target_score && nowScore >= cur.target_score - 30) {
      submit();
      return;
    }

    if (playerTurns <= 2) {
      const {reply, score} = bestOpponentReply(st, cur.color);
      const isBlunder = cur.target_score && score < cur.target_score - 35;

      if (!reply) {
        if (isBlunder) {
          locked = true;
          $('#pzStatus').textContent = 'Ce coup ne conclut pas. Touchez « Recommencer ».';
          return;
        }
        submit();
        return;
      }

      locked = true;
      const myRun = runId;
      const ok = await animateComputerReply(reply.steps, myRun);
      if (!ok) return;

      if (isBlunder) {
        $('#pzStatus').textContent = 'L’adversaire riposte et s’échappe. Touchez « Recommencer ».';
        return;
      }

      locked = false;
      $('#pzStatus').textContent = 'À vous de conclure !';
      if (st.status === 'finished') submit();
      return;
    }

    submit();
  }

  async function submit() {
    if (!moves.length || locked) return;
    locked = true; sel = null; $('#pzEnd').hidden = true; render();
    const r = await G.api('/puzzles/' + cur.id + '/solve', {method: 'POST', body: {moves}});
    if (!r.ok) { G.toast(G.errText(r)); locked = false; return; }
    const d = r.data;
    $('#pzStatus').textContent = d.solved
      ? 'Bravo ! Scénario résolu.' + (d.streak ? ' Série : ' + d.streak + ' jour(s).' : '')
      : 'Solution incomplète. Touchez « Recommencer ».';
    refresh();
  }

  async function refresh() {
    const [d, l] = await Promise.all([G.api('/puzzles/daily'), G.api('/puzzles')]);
    if (d.ok) {
      $('#pzDaily').textContent = 'Défi du jour : ' + (d.data.solved_today ? 'réussi ✓' : 'à relever') + ' · Série : ' + d.data.streak + ' jour(s)';
      if (!d.data.puzzle) $('#pzTitle').textContent = 'Aucun puzzle pour le moment.';
    }
    if (l.ok) {
      list = l.data.puzzles;
      $('#pzLevel').textContent = l.data.level;
      $('#pzPoints').textContent = l.data.points;
      $('#pzStreak').textContent = d.ok ? d.data.streak : 0;
      $('#pzBar').style.width = (l.data.level_progress * 10) + '%';
      $('#pzBarText').textContent = l.data.level_progress + ' / 10 pour le niveau ' + (l.data.level + 1);
      const offs = [0, 54, 84, 54, 0, -54, -84, -54];
      $('#pzPath').innerHTML = list.length ? list.map((p, i) => {
        const cls = p.solved ? 'done' : (p.current ? 'cur' : 'lock');
        return `<div class="pz-row" style="justify-content:center"><button type="button" class="pz-node ${cls}" data-id="${p.id}" style="margin-left:${offs[i % 8] * 2}px" aria-label="Défi ${p.n}${p.solved ? ' réussi' : ''}"><span>${p.solved ? '✓' : p.n}</span></button></div>`;
      }).join('') : '<p class="hint" style="text-align:center">Aucun puzzle pour le moment.</p>';
      const c = $('#pzPath .cur');
      if (c && !window.__pzScrolled) { window.__pzScrolled = true; setTimeout(() => c.scrollIntoView({block: 'center'}), 50); }
    }
  }

  $('#pzPath').addEventListener('click', e => {
    const b = e.target.closest('button[data-id]');
    if (!b || b.classList.contains('lock')) return;
    const p = list.find(x => String(x.id) === b.dataset.id);
    if (p) { open(p); window.scrollTo(0, 0); }
  });
  $('#pzGo').onclick = () => { const p = list.find(x => x.current) || list.find(x => !x.solved) || list[0]; if (p) open(p); };
  $('#pzBack').onclick = () => { runId++; $('#pz').hidden = true; home.hidden = false; cur = null; refresh(); };
  $('#pzReset').onclick = () => { if (cur) open(cur); };
  $('#pzEnd').onclick = submit;
  await refresh();
})();
