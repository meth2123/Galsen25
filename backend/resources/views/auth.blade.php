@extends('layouts.app')
@section('title', 'Connexion — GALSEN 25')
@section('page', 'auth')
@section('content')
<section class="card" style="max-width:440px;margin:0 auto">
  <img class="auth-logo" src="/img/logo-vertical.webp" alt="GALSEN 25" width="150" height="122">
  <div id="loginPane">
    <div class="tabs" role="group" aria-label="Choix">
      <button type="button" data-mode="login" aria-pressed="true">Connexion</button>
      <button type="button" data-mode="register" aria-pressed="false">Inscription</button>
    </div>
    <p id="googleNote" class="hint" role="status" hidden>Connexion Google en cours…</p>
    <div id="googleBox" hidden>
      <button class="btn alt" id="googleBtn" type="button" style="width:100%">Continuer avec Google</button>
      <p class="hint" style="text-align:center">ou avec votre e-mail</p>
    </div>
    <form id="authForm">
      <div id="nameRow" hidden><label for="name">Pseudo</label><input id="name" type="text" autocomplete="nickname"></div>
      <label for="email">Adresse e-mail</label><input id="email" type="email" autocomplete="email" required>
      <label for="password">Mot de passe</label><input id="password" type="password" autocomplete="current-password" required>
      <div class="row"><button class="btn" id="authSubmit" type="submit">Se connecter</button></div>
      <p class="hint"><a href="/mot-de-passe-oublie">Mot de passe oublié ?</a> · À l’inscription, un lien de vérification est envoyé à votre adresse.</p>
    </form>
    <hr>
    <p class="hint inline">Pas envie de vous inscrire ? Jouez tout de suite contre l’IA.</p>
    <div class="row"><button class="btn alt" id="guestBtn" type="button">Continuer en invité</button></div>
  </div>

  <div id="twoFaPane" hidden>
    <h2>Vérification en deux étapes</h2>
    <p id="twoFaMsg"></p>
    <label for="twoFaCode">Code à 6 chiffres</label>
    <input id="twoFaCode" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code">
    <div class="row"><button class="btn" id="twoFaOk" type="button">Valider</button><button class="btn alt" id="twoFaResend" type="button">Renvoyer le code</button></div>
  </div>
</section>
@endsection
@push('scripts')
<script src="/js/auth2.js"></script>
@endpush
