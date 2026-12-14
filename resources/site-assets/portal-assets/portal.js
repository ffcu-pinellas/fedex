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

    /* ---- tabs (progressive enhancement; panels stay visible without JS) ---- */
    document.querySelectorAll('[data-tabs]').forEach(function (group) {
      var buttons = Array.prototype.slice.call(group.querySelectorAll('[data-tab-target]'));
      var panels = Array.prototype.slice.call(group.querySelectorAll('[data-tab]'));
      if (!buttons.length || !panels.length) return;
      var names = buttons.map(function (b) { return b.getAttribute('data-tab-target'); });

      function activate(name, focus) {
        if (names.indexOf(name) === -1) name = names[0];
        buttons.forEach(function (b) {
          var on = b.getAttribute('data-tab-target') === name;
          b.classList.toggle('active', on);
          b.setAttribute('aria-selected', on ? 'true' : 'false');
          b.tabIndex = on ? 0 : -1;
          if (on && focus) b.focus();
        });
        panels.forEach(function (p) {
          var on = p.getAttribute('data-tab') === name;
          p.classList.toggle('active', on);
          p.hidden = !on;
        });
      }

      group.classList.add('ready');
      var hash = window.location.hash.replace(/^#/, '');
      var initial = '';
      if (hash.indexOf('panel-') === 0) initial = hash.slice(6);
      else if (hash.indexOf('tab-') === 0) initial = hash.slice(4);
      activate(initial || names[0], false);

      buttons.forEach(function (b, i) {
        b.addEventListener('click', function () {
          var name = b.getAttribute('data-tab-target');
          activate(name, false);
          if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', '#panel-' + name);
          }
        });
        b.addEventListener('keydown', function (e) {
          var next = null;
          if (e.key === 'ArrowRight') next = (i + 1) % buttons.length;
          else if (e.key === 'ArrowLeft') next = (i - 1 + buttons.length) % buttons.length;
          else if (e.key === 'Home') next = 0;
          else if (e.key === 'End') next = buttons.length - 1;
          if (next !== null) {
            e.preventDefault();
            activate(buttons[next].getAttribute('data-tab-target'), true);
          }
        });
      });

      document.querySelectorAll('a[data-tab-link]').forEach(function (a) {
        if (a.closest('[data-tabs]') !== group) return;
        a.addEventListener('click', function () {
          activate(a.getAttribute('data-tab-link'), false);
        });
      });

      window.addEventListener('hashchange', function () {
        var h = window.location.hash.replace(/^#/, '');
        if (h.indexOf('panel-') === 0) activate(h.slice(6), false);
      });
    });

    /* ---- expiry countdown (approvals inbox) ------------------------- */
    var countdowns = document.querySelectorAll('[data-countdown][data-expires-at]');
    if (countdowns.length) {
      var formatLeft = function (ms) {
        if (ms <= 0) return null;
        var s = Math.floor(ms / 1000);
        var d = Math.floor(s / 86400); s -= d * 86400;
        var h = Math.floor(s / 3600); s -= h * 3600;
        var m = Math.floor(s / 60);
        if (d > 0) return d + 'd ' + h + 'h';
        if (h > 0) return h + 'h ' + m + 'm';
        return Math.max(1, m) + 'm';
      };
      var tickCountdowns = function () {
        var now = Date.now();
        countdowns.forEach(function (el) {
          var at = Date.parse(el.getAttribute('data-expires-at'));
          if (isNaN(at)) return;
          var left = formatLeft(at - now);
          var prefix = el.getAttribute('data-prefix') || '';
          var expired = el.getAttribute('data-expired-label') || 'Expired';
          if (left === null) {
            el.textContent = expired;
            el.classList.add('expired');
          } else {
            el.textContent = prefix + ' ' + left;
            el.classList.remove('expired');
          }
        });
      };
      tickCountdowns();
      setInterval(tickCountdowns, 30000);
    }
  });
})();
