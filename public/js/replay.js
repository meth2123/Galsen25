(async () => {
  const ID = document.getElementById('app').dataset.id;
  const $ = G.$;
  const REASONS = {elimination: 'plus aucun pion', draw_one_each: 'un pion chacun', draw_agreement: 'nul par accord', draw_repetition: 'répétition de position', timeout: 'temps écoulé', resignation: 'abandon', abandonment: 'déconnexion prolongée'};
  const MODES = {ranked: 'Classée', casual: 'Amicale'};

  const r = await G.api(`/games/${ID}/replay`);
  if (!r.ok) {
    $('#summary').textContent = r.status === 403 ? 'Cette partie est encore en cours : elle se revoit une fois terminée.' : G.errText(r);
    return;
  }

  const d = r.data, frames = d.frames, last = frames.length - 1;
  const me = await G.loadMe();
  let i = 0, flip = !!(me && d.players.black && d.players.black.id === me.id), timer = null, speed = 1000;

  const board = new G.Board($('#board'));
  board.setFlip(flip);
  $('#slider').max = last;

  const fmtDur = s => (s == null ? '—' : Math.floor(s / 60) + ' min ' + String(s % 60).padStart(2, '0') + ' s');
  const count = (b, color) => b.flat().filter(p => p && p.color === color).length;
  const topColor = () => (flip ? 'white' : 'black');

  function bar(el, color) {
    const p = d.players[color] || {name: color};
    const n = count(frames[i].board, color);
    const rc = p.rating_change;
    el.innerHTML = `<div class="who"><span class="dot ${color}"></span><div><strong><a href="${p.id && !p.is_bot ? '/joueur/' + p.id : '#'}" style="color:inherit;text-decoration:none">${G.esc(p.name)}</a></strong><small>${color === 'black' ? 'Noirs' : 'Blancs'} · ${n} pion${n > 1 ? 's' : ''}</small></div></div><span class="clk">${rc === null || rc === undefined ? '' : (rc > 0 ? '+' : '') + rc}</span>`;
  }

  function renderSummary() {
    const res = d.game.result, w = res.winner;
    const head = w === null ? 'Match nul' : `Victoire des ${w === 'black' ? 'noirs' : 'blancs'} (${G.esc(d.players[w].name)})`;
    const s = d.summary, b = d.players.black, wh = d.players.white;
    const row = (label, key) => `<tr><td>${label}</td><td>${s.black[key]}</td><td>${s.white[key]}</td></tr>`;
    $('#summary').innerHTML = `<h2>${head}</h2>
      <p>${REASONS[res.reason] || res.reason} · ${MODES[d.game.mode]} · ${d.game.time_control === 'unlimited' ? 'temps illimité' : d.game.time_control} · ${fmtDur(d.game.duration_seconds)}</p>
      <div class="tablewrap"><table class="table"><thead><tr><th></th><th>${G.esc(b.name)}</th><th>${G.esc(wh.name)}</th></tr></thead><tbody>
      ${row('Coups', 'moves')}${row('Prises', 'captures')}${row('Plus longue chaîne', 'longest_chain')}${row('Promotions', 'promotions')}${row('Surplaces réclamés', 'surplace_claimed')}${row('Surplaces subis', 'surplace_suffered')}
      </tbody></table></div>`;
  }

  function renderMoves() {
    $('#moves').innerHTML = frames.slice(1).map(f =>
      `<li class="${f.color}${f.note ? ' warn' : ''}${f.i === i ? ' cur' : ''}"><button type="button" data-i="${f.i}">${G.esc(f.text)}</button></li>`
    ).join('');
    keepCurVisible();
  }

  function renderChart() {
    const W = 300, H = 110, pad = 12;
    const bal = frames.map(f => f.material.black - f.material.white);
    const m = Math.max(3, ...bal.map(Math.abs));
    const x = k => pad + (last === 0 ? 0 : (k * (W - 2 * pad)) / last);
    const y = v => H / 2 - (v / m) * (H / 2 - 16);
    const pts = bal.map((v, k) => `${x(k).toFixed(1)},${y(v).toFixed(1)}`).join(' ');
    const dots = frames.filter(f => f.kind === 'surplace' || f.promoted)
      .map(f => `<circle class="ev" cx="${x(f.i).toFixed(1)}" cy="${y(bal[f.i]).toFixed(1)}" r="3.5"/>`).join('');
    $('#chart').innerHTML = `<svg class="chart" viewBox="0 0 ${W} ${H}" role="img" aria-label="Avantage matériel au fil de la partie">
      <text x="2" y="10">noirs +</text><text x="2" y="${H - 3}">blancs +</text>
      <line class="zero" x1="${pad}" x2="${W - pad}" y1="${H / 2}" y2="${H / 2}"/>
      <polyline class="line" points="${pts}"/>${dots}
      <line class="cur" id="curLine" x1="${x(i)}" x2="${x(i)}" y1="14" y2="${H - 14}"/></svg>`;
    $('.chart').onclick = e => {
      const rect = e.currentTarget.getBoundingClientRect();
      const px = ((e.clientX - rect.left) / rect.width) * W;
      stop(); go(Math.round(((px - pad) / (W - 2 * pad)) * last)); showBoard();
    };
  }

  function moveChartCursor() {
    const line = $('#curLine');
    if (!line) return;
    const W = 300, pad = 12, px = pad + (last === 0 ? 0 : (i * (W - 2 * pad)) / last);
    line.setAttribute('x1', px);
    line.setAttribute('x2', px);
  }

  /* --- Moteur d'évaluation tactique & positionnelle (5x5, Alpha-Beta) --- */
  const DIRS = [[-1, 0], [1, 0], [0, -1], [0, 1]];
  const inB = (r, c) => r >= 0 && r < 5 && c >= 0 && c < 5;
  const cloneB = b => b.map(row => row.map(p => (p ? {...p} : null)));

  function genMoves(b, color) {
    const caps = [], sims = [];
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) {
      const p = b[r][c];
      if (!p || p.color !== color) continue;
      for (const [dr, dc] of DIRS) {
        if (p.type === 'king') {
          let nr = r + dr, nc = c + dc, enemy = null;
          while (inB(nr, nc)) {
            const cur = b[nr][nc];
            if (cur) {
              if (cur.color === color || enemy) break;
              enemy = {r: nr, c: nc};
            } else if (enemy) {
              caps.push({fr: r, fc: c, tr: nr, tc: nc, cap: enemy});
            } else {
              sims.push({fr: r, fc: c, tr: nr, tc: nc, cap: null});
            }
            nr += dr; nc += dc;
          }
        } else {
          const mr = r + dr, mc = c + dc, tr = r + 2 * dr, tc = c + 2 * dc;
          if (!(dc === 0 && dr === (color === 'black' ? -1 : 1)) && inB(tr, tc) && b[mr][mc] && b[mr][mc].color !== color && !b[tr][tc]) {
            caps.push({fr: r, fc: c, tr, tc, cap: {r: mr, c: mc}});
          }
        }
      }
      if (p.type !== 'king') {
        const mDirs = color === 'black' ? [[1, 0], [0, -1], [0, 1]] : [[-1, 0], [0, -1], [0, 1]];
        for (const [dr, dc] of mDirs) {
          const nr = r + dr, nc = c + dc;
          if (inB(nr, nc) && !b[nr][nc]) sims.push({fr: r, fc: c, tr: nr, tc: nc, cap: null});
        }
      }
    }
    return caps.length ? caps : sims;
  }

  function applySim(b, m) {
    const nb = cloneB(b);
    const p = nb[m.fr][m.fc];
    nb[m.fr][m.fc] = null;
    nb[m.tr][m.tc] = p;
    if (m.cap) nb[m.cap.r][m.cap.c] = null;
    if (p.type === 'normal' && ((p.color === 'black' && m.tr === 4) || (p.color === 'white' && m.tr === 0))) {
      p.type = 'king';
    }
    for (const col of ['black', 'white']) { const mine = nb.flat().filter(x => x && x.color === col); if (mine.length === 1) mine[0].type = 'king'; }
    return nb;
  }

  function evalStatic(b) {
    let s = 0, bN = 0, wN = 0;
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) {
      const p = b[r][c];
      if (!p) continue;
      const isB = p.color === 'black';
      if (isB) bN++; else wN++;
      let val = p.type === 'king' ? 3.2 : 1.0;
      // Contrôle du centre
      if (r >= 1 && r <= 3 && c >= 1 && c <= 3) val += 0.18;
      if (r === 2 && c === 2) val += 0.15;
      // Avancée vers la promotion
      if (p.type === 'normal') val += (isB ? r : (4 - r)) * 0.08;
      s += isB ? val : -val;
    }
    if (bN === 0) return -99;
    if (wN === 0) return 99;
    if (bN === 1 && wN === 1) return 0;
    return s;
  }

  function alphabeta(b, depth, alpha, beta, maximizing) {
    if (depth === 0) return evalStatic(b);
    const color = maximizing ? 'black' : 'white';
    const ms = genMoves(b, color);
    if (!ms.length) return maximizing ? -90 : 90;
    if (maximizing) {
      let v = -Infinity;
      for (const m of ms) {
        v = Math.max(v, alphabeta(applySim(b, m), depth - 1, alpha, beta, false));
        alpha = Math.max(alpha, v);
        if (beta <= alpha) break;
      }
      return v;
    } else {
      let v = Infinity;
      for (const m of ms) {
        v = Math.min(v, alphabeta(applySim(b, m), depth - 1, alpha, beta, true));
        beta = Math.min(beta, v);
        if (beta <= alpha) break;
      }
      return v;
    }
  }

  const evalCache = new Map();
  function scoreFrame(idx) {
    if (evalCache.has(idx)) return evalCache.get(idx);
    const f = frames[idx];
    const nextColor = idx < last ? frames[idx + 1].color : (f.color === 'black' ? 'white' : 'black');
    const sc = alphabeta(f.board, 2, -100, 100, nextColor === 'black');
    evalCache.set(idx, sc);
    return sc;
  }

  function updateEval(f) {
    const sc = scoreFrame(i);
    const clamped = Math.max(-8, Math.min(8, sc));
    const pct = Math.max(6, Math.min(94, 50 + 44 * Math.tanh(clamped / 3)));
    const evOver = Math.abs(sc) > 50, evEnd = i === last, evMat = f.material || {}; const fmtSc = evOver ? (evEnd ? (sc > 0 ? '1-0' : '0-1') : (sc > 0 ? 'M+' : 'M-')) : (evEnd && evMat.black === 1 && evMat.white === 1 ? 'Nul' : (sc >= 0 ? '+' : '') + sc.toFixed(1));

    const fill = $('#evalFill'), barEl = $('#evalBar'), valEl = $('#evalVal');
    if (fill && barEl && valEl) {
      barEl.classList.toggle('is-flipped', flip);
      fill.style.height = pct + '%';
      valEl.textContent = fmtSc;
    }

    const box = $('#coachBox');
    if (!box) return;
    box.hidden = false;

    let badge = 'Théorique', cls = 'book', text = 'Position initiale équilibrée. Les noirs ouvrent la partie.';
    if (i > 0) {
      const prevSc = scoreFrame(i - 1);
      const loss = f.color === 'black' ? (prevSc - sc) : (sc - prevSc);

      if (i <= 2 && loss < 0.6) {
        badge = 'Théorique'; cls = 'book';
        text = 'Ouverture solide qui prépare le contrôle du centre.';
      } else if (f.kind === 'surplace') {
        badge = 'Surplace'; cls = 'best';
        text = 'Vous sanctionnez une prise manquée de l’adversaire.';
      } else if (f.promoted) {
        badge = 'Promotion'; cls = 'best';
        text = 'Excellent ! Ce pion devient un roi très puissant sur le plateau.';
      } else if (loss <= 0.15) {
        badge = 'Meilleur coup'; cls = 'best';
        text = 'Coup précis qui optimise votre position et vos menaces.';
      } else if (loss <= 0.75) {
        badge = 'Bon coup'; cls = 'good';
        text = 'Coup solide qui maintient votre équilibre tactique.';
      } else if (loss <= 1.6) {
        badge = 'Imprécision'; cls = 'inacc';
        text = 'Un coup plus actif permettait de garder un meilleur avantage.';
      } else if (loss <= 3.0) {
        badge = 'Erreur'; cls = 'mistake';
        text = 'Cette position donne du contre-jeu ou du matériel à l’adversaire.';
      } else {
        badge = 'Gaffe'; cls = 'blunder';
        text = 'Erreur tactique majeure qui fait basculer l’évaluation !';
      }
      if (f.note) text = f.note;
    }

    $('#coachTitle').innerHTML = `<span class="coach-tag ${cls}">${badge}</span> ${i === 0 ? '' : G.esc(f.text)}`;
    $('#coachScore').textContent = fmtSc;
    $('#coachText').textContent = text;
  }

  function render() {
    const f = frames[i];
    board.show(f.board, {last: f.last});
    bar($('#topBar'), topColor());
    bar($('#botBar'), topColor() === 'black' ? 'white' : 'black');
    $('#slider').value = i;
    $('#note').textContent = f.note || '';
    updateEval(f);
    $('#play').textContent = timer ? 'Pause' : 'Lecture';
    $('#first').disabled = $('#prev').disabled = i === 0;
    $('#next').disabled = $('#lastBtn').disabled = i === last;
    document.querySelectorAll('#moves li').forEach(li => li.classList.toggle('cur', +li.firstChild.dataset.i === i));
    keepCurVisible();
    moveChartCursor();
  }

  /* Fait défiler la liste des coups à l'intérieur de son cadre, sans jamais déplacer la page. */
  function keepCurVisible() {
    const box = $('#moves'), cur = $('#moves .cur');
    if (!box || !cur) return;
    const b = box.getBoundingClientRect(), c = cur.getBoundingClientRect();
    if (c.top < b.top) box.scrollTop -= b.top - c.top;
    else if (c.bottom > b.bottom) box.scrollTop += c.bottom - b.bottom;
  }

  /* Sur téléphone : ramène le plateau à l'écran seulement s'il n'est plus visible. */
  function showBoard() {
    if (window.innerWidth >= 860) return;
    const r = $('#board').getBoundingClientRect();
    if (r.top < 0 || r.bottom > window.innerHeight) $('#board').scrollIntoView({behavior: 'smooth', block: 'center'});
  }

  function go(k) {
    i = Math.max(0, Math.min(last, k));
    render();
  }

  function stop() { clearInterval(timer); timer = null; }
  function play() {
    if (timer) { stop(); render(); return; }
    if (i >= last) i = 0;
    timer = setInterval(() => { if (i >= last) { stop(); render(); } else go(i + 1); }, speed);
    render();
  }

  $('#first').onclick = () => { stop(); go(0); };
  $('#prev').onclick = () => { stop(); go(i - 1); };
  $('#next').onclick = () => { stop(); go(i + 1); };
  $('#lastBtn').onclick = () => { stop(); go(last); };
  $('#play').onclick = play;
  $('#flip').onclick = () => { flip = !flip; board.setFlip(flip); render(); };
  $('#slider').oninput = e => { stop(); go(+e.target.value); };
  $('#moves').addEventListener('click', e => { const b = e.target.closest('button[data-i]'); if (b) { stop(); go(+b.dataset.i); showBoard(); } });

  document.addEventListener('keydown', e => {
    if (e.target.matches('input, select, textarea')) return;
    if (e.key === 'ArrowRight') { stop(); go(i + 1); }
    else if (e.key === 'ArrowLeft') { stop(); go(i - 1); }
    else if (e.key === 'Home') { stop(); go(0); }
    else if (e.key === 'End') { stop(); go(last); }
  });

  renderSummary();
  renderMoves();
  renderChart();
  render();
})();
