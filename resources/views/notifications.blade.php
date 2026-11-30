@extends('layouts.app')
@section('title', 'Notifications — GALSEN 25')
@section('page', 'notifications')
@section('content')
<h1>Notifications</h1>
<p class="hint">Les notifications arrivent en push, jamais par e-mail. Vous pouvez les régler dans <a href="/profil">votre profil</a>.</p>
<div class="card"><ul class="list" id="nList"><li>Chargement…</li></ul></div>
@endsection
@push('scripts')
<script src="/js/notifications.js"></script>
@endpush
