(async () => {
  const app = document.getElementById('app');
  if (!app) return;
  const ID = app.dataset.id;
  const $ = G.$;

  let replayData = null;
  async function getReplayData() {
    if (replayData) return replayData;
    const r = await G.api(`/games/${ID}/replay`);
    if (r.ok) replayData = r.data;
    return replayData;
  }

  function shareText(d) {
    const res = d.game.result, w = res.winner;
    const outcome = w === null ? 'Match nul' : `Victoire de ${d.players[w].name}`;
    return `GALSEN 25 — ${d.players.black.name} (Noirs) vs ${d.players.white.name} (Blancs) : ${outcome}.\nRevoir la partie : ${location.origin}/replay/${ID}`;
  }

  async function buildBoardPngBlob(d) {
    const idx = Number($('#slider')?.value || 0);
    const frames = d.frames || [];
    const f = frames[idx] || frames[0];
    if (!f) return null;

    const firstSq = document.querySelector('#board .sq');
    const flip = firstSq ? firstSq.dataset.r === '4' : false;
    const topCol = flip ? 'white' : 'black';
    const botCol = topCol === 'black' ? 'white' : 'black';

    const W = 720, H = 900;
    const cv = document.createElement('canvas');
    cv.width = W; cv.height = H;
    const ctx = cv.getContext('2d');

    const bg = ctx.createLinearGradient(0, 0, 0, H);
    bg.addColorStop(0, '#0c2b22');
    bg.addColorStop(1, '#061712');
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);

    ctx.strokeStyle = '#c8a24a';
    ctx.lineWidth = 4;
    ctx.strokeRect(14, 14, W - 28, H - 28);

    ctx.fillStyle = '#f2c14e';
    ctx.font = '900 34px system-ui, -apple-system, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('GALSEN 25', W / 2, 62);

    ctx.fillStyle = '#9ec0b2';
    ctx.font = '600 16px system-ui, -apple-system, sans-serif';
    const res = d.game.result, w = res.winner;
    const subtitle = w === null ? 'Match nul' : `Victoire de ${d.players[w].name}`;
    ctx.fillText(`${subtitle} · Coup ${idx} / ${Math.max(0, frames.length - 1)}`, W / 2, 90);

    ctx.textAlign = 'left';
    ctx.fillStyle = '#f4f7f5';
    ctx.font = '700 22px system-ui, -apple-system, sans-serif';
    ctx.fillText(`${topCol === 'black' ? '●' : '○'} ${d.players[topCol].name}`, 60, 134);

    const bx = 60, by = 152, bsz = 600, cell = bsz / 5;
    ctx.fillStyle = '#d4af37';
    ctx.fillRect(bx - 6, by - 6, bsz + 12, bsz + 12);

    const files = 'abcde';
    for (let dr = 0; dr < 5; dr++) {
      for (let dc = 0; dc < 5; dc++) {
        const r = flip ? 4 - dr : dr;
        const c = flip ? 4 - dc : dc;
        const dark = (r + c) % 2 === 1;
        ctx.fillStyle = dark ? '#165a4a' : '#d8e4dc';
        ctx.fillRect(bx + dc * cell, by + dr * cell, cell, cell);

        if (f.last && f.last.some(pt => pt.row === r && pt.col === c)) {
          ctx.fillStyle = 'rgba(242, 193, 78, 0.34)';
          ctx.fillRect(bx + dc * cell, by + dr * cell, cell, cell);
        }

        if (dr === 4) {
          ctx.fillStyle = dark ? '#cbe0d6' : '#165a4a';
          ctx.font = '700 14px system-ui, sans-serif';
          ctx.textAlign = 'right';
          ctx.fillText(files[c], bx + (dc + 1) * cell - 6, by + (dr + 1) * cell - 6);
        }
        if (dc === 0) {
          ctx.fillStyle = dark ? '#cbe0d6' : '#165a4a';
          ctx.font = '700 14px system-ui, sans-serif';
          ctx.textAlign = 'left';
          ctx.fillText(String(5 - r), bx + 6, by + dr * cell + 18);
        }

        const p = f.board[r][c];
        if (p) {
          const cx = bx + dc * cell + cell / 2;
          const cy = by + dr * cell + cell / 2;
          const rad = cell * 0.36;

          ctx.beginPath();
          ctx.arc(cx, cy + 4, rad, 0, Math.PI * 2);
          ctx.fillStyle = 'rgba(0,0,0,0.35)';
          ctx.fill();

          ctx.beginPath();
          ctx.arc(cx, cy, rad, 0, Math.PI * 2);
          ctx.fillStyle = p.color === 'black' ? '#171d1b' : '#f7f5ee';
          ctx.fill();
          ctx.lineWidth = 3;
          ctx.strokeStyle = p.color === 'black' ? '#c8a24a' : '#8b7b56';
          ctx.stroke();

          if (p.type === 'king') {
            ctx.fillStyle = '#f2c14e';
            ctx.font = '900 28px system-ui, sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('♛', cx, cy + 10);
          }
        }
      }
    }

    ctx.textAlign = 'left';
    ctx.fillStyle = '#f4f7f5';
    ctx.font = '700 22px system-ui, -apple-system, sans-serif';
    ctx.fillText(`${botCol === 'black' ? '●' : '○'} ${d.players[botCol].name}`, 60, 796);

    ctx.textAlign = 'center';
    ctx.fillStyle = '#f2c14e';
    ctx.font = '700 16px system-ui, sans-serif';
    ctx.fillText(location.origin + '/replay/' + ID, W / 2, 852);

    return new Promise(resolve => cv.toBlob(resolve, 'image/png'));
  }

  $('#shareWaLink')?.addEventListener('click', async () => {
    const d = await getReplayData();
    const txt = d ? shareText(d) : `GALSEN 25 — Revoir la partie : ${location.origin}/replay/${ID}`;
    window.open('https://wa.me/?text=' + encodeURIComponent(txt), '_blank', 'noopener');
  });

  $('#shareWaImg')?.addEventListener('click', async () => {
    const d = await getReplayData();
    if (!d) return G.toast('Impossible de charger le plateau.');
    const blob = await buildBoardPngBlob(d);
    if (!blob) return;
    const file = new File([blob], `galsen25-partie-${ID}.png`, {type: 'image/png'});
    if (navigator.canShare && navigator.canShare({files: [file]})) {
      try {
        await navigator.share({files: [file], title: 'GALSEN 25', text: shareText(d)});
        return;
      } catch {}
    }
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `galsen25-partie-${ID}.png`;
    a.click();
    G.toast('Image PNG téléchargée : prête à envoyer sur WhatsApp.');
  });

  $('#shareCopyBtn')?.addEventListener('click', async () => {
    const url = location.origin + '/replay/' + ID;
    try { await navigator.clipboard.writeText(url); G.toast('Lien copié.'); } catch { G.toast(url); }
  });
})();
