(() => {
  const PLAYLIST_ID = 'PLKTgQvX9guyI';
  const LOCAL_TRACK = '/audio/son.mp3';

  let musicOn = true, sfxOn = true, ctx = null, prev = null;
  let player = null, ytReady = false, useLocal = false, errStreak = 0;

  const playedVids = new Set();
  const badVids = new Set();
  let lastStartupVid = '';

  try {
    musicOn = localStorage.getItem('galsen_music') !== '0';
    sfxOn = localStorage.getItem('galsen_sfx') !== '0';
    lastStartupVid = localStorage.getItem('galsen_last_vid') || '';
  } catch {}

  let savedYtIdx = null, savedYtTime = 0, pendingYtSeek = 0;
  let savedMp3Time = 0;
  try {
    const yIdx = sessionStorage.getItem('galsen_yt_idx');
    const yTime = parseFloat(sessionStorage.getItem('galsen_yt_time') || '0');
    if (yIdx !== null && yTime > 3) {
      savedYtIdx = parseInt(yIdx, 10);
      savedYtTime = yTime;
      pendingYtSeek = yTime;
    }

    const mTime = parseFloat(sessionStorage.getItem('galsen_mp3_time') || '0');
    if (mTime > 0) savedMp3Time = mTime;
  } catch {}

  const bgm = new Audio(LOCAL_TRACK);
  bgm.loop = true;
  bgm.volume = 0.30;
  bgm.preload = 'none';

  let pendingMp3Seek = savedMp3Time;
  const applyMp3Seek = () => {
    if (pendingMp3Seek > 0 && Number.isFinite(bgm.duration) && bgm.duration > 1) {
      try {
        bgm.currentTime = Math.min(pendingMp3Seek, Math.max(0, bgm.duration - 0.5));
        pendingMp3Seek = 0;
      } catch {}
    }
  };
  bgm.addEventListener('loadedmetadata', applyMp3Seek);
  bgm.addEventListener('canplay', applyMp3Seek);

  const currentVideoId = p => {
    try {
      const d = p && typeof p.getVideoData === 'function' ? p.getVideoData() : null;
      return d && d.video_id ? String(d.video_id) : '';
    } catch {
      return '';
    }
  };

  const saveProgress = () => {
    try {
      if (!useLocal && player && ytReady) {
        const idx = player.getPlaylistIndex();
        const t = player.getCurrentTime();
        if (typeof idx === 'number' && idx >= 0) sessionStorage.setItem('galsen_yt_idx', String(idx));
        if (typeof t === 'number' && t > 0) sessionStorage.setItem('galsen_yt_time', String(t));
      }
      if (useLocal && !bgm.paused && bgm.currentTime > 0) {
        sessionStorage.setItem('galsen_mp3_time', String(bgm.currentTime));
      }
    } catch {}
  };

  setInterval(() => { if (musicOn) saveProgress(); }, 500);
  window.addEventListener('pagehide', saveProgress);
  window.addEventListener('beforeunload', saveProgress);

  const pickRandomIndex = (p, excludeIdx = -1, avoidVid = '') => {
    const pl = p && typeof p.getPlaylist === 'function' ? p.getPlaylist() : null;
    if (!Array.isArray(pl) || pl.length <= 1) return -1;

    let candidates = [];
    for (let i = 0; i < pl.length; i++) {
      const vid = pl[i];
      if (i !== excludeIdx && vid !== avoidVid && !badVids.has(vid) && !playedVids.has(vid)) {
        candidates.push(i);
      }
    }
    if (!candidates.length) {
      playedVids.clear();
      for (let i = 0; i < pl.length; i++) {
        const vid = pl[i];
        if (i !== excludeIdx && vid !== avoidVid && !badVids.has(vid)) {
          candidates.push(i);
        }
      }
    }
    if (!candidates.length) {
      for (let i = 0; i < pl.length; i++) {
        if (i !== excludeIdx) candidates.push(i);
      }
    }
    return candidates.length ? candidates[Math.floor(Math.random() * candidates.length)] : -1;
  };

  const playNextRandom = () => {
    if (useLocal || !player || !ytReady) {
      if (useLocal && musicOn) {
        bgm.currentTime = 0;
        bgm.play().catch(() => {});
      }
      return;
    }

    try {
      player.unMute();
      player.setVolume(30);
      const curIdx = typeof player.getPlaylistIndex === 'function' ? player.getPlaylistIndex() : -1;
      const curVid = currentVideoId(player);
      const nextIdx = pickRandomIndex(player, curIdx, curVid);

      if (nextIdx >= 0) {
        player.playVideoAt(nextIdx);
      } else {
        player.nextVideo();
      }
    } catch {
      try { player.nextVideo(); } catch {}
    }
  };

  const fallbackOffline = () => {
    if (useLocal) return;
    useLocal = true;
    try { if (player && ytReady) player.stopVideo(); } catch {}
    bgm.preload = 'auto';
    applyMp3Seek();
    if (musicOn) bgm.play().catch(() => {});
  };

  const syncBgm = () => {
    if (!musicOn) {
      saveProgress();
      bgm.pause();
      try { if (player && ytReady) player.pauseVideo(); } catch {}
      return;
    }
    if (useLocal) {
      applyMp3Seek();
      bgm.play().catch(() => {});
    } else if (player && ytReady) {
      bgm.pause();
      try {
        player.unMute();
        player.setVolume(30);
        player.playVideo();
      } catch {
        fallbackOffline();
      }
    }
  };

  const unlock = () => {
    if (!musicOn) return;
    if (useLocal) {
      applyMp3Seek();
      if (bgm.paused) bgm.play().catch(() => {});
    } else if (player && ytReady) {
      try {
        player.unMute();
        player.setVolume(30);
        if (player.getPlayerState() !== 1) player.playVideo();
      } catch {}
    }
  };
  window.addEventListener('touchstart', unlock, { passive: true });
  window.addEventListener('pointerdown', unlock, { passive: true });
  window.addEventListener('keydown', unlock, { passive: true });

  const initYouTube = () => {
    if (!PLAYLIST_ID || navigator.onLine === false) {
      fallbackOffline();
      return;
    }
    if (document.getElementById('galsen-yt-bgm')) return;

    const host = document.createElement('div');
    host.style.cssText = 'position:fixed;width:200px;height:200px;opacity:0.01;pointer-events:none;bottom:0;right:0;z-index:-1';
    host.innerHTML = '<div id="galsen-yt-bgm"></div>';
    document.body.appendChild(host);

    let needRandomStart = !(savedYtIdx !== null && savedYtIdx >= 0);

    const prevReady = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = () => {
      if (typeof prevReady === 'function') prevReady();
      player = new YT.Player('galsen-yt-bgm', {
        height: '200',
        width: '200',
        playerVars: {
          listType: 'playlist',
          list: PLAYLIST_ID,
          autoplay: musicOn ? 1 : 0,
          controls: 0,
          playsinline: 1,
          rel: 0,
          origin: location.origin
        },
        events: {
          onReady: e => {
            ytReady = true;
            e.target.setVolume(30);

            if (!needRandomStart) {
              e.target.unMute();
              const cfg = { list: PLAYLIST_ID, listType: 'playlist', index: savedYtIdx, startSeconds: Math.floor(savedYtTime) };
              if (musicOn) e.target.loadPlaylist(cfg);
              else e.target.cuePlaylist(cfg);
              return;
            }

            const rIdx = pickRandomIndex(e.target, -1, lastStartupVid);
            if (rIdx >= 0) {
              needRandomStart = false;
              e.target.unMute();
              const cfg = { list: PLAYLIST_ID, listType: 'playlist', index: rIdx, startSeconds: 0 };
              if (musicOn) e.target.loadPlaylist(cfg);
              else e.target.cuePlaylist(cfg);
            } else {
              e.target.mute();
              if (musicOn) e.target.playVideo();
            }
          },
          onStateChange: e => {
            // Fin du morceau (0) -> enchaînement automatique vers une autre piste aléatoire
            if (e.data === 0) {
              if (musicOn) playNextRandom();
              return;
            }

            if (needRandomStart && (e.data === 1 || e.data === 5)) {
              const rIdx = pickRandomIndex(e.target, 0, lastStartupVid);
              needRandomStart = false;
              try {
                e.target.unMute();
                e.target.setVolume(30);
                if (rIdx >= 0) {
                  e.target.playVideoAt(rIdx);
                  return;
                }
                const hops = 1 + Math.floor(Math.random() * 3);
                for (let i = 0; i < hops; i++) e.target.nextVideo();
              } catch {}
              return;
            }

            if (e.data === 1) {
              errStreak = 0;
              useLocal = false;
              bgm.pause();

              const vid = currentVideoId(e.target);
              if (vid) {
                playedVids.add(vid);
                try { localStorage.setItem('galsen_last_vid', vid); } catch {}
              }

              try {
                e.target.unMute();
                e.target.setVolume(30);
              } catch {}

              if (pendingYtSeek > 1) {
                const target = pendingYtSeek;
                pendingYtSeek = 0;
                try {
                  if (Math.abs((e.target.getCurrentTime() || 0) - target) > 2) e.target.seekTo(target, true);
                } catch {}
              }
              saveProgress();
            }
          },
          onError: e => {
            const code = Number(e && e.data);
            if (code === 2 || code === 100) {
              fallbackOffline();
              return;
            }
            const badVid = currentVideoId(player);
            if (badVid) badVids.add(badVid);

            errStreak++;
            if (errStreak <= 12 && player && ytReady) {
              playNextRandom();
              return;
            }
            fallbackOffline();
          }
        }
      });
    };

    const tag = document.createElement('script');
    tag.src = 'https://www.youtube.com/iframe_api';
    tag.onerror = () => fallbackOffline();
    document.head.appendChild(tag);
  };

  window.addEventListener('offline', () => fallbackOffline());

  // Bruitage de pion en bois
  const wood = kind => {
    if (!sfxOn) return;
    try {
      ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
      const now = ctx.currentTime;
      const o = ctx.createOscillator(), g = ctx.createGain();
      o.type = 'triangle';
      if (kind === 'capture') {
        o.frequency.setValueAtTime(260, now);
        o.frequency.exponentialRampToValueAtTime(75, now + 0.065);
        g.gain.setValueAtTime(0.22, now);
        g.gain.exponentialRampToValueAtTime(0.001, now + 0.07);
        o.connect(g); g.connect(ctx.destination); o.start(now); o.stop(now + 0.075);
      } else if (kind === 'win' || kind === 'lose') {
        const notes = kind === 'win' ? [440, 554, 659] : [330, 277, 220];
        notes.forEach((f, i) => {
          const osc = ctx.createOscillator(), gn = ctx.createGain();
          osc.type = 'sine';
          osc.frequency.value = f;
          gn.gain.setValueAtTime(0.08, now + i * 0.09);
          gn.gain.exponentialRampToValueAtTime(0.001, now + i * 0.09 + 0.25);
          osc.connect(gn); gn.connect(ctx.destination);
          osc.start(now + i * 0.09); osc.stop(now + i * 0.09 + 0.26);
        });
      } else {
        o.frequency.setValueAtTime(170, now);
        o.frequency.exponentialRampToValueAtTime(65, now + 0.045);
        g.gain.setValueAtTime(0.16, now);
        g.gain.exponentialRampToValueAtTime(0.001, now + 0.05);
        o.connect(g); g.connect(ctx.destination); o.start(now); o.stop(now + 0.055);
      }
    } catch {}
  };

  const count = g => g.board.flat().filter(Boolean).length;

  document.addEventListener('galsen:state', e => {
    const g = e.detail;
    if (prev && g.game_id === prev.game_id && g.version > prev.version) {
      if (g.status === 'finished' && !prev.result) {
        const w = g.result && g.result.winner;
        wood(w === g.your_color ? 'win' : 'lose');
      } else if (count(g) < count(prev)) wood('capture');
      else wood('move');
    }
    prev = g;
  });

  // Navigation fluide entre les onglets sans couper la lecture
  const SKIP_PAGES = new Set(['game', 'local', 'replay', 'watch', 'admin']);
  let navBusy = false;

  const runPageScripts = async doc => {
    const core = ['/js/galsen.js', '/js/realtime.js', '/js/notice.js', '/js/sound.js', '/js/native-push.js'];
    const scripts = [...doc.querySelectorAll('script')].filter(s => {
      if (s.type && s.type !== 'text/javascript' && s.type !== 'module') return false;
      const src = s.getAttribute('src');
      if (src) return !core.some(c => src.startsWith(c));
      const code = s.textContent || '';
      return code.trim() && !code.includes('window.GALSEN_WS') && !code.includes('window.GALSEN_PUSH');
    });

    document.querySelectorAll('script[data-pjax]').forEach(s => s.remove());
    const origAdd = document.addEventListener.bind(document);
    const pendingDomReady = [];
    document.addEventListener = (type, fn, opts) => {
      if (type === 'DOMContentLoaded' && typeof fn === 'function') pendingDomReady.push(fn);
      else origAdd(type, fn, opts);
    };

    try {
      for (const orig of scripts) {
        const src = orig.getAttribute('src');
        if (src) {
          await new Promise(resolve => {
            const s = document.createElement('script');
            s.src = src + (src.includes('?') ? '&' : '?') + '_pj=' + Date.now();
            s.dataset.pjax = '1';
            s.onload = s.onerror = resolve;
            document.body.appendChild(s);
          });
        } else {
          const s = document.createElement('script');
          s.dataset.pjax = '1';
          s.textContent = orig.textContent;
          document.body.appendChild(s);
        }
      }
      for (const fn of pendingDomReady) { try { fn(); } catch {} }
    } finally {
      document.addEventListener = origAdd;
    }
  };

  const navigate = async (url, push = true) => {
    if (navBusy) return;
    navBusy = true;
    saveProgress();
    try {
      const res = await fetch(url, { credentials: 'same-origin' });
      if (!res.ok) { location.href = url; return; }
      const html = await res.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const newMain = doc.querySelector('main');
      const curMain = document.querySelector('main');
      const nextPage = doc.body?.dataset?.page || '';
      if (!newMain || !curMain || SKIP_PAGES.has(nextPage)) { location.href = url; return; }

      if (push) history.pushState({}, '', res.url || url);
      document.title = doc.title || document.title;
      document.body.dataset.page = nextPage;
      curMain.innerHTML = newMain.innerHTML;

      document.querySelectorAll('#nav a').forEach(a => {
        const active = a.getAttribute('href') === location.pathname;
        a.classList.toggle('active', active);
        if (active) a.setAttribute('aria-current', 'page');
        else a.removeAttribute('aria-current');
      });

      window.scrollTo(0, 0);
      await runPageScripts(doc);
      unlock();
    } catch {
      location.href = url;
    } finally {
      navBusy = false;
    }
  };

  document.addEventListener('click', ev => {
    if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
    const a = ev.target.closest('a[href]');
    if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
    const href = a.getAttribute('href');
    if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return;
    const target = new URL(a.href, location.origin);
    if (target.origin !== location.origin) return;
    if (target.pathname.startsWith('/admin') || SKIP_PAGES.has(document.body.dataset.page || '')) return;
    if (target.pathname === location.pathname && target.search === location.search) return;

    ev.preventDefault();
    navigate(target.href, true);
  });

  window.addEventListener('popstate', () => {
    if (!SKIP_PAGES.has(document.body.dataset.page || '')) navigate(location.href, false);
  });

  const svg = d => `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-3px;margin-right:4px">${d}</svg>`;
  const ICONS = {
    musicOn: svg('<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>'),
    musicOff: svg('<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/><line x1="2" y1="2" x2="22" y2="22"/>'),
    next: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-3px"><polygon points="5 4 15 12 5 20 5 4"/><line x1="19" y1="5" x2="19" y2="19"/></svg>',
    sfxOn: svg('<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/>'),
    sfxOff: svg('<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="23" y1="9" x2="17" y2="15"/><line x1="17" y1="9" x2="23" y2="15"/>')
  };

  document.addEventListener('DOMContentLoaded', () => {
    initYouTube();

    const f = document.querySelector('.foot');
    if (!f) return;

    const mBtn = document.createElement('a');
    mBtn.href = '#';
    const mLabel = () => {
      mBtn.innerHTML = (musicOn ? ICONS.musicOn : ICONS.musicOff) + 'Musique';
      mBtn.style.opacity = musicOn ? '1' : '0.55';
      mBtn.title = musicOn ? 'Couper la musique' : 'Activer la musique';
    };
    mBtn.onclick = ev => {
      ev.preventDefault();
      musicOn = !musicOn;
      try { localStorage.setItem('galsen_music', musicOn ? '1' : '0'); } catch {}
      mLabel();
      syncBgm();
    };
    mLabel();

    const nextBtn = document.createElement('a');
    nextBtn.href = '#';
    nextBtn.innerHTML = ICONS.next;
    nextBtn.title = 'Morceau suivant aléatoire';
    nextBtn.setAttribute('aria-label', 'Morceau suivant aléatoire');
    nextBtn.style.cssText = 'display:inline-flex;align-items:center;justify-content:center;padding:4px 9px;margin-left:2px;border-radius:8px';
    nextBtn.onclick = ev => {
      ev.preventDefault();
      ev.stopPropagation();
      errStreak = 0;
      if (!musicOn) {
        musicOn = true;
        try { localStorage.setItem('galsen_music', '1'); } catch {}
        mLabel();
      }
      playNextRandom();
    };

    const sBtn = document.createElement('a');
    sBtn.href = '#';
    const sLabel = () => {
      sBtn.innerHTML = (sfxOn ? ICONS.sfxOn : ICONS.sfxOff) + 'Effets';
      sBtn.style.opacity = sfxOn ? '1' : '0.55';
      sBtn.title = sfxOn ? 'Couper les effets' : 'Activer les effets';
    };
    sBtn.onclick = ev => {
      ev.preventDefault();
      sfxOn = !sfxOn;
      try { localStorage.setItem('galsen_sfx', sfxOn ? '1' : '0'); } catch {}
      sLabel();
      if (sfxOn) wood('move');
    };
    sLabel();

    f.append(' · ', mBtn, nextBtn, ' · ', sBtn);
  }, { once: true });
})();
