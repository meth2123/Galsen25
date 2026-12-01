(async () => {
  const O = window.Offline, $ = G.$;
  if (!O || !$('#pz')) return;
  const me = await G.requireAuth();
  if (!me) return;
  if (me.is_guest) { $('#pzLocked').hidden = false; return; }
  const home = $('#pzHome');
  home.hidden = false;

  let cur = null, st = null, sel = null, last = [], moves = [], locked = false, list = [], dailyId = null;
  const board = new G.Board($('#pzBoard'), onCell);
  const caps = () => O.legal(st).filter(a => a.type === 'move' && a.capture);
  const find = id => { for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) if (st.board[r][c] && st.board[r][c].id === id) return {row: r, col: c}; return null; };

  function render() {
    if (!st) return;
    const L = caps();
    const targets = sel ? L.filter(a => a.from.row === sel.row && a.from.col === sel.col).map(a => ({row: a.to.row, col: a.to.col, capture: true})) : [];
    board.show(st.board, {selected: sel, targets, last, active: st.active_piece_id});
  }

  function open(p) {
    home.hidden = true; $('#pz').hidden = false;
    cur = p; moves = []; sel = null; last = []; locked = false;
    st = O.create();
    st.board = JSON.parse(JSON.stringify(p.board));
    st.current_player = p.color;
    board.setFlip(p.color === 'black');
    $('#pzTitle').textContent = p.title;
    $('#pzText').textContent = 'Vous jouez les ' + (p.color === 'black' ? 'noirs' : 'blancs') + '. Réalisez ' + p.goal + ' prises en un seul tour, avec le même pion.';
    $('#pzStatus').textContent = '';
    $('#pzEnd').hidden = true;
    render();
  }

  function onCell(r, c) {
    if (locked || !st) return;
    const p = st.board[r][c], L = caps();
    if (sel) {
      const m = L.find(a => a.from.row === sel.row && a.from.col === sel.col && a.to.row === r && a.to.col === c);
      if (m) return play(m);
    }
    if (!st.active_piece_id && p && p.color === cur.color && L.some(a => a.from.row === r && a.from.col === c)) sel = {row: r, col: c};
    else if (!st.active_piece_id) sel = null;
    render();
  }

  function play(m) {
    const res = O.play(st, m.from, m.to);
    if (res.error) { G.toast(res.error); return; }
    st = res.state; moves.push({from: m.from, to: m.to}); last = [m.from, m.to];
    if (st.active_piece_id && st.status !== 'finished') {
      sel = find(st.active_piece_id);
      $('#pzEnd').hidden = false;
      $('#pzStatus').textContent = 'Continuez la prise, ou terminez votre tour.';
      render();
    } else { sel = null; render(); submit(); }
  }

  async function submit() {
    if (!moves.length || locked) return;
    locked = true; sel = null; $('#pzEnd').hidden = true; render();
    const r = await G.api('/puzzles/' + cur.id + '/solve', {method: 'POST', body: {moves}});
    if (!r.ok) { G.toast(G.errText(r)); locked = false; return; }
    const d = r.data;
    $('#pzStatus').textContent = d.solved
      ? 'Bravo ! ' + d.captures + ' prises.' + (d.streak ? ' Série : ' + d.streak + ' jour(s).' : '')
      : d.captures + ' prise(s) : l’objectif est ' + d.goal + '. Touchez « Recommencer ».';
    refresh();
  }

  async function refresh() {
    const [d, l] = await Promise.all([G.api('/puzzles/daily'), G.api('/puzzles')]);
    if (d.ok) {
      dailyId = d.data.puzzle ? d.data.puzzle.id : null;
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
        return `<div class="pz-row" style="justify-content:center"><button type="button" class="pz-node ${cls}" data-id="${p.id}" style="margin-left:${offs[i % 8] * 2}px" aria-label="Puzzle ${p.n}${p.solved ? ' réussi' : ''}"><span>${p.solved ? '✓' : p.n}</span></button></div>`;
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
  $('#pzBack').onclick = () => { $('#pz').hidden = true; home.hidden = false; cur = null; refresh(); };
  $('#pzReset').onclick = () => { if (cur) open(cur); };
  $('#pzEnd').onclick = submit;
  await refresh();
})();
