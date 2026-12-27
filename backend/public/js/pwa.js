(() => {
  if (window.Capacitor && Capacitor.isNativePlatform && Capacitor.isNativePlatform()) return;
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  if (standalone) return;
  const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const SHARE = '<svg viewBox="0 0 24 24" width="22" height="22" style="vertical-align:-5px" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M8 7l4-4 4 4M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg>';
  let ev = null, bannerOn = false;

  function guide() {
    const o = document.createElement('div');
    o.style.cssText = 'position:fixed;inset:0;z-index:3000;background:#000c;display:grid;place-items:end center;padding:12px';
    o.innerHTML = '<div class="card" style="max-width:420px;width:100%;margin:0 0 calc(10px + env(safe-area-inset-bottom))"><h2 style="margin-top:0">Installer GALSEN 25</h2>'
      + '<ol style="padding-left:1.2em;line-height:1.9;margin:0 0 12px"><li>Touchez <b>Partager</b> ' + SHARE + ' dans la barre de Safari.</li>'
      + '<li>Faites défiler, touchez <b>Sur l’écran d’accueil</b>.</li><li>Touchez <b>Ajouter</b>.</li></ol>'
      + '<p class="hint" style="margin:0 0 12px">Apple n’autorise pas l’installation en un seul toucher. Si le bouton Partager est absent, ouvrez cette page dans Safari.</p>'
      + '<button class="btn btn-full" type="button">J’ai compris</button></div>';
    o.onclick = e => { if (e.target === o || e.target.closest('button')) o.remove(); };
    document.body.appendChild(o);
  }
  async function install() {
    if (ev) { ev.prompt(); await ev.userChoice; ev = null; clean(); } else if (ios) guide();
  }
  function clean() { ['pwaInstall', 'pwaBanner'].forEach(i => { const x = document.getElementById(i); if (x) x.remove(); }); }

  function footLink() {
    const f = document.querySelector('.foot');
    if (!f || document.getElementById('pwaInstall')) return;
    const a = document.createElement('a');
    a.id = 'pwaInstall'; a.href = '#'; a.textContent = 'Installer l’application';
    a.onclick = e => { e.preventDefault(); install(); };
    f.append(' · ', a);
  }
  function banner() {
    if (bannerOn || document.getElementById('pwaBanner')) return;
    try { if (Date.now() - (+localStorage.getItem('galsen_pwa_hide') || 0) < 14 * 864e5) return; } catch {}
    bannerOn = true;
    const b = document.createElement('div');
    b.id = 'pwaBanner';
    b.style.cssText = 'position:fixed;left:10px;right:10px;bottom:calc(76px + env(safe-area-inset-bottom));z-index:900;max-width:520px;margin:0 auto;display:flex;align-items:center;gap:10px;background:var(--panel,#0f3430);border:1px solid var(--gold,#d6ac4a);border-radius:14px;padding:10px 12px;box-shadow:0 6px 20px #000a';
    b.innerHTML = '<img src="/img/icon-192.png" alt="" width="40" height="40" style="border-radius:10px"><span style="flex:1;font-size:.92rem"><b>Installer GALSEN 25</b><br><small style="color:var(--mute,#8fb5ad)">Accès direct, plein écran</small></span><button class="btn sm" type="button" id="pwaGo">Installer</button><button class="lnk" type="button" id="pwaNo" aria-label="Fermer" style="color:var(--mute,#8fb5ad);font-size:1.3rem">×</button>';
    document.body.appendChild(b);
    b.querySelector('#pwaGo').onclick = install;
    b.querySelector('#pwaNo').onclick = () => { try { localStorage.setItem('galsen_pwa_hide', String(Date.now())); } catch {} b.remove(); };
  }

  window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); ev = e; footLink(); banner(); });
  window.addEventListener('appinstalled', clean);
  if (ios) document.addEventListener('DOMContentLoaded', () => { footLink(); setTimeout(banner, 2500); });
})();
