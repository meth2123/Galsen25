@extends('layouts.app')
@section('title', 'Amis & Clubs — GALSEN 25')
@section('page', 'friends')
@section('content')
<style>
  .soc-card{background:linear-gradient(180deg,#0f2b21 0%,#0b2119 100%);border:1px solid #1f4637;border-radius:18px;padding:14px;margin-bottom:12px;box-shadow:0 8px 24px rgba(0,0,0,.25)}
  .soc-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px}
  .soc-head h2{margin:0;font-size:17px;font-weight:800;color:#f4f7f5;letter-spacing:-.2px}
  .club-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 12px;border-radius:14px;background:#091b14;border:1px solid #1b3d30;transition:border-color .15s,transform .12s}
  .club-item.is-mine{border-color:#2e6650;background:linear-gradient(135deg,#0d261d 0%,#091b14 100%)}
  .club-crest{width:44px;height:44px;border-radius:50%;overflow:hidden;border:1.5px solid #c8a24a;background:#0e2a20;flex:0 0 44px;box-shadow:0 4px 10px rgba(0,0,0,.3)}
  .club-crest img{width:100%;height:100%;object-fit:cover;display:block}
  .club-meta{display:flex;flex-wrap:wrap;align-items:center;gap:5px;margin-top:4px;font-size:12px;color:#9eb8ac}
  .soc-pill{display:inline-flex;align-items:center;gap:3px;padding:2px 7px;border-radius:999px;background:#122f24;border:1px solid #224b3b;font-size:11px;font-weight:700;color:#cbe0d6}
  .soc-pill.gold{border-color:rgba(242,193,78,.4);color:#f2c14e;background:rgba(242,193,78,.08)}
  .soc-pill.code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.6px;color:#e5b80b}
  .friend-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border-radius:14px;background:#091b14;border:1px solid #1b3d30}
  .friend-more{position:relative}
  .friend-menu{position:absolute;right:0;top:calc(100% + 4px);z-index:30;min-width:132px;background:#0e281f;border:1px solid #295644;border-radius:12px;padding:4px;box-shadow:0 12px 28px rgba(0,0,0,.55);display:flex;flex-direction:column;gap:2px}
  .friend-menu[hidden]{display:none}
  .friend-menu button{width:100%;text-align:left;background:transparent;border:none;color:#dcebe4;padding:8px 10px;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer}
  .friend-menu button:hover,.friend-menu button:active{background:#163b2e}
  .friend-menu button.danger{color:#ec7063}
  .live-pulse{background:#2ecc71!important;color:#061b14!important;font-weight:900!important;box-shadow:0 0 0 0 rgba(46,204,113,.55);animation:socPulse 1.8s infinite}
  @keyframes socPulse{0%{box-shadow:0 0 0 0 rgba(46,204,113,.55)}70%{box-shadow:0 0 0 7px rgba(46,204,113,0)}100%{box-shadow:0 0 0 0 rgba(46,204,113,0)}}
  .unread-dot{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:#e5b80b;color:#121810;font-size:11px;font-weight:900;margin-left:4px}
  .soc-stack{display:flex;flex-direction:column;gap:8px;list-style:none;margin:0;padding:0}
  .club-av-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin-top:8px}
  .club-av-opt{padding:3px;border-radius:50%;border:2px solid #214637;background:#091b14;cursor:pointer;aspect-ratio:1/1;overflow:hidden}
  .club-av-opt.is-selected{border-color:#f2c14e;box-shadow:0 0 0 2px rgba(242,193,78,.35)}
  .club-av-opt img{width:100%;height:100%;border-radius:50%;display:block;object-fit:cover}
</style>

<div class="lobby">
  <section class="soc-card" id="locked" hidden>
    <h2 style="margin:0 0 8px">Amis &amp; Clubs</h2>
    <p class="hint" style="margin:0 0 14px">Créez un compte gratuit pour ajouter des amis, discuter, rejoindre un club et suivre leurs parties en direct.</p>
    <a class="btn btn-full" href="/connexion?next=/amis">Créer un compte</a>
  </section>

  <div id="content" hidden>
    <div class="lobby-tabs" style="grid-template-columns:repeat(3,1fr)" role="tablist" aria-label="Espace social">
      <button type="button" role="tab" data-ftab="list" aria-selected="true">Mes amis</button>
      <button type="button" role="tab" data-ftab="find" aria-selected="false">Trouver</button>
      <button type="button" role="tab" data-ftab="clubs" aria-selected="false">Clubs</button>
    </div>

    {{-- ONGLET 1 : MES AMIS, DIRECT, MESSAGES & DÉFIS --}}
    <div class="f-panel" data-fpanel="list">
      <section class="soc-card" id="recvBox" hidden>
        <div class="soc-head"><h2>Défis reçus</h2></div>
        <ul class="soc-stack" id="recvList"></ul>
      </section>
      <section class="soc-card" id="sentBox" hidden>
        <div class="soc-head"><h2>Défis envoyés</h2></div>
        <ul class="soc-stack" id="sentList"></ul>
      </section>
      <section class="soc-card" id="reqBox" hidden>
        <div class="soc-head"><h2>Demandes d’amis</h2></div>
        <ul class="soc-stack" id="reqList"></ul>
      </section>

      <section class="soc-card">
        <fieldset style="margin-bottom:14px">
          <legend>Temps du défi</legend>
          <select id="challengeTc" hidden>
            <option value="5m">5 minutes</option>
            <option value="10m" selected>10 minutes</option>
            <option value="unlimited">Illimité</option>
          </select>
          <div class="lobby-grid3">
            <button type="button" class="lobby-tile" data-ftc="5m" style="min-height:44px"><strong>5 min</strong></button>
            <button type="button" class="lobby-tile is-active" data-ftc="10m" style="min-height:44px"><strong>10 min</strong></button>
            <button type="button" class="lobby-tile" data-ftc="unlimited" style="min-height:44px"><strong>Illimité</strong></button>
          </div>
        </fieldset>
        <ul class="soc-stack" id="friendList"></ul>
      </section>
    </div>

    {{-- ONGLET 2 : TROUVER UN JOUEUR --}}
    <div class="f-panel" data-fpanel="find" hidden>
      <section class="soc-card">
        <div class="soc-head"><h2>Trouver un joueur</h2></div>
        <div class="linkrow" style="margin-bottom:12px">
          <input id="q" type="text" placeholder="Pseudo (2 lettres minimum)" autocomplete="off">
          <button class="btn sm" id="searchBtn" type="button">Chercher</button>
        </div>
        <ul class="soc-stack" id="results"></ul>
      </section>
    </div>

    {{-- ONGLET 3 : CLUBS & ÉQUIPES (VILLES / QUARTIERS) --}}
    <div class="f-panel" data-fpanel="clubs" hidden>
      <section class="soc-card" style="padding:12px">
        <div style="display:flex;gap:8px;align-items:center;margin-bottom:10px">
          <input id="clubJoinCode" type="text" maxlength="10" placeholder="Code club (ex. F4V79W)" style="flex:1;text-transform:uppercase;letter-spacing:.6px;font-weight:700">
          <button class="btn alt sm" id="clubJoinCodeBtn" type="button">Rejoindre</button>
        </div>
        <button type="button" class="btn btn-full sm" id="toggleCreateClubBtn" aria-expanded="false">+ Créer un club (ville ou quartier)</button>

        <form id="clubCreateForm" hidden style="margin-top:12px;padding-top:12px;border-top:1px solid #1e4234;display:flex;flex-direction:column;gap:9px">
          <input id="clubName" type="text" maxlength="60" placeholder="Nom du club (ex. Lions de Tivaouane)" required>
          <input id="clubCity" type="text" maxlength="60" placeholder="Ville ou quartier (ex. Dakar Plateau, Pikine…)">
          <input id="clubDesc" type="text" maxlength="200" placeholder="Annonce ou description (facultatif)">
          <div style="display:flex;gap:8px">
            <button class="btn sm" type="submit" style="flex:1">Créer le club</button>
            <button class="btn alt sm" type="button" id="cancelCreateClubBtn">Annuler</button>
          </div>
        </form>
      </section>

      <section class="soc-card" id="myClubsCard">
        <div class="soc-head">
          <h2>Mes clubs</h2>
          <span class="soc-pill gold" id="myClubBadge" hidden>0</span>
        </div>
        <ul class="soc-stack" id="myClubList"><li class="hint">Chargement…</li></ul>
      </section>

      <section class="soc-card">
        <div class="soc-head"><h2>Clubs existants</h2></div>
        <div class="linkrow" style="margin-bottom:10px">
          <input id="clubSearchQ" type="text" placeholder="Filtrer par nom, ville ou quartier…">
          <button class="btn sm" id="clubSearchBtn" type="button">Chercher</button>
        </div>
        <ul class="soc-stack" id="allClubList"></ul>
      </section>
    </div>
  </div>
</div>

{{-- ÉCRAN GROUPE DE CLUB PLEIN ÉCRAN (STYLE DISCUSSION DE GROUPE) --}}
<div id="clubModal" hidden style="position:fixed;inset:0;z-index:9600;height:100dvh;background:#071712;display:flex;flex-direction:column">
  <header style="display:flex;align-items:center;gap:10px;padding:10px 12px;background:#0c231b;border-bottom:1px solid #1c3f31;flex:0 0 auto">
    <button type="button" id="clubDetailClose" aria-label="Retour" style="width:36px;height:36px;border:none;background:transparent;color:#f4f7f5;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border-radius:50%;flex:0 0 36px">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    </button>

    <div id="clubHeaderInfo" role="button" tabindex="0" style="display:flex;align-items:center;gap:10px;flex:1;min-width:0;cursor:pointer">
      <div id="clubHeaderCrest" style="width:40px;height:40px;border-radius:50%;overflow:hidden;border:1.5px solid #c8a24a;background:#0e2a20;flex:0 0 40px"></div>
      <div style="min-width:0;flex:1">
        <div id="clubDetailTitle" style="font-size:16px;font-weight:800;color:#f4f7f5;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Club</div>
        <div id="clubHeaderSubtitle" style="font-size:12px;color:#9eb8ac;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Membres…</div>
      </div>
    </div>

    <button type="button" id="clubOpenInfoBtn" aria-label="Infos du club" style="width:36px;height:36px;border:1px solid #244b3c;background:#112b22;color:#f2c14e;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex:0 0 36px">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
    </button>
  </header>

  <div id="clubChatViewport" style="flex:1;overflow-y:auto;padding:12px 12px 14px;display:flex;flex-direction:column;gap:8px;background-color:#071712;background-image:radial-gradient(rgba(212,175,55,0.06) 1px,transparent 1px),radial-gradient(rgba(46,204,113,0.05) 1px,#071712 1px);background-size:28px 28px;background-position:0 0,14px 14px">
    <div id="clubPinnedNotice" style="align-self:center;max-width:92%;background:rgba(15,43,34,0.92);border:1px solid #22493a;color:#cbe0d6;font-size:12px;line-height:1.4;text-align:center;padding:8px 12px;border-radius:12px"></div>

    <div id="clubJoinBanner" hidden style="align-self:center;background:#0f2b22;border:1px solid #2b5a47;border-radius:16px;padding:14px 16px;text-align:center;max-width:320px;margin:auto">
      <p style="margin:0 0 10px;font-size:13.5px;color:#dcebe4">Rejoignez ce club pour discuter et défier ses membres.</p>
      <button type="button" class="btn sm" id="clubJoinFromModal">Rejoindre le club</button>
    </div>

    <div id="clubChatList" style="display:flex;flex-direction:column;gap:6px"></div>
  </div>

  <form id="clubChatForm" style="display:flex;align-items:center;gap:8px;padding:8px 10px calc(8px + env(safe-area-inset-bottom));background:#091c16;border-top:1px solid #1a3b2e;flex:0 0 auto">
    <input id="clubChatInput" type="text" maxlength="500" placeholder="Message" autocomplete="off" style="flex:1;border-radius:24px;background:#122b22;border:1px solid #244b3c;padding:10px 16px;color:#f4f7f5;font-size:14.5px">
    <button type="submit" aria-label="Envoyer" style="width:44px;height:44px;border-radius:50%;border:none;background:#e5b80b;color:#141a10;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex:0 0 44px;box-shadow:0 3px 10px rgba(0,0,0,.35)">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
    </button>
  </form>
</div>

{{-- PANNEAU INFOS DU CLUB, CHANGEMENT D'AVATAR & MEMBRES --}}
<div id="clubInfoSheet" hidden style="position:fixed;inset:0;z-index:9700;background:rgba(4,14,11,.85);backdrop-filter:blur(4px);display:flex;align-items:flex-end;justify-content:center">
  <div style="width:min(100%,460px);max-height:88vh;background:#0e251d;border-top:1px solid #2c5946;border-radius:22px 22px 0 0;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 -14px 40px rgba(0,0,0,.65)">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 16px;border-bottom:1px solid #1f4233;background:#0b1e17">
      <div style="display:flex;align-items:center;gap:10px;min-width:0">
        <div id="clubSheetAvatar" style="width:44px;height:44px;border-radius:50%;overflow:hidden;border:1.5px solid #c8a24a;background:#0e2a20;flex:0 0 44px"></div>
        <div style="min-width:0">
          <strong id="clubSheetTitle" style="display:block;font-size:17px;color:#f2c14e">Infos du club</strong>
          <small id="clubDetailMeta" class="hint"></small>
        </div>
      </div>
      <button type="button" id="clubInfoClose" class="btn alt sm" aria-label="Fermer">✕</button>
    </div>

    <div style="flex:1;overflow-y:auto;padding:14px 16px 24px;display:flex;flex-direction:column;gap:14px">
      {{-- Sélecteur d'avatar du club (réservé au fondateur) --}}
      <div id="clubAvatarBox" hidden style="background:#132f25;border:1px solid #254d3d;border-radius:12px;padding:10px 12px">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px">
          <strong style="font-size:13px;color:#f2c14e">Avatar du club</strong>
          <button type="button" class="btn alt sm" id="clubRandAvatarBtn">Aléatoire</button>
        </div>
        <div class="av-cats" id="clubAvatarCats"></div>
        <div class="club-av-grid" id="clubAvatarGrid"></div>
      </div>

      <div style="background:#132f25;border:1px solid #254d3d;border-radius:12px;padding:10px 12px">
        <p id="clubDetailDesc" style="margin:0;font-size:13px;color:#dcebe4;line-height:1.4"></p>
        <div id="clubOwnerEdit" hidden style="margin-top:8px">
          <div class="linkrow">
            <input id="clubEditDescInput" type="text" maxlength="200" placeholder="Modifier l’annonce du club…">
            <button type="button" class="btn sm" id="clubSaveDescBtn">OK</button>
          </div>
        </div>
      </div>

      <div class="row" style="flex-wrap:wrap;gap:8px">
        <button type="button" class="btn sm" id="clubWaShareBtn" style="background:#25D366;color:#062111;font-weight:800">Inviter sur WhatsApp</button>
        <button type="button" class="btn alt sm" id="clubCopyCode">Copier le code</button>
        <button type="button" class="btn alt sm" id="clubLeaveBtn" hidden>Quitter le club</button>
      </div>

      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px">
          <strong style="font-size:13.5px;color:#f4f7f5">Membres (<span id="clubMemberCount">0</span>)</strong>
          <select id="clubChallengeTc" style="width:auto;padding:4px 8px;font-size:12px">
            <option value="5m">Défi 5 min</option>
            <option value="10m" selected>Défi 10 min</option>
            <option value="unlimited">Défi illimité</option>
          </select>
        </div>
        <ul class="soc-stack" id="clubMemberList"></ul>
      </div>
    </div>
  </div>
</div>

{{-- MODALE MESSAGES PRIVÉS ENTRE AMIS --}}
<div id="pmModal" hidden style="position:fixed;inset:0;z-index:9650;background:rgba(5,18,14,.84);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:12px">
  <div style="width:min(100%,420px);max-height:84vh;background:#091b14;border:1px solid #2c5946;border-radius:20px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 50px rgba(0,0,0,.65)">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 14px;border-bottom:1px solid #1f4233;background:#0c231b">
      <div style="display:flex;align-items:center;gap:9px;min-width:0">
        <span id="pmAvatar"></span>
        <strong id="pmTitle" style="color:#f4f7f5;font-size:15.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Discussion</strong>
      </div>
      <button type="button" id="pmClose" class="btn alt sm" aria-label="Fermer">✕</button>
    </div>
    <div id="pmList" style="flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px;min-height:240px;background-image:radial-gradient(rgba(212,175,55,0.05) 1px,transparent 1px);background-size:22px 22px"></div>
    <form id="pmForm" style="display:flex;align-items:center;gap:8px;padding:9px 10px;border-top:1px solid #1f4233;background:#0c231b">
      <input id="pmInput" type="text" maxlength="500" placeholder="Message" autocomplete="off" style="flex:1;border-radius:22px;background:#122b22;border:1px solid #244b3c;padding:9px 15px;color:#f4f7f5">
      <button type="submit" aria-label="Envoyer" id="pmSend" style="width:40px;height:40px;border-radius:50%;border:none;background:#e5b80b;color:#141a10;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex:0 0 40px">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
      </button>
    </form>
  </div>
</div>
@endsection
@push('scripts')
<script src="/js/friends.js?v={{ time() }}"></script>
@endpush
