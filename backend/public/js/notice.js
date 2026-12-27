(() => {
  /* Bandeau affiché tant que l'adresse e-mail n'est pas vérifiée. */
  G.verifyBanner = me => {
    if (document.getElementById('verifyBar')) return;
    const bar = document.createElement('div');
    bar.id = 'verifyBar';
    bar.className = 'notice';
    bar.setAttribute('role', 'status');
    bar.innerHTML = `Vérifiez votre adresse e-mail (${G.esc(me.email)}) pour jouer en classé et participer aux tournois. <button class="btn alt sm" id="resendVerify" type="button">Renvoyer le lien</button>`;
    document.querySelector('header.top').after(bar);

    document.getElementById('resendVerify').onclick = async e => {
      e.target.disabled = true;
      const r = await G.api('/auth/email/send', {method: 'POST'});
      G.toast(r.data && r.data.message ? r.data.message : G.errText(r));
      setTimeout(() => { e.target.disabled = false; }, 8000);
    };
  };
})();
