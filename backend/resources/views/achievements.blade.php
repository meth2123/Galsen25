@extends('layouts.app')
@section('title', 'Succès — GALSEN 25')
@section('page', 'achievements')
@section('content')
<style>
.bd-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
@media (min-width:700px){.bd-grid{grid-template-columns:repeat(4,1fr)}}
.bd{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:14px 10px;text-align:center}
.bd .ic{font-size:2.2rem;line-height:1.2}
.bd strong{display:block;margin-top:4px}
.bd small{display:block;color:var(--mute);margin-top:4px}
.bd.on{border-color:var(--gold);background:linear-gradient(180deg,#3b3512,var(--panel))}
.bd.off .ic{filter:grayscale(1);opacity:.4}
.bd.off strong{color:var(--mute)}
.bd .pg{height:6px;border-radius:99px;background:var(--deep);overflow:hidden;margin-top:8px}
.bd .pg i{display:block;height:100%;background:var(--gold)}
.rc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:10px;margin-top:10px}
</style>
<h1>Succès</h1>
<div id="bdLocked" class="card" hidden>
  <p>Connectez-vous avec un compte pour gagner des succès.</p>
  <a class="btn" href="/connexion?next=%2Fsucces">Se connecter</a>
</div>
<div id="bdBox" hidden>
  <div class="card" id="recap"></div>
  <h2 id="bdCount"></h2>
  <div class="bd-grid" id="bdGrid"></div>
</div>
@endsection
@push('scripts')
<script src="/js/achievements.js?v={{ time() }}"></script>
@endpush
