/* ==========================================================================
   FedEx public tracking helpers (v20261216).

   - "Local Scan Time" live local clock on the tracking-not-found page.
   - "Notify me" form: channel-aware required fields, mute unselected channel
     inputs, and enforce at least one channel + one event before submit.
   - Copy tracking number + share result actions (results hero, latest scan).
   - Local Scan Time popover closes on outside click / Escape.

   Loaded on every state of the scraped tracking shell (landing, results and
   not-found) and on the Blade fallback. Everything is progressive enhancement:
   all forms still work as plain POSTs and the page is readable without JS.
   ========================================================================== */
(function () {
    'use strict';

    var doc = document;
    var each = function (list, fn) { Array.prototype.forEach.call(list || [], fn); };

    /* ------------------------------------------------------------------ *
     * Local Scan Time clock
     * ------------------------------------------------------------------ */
    function formatLocalTime(date) {
        try {
            return new Intl.DateTimeFormat(undefined, {
                hour: 'numeric',
                minute: '2-digit',
                second: '2-digit'
            }).format(date);
        } catch (error) {
            var h = date.getHours();
            var m = String(date.getMinutes()).padStart(2, '0');
            var s = String(date.getSeconds()).padStart(2, '0');
            var suffix = h >= 12 ? 'PM' : 'AM';
            h = h % 12 || 12;
            return h + ':' + m + ':' + s + ' ' + suffix;
        }
    }

    function localZoneLabel() {
        try {
            var zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (zone) { return zone.replace(/_/g, ' ') + ' (your local time)'; }
        } catch (error) { /* ignore */ }
        return 'Your local time';
    }

    function initLocalClock() {
        var clocks = doc.querySelectorAll('[data-trk-local-clock]');
        if (!clocks.length) { return; }
        var zones = doc.querySelectorAll('[data-trk-local-zone]');
        var tick = function () {
            var text = formatLocalTime(new Date());
            each(clocks, function (node) { node.textContent = text; });
        };
        each(zones, function (node) { node.textContent = localZoneLabel(); });
        tick();
        window.setInterval(tick, 1000);
    }

    function initLocalTimePopover() {
        var details = doc.querySelectorAll('.trk-localtime, .trk-kebab');
        if (!details.length) { return; }
        doc.addEventListener('click', function (event) {
            each(details, function (item) {
                if (item.hasAttribute('open') && !item.contains(event.target)) {
                    item.removeAttribute('open');
                }
            });
        });
        doc.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' || event.key === 'Esc') {
                each(details, function (item) { item.removeAttribute('open'); });
            }
        });
    }

    /* ------------------------------------------------------------------ *
     * Notify me form
     * ------------------------------------------------------------------ */
    function initNotifyForms() {
        var forms = doc.querySelectorAll('[data-trk-notify-form]');
        if (!forms.length) { return; }

        each(forms, function (form) {
            var channels = form.querySelectorAll('[data-trk-channel]');
            var eventBoxes = form.querySelectorAll('input[name="events[]"]');
            var errorBox = form.querySelector('[data-trk-notify-error]');
            var fieldFor = function (name) {
                return form.querySelector('[data-trk-channel-field="' + name + '"]');
            };
            var channelChecked = function (name) {
                var box = form.querySelector('[data-trk-channel="' + name + '"]');
                return !!(box && box.checked);
            };

            var sync = function () {
                ['email', 'sms'].forEach(function (name) {
                    var field = fieldFor(name);
                    if (!field) { return; }
                    var on = channelChecked(name);
                    field.classList.toggle('is-muted', !on);
                    var input = field.querySelector('input');
                    if (input) {
                        input.required = on;
                        input.setAttribute('aria-required', on ? 'true' : 'false');
                    }
                });
                if (errorBox) {
                    errorBox.hidden = true;
                    errorBox.textContent = '';
                }
            };

            var showError = function (message) {
                if (!errorBox) { return; }
                errorBox.textContent = message;
                errorBox.hidden = false;
            };

            each(channels, function (box) {
                box.addEventListener('change', sync);
            });
            each(eventBoxes, function (box) {
                box.addEventListener('change', function () {
                    if (errorBox) {
                        errorBox.hidden = true;
                        errorBox.textContent = '';
                    }
                });
            });

            form.addEventListener('submit', function (event) {
                var anyChannel = channelChecked('email') || channelChecked('sms');
                if (!anyChannel) {
                    event.preventDefault();
                    showError('Choose at least one way to receive updates: email or phone (SMS).');
                    var firstChannel = form.querySelector('[data-trk-channel]');
                    if (firstChannel) { firstChannel.focus(); }
                    return;
                }
                var anyEvent = false;
                each(eventBoxes, function (box) { if (box.checked) { anyEvent = true; } });
                if (!anyEvent) {
                    event.preventDefault();
                    showError('Choose at least one update to receive.');
                    if (eventBoxes[0]) { eventBoxes[0].focus(); }
                    return;
                }
                if (errorBox) {
                    errorBox.hidden = true;
                    errorBox.textContent = '';
                }
            });

            sync();
        });
    }

    /* ------------------------------------------------------------------ *
     * Copy tracking number + share result
     * ------------------------------------------------------------------ */
    function announce(message) {
        var live = doc.querySelector('[data-trk-announce]');
        if (live) { live.textContent = message; }
    }

    function initCopyButtons() {
        each(doc.querySelectorAll('[data-trk-copy]'), function (button) {
            button.addEventListener('click', function () {
                var number = button.getAttribute('data-trk-copy') || '';
                var done = function () {
                    button.classList.add('is-copied');
                    announce('Copied tracking number ' + number);
                    window.setTimeout(function () { button.classList.remove('is-copied'); }, 2000);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(number).then(done).catch(function () { announce('Copy failed'); });
                    return;
                }
                var field = doc.createElement('textarea');
                field.value = number;
                field.setAttribute('readonly', '');
                field.style.position = 'absolute';
                field.style.left = '-9999px';
                doc.body.appendChild(field);
                field.select();
                try { doc.execCommand('copy'); done(); } catch (error) { announce('Copy failed'); }
                doc.body.removeChild(field);
            });
        });
    }

    function initShareButtons() {
        each(doc.querySelectorAll('[data-trk-share]'), function (button) {
            button.addEventListener('click', function () {
                var number = button.getAttribute('data-trk-share') || '';
                var raw = button.getAttribute('data-trk-share-url') || window.location.href;
                var url = raw;
                try { url = new URL(raw, window.location.origin).href; } catch (error) { /* keep raw */ }
                if (navigator.share) {
                    navigator.share({ title: 'Track ' + number, url: url }).catch(function () {});
                } else {
                    announce('Share this link: ' + url);
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(url).catch(function () {});
                    }
                }
            });
        });
    }

    /* ------------------------------------------------------------------ *
     * Mobile "Shipment facts" accordion (detailed tracking page)
     * ------------------------------------------------------------------ */
    function initAccordions() {
        each(doc.querySelectorAll('[data-trk-accordion]'), function (button) {
            var key = button.getAttribute('data-trk-accordion');
            var panel = doc.querySelector('[data-trk-accordion-panel="' + key + '"]');
            if (!panel) { return; }
            button.addEventListener('click', function () {
                var expanded = button.getAttribute('aria-expanded') === 'true';
                button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                if (expanded) {
                    panel.setAttribute('hidden', '');
                } else {
                    panel.removeAttribute('hidden');
                }
            });
        });
    }

    /* ------------------------------------------------------------------ *
     * Delivered-with-POD card: "View more details" hides the phase3
     * card and shows the full normal detail view (its "View less
     * details" link reverses this); the card's "Obtain proof of
     * delivery" link expands it too, then scrolls to the
     * proof-of-delivery block inside.
     * ------------------------------------------------------------------ */
    function syncViewDetailToggles(key, expanded) {
        each(doc.querySelectorAll('[data-trk-card-for="' + key + '"]'), function (card) {
            card.hidden = expanded;
        });
        each(doc.querySelectorAll('[data-trk-view-details="' + key + '"]'), function (toggle) {
            if (toggle.tagName !== 'BUTTON') { return; }
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            var text = expanded
                ? toggle.getAttribute('data-trk-less-text')
                : toggle.getAttribute('data-trk-more-text');
            if (text) { toggle.textContent = ' ' + text + ' '; }
        });
    }

    function initViewDetails() {
        each(doc.querySelectorAll('[data-trk-view-details]'), function (toggle) {
            var key = toggle.getAttribute('data-trk-view-details');
            var panel = doc.querySelector('[data-trk-details-panel="' + key + '"]');
            if (!panel) { return; }
            toggle.addEventListener('click', function (event) {
                if (toggle.tagName === 'A') {
                    if (panel.hidden) {
                        panel.hidden = false;
                        syncViewDetailToggles(key, true);
                        try { sizeProgressBars(); } catch (error) { /* dots alone still read fine */ }
                    }
                    var href = toggle.getAttribute('href') || '';
                    if (href.charAt(0) === '#') {
                        var target = doc.getElementById(href.slice(1));
                        if (target) {
                            event.preventDefault();
                            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    }
                    return;
                }
                var expand = panel.hidden;
                panel.hidden = !expand;
                syncViewDetailToggles(key, expand);
                if (expand) {
                    try { sizeProgressBars(); } catch (error) { /* dots alone still read fine */ }
                    panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
                } else {
                    var card = doc.querySelector('[data-trk-card-for="' + key + '"]');
                    if (card) { card.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                }
            });
        });
    }

    /* ------------------------------------------------------------------ *
     * Travel-history progress bar: measure first-to-last scan icon and
     * size the bar to span the whole timeline (like the FedEx app). Only
     * the visible (desktop or mobile) tree is measured; hidden trees are
     * skipped and re-measured on resize.
     * ------------------------------------------------------------------ */
    function centerY(el) {
        var rect = el.getBoundingClientRect();
        return rect.top + rect.height / 2;
    }

    function sizeProgressBars() {
        each(doc.querySelectorAll('[data-trk-progress-bar]'), function (bar) {
            var table = bar.closest ? bar.closest('table') : null;
            if (!table || !table.offsetParent) { return; }
            var rows = table.querySelectorAll('.travel-history__scan-event');
            if (rows.length < 2) { return; }
            var startIcon = bar.parentNode ? bar.parentNode.querySelector('svg') : null;
            var lastIcon = rows[rows.length - 1].querySelector('.travel-history__progress-bar-icon svg');
            if (!startIcon || !lastIcon) { return; }
            var height = Math.round(centerY(lastIcon) - centerY(startIcon));
            if (height > 0) {
                bar.style.height = height + 'px';
            }
        });
    }

    function initProgressBars() {
        if (!doc.querySelectorAll('[data-trk-progress-bar]').length) { return; }
        var run = function () {
            try { sizeProgressBars(); } catch (error) { /* dots alone still read fine */ }
        };
        run();
        window.addEventListener('load', run);
        var resizeTimer = null;
        window.addEventListener('resize', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(run, 150);
        });
    }

    function ready(fn) {
        if (doc.readyState === 'loading') {
            doc.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    ready(function () {
        try { initLocalClock(); } catch (error) { /* keep the page usable */ }
        try { initLocalTimePopover(); } catch (error) { /* keep the page usable */ }
        try { initNotifyForms(); } catch (error) { /* keep the page usable */ }
        try { initCopyButtons(); } catch (error) { /* keep the page usable */ }
        try { initShareButtons(); } catch (error) { /* keep the page usable */ }
        try { initAccordions(); } catch (error) { /* keep the page usable */ }
        try { initViewDetails(); } catch (error) { /* keep the page usable */ }
        try { initProgressBars(); } catch (error) { /* keep the page usable */ }
    });
})();
