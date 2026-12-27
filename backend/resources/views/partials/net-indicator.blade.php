<div id="galsen-net-pill" role="status" aria-live="polite" style="display:none;position:fixed;top:12px;left:50%;transform:translateX(-50%);z-index:9999;align-items:center;gap:8px;padding:7px 14px;border-radius:999px;background:#0b221a;border:1px solid #c8a24a;color:#eef3ee;font:600 12px/1.2 system-ui,-apple-system,sans-serif;box-shadow:0 6px 20px rgba(0,0,0,.35);pointer-events:none;">
  <span style="width:12px;height:12px;border-radius:50%;border:2px solid rgba(242,193,78,.25);border-top-color:#f2c14e;animation:galsenNetSpin .8s linear infinite;flex-shrink:0;"></span>
  <span id="galsen-net-text">Connexion perdue, reconnexion...</span>
</div>
<style>
@keyframes galsenNetSpin { to { transform: rotate(360deg); } }
</style>
<script>
(function () {
  var pill = document.getElementById('galsen-net-pill');
  var label = document.getElementById('galsen-net-text');
  if (!pill || !label) return;

  var activeFailures = 0;
  var hideTimer = null;

  function showIndicator(msg) {
    if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
    label.textContent = msg || 'Connexion perdue, reconnexion...';
    pill.style.display = 'inline-flex';
  }

  function hideIndicator() {
    if (activeFailures > 0 || !navigator.onLine) return;
    hideTimer = setTimeout(function () {
      if (activeFailures === 0 && navigator.onLine) {
        pill.style.display = 'none';
      }
    }, 500);
  }

  function checkServerReachable() {
    if (!navigator.onLine) {
      showIndicator('Connexion perdue, reconnexion...');
      return;
    }
    var ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var t = ctrl ? setTimeout(function () { ctrl.abort(); }, 3000) : null;
    fetch('/?net_check=' + Date.now(), {
      method: 'HEAD',
      cache: 'no-store',
      signal: ctrl ? ctrl.signal : undefined
    }).then(function () {
      if (t) clearTimeout(t);
      activeFailures = 0;
      hideIndicator();
    }).catch(function () {
      if (t) clearTimeout(t);
      showIndicator('Reconnexion au serveur...');
    });
  }

  window.addEventListener('offline', function () {
    showIndicator('Connexion perdue, reconnexion...');
  });

  window.addEventListener('online', function () {
    showIndicator('Reconnexion en cours...');
    checkServerReachable();
  });

  // Intercepter les échecs réseau sur fetch() sans couper la page
  if (typeof window.fetch === 'function') {
    var origFetch = window.fetch.bind(window);
    window.fetch = function (input, init) {
      return origFetch(input, init).then(function (res) {
        if (activeFailures > 0) {
          activeFailures = Math.max(0, activeFailures - 1);
          if (activeFailures === 0) hideIndicator();
        }
        return res;
      }).catch(function (err) {
        if (!navigator.onLine || (err && err.name !== 'AbortError')) {
          activeFailures++;
          showIndicator('Reconnexion en cours...');
        }
        throw err;
      });
    };
  }

  // Intercepter les échecs réseau sur XMLHttpRequest (ex. jQuery / AJAX classiques)
  if (window.XMLHttpRequest && window.XMLHttpRequest.prototype) {
    var origOpen = window.XMLHttpRequest.prototype.open;
    var origSend = window.XMLHttpRequest.prototype.send;
    window.XMLHttpRequest.prototype.open = function () {
      this._galsenTrack = true;
      return origOpen.apply(this, arguments);
    };
    window.XMLHttpRequest.prototype.send = function () {
      var xhr = this;
      if (xhr._galsenTrack) {
        xhr.addEventListener('error', function () {
          activeFailures++;
          showIndicator('Reconnexion en cours...');
        });
        xhr.addEventListener('load', function () {
          if (activeFailures > 0) {
            activeFailures = Math.max(0, activeFailures - 1);
            if (activeFailures === 0) hideIndicator();
          }
        });
      }
      return origSend.apply(this, arguments);
    };
  }

  if (!navigator.onLine) {
    showIndicator('Connexion perdue, reconnexion...');
  }

  setInterval(function () {
    if (!navigator.onLine || activeFailures > 0) {
      checkServerReachable();
    }
  }, 3000);
})();
</script>
