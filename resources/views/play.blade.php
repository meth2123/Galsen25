@extends('layouts.app')
@section('title', 'Jouer — GALSEN 25')
@section('page', 'play')
@section('content')
<div class="lobby">
  <a class="card" href="/defis" style="display:block;text-decoration:none;border-color:var(--gold);margin-bottom:14px"><strong style="color:var(--gold)">Défi du jour</strong><br><small style="color:var(--mute)">Un puzzle par jour, gardez votre série</small></a>
  <a class="card" href="/apprendre" style="display:block;text-decoration:none;border-color:var(--gold);margin-bottom:14px"><strong style="color:var(--gold)">Apprendre à jouer</strong><br><small style="color:var(--mute)">5 exercices : pion, prise, chaîne, roi, surplace</small></a>
  <div class="lobby-tabs" role="tablist" aria-label="Mode de jeu">
    <button type="button" role="tab" data-tab="online" aria-selected="true">En ligne</button>
    <button type="button" role="tab" data-tab="ai" aria-selected="false">Contre l’IA</button>
    <button type="button" role="tab" data-tab="friends" aria-selected="false">Amis</button>
  </div>

  {{-- ONGLET 1 : EN LIGNE --}}
  <section class="card lobby-panel" data-panel="online">
    <div id="onlineLocked" hidden>
      <h2>Jouer en ligne</h2>
      <p class="hint" style="margin:0 0 14px">Créez un compte gratuit pour affronter d’autres joueurs, entrer dans les classements et défier vos amis.</p>
      <a class="btn btn-full" id="loginLink" href="/connexion">Créer un compte</a>
    </div>

    <div id="onlineBox" hidden>
      <input type="radio" name="onl" id="onlVal" value="ranked:5m" checked hidden>

      <fieldset>
        <legend>Type de partie</legend>
        <div class="lobby-grid2">
          <button type="button" class="lobby-tile is-active" data-omode="ranked">
            <strong>Classée</strong>
            <small>Votre note change</small>
          </button>
          <button type="button" class="lobby-tile" data-omode="casual">
            <strong>Amicale</strong>
            <small>Sans enjeu</small>
          </button>
        </div>
      </fieldset>

      <fieldset>
        <legend>Temps</legend>
        <div class="lobby-grid3">
          <button type="button" class="lobby-tile is-active" data-otc="5m">
            <strong>5 min</strong>
            <small>Rapide</small>
          </button>
          <button type="button" class="lobby-tile" data-otc="10m">
            <strong>10 min</strong>
            <small>Classique</small>
          </button>
          <button type="button" class="lobby-tile" data-otc="unlimited" id="otcUnlimited" disabled>
            <strong>Illimité</strong>
            <small>Amicale</small>
          </button>
        </div>
      </fieldset>

      <button class="btn btn-full" id="search" type="button">Chercher un adversaire</button>

      <div id="searching" class="lobby-wait" hidden>
        <p><strong id="searchMsg">Recherche d’un adversaire…</strong></p>
        <button class="btn alt btn-full" id="cancelSearch" type="button">Annuler la recherche</button>
      </div>
    </div>
  </section>

  {{-- ONGLET 2 : CONTRE L'IA --}}
  <section class="card lobby-panel" data-panel="ai" hidden>
    <fieldset>
      <legend>Niveau de l’IA</legend>
      <div class="lobby-grid2">
        <label class="lobby-radio"><input type="radio" name="diff" value="beginner"><span><strong>Débutant</strong><small>Fait des erreurs</small></span></label>
        <label class="lobby-radio"><input type="radio" name="diff" value="intermediate"><span><strong>Intermédiaire</strong><small>Tactique simple</small></span></label>
        <label class="lobby-radio"><input type="radio" name="diff" value="advanced" checked><span><strong>Avancé</strong><small>Voit plusieurs coups</small></span></label>
        <label class="lobby-radio"><input type="radio" name="diff" value="expert"><span><strong>Expert</strong><small>Recherche profonde</small></span></label>
      </div>
    </fieldset>

    <fieldset>
      <legend>Couleur</legend>
      <div class="lobby-grid3">
        <label class="lobby-radio"><input type="radio" name="color" value="black"><span><i class="dot black"></i><strong>Noirs</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="color" value="random" checked><span><i class="dot" style="background:linear-gradient(90deg,var(--ebony) 50%,var(--ivory) 50%);border:2px solid var(--gold)"></i><strong>Hasard</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="color" value="white"><span><i class="dot white"></i><strong>Blancs</strong></span></label>
      </div>
    </fieldset>

    <fieldset>
      <legend>Temps</legend>
      <div class="lobby-grid3">
        <label class="lobby-radio"><input type="radio" name="tc" value="unlimited" checked><span><strong>Illimité</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="tc" value="5m"><span><strong>5 min</strong></span></label>
        <label class="lobby-radio"><input type="radio" name="tc" value="10m"><span><strong>10 min</strong></span></label>
      </div>
    </fieldset>

    <label class="chk" style="margin:0 0 12px"><input type="checkbox" id="trainMode"> <span>Mode entraînement : suggestions et annulation des coups (sans succès)</span></label>
    <button class="btn btn-full" id="startAi" type="button">Lancer la partie</button>
  </section>

  {{-- ONGLET 3 : AMIS (PARTIE PRIVÉE) --}}
  <section class="lobby-panel" data-panel="friends" hidden>
        <div class="card" style="border-color:var(--gold)">
      <h2>Sur ce téléphone (2 joueurs)</h2>
      <p class="hint" style="margin:0 0 12px">Jouez à deux sur le même écran.</p>
      <a class="btn btn-full" href="/local">Lancer une partie locale</a>
    </div>
    <div class="card" id="friendsLocked" hidden>
      <h2>Défier un ami</h2>
      <p class="hint" style="margin:0 0 14px">Connectez-vous pour créer une partie privée ou rejoindre un ami avec un code.</p>
      <a class="btn btn-full" href="/connexion?next=%2Fjouer">Se connecter</a>
    </div>

    <div id="friendsBox" hidden>
      <div class="card">
        <h2>Rejoindre avec un code</h2>
        <div class="linkrow">
          <input id="joinCode" type="text" maxlength="12" placeholder="Ex : GALSEN" autocomplete="off" autocapitalize="characters">
          <button class="btn sm" id="joinPrivate" type="button">Rejoindre</button>
        </div>
      </div>

      <div class="card">
        <h2>Créer une partie privée</h2>
        <fieldset>
          <legend>Temps</legend>
          <div class="lobby-grid3">
            <label class="lobby-radio"><input type="radio" name="ptc" value="5m"><span><strong>5 min</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="ptc" value="10m" checked><span><strong>10 min</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="ptc" value="unlimited"><span><strong>Illimité</strong></span></label>
          </div>
        </fieldset>

        <fieldset>
          <legend>Couleur</legend>
          <div class="lobby-grid3">
            <label class="lobby-radio"><input type="radio" name="pcolor" value="black"><span><i class="dot black"></i><strong>Noirs</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="pcolor" value="random" checked><span><i class="dot" style="background:linear-gradient(90deg,var(--ebony) 50%,var(--ivory) 50%);border:2px solid var(--gold)"></i><strong>Hasard</strong></span></label>
            <label class="lobby-radio"><input type="radio" name="pcolor" value="white"><span><i class="dot white"></i><strong>Blancs</strong></span></label>
          </div>
        </fieldset>

        <button class="btn btn-full" id="createPrivate" type="button">Créer un code d’invitation</button>

        <div id="privateOut" class="lobby-wait" hidden>
          <p class="hint" style="margin:0">Code valable 30 minutes :</p>
          <div class="big-code" id="pCode"></div>
          <div class="linkrow">
            <input id="pLink" type="text" readonly aria-label="Lien d’invitation">
            <button class="btn alt sm" id="copyLink" type="button">Copier</button>
          </div>
          <p class="hint">En attente de votre ami…</p>
          <button class="btn alt btn-full" id="cancelPrivate" type="button" style="margin-top:10px">Annuler</button>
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
