(() => {
  const ID = document.getElementById('app').dataset.id;
  let started = false, prev = 'none', busy = false, lastHtml = '';

  function paint(html) {
    lastHtml = html;
    const box = G.$('#rematchBox');
    const modalSlot = G.$('#modalRematchSlot');
    if (box) box.innerHTML = html;
    if (modalSlot) modalSlot.innerHTML = html;
    document.querySelectorAll('.js-rm-accept, .js-rm-propose').forEach(btn => {
      btn.onclick = propose;
    });
  }

  document.addEventListener('galsen:state', e => {
    const g = e.detail;
    const human = !g.tournament && !g.ai_difficulty && !Object.values(g.players).some(p => p.is_bot);
    if (g.status === 'finished' && human && !started) {
      started = true;
      refresh();
      setInterval(refresh, 3000);
    }
  });

  document.addEventListener('galsen:result-modal', () => {
    if (lastHtml) paint(lastHtml);
  });

  async function refresh() {
    if (busy) return;
    const r = await G.api(`/games/${ID}/rematch`);
    if (!r.ok) return;
    const s = r.data;

    if (s.status === 'started') {
      if (prev === 'offered' || prev === 'received') { location.href = '/jeu/' + s.game_id; return; }
      paint(`<a class="btn" href="/jeu/${s.game_id}">Ouvrir la revanche</a>`);
    } else if (s.status === 'offered') {
      paint('<p>Revanche proposée…</p>');
    } else if (s.status === 'received') {
      paint('<button class="btn js-rm-accept" type="button">Accepter la revanche</button>');
    } else {
      paint('<button class="btn js-rm-propose" type="button">Rejouer</button>');
    }
    prev = s.status;
  }

  async function propose() {
    busy = true;
    const r = await G.api(`/games/${ID}/rematch`, {method: 'POST'});
    busy = false;
    if (!r.ok) return G.toast(G.errText(r));
    if (r.data.status === 'started') { location.href = '/jeu/' + r.data.game_id; return; }
    prev = 'offered';
    refresh();
  }
})();
