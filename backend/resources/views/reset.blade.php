@extends('layouts.app')
@section('title', 'Nouveau mot de passe — GALSEN 25')
@section('page', 'reset')
@section('content')
<section class="card" style="max-width:440px;margin:0 auto">
  <h1 style="font-size:1.6rem">Nouveau mot de passe</h1>
  <p id="rMsg"></p>
  <form id="resetForm">
    <label for="rPass">Nouveau mot de passe (8 caractères minimum)</label><input id="rPass" type="password" autocomplete="new-password" minlength="8" required>
    <label for="rPass2">Confirmez le mot de passe</label><input id="rPass2" type="password" autocomplete="new-password" minlength="8" required>
    <div class="row"><button class="btn" type="submit">Enregistrer</button></div>
  </form>
  <p class="hint">Tous vos appareils seront déconnectés après le changement.</p>
</section>
@endsection
@push('scripts')
<script src="/js/mailflows.js"></script>
@endpush
