@extends('layouts.app')
@section('title', 'Profil — GALSEN 25')
@section('page', 'profile')
@section('content')
<div class="lobby">
  <div class="card" style="display:flex;align-items:center;gap:14px;margin-bottom:14px">
    <div id="pAvatar"></div>
    <div style="min-width:0;flex:1">
      <h1 id="pName" style="margin:0;font-size:1.55rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">Profil</h1>
      <p style="margin:4px 0 0"><a id="publicLink" href="#" hidden style="font-size:.9rem">Voir mon profil public →</a></p>
    </div>
  </div>

  <a class="card" href="/succes" style="display:block;text-decoration:none;border-color:var(--gold);margin-bottom:14px"><strong style="color:var(--gold)">Mes succès et ma ligue</strong><br><small style="color:var(--mute)">Badges, progression et récapitulatif de la semaine</small></a>

  <div class="lobby-tabs" role="tablist" aria-label="Sections du profil">
    <button type="button" role="tab" data-ptab="overview" aria-selected="true">Aperçu</button>
    <button type="button" role="tab" data-ptab="avatar" aria-selected="false">Avatar</button>
    <button type="button" role="tab" data-ptab="settings" aria-selected="false">Paramètres</button>
  </div>

  {{-- ONGLET 1 : APERÇU & PARTIES --}}
  <div class="p-panel" data-ppanel="overview">
    <div class="lobby-grid2" style="margin-bottom:14px">
      <article class="card" style="margin:0"><h2>5 min</h2><div id="r5m">…</div></article>
      <article class="card" style="margin:0"><h2>10 min</h2><div id="r10m">…</div></article>
    </div>
    <section class="card">
      <h2>Mes dernières parties</h2>
      <div class="lb-list" id="gList"></div>
      <table hidden><tbody id="gBody"></tbody></table>
    </section>
  </div>

  {{-- ONGLET 2 : AVATAR & PAYS --}}
  <div class="p-panel" data-ppanel="avatar" hidden>
    <section class="card"><h2>Style des pions</h2><p class="hint" style="margin-top:0">Change seulement l’apparence des pions et des dames, pas le plateau. Enregistré sur ce téléphone.</p><div id="piecesBox"></div></section>
    <section class="card" id="avatarCard" hidden>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
        <h2 style="margin:0">Style d’avatar</h2>
        <button class="btn alt sm" id="randAvatar" type="button">Aléatoire</button>
      </div>
      <div class="av-cats" id="avatarCats"></div>
      <div class="av-grid" id="avatarGrid" style="margin-top:12px"></div>
      <div class="linkrow" style="margin-top:14px;align-items:center">
        <select id="countrySelect" aria-label="Pays">
          <optgroup label="Afrique de l'Ouest">
            <option value="sn">Sénégal</option>
            <option value="ci">Côte d'Ivoire</option>
            <option value="ml">Mali</option>
            <option value="gn">Guinée</option>
            <option value="gm">Gambie</option>
            <option value="mr">Mauritanie</option>
            <option value="bf">Burkina Faso</option>
            <option value="ne">Niger</option>
            <option value="tg">Togo</option>
            <option value="bj">Bénin</option>
            <option value="gw">Guinée-Bissau</option>
            <option value="cv">Cap-Vert</option>
            <option value="gh">Ghana</option>
            <option value="ng">Nigeria</option>
          </optgroup>
          <optgroup label="Afrique du Nord &amp; Centrale">
            <option value="ma">Maroc</option>
            <option value="dz">Algérie</option>
            <option value="tn">Tunisie</option>
            <option value="eg">Égypte</option>
            <option value="cm">Cameroun</option>
            <option value="ga">Gabon</option>
            <option value="cg">Congo-Brazzaville</option>
            <option value="cd">RD Congo</option>
          </optgroup>
          <optgroup label="Europe &amp; Amérique">
            <option value="fr">France</option>
            <option value="be">Belgique</option>
            <option value="ch">Suisse</option>
            <option value="es">Espagne</option>
            <option value="it">Italie</option>
            <option value="gb">Royaume-Uni</option>
            <option value="de">Allemagne</option>
            <option value="ca">Canada</option>
            <option value="us">États-Unis</option>
            <option value="br">Brésil</option>
          </optgroup>
        </select>
        <button class="btn" id="saveAvatar" type="button">Enregistrer</button>
      </div>
    </section>
  </div>

  {{-- ONGLET 3 : PARAMÈTRES --}}
  <div class="p-panel" data-ppanel="settings" hidden>
    <div id="settingsRow" hidden>
      <article class="card"><h2>Notifications</h2><div id="notifBox">…</div></article>
      <article class="card"><h2>Sécurité</h2><div id="secBox">…</div></article>
    </div>
  </div>
</div>
@endsection
@push('scripts')
<script src="/js/push.js"></script>
<script src="/js/account.js"></script>
<script src="/js/pieces.js?v={{ time() }}"></script>
<script src="/js/custom-theme.js?v={{ time() }}"></script>
<script>
(() => {
  const tabs = document.querySelectorAll('[data-ptab]');
  const panels = document.querySelectorAll('[data-ppanel]');
  tabs.forEach(b => {
    b.onclick = () => {
      tabs.forEach(x => x.setAttribute('aria-selected', String(x === b)));
      panels.forEach(p => { p.hidden = p.dataset.ppanel !== b.dataset.ptab; });
    };
  });
})();
</script>
@endpush