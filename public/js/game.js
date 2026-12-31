(async () => {
  const ID = document.getElementById('app').dataset.id;
  const $ = G.$;
  const LOGO_URL = '/img/logo-vertical.webp';
  const REASONS = {
    elimination: 'par élimination',
    draw_one_each: 'un pion chacun',
    draw_agreement: 'nul par accord',
    draw_repetition: 'répétition de position',
    timeout: 'temps écoulé',
    resignation: 'par abandon',
    abandonment: 'déconnexion prolongée',
  };
  const TC_LABELS = {
    bullet: '1 min',
    blitz: '3 min',
    rapid: '10 min',
    classical: '15 min',
    unlimited: 'Illimité',
  };

  let game = null, shown = null, legal = [], selected = null, last = [], moves = [];
  let busy = false, animating = false, override = '', clockAt = 0, expiring = false;
  let resultShown = false, replayCache = null;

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

  function ensureResultStyles() {
    if (document.getElementById('galsen-result-modal-css')) return;
    const st = document.createElement('style');
    st.id = 'galsen-result-modal-css';
    st.textContent = `
      .res-overlay{position:fixed;inset:0;z-index:9400;background:rgba(5,18,14,.84);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto;animation:resFadeIn .25s ease}
      .res-overlay[hidden]{display:none!important}
      @keyframes resFadeIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
      .res-sheet{width:min(100%,410px);background:linear-gradient(180deg,#122d23 0%,#091b14 100%);border:1px solid #2b5744;border-radius:22px;padding:16px 16px 20px;box-shadow:0 22px 54px rgba(0,0,0,.68);color:#f4f7f5;display:flex;flex-direction:column;gap:14px}
      .res-top{display:flex;align-items:flex-start;justify-content:space-between;gap:8px}
      .res-icon-btn{width:36px;height:36px;border-radius:50%;border:1px solid #274b3b;background:#0f261d;color:#cde0d6;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;font-size:17px;flex:0 0 36px}
      .res-icon-btn:active{transform:scale(.95)}
      .res-brand{display:flex;flex-direction:column;align-items:center;gap:4px;flex:1;min-width:0;padding-top:2px}
      .res-brand img{height:64px;width:auto;object-fit:contain;display:block;filter:drop-shadow(0 6px 14px rgba(0,0,0,.4))}
      .res-head{text-align:center}
      .res-title{margin:0;font-size:25px;font-weight:900;line-height:1.15;letter-spacing:-.2px}
      .res-title.win{color:#e5b80b}
      .res-title.loss{color:#f4f7f5}
      .res-title.draw{color:#9fd3be}
      .res-sub{margin:4px 0 0;font-size:14px;font-weight:600;color:#b8ccc2}
      .res-ad-slot{width:100%;min-height:90px;border-radius:14px;overflow:hidden}
      .res-elo{display:flex;align-items:center;justify-content:center;gap:8px;padding:2px 0;font-size:21px;font-weight:900;color:#fff}
      .res-elo .elo-badge{width:26px;height:26px;border-radius:50%;background:#1e4736;border:1px solid #3c7a5f;display:inline-flex;align-items:center;justify-content:center;font-size:13px;color:#f2c14e}
      .res-elo .elo-delta{font-size:16px;font-weight:800}
      .res-elo .elo-delta.pos{color:#58d68d}
      .res-elo .elo-delta.neg{color:#ec7063}
      .res-note{margin:0;text-align:center;font-size:13px;line-height:1.4;color:#c2d6cc;background:#0d231a;border:1px solid #1f4133;border-radius:12px;padding:9px 12px}
      .res-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
      .res-stat{background:#0d231a;border:1px solid #214335;border-radius:13px;padding:10px 6px;text-align:center}
      .res-stat-val{display:block;font-size:18px;font-weight:900;color:#f2c14e}
      .res-stat-lbl{display:block;margin-top:3px;font-size:11.5px;font-weight:700;color:#b8ccc2}
      .res-actions{display:grid;grid-template-columns:1fr 1fr;gap:10px}
      .res-actions .btn{width:100%;justify-content:center;text-align:center;padding:13px 12px;font-size:15px;font-weight:800;border-radius:13px}
      .res-actions #modalRematchSlot{display:flex}
      .res-actions #modalRematchSlot .btn{width:100%}
      .res-actions #modalRematchSlot p{margin:0;font-size:12.5px;color:#b8ccc2;text-align:center;align-self:center;width:100%}
      .res-replay-btn{width:100%;justify-content:center;text-align:center;padding:12px 14px;font-size:14.5px;font-weight:800;border-radius:13px}
    `;
    document.head.appendChild(st);
  }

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
    if (!r.ok && game) shown = clone(game.board);
    busy = false;
    render();
    if (!r.ok) G.toast(r.status === 409 ? 'La partie a changé : plateau actualisé.' : G.errText(r));
  }

  /* Coup simple : le pion bouge tout de suite ; la réponse du serveur remplace toujours l'état local. */
  function optimistic(m) {
    if (m.capture || game.active_piece_id || legal.some(a => a.type === 'claim' || (a.type === 'move' && a.capture))) return;
    const pc = shown[m.from.row][m.from.col];
    if (!pc || pc.type === 'king') return;
    if (m.to.row === (game.your_color === 'black' ? 4 : 0)) return;
    const n = col => shown.flat().filter(x => x && x.color === col).length;
    if (n('black') <= 2 || n('white') <= 2) return;
    const b = clone(shown);
    b[m.to.row][m.to.col] = b[m.from.row][m.from.col];
    b[m.from.row][m.from.col] = null;
    shown = b;
    last = [m.from, m.to];
  }

  async function onCell(r, c) {
    if (busy || animating || !game || !myTurn()) return;
    const p = shown[r][c];
    if (p && legal.some(a => a.type === 'claim' && a.piece_id === p.id)) return act('/surplace', {piece_id: p.id});
    if (selected) {
      const m = legal.find(a => a.type === 'move' && a.from.row === selected.row && a.from.col === selected.col && a.to.row === r && a.to.col === c);
      if (m) { optimistic(m); return act('/moves', {from: m.from, to: m.to}); }
    }
    if (p && p.color === game.your_color && legal.some(a => a.type === 'move' && a.from.row === r && a.from.col === c)) selected = {row: r, col: c};
    else selected = null;
    render();
  }

  function bar(id, color) {
    const n = shown.flat().filter(p => p && p.color === color).length;
    const el = $('#' + id);
    el.classList.toggle('turn', game.status !== 'finished' && game.current_player === color);
    const pl = game.players[color] || {};
    el.innerHTML = `<div class="who">${G.avatar(pl, 42)}<div><strong style="display:inline-flex;align-items:center;gap:6px"><span class="dot ${color}" style="width:12px;height:12px"></span>${G.esc(nameOf(color))}</strong><small>${color === 'black' ? 'Noirs' : 'Blancs'} · ${n} pion${n > 1 ? 's' : ''}</small></div></div><span class="clk" id="clk-${color}"></span>`;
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

  function buildFactualSummary(w, me, s) {
    if (!s) return 'Partie terminée sur le damier 5×5.';
    if (w === me) {
      if (s.longest_chain >= 3) return `Rafale décisive de ${s.longest_chain} prises et ${s.captures} pièce(s) capturée(s).`;
      if (s.surplace_claimed > 0) return `${s.surplace_claimed} surplace(s) réclamé(s) et ${s.captures} prise(s) au total.`;
      if (s.promotions > 0) return `${s.promotions} dame(s) promue(s) et ${s.captures} capture(s) en ${s.moves} coup(s).`;
      return `Victoire en ${s.moves} coup(s) avec ${s.captures} capture(s).`;
    }
    if (w === null) {
      return `Match nul après ${s.moves} coup(s) et ${s.captures} prise(s).`;
    }
    if (s.surplace_suffered > 0) {
      return `${s.surplace_suffered} surplace(s) subi(s) sur cette partie (${s.moves} coup(s) joués).`;
    }
    return `${s.moves} coup(s) joués et ${s.captures} capture(s) réalisée(s).`;
  }

  async function openResultModal() {
    ensureResultStyles();
    const me = game.your_color;
    const w = game.result.winner;
    const title = w === null ? 'Match nul' : (w === me ? 'Vous avez gagné !' : 'Défaite');
    const titleCls = w === null ? 'draw' : (w === me ? 'win' : 'loss');
    const reason = REASONS[game.result.reason] || game.result.reason;
    const tcLabel = TC_LABELS[game.time_control] || game.time_control || '';
    const newBtnLabel = game.tournament ? 'Retour au tournoi' : (tcLabel ? `Nouvelle ${tcLabel}` : 'Nouvelle partie');
    const newBtnHref = game.tournament ? `/tournoi/${game.tournament.id}` : '/jouer';
    const isHuman = !game.tournament && !game.ai_difficulty && !Object.values(game.players).some(p => p.is_bot);
    const mePlayer = game.players[me] || {};

    let overlay = document.getElementById('resultOverlay');
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.id = 'resultOverlay';
      overlay.className = 'res-overlay';
      document.body.appendChild(overlay);
    }

    overlay.hidden = false;
    overlay.innerHTML = `
      <div class="res-sheet" role="dialog" aria-modal="true" aria-labelledby="resModalTitle">
        <div class="res-top">
          <button type="button" class="res-icon-btn" id="resShareBtn" aria-label="Partager la partie">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
          </button>
          <div class="res-brand">
            <img src="${G.esc(LOGO_URL)}" alt="GALSEN 25" onerror="this.onerror=null;this.src='/img/apple-touch-icon.png'">
          </div>
          <button type="button" class="res-icon-btn" id="resCloseBtn" aria-label="Fermer">✕</button>
        </div>

        <div class="res-head">
          <h2 id="resModalTitle" class="res-title ${titleCls}">${title}</h2>
          <p class="res-sub">${G.esc(reason)}</p>
        </div>

        <div id="resultAdSlot" class="res-ad-slot" hidden></div>

        <div id="resEloRow" class="res-elo" hidden></div>

        <p class="res-note" id="resCoachText">Chargement des statistiques de la partie…</p>

        <div class="res-stats" id="resStatsRow">
          <div class="res-stat"><span class="res-stat-val" id="rsCap">—</span><span class="res-stat-lbl">Prises</span></div>
          <div class="res-stat"><span class="res-stat-val" id="rsChain">—</span><span class="res-stat-lbl">Meilleure rafale</span></div>
          <div class="res-stat"><span class="res-stat-val" id="rsKing">—</span><span class="res-stat-lbl">Dames / Surplaces</span></div>
        </div>

        <div class="res-actions">
          ${game.ai_difficulty
            ? '<button type="button" class="btn" id="modalAgain">Rejouer</button>'
            : (isHuman ? '<div id="modalRematchSlot"></div>' : '<a class="btn" href="/jouer">Rejouer</a>')}
          <a class="btn alt" href="${newBtnHref}">${G.esc(newBtnLabel)}</a>
        </div>

        <a class="btn alt res-replay-btn" href="/replay/${ID}">Revoir la partie</a>
      </div>
    `;

    $('#resCloseBtn').onclick = () => { overlay.hidden = true; };
    overlay.onclick = e => { if (e.target === overlay) overlay.hidden = true; };

    const again = $('#modalAgain');
    if (again) again.onclick = rematch;

    $('#resShareBtn').onclick = async () => {
      const url = location.origin + '/replay/' + ID;
      if (navigator.share) {
        try { await navigator.share({title: 'Partie GALSEN 25', url}); return; } catch {}
      }
      try { await navigator.clipboard.writeText(url); G.toast('Lien de la partie copié.'); } catch { G.toast(url); }
    };

    if (!replayCache) {
      const rep = await G.api(`/games/${ID}/replay`);
      if (rep.ok) replayCache = rep.data;
    }

    if (replayCache) {
      const pData = (replayCache.players && replayCache.players[me]) || {};
      const sum = (replayCache.summary && replayCache.summary[me]) || null;
      const rc = pData.rating_change;
      const rating = pData.rating ?? mePlayer.rating;

      if (rc !== null && rc !== undefined) {
        const eloRow = $('#resEloRow');
        const sign = rc > 0 ? '+' : '';
        const cls = rc >= 0 ? 'pos' : 'neg';
        eloRow.hidden = false;
        eloRow.innerHTML = `<span class="elo-badge">★</span><span>${rating ?? ''}</span><span class="elo-delta ${cls}">${sign}${rc}</span>`;
      }

      if (sum) {
        $('#rsCap').textContent = sum.captures;
        $('#rsChain').textContent = sum.longest_chain;
        $('#rsKing').textContent = `${sum.promotions} / ${sum.surplace_claimed}`;
      }
      $('#resCoachText').textContent = buildFactualSummary(w, me, sum);
    } else {
      $('#resCoachText').textContent = buildFactualSummary(w, me, null);
    }

    document.dispatchEvent(new CustomEvent('galsen:result-modal', {detail: game}));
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
      $('#result').innerHTML = `<h2>${w === null ? 'Match nul' : (w === me ? 'Vous avez gagné !' : 'Défaite')}</h2><p>${REASONS[game.result.reason] || game.result.reason}</p><div class="row"><button class="btn" id="openResBtn" type="button">Voir le résultat</button><a class="btn alt" href="/replay/${ID}">Revoir la partie</a><a class="btn alt" href="/jouer">Nouvelle partie</a></div>`;
      $('#openResBtn').onclick = openResultModal;

      if (!resultShown) {
        resultShown = true;
        openResultModal();
        if (G.checkBadges) G.checkBadges();
      }
    }
    tick();
    document.dispatchEvent(new CustomEvent('galsen:state', {detail: game}));
  }

  async function rematch() {
    const r = await G.api('/ai/games', {method: 'POST', body: {difficulty: game.ai_difficulty, time_control: game.time_control, color: 'random'}});
    if (r.ok) location.href = '/jeu/' + r.data.game_id; else G.toast(G.errText(r));
  }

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

  setInterval(async () => {
    if (!game || game.status === 'finished' || busy || animating || myTurn() || isBot(oppColor()) || window.GALSEN_WS_OK) return;
    const r = await G.api('/games/' + ID);
    if (r.ok && r.data.version !== game.version && !busy && !animating) await applyState(r.data, performance.now());
  }, 3000);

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
