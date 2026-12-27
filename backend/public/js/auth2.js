(() => {
  const $ = G.$;
  const params = new URLSearchParams(location.search);
  const raw = params.get('next') || '/jouer';
  const next = raw.startsWith('/') && !raw.startsWith('//') ? raw : '/jouer';
  const done = d => { G.setToken(d.token); location.href = next; };
  const mode = () => document.querySelector('.tabs button[aria-pressed=true]').dataset.mode;
  let challenge = null;

  /* Connexion ou inscription par e-mail (avec le code si la double authentification est activée) */
  $('#authForm').onsubmit = async e => {
    e.preventDefault();
    const body = {email: $('#email').value, password: $('#password').value};
    if (mode() === 'register') body.name = $('#name').value;
    const r = await G.api('/auth/' + mode(), {method: 'POST', body});
    if (!r.ok) return G.toast(G.errText(r));
    if (r.data.two_factor) {
      challenge = r.data.challenge;
      $('#loginPane').hidden = true;
      $('#twoFaPane').hidden = false;
      $('#twoFaMsg').textContent = 'Un code à 6 chiffres a été envoyé à ' + r.data.email_hint + '.';
      $('#twoFaCode').focus();
      return;
    }
    done(r.data);
  };

  $('#twoFaOk').onclick = async () => {
    const r = await G.api('/auth/2fa/verify', {method: 'POST', body: {challenge, code: $('#twoFaCode').value.trim()}});
    if (!r.ok) return G.toast(G.errText(r));
    done(r.data);
  };
  $('#twoFaCode').addEventListener('keydown', e => { if (e.key === 'Enter') $('#twoFaOk').click(); });
  $('#twoFaResend').onclick = async () => {
    const r = await G.api('/auth/2fa/resend', {method: 'POST', body: {challenge}});
    G.toast(r.ok ? 'Nouveau code envoyé.' : G.errText(r));
  };

  /* Continuer avec Google (Clerk) */
  const cfg = window.GALSEN_CLERK || {};
  if (!cfg.key || !cfg.domain) return;
  $('#googleBox').hidden = false;

  let loading = null, handled = false;
  const addScript = (src, attrs = {}) => new Promise((ok, ko) => {
    const s = document.createElement('script');
    s.src = src; s.async = true; s.crossOrigin = 'anonymous';
    Object.entries(attrs).forEach(([k, v]) => s.setAttribute(k, v));
    s.onload = ok; s.onerror = () => ko(new Error('Chargement de Clerk impossible.'));
    document.head.appendChild(s);
  });
  const loadClerk = () => (loading ||= (async () => {
    await addScript(`https://${cfg.domain}/npm/@clerk/ui@1/dist/ui.browser.js`);
    await addScript(`https://${cfg.domain}/npm/@clerk/clerk-js@6/dist/clerk.browser.js`, {'data-clerk-publishable-key': cfg.key});
    await window.Clerk.load({ui: {ClerkUI: window.__internal_ClerkUICtor}});
    return window.Clerk;
  })());

  /* Après Google, Clerk doit revenir ICI (et non sur l'accueil) : la connexion se termine alors toute seule. */
  const back = `${location.origin}/connexion?google=1&next=${encodeURIComponent(next)}`;

  async function finish(clerk) {
    handled = true;
    $('#googleNote').hidden = false;
    const token = await clerk.session.getToken();
    const r = await G.api('/auth/clerk', {method: 'POST', body: {token}});
    try { clerk.closeSignIn(); } catch {}
    try { await clerk.signOut(); } catch {}
    if (!r.ok) { handled = false; $('#googleNote').hidden = true; return G.toast(G.errText(r)); }
    done(r.data);
  }

  $('#googleBtn').onclick = async () => {
    try {
      const clerk = await loadClerk();
      handled = false;
      if (clerk.isSignedIn) return finish(clerk);
      clerk.addListener(({session}) => { if (session && !handled) finish(clerk); });
      clerk.openSignIn({
        forceRedirectUrl: back, fallbackRedirectUrl: back,
        signUpForceRedirectUrl: back, signUpFallbackRedirectUrl: back,
      });
    } catch (e) { G.toast(e.message); }
  };

  /* Retour de Google : plus besoin de rappuyer sur le bouton. */
  if (params.get('google') === '1') {
    (async () => {
      $('#googleNote').hidden = false;
      try {
        const clerk = await loadClerk();
        if (clerk.isSignedIn) await finish(clerk);
        else { $('#googleNote').hidden = true; G.toast('La connexion Google n’a pas abouti. Réessayez.'); }
      } catch (e) { $('#googleNote').hidden = true; G.toast(e.message); }
    })();
  }
})();
