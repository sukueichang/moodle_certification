/**
 * AICC dashboard shell — collapsible left nav (full page + home injection).
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'aicc_dash_shell_collapsed';

    function ready(fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    function applyCollapsed(shell, toggle, collapsed) {
        if (!shell) {
            return;
        }
        if (collapsed) {
            shell.classList.add('is-collapsed');
        } else {
            shell.classList.remove('is-collapsed');
        }
        if (toggle) {
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            var label = collapsed
                ? (toggle.getAttribute('data-label-expand') || 'Expand')
                : (toggle.getAttribute('data-label-collapse') || 'Collapse');
            toggle.textContent = label;
        }
        try {
            window.localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
        } catch (e) {
            // Ignore storage failures.
        }
    }

    function readInitialCollapsed(shell) {
        try {
            var stored = window.localStorage.getItem(STORAGE_KEY);
            if (stored === '1' || stored === '0') {
                return stored === '1';
            }
        } catch (e) {
            // fall through
        }
        return shell.getAttribute('data-collapsed-default') === '1';
    }

    function bindShell(shellId, toggleId) {
        var shell = document.getElementById(shellId);
        var toggle = document.getElementById(toggleId);
        if (!shell || !toggle) {
            return;
        }

        applyCollapsed(shell, toggle, readInitialCollapsed(shell));

        if (!toggle.getAttribute('data-aicc-bound')) {
            toggle.setAttribute('data-aicc-bound', '1');
            toggle.addEventListener('click', function () {
                applyCollapsed(shell, toggle, !shell.classList.contains('is-collapsed'));
            });
        }
    }

    function init() {
        bindShell('aicc-shell', 'aicc-shell-toggle');
        bindShell('aicc-shell-home', 'aicc-shell-home-toggle');
    }

    ready(init);
    setTimeout(init, 300);
    setTimeout(init, 900);
})();
