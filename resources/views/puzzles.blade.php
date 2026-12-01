@extends('layouts.app')
@section('title', 'Défis — GALSEN 25')
@section('page', 'puzzles')
@push('head')@endpush
@section('content')
<style>
.pz-head{text-align:center}
.pz-level{display:inline-grid;place-items:center;width:64px;height:64px;transform:rotate(45deg);border-radius:12px;background:linear-gradient(135deg,var(--gold),var(--copper));margin:10px 0 18px;color:#241a05}
.pz-level span,.pz-level small{transform:rotate(-45deg);display:block;line-height:1}
.pz-level span{font:800 1.5rem Palatino,Georgia,serif}.pz-level small{font-size:.6rem;margin-top:2px}
.pz-stats{font-size:1.1rem}.pz-fire b{color:#ff9a3d}
.pz-bar{height:12px;border-radius:99px;background:var(--deep);border:1px solid var(--line);overflow:hidden;margin-top:10px}
.pz-bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,var(--gold),#ff9a3d);transition:width .4s}
.pz-path{display:flex;flex-direction:column;align-items:center;gap:6px;padding:18px 0 90px}
.pz-node{width:74px;height:74px;display:grid;place-items:center;transform:rotate(45deg);border-radius:14px;border:3px solid var(--line);background:var(--panel);color:var(--mute);font:800 1.3rem Palatino,Georgia,serif;cursor:pointer;position:relative}
.pz-node span{transform:rotate(-45deg)}
.pz-node.done{background:linear-gradient(135deg,#2f8f5f,#1f6a45);border-color:#8ee6a4;color:#fff}
.pz-node.cur{background:linear-gradient(135deg,var(--gold),var(--copper));border-color:#fff3c4;color:#241a05;box-shadow:0 0 0 5px #d6ac4a44;animation:pzp 1.6s ease-in-out infinite}
.pz-node.lock{opacity:.45;cursor:not-allowed}
.pz-row{width:100%;display:flex;height:84px;align-items:center}
@keyframes pzp{50%{box-shadow:0 0 0 10px #d6ac4a22}}
.pz-cta{position:fixed;left:12px;right:12px;bottom:calc(74px + env(safe-area-inset-bottom));max-width:520px;margin:0 auto;z-index:15}
@media (prefers-reduced-motion:reduce){.pz-node.cur{animation:none}}
</style>
<div id="pzLocked" class="card" hidden>
  <h2>Défis</h2>
  <p>Connectez-vous avec un compte pour relever les défis et garder votre série.</p>
  <a class="btn" href="/connexion?next=%2Fdefis">Se connecter</a>
</div>
<div id="pzHome" hidden>
  <div class="card pz-head">
    <div class="pz-level"><span id="pzLevel">1</span><small>niveau</small></div>
    <div class="pz-stats"><strong id="pzPoints">0</strong> points · <span class="pz-fire">🔥 <b id="pzStreak">0</b></span></div>
    <div class="pz-bar"><i id="pzBar"></i></div>
    <p class="hint" id="pzBarText" style="margin:6px 0 0"></p>
  </div>
  <div class="pz-path" id="pzPath"></div>
  <div class="pz-cta"><button class="btn btn-full big" id="pzGo" type="button">Résoudre</button></div>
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
        <button class="btn alt sm" id="pzBack" type="button">Parcours</button>
        <button class="btn alt sm" id="pzReset" type="button">Recommencer</button>
        <button class="btn sm" id="pzEnd" type="button" hidden>Terminer mon tour</button>
      </div>
    </div>
    
  </aside>
</div>
@endsection
@push('scripts')
<script src="/js/offline-engine.js"></script>
<script src="/js/puzzles.js?v={{ time() }}"></script>
@endpush
