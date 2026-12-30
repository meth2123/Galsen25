@extends('layouts.app')
@section('title', 'Vérification de l’e-mail — GALSEN 25')
@section('page', 'verify')
@section('content')
<section class="card" style="max-width:440px;margin:0 auto">
  <h1 style="font-size:1.6rem">Vérification de l’e-mail</h1>
  <p id="vMsg">Vérification en cours…</p>
  <div class="row" id="vLinks" hidden><a class="btn" href="/jouer">Jouer</a><a class="btn alt" href="/tournois">Tournois</a></div>
</section>
@endsection
@push('scripts')
<script src="/js/mailflows.js"></script>
@endpush
