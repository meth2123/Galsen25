(() => {
  const SUP = ['fr', 'en'];
  let lang = 'fr';
  try { lang = localStorage.getItem('galsen_lang') || (navigator.language || 'fr').slice(0, 2); } catch {}
  if (!SUP.includes(lang)) lang = 'fr';
  let dict = {};
  window.G = window.G || {};
  G.lang = lang;
  G.t = s => dict[s] || s;
  G.setLang = l => { try { localStorage.setItem('galsen_lang', l); } catch {} location.reload(); };
  G.i18nReady = (async () => {
    if (lang === 'fr') return;
    try { dict = await (await fetch('/lang/' + lang + '.json')).json(); } catch {}
    document.documentElement.lang = lang;
    document.querySelectorAll('[data-i18n]').forEach(el => { el.textContent = G.t(el.dataset.i18n); });
    document.querySelectorAll('[data-i18n-ph]').forEach(el => { el.placeholder = G.t(el.dataset.i18nPh); });
  })();
})();
