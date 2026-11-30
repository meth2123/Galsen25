@extends('layouts.app')
@section('title', 'Tournois — GALSEN 25')
@section('page', 'tournaments')
@section('content')
<div class="lobby">
  <section class="card" id="invBox" hidden><h2>Invitations reçues</h2><ul class="list" id="invList"></ul></section>
  <div class="card" id="guestNote" hidden>
    <p class="hint" style="margin:0 0 12px">Créez un compte gratuit pour créer un tournoi ou en rejoindre un.</p>
    <a class="btn btn-full" href="/connexion?next=/tournois">Créer un compte</a>
  </div>

  <div class="lobby-tabs" role="tablist" aria-label="Tournois">
    <button type="button" role="tab" data-ttab="open" aria-selected="true">Ouverts</button>
    <button type="button" role="tab" data-ttab="mine" aria-selected="false">Mes tournois</button>
    <button type="button" role="tab" data-ttab="create" aria-selected="false">Créer</button>
  </div>

  {{-- ONGLET 1 : OUVERTS + CODE + EN DIRECT --}}
  <div class="t-panel" data-tpanel="open">
    <section class="card" id="liveCard" hidden><h2>Parties en direct</h2><ul class="list" id="liveList"></ul></section>

    <div class="card" id="codeCard" hidden>
      <h2>Rejoindre avec un code</h2>
      <div class="linkrow">
        <input id="tCode" type="text" maxlength="10" placeholder="Code du tournoi" autocomplete="off" autocapitalize="characters" aria-label="Code du tournoi">
        <button class="btn sm" id="codeBtn" type="button">Rejoindre</button>
      </div>
    </div>

    <div class="card tablewrap">
      <h2>Tournois ouverts</h2>
      <table class="table">
        <thead><tr><th>Tournoi</th><th>Format</th><th>Joueurs</th><th>Statut</th><th>Créateur</th></tr></thead>
        <tbody id="openBody"></tbody>
      </table>
    </div>
  </div>

  {{-- ONGLET 2 : MES TOURNOIS --}}
  <div class="t-panel" data-tpanel="mine" hidden>
    <div class="card" id="mineCard" hidden>
      <h2>Mes tournois</h2>
      <ul class="list" id="mineList"></ul>
    </div>
  </div>

  {{-- ONGLET 3 : CRÉER UN TOURNOI --}}
  <div class="t-panel" data-tpanel="create" hidden>
    <section class="card" id="createCard" hidden>
      <h2>Créer un tournoi</h2>
      <label for="tName">Nom du tournoi</label>
      <input id="tName" type="text" maxlength="60" placeholder="Ex : Coupe de Dakar" autocomplete="off">

      <label for="tDesc">Description (facultatif)</label>
      <textarea id="tDesc" rows="2" maxlength="300"></textarea>

      <fieldset style="margin-top:14px">
        <legend>Format</legend>
        <div class="lobby-grid2">
          <label class="lobby-radio"><input type="radio" name="tf" value="elimination" checked><span><strong>Élimination</strong><small>Match perdu = éliminé</small></span></label>
          <label class="lobby-radio"><input type="radio" name="tf" value="swiss"><span><strong>Suisse</strong><small>Tout le monde joue</small></span></label>
        </div>
      </fieldset>

      <fieldset>
        <legend>Temps par joueur</legend>
        <div class="lobby-grid2">
          <label class="lobby-radio"><input type="radio" name="tt" value="5m" checked><span><strong>5 minutes</strong></span></label>
          <label class="lobby-radio"><input type="radio" name="tt" value="10m"><span><strong>10 minutes</strong></span></label>
        </div>
      </fieldset>

      <fieldset>
        <legend>Accès</legend>
        <div class="lobby-grid2">
          <label class="lobby-radio"><input type="radio" name="ta" value="private" checked><span><strong>Sur invitation</strong><small>Lien ou code</small></span></label>
          <label class="lobby-radio"><input type="radio" name="ta" value="open"><span><strong>Ouvert à tous</strong><small>Public</small></span></label>
        </div>
      </fieldset>

      <label for="tMax">Nombre maximum de joueurs (2 à 32)</label>
      <input id="tMax" type="number" min="2" max="32" value="16">

      <label class="chk"><input type="checkbox" id="tPlay" checked> Je participe au tournoi</label>
      <div class="row"><button class="btn btn-full" id="createBtn" type="button">Créer le tournoi</button></div>
      <p class="hint">Les parties de tournoi sont amicales : elles ne modifient jamais votre classement.</p>
    </section>
  </div>
</div>
@endsection
@push('scripts')
<script src="/js/tournaments.js"></script>
<script>
(() => {
  const tabs = document.querySelectorAll('[data-ttab]');
  const panels = document.querySelectorAll('[data-tpanel]');
  tabs.forEach(b => {
    b.onclick = () => {
      tabs.forEach(x => x.setAttribute('aria-selected', String(x === b)));
      panels.forEach(p => { p.hidden = p.dataset.tpanel !== b.dataset.ttab; });
    };
  });
})();
</script>
@endpush
