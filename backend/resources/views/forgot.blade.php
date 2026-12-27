@extends('layouts.app')
@section('title', 'Mot de passe oublié — GALSEN 25')
@section('page', 'forgot')
@section('content')
<section class="card" style="max-width:440px;margin:0 auto">
  <h1 style="font-size:1.6rem">Mot de passe oublié</h1>
  <p>Saisissez votre adresse e-mail. Si un compte existe, nous vous envoyons un lien pour choisir un nouveau mot de passe (valable 1 heure).</p>
  <form id="forgotForm">
    <label for="fEmail">Adresse e-mail</label><input id="fEmail" type="email" autocomplete="email" required>
    <div class="row"><button class="btn" type="submit">Envoyer le lien</button><a class="btn alt" href="/connexion">Retour</a></div>
  </form>
  <p id="fDone" class="hint" hidden></p>
</section>
@endsection
@push('scripts')
<script src="/js/mailflows.js"></script>
@endpush
