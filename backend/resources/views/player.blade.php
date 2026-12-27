@extends('layouts.app')
@section('title', 'Joueur — GALSEN 25')
@section('page', 'player')
@section('content')
<div id="app" data-id="{{ $id }}">
  <h1 id="pTitle">Joueur</h1>
  <p class="lead" id="since"></p>
  <div class="row" id="actions"></div>
  <div class="features" style="margin-top:18px">
    <article class="card"><h2>Classement 5 min</h2><div id="r5m">…</div></article>
    <article class="card"><h2>Classement 10 min</h2><div id="r10m">…</div></article>
  </div>
  <h2>Statistiques</h2>
  <div class="stats" id="stats"></div>
  <p class="hint" id="statsNote"></p>
  <h2 style="margin-top:20px">Dernières parties</h2>
  <div class="card tablewrap">
    <table class="table">
      <thead><tr><th>Date</th><th>Adversaire</th><th>Mode</th><th>Résultat</th><th></th></tr></thead>
      <tbody id="gBody"></tbody>
    </table>
  </div>
</div>
@endsection
@push('scripts')
<script src="/js/player.js"></script>
@endpush
