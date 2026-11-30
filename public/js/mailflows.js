(() => {
  const $ = G.$;
  const page = document.body.dataset.page;
  const token = new URLSearchParams(location.search).get('token') || '';

  /* Ferme la session ouverte dans ce navigateur et met l'en-tête à jour. */
  async function signOutHere() {
    await G.loadMe(); // attend le premier affichage de l'en-tête pour ne pas être écrasé par lui
    if (!G.token) return;
    await G.api('/auth/logout', {method: 'POST'});
    G.setToken(null);
    G._me = null;
    const bar = document.getElementById('verifyBar');
    if (bar) bar.remove();
    await G.renderAccount();
    G.toast('Votre session précédente a été fermée : le changement de mot de passe se fait déconnecté.');
  }

  if (page === 'forgot') {
    $('#forgotForm').onsubmit = async e => {
      e.preventDefault();
      const btn = e.submitter;
      if (btn) btn.disabled = true;
      const r = await G.api('/auth/password/forgot', {method: 'POST', body: {email: $('#fEmail').value.trim()}});
      if (btn) btn.disabled = false;
      if (!r.ok) return G.toast(G.errText(r));
      $('#fDone').hidden = false;
      $('#fDone').textContent = r.data.message;
    };
  } else if (page === 'reset') {
    signOutHere();
    if (!token) {
      $('#rMsg').textContent = 'Lien incomplet : redemandez un lien depuis « Mot de passe oublié ».';
      $('#resetForm').hidden = true;
    } else {
      $('#resetForm').onsubmit = async e => {
        e.preventDefault();
        const r = await G.api('/auth/password/reset', {method: 'POST', body: {token, password: $('#rPass').value, password_confirmation: $('#rPass2').value}});
        if (!r.ok) return G.toast(G.errText(r));
        G.setToken(null);
        $('#resetForm').hidden = true;
        $('#rMsg').innerHTML = 'Mot de passe modifié. <a href="/connexion">Se connecter</a>';
      };
    }
  } else if (page === 'verify') {
    (async () => {
      if (!token) { $('#vMsg').textContent = 'Lien incomplet.'; return; }
      const r = await G.api('/auth/email/verify', {method: 'POST', body: {token}});
      if (r.ok) {
        $('#vMsg').textContent = 'Adresse e-mail vérifiée. Vous pouvez maintenant jouer en classé et participer aux tournois.';
        $('#vLinks').hidden = false;
        const bar = document.getElementById('verifyBar');
        if (bar) bar.remove();
      } else {
        $('#vMsg').textContent = G.errText(r);
      }
    })();
  }
})();
