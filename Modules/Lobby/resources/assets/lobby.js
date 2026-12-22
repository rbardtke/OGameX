// Lobby start page: Log in / Register tabs without a reload, the phone menu, and the legal / rules texts in a dialog.
// Everything works without this script: the tabs are links to /login and /register, the texts open as pages.
(function () {
  'use strict';

  var card = document.querySelector('.card[data-tab]');
  if (card) {
    var tabs = { login: document.getElementById('tabLogin'), register: document.getElementById('tabRegister') };
    var panes = { login: document.getElementById('paneLogin'), register: document.getElementById('paneRegister') };
    var show = function (name, push) {
      Object.keys(tabs).forEach(function (key) {
        var on = key === name;
        tabs[key].classList.toggle('on', on);
        tabs[key].setAttribute('aria-selected', on ? 'true' : 'false');
        panes[key].hidden = !on;
      });
      card.setAttribute('data-tab', name);
      if (push && window.history && history.pushState) {
        history.pushState({ lobbyTab: name }, '', tabs[name].getAttribute('href'));
      }
      var first = panes[name].querySelector('input:not([type=hidden])');
      if (first && push) first.focus();
    };
    Object.keys(tabs).forEach(function (key) {
      tabs[key].addEventListener('click', function (e) {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;
        e.preventDefault();
        if (card.getAttribute('data-tab') !== key) show(key, true);
      });
    });
    window.addEventListener('popstate', function (e) {
      var name = e.state && e.state.lobbyTab ? e.state.lobbyTab : (location.pathname.indexOf('/register') === 0 ? 'register' : 'login');
      show(name, false);
    });
  }

  var menu = document.querySelector('.bar .menu');
  var nav = document.getElementById('lobbyNav');
  if (menu && nav) {
    menu.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      menu.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    nav.addEventListener('click', function (e) {
      if (e.target.tagName === 'A') {
        nav.classList.remove('open');
        menu.setAttribute('aria-expanded', 'false');
      }
    });
  }

  var dialog = document.getElementById('lobbyDialog');
  if (dialog && typeof dialog.showModal === 'function' && window.fetch) {
    var content = dialog.querySelector('.content');
    document.addEventListener('click', function (e) {
      var link = e.target.closest ? e.target.closest('a[data-lobby-dialog]') : null;
      if (!link || e.metaKey || e.ctrlKey || e.shiftKey) return;
      e.preventDefault();
      content.textContent = '…';
      dialog.showModal();
      fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.text() : Promise.reject(r.status); })
        .then(function (html) {
          // The texts are the server's own rules and legal pages; drop any scripts they carry.
          var doc = new DOMParser().parseFromString(html, 'text/html');
          doc.querySelectorAll('script').forEach(function (s) { s.remove(); });
          content.innerHTML = doc.body.innerHTML;
          content.scrollTop = 0;
        })
        .catch(function () { window.location.href = link.href; });
    });
    dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
  }

  // The 3D background (space.js, ~150 KB) loads only after the page is ready and only where WebGL2 works;
  // until then, and without it, the page keeps its plain gradient.
  var space = document.getElementById('space');
  if (space && space.getAttribute('data-src')) {
    var loadSpace = function () {
      var probe = document.createElement('canvas'), ok = false;
      try { ok = !!(window.WebGL2RenderingContext && probe.getContext('webgl2')); } catch (e) { ok = false; }
      window.OGX_SCENE_LOADER = { webgl2: ok, requestedAtMs: Math.round(window.performance ? performance.now() : 0) };
      if (!ok) return;
      var script = document.createElement('script');
      script.src = space.getAttribute('data-src');
      script.async = true;
      document.body.appendChild(script);
    };
    var later = function () { window.setTimeout(loadSpace, 50); };
    if (document.readyState === 'complete') later();
    else window.addEventListener('load', later);
  }
})();
