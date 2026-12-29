<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#071c19">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="GALSEN 25">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title>@yield('title', 'GALSEN 25')</title>
<link rel="icon" type="image/png" sizes="32x32" href="/img/favicon-32.png">
<link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/lipis/flag-icons@7.2.3/css/flag-icons.min.css">
<link rel="stylesheet" href="/css/galsen.css?v=1795817129">
<link rel="stylesheet" href="/css/theme.css?v={{ @filemtime(public_path('css/theme.css')) }}">
<link rel="stylesheet" href="/css/pieces.css?v={{ @filemtime(public_path('css/pieces.css')) }}">
<script>try{var p=localStorage.getItem('galsen_pieces');if(p==='custom'){var c=JSON.parse(localStorage.getItem('galsen_custom')),s=document.documentElement.style;s.setProperty('--pb','url('+c.pb+')');s.setProperty('--pw','url('+c.pw+')');s.setProperty('--cl','url('+c.cl+')');s.setProperty('--cd','url('+c.cd+')')}if(p)document.documentElement.dataset.pieces=p}catch(e){}</script>
</head>
<body data-page="@yield('page')">
<header class="top">
  <a class="brand" href="/">GALSEN <b>25</b></a>
  <nav id="nav" aria-label="Navigation principale">
    <a href="/jouer"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M10 8.5l5 3.5-5 3.5z" fill="currentColor"/></svg><span>Jouer</span></a>
    <a href="/tournois"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4h10v5a5 5 0 0 1-10 0zM7 6H4v1a3 3 0 0 0 3 3M17 6h3v1a3 3 0 0 1-3 3M12 14v4M8 20h8"/></svg><span>Tournois</span></a>
    <a href="/amis"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 19c0-3.3 2.7-5 6-5s6 1.7 6 5"/><circle cx="17" cy="9" r="2.4"/><path d="M16 14.2c3 .1 5 1.6 5 4.8"/></svg><span>Amis</span></a>
    <a href="/classements"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20v-8h4v8M10 20V5h4v15M15 20v-9h4v9"/></svg><span>Classements</span></a>
    <a href="/regles"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/></svg><span>Règles</span></a>
  </nav>
  <div id="account"></div>
</header>
@php($notice = rescue(fn () => app(\App\Services\Game\AppSettings::class)->announcement(), null))
@if($notice)
<div class="notice" role="status">{{ $notice }}</div>
@endif
<main>
@yield('content')
</main>
<footer class="foot"><a href="/confidentialite">Confidentialité</a> · <a href="/regles">Règles</a></footer>
<div id="toast" role="alert" hidden></div>
<script>window.GALSEN_WS = {key: @json(config('broadcasting.connections.reverb.key')), port: @json((int) config('broadcasting.connections.reverb.options.port')), scheme: @json(config('broadcasting.connections.reverb.options.scheme', 'http'))};</script>
@php($clerkDomain = app(\App\Services\Auth\ClerkService::class)->frontendApi())
<script>window.GALSEN_PUSH = {key: @json(config('galsen.push.public'))}; window.GALSEN_CLERK = {key: @json(config('galsen.clerk.publishable_key')), domain: @json($clerkDomain)};</script>
<script src="/js/galsen.js?v=1796170500"></script>
<script src="/js/loadbar.js?v={{ time() }}"></script>
<script src="/js/resume.js?v={{ time() }}"></script>
<script src="/js/realtime.js"></script>
<script src="/js/notice.js"></script>
<script src="/js/pages.js?v=1795817145"></script>
<script src="/js/sound.js?v=1796260000"></script>
@stack('scripts')
<script src="/js/native-push.js?v=1795819239"></script>
<script src="/js/pwa.js?v={{ time() }}"></script>
</body>
</html>
