(() => {
  const cfg = window.GALSEN_PUSH || {};
  const key64 = s => {
    const raw = atob((s + '='.repeat((4 - (s.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map(c => c.charCodeAt(0)));
  };

  G.push = {
    supported: () => !!cfg.key && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,

    async current() {
      if (!this.supported()) return null;
      const reg = await navigator.serviceWorker.getRegistration('/');
      return reg ? reg.pushManager.getSubscription() : null;
    },

    async enable() {
      if (!this.supported()) throw new Error('Notifications non prises en charge ici (sur iPhone, ajoutez d’abord le site à l’écran d’accueil).');
      if ((await Notification.requestPermission()) !== 'granted') throw new Error('Autorisation refusée : modifiez-la dans les réglages du navigateur.');
      const reg = await navigator.serviceWorker.register('/sw.js');
      await navigator.serviceWorker.ready;
      const sub = (await reg.pushManager.getSubscription()) || await reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: key64(cfg.key)});
      const j = sub.toJSON();
      const r = await G.api('/push/subscribe', {method: 'POST', body: {endpoint: j.endpoint, keys: j.keys}});
      if (!r.ok) throw new Error(G.errText(r));
    },

    async disable() {
      const sub = await this.current();
      if (!sub) return;
      await G.api('/push/unsubscribe', {method: 'POST', body: {endpoint: sub.endpoint}});
      await sub.unsubscribe();
    },
  };
})();
