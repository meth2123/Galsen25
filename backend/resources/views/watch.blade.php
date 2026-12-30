@extends('layouts.app')
@section('title', 'Partie en direct — GALSEN 25')
@section('page', 'watch')
@section('content')
<div class="game" id="app" data-id="{{ $id }}">
  <section class="stage">
    <div class="pbar" id="topBar"></div>
    <div class="frame"><div class="board" id="board"></div></div>
    <div class="pbar" id="botBar"></div>
    <div class="ctrl"><button class="btn alt sm" id="flip" type="button">Retourner le plateau</button></div>
  </section>
  <aside>
    <div class="card">
      <h2>En direct</h2>
      <div id="status" aria-live="polite">Chargement…</div>
      <div class="row" id="links"></div>
    </div>
    <div class="card"><h2>Coups</h2><ol class="moves" id="moves"></ol></div>
  </aside>
</div>
@endsection
@push('scripts')
<script src="/js/watch.js"></script>
@endpush
