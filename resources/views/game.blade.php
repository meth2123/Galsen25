@extends('layouts.app')
@section('title', 'Partie — GALSEN 25')
@section('page', 'game')
@section('content')
<div class="game" id="app" data-id="{{ $id }}">
  <section class="stage">
    <div class="pbar" id="topBar"></div>
    <div class="frame"><div class="board" id="board"></div></div>
    <div class="pbar" id="botBar"></div>
  </section>
  <aside>
    <div class="card">
      <div id="status" aria-live="polite">Chargement…</div>
      <div id="presenceBox" class="presence" aria-live="polite" hidden></div>
      <div id="result" hidden></div>
      <div id="rematchBox"></div>
      <div id="drawBox"></div>
      <div id="trainBox"></div>
      <div class="row">
        <button class="btn alt" id="endChain" type="button" hidden>S’arrêter ici</button>
        <button class="btn alt" id="resign" type="button">Abandonner</button>
        <a class="btn alt" href="/jouer">Menu</a>
      </div>
    </div>
    <div class="card"><h2>Coups</h2><ol class="moves" id="moves"></ol></div>
    <div class="card" id="chatCard" hidden>
      <h2>Chat</h2>
      <div id="chatBody">
        <ul class="chat" id="chatList" aria-live="polite"></ul>
        <form id="chatForm" class="linkrow">
          <input id="chatInput" type="text" maxlength="200" autocomplete="off" aria-label="Message">
          <button class="btn sm" id="chatSend" type="submit">Envoyer</button>
        </form>
      </div>
      <label class="chk"><input type="checkbox" id="chatToggle" checked> Chat activé</label>
    </div>
  </aside>
</div>
@endsection
@push('scripts')
<script src="/js/game.js?v=1796173000"></script>
<script src="/js/rematch.js?v=1796172000"></script>
<script src="/js/draw.js"></script>
<script src="/js/training.js?v={{ time() }}"></script>
<script src="/js/live.js"></script>
@endpush
