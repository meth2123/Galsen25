@extends('layouts.app')
@section('title', 'Administration — GALSEN 25')
@section('page', 'admin')
@section('content')
<div class="adm-wrap">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px">
    <h1 style="margin:0;font-size:1.7rem">Administration</h1>
    <span class="tag ok">GALSEN 25</span>
  </div>
  <nav class="av-cats adm-nav" id="admNav" aria-label="Administration"></nav>
  <div id="admMain" style="margin-top:14px">Chargement…</div>
</div>
@endsection
@push('scripts')
<script src="/js/admin.js?v={{ time() }}"></script>
@endpush