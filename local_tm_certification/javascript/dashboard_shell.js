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
            // Ignore storage failures (private mode / blocked).
        }
    }

    function bindShell(shellId, toggleId) {
        var shell = document.getElementById(shellId);
        var toggle = document.getElementById(toggleId);
        if (!shell || !toggle) {
            return;
        }

        var collapsed = false;
        try {
            collapsed = window.localStorage.getItem(STORAGE_KEY) === '1';
        } catch (e) {
            collapsed = false;
        }
        applyCollapsed(shell, toggle, collapsed);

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
    // Home injection may move DOM after first paint.
    setTimeout(init, 300);
    setTimeout(init, 900);
})();
