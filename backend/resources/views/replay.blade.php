@extends('layouts.app')
@section('title', 'Bilan de la partie — GALSEN 25')
@section('page', 'replay')
@section('content')
<div class="game" id="app" data-id="{{ $id }}">
  <section class="stage">
    <div class="coach-box" id="coachBox" hidden>
      <img class="coach-av" src="https://api.dicebear.com/9.x/adventurer/svg?seed=CoachGalsen&backgroundColor=145a4a" alt="Coach">
      <div class="coach-bubble">
        <div class="coach-top">
          <strong id="coachTitle">Début de la partie</strong>
          <span class="coach-score" id="coachScore">0.0</span>
        </div>
        <p id="coachText">Utilisez les flèches pour analyser chaque coup.</p>
      </div>
    </div>

    <div class="pbar" id="topBar"></div>

    <div class="board-eval-wrap">
      <div class="eval-bar" id="evalBar" aria-label="Barre d’avantage">
        <div class="eval-fill" id="evalFill"></div>
        <span class="eval-val" id="evalVal">0</span>
      </div>
      <div class="frame" style="flex:1;min-width:0"><div class="board" id="board"></div></div>
    </div>

    <div class="pbar" id="botBar"></div>

    <div class="ctrl" role="group" aria-label="Lecture">
      <button class="btn alt sm" id="first" type="button" aria-label="Début">⏮</button>
      <button class="btn alt sm" id="prev" type="button" aria-label="Coup précédent">◀</button>
      <button class="btn sm" id="play" type="button">Lecture</button>
      <button class="btn alt sm" id="next" type="button" aria-label="Coup suivant">▶</button>
      <button class="btn alt sm" id="lastBtn" type="button" aria-label="Fin">⏭</button>
      <button class="btn alt sm" id="flip" type="button">Retourner</button>
    </div>
    <input id="slider" type="range" min="0" max="0" value="0" aria-label="Position dans la partie">
    <p class="note" id="note" aria-live="polite"></p>
    <div id="waShareBox" class="row" style="margin-top:10px;justify-content:center;gap:8px;flex-wrap:wrap">
      <button class="btn sm" id="shareWaLink" type="button" style="background:#25D366;color:#062111;font-weight:800">Partager sur WhatsApp</button>
      <button class="btn alt sm" id="shareWaImg" type="button">Image du plateau (WhatsApp)</button>
      <button class="btn alt sm" id="shareCopyBtn" type="button">Copier le lien</button>
    </div>
  </section>
  <aside>
    <div class="card" id="summary">Chargement…</div>
    <div class="card"><h2>Avantage matériel</h2><div id="chart"></div><p class="hint">Pion = 1, roi = 3. Touchez le graphique pour sauter à un coup.</p></div>
    <div class="card"><h2>Coups</h2><ol class="moves" id="moves"></ol></div>
  </aside>
</div>
@endsection
@push('scripts')
<script src="/js/replay.js?v={{ time() }}"></script>
<script src="/js/replay-share.js?v={{ time() }}"></script>
@endpush
