@extends('layouts.app')
@section('title', 'Jouer — GALSEN 25')
@section('page', 'play')
@section('content')
<div class="lobby">
  <div class="lobby-tabs" role="tablist" aria-label="Mode de jeu">
    <button type="button" role="tab" data-tab="online" aria-selected="true" data-i18n="En ligne">En ligne</button>
    <button type="button" role="tab" data-tab="ai" aria-selected="false" data-i18n="Contre l’IA">Contre l’IA</button>
    <button type="button" role="tab" data-tab="friends" aria-selected="false" data-i18n="Amis">Amis</button>
  </div>

  {{-- ONGLET 1 : EN LIGNE --}}
  <section class="card lobby-panel" data-panel="online">
    <div id="onlineLocked" hidden>
      <h2 data-i18n="Jouer en ligne">Jouer en ligne</h2>
      <p class="hint" style="margin:0 0 14px" data-i18n="Créez un compte gratuit pour affronter d’autres joueurs, entrer dans les classements et défier vos amis.">Créez un compte gratuit pour affronter d’autres joueurs, entrer dans les classements et défier vos amis.</p>
      <a class="btn btn-full" id="loginLink" href="/connexion" data-i18n="Créer un compte">Créer un compte</a>
    </div>

    <div id="onlineBox" hidden>
      <input type="radio" name="onl" id="onlVal" value="ranked:5m" checked hidden>

      <fieldset>
        <legend data-i18n="Type de partie">Type de partie</legend>
        <div class="lobby-grid2">
          <button type="button" class="lobby-tile is-active" data-omode="ranked">
            <strong data-i18n="Classée">Classée</strong>
            <small data-i18n="Votre note change">Votre note change</small>
          </button>
          <button type="button" class="lobby-tile" data-omode="casual">
            <strong data-i18n="Amicale">Amicale</strong>
            <small data-i18n="Sans enjeu">Sans enjeu</small>
          </button>
        </div>
      </fieldset>

      <fieldset>
        <legend data-i18n="Temps">Temps</legend>
        <div class="lobby-grid3">
          <button type="button" class="lobby-tile is-active" data-otc="5m">
            <strong>5 min</strong>
            <small data-i18n="Rapide">Rapide</small>
          </button>
          <button type="button" class="lobby-tile" data-otc="10m">
            <strong>10 min</strong>
            <small data-i18n="Classique">Classique</small>
          </button>
          <button type="button" class="lobby-tile" data-otc="unlimited" id="otcUnlimited" disabled>
            <strong data-i18n="Illimité">Illimité</strong>
            <small data-i18n="Amicale">Amicale</small>
          </button>
        </div>
      </fieldset>

      <button class="btn btn-full" id="search" type="button" data-i18n="Chercher un adversaire">Chercher un adversaire</button>

      <div id="searching" class="lobby-wait" hidden>
        <p><strong id="searchMsg" data-i18n="Recherche d’un adversaire…">Recherche d’un adversaire…</strong></p>
        <button class="btn alt btn-full" id="cancelSearch" type="button" data-i18n="Annuler la recherche">Annuler la recherche</button>
      </div>
    </div>
  </section>

  {{-- ONGLET 2 : CONTRE L'IA --}}
  <section class="card lobby-panel" data-panel="ai" hidden>
    <fieldset>
      <legend data-i18n="Niveau de l’IA">Niveau de l’IA</legend>
      <div class="lobby-grid2">
        <label class="lobby-radio"><input type="radio" name="diff" value="beginner"><span><strong data-i18n="Débutant">Débutant</strong><small data-i18n="Fait des erreurs">Fait des erreurs</small></span></label>
        <label class="lobby-radio"><input type="radio" name="diff" value="intermediate"><span><strong data-i18n="Intermédiaire">Intermédiaire</strong><small data-i18n="Tactique simple">Tactique simple</small></span></label>
        <label class="lobby-radio"><input type="radio" name="diff" value="advanced" checked><span><strong data-i18n="Avancé">Avancé</strong><small data-i18n="Voit plusieurs coups">Voit plusieurs coups</small></span></label>
        <label class="lobby-radio"><input type="radio" name="diff" value="expert"><span><strong data-i18n="Expert">Expert</strong><small data-i18n="Recherche profonde">Recherche profonde</small></span></label>
      </div>
    </fieldset>

    <fieldset>
      <legend data-i18n="Couleur">Couleur</legend>
      <div class="lobby-grid3">
        <label class="lobby-radio"><input type="radio" name="color" value="black"><span><i class="dot black"></i><strong data-i18n="Noirs">Noirs</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="color" value="random" checked><span><i class="dot" style="background:linear-gradient(90deg,var(--ebony) 50%,var(--ivory) 50%);border:2px solid var(--gold)"></i><strong data-i18n="Hasard">Hasard</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="color" value="white"><span><i class="dot white"></i><strong data-i18n="Blancs">Blancs</strong></span></label>
      </div>
    </fieldset>

    <fieldset>
      <legend data-i18n="Temps">Temps</legend>
      <div class="lobby-grid3">
        <label class="lobby-radio"><input type="radio" name="tc" value="unlimited" checked><span><strong data-i18n="Illimité">Illimité</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="tc" value="5m"><span><strong>5 min</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="tc" value="10m"><span><strong>10 min</strong></span></label>
      </div>
    </fieldset>

    <button class="btn btn-full" id="startAi" type="button" data-i18n="Lancer la partie">Lancer la partie</button>
  </section>

  {{-- ONGLET 3 : AMIS (PARTIE PRIVÉE) --}}
  <section class="lobby-panel" data-panel="friends" hidden>
        <div class="card" style="border-color:var(--gold)">
      <h2 data-i18n="Sur ce téléphone (2 joueurs)">Sur ce téléphone (2 joueurs)</h2>
      <p class="hint" style="margin:0 0 12px" data-i18n="Jouez à deux sur le même écran.">Jouez à deux sur le même écran.</p>
      <a class="btn btn-full" href="/local" data-i18n="Lancer une partie locale">Lancer une partie locale</a>
    </div>
    <div class="card" id="friendsLocked" hidden>
      <h2 data-i18n="Défier un ami">Défier un ami</h2>
      <p class="hint" style="margin:0 0 14px" data-i18n="Connectez-vous pour créer une partie privée ou rejoindre un ami avec un code.">Connectez-vous pour créer une partie privée ou rejoindre un ami avec un code.</p>
      <a class="btn btn-full" href="/connexion?next=%2Fjouer" data-i18n="Se connecter">Se connecter</a>
    </div>

    <div id="friendsBox" hidden>
      <div class="card">
        <h2 data-i18n="Rejoindre avec un code">Rejoindre avec un code</h2>
        <div class="linkrow">
          <input id="joinCode" type="text" maxlength="12" placeholder="Ex : GALSEN" data-i18n-ph="Ex : GALSEN" autocomplete="off" autocapitalize="characters">
          <button class="btn sm" id="joinPrivate" type="button" data-i18n="Rejoindre">Rejoindre</button>
        </div>
      </div>

      <div class="card">
        <h2 data-i18n="Créer une partie privée">Créer une partie privée</h2>
        <fieldset>
          <legend data-i18n="Temps">Temps</legend>
          <div class="lobby-grid3">
            <label class="lobby-radio"><input type="radio" name="ptc" value="5m"><span><strong>5 min</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="ptc" value="10m" checked><span><strong>10 min</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="ptc" value="unlimited"><span><strong data-i18n="Illimité">Illimité</strong></span></label>
          </div>
        </fieldset>

        <fieldset>
          <legend data-i18n="Couleur">Couleur</legend>
          <div class="lobby-grid3">
            <label class="lobby-radio"><input type="radio" name="pcolor" value="black"><span><i class="dot black"></i><strong data-i18n="Noirs">Noirs</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="pcolor" value="random" checked><span><i class="dot" style="background:linear-gradient(90deg,var(--ebony) 50%,var(--ivory) 50%);border:2px solid var(--gold)"></i><strong data-i18n="Hasard">Hasard</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="pcolor" value="white"><span><i class="dot white"></i><strong data-i18n="Blancs">Blancs</strong></span></label>
          </div>
        </fieldset>

        <button class="btn btn-full" id="createPrivate" type="button" data-i18n="Créer un code d’invitation">Créer un code d’invitation</button>

        <div id="privateOut" class="lobby-wait" hidden>
          <p class="hint" style="margin:0" data-i18n="Code valable 30 minutes :">Code valable 30 minutes :</p>
          <div class="big-code" id="pCode"></div>
          <div class="linkrow">
            <input id="pLink" type="text" readonly aria-label="Lien d’invitation">
            <button class="btn alt sm" id="copyLink" type="button" data-i18n="Copier">Copier</button>
          </div>
          <p class="hint" data-i18n="En attente de votre ami…">En attente de votre ami…</p>
          <button class="btn alt btn-full" id="cancelPrivate" type="button" style="margin-top:10px" data-i18n="Annuler">Annuler</button>
        </div>
      </div>
    </div>
  </section>
</div>
@endsection
@push('scripts')
<script src="/js/play.js"></script>
<script>
(() => {
  const tabs = document.querySelectorAll('.lobby-tabs button');
  const panels = document.querySelectorAll('.lobby-panel');
  const openTab = name => {
    tabs.forEach(b => b.setAttribute('aria-selected', String(b.dataset.tab === name)));
    panels.forEach(p => { p.hidden = p.dataset.panel !== name; });
  };
  tabs.forEach(b => { b.onclick = () => openTab(b.dataset.tab); });

  // Si on arrive via un lien ?code=..., on ouvre directement l'onglet Amis
  if (new URLSearchParams(location.search).get('code')) openTab('friends');

  // Synchronise le sélecteur Classée/Amicale + Temps avec l'input #onlVal lu par play.js
  let mode = 'ranked', tc = '5m';
  const onlVal = document.getElementById('onlVal');
  const unlimBtn = document.getElementById('otcUnlimited');
  const syncOnline = () => {
    unlimBtn.disabled = (mode === 'ranked');
    if (mode === 'ranked' && tc === 'unlimited') tc = '5m';
    document.querySelectorAll('[data-omode]').forEach(b => b.classList.toggle('is-active', b.dataset.omode === mode));
    document.querySelectorAll('[data-otc]').forEach(b => b.classList.toggle('is-active', b.dataset.otc === tc));
    onlVal.value = mode + ':' + tc;
  };
  document.querySelectorAll('[data-omode]').forEach(b => { b.onclick = () => { mode = b.dataset.omode; syncOnline(); }; });
  document.querySelectorAll('[data-otc]').forEach(b => { b.onclick = () => { if (!b.disabled) { tc = b.dataset.otc; syncOnline(); } }; });
  syncOnline();

  // Synchronise l'état connecté/invité de l'onglet Amis avec #onlineBox
  G.loadMe().then(me => {
    const ok = !!me && !me.is_guest;
    document.getElementById('friendsLocked').hidden = ok;
    document.getElementById('friendsBox').hidden = !ok;
  });
})();
</script>
@endpush
