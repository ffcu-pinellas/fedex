/* ==========================================================================
   FedEx public tracking helpers (v20261215).

   - "Local Scan Time" live local clock on the tracking-not-found page.
   - "Notify me" form: channel-aware required fields, mute unselected channel
     inputs, and enforce at least one channel + one event before submit.
   - Local Scan Time popover closes on outside click / Escape.

   Loaded on both the mirrored /portal/track landing page and the detailed
   results page. Everything is progressive enhancement: all forms still work
   as plain POSTs and the page is readable without JavaScript.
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
        var details = doc.querySelectorAll('.trk-localtime');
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
    });
})();
