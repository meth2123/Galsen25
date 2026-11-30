(async () => {
  const $ = G.$;
  const me = await G.requireAuth();
  if (!me || me.is_guest) return;
  $('#settingsRow').hidden = false;

  /* --- Notifications --- */
  async function notifications() {
    const box = $('#notifBox');
    const r = await G.api('/me/notifications');
    if (!r.ok) { box.textContent = G.errText(r); return; }
    const d = r.data;
    const supported = G.push.supported();
    const sub = supported ? await G.push.current() : null;
    let status;
    if (!d.push_configured) status = 'Les notifications push ne sont pas encore configurées sur ce serveur.';
    else if (!supported) status = 'Ce navigateur ne prend pas en charge les notifications push (sur iPhone : ajoutez d’abord le site à l’écran d’accueil, ou attendez l’application).';
    else status = sub ? 'Activées sur cet appareil.' : 'Désactivées sur cet appareil.';

    box.innerHTML = `<p>${status}</p>`
      + (d.push_configured && supported ? `<div class="row"><button class="btn${sub ? ' alt' : ''}" id="pushToggle" type="button">${sub ? 'Désactiver sur cet appareil' : 'Activer les notifications'}</button></div>` : '')
      + `<fieldset style="margin-top:12px"><legend>Recevoir les notifications pour</legend>${d.categories.map(c => `<label class="chk"><input type="checkbox" data-cat="${c.key}" ${c.enabled ? 'checked' : ''}> ${G.esc(c.label)}</label>`).join('')}</fieldset>
      <p class="hint">Jamais d’e-mail : uniquement des notifications push, aussi visibles dans <a href="/notifications">la liste</a>.</p>`;

    const t = $('#pushToggle');
    if (t) t.onclick = async () => {
      t.disabled = true;
      try { sub ? await G.push.disable() : await G.push.enable(); } catch (e) { G.toast(e.message); }
      notifications();
    };
    box.querySelectorAll('[data-cat]').forEach(c => { c.onchange = async () => {
      const res = await G.api('/me/notifications', {method: 'PUT', body: {prefs: {[c.dataset.cat]: c.checked}}});
      if (!res.ok) { c.checked = !c.checked; G.toast(G.errText(res)); }
    }; });
  }

  /* --- Double authentification par e-mail (Brevo) --- */
  function security() {
    const box = $('#secBox');
    if (me.via_google) {
      box.innerHTML = '<p>Vous êtes connecté avec Google : la sécurité de la connexion est gérée par Google.</p>';
      return;
    }
    if (me.two_factor) {
      box.innerHTML = `<p>Double authentification <strong>activée</strong> : un code à 6 chiffres est envoyé à ${G.esc(me.email)} à chaque connexion.</p><div class="row"><button class="btn alt" id="off" type="button">Désactiver</button></div>`;
      $('#off').onclick = async () => {
        const password = prompt('Mot de passe actuel :');
        if (!password) return;
        const r = await G.api('/me/2fa/disable', {method: 'POST', body: {password}});
        if (!r.ok) return G.toast(G.errText(r));
        location.reload();
      };
      return;
    }
    box.innerHTML = '<p>Protégez votre compte : à chaque connexion, un code à 6 chiffres est envoyé par e-mail.</p><div class="row"><button class="btn" id="on" type="button">Activer</button></div><div id="codeRow" hidden><label for="c2">Code reçu par e-mail</label><div class="linkrow"><input id="c2" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code"><button class="btn sm" id="ok" type="button">Confirmer</button></div></div>';
    let challenge = null;
    $('#on').onclick = async () => {
      const r = await G.api('/me/2fa/start', {method: 'POST'});
      if (!r.ok) return G.toast(G.errText(r));
      challenge = r.data.challenge;
      $('#codeRow').hidden = false;
      G.toast('Code envoyé à ' + r.data.email_hint + '.');
    };
    $('#ok').onclick = async () => {
      const r = await G.api('/me/2fa/confirm', {method: 'POST', body: {challenge, code: $('#c2').value.trim()}});
      if (!r.ok) return G.toast(G.errText(r));
      location.reload();
    };
  }

  notifications();
  security();

  /* --- Sélecteur Avatar & Pays --- */
  function avatarPicker() {
    const card = $('#avatarCard');
    if (!card) return;
    card.hidden = false;
    let selectedAv = me.avatar || 'adventurer:Dakar';
    let currentStyle = selectedAv.includes(':') ? selectedAv.split(':')[0] : 'adventurer';

    const cats = [
      {id: 'adventurer', label: 'Aventurier'},
      {id: 'micah',      label: 'Moderne'},
      {id: 'lorelei',    label: 'Manga'},
      {id: 'pixel-art',  label: 'Pixel'},
      {id: 'avataaars',  label: 'Classique'},
    ];
    if (!cats.some(c => c.id === currentStyle)) currentStyle = 'adventurer';

    const seeds = ['Dakar', 'Lion', 'Teranga', 'Awa', 'Moussa', 'Fatou', 'Cheikh', 'Aminata', 'Ousmane', 'Khadija', 'Galsen', 'Roi'];
    const catsEl = $('#avatarCats');
    const grid = $('#avatarGrid');
    const selCountry = $('#countrySelect');
    selCountry.value = (me.country_code || 'sn').toLowerCase();

    const renderCats = () => {
      catsEl.innerHTML = cats.map(c => `<button type="button" class="av-cat${c.id === currentStyle ? ' is-active' : ''}" data-st="${c.id}">${c.label}</button>`).join('');
      catsEl.querySelectorAll('.av-cat').forEach(b => {
        b.onclick = () => { currentStyle = b.dataset.st; renderCats(); renderGrid(); };
      });
    };

    const renderGrid = () => {
      const items = seeds.map(s => `${currentStyle}:${s}`);
      if (selectedAv.startsWith(currentStyle + ':') && !items.includes(selectedAv)) items.unshift(selectedAv);
      grid.innerHTML = items.map(val => `<button type="button" class="av-opt${val === selectedAv ? ' sel' : ''}" data-av="${G.esc(val)}"><img src="${G.avatarUrl(val)}" alt="" loading="lazy"></button>`).join('');
      grid.querySelectorAll('.av-opt').forEach(btn => {
        btn.onclick = () => { selectedAv = btn.dataset.av; renderGrid(); };
      });
    };

    $('#randAvatar').onclick = () => {
      selectedAv = `${currentStyle}:G${Math.floor(1000 + Math.random() * 9000)}`;
      renderGrid();
    };

    renderCats();
    renderGrid();

    $('#saveAvatar').onclick = async () => {
      const btn = $('#saveAvatar');
      btn.disabled = true;
      const r = await G.api('/me/profile', {method: 'PUT', body: {avatar: selectedAv, country_code: selCountry.value}});
      btn.disabled = false;
      if (!r.ok) return G.toast(G.errText(r));
      me.avatar = r.data.avatar;
      me.country_code = r.data.country_code;
      if ($('#pAvatar')) $('#pAvatar').innerHTML = G.avatar(me, 64);
      G.renderAccount();
      G.toast('Avatar et pays mis à jour !');
    };
  }
  avatarPicker();
})();
