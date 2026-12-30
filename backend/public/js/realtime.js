(() => {
  const parse = s => { try { return JSON.parse(s); } catch { return s; } };

  /* Client minimal du protocole Pusher/Reverb : connexion, abonnement à un canal de présence, événements. */
  G.Realtime = class {
    constructor(channel, handlers) {
      this.name = /^(private|presence)-/.test(channel) ? channel : 'presence-' + channel;
      this.h = handlers || {};
      this.ws = null;
      this.socketId = null;
      this.retry = 0;
      this.stopped = false;
      this.timer = null;
      this.members = new Set();
      this.alive = false;
    }

    start() {
      const c = window.GALSEN_WS || {};
      if (!c.key || !c.port || !('WebSocket' in window)) return false;
      this.open(c);
      return true;
    }

    stop() {
      this.stopped = true;
      clearTimeout(this.timer);
      if (this.ws) this.ws.close();
      this.setAlive(false);
    }

    open(c) {
      const scheme = location.protocol === 'https:' || c.scheme === 'https' ? 'wss' : 'ws';
      let ws;
      try {
        ws = new WebSocket(`${scheme}://${location.hostname}:${c.port}/app/${c.key}?protocol=7&client=galsen&version=1.0&flash=false`);
      } catch { return this.later(c); }
      this.ws = ws;
      ws.onmessage = e => this.onMessage(e.data);
      ws.onclose = () => { this.setAlive(false); this.members = new Set(); if (!this.stopped) this.later(c); };
      ws.onerror = () => { try { ws.close(); } catch {} };
    }

    later(c) {
      this.timer = setTimeout(() => this.open(c), Math.min(15000, 1000 * 2 ** Math.min(this.retry++, 4)));
    }

    send(o) { if (this.ws && this.ws.readyState === 1) this.ws.send(JSON.stringify(o)); }

    setAlive(v) {
      if (this.alive === v) return;
      this.alive = v;
      window.GALSEN_WS_OK = v;
      if (v) this.retry = 0;
      if (this.h.onAlive) this.h.onAlive(v);
    }

    async subscribe() {
      const r = await G.api('/broadcasting/auth', {method: 'POST', body: {socket_id: this.socketId, channel_name: this.name}});
      if (!r.ok || !r.data || !r.data.auth) return; // refus : on reste sur l'interrogation du serveur
      this.send({event: 'pusher:subscribe', data: {auth: r.data.auth, channel: this.name, channel_data: r.data.channel_data}});
    }

    onMessage(raw) {
      const m = parse(raw);
      if (!m || typeof m !== 'object') return;
      const data = typeof m.data === 'string' ? parse(m.data) : m.data;

      switch (m.event) {
        case 'pusher:connection_established':
          this.socketId = data.socket_id;
          this.subscribe();
          return;
        case 'pusher:ping':
          this.send({event: 'pusher:pong', data: {}});
          return;
        case 'pusher_internal:subscription_succeeded':
          this.members = new Set(Object.keys((data && data.presence && data.presence.hash) || {}).map(String));
          this.setAlive(true);
          if (this.h.onMembers) this.h.onMembers(new Set(this.members));
          return;
        case 'pusher_internal:member_added':
          this.members.add(String(data.user_id));
          if (this.h.onMembers) this.h.onMembers(new Set(this.members));
          return;
        case 'pusher_internal:member_removed':
          this.members.delete(String(data.user_id));
          if (this.h.onMembers) this.h.onMembers(new Set(this.members));
          return;
      }

      if (m.channel === this.name && typeof m.event === 'string' && !m.event.startsWith('pusher') && this.h.onEvent) {
        this.h.onEvent(m.event, data);
      }
    }
  };
})();
