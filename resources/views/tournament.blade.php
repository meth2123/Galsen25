@extends('layouts.app')
@section('title', 'Tournoi — GALSEN 25')
@section('page', 'tournament')
@section('content')
<div id="app" data-id="{{ $id }}">
  <div id="tHead">Chargement…</div>
  <section class="card" id="invPanel" hidden>
    <h2>Inviter des joueurs</h2>
    <div class="linkrow"><input id="iq" type="text" placeholder="Pseudo (2 lettres minimum)" aria-label="Rechercher un joueur" autocomplete="off"><button class="btn sm" id="iSearch" type="button">Chercher</button></div>
    <ul class="list" id="iResults"></ul>
    <h2 style="margin-top:16px">Invitations envoyées</h2>
    <ul class="list" id="iList"></ul>
    <label for="shareLink">Lien à partager (contient le code, valable même pour un tournoi privé)</label>
    <div class="linkrow"><input id="shareLink" type="text" readonly><button class="btn alt sm" id="copyShare" type="button">Copier</button></div>
  </section>
  <div id="tBody"></div>
</div>
@endsection
@push('scripts')
<script src="/js/tournament.js"></script>
@endpush
