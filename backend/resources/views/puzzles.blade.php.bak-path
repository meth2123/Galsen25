@extends('layouts.app')
@section('title', 'Défis — GALSEN 25')
@section('page', 'puzzles')
@section('content')
<div id="pzLocked" class="card" hidden>
  <h2>Défis</h2>
  <p>Connectez-vous avec un compte pour relever les défis et garder votre série.</p>
  <a class="btn" href="/connexion?next=%2Fdefis">Se connecter</a>
</div>
<div class="game" id="pz" hidden>
  <section class="stage">
    <div class="frame"><div class="board" id="pzBoard"></div></div>
  </section>
  <aside>
    <div class="card">
      <p class="kicker" id="pzDaily"></p>
      <h2 id="pzTitle"></h2>
      <p id="pzText"></p>
      <div id="pzStatus" style="font-weight:600;min-height:1.6em" aria-live="polite"></div>
      <div class="row">
        <button class="btn alt sm" id="pzReset" type="button">Recommencer</button>
        <button class="btn sm" id="pzEnd" type="button" hidden>Terminer mon tour</button>
      </div>
    </div>
    <div class="card"><h2>Tous les puzzles</h2><ul class="list" id="pzList"></ul></div>
  </aside>
</div>
@endsection
@push('scripts')
<script src="/js/offline-engine.js"></script>
<script src="/js/puzzles.js?v={{ time() }}"></script>
@endpush
