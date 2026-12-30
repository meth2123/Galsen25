(() => {
  const app = document.getElementById('app'), box = G.$('#drawBox');
  if (!app || !box) return;
  const ID = app.dataset.id;
  let g = null, busy = false;

  function render() {
    if (!g || g.status === 'finished' || !g.your_color || g.tournament) { box.innerHTML = ''; return; }
    const o = g.draw_offer;
    if (o && o.by === g.your_color) box.innerHTML = '<p class="hint">Nul proposé… en attente de l’adversaire.</p>';
    else if (o) box.innerHTML = '<p><strong>Votre adversaire propose le nul.</strong></p><div class="row"><button class="btn" id="dA" type="button">Accepter</button><button class="btn alt" id="dD" type="button">Refuser</button></div>';
    else box.innerHTML = '<div class="row"><button class="btn alt sm" id="dO" type="button">Proposer nul</button></div>';
    const a = G.$('#dA'), d = G.$('#dD'), p = G.$('#dO');
    if (a) a.onclick = () => send('accept');
    if (d) d.onclick = () => send('decline');
    if (p) p.onclick = () => send('offer');
  }

  async function send(what) {
    if (busy) return;
    busy = true;
    const r = await G.api(`/games/${ID}/draw/${what}`, {method: 'POST', body: {}});
    busy = false;
    if (!r.ok) G.toast(G.errText(r));
    else if (r.data.status === 'draw') { location.reload(); return; }
    await poll();
  }

  async function poll() {
    const r = await G.api('/games/' + ID);
    if (!r.ok) return;
    const wasOpen = g && g.status !== 'finished';
    g = r.data;
    if (wasOpen && g.status === 'finished') { location.reload(); return; }
    render();
  }

  poll();
  setInterval(() => { if (!busy) poll(); }, 3000);
})();
