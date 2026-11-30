@extends('layouts.app')
@section('title', 'Classements — GALSEN 25')
@section('page', 'leaderboards')
@section('content')
<h1>Classements</h1>
<p class="lead">Deux classements distincts, un par contrôle de temps. Seules les parties classées comptent.</p>
<div class="tabs" role="group" aria-label="Contrôle de temps">
  <button type="button" data-tc="5m" aria-pressed="true">5 minutes</button>
  <button type="button" data-tc="10m" aria-pressed="false">10 minutes</button>
  <button type="button" data-tc="leagues" aria-pressed="false">Ligues</button>
</div>
<div class="card tablewrap">
  <table class="table">
    <thead><tr><th>#</th><th>Joueur</th><th>Note</th><th>Parties</th><th>V / N / D</th></tr></thead>
    <tbody id="lbBody"></tbody>
  </table>
</div>
@endsection
