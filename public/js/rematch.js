(() => {
  const ID = document.getElementById('app').dataset.id;
  const box = G.$('#rematchBox');
  let started = false, prev = 'none', busy = false;

  document.addEventListener('galsen:state', e => {
    const g = e.detail;
    const human = !g.tournament && !g.ai_difficulty && !Object.values(g.players).some(p => p.is_bot);
    if (g.status === 'finished' && human && !started) {
      started = true;
      refresh();
      setInterval(refresh, 3000);
    }
  });

  async function refresh() {
    if (busy) return;
    const r = await G.api(`/games/${ID}/rematch`);
    if (!r.ok) return;
    const s = r.data;

    if (s.status === 'started') {
      if (prev === 'offered' || prev === 'received') { location.href = '/jeu/' + s.game_id; return; }
      box.innerHTML = `<p><a class="btn" href="/jeu/${s.game_id}">Ouvrir la revanche</a></p>`;
    } else if (s.status === 'offered') {
      box.innerHTML = '<p>Revanche proposée… en attente de l’adversaire.</p>';
    } else if (s.status === 'received') {
      box.innerHTML = '<p>Votre adversaire propose une revanche.</p><div class="row"><button class="btn" id="rmAccept" type="button">Accepter la revanche</button></div>';
      G.$('#rmAccept').onclick = propose;
    } else {
      box.innerHTML = '<div class="row"><button class="btn" id="rmPropose" type="button">Proposer une revanche</button></div>';
      G.$('#rmPropose').onclick = propose;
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
