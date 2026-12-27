@extends('layouts.app')
@section('title', 'GALSEN 25 — Les dames sénégalaises en ligne')
@section('page', 'home')
@section('content')
<section class="hero">
  <div>
    <img class="hero-logo" src="/img/logo-vertical.webp" alt="GALSEN 25" width="240" height="195">
    <p class="kicker">Le jeu de dames sénégalais</p>
    <h1>Les dames sénégalaises, en ligne.</h1>
    <p class="lead">Un plateau de 5 × 5, douze pions par camp, une seule case vide au départ. Chaque coup compte : jouez contre l’IA, puis visez le classement 5 ou 10 minutes.</p>
    <div class="row">
      <a class="btn big" href="/jouer">Jouer</a>
      <a class="btn alt big" href="/tournois">Tournois</a>
      <a class="btn alt big" href="/apprendre">Apprendre à jouer</a>
    </div>
  </div>
  <div class="frame hero-board"><div class="board" id="heroBoard"></div></div>
</section>
<section class="features">
  <article class="card"><h2>Des règles appliquées par le serveur</h2><p>Captures en chaîne, promotion en roi, surplace : aucun coup illégal n’est accepté, sur le web comme sur mobile.</p></article>
  <article class="card"><h2>Deux classements</h2><p>Les parties classées se jouent en 5 ou 10 minutes et sont notées avec Glicko-2. Les parties amicales ne touchent jamais votre note.</p></article>
  <article class="card"><h2>Une IA en quatre niveaux</h2><p>Du débutant à l’expert, avec les mêmes règles que vous : l’IA ne triche jamais.</p></article>
</section>
@endsection
