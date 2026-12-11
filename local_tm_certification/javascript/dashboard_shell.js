/**
 * AICC dashboard shell — collapsible left nav (enhancement file).
 *
 * Click handling is owned by the inline bootstrap + button onclick emitted from
 * PHP (dashboard_helper). This file must NOT add a second document click listener
 * when inline v2 is present — that double-toggles and cancels the first click.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'aicc_dash_shell_collapsed';

    function readStored() {
        try {
            var stored = window.localStorage.getItem(STORAGE_KEY);
            if (stored === '1' || stored === '0') {
                return stored === '1';
            }
        } catch (e) {
            // ignore
        }
        return null;
    }

    function findToggle(shell) {
        return shell ? shell.querySelector('.aicc-shell__toggle') : null;
    }

    function applyCollapsed(shell, collapsed) {
        if (!shell) {
            return;
        }
        if (collapsed) {
            shell.classList.add('is-collapsed');
        } else {
            shell.classList.remove('is-collapsed');
        }
        var btn = findToggle(shell);
        if (btn) {
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            var label = collapsed
                ? (btn.getAttribute('data-label-expand') || 'Expand')
                : (btn.getAttribute('data-label-collapse') || 'Collapse');
            var labelnode = btn.querySelector('.aicc-shell__toggle-label');
            if (labelnode) {
                labelnode.textContent = label;
            } else {
                btn.textContent = label;
            }
        }
        try {
            window.localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
        } catch (e) {
            // ignore
        }
    }

    function initialCollapsed(shell) {
        var stored = readStored();
        if (stored !== null) {
            return stored;
        }
        return shell.getAttribute('data-collapsed-default') === '1';
    }

    function syncAll() {
        var shells = document.querySelectorAll('.aicc-shell');
        for (var i = 0; i < shells.length; i++) {
            applyCollapsed(shells[i], initialCollapsed(shells[i]));
        }
    }

    function toggleFrom(btn) {
        if (!btn || !btn.closest) {
            return false;
        }
        var shell = btn.closest('.aicc-shell');
        if (!shell) {
            return false;
        }
        applyCollapsed(shell, !shell.classList.contains('is-collapsed'));
        return false;
    }

    function diagnose() {
        var shell = document.querySelector('.aicc-shell');
        var btn = shell ? findToggle(shell) : null;
        var nav = shell ? shell.querySelector('.aicc-shell__nav') : null;
        var rect = btn ? btn.getBoundingClientRect() : null;
        var top = null;
        if (rect) {
            top = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);
        }
        return {
            version: 2,
            shellCount: document.querySelectorAll('.aicc-shell').length,
            collapsed: shell ? shell.classList.contains('is-collapsed') : null,
            storage: readStored(),
            navWidth: nav ? Math.round(nav.getBoundingClientRect().width) : null,
            mq900: window.matchMedia('(max-width: 900px)').matches,
            topElement: top ? (top.id || top.className || top.tagName) : null,
            blockedByOverlay: !!(btn && top && top !== btn && !btn.contains(top)),
            hasOnclick: !!(btn && btn.getAttribute('onclick')),
            clickBound: window.AICC_DASH_SHELL ? window.AICC_DASH_SHELL.clickBound : null
        };
    }

    function install() {
        var existing = window.AICC_DASH_SHELL;
        if (existing && existing.version >= 2) {
            // Inline bootstrap already owns clicks via onclick — only refresh state.
            if (typeof existing.toggleNav !== 'function') {
                existing.toggleNav = function (btn) {
                    if (!btn || !btn.closest) {
                        return false;
                    }
                    var shell = btn.closest('.aicc-shell');
                    if (!shell) {
                        return false;
                    }
                    var open = shell.classList.toggle('is-nav-open');
                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                    return false;
                };
                existing.closeNav = function (btn) {
                    if (!btn || !btn.closest) {
                        return false;
                    }
                    var shell = btn.closest('.aicc-shell');
                    if (!shell) {
                        return false;
                    }
                    shell.classList.remove('is-nav-open');
                    var menu = shell.querySelector('.aicc-shell__menu-btn');
                    if (menu) {
                        menu.setAttribute('aria-expanded', 'false');
                    }
                    return false;
                };
            }
            existing.diagnose = existing.diagnose || diagnose;
            existing.refresh();
            return existing;
        }

        // Standalone mode (no inline): use onclick wiring if buttons lack it, else one doc listener.
        var api = {
            version: 2,
            clickBound: 'pending',
            storageKey: STORAGE_KEY,
            refresh: syncAll,
            toggleFrom: toggleFrom,
            diagnose: diagnose,
            apply: function (collapsed) {
                var shells = document.querySelectorAll('.aicc-shell');
                for (var i = 0; i < shells.length; i++) {
                    applyCollapsed(shells[i], !!collapsed);
                }
            }
        };

        var buttons = document.querySelectorAll('.aicc-shell__toggle');
        var wired = 0;
        for (var i = 0; i < buttons.length; i++) {
            if (!buttons[i].getAttribute('onclick')) {
                buttons[i].setAttribute(
                    'onclick',
                    'return window.AICC_DASH_SHELL ? window.AICC_DASH_SHELL.toggleFrom(this) : false;'
                );
                wired++;
            }
        }
        api.clickBound = wired > 0 ? 'onclick-wired' : 'onclick-present';

        window.AICC_DASH_SHELL = api;
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', syncAll);
        } else {
            syncAll();
        }
        return api;
    }

    function initCountUp() {
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }
        var nodes = document.querySelectorAll('.aicc-shell.aicc-motion-play [data-aicc-countup="1"]');
        if (!nodes.length || typeof window.requestAnimationFrame !== 'function') {
            return;
        }
        var activeFrames = [];
        function cancelAll() {
            for (var c = 0; c < activeFrames.length; c++) {
                window.cancelAnimationFrame(activeFrames[c]);
            }
            activeFrames = [];
        }
        window.addEventListener('pagehide', cancelAll);

        for (var i = 0; i < nodes.length; i++) {
            (function (el) {
                if (el.getAttribute('data-aicc-counted') === '1') {
                    return;
                }
                var raw = (el.getAttribute('data-target') || el.textContent || '').trim();
                var m = /^([0-9,]+(?:\.[0-9]+)?)(%?)$/.exec(raw);
                if (!m) {
                    return;
                }
                var numStr = m[1];
                var suffix = m[2] || '';
                var hasCommas = numStr.indexOf(',') !== -1;
                var dotIdx = numStr.indexOf('.');
                var decimals = dotIdx !== -1 ? (numStr.length - dotIdx - 1) : 0;
                var target = parseFloat(numStr.replace(/,/g, ''));
                if (!isFinite(target) || target <= 0) {
                    return;
                }
                el.setAttribute('data-aicc-counted', '1');
                var duration = 400;
                var startTime = null;

                function formatVal(val) {
                    var fixed = val.toFixed(decimals);
                    if (!hasCommas) {
                        return fixed + suffix;
                    }
                    var parts = fixed.split('.');
                    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                    return parts.join('.') + suffix;
                }

                function tick(ts) {
                    if (startTime === null) {
                        startTime = ts;
                    }
                    var progress = Math.min((ts - startTime) / duration, 1);
                    var eased = 1 - Math.pow(1 - progress, 3);
                    if (progress >= 1) {
                        el.textContent = raw;
                        return;
                    }
                    el.textContent = formatVal(target * eased);
                    var fid = window.requestAnimationFrame(tick);
                    activeFrames.push(fid);
                }

                var firstId = window.requestAnimationFrame(tick);
                activeFrames.push(firstId);
            })(nodes[i]);
        }
    }

    install();
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            var openMenus = document.querySelectorAll('.aicc-user-menu.is-open');
            for (var m = 0; m < openMenus.length; m++) {
                openMenus[m].classList.remove('is-open');
                var btn = openMenus[m].querySelector('.aicc-user-menu__btn');
                if (btn) {
                    btn.setAttribute('aria-expanded', 'false');
                    btn.focus();
                }
            }
        }
    });
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCountUp);
    } else {
        initCountUp();
    }
})();
