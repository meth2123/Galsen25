(async () => {
  const $ = G.$;
  const me = await G.requireAuth();
  if (!me) return;
  if (me.is_guest) { $('#nList').innerHTML = '<li>Créez un compte gratuit pour recevoir des notifications.</li>'; return; }

  const r = await G.api('/notifications');
  if (!r.ok) { $('#nList').innerHTML = `<li>${G.esc(G.errText(r))}</li>`; return; }

  $('#nList').innerHTML = r.data.notifications.length
    ? r.data.notifications.map(n => `<li><span>${n.read ? '' : '<span class="tag bad">nouveau</span> '}<strong>${G.esc(n.title)}</strong><br><small class="hint">${G.esc(n.body || '')} · ${new Date(n.at).toLocaleString('fr-FR')}</small></span>${n.url ? `<a class="btn alt sm" href="${G.esc(n.url)}">Ouvrir</a>` : ''}</li>`).join('')
    : '<li>Aucune notification pour le moment.</li>';

  if (r.data.unread) await G.api('/notifications/read', {method: 'POST'});
})();
