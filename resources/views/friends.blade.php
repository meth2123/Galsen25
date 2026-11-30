@extends('layouts.app')
@section('title', 'Amis — GALSEN 25')
@section('page', 'friends')
@section('content')
<div class="lobby">
  <section class="card" id="locked" hidden>
    <h2>Amis</h2>
    <p class="hint" style="margin:0 0 14px">Créez un compte gratuit pour ajouter des amis et les défier.</p>
    <a class="btn btn-full" href="/connexion?next=/amis">Créer un compte</a>
  </section>

  <div id="content" hidden>
    <div class="lobby-tabs" style="grid-template-columns:repeat(2,1fr)" role="tablist" aria-label="Amis">
      <button type="button" role="tab" data-ftab="list" aria-selected="true">Mes amis</button>
      <button type="button" role="tab" data-ftab="find" aria-selected="false">Trouver un joueur</button>
    </div>

    {{-- ONGLET 1 : MES AMIS & DÉFIS --}}
    <div class="f-panel" data-fpanel="list">
      <section class="card" id="recvBox" hidden><h2>Défis reçus</h2><ul class="list" id="recvList"></ul></section>
      <section class="card" id="sentBox" hidden><h2>Défis envoyés</h2><ul class="list" id="sentList"></ul></section>
      <section class="card" id="reqBox" hidden><h2>Demandes d’amis</h2><ul class="list" id="reqList"></ul></section>

      <section class="card">
        <fieldset style="margin-bottom:14px">
          <legend>Temps du défi</legend>
          <select id="challengeTc" hidden>
            <option value="5m">5 minutes</option>
            <option value="10m" selected>10 minutes</option>
            <option value="unlimited">Illimité</option>
          </select>
          <div class="lobby-grid3">
            <button type="button" class="lobby-tile" data-ftc="5m" style="min-height:46px"><strong>5 min</strong></button>
            <button type="button" class="lobby-tile is-active" data-ftc="10m" style="min-height:46px"><strong>10 min</strong></button>
            <button type="button" class="lobby-tile" data-ftc="unlimited" style="min-height:46px"><strong>Illimité</strong></button>
          </div>
        </fieldset>
        <ul class="list" id="friendList"></ul>
      </section>
    </div>

    {{-- ONGLET 2 : TROUVER UN JOUEUR --}}
    <div class="f-panel" data-fpanel="find" hidden>
      <section class="card">
        <h2>Trouver un joueur</h2>
        <div class="linkrow" style="margin-bottom:12px">
          <input id="q" type="text" placeholder="Pseudo (2 lettres minimum)" autocomplete="off">
          <button class="btn sm" id="searchBtn" type="button">Chercher</button>
        </div>
        <ul class="list" id="results"></ul>
      </section>
    </div>
  </div>
</div>
@endsection
@push('scripts')
<script src="/js/friends.js"></script>
<script>
(() => {
  const tabs = document.querySelectorAll('[data-ftab]');
  const panels = document.querySelectorAll('[data-fpanel]');
  tabs.forEach(b => {
    b.onclick = () => {
      tabs.forEach(x => x.setAttribute('aria-selected', String(x === b)));
      panels.forEach(p => { p.hidden = p.dataset.fpanel !== b.dataset.ftab; });
    };
  });

  const sel = document.getElementById('challengeTc');
  document.querySelectorAll('[data-ftc]').forEach(b => {
    b.onclick = () => {
      sel.value = b.dataset.ftc;
      document.querySelectorAll('[data-ftc]').forEach(x => x.classList.toggle('is-active', x === b));
    };
  });
})();
</script>
@endpush
