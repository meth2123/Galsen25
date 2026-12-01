(() => {
  const O = window.Offline, $ = G.$;
  if (!O || !$('#learn')) return;
  const SQ = (r, c) => G.sq(r, c);
  const count = (s, col) => s.board.flat().filter(p => p && p.color === col).length;
  const LESSONS = [
    {title: 'Le pion', layout: ['b...b', '.....', '..b..', '.....', '.....'],
     text: 'Un pion avance d’une case tout droit, ou se déplace d’une case à gauche ou à droite. Il ne recule jamais et ne va jamais en diagonale. Touchez le pion du centre, puis une case marquée.',
     done: (s, ev) => ev.some(e => e.type === 'move'), retry: 'Déplacez un pion.'},
    {title: 'La prise', layout: ['b...b', '..b..', '..w..', '.....', 'w...w'],
     text: 'Un pion saute par-dessus un pion adverse voisin (devant, à gauche ou à droite) et atterrit juste derrière. Capturez le pion blanc.',
     done: (s, ev) => ev.some(e => e.type === 'capture'),
     retry: 'Vous aviez une prise et vous ne l’avez pas jouée : l’adversaire pourrait réclamer le surplace. Réessayez : sautez le pion blanc.'},
    {title: 'La chaîne', layout: ['b...b', 'w....', '.w...', '.....', '....w'],
     text: 'Après une prise, le même pion doit continuer s’il peut encore capturer. Prenez le pion de gauche, puis enchaînez sur le pion voisin.',
     done: s => count(s, 'white') === 1,
     retry: 'Il fallait enchaîner deux prises avec le même pion. Réessayez.'},
    {title: 'Le roi', layout: ['b...b', '.....', 'B..w.', '.....', 'w...w'],
     text: 'Le roi (couronne) se déplace en ligne droite sur plusieurs cases. Il capture à distance et atterrit sur une case libre derrière le pion pris. Capturez avec le roi.',
     done: (s, ev) => ev.some(e => e.type === 'capture'),
     retry: 'Utilisez le roi pour capturer le pion blanc.'},
    {title: 'Le surplace', layout: ['b...b', '..b..', '..w..', '.....', 'w...w'],
     text: 'La prise n’est pas obligatoire. Mais si vous avez une prise et jouez autre chose, l’adversaire retire un de vos pions qui pouvait capturer. Jouez volontairement un autre coup (pas la prise) : l’ordinateur punira votre oubli.',
     done: (s, ev) => ev.some(e => e.type === 'surplace_claimed'),
     retry: 'Il fallait ignorer la prise pour voir le surplace. Réessayez : jouez un autre coup que la prise.'},
  ];

  function build(layout) {
    const n = {B: 0, W: 0};
    const s = O.create();
    s.board = layout.map(row => [...row].map(ch => {
      if (ch === '.') return null;
      const col = ch.toLowerCase() === 'b' ? 'black' : 'white', k = col === 'black' ? 'B' : 'W';
      n[k]++;
      return {id: k + n[k], color: col, type: ch === ch.toUpperCase() ? 'king' : 'normal'};
    }));
    s.current_player = 'black';
    return s;
  }

  let i = 0, st = null, sel = null, last = [], locked = false;
  try { i = Math.min(LESSONS.length - 1, +(localStorage.getItem('galsen_learn') || 0)); } catch {}
  const board = new G.Board($('#lBoard'), onCell);
  board.setFlip(true);

  function start() {
    st = build(LESSONS[i].layout); sel = null; last = []; locked = false;
    $('#lStep').textContent = 'Étape ' + (i + 1) + ' sur ' + LESSONS.length;
    $('#lTitle').textContent = LESSONS[i].title;
    $('#lText').textContent = LESSONS[i].text;
    $('#lStatus').textContent = '';
    $('#lNext').hidden = true; $('#lEnd').hidden = true;
    render();
  }

  function render() {
    const L = O.legal(st);
    const targets = sel ? L.filter(a => a.type === 'move' && a.from.row === sel.row && a.from.col === sel.col).map(a => ({row: a.to.row, col: a.to.col, capture: a.capture})) : [];
    const claims = L.filter(a => a.type === 'claim').map(a => a.piece_id);
    board.show(st.board, {selected: sel, targets, last, claims, active: st.active_piece_id});
    
  }

  function finish(res) {
    st = res.state; last = [];
    res.events.forEach(e => { if (e.type === 'move' || e.type === 'capture') last = [e.from, e.to]; });
    const les = LESSONS[i];
    if (les.done(st, res.events)) {
      locked = true; sel = null; render();
      $('#lStatus').textContent = 'Bravo !';
      try { localStorage.setItem('galsen_learn', String(Math.min(i + 1, LESSONS.length - 1))); } catch {}
      if (i < LESSONS.length - 1) $('#lNext').hidden = false; else $('#lEnd').hidden = false;
      return;
    }
    if (st.status === 'surplace' && i === LESSONS.length - 1) {
      locked = true; render();
      $('#lStatus').textContent = 'Vous aviez une prise et ne l’avez pas jouée : l’ordinateur (blancs) réclame le surplace…';
      const target = (O.legal(st).find(x => x.type === 'claim') || {}).piece_id;
      setTimeout(() => { if (target) finish(O.claim(st, target)); }, 1800);
      return;
    }
    if (st.active_piece_id || st.status === 'surplace') {
      sel = st.active_piece_id ? find(st.active_piece_id) : null; render(); return;
    }
    locked = true; render();
    $('#lStatus').textContent = les.retry;
    setTimeout(start, 3500);
  }

  const find = id => { for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) if (st.board[r][c] && st.board[r][c].id === id) return {row: r, col: c}; return null; };

  function onCell(r, c) {
    if (locked) return;
    const p = st.board[r][c], L = O.legal(st);
    if (p && L.some(a => a.type === 'claim' && a.piece_id === p.id)) return finish(O.claim(st, p.id));
    if (sel) {
      const m = L.find(a => a.type === 'move' && a.from.row === sel.row && a.from.col === sel.col && a.to.row === r && a.to.col === c);
      if (m) { const res = O.play(st, m.from, m.to); if (res.error) { $('#lStatus').textContent = res.error; return; } return finish(res); }
    }
    if (!st.active_piece_id && p && p.color === st.current_player && L.some(a => a.type === 'move' && a.from.row === r && a.from.col === c)) sel = {row: r, col: c};
    else if (!st.active_piece_id) sel = null;
    render();
  }

  $('#lReset').onclick = start;
  $('#lNext').onclick = () => { i++; start(); };
  start();
})();
