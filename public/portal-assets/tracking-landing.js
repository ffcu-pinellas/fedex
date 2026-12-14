/* ==========================================================================
   FedEx tracking landing + header form behaviour (v20261216).

   - Landing hero tabs, mobile tab select, TRACK button state and number
     normalisation (up to 30 comma/newline separated numbers). The landing
     hero is mounted into the scraped FedEx tracking shell.
   - Scraped FedEx header tracking / site-search forms are handled in the
     capture phase so they navigate locally (to /en-us/tracking.html or
     /portal/search) even if a mirror script or the bridge tries to intercept.
   - Simplified header/footer interactions (mega-menu dropdowns, mobile
     burger, search overlay) remain for the Blade fallback layout.

   Every search form is a plain GET to /portal/track, so the page works with
   JavaScript disabled; this file only enhances it.
   ========================================================================== */
(function () {
    'use strict';

    var doc = document;
    var MAX_NUMBERS = 30;
    var SELECTED_TAB = 'number';

    function each(list, fn) {
        Array.prototype.forEach.call(list || [], fn);
    }
    function closest(el, selector) {
        if (!el || !el.closest) { return null; }
        return el.closest(selector);
    }
    function isEditable(el) {
        if (!el) { return false; }
        var tag = (el.tagName || '').toLowerCase();
        return tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable;
    }

    /* ------------------------------------------------------------------ *
     * Landing hero
     * ------------------------------------------------------------------ */

    function splitNumbers(value) {
        var seen = {};
        var out = [];
        String(value || '').split(/[\s,;]+/).forEach(function (part) {
            var number = part.replace(/[\s-]+/g, '').toUpperCase();
            if (!number || seen[number]) { return; }
            seen[number] = true;
            out.push(number);
        });
        return out.slice(0, MAX_NUMBERS);
    }

    function landingRoot() {
        return doc.querySelector('.trk-landing');
    }

    function setSubmitReady(form) {
        var submit = form.querySelector('[data-trk-submit]');
        if (!submit) { return; }
        var required = form.querySelectorAll('[required]');
        var filled = false;
        each(required, function (field) {
            if (String(field.value || '').trim() !== '') { filled = true; }
        });
        submit.classList.toggle('is-ready', filled);
    }

    function activateTab(name) {
        var root = landingRoot();
        if (!root || name === 'pod') { return; }
        var found = false;
        each(root.querySelectorAll('[data-trk-panel]'), function (panel) {
            if (panel.getAttribute('data-trk-panel') === name) { found = true; }
        });
        if (!found) { return; }
        SELECTED_TAB = name;

        each(root.querySelectorAll('[data-trk-tab]'), function (tab) {
            var active = tab.getAttribute('data-trk-tab') === name;
            if (tab.tagName === 'A') { return; }
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.setAttribute('tabindex', active ? '0' : '-1');
        });
        each(root.querySelectorAll('[data-trk-panel]'), function (panel) {
            var active = panel.getAttribute('data-trk-panel') === name;
            panel.hidden = !active;
            panel.classList.toggle('is-active', active);
        });

        var select = root.querySelector('[data-trk-tab-select]');
        if (select && select.value !== name) { select.value = name; }
    }

    function initLanding() {
        var root = landingRoot();
        if (!root) { return; }

        var tabs = root.querySelectorAll('[data-trk-tab]');
        each(tabs, function (tab) {
            tab.addEventListener('click', function (event) {
                // "Obtain proof of delivery" is a real link to /portal/support.
                if (tab.tagName === 'A') { return; }
                event.preventDefault();
                activateTab(tab.getAttribute('data-trk-tab'));
            });
        });

        // Keyboard support for the desktop tablist.
        var list = root.querySelector('[role="tablist"]');
        if (list) {
            list.addEventListener('keydown', function (event) {
                var key = event.key;
                if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(key) === -1) { return; }
                var buttons = Array.prototype.slice.call(list.querySelectorAll('button[data-trk-tab]'));
                if (!buttons.length) { return; }
                var index = -1;
                each(buttons, function (button, i) {
                    if (button.getAttribute('data-trk-tab') === SELECTED_TAB) { index = i; }
                });
                if (index === -1) { index = 0; }
                if (key === 'ArrowLeft') { index = (index - 1 + buttons.length) % buttons.length; }
                if (key === 'ArrowRight') { index = (index + 1) % buttons.length; }
                if (key === 'Home') { index = 0; }
                if (key === 'End') { index = buttons.length - 1; }
                var next = buttons[index];
                event.preventDefault();
                activateTab(next.getAttribute('data-trk-tab'));
                next.focus();
            });
        }

        var select = root.querySelector('[data-trk-tab-select]');
        if (select) {
            select.addEventListener('change', function () {
                if (select.value === 'pod') {
                    window.location.href = '/portal/support';
                    return;
                }
                activateTab(select.value);
            });
        }

        each(root.querySelectorAll('[data-trk-landing-form]'), function (form) {
            each(form.querySelectorAll('input, textarea, select'), function (field) {
                field.addEventListener('input', function () { setSubmitReady(form); });
                field.addEventListener('change', function () { setSubmitReady(form); });
            });
            setSubmitReady(form);

            form.addEventListener('submit', function (event) {
                var kind = form.getAttribute('data-trk-landing-form');
                if (kind === 'number') {
                    var numbers = splitNumbers(form.querySelector('[data-trk-numbers]') ? form.querySelector('[data-trk-numbers]').value : '');
                    var field = form.querySelector('[data-trk-numbers]');
                    if (!numbers.length) {
                        event.preventDefault();
                        if (field) { field.focus(); }
                        return;
                    }
                    if (field) { field.value = numbers.join(','); }
                    // Native GET submits the normalised comma-separated value.
                } else {
                    var required = form.querySelectorAll('[required]');
                    var filled = false;
                    each(required, function (f) {
                        if (String(f.value || '').trim() !== '') { filled = true; }
                    });
                    if (!filled) {
                        event.preventDefault();
                        var first = form.querySelector('[required]');
                        if (first) { first.focus(); }
                    }
                }
            });
        });
    }

    /* ------------------------------------------------------------------ *
     * Simplified header (same chrome on landing + results)
     * ------------------------------------------------------------------ */

    function headerRoot() {
        return doc.querySelector('.fdx-simplified-header-footer.fdx-simplified-header');
    }

    function closeAllMenus(header) {
        each(header.querySelectorAll('.fdx-sjson-c-nav__main__menu__item.is-active'), function (item) {
            item.classList.remove('is-active');
            var button = item.querySelector(':scope > .fdx-sjson-c-nav__main__menu__item__link');
            if (button) { button.setAttribute('aria-expanded', 'false'); }
        });
    }

    function closeMobileMenu(header) {
        var menu = header.querySelector('#js-menu-left');
        var overlay = header.querySelector('#js-overlay');
        var burger = header.querySelector('#menu-shell');
        if (menu) { menu.classList.remove('is-active'); }
        if (overlay) { overlay.classList.remove('is-active'); }
        if (burger) { burger.setAttribute('aria-expanded', 'false'); }
        closeAllMenus(header);
    }

    function closeSearch(header) {
        var block = header.querySelector('#js-search-block');
        var buttons = header.querySelectorAll('.js-btn-search');
        if (block) { block.classList.remove('is-active'); }
        each(buttons, function (button) { button.setAttribute('aria-expanded', 'false'); });
    }

    function openSearch(header) {
        var block = header.querySelector('#js-search-block');
        var buttons = header.querySelectorAll('.js-btn-search');
        if (!block) { return; }
        closeMobileMenu(header);
        closeAllMenus(header);
        block.classList.add('is-active');
        each(buttons, function (button) { button.setAttribute('aria-expanded', 'true'); });
        var field = block.querySelector('.js-searchfield');
        if (field) {
            window.setTimeout(function () { field.focus(); }, 30);
        }
    }

    function initHeader() {
        var header = headerRoot();
        if (!header) { return; }

        // Capture-phase clicks keep us in control of the SHF controls even if
        // a mirrored script attaches to the same nodes (the AEM shell scripts
        // are still loaded on the landing page).
        doc.addEventListener('click', function (event) {
            var target = event.target;
            if (!target || !target.closest) { return; }
            if (!closest(target, '.fdx-simplified-header-footer.fdx-simplified-header')) {
                if (!closest(target, '#js-overlay')) {
                    closeAllMenus(header);
                    closeSearch(header);
                }
                return;
            }

            var searchButton = closest(target, '.js-btn-search');
            if (searchButton && header.contains(searchButton)) {
                event.preventDefault();
                event.stopPropagation();
                closeAllMenus(header);
                var block = header.querySelector('#js-search-block');
                if (block && block.classList.contains('is-active')) {
                    closeSearch(header);
                } else {
                    openSearch(header);
                }
                return;
            }

            var closeButton = closest(target, '.js-btn-close');
            if (closeButton && header.contains(closeButton)) {
                event.preventDefault();
                event.stopPropagation();
                closeSearch(header);
                return;
            }

            var burger = closest(target, '#menu-shell');
            if (burger && header.contains(burger)) {
                event.preventDefault();
                event.stopPropagation();
                closeSearch(header);
                var menu = header.querySelector('#js-menu-left');
                var overlay = header.querySelector('#js-overlay');
                var open = menu && !menu.classList.contains('is-active');
                if (menu) { menu.classList.toggle('is-active', open); }
                if (overlay) { overlay.classList.toggle('is-active', open); }
                burger.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open) { closeAllMenus(header); }
                return;
            }

            var overlay = closest(target, '#js-overlay');
            if (overlay && header.contains(overlay)) {
                event.preventDefault();
                closeMobileMenu(header);
                closeSearch(header);
                return;
            }

            var link = closest(target, '.fdx-sjson-c-nav__main__menu__item__link--has-submenu');
            if (link && header.contains(link)) {
                var item = closest(link, '.fdx-sjson-c-nav__main__menu__item');
                if (item) {
                    event.preventDefault();
                    event.stopPropagation();
                    var wasOpen = item.classList.contains('is-active');
                    closeAllMenus(header);
                    if (!wasOpen) {
                        item.classList.add('is-active');
                        link.setAttribute('aria-expanded', 'true');
                    }
                }
            }
        }, true);

        doc.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' || event.key === 'Esc') {
                closeAllMenus(header);
                closeSearch(header);
                closeMobileMenu(header);
            }
        });
    }

    /* ------------------------------------------------------------------ *
     * Header forms: always navigate locally, capture phase.
     * ------------------------------------------------------------------ */

    doc.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.id) { return; }

        if (form.id === 'HeaderTrackingModule') {
            event.preventDefault();
            event.stopPropagation();
            var input = form.querySelector('input[name="number"]');
            var raw = input ? input.value : '';
            var numbers = splitNumbers(raw);
            if (!numbers.length) {
                if (input) { input.focus(); }
                return;
            }
            window.location.href = '/en-us/tracking.html?number=' + encodeURIComponent(numbers.join(','));
            return;
        }

        if (form.id === 'fxg-search-header') {
            event.preventDefault();
            event.stopPropagation();
            var field = form.querySelector('.js-searchfield');
            var q = field ? String(field.value || '').trim() : '';
            if (!q) {
                if (field) { field.focus(); }
                return;
            }
            window.location.href = '/portal/search?q=' + encodeURIComponent(q);
        }
    }, true);

    function ready(fn) {
        if (doc.readyState === 'loading') {
            doc.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    ready(function () {
        try { initHeader(); } catch (error) { /* keep the page usable */ }
        try { initLanding(); } catch (error) { /* keep the page usable */ }
    });
})();
