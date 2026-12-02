(() => {
  const PLAYLIST_ID = 'PLKTgQvX9guyI';
  const LOCAL_TRACKS = ['/audio/son.mp3'];

  let musicOn = true, sfxOn = true, ctx = null, prev = null;
  let player = null, ytReady = false, useLocal = false, errStreak = 0;

  try {
    musicOn = localStorage.getItem('galsen_music') !== '0';
    sfxOn = localStorage.getItem('galsen_sfx') !== '0';
  } catch {}

  // Lecture de la position sauvegardée avant le rechargement
  let trackIdx = 0, savedMp3Time = 0;
  let savedYtIdx = null, savedYtTime = 0, pendingYtSeek = 0;
  try {
    const mIdx = parseInt(sessionStorage.getItem('galsen_mp3_idx') || '0', 10);
    const mTime = parseFloat(sessionStorage.getItem('galsen_mp3_time') || '0');
    if (mIdx >= 0 && mIdx < LOCAL_TRACKS.length) trackIdx = mIdx;
    if (mTime > 0) savedMp3Time = mTime;

    const yIdx = sessionStorage.getItem('galsen_yt_idx');
    const yTime = parseFloat(sessionStorage.getItem('galsen_yt_time') || '0');
    if (yIdx !== null) savedYtIdx = parseInt(yIdx, 10);
    if (yTime > 0) {
      savedYtTime = yTime;
      pendingYtSeek = yTime;
    }
  } catch {}

  // Lecteur MP3 de secours chargé en Blob pour permettre le seek exact même sur php artisan serve
  const bgm = new Audio();
  bgm.loop = LOCAL_TRACKS.length === 1;
  bgm.volume = 0.35;
  bgm.preload = 'auto';
  let localBlobReady = false;
  let pendingMp3Seek = savedMp3Time;

  const loadLocalBlob = async idx => {
    const url = LOCAL_TRACKS[idx] || LOCAL_TRACKS[0];
    try {
      const res = await fetch(url, { cache: 'force-cache' });
      const blob = await res.blob();
      if (bgm.src && bgm.src.startsWith('blob:')) URL.revokeObjectURL(bgm.src);
      bgm.src = URL.createObjectURL(blob);
    } catch {
      bgm.src = url;
    }
    localBlobReady = true;
  };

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
  bgm.addEventListener('playing', applyMp3Seek);

  bgm.addEventListener('ended', async () => {
    if (LOCAL_TRACKS.length > 1) {
      trackIdx = (trackIdx + 1) % LOCAL_TRACKS.length;
      pendingMp3Seek = 0;
      await loadLocalBlob(trackIdx);
      if (musicOn) bgm.play().catch(() => {});
    }
  });

  // Sauvegarde régulière de la piste et de la seconde exacte
  const saveProgress = () => {
    try {
      if (!useLocal && player && ytReady) {
        const idx = player.getPlaylistIndex();
        const t = player.getCurrentTime();
        if (typeof idx === 'number' && idx >= 0) sessionStorage.setItem('galsen_yt_idx', String(idx));
        if (typeof t === 'number' && t > 0) sessionStorage.setItem('galsen_yt_time', String(t));
      }
      if (useLocal && bgm.currentTime > 0) {
        sessionStorage.setItem('galsen_mp3_idx', String(trackIdx));
        sessionStorage.setItem('galsen_mp3_time', String(bgm.currentTime));
      }
    } catch {}
  };

  setInterval(() => { if (musicOn) saveProgress(); }, 400);
  window.addEventListener('pagehide', saveProgress);
  window.addEventListener('beforeunload', saveProgress);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') saveProgress();
  });

  const startLocalFallback = async () => {
    if (useLocal) return;
    useLocal = true;
    try { if (player && ytReady) player.stopVideo(); } catch {}
    if (!localBlobReady) await loadLocalBlob(trackIdx);
    applyMp3Seek();
    if (musicOn) bgm.play().catch(() => {});
  };

  const syncBgm = async () => {
    if (!musicOn) {
      saveProgress();
      bgm.pause();
      try { if (player && ytReady) player.pauseVideo(); } catch {}
      return;
    }
    if (useLocal) {
      if (!localBlobReady) await loadLocalBlob(trackIdx);
      applyMp3Seek();
      bgm.play().catch(() => {});
    } else if (player && ytReady) {
      bgm.pause();
      try {
        player.unMute();
        player.setVolume(30);
        player.playVideo();
      } catch {
        startLocalFallback();
      }
    }
  };

  const unlock = async () => {
    if (!musicOn) return;
    if (useLocal) {
      if (!localBlobReady) await loadLocalBlob(trackIdx);
      applyMp3Seek();
      if (bgm.paused) bgm.play().catch(() => {});
    } else if (player && ytReady) {
      try {
        player.unMute();
        player.setVolume(30);
        if (player.getPlayerState() !== 1) player.playVideo();
      } catch {
        startLocalFallback();
      }
    }
  };
  window.addEventListener('pointerdown', unlock, { passive: true });
  window.addEventListener('keydown', unlock, { passive: true });

  const initYouTube = () => {
    if (!PLAYLIST_ID || navigator.onLine === false) {
      startLocalFallback();
      return;
    }
    if (document.getElementById('galsen-yt-bgm')) return;

    const host = document.createElement('div');
    host.style.cssText = 'position:fixed;width:200px;height:200px;opacity:0.01;pointer-events:none;bottom:0;right:0;z-index:-1';
    host.innerHTML = '<div id="galsen-yt-bgm"></div>';
    document.body.appendChild(host);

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
          loop: 1,
          playsinline: 1,
          rel: 0,
          origin: location.origin
        },
        events: {
          onReady: e => {
            ytReady = true;
            e.target.unMute();
            e.target.setVolume(30);
            e.target.setLoop(true);
            if (savedYtIdx !== null && savedYtIdx >= 0) {
              const cfg = {
                list: PLAYLIST_ID,
                listType: 'playlist',
                index: savedYtIdx,
                startSeconds: Math.floor(savedYtTime)
              };
              if (musicOn) e.target.loadPlaylist(cfg);
              else e.target.cuePlaylist(cfg);
            } else {
              e.target.setShuffle(true);
              if (musicOn) e.target.playVideo();
            }
          },
          onStateChange: e => {
            if (e.data === 1) {
              errStreak = 0;
              useLocal = false;
              bgm.pause();
              try { e.target.unMute(); e.target.setVolume(30); } catch {}
              // Force le saut à la seconde exacte sauvegardée avant le chargement
              if (pendingYtSeek > 1) {
                const targetSec = pendingYtSeek;
                pendingYtSeek = 0;
                try {
                  if (Math.abs((e.target.getCurrentTime() || 0) - targetSec) > 2) {
                    e.target.seekTo(targetSec, true);
                  }
                } catch {}
              }
              saveProgress();
            }
          },
          onError: e => {
            const code = Number(e && e.data);
            if (code === 2 || code === 100) {
              startLocalFallback();
              return;
            }
            errStreak++;
            if (errStreak <= 5 && player && ytReady) {
              try { player.nextVideo(); return; } catch {}
            }
            startLocalFallback();
          }
        }
      });
    };

    const tag = document.createElement('script');
    tag.src = 'https://www.youtube.com/iframe_api';
    tag.onerror = () => startLocalFallback();
    document.head.appendChild(tag);
  };

  // Bruitages de pions en bois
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

  // Navigation sans rechargement pour garder la musique continue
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
      const res = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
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

  const svg = d => `<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;margin-right:4px">${d}</svg>`;
  const ICONS = {
    musicOn: svg('<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>'),
    musicOff: svg('<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/><line x1="2" y1="2" x2="22" y2="22"/>'),
    next: svg('<polygon points="5 4 15 12 5 20 5 4"/><line x1="19" y1="5" x2="19" y2="19"/>'),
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
    nextBtn.title = 'Morceau suivant';
    nextBtn.style.marginLeft = '4px';
    nextBtn.onclick = async ev => {
      ev.preventDefault();
      if (!useLocal && player && ytReady) {
        try { player.nextVideo(); return; } catch {}
      }
      trackIdx = (trackIdx + 1) % LOCAL_TRACKS.length;
      pendingMp3Seek = 0;
      await loadLocalBlob(trackIdx);
      if (musicOn) bgm.play().catch(() => {});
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
