/* Portal shell behaviour: mobile drawer, responsive tables, flash messages.
   Loaded by layouts/portal.blade.php on every authenticated page. */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    /* ---- mobile navigation drawer ---------------------------------- */
    var sidebar = document.getElementById('portal-sidebar');
    var toggle = document.getElementById('portal-nav-toggle');
    var overlay = document.getElementById('portal-nav-overlay');

    function closeNav() {
      if (!sidebar) return;
      sidebar.classList.remove('open');
      if (overlay) overlay.classList.remove('open');
      document.body.classList.remove('nav-open');
      if (toggle) toggle.setAttribute('aria-expanded', 'false');
    }

    function openNav() {
      if (!sidebar) return;
      sidebar.classList.add('open');
      if (overlay) overlay.classList.add('open');
      document.body.classList.add('nav-open');
      if (toggle) toggle.setAttribute('aria-expanded', 'true');
      var first = sidebar.querySelector('a');
      if (first) first.focus();
    }

    if (toggle && sidebar) {
      toggle.addEventListener('click', function () {
        if (sidebar.classList.contains('open')) closeNav();
        else openNav();
      });
    }
    if (overlay) overlay.addEventListener('click', closeNav);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeNav();
    });
    if (sidebar) {
      sidebar.addEventListener('click', function (e) {
        if (e.target && e.target.tagName === 'A' && window.innerWidth <= 1024) closeNav();
      });
    }
    window.addEventListener('resize', function () {
      if (window.innerWidth > 1024) closeNav();
    });

    /* ---- active navigation + a11y ---------------------------------- */
    var path = window.location.pathname.replace(/\/+$/, '') || '/';
    document.querySelectorAll('#portal-sidebar a[href]').forEach(function (a) {
      var href = a.getAttribute('href');
      if (!href || href.charAt(0) !== '/') return;
      var clean = href.replace(/\/+$/, '') || '/';
      if (clean !== '/' && (path === clean || path.indexOf(clean + '/') === 0) &&
          !a.classList.contains('active')) {
        a.classList.add('active');
        a.setAttribute('aria-current', 'page');
      }
    });

    /* ---- responsive data tables ------------------------------------ */
    document.querySelectorAll('.main table.tbl, .main table').forEach(function (table) {
      if (table.parentElement && table.parentElement.classList.contains('table-scroll')) return;
      var wrap = document.createElement('div');
      wrap.className = 'table-scroll';
      table.parentNode.insertBefore(wrap, table);
      wrap.appendChild(table);
    });

    /* ---- flash messages: roles + dismiss --------------------------- */
    document.querySelectorAll('.flash-ok, .flash-err, .flash-info').forEach(function (el) {
      if (el.dataset.enhanced) return;
      el.dataset.enhanced = '1';
      if (el.classList.contains('flash-ok')) el.setAttribute('role', 'status');
      if (el.classList.contains('flash-err')) el.setAttribute('role', 'alert');
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'flash-close';
      btn.setAttribute('aria-label', 'Dismiss message');
      btn.innerHTML = '&times;';
      btn.addEventListener('click', function () { el.remove(); });
      el.appendChild(btn);
    });

    /* ---- live clock ------------------------------------------------- */
    var clock = document.getElementById('portal-clock');
    if (clock) {
      var locale = document.documentElement.lang || 'en-US';
      function tick() {
        try {
          clock.textContent = new Date().toLocaleString(locale, {
            weekday: 'short', month: 'short', day: 'numeric',
            hour: 'numeric', minute: '2-digit'
          });
        } catch (e) { clock.textContent = new Date().toLocaleString(); }
      }
      tick();
      setInterval(tick, 30000);
    }

    /* ---- destructive-action confirmation --------------------------- */
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (!window.confirm(form.getAttribute('data-confirm'))) e.preventDefault();
      });
    });
  });
})();
