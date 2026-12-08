/**
 * AICC dashboard shell — collapsible left nav (index.php only).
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

    ready(function () {
        var shell = document.getElementById('aicc-shell');
        var toggle = document.getElementById('aicc-shell-toggle');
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

        toggle.addEventListener('click', function () {
            applyCollapsed(shell, toggle, !shell.classList.contains('is-collapsed'));
        });
    });
})();
