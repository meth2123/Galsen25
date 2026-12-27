(() => {
  const G = (window.G = {});
  const FILES = 'abcde';
  const CROWN = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 19h20l-1.5-11-5 4.5L12 5 8.5 12.5 3.5 8z" fill="#f2c14e" stroke="#7a5a10" stroke-width="1"/></svg>';

  G.$ = (s, el = document) => el.querySelector(s);
  G.sq = (r, c) => FILES[c] + (5 - r);
  G.sleep = ms => new Promise(r => setTimeout(r, ms));
  G.esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  G.detectCountry = () => {
    const tzMap = {
      'Africa/Dakar': 'sn', 'Africa/Abidjan': 'ci', 'Africa/Bamako': 'ml', 'Africa/Conakry': 'gn',
      'Africa/Banjul': 'gm', 'Africa/Nouakchott': 'mr', 'Africa/Ouagadougou': 'bf', 'Africa/Niamey': 'ne',
      'Africa/Lome': 'tg', 'Africa/Porto-Novo': 'bj', 'Africa/Bissau': 'gw', 'Atlantic/Cape_Verde': 'cv',
      'Africa/Accra': 'gh', 'Africa/Lagos': 'ng', 'Africa/Casablanca': 'ma', 'Africa/Algiers': 'dz',
      'Africa/Tunis': 'tn', 'Africa/Cairo': 'eg', 'Africa/Douala': 'cm', 'Africa/Libreville': 'ga',
      'Africa/Brazzaville': 'cg', 'Africa/Kinshasa': 'cd', 'Africa/Lubumbashi': 'cd',
      'Europe/Paris': 'fr', 'Europe/Brussels': 'be', 'Europe/Zurich': 'ch', 'Europe/Madrid': 'es',
      'Europe/Rome': 'it', 'Europe/London': 'gb', 'Europe/Berlin': 'de',
      'America/Toronto': 'ca', 'America/Montreal': 'ca', 'America/Vancouver': 'ca',
      'America/New_York': 'us', 'America/Chicago': 'us', 'America/Los_Angeles': 'us', 'America/Sao_Paulo': 'br'
    };
    try {
      const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
      if (tz && tzMap[tz]) return tzMap[tz];
    } catch {}
    const lang = (navigator.language || '').match(/[-_]([A-Z]{2})/i);
    return lang ? lang[1].toLowerCase() : 'sn';
  };
  G.avatarUrl = (av, isBot = false) => {
    if (isBot || av === 'bot.svg') return 'https://api.dicebear.com/9.x/bottts-neutral/svg?seed=GalsenIA&backgroundColor=153238';
    const raw = String(av || 'adventurer:Dakar').replace(/\.svg$/, '');
    const allowed = ['adventurer', 'micah', 'lorelei', 'pixel-art', 'avataaars'];
    let style = 'avataaars', seed = raw;
    if (raw.includes(':')) {
      const [s, ...rest] = raw.split(':');
      if (allowed.includes(s)) { style = s; seed = rest.join(':') || 'Dakar'; }
    }
    const extra = style === 'avataaars' ? '&mouth=smile,twinkle,default&eyes=default,happy,wink' : '';
    return `https://api.dicebear.com/9.x/${style}/svg?seed=${encodeURIComponent(seed)}&backgroundColor=145a4a,0e3f34,186a57${extra}`;
  };
  G.avatar = (u, sz = 36) => {
    const isBot = !!(u && u.is_bot);
    const url = G.avatarUrl(u && u.avatar, isBot);
    const cc = u && !isBot && u.country_code ? String(u.country_code).toLowerCase() : '';
    const flag = cc ? `<span class="fi fi-${G.esc(cc)} av-flag" title="${G.esc(cc.toUpperCase())}"></span>` : '';
    return `<span class="av-wrap" style="--sz:${sz}px"><img class="av-img" src="${url}" alt="" loading="lazy">${flag}</span>`;
  };
  G.uuid = () => (crypto.randomUUID ? crypto.randomUUID()
    : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 3 | 8)).toString(16); }));

  G.token = null;
  try { G.token = localStorage.getItem('galsen_token'); } catch {}
  G.setToken = t => {
    G.token = t;
    try { t ? localStorage.setItem('galsen_token', t) : localStorage.removeItem('galsen_token'); } catch {}
  };

  G.setNetLoading = active => {
    let box = document.getElementById('galsen-api-loader');
    if (!box) {
      box = document.createElement('div');
      box.id = 'galsen-api-loader';
      box.style.cssText = "display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);z-index:9999;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:22px 28px;border-radius:16px;background:#0b221a;border:1px solid #c8a24a;color:#eef3ee;font:600 14px/1.3 system-ui,-apple-system,sans-serif;box-shadow:0 12px 32px rgba(0,0,0,.55);pointer-events:none;";
      box.innerHTML = "<span style=\"width:12px;height:12px;border-radius:50%;border:2px solid rgba(242,193,78,.25);border-top-color:#f2c14e;animation:galsenNetSpin .8s linear infinite;display:inline-block;\"></span><span>Chargement...</span>";
      document.body.appendChild(box);
    }
    box.style.display = active ? 'inline-flex' : 'none';
  };

  /* --- Bannière visuelle globale de succès débloqué sur toutes les pages --- */
  G._badgeQueue = [];
  G._badgeShowing = false;
  G._badgeShownCodes = new Set();
  G._checkedFinishedGames = new Set();

  G.ensureIconify = () => {
    if (!document.querySelector('script[data-iconify]')) {
      const s = document.createElement('script');
      s.src = 'https://code.iconify.design/iconify-icon/2.1.0/iconify-icon.min.js';
      s.dataset.iconify = '1';
      document.head.appendChild(s);
    }
  };

  G.showBadgeUnlock = badges => {
    const list = Array.isArray(badges) ? badges : (badges ? [badges] : []);
    for (const b of list) {
      if (b && b.code && !G._badgeShownCodes.has(b.code)) {
        G._badgeShownCodes.add(b.code);
        G._badgeQueue.push(b);
      }
    }
    if (!G._badgeShowing && G._badgeQueue.length) G._pumpBadgeQueue();
  };

  G._pumpBadgeQueue = async () => {
    if (!G._badgeQueue.length) { G._badgeShowing = false; return; }
    G._badgeShowing = true;
    G.ensureIconify();

    if (!document.getElementById('galsen-badge-pop-css')) {
      const st = document.createElement('style');
      st.id = 'galsen-badge-pop-css';
      st.textContent = `
        #galsen-badge-pop{position:fixed;top:calc(14px + env(safe-area-inset-top));left:50%;transform:translate(-50%,-130%);z-index:10050;width:min(94vw,410px);background:linear-gradient(135deg,#1d3324 0%,#0e2219 100%);border:2px solid #e5b80b;border-radius:18px;padding:12px 14px;box-shadow:0 16px 38px rgba(0,0,0,.62),0 0 0 4px rgba(229,184,11,.18);display:flex;align-items:center;gap:12px;color:#f4f7f5;text-decoration:none;transition:transform .42s cubic-bezier(.22,1,.36,1),opacity .3s ease;opacity:0}
        #galsen-badge-pop.show{transform:translate(-50%,0);opacity:1}
        #galsen-badge-pop .gb-tile{width:54px;height:54px;flex:0 0 54px;border-radius:13px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;box-shadow:0 4px 10px rgba(0,0,0,.35)}
        #galsen-badge-pop .gb-pill{padding:1px 6px;border-radius:999px;font-size:10px;font-weight:800;line-height:1.2}
        #galsen-badge-pop .gb-body{flex:1;min-width:0}
        #galsen-badge-pop .gb-kicker{display:block;font-size:10.5px;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:#f2c14e;margin-bottom:2px}
        #galsen-badge-pop .gb-name{display:block;font-size:15px;font-weight:800;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        #galsen-badge-pop .gb-desc{display:block;font-size:12px;color:#b7cbc0;line-height:1.3;margin-top:2px}
        #galsen-badge-pop .gb-x{background:rgba(255,255,255,.1);border:0;color:#dce8e1;width:26px;height:26px;border-radius:50%;font-size:16px;line-height:1;cursor:pointer;flex:0 0 26px}
      `;
      document.head.appendChild(st);
    }

    const b = G._badgeQueue.shift();
    let el = document.getElementById('galsen-badge-pop');
    if (el) el.remove();

    const iconSize = b.pill ? 26 : 32;
    const tileStyle = `background:${G.esc(b.bg || '#D4AF37')};color:${G.esc(b.fg || '#1F1A00')}`;
    const pillStyle = `background:${G.esc(b.fg || '#1F1A00')};color:${G.esc(b.bg || '#D4AF37')}`;

    el = document.createElement('a');
    el.id = 'galsen-badge-pop';
    el.href = '/succes';
    el.setAttribute('role', 'status');
    el.innerHTML = `
      <div class="gb-tile" style="${tileStyle}">
        <iconify-icon icon="game-icons:${G.esc(b.icon)}" width="${iconSize}" height="${iconSize}"></iconify-icon>
        ${b.pill ? `<span class="gb-pill" style="${pillStyle}">${G.esc(b.pill)}</span>` : ''}
      </div>
      <div class="gb-body">
        <span class="gb-kicker">Succès débloqué !</span>
        <strong class="gb-name">${G.esc(b.name)}</strong>
        <span class="gb-desc">${G.esc(b.desc)}</span>
      </div>
      <button type="button" class="gb-x" aria-label="Fermer">×</button>
    `;
    document.body.appendChild(el);

    let closed = false;
    const close = () => {
      if (closed) return;
      closed = true;
      el.classList.remove('show');
      setTimeout(() => { el.remove(); G._pumpBadgeQueue(); }, 320);
    };

    el.querySelector('.gb-x').addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); close(); });
    requestAnimationFrame(() => requestAnimationFrame(() => el.classList.add('show')));
    setTimeout(close, 5200);
  };

  G.checkBadges = () => {
    if (!G.token) return;
    clearTimeout(G._badgeCheckTimer);
    G._badgeCheckTimer = setTimeout(async () => {
      const r = await G.api('/me/badges/check');
      if (r.ok && r.data && Array.isArray(r.data.unlocked) && r.data.unlocked.length) {
        G.showBadgeUnlock(r.data.unlocked);
      }
    }, 280);
  };

  G.api = async (path, o = {}) => {
    const method = (o.method || 'GET').toUpperCase();
    const res = await fetch('/api' + path, {
      method,
      headers: {Accept: 'application/json', 'Content-Type': 'application/json', ...(G.token ? {Authorization: 'Bearer ' + G.token} : {})},
      body: o.body ? JSON.stringify(o.body) : undefined,
    }).catch(() => null);
    if (!res) {
      G.setNetLoading(true);
      return {ok: false, status: 0, offline: true, data: {}};
    }
    G.setNetLoading(false);
    let data = null;
    try { data = await res.json(); } catch {}

    if (res.ok && data && path !== '/me/badges/check') {
      if (Array.isArray(data.unlocked_badges) && data.unlocked_badges.length) {
        G.showBadgeUnlock(data.unlocked_badges);
      }
      const finGame = (data.status === 'finished' && data.id) ? data.id
        : (data.game && data.game.status === 'finished' && data.game.id) ? data.game.id
        : (data.state && data.state.status === 'finished' && data.state.id) ? data.state.id : null;

      if (finGame && !G._checkedFinishedGames.has(String(finGame))) {
        G._checkedFinishedGames.add(String(finGame));
        G.checkBadges();
      } else if (method !== 'GET' && /^\/(friends|tournaments|puzzles)/.test(path) && !Array.isArray(data.unlocked_badges)) {
        G.checkBadges();
      }
    }

    return {ok: res.ok, status: res.status, data};
  };
  G.errText = r => {
    if (r && r.offline) return '';
    const d = (r && r.data) || {};
    return d.errors ? Object.values(d.errors).flat()[0] : (d.error || d.message || 'Erreur ' + (r ? r.status : ''));
  };

  G.toast = m => {
    const el = G.$('#toast');
    if (!el) return;
    el.textContent = m || '';
    el.hidden = !m;
    clearTimeout(G._t);
    if (m) G._t = setTimeout(() => { el.hidden = true; }, 6000);
  };

  G.loadMe = () => {
    if (!G._me) {
      G._me = (async () => {
        if (!G.token) return null;
        const r = await G.api('/auth/me');
        if (!r.ok) { if (r.status === 401) G.setToken(null); return null; }
        return r.data;
      })();
    }
    return G._me;
  };
  G.requireAuth = async () => {
    const me = await G.loadMe();
    if (!me) location.href = '/connexion?next=' + encodeURIComponent(location.pathname);
    return me;
  };
  G.renderAccount = async () => {
    const me = await G.loadMe();
    G.$('#account').innerHTML = me
      ? `<a class="who" href="/profil" style="display:inline-flex;align-items:center;gap:8px">${G.avatar(me, 32)}<span>${G.esc(me.name)}</span></a><button class="btn alt sm" id="logout" type="button">Déconnexion</button>`
      : '<a class="btn sm" href="/connexion">Connexion</a>';
    if (me && (me.is_admin || me.is_moderator)) G.$('#account').insertAdjacentHTML('afterbegin', '<a class="who" href="/admin">Admin</a>');
    if (me && !me.is_guest && me.email_verified === false) G.verifyBanner(me);
    if (me && !me.is_guest) {
      if (new URLSearchParams(location.search).get('test_badge') === '1') {
        setTimeout(() => G.showBadgeUnlock({code: '_preview', name: 'Foudre du Damier', desc: 'Enchaînez 4 prises ou plus en ligne.', icon: 'thor-hammer', bg: '#8E44AD', fg: '#FFFFFF', pill: 'x4'}), 400);
      }
      G.api('/notifications').then(r => { if (r.ok && r.data.unread > 0) G.$('#account').insertAdjacentHTML('afterbegin', '<a class="who" href="/notifications" aria-label="' + r.data.unread + ' notifications non lues">🔔 ' + r.data.unread + '</a>'); });
      if (location.pathname !== '/succes' && !G._initialBadgeChecked) {
        G._initialBadgeChecked = true;
        setTimeout(() => G.checkBadges(), 650);
      }
    }
    const lo = G.$('#logout');
    if (lo) lo.onclick = async () => { await G.api('/auth/logout', {method: 'POST'}); G.setToken(null); location.href = '/'; };
    document.querySelectorAll('#nav a').forEach(a => { if (a.getAttribute('href') === location.pathname) a.setAttribute('aria-current', 'page'); });
  };

  /* Plateau : 25 cases fixes + pions posés par-dessus (ils glissent d'une case à l'autre). */
  G.Board = class {
    constructor(root, onCell) {
      this.onCell = onCell || (() => {});
      this.flip = false;
      this.pieces = new Map();
      root.innerHTML = '<div class="grid"></div><div class="layer"></div>';
      this.grid = root.children[0];
      this.layer = root.children[1];
      this.cells = [];
      for (let i = 0; i < 25; i++) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'sq';
        this.grid.appendChild(b);
        this.cells.push(b);
      }
      this.grid.addEventListener('click', e => { const b = e.target.closest('.sq'); if (b) this.onCell(+b.dataset.r, +b.dataset.c); });
      this.setFlip(false);
    }

    pos(r, c) { return this.flip ? [4 - r, 4 - c] : [r, c]; }

    setFlip(f) {
      this.flip = !!f;
      this.cells.forEach((b, i) => {
        const dr = Math.floor(i / 5), dc = i % 5;
        const [r, c] = this.flip ? [4 - dr, 4 - dc] : [dr, dc];
        b.dataset.r = r;
        b.dataset.c = c;
        b.classList.toggle('dk', (r + c) % 2 === 1);
        b.innerHTML = (dr === 4 ? `<i class="f">${FILES[c]}</i>` : '') + (dc === 0 ? `<i class="r">${5 - r}</i>` : '');
      });
      this.pieces.forEach(el => el.remove());
      this.pieces.clear();
    }

    show(board, o = {}) {
      const targets = o.targets || [], last = o.last || [], claims = new Set(o.claims || []);
      this.cells.forEach(b => {
        const r = +b.dataset.r, c = +b.dataset.c, p = board[r][c];
        const t = targets.find(x => x.row === r && x.col === c);
        b.classList.toggle('sel', !!o.selected && o.selected.row === r && o.selected.col === c);
        b.classList.toggle('go', !!t && !t.capture);
        b.classList.toggle('cap', !!t && !!t.capture);
        b.classList.toggle('last', last.some(x => x.row === r && x.col === c));
        b.setAttribute('aria-label', G.sq(r, c) + (p ? ', ' + (p.color === 'black' ? 'noir' : 'blanc') + (p.type === 'king' ? ', roi' : '') : ', vide'));
      });
      const seen = new Set();
      board.forEach((row, r) => row.forEach((p, c) => {
        if (!p) return;
        seen.add(p.id);
        const [dr, dc] = this.pos(r, c);
        const tr = `translate(${dc * 100}%,${dr * 100}%)`;
        let el = this.pieces.get(p.id);
        if (!el) {
          el = document.createElement('div');
          el.innerHTML = '<span class="disc"></span>';
          el.style.transform = tr;
          this.layer.appendChild(el);
          this.pieces.set(p.id, el);
        } else {
          el.style.transform = tr;
        }
        el.className = `pc ${p.color}${claims.has(p.id) ? ' claim' : ''}${o.active === p.id ? ' active' : ''}`;
        if (el.dataset.type !== p.type) {
          el.dataset.type = p.type;
          el.firstChild.innerHTML = p.type === 'king' ? CROWN : '';
        }
      }));
      this.pieces.forEach((el, id) => {
        if (!seen.has(id)) {
          el.classList.add('gone');
          setTimeout(() => el.remove(), 400);
          this.pieces.delete(id);
        }
      });
    }
  };
})();
window.addEventListener('online', () => { if (window.G && G.setNetLoading) G.setNetLoading(false); });
