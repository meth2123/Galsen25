(() => {
  if (window.Capacitor && Capacitor.isNativePlatform && Capacitor.isNativePlatform()) return;
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  if (standalone) return;
  let ev = null;
  const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
  const add = () => {
    const f = document.querySelector('.foot');
    if (!f || document.getElementById('pwaInstall')) return;
    const a = document.createElement('a');
    a.id = 'pwaInstall'; a.href = '#'; a.textContent = 'Installer l’application';
    a.onclick = async e => {
      e.preventDefault();
      if (ev) { ev.prompt(); await ev.userChoice; ev = null; a.remove(); }
      else if (ios) G.toast('Sur iPhone : touchez Partager, puis « Sur l’écran d’accueil ».');
    };
    f.append(' · ', a);
  };
  window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); ev = e; add(); });
  window.addEventListener('appinstalled', () => { const a = document.getElementById('pwaInstall'); if (a) a.remove(); });
  if (ios) document.addEventListener('DOMContentLoaded', add);
})();
