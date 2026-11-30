(async () => {
  const cap = window.Capacitor;
  if (!cap || typeof cap.isNativePlatform !== 'function' || !cap.isNativePlatform()) return;
  const Push = cap.Plugins && cap.Plugins.PushNotifications;
  if (!Push) return;

  const me = await G.loadMe();
  if (!me) return;

  try {
    let perm = await Push.checkPermissions();
    if (perm.receive === 'prompt' || perm.receive === 'prompt-with-rationale') {
      perm = await Push.requestPermissions();
    }
    if (perm.receive !== 'granted') return;

    Push.addListener('registration', async (token) => {
      if (!token || !token.value) return;
      const platform = typeof cap.getPlatform === 'function' ? cap.getPlatform() : 'android';
      await G.api('/push/device', {
        method: 'POST',
        body: { token: token.value, platform: platform === 'ios' ? 'ios' : 'android' },
      });
    });

    Push.addListener('pushNotificationReceived', (notif) => {
      if (notif && (notif.title || notif.body)) {
        G.toast((notif.title ? notif.title + ' — ' : '') + (notif.body || ''));
      }
    });

    Push.addListener('pushNotificationActionPerformed', (action) => {
      const url = action && action.notification && action.notification.data && action.notification.data.url;
      if (url && typeof url === 'string' && url.startsWith('/')) location.href = url;
    });

    await Push.register();
  } catch (e) {}
})();
