(() => {
  if (!window.G || !G.api || G._loadbar) return;
  G._loadbar = true;
  const st = document.createElement('style');
  st.textContent = '#lbar{position:fixed;left:0;right:0;top:0;height:3px;z-index:2600;overflow:hidden;pointer-events:none;opacity:0;transition:opacity .2s}'
    + '#lbar.on{opacity:1}#lbar i{display:block;height:100%;width:40%;background:linear-gradient(90deg,transparent,#f2c14e,transparent);animation:lbar 1.1s ease-in-out infinite}'
    + '@keyframes lbar{from{transform:translateX(-100%)}to{transform:translateX(250%)}}'
    + '@media (prefers-reduced-motion:reduce){#lbar i{animation:none;width:100%;opacity:.7}}';
  document.head.appendChild(st);
  const bar = document.createElement('div');
  bar.id = 'lbar'; bar.setAttribute('aria-hidden', 'true'); bar.innerHTML = '<i></i>';
  document.body.appendChild(bar);

  let n = 0, show = null, slow = null, warned = false;
  const start = () => {
    if (n++ > 0) return;
    show = setTimeout(() => bar.classList.add('on'), 400);
    slow = setTimeout(() => { if (!warned) { warned = true; G.toast('Le serveur met du temps à répondre…'); } }, 8000);
  };
  const stop = () => {
    if (--n > 0) return;
    n = 0; clearTimeout(show); clearTimeout(slow); bar.classList.remove('on');
  };

  const orig = G.api;
  G.api = async (path, o) => {
    start();
    try { return await orig(path, o); } finally { stop(); }
  };
})();
