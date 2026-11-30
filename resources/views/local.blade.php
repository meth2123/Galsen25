@extends('layouts.app')
@section('title', '2 joueurs local — GALSEN 25')
@section('page', 'local')
@section('content')
<div class="game">
  <section class="stage">
    <div class="pbar" id="topBar"></div>
    <div class="frame"><div class="board" id="board"></div></div>
    <div class="pbar" id="botBar"></div>
  </section>
  <aside>
    <div class="card">
      <div id="status" aria-live="polite">À vous de jouer (Noirs).</div>
      <label for="nameB">Joueur 1 (noirs, premier coup)</label><input id="nameB" type="text" maxlength="20" placeholder="Joueur 1" autocomplete="off">
      <label for="nameW">Joueur 2 (blancs)</label><input id="nameW" type="text" maxlength="20" placeholder="Joueur 2" autocomplete="off">
      <fieldset style="margin-top:12px">
        <legend>Chronomètre</legend>
        <div class="lobby-grid3">
          <button type="button" class="lobby-tile is-active" data-ltc="0" style="min-height:44px"><strong>Illimité</strong></button>
          <button type="button" class="lobby-tile" data-ltc="300" style="min-height:44px"><strong>5 min</strong></button>
          <button type="button" class="lobby-tile" data-ltc="600" style="min-height:44px"><strong>10 min</strong></button>
        </div>
      </fieldset>
      <div class="row">
        <button class="btn alt sm" id="undoBtn" type="button" disabled>↩ Annuler</button>
        <button class="btn alt sm" id="endChain" type="button" hidden>S’arrêter ici</button>
        <button class="btn alt sm" id="drawBtn" type="button">Proposer nul</button>
        <button class="btn sm" id="restartBtn" type="button">Nouvelle partie</button>
        <a class="btn alt sm" href="/jouer">Menu</a>
      </div>
    </div>
    <div class="card"><h2>Coups</h2><ol class="moves" id="moves"></ol></div>
  </aside>
</div>
@endsection
@push('scripts')
<script src="/js/local.js?v={{ time() }}"></script>
@endpush