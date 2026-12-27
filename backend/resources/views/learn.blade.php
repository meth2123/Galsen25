@extends('layouts.app')
@section('title', 'Apprendre à jouer — GALSEN 25')
@section('page', 'learn')
@section('content')
<div class="game" id="learn">
  <section class="stage">
    <div class="frame"><div class="board" id="lBoard"></div></div>
  </section>
  <aside>
    <div class="card">
      <p class="kicker" id="lStep"></p>
      <h2 id="lTitle"></h2>
      <p id="lText"></p>
      <div id="lStatus" style="font-weight:600;min-height:1.6em" aria-live="polite"></div>
      <div class="row">
        <button class="btn alt sm" id="lReset" type="button">Recommencer</button>
        <button class="btn sm" id="lNext" type="button" hidden>Suivant</button>
        <a class="btn sm" id="lEnd" href="/jouer" hidden>Jouer une partie</a>
      </div>
    </div>
  </aside>
</div>
@endsection
@push('scripts')
<script src="/js/offline-engine.js"></script>
<script src="/js/learn.js?v={{ time() }}"></script>
@endpush
